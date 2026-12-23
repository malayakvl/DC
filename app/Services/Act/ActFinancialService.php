<?php

namespace App\Services\Act;

use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;

class ActFinancialService
{
    /**
     * Збереження фінансового знімка виконаної послуги.
     *
     * Кожна партія повинна містити movement_id
     * після фактичного складського списання.
     */
    public function saveService(
        array $context,
        int $actItemId,
        array $row
    ): int {
        if (DB::transactionLevel() === 0) {
            throw new LogicException(
                'Фінансовий запис потребує активної транзакції.'
            );
        }

        $schema = DB::selectOne(
            'SELECT current_schema() AS schema'
        )->schema;

        if (!preg_match('/^clinic_[1-9][0-9]*$/D', $schema)) {
            throw new LogicException(
                'Некоректний контекст клініки.'
            );
        }

        if ($row['has_shortage']) {
            throw new LogicException(
                'Неможливо зберегти фінанси при дефіциті матеріалів.'
            );
        }

        $act = DB::table('acts')
            ->where('id', $context['act_id'])
            ->lockForUpdate()
            ->first();

        if (!$act || $act->status !== 'draft') {
            throw new LogicException(
                'Фінансові дані можна створити лише для чернетки акта.'
            );
        }

        $item = DB::table('act_items')
            ->where('id', $actItemId)
            ->where('act_id', $context['act_id'])
            ->lockForUpdate()
            ->first();

        if (
            !$item
            || (int) $item->service_id !== (int) $row['pricing_id']
            || bccomp((string) $item->qty, (string) $row['quantity'], 4) !== 0
        ) {
            throw new LogicException(
                'Послуга не відповідає рядку акта.'
            );
        }

        foreach (['filial_id', 'patient_id', 'doctor_id', 'currency_id'] as $field) {
            $actual = $act->{$field};
            $expected = $context[$field] ?? null;

            if (
                ($actual === null) !== ($expected === null)
                || (string) $actual !== (string) $expected
            ) {
                throw new LogicException(
                    "Некоректний фінансовий контекст: {$field}."
                );
            }
        }

        if (
            DB::table('act_service_financials')
                ->where('act_item_id', $actItemId)
                ->exists()
        ) {
            throw new LogicException(
                'Фінансовий запис послуги вже існує.'
            );
        }

        $storeId = filter_var($context['store_id'] ?? null, FILTER_VALIDATE_INT);
        if ($storeId === false || $storeId <= 0 || !DB::table('stores')
            ->where('id', $storeId)
            ->where('clinic_id', (int) substr($schema, 7))
            ->where('filial_id', $act->filial_id)
            ->sharedLock()
            ->first()) {
            throw new LogicException('Некоректний склад фінансового запису.');
        }

        $now = now();

        $financialId = DB::table('act_service_financials')
            ->insertGetId([
                'act_id' => $context['act_id'],
                'act_item_id' => $actItemId,
                'pricing_id' => $row['pricing_id'],

                'filial_id' => $context['filial_id'],
                'doctor_id' => $context['doctor_id'] ?? null,
                'patient_id' => $context['patient_id'],
                'currency_id' => $context['currency_id'] ?? null,

                'quantity' => $row['quantity'],

                'service_amount' => $row['service_amount'],
                'materials_cost' => $row['materials_cost'],
                'materials_amount' => $row['materials_amount'],
                'loss_amount' => $row['loss_amount'] ?? '0.00',

                'patient_discount_id' => null,
                'discount_name' => null,
                'discount_percent' => '0.00',
                'discount_scope' => null,

                'service_discount_amount' => '0.00',
                'materials_discount_amount' => '0.00',

                'performed_at' => $context['performed_at'],
                'created_at' => $now,
            ]);

        $totalCost = '0.00';
        $totalRevenue = '0.00';
        $totalLoss = '0.00';

        foreach ($row['components'] as $component) {
            $result = $this->saveComponent(
                (int) $financialId,
                $component,
                $now,
                (int) $context['act_id'],
                $actItemId,
                $storeId
            );

            $totalCost = bcadd(
                $totalCost,
                $result['cost'],
                2
            );

            $totalLoss = bcadd($totalLoss, $result['loss'], 2);

            $totalRevenue = bcadd(
                $totalRevenue,
                $result['revenue'],
                2
            );
        }

        // Контроль відповідності деталізації та послуги.
        $this->assertAmount(
            $totalCost,
            $row['materials_cost'],
            'Собівартість матеріалів не збігається.'
        );

        $this->assertAmount(
            $totalRevenue,
            $row['materials_amount'],
            'Вартість матеріалів не збігається.'
        );

        $this->assertAmount(
            $totalLoss,
            (string) ($row['loss_amount'] ?? '0.00'),
            'Сума втрат послуги не збігається.'
        );

        return (int) $financialId;
    }

    /**
     * Збереження фінансів матеріалу по складських партіях.
     */
    private function saveComponent(
        int $financialId,
        array $component,
        $now,
        int $actId,
        int $actItemId,
        int $storeId
    ): array {
        if ($component['has_shortage']) {
            throw new LogicException(
                'Матеріал має дефіцит.'
            );
        }

        $componentCost = (string) $component['raw_cost'];
        $componentRevenue = (string) $component['materials_amount'];

        $batches = $component['batches'];

        $actualCost = '0.00';
        $actualQuantity = '0.0000';
        $quantityField = $component['is_instrument'] ? 'uses_qty' : 'fact_qty';

        foreach ($batches as $batch) {
            $actualQuantity = bcadd($actualQuantity, (string) $batch[$quantityField], 4);
            $actualCost = bcadd(
                $actualCost,
                (string) $batch['cost_amount'],
                2
            );
        }

        $this->assertAmount(
            $actualCost,
            $componentCost,
            'Собівартість партій не збігається.'
        );

        if (
            bccomp($componentCost, '0', 2) === 0
            && bccomp($componentRevenue, '0', 2) !== 0
        ) {
            throw new LogicException(
                'Некоректна вартість матеріалу.'
            );
        }

        $cumulativeCost = '0.00';
        $allocatedRevenue = '0.00';

        foreach ($batches as $batch) {
            $cost = (string) $batch['cost_amount'];

            $cumulativeCost = bcadd(
                $cumulativeCost,
                $cost,
                2
            );

            // Пропорційний розподіл вартості
            // з накопичувальним округленням.
            $cumulativeRevenue = $this->proportionalAmount(
                $componentRevenue,
                $cumulativeCost,
                $componentCost
            );

            $batchRevenue = bcsub(
                $cumulativeRevenue,
                $allocatedRevenue,
                2
            );

            $allocatedRevenue = $cumulativeRevenue;

            $this->saveBatch(
                $financialId,
                $component,
                $batch,
                $batchRevenue,
                $now,
                $actId,
                $actItemId,
                $storeId
            );
        }

        $this->assertAmount(
            $allocatedRevenue,
            $componentRevenue,
            'Розподілена вартість партій не збігається.'
        );

        foreach (($component['zero_cost_uses'] ?? []) as $use) {
            $this->saveZeroCostUse($financialId, $component, $use, $storeId, $now);
            $actualQuantity = bcadd($actualQuantity, (string) $use['uses_qty'], 4);
        }

        if (bccomp($actualQuantity, (string) $component['quantity'], 4) !== 0) {
            throw new LogicException('Кількість використання матеріалу не збігається.');
        }

        $loss = '0.00';
        foreach (($component['write_offs'] ?? []) as $batch) {
            if (($batch['operation'] ?? null) !== 'write_off') {
                throw new LogicException('Некоректна операція списання.');
            }

            $this->assertAmount(
                (string) $batch['cost_amount'],
                (string) $batch['loss_amount'],
                'Сума втрат партії не збігається.'
            );

            $this->saveBatch(
                $financialId,
                $component,
                $batch,
                '0.00',
                $now,
                $actId,
                $actItemId,
                $storeId,
                'write_off'
            );
            $loss = bcadd($loss, (string) $batch['cost_amount'], 2);
        }

        $this->assertAmount(
            $loss,
            (string) ($component['loss_amount'] ?? '0.00'),
            'Сума втрат матеріалу не збігається.'
        );

        return [
            'loss' => $loss,
            'cost' => $actualCost,
            'revenue' => $allocatedRevenue,
        ];
    }

    /**
     * Фінансовий запис конкретного складського руху.
     */
    private function saveBatch(
        int $financialId,
        array $component,
        array $batch,
        string $revenue,
        $now,
        int $actId,
        int $actItemId,
        int $storeId,
        string $operation = 'consume'
    ): void {
        $movementId = (int) ($batch['movement_id'] ?? 0);

        if ($movementId <= 0) {
            throw new LogicException(
                'Відсутній ідентифікатор складського руху.'
            );
        }

        $movement = DB::table('store_movements')
            ->where('id', $movementId)
            ->first();

        if (!$movement) {
            throw new RuntimeException(
                'Складський рух не знайдено.'
            );
        }

        if (
            (int) $movement->batch_id !== (int) $batch['batch_id']
            || (int) $movement->material_id !== (int) $component['material_id']
            || (int) $movement->store_id !== (int) $batch['store_id']
            || (int) $movement->store_id !== $storeId
            || (int) $movement->direction !== -1
            || $movement->document_type !== 'act'
            || (int) $movement->document_id !== $actId
            || (int) $movement->act_item_id !== $actItemId
        ) {
            throw new LogicException(
                'Складський рух не відповідає рядку акта.'
            );
        }
        foreach (['qty', 'fact_qty', 'uses_qty'] as $field) {
            if (
                bccomp(
                    (string) ($movement->{$field} ?? '0'),
                    (string) ($batch[$field] ?? '0'),
                    4
                ) !== 0
            ) {
                throw new LogicException(
                    "Кількість складського руху не збігається: {$field}."
                );
            }
        }

        if (
            DB::table('act_material_financials')
                ->where('movement_id', $movementId)
                ->exists()
        ) {
            throw new LogicException(
                'Фінансовий запис складського руху вже існує.'
            );
        }

        $this->assertAmount(
            (string) $movement->cost_amount,
            (string) $batch['cost_amount'],
            'Собівартість складського руху не збігається.'
        );

        $isInstrument = (bool) $component['is_instrument'];

        if ($operation === 'write_off' && (
            !$isInstrument
            || bccomp($revenue, '0', 2) !== 0
            || bccomp((string) $batch['uses_qty'], '0', 4) < 0
            || bccomp((string) $batch['uses_left'], '0', 4) !== 0
            || bccomp((string) $batch['fact_qty'], '1', 4) !== 0
        )) {
            throw new LogicException('Некоректне списання інструмента.');
        }

        DB::table('act_material_financials')->insert([
            'operation' => $operation,
            'act_service_financial_id' => $financialId,

            'material_id' => $component['material_id'],
            'store_id' => $storeId,
            'batch_id' => $batch['batch_id'],
            'movement_id' => $movementId,

            'is_instrument' => $isInstrument,

            'quantity' => $isInstrument
                ? '0.0000'
                : $batch['fact_qty'],

            'uses_quantity' => $isInstrument
                ? $batch['uses_qty']
                : '0.0000',

            'unit_cost' => $batch['unit_cost'],
            'cost_amount' => $batch['cost_amount'],

            'markup_percent' => $operation === 'write_off' ? '0.00' : $component['mark_up'],

            'gross_revenue' => $revenue,
            'discount_amount' => '0.00',

            'created_at' => $now,
        ]);
    }

    /**
     * Використання інструмента понад нормативний ресурс без складського руху.
     */
    private function saveZeroCostUse(
        int $financialId,
        array $component,
        array $use,
        int $storeId,
        $now
    ): void {
        if (
            ($use['operation'] ?? null) !== 'zero_cost_use'
            || ($component['is_instrument'] ?? false) !== true
            || ($use['is_instrument'] ?? false) !== true
            || (int) ($use['material_id'] ?? 0) !== (int) $component['material_id']
            || (int) ($use['store_id'] ?? 0) !== $storeId
            || !array_key_exists('batch_id', $use) || $use['batch_id'] !== null
            || !array_key_exists('movement_id', $use) || $use['movement_id'] !== null
            || !isset($use['quantity'], $use['uses_qty'], $use['unit_cost'], $use['cost_amount'])
            || bccomp((string) $use['quantity'], '0', 4) !== 0
            || bccomp((string) $use['uses_qty'], '0', 4) <= 0
            || bccomp((string) $use['unit_cost'], '0', 8) !== 0
            || bccomp((string) $use['cost_amount'], '0', 2) !== 0
        ) {
            throw new LogicException('Некоректне понаднормове використання інструмента.');
        }

        DB::table('act_material_financials')->insert([
            'operation' => 'zero_cost_use',
            'act_service_financial_id' => $financialId,
            'material_id' => $component['material_id'],
            'store_id' => $storeId,
            'batch_id' => null,
            'movement_id' => null,
            'is_instrument' => true,
            'quantity' => '0.0000',
            'uses_quantity' => $use['uses_qty'],
            'unit_cost' => '0.00000000',
            'cost_amount' => '0.00',
            'markup_percent' => '0.0000',
            'gross_revenue' => '0.00',
            'discount_amount' => '0.00',
            'created_at' => $now,
        ]);
    }

    /**
     * Пропорційний розподіл грошової суми.
     */
    private function proportionalAmount(
        string $total,
        string $part,
        string $whole
    ): string {
        if (bccomp($whole, '0', 2) === 0) {
            return '0.00';
        }

        // Остання частина отримує точний залишок.
        if (bccomp($part, $whole, 2) === 0) {
            return $total;
        }

        $amount = bcdiv(
            bcmul($total, $part, 16),
            $whole,
            16
        );

        return bcadd($amount, '0.005', 2);
    }

    /**
     * Контроль рівності грошових сум.
     */
    private function assertAmount(
        string $actual,
        string $expected,
        string $message
    ): void {
        if (bccomp($actual, $expected, 2) !== 0) {
            throw new LogicException($message);
        }
    }
}