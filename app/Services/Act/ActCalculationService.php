<?php

namespace App\Services\Act;

use App\Services\Inventory\BatchAllocationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ActCalculationService
{
    private const MONEY_SCALE = 2;
    private const PRICE_SCALE = 8;
    private const CALC_SCALE = 16;

    public function __construct(
        private readonly BatchAllocationService $batchAllocation
    ) {
    }

    /**
     * Розрахунок акта без запису в базу.
     */
    public function calculate(
        int $storeId,
        string $actDate,
        array $rows,
        bool $lockForUpdate = false
    ): array {
        $pricingIds = [];
        $materialIds = [];

        foreach ($rows as $row) {
            $pricingIds[] = (int) $row['pricing_id'];

            foreach ($row['components'] as $component) {
                $materialIds[] = (int) $component['material_id'];
            }
        }

        $pricingIds = array_values(array_unique($pricingIds));
        $materialIds = array_values(array_unique($materialIds));

        // Послуги
        $pricings = DB::table('pricings')
            ->whereIn('id', $pricingIds)
            ->get()
            ->keyBy('id');

        // Матеріали
        $materials = DB::table('materials')
            ->whereIn('id', $materialIds)
            ->get()
            ->keyBy('id');

        // Нормативні націнки
        $pricingItems = DB::table('pricing_items')
            ->whereIn('pricing_id', $pricingIds)
            ->whereIn('material_id', $materialIds)
            ->get()
            ->groupBy('pricing_id');

        // Єдиний пул віртуальних залишків для всього акта
        $availableBatches = $this->batchAllocation->loadBatches(
            $storeId,
            $materialIds,
            $actDate,
            $lockForUpdate
        );

        $calculatedRows = [];
        $deficits = [];

        $totals = [
            'service_amount' => '0.00',
            'materials_cost' => '0.00',
            'materials_amount' => '0.00',
            'materials_margin' => '0.00',
            'gross_revenue' => '0.00',
            'gross_margin' => '0.00',
            'loss_amount' => '0.00',
            'margin_after_losses' => '0.00',
            'total' => '0.00',
        ];

        foreach ($rows as $index => $row) {
            $pricingId = (int) $row['pricing_id'];

            $pricing = $pricings->get($pricingId);

            if (!$pricing) {
                throw ValidationException::withMessages([
                    "rows.{$index}.pricing_id" =>
                        'Послугу не знайдено.',
                ]);
            }

            $result = $this->calculateRow(
                $row,
                $index,
                $pricing,
                $materials,
                $pricingItems->get($pricingId, collect()),
                $availableBatches
            );

            $calculatedRows[] = $result;

            foreach ($result['components'] as $component) {
                if ($component['has_shortage']) {
                    $deficits[] = [
                        'row_id' => $row['row_id'],
                        'pricing_id' => $pricingId,
                        'material_id' => $component['material_id'],
                        'material_name' => $component['material_name'],
                        'required_qty' => $component['required_qty'],
                        'available_qty' => $component['available_qty'],
                        'shortage_qty' => $component['shortage_qty'],
                        'is_instrument' => $component['is_instrument'],
                    ];
                }
            }

            foreach (array_keys($totals) as $key) {
                $totals[$key] = bcadd(
                    $totals[$key],
                    $result[$key],
                    self::MONEY_SCALE
                );
            }
        }

        $hasShortage = !empty($deficits);

        return [
            'store_id' => $storeId,
            'act_date' => $actDate,

            'has_shortage' => $hasShortage,
            'can_post' => !$hasShortage,

            'rows' => $calculatedRows,
            'deficits' => $deficits,
            'totals' => $totals,
        ];
    }

    /**
     * Розрахунок окремого рядка послуги.
     */
    private function calculateRow(
        array $row,
        int $rowIndex,
        object $pricing,
        $materials,
        $pricingItems,
        array &$availableBatches
    ): array {
        $quantity = (string) $row['quantity'];

        $basePrice = bcadd(
            (string) $pricing->price,
            '0',
            self::MONEY_SCALE
        );

        if (bccomp($basePrice, '0', self::MONEY_SCALE) < 0) {
            throw ValidationException::withMessages([
                "rows.{$rowIndex}.pricing_id" =>
                    'Некоректна базова вартість послуги.',
            ]);
        }

        $serviceAmount = bcmul(
            $basePrice,
            $quantity,
            self::MONEY_SCALE
        );

        $materialsCost = '0.00';
        $materialsAmount = '0.00';
        $lossAmount = '0.00';

        $components = [];
        $processedMaterials = [];
        $hasShortage = false;

        foreach ($row['components'] as $componentIndex => $component) {
            $materialId = (int) $component['material_id'];

            $errorKey =
                "rows.{$rowIndex}.components.{$componentIndex}";

            if (isset($processedMaterials[$materialId])) {
                throw ValidationException::withMessages([
                    "{$errorKey}.material_id" =>
                        'Матеріал вже присутній у рядку послуги.',
                ]);
            }

            $processedMaterials[$materialId] = true;

            $material = $materials->get($materialId);

            if (!$material) {
                throw ValidationException::withMessages([
                    "{$errorKey}.material_id" =>
                        'Матеріал не знайдено.',
                ]);
            }

            if ($material->is_kit) {
                throw ValidationException::withMessages([
                    "{$errorKey}.material_id" =>
                        'Комплект не можна списувати як матеріал.',
                ]);
            }

            $pricingItem = $pricingItems->firstWhere(
                'material_id',
                $materialId
            );

            $result = $this->calculateComponent(
                $component,
                $material,
                $pricingItem,
                $availableBatches,
                $errorKey
            );

            $components[] = $result;

            $materialsCost = bcadd(
                $materialsCost,
                $result['raw_cost'],
                self::MONEY_SCALE
            );

            $materialsAmount = bcadd(
                $materialsAmount,
                $result['materials_amount'],
                self::MONEY_SCALE
            );

            $lossAmount = bcadd($lossAmount, $result['loss_amount'], self::MONEY_SCALE);

            if ($result['has_shortage']) {
                $hasShortage = true;
            }
        }

        $materialsMargin = bcsub(
            $materialsAmount,
            $materialsCost,
            self::MONEY_SCALE
        );

        $grossRevenue = bcadd(
            $serviceAmount,
            $materialsAmount,
            self::MONEY_SCALE
        );

        $grossMargin = bcsub(
            $grossRevenue,
            $materialsCost,
            self::MONEY_SCALE
        );

        return [
            'row_id' => $row['row_id'],
            'pricing_id' => (int) $pricing->id,
            'service_name' => $pricing->name,

            'quantity' => $quantity,
            'base_price' => $basePrice,

            'service_amount' => $serviceAmount,

            'materials_cost' => $materialsCost,
            'materials_amount' => $materialsAmount,
            'materials_margin' => $materialsMargin,

            'gross_revenue' => $grossRevenue,
            'gross_margin' => $grossMargin,
            'loss_amount' => $lossAmount,
            'margin_after_losses' => bcsub($grossMargin, $lossAmount, self::MONEY_SCALE),

            'total' => $grossRevenue,

            'has_shortage' => $hasShortage,
            'components' => $components,
        ];
    }

    /**
     * Розрахунок фактичної вартості матеріалу.
     */
    private function calculateComponent(
        array $component,
        object $material,
        ?object $pricingItem,
        array &$availableBatches,
        string $errorKey
    ): array {
        $materialId = (int) $material->id;

        $isInstrument = (bool) $material->is_instrument;

        // Фактична кількість на весь рядок.
        // Повторно на кількість послуг НЕ множимо.
        $quantity = (string) $component['quantity'];

        $markup = bcadd(
            (string) (
                $component['mark_up']
                ?? $pricingItem?->mark_up
                ?? $material->percent
                ?? '0'
            ),
            '0',
            4
        );

        if (bccomp($markup, '0', 4) < 0) {
            throw ValidationException::withMessages([
                'mark_up' => 'Націнка не може бути від’ємною.',
            ]);
        }

        $allocation = $this->batchAllocation->allocate(
            $availableBatches,
            $materialId,
            $quantity,
            $isInstrument
        );

        $brokenIds = $component['broken_batch_ids'] ?? [];
        $writeOffs = [];
        $lossAmount = '0.00';
        $selectedIds = [];
        $physicalBatches = array_column(
            $availableBatches[$materialId] ?? [],
            null,
            'id'
        );

        // Лише інструменти, використані в цьому компоненті.
        $usedInstrumentIds = array_fill_keys($allocation['used_instrument_batch_ids'], true);
        $writeOffBatches = [];

        if ($isInstrument) {
            foreach ($physicalBatches as $batch) {
                if (!isset($usedInstrumentIds[$batch['id']])
                    || $batch['uses_total'] === null
                    || bccomp($batch['fact_qty_left'], '1', 4) !== 0) {
                    continue;
                }

                $writeOffBatches[] = [
                    'batch_id' => $batch['id'],
                    'arrived_at' => $batch['arrived_at'],
                    'uses_total' => $batch['uses_total'],
                    'uses_left' => $batch['uses_left'],
                    'fact_qty_left' => $batch['fact_qty_left'],
                    'cost_left' => $batch['cost_left'],
                ];
            }
        }

        if (!is_array($brokenIds) || !array_is_list($brokenIds)
            || (!$isInstrument && $brokenIds !== [])) {
            throw ValidationException::withMessages([
                "{$errorKey}.broken_batch_ids" => 'Некоректний перелік пошкоджених інструментів.',
            ]);
        }

        foreach ($brokenIds as $id) {
            $batchId = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ((!is_int($id) && !is_string($id)) || $batchId === false
                || isset($selectedIds[$batchId])
                || !isset($usedInstrumentIds[$batchId])
                || !isset($physicalBatches[$batchId])
                || $physicalBatches[$batchId]['uses_total'] === null
                || bccomp($physicalBatches[$batchId]['fact_qty_left'], '1', 4) !== 0) {
                throw ValidationException::withMessages([
                    "{$errorKey}.broken_batch_ids" => 'Пошкоджений інструмент не використано в цьому рядку, він недоступний або вибраний повторно.',
                ]);
            }
            $selectedIds[$batchId] = true;

            $writeOff = $this->batchAllocation->writeOffInstrument($availableBatches, $batchId);
            $writeOffs[] = $writeOff;
            $lossAmount = bcadd($lossAmount, $writeOff['loss_amount'], self::MONEY_SCALE);
        }

        $rawCost = $allocation['raw_cost'];

        $markupMultiplier = bcadd(
            '1',
            bcdiv($markup, '100', self::CALC_SCALE),
            self::CALC_SCALE
        );

        $materialsAmount = $this->roundMoney(
            bcmul(
                $rawCost,
                $markupMultiplier,
                self::CALC_SCALE
            )
        );

        $materialsMargin = bcsub(
            $materialsAmount,
            $rawCost,
            self::MONEY_SCALE
        );

        $unitPrice = bcmul(
            $allocation['average_unit_cost'],
            $markupMultiplier,
            self::CALC_SCALE
        );

        return [
            ...$allocation,

            'write_off_batches' => $writeOffBatches,
            'broken_batch_ids' => array_keys($selectedIds),
            'write_offs' => $writeOffs,
            'loss_amount' => $lossAmount,

            'material_name' => $material->name,

            'unit_id' => $pricingItem?->unit_id
                ?? $material->weightunit_id
                    ?? $material->unit_id,

            'quantity' => $allocation['required_qty'],

            'base_quantity' => $pricingItem?->quantity !== null
                ? (string) $pricingItem->quantity
                : null,

            'expected_uses' => $material->expected_uses,

            'mark_up' => $markup,

            'unit_price' => bcadd(
                $unitPrice,
                '0',
                self::PRICE_SCALE
            ),

            'materials_amount' => $materialsAmount,
            'materials_margin' => $materialsMargin,
        ];
    }

    /**
     * Округлення невід’ємної грошової суми.
     */
    private function roundMoney(string $value): string
    {
        return bcadd(
            $value,
            '0.005',
            self::MONEY_SCALE
        );
    }
}