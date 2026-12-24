<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\Inventory;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

class InventoryDraftService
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

    // Викликати лише під блокуванням складу в транзакції.
    private function lastMovementId(int $storeId): int
    {
        return (int) (DB::table('store_movements')
            ->where('store_id', $storeId)
            ->max('id') ?? 0);
    }

    private function lastMovementIdsByMaterial(
        int $storeId,
        array $materialIds
    ): array {
        return DB::table('store_movements')
            ->where('store_id', $storeId)
            ->whereIn('material_id', $materialIds)
            ->selectRaw('material_id, MAX(id) AS movement_id')
            ->groupBy('material_id')
            ->pluck('movement_id', 'material_id')
            ->all();
    }

    private function nextInventoryId(
        string $schema
    ): int {
        $result = DB::selectOne(
            "SELECT nextval(
                pg_get_serial_sequence(?, 'id')::regclass
            ) AS id",
            ["{$schema}.inventories"]
        );

        if (!$result || (int) $result->id <= 0) {
            throw new LogicException(
                'Не вдалося отримати номер інвентаризації.'
            );
        }

        return (int) $result->id;
    }

    private function generateDocumentNumber(
        int $inventoryId,
        string $date
    ): string {
        return \Carbon\Carbon::parse($date)
                ->format('dmy')
            . '-'
            . str_pad(
                (string) $inventoryId,
                7,
                '0',
                STR_PAD_LEFT
            );
    }

    public function create(
        int $clinicId,
        int $filialId,
        int $storeId,
        int $userId,
        string $inventoryType,
        ?string $comment = null
    ): int {
        return DB::transaction(function () use (
            $clinicId,
            $filialId,
            $storeId,
            $userId,
            $inventoryType,
            $comment
        ): int {
            $schema = $this->ensureClinicContext(
                $clinicId
            );

            if (!in_array(
                $inventoryType,
                [
                    Inventory::TYPE_FULL,
                    Inventory::TYPE_PARTIAL,
                ],
                true
            )) {
                throw ValidationException::withMessages([
                    'inventory_type' =>
                        'Некоректний тип інвентаризації.',
                ]);
            }

            $this->ensureStoreContext(
                $clinicId,
                $filialId,
                $storeId
            );

            $this->lockStore(
                $schema,
                $storeId
            );

            $inventoryId = $this->nextInventoryId(
                $schema
            );

            // Фактичний час після отримання
            // блокування складу.

            $timestamp = DB::selectOne(
                'SELECT clock_timestamp()::timestamp AS value'
            )->value;

            DB::table('inventories')->insert([
                'id' => $inventoryId,
                'filial_id' => $filialId,
                'store_id' => $storeId,

                'document_number' =>
                    $this->generateDocumentNumber(
                        $inventoryId,
                        $timestamp
                    ),

                'document_date' => $timestamp,
                'inventory_type' => $inventoryType,
                'status' => Inventory::STATUS_DRAFT,

                'snapshot_at' =>
                    $inventoryType === Inventory::TYPE_FULL
                        ? $timestamp
                        : null,

                'snapshot_movement_id' =>
                    $inventoryType === Inventory::TYPE_FULL
                        ? $this->lastMovementId($storeId)
                        : null,

                'comment' => $comment,
                'created_by' => $userId,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);

            if ($inventoryType === Inventory::TYPE_FULL) {
                $this->createSnapshot(
                    $inventoryId,
                    $storeId,
                    $timestamp
                );
            }

            return $inventoryId;
        });
    }

    private function createSnapshot(
        int $inventoryId,
        int $storeId,
        string $timestamp,
        ?array $materialIds = null
    ): void {
        $query = DB::table('store_batches')
            ->where('store_id', $storeId)
            ->where('fact_qty_left', '>', 0);

        if ($materialIds !== null) {
            $query->whereIn('material_id', $materialIds);
        }

        $query->chunkById(
            500,
            function ($batches) use (
                $inventoryId,
                $timestamp
            ): void {
                $rows = [];

                foreach ($batches as $batch) {
                    $rows[] = [
                        'inventory_id' => $inventoryId,
                        'material_id' => $batch->material_id,
                        'batch_id' => $batch->id,
                        'producer_id' => $batch->producer_id,
                        'expiry_date' => $batch->expiry_date,

                        'accounting_qty' => $batch->qty_left,
                        'accounting_fact_qty' => $batch->fact_qty_left,
                        'accounting_uses_left' => $batch->uses_left,
                        'accounting_cost_left' => $batch->cost_left,

                        'actual_qty' => null,
                        'actual_fact_qty' => null,

                        'price_per_unit' => $batch->price_per_unit,
                        'cost_amount' => '0.00',

                        'instrument_state' => null,
                        'uses_total' => $batch->uses_total,
                        'uses_left' => $batch->uses_left,

                        'created_at' => $timestamp,
                        'updated_at' => $timestamp,
                    ];
                }

                DB::table('inventory_items')->insert($rows);
            },
            'id'
        );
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

    public function addMaterials(
        int $clinicId,
        int $filialId,
        int $inventoryId,
        array $materialIds
    ): int {
        return DB::transaction(function () use (
            $clinicId,
            $filialId,
            $inventoryId,
            $materialIds
        ): int {
            $schema = $this->ensureClinicContext($clinicId);

            $inventory = $this->lockDraftInventory(
                $inventoryId,
                $filialId
            );

            if (
                $inventory->inventory_type
                !== Inventory::TYPE_PARTIAL
            ) {
                throw ValidationException::withMessages([
                    'inventory_type' =>
                        'Вибір матеріалів доступний лише для часткової інвентаризації.',
                ]);
            }

            $this->ensureStoreContext(
                $clinicId,
                $filialId,
                (int) $inventory->store_id
            );

            $this->lockStore(
                $schema,
                (int) $inventory->store_id
            );

            // Перевірка переданих ідентифікаторів.

            foreach ($materialIds as $materialId) {
                if (
                    (!is_int($materialId) && !is_string($materialId))
                    || (is_string($materialId) && !preg_match('/^[1-9][0-9]*$/D', $materialId))
                    || filter_var(
                        $materialId,
                        FILTER_VALIDATE_INT,
                        ['options' => ['min_range' => 1]]
                    ) === false
                ) {
                    throw ValidationException::withMessages([
                        'materials' =>
                            'Некоректний ідентифікатор матеріалу.',
                    ]);
                }
            }

            $materialIds = array_values(
                array_unique(
                    array_map('intval', $materialIds)
                )
            );

            if (empty($materialIds)) {
                throw ValidationException::withMessages([
                    'materials' => 'Не обрано жодного матеріалу.',
                ]);
            }

            $existingMaterials = DB::table('materials')
                ->whereIn('id', $materialIds)
                ->count();

            if ($existingMaterials !== count($materialIds)) {
                throw ValidationException::withMessages([
                    'materials' =>
                        'Один або декілька матеріалів не знайдено.',
                ]);
            }

            if (DB::table('materials')
                ->whereIn('id', $materialIds)
                ->where('is_kit', true)
                ->exists()) {
                throw ValidationException::withMessages([
                    'materials' => 'Комплекти не підлягають інвентаризації. Оберіть їх фізичні компоненти.',
                ]);
            }

            // Не дозволяємо продовжувати роботу
            // із застарілим знімком.

            $this->ensureSnapshotIsCurrent($inventory);

            // Визначаємо матеріали, які ще не додані.

            $selectedIds = DB::table('inventory_materials')
                ->where('inventory_id', $inventoryId)
                ->pluck('material_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            $newIds = array_values(
                array_diff($materialIds, $selectedIds)
            );

            if (empty($newIds)) {
                return 0;
            }

            $timestamp = DB::selectOne(
                'SELECT clock_timestamp()::timestamp AS value'
            )->value;

            // Фіксуємо область інвентаризації,
            // навіть якщо матеріал не має залишків.

            foreach (array_chunk($newIds, 500) as $chunk) {
                $movementIds = $this->lastMovementIdsByMaterial(
                    (int) $inventory->store_id,
                    $chunk
                );

                $rows = array_map(
                    static fn (int $materialId): array => [
                        'inventory_id' => $inventoryId,
                        'material_id' => $materialId,
                        'snapshot_at' => $timestamp,
                        'snapshot_movement_id' =>
                            (int) ($movementIds[$materialId] ?? 0),
                        'created_at' => $timestamp,
                    ],
                    $chunk
                );

                DB::table('inventory_materials')->insert($rows);
            }

            // Створюємо знімок лише нових матеріалів.

            $this->createSnapshot(
                $inventoryId,
                (int) $inventory->store_id,
                $timestamp,
                $newIds
            );

            // Початковий час знімка документа
            // надалі не змінюємо.

            DB::table('inventories')
                ->where('id', $inventoryId)
                ->update([
                    'snapshot_at' =>
                        $inventory->snapshot_at ?? $timestamp,

                    'updated_at' => $timestamp,
                ]);

            return count($newIds);
        });
    }

    /** Збереження фактичного перерахунку існуючих партій. */
    public function saveCounts(
        int $clinicId,
        int $filialId,
        int $inventoryId,
        array $items
    ): int {
        return DB::transaction(function () use (
            $clinicId, $filialId, $inventoryId, $items
        ): int {
            $schema = $this->ensureClinicContext($clinicId);
            $inventory = $this->lockDraftInventory($inventoryId, $filialId);
            $storeId = (int) $inventory->store_id;
            $this->ensureStoreContext($clinicId, $filialId, $storeId);
            $this->lockStore($schema, $storeId);
            $this->ensureSnapshotIsCurrent($inventory);

            if (empty($items) || !array_is_list($items)) {
                throw ValidationException::withMessages([
                    'items' => 'Не передано рядки перерахунку.',
                ]);
            }

            $counts = [];
            foreach ($items as $item) {
                if (!is_array($item)
                    || !array_key_exists('id', $item)
                    || !array_key_exists('actual_fact_qty', $item)
                    || array_diff(array_keys($item), ['id', 'actual_fact_qty'])) {
                    throw ValidationException::withMessages([
                        'items' => 'Некоректний рядок перерахунку.',
                    ]);
                }
                $id = $item['id'];
                if ((!is_int($id) && !is_string($id))
                    || (is_string($id) && !preg_match('/^[1-9][0-9]*$/D', $id))
                    || filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
                    throw ValidationException::withMessages([
                        'items' => 'Некоректний ідентифікатор рядка.',
                    ]);
                }
                $id = (int) $id;
                if (array_key_exists($id, $counts)) {
                    throw ValidationException::withMessages([
                        'items' => 'Рядок перерахунку передано повторно.',
                    ]);
                }
                $qty = $item['actual_fact_qty'];
                if ($qty !== null && ((!is_string($qty) && !is_int($qty))
                    || !preg_match('/^\d{1,8}(?:\.\d{1,4})?$/D', (string) $qty))) {
                    throw ValidationException::withMessages([
                        'actual_fact_qty' => 'Некоректна фактична кількість.',
                    ]);
                }
                $counts[$id] = $qty === null ? null : bcadd((string) $qty, '0', 4);
            }

            $allocator = app(BatchAllocationService::class);
            $timestamp = DB::selectOne('SELECT clock_timestamp()::timestamp AS value')->value;
            foreach (array_chunk(array_keys($counts), 500) as $ids) {
                $rows = DB::table('inventory_items as i')
                    ->join('store_batches as b', 'b.id', '=', 'i.batch_id')
                    ->where('i.inventory_id', $inventoryId)
                    ->where('b.store_id', $storeId)
                    ->whereColumn('i.material_id', 'b.material_id')
                    ->whereIn('i.id', $ids)
                    ->select('b.*', 'i.id as inventory_item_id')
                    ->get();

                if ($rows->count() !== count($ids)) {
                    throw ValidationException::withMessages([
                        'items' => 'Рядок не належить інвентаризації або не має облікової партії.',
                    ]);
                }

                foreach ($rows as $row) {
                    $actual = $counts[(int) $row->inventory_item_id];
                    $actualQty = null;
                    $cost = '0.00';
                    if ($actual !== null) {
                        $batch = (array) $row;
                        foreach (['id', 'store_id', 'material_id'] as $key) {
                            $batch[$key] = (int) $batch[$key];
                        }
                        foreach (['qty', 'qty_left', 'fact_qty', 'fact_qty_left', 'cost_total', 'cost_left', 'price_per_unit', 'uses_total', 'uses_left'] as $key) {
                            $batch[$key] = $batch[$key] === null ? null : (string) $batch[$key];
                        }
                        $allocation = $allocator->allocateBatchShortage($batch, $actual);
                        $actualQty = $allocation['qty_left'] ?? $batch['qty_left'];
                        $cost = $allocation['cost_amount'] ?? '0.00';
                    }
                    DB::table('inventory_items')
                        ->where('inventory_id', $inventoryId)
                        ->where('id', $row->inventory_item_id)
                        ->update([
                            'actual_qty' => $actualQty,
                            'actual_fact_qty' => $actual,
                            'cost_amount' => $cost,
                            'updated_at' => $timestamp,
                        ]);
                }
            }

            DB::table('inventories')->where('id', $inventoryId)
                ->update(['updated_at' => $timestamp]);

            return count($counts);
        });
    }
}
