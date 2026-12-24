<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\Inventory;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

trait InventoryContext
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
                'Контекст клініки не відповідає інвентаризації.'
            );
        }

        return $expectedSchema;
    }

    private function ensureStoreContext(
        int $clinicId,
        int $filialId,
        int $storeId
    ): void {
        $store = DB::table('stores')
            ->where('id', $storeId)
            ->where('clinic_id', $clinicId)
            ->where('filial_id', $filialId)
            ->sharedLock()
            ->first();

        if (!$store) {
            throw ValidationException::withMessages([
                'store_id' =>
                    'Склад не належить поточному філіалу.',
            ]);
        }
    }

    private function lockStore(
        string $schema,
        int $storeId
    ): void {
        DB::selectOne(
            'SELECT core.lock_store(
                CAST(? AS text),
                CAST(? AS bigint)
            )',
            [$schema, $storeId]
        );
    }

    private function lastMovementId(int $storeId): int
    {
        return (int) (DB::table('store_movements')
            ->where('store_id', $storeId)
            ->max('id') ?? 0);
    }

    private function lockDraftInventory(
        int $inventoryId,
        int $filialId
    ): object {
        $inventory = DB::table('inventories')
            ->where('id', $inventoryId)
            ->where('filial_id', $filialId)
            ->lockForUpdate()
            ->first();

        if (!$inventory) {
            throw ValidationException::withMessages([
                'inventory' => 'Інвентаризацію не знайдено.',
            ]);
        }

        if ($inventory->status !== Inventory::STATUS_DRAFT) {
            throw ValidationException::withMessages([
                'inventory' =>
                    'Інвентаризацію проведено, оновлення заборонено.',
            ]);
        }

        return $inventory;
    }

    private function ensureMovementHistoryIsCurrent(
        object $inventory
    ): void {
        if ($inventory->inventory_type === Inventory::TYPE_FULL) {
            $stale = $inventory->snapshot_movement_id === null
                || (int) $inventory->snapshot_movement_id
                    !== $this->lastMovementId((int) $inventory->store_id);
        } else {
            // Порожня область часткової інвентаризації є допустимою.
            $result = DB::selectOne(
                <<<'SQL'
                SELECT CASE WHEN EXISTS (
                    SELECT 1
                    FROM inventory_materials im
                    WHERE im.inventory_id = ?
                      AND im.snapshot_movement_id IS DISTINCT FROM (
                          SELECT COALESCE(MAX(sm.id), 0::bigint)
                          FROM store_movements sm
                          WHERE sm.store_id = ?
                            AND sm.material_id = im.material_id
                      )
                ) THEN 1 ELSE 0 END AS stale
                SQL,
                [$inventory->id, $inventory->store_id]
            );
            $stale = (int) $result->stale === 1;
        }

        if ($stale) {
            throw ValidationException::withMessages([
                'snapshot' =>
                    'Історія рухів складу змінилася або контрольна точка відсутня. Необхідно повторити перерахунок.',
            ]);
        }
    }

    private function ensureSnapshotIsCurrent(
        object $inventory
    ): void {
        $this->ensureMovementHistoryIsCurrent($inventory);

        $result = DB::selectOne(
            <<<'SQL'
        WITH current_batches AS (
            SELECT
                b.id AS batch_id,
                b.material_id,
                b.qty_left,
                b.fact_qty_left,
                b.uses_left,
                b.cost_left,
                b.uses_total,
                b.price_per_unit,
                b.producer_id,
                b.expiry_date
            FROM store_batches b
            WHERE b.store_id = ?
              AND b.fact_qty_left > 0
              AND (
                  ? = 'full'
                  OR EXISTS (
                      SELECT 1
                      FROM inventory_materials im
                      WHERE im.inventory_id = ?
                        AND im.material_id = b.material_id
                  )
              )
        ),
        snapshot_batches AS (
            SELECT
                batch_id,
                material_id,
                accounting_qty AS qty_left,
                accounting_fact_qty AS fact_qty_left,
                accounting_uses_left AS uses_left,
                accounting_cost_left AS cost_left,
                uses_total,
                price_per_unit,
                producer_id,
                expiry_date
            FROM inventory_items
            WHERE inventory_id = ?
              AND batch_id IS NOT NULL
        )
        SELECT CASE WHEN EXISTS (
            SELECT 1
            FROM current_batches c
            FULL OUTER JOIN snapshot_batches s
                ON s.batch_id = c.batch_id
            WHERE c.batch_id IS NULL
               OR s.batch_id IS NULL
               OR ROW(
                   c.material_id,
                   c.qty_left,
                   c.fact_qty_left,
                   c.uses_left,
                   c.cost_left,
                   c.uses_total,
                   c.price_per_unit,
                   c.producer_id,
                   c.expiry_date
               ) IS DISTINCT FROM ROW(
                   s.material_id,
                   s.qty_left,
                   s.fact_qty_left,
                   s.uses_left,
                   s.cost_left,
                   s.uses_total,
                   s.price_per_unit,
                   s.producer_id,
                   s.expiry_date
               )
        ) THEN 1 ELSE 0 END AS stale
        SQL,
            [
                $inventory->store_id,
                $inventory->inventory_type,
                $inventory->id,
                $inventory->id,
            ]
        );

        if ((int) $result->stale === 1) {
            throw ValidationException::withMessages([
                'snapshot' =>
                    'Залишки складу змінилися. Необхідно повторити перерахунок.',
            ]);
        }
    }
}
