<?php

declare(strict_types=1);

namespace App\Services\StockTransfer;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

class StockTransferPlanner
{
    private const SCALE = 4;

    public function plan(
        int $storeId,
        array $items,
        bool $lockForUpdate = false
    ): array {
        if ($storeId <= 0) {
            $this->fail('Некоректний склад відправлення.');
        }

        if (
            $lockForUpdate
            && DB::transactionLevel() === 0
        ) {
            throw new LogicException(
                'Блокування партій потребує транзакції.'
            );
        }

        if ($items === []) {
            $this->fail(
                'Переміщення не містить матеріалів.'
            );
        }

        $materialIds = [];

        foreach ($items as $item) {
            $materialId = filter_var(
                $item['material_id'] ?? null,
                FILTER_VALIDATE_INT
            );

            if ($materialId <= 0) {
                $this->fail(
                    'Некоректний ідентифікатор матеріалу.'
                );
            }

            $materialIds[] = (int) $materialId;
        }

        $materialIds = array_values(
            array_unique($materialIds)
        );

        $query = DB::table('store_batches')
            ->where('store_id', $storeId)
            ->whereIn('material_id', $materialIds)
            ->where('fact_qty_left', '>', 0)
            ->orderBy('material_id')
            ->orderByRaw('expiry_date ASC NULLS LAST')
            ->orderBy('arrived_at')
            ->orderBy('id');

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        $batches = $query->get();

        $pool = [];
        $materialBatches = [];

        foreach ($batches as $batch) {
            $batchId = (int) $batch->id;
            $materialId = (int) $batch->material_id;

            $pool[$batchId] = [
                'batch_id' => $batchId,
                'material_id' => $materialId,
                'fact_qty_left' =>
                    (string) $batch->fact_qty_left,
                'is_instrument' =>
                    $batch->uses_total !== null,
            ];

            $materialBatches[$materialId][] = $batchId;
        }

        $result = [];

        // Спочатку резервуємо вручну вибрані партії
        // у межах поточного розрахунку.
        foreach ($items as $index => $item) {
            $materialId = (int) $item['material_id'];

            $factQty = $this->normalizeQuantity(
                $item['fact_qty'] ?? null
            );

            $selected = $item['batches'] ?? [];

            if (!is_array($selected)) {
                $this->fail(
                    'Некоректний список партій.'
                );
            }

            if ($selected === []) {
                continue;
            }

            $allocations = [];
            $allocated = '0.0000';
            $usedBatchIds = [];

            foreach ($selected as $selection) {
                $batchId = filter_var(
                    $selection['batch_id'] ?? null,
                    FILTER_VALIDATE_INT
                );

                if ($batchId <= 0) {
                    $this->fail(
                        'Некоректний ідентифікатор партії.'
                    );
                }

                $batchId = (int) $batchId;

                if (isset($usedBatchIds[$batchId])) {
                    $this->fail(
                        'Партію вибрано повторно.'
                    );
                }

                $usedBatchIds[$batchId] = true;

                $quantity = $this->normalizeQuantity(
                    $selection['fact_qty'] ?? null
                );

                $allocations[] = $this->takeFromBatch(
                    $pool,
                    $batchId,
                    $materialId,
                    $quantity
                );

                $allocated = bcadd(
                    $allocated,
                    $quantity,
                    self::SCALE
                );
            }

            if (
                bccomp(
                    $allocated,
                    $factQty,
                    self::SCALE
                ) !== 0
            ) {
                $this->fail(
                    'Кількість вибраних партій не відповідає кількості матеріалу.'
                );
            }

            $result[$index] = [
                'material_id' => $materialId,
                'fact_qty' => $factQty,
                'batches' => $allocations,
            ];
        }

        // Автоматичний підбір із залишку
        // після ручного вибору.
        foreach ($items as $index => $item) {
            if (isset($result[$index])) {
                continue;
            }

            $materialId = (int) $item['material_id'];

            $factQty = $this->normalizeQuantity(
                $item['fact_qty'] ?? null
            );

            $remaining = $factQty;
            $allocations = [];

            foreach (
                $materialBatches[$materialId] ?? []
                as $batchId
            ) {
                if (
                    bccomp(
                        $remaining,
                        '0',
                        self::SCALE
                    ) === 0
                ) {
                    break;
                }

                $available =
                    $pool[$batchId]['fact_qty_left'];

                if (
                    bccomp(
                        $available,
                        '0',
                        self::SCALE
                    ) <= 0
                ) {
                    continue;
                }

                $quantity = bccomp(
                    $remaining,
                    $available,
                    self::SCALE
                ) <= 0
                    ? $remaining
                    : $available;

                $allocations[] = $this->takeFromBatch(
                    $pool,
                    $batchId,
                    $materialId,
                    $quantity
                );

                $remaining = bcsub(
                    $remaining,
                    $quantity,
                    self::SCALE
                );
            }

            if (
                bccomp(
                    $remaining,
                    '0',
                    self::SCALE
                ) > 0
            ) {
                $this->fail(
                    "Недостатньо залишку матеріалу #{$materialId}."
                );
            }

            $result[$index] = [
                'material_id' => $materialId,
                'fact_qty' => $factQty,
                'batches' => $allocations,
            ];
        }

        ksort($result);

        return array_values($result);
    }

    private function takeFromBatch(
        array &$pool,
        int $batchId,
        int $materialId,
        string $quantity
    ): array {
        $batch = $pool[$batchId] ?? null;

        if (
            !$batch
            || $batch['material_id'] !== $materialId
        ) {
            $this->fail(
                'Вибрана партія недоступна для переміщення.'
            );
        }

        if (
            $batch['is_instrument']
            && bccomp(
                $quantity,
                '1',
                self::SCALE
            ) !== 0
        ) {
            $this->fail(
                'Інструмент можна переміщувати лише цілою одиницею.'
            );
        }

        if (
            bccomp(
                $quantity,
                $batch['fact_qty_left'],
                self::SCALE
            ) > 0
        ) {
            $this->fail(
                'Недостатньо залишку вибраної партії.'
            );
        }

        $pool[$batchId]['fact_qty_left'] = bcsub(
            $batch['fact_qty_left'],
            $quantity,
            self::SCALE
        );

        return [
            'batch_id' => $batchId,
            'fact_qty' => $quantity,
        ];
    }

    private function normalizeQuantity(
        mixed $value
    ): string {
        if (!is_string($value) && !is_int($value)) {
            $this->fail(
                'Некоректний формат кількості.'
            );
        }

        $value = trim((string) $value);

        if (
            !preg_match(
                '/^\d{1,8}(?:\.\d{1,4})?$/D',
                $value
            )
        ) {
            $this->fail(
                'Кількість повинна містити не більше чотирьох десяткових знаків.'
            );
        }

        if (
            bccomp(
                $value,
                '0',
                self::SCALE
            ) <= 0
        ) {
            $this->fail(
                'Кількість повинна бути більшою за нуль.'
            );
        }

        return bcadd(
            $value,
            '0',
            self::SCALE
        );
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages([
            'items' => $message,
        ]);
    }
}