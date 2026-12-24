<?php

namespace App\Services\Inventory;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Формування плану списання складських партій.
 *
 * Відповідальність:
 * - підбір партій за FEFO;
 * - розподіл необхідної кількості між партіями;
 * - облік ресурсу інструментів;
 * - розрахунок фактичної собівартості;
 * - контроль дефіциту;
 * - зміна віртуальних залишків.
 *
 * Сервіс не створює складських рухів
 * та не змінює дані в базі.
 */
class BatchAllocationService
{
    private const QTY_SCALE = 4;
    private const PRICE_SCALE = 8;
    private const MONEY_SCALE = 2;
    private const CALC_SCALE = 16;

    /**
     * Завантаження доступних партій.
     *
     * При проведенні документа викликається
     * всередині транзакції з lockForUpdate = true.
     */
    public function loadBatches(
        int $storeId,
        array $materialIds,
        string $operationDate,
        bool $lockForUpdate = false
    ): array {
        if (empty($materialIds)) {
            return [];
        }

        if ($lockForUpdate && DB::transactionLevel() === 0) {
            throw new \LogicException(
                'Блокування партій потребує активної транзакції.'
            );
        }

        $query = DB::table('store_batches')
            ->where('store_id', $storeId)
            ->whereIn('material_id', array_unique($materialIds))
            ->where('fact_qty_left', '>', 0)
            ->whereDate('arrived_at', '<=', $operationDate)
            ->where(function ($query) use ($operationDate) {
                $query->whereNull('expiry_date')
                    ->orWhere('expiry_date', '>=', $operationDate);
            })
            ->orderBy('material_id')
            ->orderByRaw('expiry_date ASC NULLS LAST')
            ->orderBy('arrived_at')
            ->orderBy('id');

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        $result = [];

        foreach ($query->get() as $batch) {
            $result[$batch->material_id][] = [
                'id' => (int) $batch->id,
                'store_id' => (int) $batch->store_id,
                'material_id' => (int) $batch->material_id,

                'arrived_at' => $batch->arrived_at,
                'expiry_date' => $batch->expiry_date,

                'qty' => (string) $batch->qty,
                'qty_left' => (string) $batch->qty_left,

                'fact_qty' => (string) $batch->fact_qty,
                'fact_qty_left' => (string) $batch->fact_qty_left,

                'price_per_unit' => (string) $batch->price_per_unit,

                'cost_total' => (string) $batch->cost_total,
                'cost_left' => (string) $batch->cost_left,

                'uses_total' => $batch->uses_total !== null
                    ? (string) $batch->uses_total
                    : null,

                'uses_left' => $batch->uses_left !== null
                    ? (string) $batch->uses_left
                    : null,
            ];
        }

        return $result;
    }

    /**
     * Розподіл необхідної кількості між партіями.
     *
     * Для матеріалів requiredQty — кількість
     * у базовій одиниці споживання.
     *
     * Для інструментів requiredQty —
     * кількість використань.
     *
     * availableBatches передається за посиланням,
     * щоб наступні рядки документа враховували
     * вже розподілені віртуальні залишки.
     */
    public function allocate(
        array &$availableBatches,
        int $materialId,
        string $requiredQty,
        bool $isInstrument
    ): array {
        $this->validateQuantity($requiredQty, $isInstrument);

        $requiredQty = bcadd(
            $requiredQty,
            '0',
            self::QTY_SCALE
        );

        $remainingQty = $requiredQty;
        $totalCost = '0.00';
        $allocations = [];
        $zeroCostUses = [];
        $usedInstrumentBatchIds = [];

        if (isset($availableBatches[$materialId])) {
            foreach ($availableBatches[$materialId] as &$batch) {
                if (bccomp($remainingQty, '0', self::QTY_SCALE) <= 0) {
                    break;
                }

                $batchIsInstrument = $batch['uses_total'] !== null;

                if ($batchIsInstrument !== $isInstrument) {
                    throw new \LogicException(
                        "Невідповідність типу обліку партії {$batch['id']}."
                    );
                }

                if (bccomp($batch['fact_qty_left'], '0', self::QTY_SCALE) <= 0) {
                    continue;
                }

                $availableQty = $isInstrument
                    ? $batch['uses_left']
                    : $batch['fact_qty_left'];

                if (bccomp($availableQty, '0', self::QTY_SCALE) <= 0) {
                    continue;
                }

                $usedQty = $this->minDecimal(
                    $remainingQty,
                    $availableQty,
                    self::QTY_SCALE
                );

                $allocation = $isInstrument
                    ? $this->allocateInstrument($batch, $usedQty)
                    : $this->allocateMaterial($batch, $usedQty);

                $allocations[] = $allocation;
                if ($isInstrument) {
                    $usedInstrumentBatchIds[$batch['id']] = true;
                }

                $remainingQty = bcsub(
                    $remainingQty,
                    $usedQty,
                    self::QTY_SCALE
                );

                $totalCost = bcadd(
                    $totalCost,
                    $allocation['cost_amount'],
                    self::MONEY_SCALE
                );
            }

            unset($batch);

            // Понад обліковий ресурс: фізичний екземпляр визначено,
            // але фінансовий запис не прив’язуємо до партії.
            if ($isInstrument && bccomp($remainingQty, '0', self::QTY_SCALE) > 0) {
                foreach ($availableBatches[$materialId] as $candidate) {
                    if ($candidate['uses_total'] === null
                        || bccomp($candidate['fact_qty_left'], '1', self::QTY_SCALE) !== 0
                        || bccomp($candidate['uses_left'], '0', self::QTY_SCALE) !== 0
                        || bccomp($candidate['cost_left'], '0', self::MONEY_SCALE) !== 0) {
                        continue;
                    }

                    $usedInstrumentBatchIds[$candidate['id']] = true;
                    $zeroCostUses[] = [
                        'operation' => 'zero_cost_use',
                        'material_id' => $materialId,
                        'store_id' => $candidate['store_id'],
                        'is_instrument' => true,
                        'batch_id' => null,
                        'movement_id' => null,
                        'quantity' => '0.0000',
                        'uses_qty' => $remainingQty,
                        'unit_cost' => '0.00000000',
                        'cost_amount' => '0.00',
                    ];
                    $remainingQty = '0.0000';
                    break;
                }
            }
        }

        $allocatedQty = bcsub(
            $requiredQty,
            $remainingQty,
            self::QTY_SCALE
        );

        return [
            'material_id' => $materialId,
            'is_instrument' => $isInstrument,

            'required_qty' => $requiredQty,
            'available_qty' => $allocatedQty,
            'shortage_qty' => $remainingQty,

            'has_shortage' => bccomp(
                    $remainingQty,
                    '0',
                    self::QTY_SCALE
                ) > 0,

            'raw_cost' => $totalCost,

            'average_unit_cost' => bccomp(
                $allocatedQty,
                '0',
                self::QTY_SCALE
            ) > 0
                ? $this->roundDecimal(
                    bcdiv(
                        $totalCost,
                        $allocatedQty,
                        self::CALC_SCALE
                    ),
                    self::PRICE_SCALE
                )
                : '0.00000000',

            'batches' => $allocations,
            'zero_cost_uses' => $zeroCostUses,
            'used_instrument_batch_ids' => array_keys($usedInstrumentBatchIds),
        ];
    }

    /**
     * План списання недостачі конкретної історичної партії.
     * Не змінює вихідну партію та не виконує складських рухів.
     */
    public function allocateBatchShortage(
        array $batch,
        string $actualFactQty
    ): ?array {
        if (!preg_match('/^\d{1,8}(?:\.\d{1,4})?$/D', $actualFactQty)) {
            throw ValidationException::withMessages([
                'actual_fact_qty' => 'Некоректна фактична кількість.',
            ]);
        }

        $actualFactQty = bcadd($actualFactQty, '0', self::QTY_SCALE);
        $isInstrument = $batch['uses_total'] !== null;

        if (bccomp($batch['fact_qty_left'], '0', self::QTY_SCALE) <= 0) {
            throw ValidationException::withMessages([
                'batch_id' => 'Партія не має фізичного залишку.',
            ]);
        }

        if ($isInstrument && (
            bccomp($batch['fact_qty_left'], '1', self::QTY_SCALE) !== 0
            || (bccomp($actualFactQty, '0', self::QTY_SCALE) !== 0
                && bccomp($actualFactQty, '1', self::QTY_SCALE) !== 0)
        )) {
            throw ValidationException::withMessages([
                'actual_fact_qty' => 'Фактична кількість інструмента має бути 0 або 1.',
            ]);
        }

        $comparison = bccomp(
            $actualFactQty, $batch['fact_qty_left'], self::QTY_SCALE
        );

        if ($comparison > 0) {
            throw ValidationException::withMessages([
                'actual_fact_qty' => 'Надлишок необхідно оформити окремою партією.',
            ]);
        }

        if ($comparison === 0) {
            return null;
        }

        if ($isInstrument) {
            $batches = [$batch['material_id'] => [$batch]];

            return $this->writeOffInstrument($batches, (int) $batch['id']);
        }

        $shortage = bcsub(
            $batch['fact_qty_left'], $actualFactQty, self::QTY_SCALE
        );

        return $this->allocateMaterial($batch, $shortage);
    }

    /**
     * Списання звичайного матеріалу.
     */
    private function allocateMaterial(
        array &$batch,
        string $usedQty
    ): array {
        $isLast = bccomp(
                $usedQty,
                $batch['fact_qty_left'],
                self::QTY_SCALE
            ) === 0;

        $unitCost = bcdiv(
            $batch['cost_total'],
            $batch['fact_qty'],
            self::CALC_SCALE
        );

        if ($isLast) {
            // Останнє списання забирає весь залишок вартості.
            $costAmount = $batch['cost_left'];
            $packQty = $batch['qty_left'];
        } else {
            $costAmount = $this->cumulativeAmount(
                $batch['cost_total'], $batch['cost_left'],
                $batch['fact_qty'], $batch['fact_qty_left'],
                $usedQty, self::MONEY_SCALE
            );
            $packQty = $this->cumulativeAmount(
                $batch['qty'], $batch['qty_left'],
                $batch['fact_qty'], $batch['fact_qty_left'],
                $usedQty, self::QTY_SCALE
            );
        }

        $batch['qty_left'] = bcsub(
            $batch['qty_left'],
            $packQty,
            self::QTY_SCALE
        );

        $batch['fact_qty_left'] = bcsub(
            $batch['fact_qty_left'],
            $usedQty,
            self::QTY_SCALE
        );

        $batch['cost_left'] = bcsub(
            $batch['cost_left'],
            $costAmount,
            self::MONEY_SCALE
        );

        return [
            'batch_id' => $batch['id'],
            'store_id' => $batch['store_id'],
            'material_id' => $batch['material_id'],

            'arrived_at' => $batch['arrived_at'],
            'expiry_date' => $batch['expiry_date'],

            'is_instrument' => false,
            'quantity' => $usedQty,

            'qty' => $packQty,
            'fact_qty' => $usedQty,
            'uses_qty' => '0.0000',

            'unit_cost' => $this->roundDecimal(
                $unitCost,
                self::PRICE_SCALE
            ),

            'cost_amount' => $costAmount,
            'cost_left' => $batch['cost_left'],

            'qty_left' => $batch['qty_left'],
            'fact_qty_left' => $batch['fact_qty_left'],

            'uses_before' => null,
            'uses_left' => null,

            'is_exhausted' => $isLast,
        ];
    }

    /**
     * Списання ресурсу інструмента.
     *
     * Вичерпання облікового ресурсу не змінює фізичний залишок.
     */
    private function allocateInstrument(
        array &$batch,
        string $usedQty
    ): array {
        $usesBefore = $batch['uses_left'];

        $isLast = bccomp(
                $usedQty,
                $usesBefore,
                self::QTY_SCALE
            ) === 0;

        $unitCost = bcdiv(
            $batch['cost_total'],
            $batch['uses_total'],
            self::CALC_SCALE
        );

        $costAmount = $isLast
            ? $batch['cost_left']
            : $this->cumulativeAmount(
                $batch['cost_total'], $batch['cost_left'],
                $batch['uses_total'], $usesBefore,
                $usedQty, self::MONEY_SCALE
            );

        $packQty = '0.0000';
        $factQty = '0.0000';

        $batch['uses_left'] = bcsub(
            $usesBefore,
            $usedQty,
            self::QTY_SCALE
        );

        $batch['cost_left'] = bcsub(
            $batch['cost_left'],
            $costAmount,
            self::MONEY_SCALE
        );

        return [
            'batch_id' => $batch['id'],
            'store_id' => $batch['store_id'],
            'material_id' => $batch['material_id'],

            'arrived_at' => $batch['arrived_at'],
            'expiry_date' => $batch['expiry_date'],

            'is_instrument' => true,
            'quantity' => $usedQty,

            'qty' => $packQty,
            'fact_qty' => $factQty,
            'uses_qty' => $usedQty,

            'unit_cost' => $this->roundDecimal(
                $unitCost,
                self::PRICE_SCALE
            ),

            'cost_amount' => $costAmount,
            'cost_left' => $batch['cost_left'],

            'qty_left' => $batch['qty_left'],
            'fact_qty_left' => $batch['fact_qty_left'],

            'uses_total' => $batch['uses_total'],
            'uses_before' => $usesBefore,
            'uses_left' => $batch['uses_left'],

            'is_exhausted' => $isLast,
        ];
    }

    /** Фізичне списання конкретного екземпляра (лише план руху). */
    public function writeOffInstrument(
        array &$availableBatches,
        int $batchId
    ): array {
        foreach ($availableBatches as &$batches) {
            foreach ($batches as &$batch) {
                if ($batch['id'] !== $batchId) {
                    continue;
                }
                if ($batch['uses_total'] === null
                    || bccomp($batch['fact_qty_left'], '1', self::QTY_SCALE) !== 0) {
                    throw ValidationException::withMessages([
                        'batch_id' => 'Інструмент недоступний для списання.',
                    ]);
                }
                $usesBefore = $batch['uses_left'];
                $costAmount = $batch['cost_left'];
                $result = [
                    'batch_id' => $batch['id'],
                    'store_id' => $batch['store_id'],
                    'material_id' => $batch['material_id'],
                    'arrived_at' => $batch['arrived_at'],
                    'expiry_date' => $batch['expiry_date'],
                    'is_instrument' => true,
                    'quantity' => $usesBefore,
                    'qty' => $batch['qty_left'],
                    'fact_qty' => $batch['fact_qty_left'],
                    'uses_qty' => $usesBefore,
                    'unit_cost' => $this->roundDecimal(
                        bcdiv($batch['cost_total'], $batch['uses_total'], self::CALC_SCALE),
                        self::PRICE_SCALE
                    ),
                    'cost_amount' => $costAmount,
                    'cost_left' => '0.00',
                    'qty_left' => '0.0000',
                    'fact_qty_left' => '0.0000',
                    'uses_total' => $batch['uses_total'],
                    'uses_before' => $usesBefore,
                    'uses_left' => '0.0000',
                    'is_exhausted' => true,
                    'operation' => 'write_off',
                    'loss_amount' => $costAmount,
                ];

                $batch['qty_left'] = '0.0000';
                $batch['fact_qty_left'] = '0.0000';
                $batch['uses_left'] = '0.0000';
                $batch['cost_left'] = '0.00';
                unset($batch, $batches);
                return $result;
            }
            unset($batch);
        }
        unset($batches);
        throw ValidationException::withMessages([
            'batch_id' => 'Партію не знайдено серед доступних залишків.',
        ]);
    }

    /** Накопичене округлення без проміжного округлення ціни одиниці. */
    private function cumulativeAmount(
        string $total,
        string $left,
        string $originalQty,
        string $remainingQty,
        string $usedQty,
        int $scale
    ): string {
        $consumed = bcadd(
            bcsub($originalQty, $remainingQty, self::QTY_SCALE),
            $usedQty, self::QTY_SCALE
        );
        // Точне множення; ділення з одним додатковим десятковим знаком
        // достатнє для HALF_UP невід'ємних чисел.
        $target = $this->roundDecimal(
            bcdiv(bcmul($total, $consumed, $scale + self::QTY_SCALE),
                $originalQty, $scale + 1),
            $scale
        );
        $already = bcsub($total, $left, $scale);
        $delta = bcsub($target, $already, $scale);
        if (bccomp($delta, '0', $scale) < 0) {
            return bcadd('0', '0', $scale);
        }
        return $this->minDecimal($delta, $left, $scale);
    }

    /**
     * Перевірка кількості матеріалу або ресурсу.
     */
    private function validateQuantity(
        string $quantity,
        bool $isInstrument
    ): void {
        if (
            !preg_match('/^\d{1,8}(?:\.\d{1,4})?$/D', $quantity)
            || bccomp($quantity, '0', self::QTY_SCALE) <= 0
        ) {
            throw ValidationException::withMessages([
                'quantity' => 'Некоректна кількість матеріалу.',
            ]);
        }

        if (
            $isInstrument
            && bccomp(
                $quantity,
                bcadd($quantity, '0', 0),
                self::QTY_SCALE
            ) !== 0
        ) {
            throw ValidationException::withMessages([
                'quantity' =>
                    'Кількість використань інструмента має бути цілою.',
            ]);
        }
    }

    /**
     * Мінімальне значення без перетворення у float.
     */
    private function minDecimal(
        string $a,
        string $b,
        int $scale
    ): string {
        return bcadd(
            bccomp($a, $b, $scale) <= 0 ? $a : $b,
            '0',
            $scale
        );
    }

    /**
     * Десяткове округлення HALF_UP.
     *
     * Сумісне з PHP 8.3 та BCMath.
     */
    private function roundDecimal(
        string $value,
        int $scale
    ): string {
        $increment = '0.' . str_repeat('0', $scale) . '5';

        return str_starts_with($value, '-')
            ? bcsub($value, $increment, $scale)
            : bcadd($value, $increment, $scale);
    }
}
