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

    private function surplusError(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    private function surplusId(mixed $value, string $field): int
    {
        if ((!is_int($value) && !is_string($value))
            || !preg_match('/^[1-9][0-9]*$/D', (string) $value)
            || filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
            $this->surplusError($field, 'Некоректний ідентифікатор.');
        }
        return (int) $value;
    }

    private function surplusDecimal(mixed $value, string $field, int $digits, int $scale): string
    {
        if ((!is_string($value) && !is_int($value))
            || !preg_match('/^\d{1,' . $digits . '}(?:\.\d{1,' . $scale . '})?$/D', (string) $value)) {
            $this->surplusError($field, 'Некоректне числове значення.');
        }
        return bcadd((string) $value, '0', $scale);
    }

    /** Insert or replace surplus rows; omitted rows are unchanged. Returns row IDs in input order. */
    public function saveSurplus(int $clinicId, int $filialId, int $inventoryId, array $items): array
    {
        return DB::transaction(function () use ($clinicId, $filialId, $inventoryId, $items): array {
            $schema = $this->ensureClinicContext($clinicId);
            $inventory = $this->lockDraftInventory($inventoryId, $filialId);
            $storeId = (int) $inventory->store_id;
            $this->ensureStoreContext($clinicId, $filialId, $storeId);
            $this->lockStore($schema, $storeId);
            $this->ensureSnapshotIsCurrent($inventory);
            if (!$items || !array_is_list($items)) {
                $this->surplusError('items', 'Не передано рядки надлишків.');
            }
            $timestamp = DB::selectOne('SELECT clock_timestamp()::timestamp AS value')->value;
            $ids = [];
            $seen = [];
            foreach ($items as $item) {
                if (!is_array($item) || array_diff(array_keys($item), [
                    'id', 'material_id', 'actual_qty', 'actual_fact_qty', 'cost_amount',
                    'producer_id', 'expiry_date', 'instrument_state', 'uses_left', 'comment',
                ])) {
                    $this->surplusError('items', 'Некоректний рядок надлишку.');
                }
                $id = isset($item['id']) ? $this->surplusId($item['id'], 'id') : null;
                if ($id !== null) {
                    if (isset($seen[$id])) {
                        $this->surplusError('items', 'Рядок передано повторно.');
                    }
                    $seen[$id] = true;
                    if (!DB::table('inventory_items')->where('inventory_id', $inventoryId)
                        ->where('id', $id)->whereNull('batch_id')->exists()) {
                        $this->surplusError('id', 'Рядок надлишку не знайдено.');
                    }
                }
                $materialId = $this->surplusId($item['material_id'] ?? null, 'material_id');
                $material = DB::table('materials')->where('id', $materialId)->sharedLock()->first();
                if (!$material || $material->is_kit) {
                    $this->surplusError('material_id', 'Оберіть фізичний матеріал.');
                }
                if ($inventory->inventory_type === Inventory::TYPE_PARTIAL
                    && !DB::table('inventory_materials')->where('inventory_id', $inventoryId)
                        ->where('material_id', $materialId)->exists()) {
                    $this->surplusError('material_id', 'Матеріал не входить до області інвентаризації.');
                }
                $qty = $this->surplusDecimal($item['actual_qty'] ?? null, 'actual_qty', 8, 4);
                $fact = $this->surplusDecimal($item['actual_fact_qty'] ?? null, 'actual_fact_qty', 8, 4);
                $cost = $this->surplusDecimal($item['cost_amount'] ?? null, 'cost_amount', 14, 2);
                if (bccomp($qty, '0', 4) <= 0 || bccomp($fact, '0', 4) <= 0) {
                    $this->surplusError('actual_fact_qty', 'Кількість надлишку має бути додатною.');
                }
                $state = $item['instrument_state'] ?? null;
                $requestedUses = $item['uses_left'] ?? null;
                $total = $left = null;
                $instrument = (bool) $material->is_instrument;
                if ($instrument) {
                    $norm = $this->surplusDecimal($material->expected_uses === null ? null : (string) $material->expected_uses, 'uses_left', 8, 4);
                    if (bccomp($norm, '0', 4) <= 0 || bccomp($norm, bcadd($norm, '0', 0), 4) !== 0
                        || bccomp($fact, bcadd($fact, '0', 0), 4) !== 0
                        || !in_array($state, ['new', 'known', 'unknown'], true)) {
                        $this->surplusError('instrument_state', 'Некоректний стан або ресурс інструмента.');
                    }
                    if (bccomp($fact, '10000', 4) > 0) {
                        $this->surplusError('actual_fact_qty', 'Не більше 10000 інструментів у рядку.');
                    }
                    if ($state !== 'new' && bccomp($fact, '1', 4) !== 0) {
                        $this->surplusError('actual_fact_qty', 'Вживаний інструмент вводиться окремим рядком.');
                    }
                    if ($state === 'known') {
                        $left = $this->surplusDecimal($requestedUses, 'uses_left', 8, 4);
                        if (bccomp($left, $norm, 4) > 0 || bccomp($left, bcadd($left, '0', 0), 4) !== 0) {
                            $this->surplusError('uses_left', 'Некоректний залишковий ресурс.');
                        }
                        $total = bccomp($left, '0', 4) === 0 ? $norm : $left;
                    } else {
                        $total = $norm;
                        $left = $state === 'new' ? $norm : '0.0000';
                        if ($requestedUses !== null && bccomp($this->surplusDecimal($requestedUses, 'uses_left', 8, 4), $left, 4) !== 0) {
                            $this->surplusError('uses_left', 'Ресурс не відповідає стану інструмента.');
                        }
                    }
                    if (bccomp($left, '0', 4) === 0 && bccomp($cost, '0', 2) !== 0) {
                        $this->surplusError('cost_amount', 'Інструмент без ресурсу має нульову вартість.');
                    }
                } elseif ($state !== null || $requestedUses !== null) {
                    $this->surplusError('instrument_state', 'Матеріал не має ресурсу інструмента.');
                }
                $producer = $material->producer_id;
                if (isset($item['producer_id']) && $this->surplusId($item['producer_id'], 'producer_id') !== (int) $producer) {
                    $this->surplusError('producer_id', 'Виробник має відповідати картці матеріалу.');
                }
                $expiry = $item['expiry_date'] ?? null;
                if ($expiry !== null && (!is_string($expiry) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $expiry, $date)
                    || !checkdate((int) $date[2], (int) $date[3], (int) $date[1]))) {
                    $this->surplusError('expiry_date', 'Некоректна дата придатності.');
                }
                $comment = $item['comment'] ?? null;
                if ($comment !== null && (!is_string($comment) || str_contains($comment, "\0"))) {
                    $this->surplusError('comment', 'Некоректний коментар.');
                }
                // Validate the exact future split with the same calculator as posting.
                try {
                    $calculated = DB::transaction(fn () => DB::selectOne(
                        'SELECT ROUND(SUM(cost_total) / SUM(fact_qty), 8)::text AS price, COUNT(*) AS parts
                         FROM core.calculate_batch_parts(CAST(? AS numeric), CAST(? AS numeric), CAST(? AS numeric), CAST(? AS boolean), CAST(? AS numeric), CAST(? AS numeric))',
                        [$qty, $fact, $cost, $instrument ? 'true' : 'false', $total, $left]
                    ));
                } catch (\Illuminate\Database\QueryException $e) {
                    if ((string) $e->getCode() !== 'P0001') {
                        throw $e;
                    }
                    $this->surplusError('items', 'Некоректні параметри формування партій.');
                }
                $row = [
                    'material_id' => $materialId, 'batch_id' => null,
                    'producer_id' => $producer, 'expiry_date' => $expiry,
                    'accounting_qty' => '0.0000', 'accounting_fact_qty' => '0.0000',
                    'accounting_uses_left' => null, 'accounting_cost_left' => '0.00',
                    'actual_qty' => $qty, 'actual_fact_qty' => $fact,
                    'price_per_unit' => $calculated->price, 'cost_amount' => $cost,
                    'instrument_state' => $state, 'uses_total' => $total, 'uses_left' => $left,
                    'comment' => $comment, 'updated_at' => $timestamp,
                ];
                if ($id === null) {
                    $id = DB::table('inventory_items')->insertGetId($row + [
                        'inventory_id' => $inventoryId, 'created_at' => $timestamp,
                    ]);
                } else {
                    DB::table('inventory_items')->where('inventory_id', $inventoryId)
                        ->where('id', $id)->whereNull('batch_id')->update($row);
                }
                $ids[] = (int) $id;
                DB::table('inventory_materials')->where('inventory_id', $inventoryId)
                    ->where('material_id', $materialId)->update(['empty_confirmed_at' => null]);
            }
            DB::table('inventories')->where('id', $inventoryId)->update(['updated_at' => $timestamp]);
            DB::table('inventories')->where('id', $inventoryId)->update(['empty_confirmed_at' => null]);
            return $ids;
        });
    }

    public function deleteSurplus(int $clinicId, int $filialId, int $inventoryId, int $itemId): void
    {
        DB::transaction(function () use ($clinicId, $filialId, $inventoryId, $itemId): void {
            $schema = $this->ensureClinicContext($clinicId);
            $inventory = $this->lockDraftInventory($inventoryId, $filialId);
            $storeId = (int) $inventory->store_id;
            $this->ensureStoreContext($clinicId, $filialId, $storeId);
            $this->lockStore($schema, $storeId);
            $this->ensureSnapshotIsCurrent($inventory);
            if (DB::table('inventory_items')->where('inventory_id', $inventoryId)
                ->where('id', $itemId)->whereNull('batch_id')->delete() !== 1) {
                $this->surplusError('id', 'Рядок надлишку не знайдено.');
            }
            DB::table('inventories')->where('id', $inventoryId)->update([
                'updated_at' => DB::selectOne('SELECT clock_timestamp()::timestamp AS value')->value,
            ]);
        });
    }

    /** Повторний перерахунок: повна заміна знімка чернетки. */
    public function recount(int $clinicId, int $filialId, int $inventoryId): void
    {
        DB::transaction(function () use ($clinicId, $filialId, $inventoryId): void {
            $schema = $this->ensureClinicContext($clinicId);
            $inventory = $this->lockDraftInventory($inventoryId, $filialId);
            $storeId = (int) $inventory->store_id;
            $this->ensureStoreContext($clinicId, $filialId, $storeId);
            $this->lockStore($schema, $storeId);

            // Застарілий знімок тут допустимий: саме його замінюємо.
            $timestamp = DB::selectOne(
                'SELECT clock_timestamp()::timestamp AS value'
            )->value;
            $isFull = $inventory->inventory_type === Inventory::TYPE_FULL;
            $materialIds = $isFull ? null : DB::table('inventory_materials')
                ->where('inventory_id', $inventoryId)
                ->orderBy('material_id')
                ->pluck('material_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            // Видаляємо також надлишки та результати попереднього підрахунку.
            DB::table('inventory_items')->where('inventory_id', $inventoryId)->delete();

            if ($isFull) {
                $this->createSnapshot($inventoryId, $storeId, $timestamp);
            } else {
                foreach (array_chunk($materialIds, 500) as $chunk) {
                    $movementIds = $this->lastMovementIdsByMaterial($storeId, $chunk);
                    foreach ($chunk as $materialId) {
                        DB::table('inventory_materials')
                            ->where('inventory_id', $inventoryId)
                            ->where('material_id', $materialId)
                            ->update([
                                'snapshot_at' => $timestamp,
                                'snapshot_movement_id' => (int) ($movementIds[$materialId] ?? 0),
                                'empty_confirmed_at' => null,
                            ]);
                    }
                    $this->createSnapshot($inventoryId, $storeId, $timestamp, $chunk);
                }
            }

            DB::table('inventories')->where('id', $inventoryId)->update([
                'snapshot_at' => ($isFull || $materialIds !== []) ? $timestamp : null,
                'snapshot_movement_id' => $isFull ? $this->lastMovementId($storeId) : null,
                'empty_confirmed_at' => null,
                'updated_at' => $timestamp,
            ]);
        });
    }
    /** Підтвердження фактичної відсутності залишків. */
    public function confirmEmpty(
        int $clinicId,
        int $filialId,
        int $inventoryId,
        ?int $materialId = null
    ): void {
        DB::transaction(function () use ($clinicId, $filialId, $inventoryId, $materialId): void {
            $schema = $this->ensureClinicContext($clinicId);
            $inventory = $this->lockDraftInventory($inventoryId, $filialId);
            $storeId = (int) $inventory->store_id;
            $this->ensureStoreContext($clinicId, $filialId, $storeId);
            $this->lockStore($schema, $storeId);
            $this->ensureSnapshotIsCurrent($inventory);

            $isFull = $inventory->inventory_type === Inventory::TYPE_FULL;
            $items = DB::table('inventory_items')->where('inventory_id', $inventoryId);
            if ($isFull) {
                if ($materialId !== null || $inventory->snapshot_at === null) {
                    $this->surplusError('material_id', 'Підтвердження має стосуватися всього складу.');
                }
            } else {
                if ($materialId === null || !DB::table('inventory_materials')
                    ->where('inventory_id', $inventoryId)->where('material_id', $materialId)->exists()) {
                    $this->surplusError('material_id', 'Матеріал не входить до області інвентаризації.');
                }
                $items->where('material_id', $materialId);
            }
            if ($items->exists()) {
                $this->surplusError('items', 'Є облікові залишки або надлишки. Підтвердження порожнього залишку неможливе.');
            }
            $timestamp = DB::selectOne('SELECT clock_timestamp()::timestamp AS value')->value;
            if (!$isFull) {
                DB::table('inventory_materials')->where('inventory_id', $inventoryId)
                    ->where('material_id', $materialId)->update(['empty_confirmed_at' => $timestamp]);
            }
            $header = ['updated_at' => $timestamp];
            if ($isFull) {
                $header['empty_confirmed_at'] = $timestamp;
            }
            DB::table('inventories')->where('id', $inventoryId)->update($header);
        });
    }
}
