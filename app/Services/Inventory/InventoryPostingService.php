<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\Inventory;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class InventoryPostingService
{
    use InventoryContext;

    public function post(int $clinicId, int $filialId, int $inventoryId, int $userId): void
    {
        DB::transaction(function () use ($clinicId, $filialId, $inventoryId, $userId): void {
            $schema = $this->ensureClinicContext($clinicId);
            $inventory = $this->lockDraftInventory($inventoryId, $filialId);
            $storeId = (int) $inventory->store_id;
            $this->ensureStoreContext($clinicId, $filialId, $storeId);
            $this->lockStore($schema, $storeId);
            $this->ensureSnapshotIsCurrent($inventory);
            $this->ensureComplete($inventory);
            if ($userId <= 0 || !DB::table('core.users')->where('id', $userId)->exists()) {
                $this->reject('posted_by', 'Некоректний користувач проведення.');
            }
            if (DB::table('store_movements')->where('document_type', 'inventory')->where('document_id', $inventoryId)->exists()
                || DB::table('store_batches')->where('source_type', 'inventory')->where('source_id', $inventoryId)->exists()) {
                $this->reject('inventory', 'Документ вже має складські рухи або партії.');
            }
            $timestamp = DB::selectOne('SELECT clock_timestamp()::timestamp AS value')->value;
            $allocator = app(BatchAllocationService::class);
            DB::table('inventory_items')->where('inventory_id', $inventoryId)->whereNotNull('batch_id')
                ->chunkById(500, function ($items) use ($allocator, $schema, $storeId, $inventoryId): void {
                    foreach ($items as $item) {
                        $batch = (array) DB::table('store_batches')->where('id', $item->batch_id)
                            ->where('store_id', $storeId)->where('material_id', $item->material_id)->lockForUpdate()->first();
                        if (!$batch) {
                            $this->reject('snapshot', 'Облікову партію не знайдено.');
                        }
                        foreach (['id', 'store_id', 'material_id'] as $key) {
                            $batch[$key] = (int) $batch[$key];
                        }
                        foreach (['qty', 'qty_left', 'fact_qty', 'fact_qty_left', 'cost_total', 'cost_left', 'price_per_unit', 'uses_total', 'uses_left'] as $key) {
                            $batch[$key] = $batch[$key] === null ? null : (string) $batch[$key];
                        }
                        $allocation = $allocator->allocateBatchShortage($batch, (string) $item->actual_fact_qty);
                        if (bccomp((string) $item->actual_qty, $allocation['qty_left'] ?? $batch['qty_left'], 4) !== 0
                            || bccomp((string) $item->cost_amount, $allocation['cost_amount'] ?? '0.00', 2) !== 0) {
                            $this->reject('items', 'Розрахунок недостачі змінився. Необхідно повторити перерахунок.');
                        }
                        if ($allocation !== null) {
                            DB::selectOne('SELECT core.apply_store_movement(CAST(? AS text), CAST(? AS bigint), CAST(? AS bigint), CAST(? AS bigint), -1, CAST(? AS numeric), CAST(? AS numeric), CAST(? AS numeric), CAST(? AS numeric), CAST(? AS text), CAST(? AS bigint), CAST(? AS bigint), CAST(? AS date))',
                                [$schema, $storeId, $item->material_id, $item->batch_id, $allocation['qty'], $allocation['fact_qty'], $allocation['uses_qty'], $allocation['cost_amount'], 'inventory', $inventoryId, $item->id, $item->expiry_date]);
                        }
                    }
                });
            DB::table('inventory_items')->where('inventory_id', $inventoryId)->whereNull('batch_id')
                ->chunkById(100, function ($items) use ($schema, $storeId, $inventoryId, $timestamp): void {
                    foreach ($items as $item) {
                        $material = DB::table('materials')->where('id', $item->material_id)->sharedLock()->first();
                        if (!$material || $material->is_kit) {
                            $this->reject('items', 'Некоректний матеріал надлишку.');
                        }
                        $instrument = (bool) $material->is_instrument;
                        if ($instrument !== ($item->instrument_state !== null)
                            || ($instrument && !in_array($item->instrument_state, ['new', 'known', 'unknown'], true))
                            || ($instrument && $item->instrument_state !== 'new' && bccomp((string) $item->actual_fact_qty, '1', 4) !== 0)
                            || ($instrument && bccomp((string) $item->actual_fact_qty, '10000', 4) > 0)
                            || ($instrument && $item->instrument_state === 'new' && (bccomp((string) $item->uses_total, (string) $material->expected_uses, 4) !== 0 || bccomp((string) $item->uses_left, (string) $item->uses_total, 4) !== 0))) {
                            $this->reject('items', 'Параметри інструмента змінилися.');
                        }
                        DB::select('SELECT core.create_store_batch(CAST(? AS text), CAST(? AS bigint), CAST(? AS bigint), CAST(? AS date), p.qty, p.fact_qty, p.cost_total, p.uses_total, p.uses_left, CAST(? AS text), CAST(? AS bigint), CAST(? AS bigint), NULL::bigint, CAST(? AS bigint), CAST(? AS date), CAST(? AS boolean)) FROM core.calculate_batch_parts(CAST(? AS numeric), CAST(? AS numeric), CAST(? AS numeric), CAST(? AS boolean), CAST(? AS numeric), CAST(? AS numeric)) p ORDER BY p.batch_index',
                            [$schema, $storeId, $item->material_id, $timestamp, 'inventory', $inventoryId, $item->id, $item->producer_id, $item->expiry_date, $item->instrument_state === 'unknown' ? 'true' : 'false', $item->actual_qty, $item->actual_fact_qty, $item->cost_amount, $instrument ? 'true' : 'false', $item->uses_total, $item->uses_left]);
                    }
                });
            DB::table('inventories')->where('id', $inventoryId)->update([
                'status' => Inventory::STATUS_POSTED, 'posted_by' => $userId,
                'posted_at' => $timestamp, 'document_date' => $timestamp, 'updated_at' => $timestamp,
            ]);
        });
    }

    private function ensureComplete(object $inventory): void
    {
        $items = DB::table('inventory_items')->where('inventory_id', $inventory->id);
        if ($inventory->snapshot_at === null || (clone $items)->where(fn ($q) => $q->whereNull('actual_qty')->orWhereNull('actual_fact_qty'))->exists()) {
            $this->reject('items', 'Не всі залишки перераховано.');
        }
        if ($inventory->inventory_type === Inventory::TYPE_FULL) {
            if (!(clone $items)->exists() && $inventory->empty_confirmed_at === null) {
                $this->reject('items', 'Підтвердьте відсутність залишків складу.');
            }
            return;
        }
        $scope = DB::table('inventory_materials')->where('inventory_id', $inventory->id);
        if (!(clone $scope)->exists()) {
            $this->reject('items', 'Не обрано матеріали для інвентаризації.');
        }
        if ((clone $scope)->whereNull('empty_confirmed_at')->whereNotExists(function ($q) {
            $q->selectRaw('1')->from('inventory_items as i')->whereColumn('i.inventory_id', 'inventory_materials.inventory_id')->whereColumn('i.material_id', 'inventory_materials.material_id');
        })->exists()) {
            $this->reject('items', 'Підтвердьте відсутність залишків обраних матеріалів.');
        }
        if ((clone $items)->whereNotExists(function ($q) {
            $q->selectRaw('1')->from('inventory_materials as m')->whereColumn('m.inventory_id', 'inventory_items.inventory_id')->whereColumn('m.material_id', 'inventory_items.material_id');
        })->exists()) {
            $this->reject('items', 'Рядок поза областю інвентаризації.');
        }
    }

    private function reject(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
