<?php

declare(strict_types=1);

namespace App\Services\StockTransfer;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

trait StockTransferContext
{
    private function ensureClinicContext(
        int $clinicId
    ): string {
        if ($clinicId <= 0) {
            throw new LogicException(
                'Некоректний ідентифікатор клініки.'
            );
        }

        $expectedSchema = 'clinic_' . $clinicId;

        $currentSchema = DB::selectOne(
            'SELECT current_schema() AS schema'
        )->schema;

        if ($currentSchema !== $expectedSchema) {
            throw new LogicException(
                'Контекст клініки не відповідає переміщенню.'
            );
        }

        return $expectedSchema;
    }

    private function ensureTransaction(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException(
                'Операція переміщення потребує транзакції.'
            );
        }
    }

    private function ensureStoresContext(
        int $clinicId,
        int $filialId,
        int $storeFromId,
        int $storeToId,
        User $user,
        string $permission
    ): array {
        $this->ensureTransaction();
        $this->ensureClinicContext($clinicId);

        if (
            $filialId <= 0
            || $storeFromId <= 0
            || $storeToId <= 0
        ) {
            throw ValidationException::withMessages([
                'stores' => 'Некоректні параметри складів.',
            ]);
        }

        if ($storeFromId === $storeToId) {
            throw ValidationException::withMessages([
                'store_to_id' =>
                    'Склади переміщення повинні відрізнятися.',
            ]);
        }

        $stores = DB::table('stores')
            ->where('clinic_id', $clinicId)
            ->whereIn('id', [$storeFromId, $storeToId])
            ->orderBy('id')
            ->sharedLock()
            ->get()
            ->keyBy('id');

        $source = $stores->get($storeFromId);
        $destination = $stores->get($storeToId);

        if (
            !$source
            || (int) $source->filial_id !== $filialId
        ) {
            throw ValidationException::withMessages([
                'store_from_id' =>
                    'Склад відправлення не належить поточному філіалу.',
            ]);
        }

        if (
            !$destination
            || (int) $destination->filial_id <= 0
        ) {
            throw ValidationException::withMessages([
                'store_to_id' =>
                    'Склад отримання недоступний.',
            ]);
        }

        $filialIds = array_unique([
            (int) $source->filial_id,
            (int) $destination->filial_id,
        ]);

        foreach ($filialIds as $id) {
            abort_unless(
                $user->canClinicFilial(
                    $permission,
                    $clinicId,
                    $id
                ),
                403,
                'Недостатньо прав для переміщення між складами.'
            );
        }

        return [
            'source' => $source,
            'destination' => $destination,
        ];
    }

    private function lockStores(
        string $schema,
        int $storeFromId,
        int $storeToId
    ): void {
        $this->ensureTransaction();

        $storeIds = array_unique([
            $storeFromId,
            $storeToId,
        ]);

        sort($storeIds, SORT_NUMERIC);

        foreach ($storeIds as $storeId) {
            DB::selectOne(
                'SELECT core.lock_store(
                    CAST(? AS text),
                    CAST(? AS bigint)
                )',
                [$schema, $storeId]
            );
        }
    }

    private function lockDraftTransfer(
        int $transferId,
        int $filialId
    ): object {
        $this->ensureTransaction();

        $transfer = DB::table('stock_transfers')
            ->where('id', $transferId)
            ->where('filial_id', $filialId)
            ->lockForUpdate()
            ->first();

        if (!$transfer) {
            throw ValidationException::withMessages([
                'transfer' =>
                    'Переміщення не знайдено.',
            ]);
        }

        if ($transfer->status !== 'draft') {
            throw ValidationException::withMessages([
                'transfer' =>
                    'Переміщення проведено, оновлення заборонено.',
            ]);
        }

        return $transfer;
    }

    private function timestamp(): string
    {
        return DB::selectOne(
            'SELECT clock_timestamp()::timestamp AS value'
        )->value;
    }

    private function loadItems(int $transferId): array
    {
        $this->ensureTransaction();

        $items = DB::table('stock_transfer_items')
            ->where('transfer_id', $transferId)
            ->orderBy('id')
            ->get();

        $selections = DB::table('stock_transfer_item_batches')
            ->whereIn('transfer_item_id', $items->pluck('id'))
            ->orderBy('id')
            ->get()
            ->groupBy('transfer_item_id');

        return $items->map(
            static function ($item) use ($selections): array {
                return [
                    'transfer_item_id' => (int) $item->id,
                    'material_id' => (int) $item->material_id,
                    'fact_qty' => (string) $item->fact_qty,

                    'batches' => $selections
                        ->get($item->id, collect())
                        ->map(static fn ($batch): array => [
                            'batch_id' => (int) $batch->batch_id,
                            'fact_qty' => (string) $batch->fact_qty,
                        ])
                        ->values()
                        ->all(),
                ];
            }
        )->values()->all();
    }

    private function ensureNoStockEffects(
        int $transferId
    ): void {
        $this->ensureTransaction();

        $hasMovements = DB::table('store_movements')
            ->where('document_type', 'stock_transfer')
            ->where('document_id', $transferId)
            ->exists();

        $hasBatches = DB::table('store_batches')
            ->where('source_type', 'stock_transfer')
            ->where('source_id', $transferId)
            ->exists();

        if ($hasMovements || $hasBatches) {
            throw ValidationException::withMessages([
                'transfer' =>
                    'Чернетка містить складські операції. Зміни заборонено.',
            ]);
        }
    }
}