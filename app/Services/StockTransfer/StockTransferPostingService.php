<?php

declare(strict_types=1);

namespace App\Services\StockTransfer;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use LogicException;

class StockTransferPostingService
{
    use StockTransferContext;

    public function __construct(
        private readonly StockTransferPlanner $planner
    ) {
    }

    public function post(
        int $clinicId,
        int $filialId,
        int $transferId,
        User $user
    ): void {
        DB::transaction(function () use (
            $clinicId,
            $filialId,
            $transferId,
            $user
        ): void {
            $schema = $this->ensureClinicContext(
                $clinicId
            );

            // Блокуємо документ та перевіряємо статус.
            $transfer = $this->lockDraftTransfer(
                $transferId,
                $filialId
            );

            $storeFromId = (int) $transfer->store_from_id;
            $storeToId = (int) $transfer->store_to_id;

            // Право проведення потрібне в обох філіалах.
            $this->ensureStoresContext(
                $clinicId,
                $filialId,
                $storeFromId,
                $storeToId,
                $user,
                'stock-transfer-post'
            );

            // Блокуємо склади у стабільному порядку.
            $this->lockStores(
                $schema,
                $storeFromId,
                $storeToId
            );

            // Чернетка не повинна містити складських операцій.
            $this->ensureNoStockEffects($transferId);

            $items = $this->loadItems($transferId);

            // Повторний розрахунок за актуальними залишками.
            // Партії блокуються до завершення транзакції.
            $plan = $this->planner->plan(
                $storeFromId,
                $items,
                true
            );

            if (count($items) !== count($plan)) {
                throw new LogicException(
                    'План переміщення не відповідає документу.'
                );
            }

            foreach ($plan as $index => $plannedItem) {
                $item = $items[$index];

                $this->ensurePlanMatchesItem(
                    $item,
                    $plannedItem
                );

                $itemId = $item['transfer_item_id'];

                foreach ($plannedItem['batches'] as $batch) {
                    $this->transferBatch(
                        $schema,
                        $transferId,
                        $itemId,
                        (int) $batch['batch_id'],
                        $batch['fact_qty']
                    );
                }

                $this->finalizeItem(
                    $transferId,
                    $item,
                    $storeFromId,
                    $storeToId,
                    count($plannedItem['batches'])
                );
            }

            $timestamp = $this->timestamp();

            // Статус змінюється лише після всіх операцій.
            $updated = DB::table('stock_transfers')
                ->where('id', $transferId)
                ->where('filial_id', $filialId)
                ->where('status', 'draft')
                ->update([
                    'status' => 'posted',
                    'posted_by' => (int) $user->id,
                    'posted_at' => $timestamp,
                    'updated_at' => $timestamp,
                ]);

            if ($updated !== 1) {
                throw new LogicException(
                    'Не вдалося завершити проведення переміщення.'
                );
            }
        });
    }

    private function ensurePlanMatchesItem(
        array $item,
        array $plannedItem
    ): void {
        if (
            $item['material_id'] !== $plannedItem['material_id']
            || bccomp(
                $item['fact_qty'],
                $plannedItem['fact_qty'],
                4
            ) !== 0
            || $plannedItem['batches'] === []
        ) {
            throw new LogicException(
                'Розподіл партій не відповідає позиції переміщення.'
            );
        }

        $total = '0.0000';

        foreach ($plannedItem['batches'] as $batch) {
            $total = bcadd(
                $total,
                $batch['fact_qty'],
                4
            );
        }

        if (bccomp($total, $item['fact_qty'], 4) !== 0) {
            throw new LogicException(
                'Кількість розподілених партій не відповідає позиції.'
            );
        }
    }

    private function transferBatch(
        string $schema,
        int $transferId,
        int $itemId,
        int $batchId,
        string $factQty
    ): void {
        $result = DB::selectOne(
            'SELECT core.transfer_store_batch(
                CAST(? AS text),
                CAST(? AS bigint),
                CAST(? AS bigint),
                CAST(? AS bigint),
                CAST(? AS numeric)
            ) AS batch_id',
            [
                $schema,
                $transferId,
                $itemId,
                $batchId,
                $factQty,
            ]
        );

        if (!$result || (int) $result->batch_id <= 0) {
            throw new LogicException(
                'Не вдалося створити партію переміщення.'
            );
        }
    }

    private function finalizeItem(
        int $transferId,
        array $item,
        int $storeFromId,
        int $storeToId,
        int $expectedBatchCount
    ): void {
        $itemId = $item['transfer_item_id'];

        $movements = DB::table('store_movements')
            ->where('document_type', 'stock_transfer')
            ->where('document_id', $transferId)
            ->where('transfer_item_id', $itemId)
            ->orderBy('id')
            ->get();

        $outgoing = $movements
            ->where('direction', -1)
            ->where('store_id', $storeFromId)
            ->where('material_id', $item['material_id'])
            ->values();

        $incoming = $movements
            ->where('direction', 1)
            ->where('store_id', $storeToId)
            ->where('material_id', $item['material_id'])
            ->values();

        if (
            $outgoing->count() !== $expectedBatchCount
            || $incoming->count() !== $expectedBatchCount
            || $movements->count() !== $expectedBatchCount * 2
        ) {
            throw new LogicException(
                'Некоректна кількість складських рухів переміщення.'
            );
        }

        $outTotals = $this->sumMovements($outgoing);
        $inTotals = $this->sumMovements($incoming);

        // Перевіряємо збереження всіх складських величин.
        foreach ([
                     'qty' => 4,
                     'fact_qty' => 4,
                     'uses_qty' => 4,
                     'cost_amount' => 2,
                 ] as $field => $scale) {
            if (
                bccomp(
                    $outTotals[$field],
                    $inTotals[$field],
                    $scale
                ) !== 0
            ) {
                throw new LogicException(
                    "Порушено баланс переміщення: {$field}."
                );
            }
        }

        if (
            bccomp(
                $outTotals['fact_qty'],
                $item['fact_qty'],
                4
            ) !== 0
        ) {
            throw new LogicException(
                'Переміщена кількість не відповідає документу.'
            );
        }

        // Зберігаємо фактичний результат SQL-операцій.
        $updated = DB::table('stock_transfer_items')
            ->where('id', $itemId)
            ->where('transfer_id', $transferId)
            ->update([
                'qty' => $outTotals['qty'],
                'cost_amount' => $outTotals['cost_amount'],
                'updated_at' => $this->timestamp(),
            ]);

        if ($updated !== 1) {
            throw new LogicException(
                'Не вдалося зафіксувати позицію переміщення.'
            );
        }
    }

    private function sumMovements(iterable $movements): array
    {
        $totals = [
            'qty' => '0.0000',
            'fact_qty' => '0.0000',
            'uses_qty' => '0.0000',
            'cost_amount' => '0.00',
        ];

        foreach ($movements as $movement) {
            foreach ([
                         'qty' => 4,
                         'fact_qty' => 4,
                         'uses_qty' => 4,
                         'cost_amount' => 2,
                     ] as $field => $scale) {
                $totals[$field] = bcadd(
                    $totals[$field],
                    (string) $movement->{$field},
                    $scale
                );
            }
        }

        return $totals;
    }
}