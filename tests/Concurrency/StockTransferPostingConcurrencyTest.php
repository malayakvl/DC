<?php

declare(strict_types=1);

namespace Tests\Concurrency;

use App\Models\User;
use App\Services\Inventory\InventoryDraftService;
use App\Services\StockTransfer\StockTransferDraftService;
use App\Services\StockTransfer\StockTransferPostingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ConcurrencyProcessRunner;
use Tests\Support\StorePostingConcurrencyTestCase;

final class StockTransferPostingConcurrencyTest extends StorePostingConcurrencyTestCase
{
    private const TRANSFER_WORKER =
        'tests/Support/StockTransferPostingConcurrencyWorker.php';

    private const STORE_WORKER =
        'tests/Support/StorePostingConcurrencyWorker.php';

    private array $transferFixture = [];
    private array $transferIds = [];
    private array $addedPermissions = [];
    private ?int $destinationId = null;
    private ?int $inventoryId = null;

    private function prepareTransferRaceFixture(): array
    {
        $f = $this->createPostingFixture();
        $this->transferFixture = $f;

        $this->assertSame(0, DB::transactionLevel());

        $clinicId = (int) $f['clinic_id'];
        DB::statement("SET search_path TO clinic_{$clinicId}, public, core");

        DB::transaction(function () use ($f): void {
            // Додаємо лише відсутні дозволи ролі тестового користувача.
            $roleId = (int) DB::table($this->clinicTable('clinic_filial_user'))
                ->where('clinic_id', $f['clinic_id'])
                ->where('filial_id', $f['filial_id'])
                ->where('user_id', $f['user_id'])
                ->sole()->role_id;

            foreach ([
                'stock-transfer-view',
                'stock-transfer-create',
                'stock-transfer-edit',
                'stock-transfer-post',
            ] as $permission) {
                $id = DB::table($this->clinicTable('permissions'))
                    ->where('name', $permission)
                    ->where('guard_name', 'web')
                    ->value('id');

                $this->assertNotNull($id, "Missing permission: {$permission}");

                $grant = [
                    'role_id' => $roleId,
                    'permission_id' => (int) $id,
                ];

                $inserted = DB::table($this->clinicTable('role_has_permissions'))
                    ->insertOrIgnore($grant);

                if ($inserted === 1) {
                    $this->addedPermissions[] = $grant;
                }
            }

            $this->destinationId = (int) DB::table($this->clinicTable('stores'))
                ->insertGetId([
                    'name' => 'Race Destination ' . Str::uuid(),
                    'clinic_id' => $f['clinic_id'],
                    'filial_id' => $f['filial_id'],
                    'user_id' => $f['user_id'],
                    'is_main' => false,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
        });

        $f['destination_id'] = $this->destinationId;
        $this->transferFixture = $f;

        // Обидві операції спочатку блокують склад відправлення.
        $this->assertGreaterThan((int) $f['store_id'], $this->destinationId);

        $this->assertTransferRaceBalance($f, (int) $f['store_id'], '20', '200');
        $this->assertTransferRaceBalance($f, $this->destinationId, '0', '0');

        return $f;
    }

    private function createTransferRaceDraft(
        array $f,
        int $from,
        int $to,
        string $quantity
    ): int {
        $user = User::findOrFail((int) $f['user_id']);
        $service = app(StockTransferDraftService::class);

        $id = $service->create(
            (int) $f['clinic_id'],
            (int) $f['filial_id'],
            $from,
            $to,
            $user
        );

        // Реєструємо ID до update для очищення навіть після помилки.
        $this->transferIds[] = $id;

        $service->update(
            (int) $f['clinic_id'],
            (int) $f['filial_id'],
            $id,
            $user,
            [
                'store_from_id' => $from,
                'store_to_id' => $to,
                'items' => [[
                    'material_id' => (int) $f['material_id'],
                    'fact_qty' => $quantity,
                ]],
            ]
        );

        $this->assertSame('draft', $this->transferRaceHeader($id)->status);
        $this->assertSame(0, $this->transferRaceMovements($id)->count());

        return $id;
    }

    private function postTransferRaceDocument(array $f, int $id): void
    {
        app(StockTransferPostingService::class)->post(
            (int) $f['clinic_id'],
            (int) $f['filial_id'],
            $id,
            User::findOrFail((int) $f['user_id'])
        );
    }

    private function transferRaceJob(array $f, int $id): array
    {
        return [
            'worker' => self::TRANSFER_WORKER,
            'payload' => [
                'kind' => 'stock_transfer',
                'clinic' => (int) $f['clinic_id'],
                'filial' => (int) $f['filial_id'],
                'user' => (int) $f['user_id'],
                'store' => (int) $f['store_id'],
                'document_id' => $id,
            ],
        ];
    }

    private function transferRaceStoreJob(array $f, string $kind, int $id, array $extra = []): array
    {
        return [
            'worker' => self::STORE_WORKER,
            'payload' => array_merge([
                'kind' => $kind,
                'clinic' => (int) $f['clinic_id'],
                'filial' => (int) $f['filial_id'],
                'user' => (int) $f['user_id'],
                'store' => (int) $f['store_id'],
                'document_id' => $id,
            ], $extra),
        ];
    }

    private function lockTransferRaceStore(array $f, int $storeId): void
    {
        DB::selectOne(
            'SELECT core.lock_store(CAST(? AS text), CAST(? AS bigint))',
            ["clinic_{$f['clinic_id']}", $storeId]
        );
    }

    private function assertTransferRaceWaitingOnStore(string $worker): void
    {
        DB::select('SELECT pg_stat_clear_snapshot()');

        $n = DB::selectOne(
            "SELECT count(*) AS n
             FROM pg_stat_activity a
             JOIN pg_locks waiting
               ON waiting.pid = a.pid
              AND waiting.locktype = 'advisory'
              AND NOT waiting.granted
             JOIN pg_locks held
               ON held.locktype = waiting.locktype
              AND held.database = waiting.database
              AND held.classid = waiting.classid
              AND held.objid = waiting.objid
              AND held.objsubid = waiting.objsubid
              AND held.granted
              AND held.pid = pg_backend_pid()
             WHERE a.datname = current_database()
               AND a.application_name = ?
               AND a.wait_event_type = 'Lock'
               AND a.wait_event = 'advisory'",
            [$worker]
        )->n;

        $this->assertSame(1, (int) $n, 'Worker must wait on the held store lock.');
    }

    private function assertTransferRaceWaitingOnWorker(string $waiting, string $blocking): void
    {
        DB::select('SELECT pg_stat_clear_snapshot()');

        $n = DB::selectOne(
            'SELECT count(*) AS n
             FROM pg_stat_activity a
             JOIN pg_stat_activity b
               ON b.pid = ANY(pg_blocking_pids(a.pid))
              AND b.datname = a.datname
             WHERE a.datname = current_database()
               AND a.application_name = ?
               AND b.application_name = ?',
            [$waiting, $blocking]
        )->n;

        $this->assertSame(1, (int) $n, 'Second worker must wait for the first document lock.');
    }

    /**
     * Стартуємо реальні незалежні процеси.
     * Перед commit перевіряємо блокування та незмінність складу.
     * Для повторного проведення другий worker очікує рядок документа.
     */
    private function runTransferRace(
        array $f,
        int $storeId,
        array $jobs,
        bool $sameDocument = false,
        ?callable $beforeRelease = null
    ): array {
        $this->assertSame(0, DB::transactionLevel());

        $before = $this->transferRaceStockSnapshot($f);
        $runner = new ConcurrencyProcessRunner();
        $success = false;

        try {
            DB::beginTransaction();
            $this->lockTransferRaceStore($f, $storeId);

            $names = [];

            foreach ($jobs as $job) {
                $name = $runner->start($job['worker'], $job['payload']);
                $names[] = $name;

                // Перший процес гарантовано доходить до блокування
                // до запуску наступного процесу.
                $runner->waitUntilBlocked($names);

                if ($sameDocument && count($names) === 2) {
                    $this->assertTransferRaceWaitingOnWorker($name, $names[0]);
                } else {
                    $this->assertTransferRaceWaitingOnStore($name);
                }
            }

            $this->assertSame($before, $this->transferRaceStockSnapshot($f));

            foreach ($jobs as $job) {
                if ($job['payload']['kind'] === 'stock_transfer') {
                    $id = (int) $job['payload']['document_id'];
                    $this->assertSame('draft', $this->transferRaceHeader($id)->status);
                    $this->assertSame(0, $this->transferRaceMovements($id)->count());
                }
            }

            if ($beforeRelease !== null) {
                $beforeRelease();
            }

            DB::commit();

            $results = $runner->collect();

            $this->assertCount(count($names), $results);

            $ordered = array_map(
                static fn (string $name): array => $results[$name],
                $names
            );

            $this->assertCount(
                count($names),
                array_unique(array_column($ordered, 'pid'))
            );

            $success = true;

            return $ordered;
        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            $runner->close($success);
        }
    }

    private function assertTransferRaceDecimal(string $expected, mixed $actual, int $scale = 4): void
    {
        $this->assertNotNull($actual);

        $this->assertSame(
            0,
            bccomp($expected, (string) $actual, $scale),
            "Expected {$expected}, actual {$actual}"
        );
    }

    private function transferRaceHeader(int $id): object
    {
        return DB::table($this->clinicTable('stock_transfers'))
            ->where('id', $id)->sole();
    }

    private function transferRaceMovements(int $id)
    {
        return DB::table($this->clinicTable('store_movements'))
            ->where('document_type', 'stock_transfer')
            ->where('document_id', $id);
    }

    private function transferRaceDocumentSnapshot(int $id): array
    {
        $items = DB::table($this->clinicTable('stock_transfer_items'))
            ->where('transfer_id', $id)
            ->orderBy('id')
            ->get();

        return [
            (array) $this->transferRaceHeader($id),
            $items->map(static fn ($row) => (array) $row)->all(),
            DB::table($this->clinicTable('stock_transfer_item_batches'))
                ->whereIn('transfer_item_id', $items->pluck('id'))
                ->orderBy('id')
                ->get()->map(static fn ($row) => (array) $row)->all(),
        ];
    }

    private function transferRaceStockSnapshot(array $f): array
    {
        $stores = [(int) $f['store_id'], (int) $f['destination_id']];
        $result = [];

        foreach (['store_balances', 'store_batches', 'store_movements'] as $table) {
            $query = DB::table($this->clinicTable($table))
                ->whereIn('store_id', $stores)
                ->where('material_id', $f['material_id']);

            if ($table === 'store_balances') {
                $query->orderBy('store_id')->orderBy('material_id');
            } else {
                $query->orderBy('id');
            }

            $result[$table] = $query->get()
                ->map(static fn ($row) => (array) $row)->all();
        }

        return $result;
    }

    private function assertTransferRaceBalance(array $f, int $storeId, string $qty, string $cost): void
    {
        $balance = DB::table($this->clinicTable('store_balances'))
            ->where('store_id', $storeId)
            ->where('material_id', $f['material_id'])
            ->first();

        $batches = DB::table($this->clinicTable('store_batches'))
            ->where('store_id', $storeId)
            ->where('material_id', $f['material_id']);

        if (bccomp($qty, '0', 4) > 0) {
            $this->assertNotNull($balance);
        }

        $this->assertTransferRaceDecimal($qty, $balance->fact_qty ?? '0');
        $this->assertTransferRaceDecimal($qty, (clone $batches)->sum('fact_qty_left'));
        $this->assertTransferRaceDecimal($cost, (clone $batches)->sum('cost_left'), 2);

        $this->assertFalse((clone $batches)->where(function ($q): void {
            $q->where('fact_qty_left', '<', 0)
                ->orWhere('qty_left', '<', 0)
                ->orWhere('cost_left', '<', 0);
        })->exists());
    }

    private function assertTransferRacePosted(
        array $f,
        int $id,
        int $from,
        int $to,
        string $quantity,
        string $cost
    ): void {
        $header = $this->transferRaceHeader($id);
        $this->assertSame('posted', $header->status);
        $this->assertSame((int) $f['user_id'], (int) $header->posted_by);
        $this->assertNotNull($header->posted_at);

        $item = DB::table($this->clinicTable('stock_transfer_items'))
            ->where('transfer_id', $id)->sole();

        $this->assertSame((int) $f['material_id'], (int) $item->material_id);
        $this->assertTransferRaceDecimal($quantity, $item->fact_qty);
        $this->assertTransferRaceDecimal($cost, $item->cost_amount, 2);

        $rows = $this->transferRaceMovements($id)->get();

        $this->assertCount(2, $rows);

        $out = $rows->where('direction', -1)->sole();
        $in = $rows->where('direction', 1)->sole();

        $this->assertSame($from, (int) $out->store_id);
        $this->assertSame($to, (int) $in->store_id);

        foreach ([$out, $in] as $row) {
            $this->assertSame((int) $f['material_id'], (int) $row->material_id);
            $this->assertSame((int) $item->id, (int) $row->transfer_item_id);
            $this->assertTransferRaceDecimal($quantity, $row->fact_qty);
            $this->assertTransferRaceDecimal($cost, $row->cost_amount, 2);
        }

        $this->assertTransferRaceDecimal((string) $out->qty, $in->qty);
        $this->assertTransferRaceDecimal((string) $item->qty, $out->qty);

        $child = DB::table($this->clinicTable('store_batches'))
            ->where('source_type', 'stock_transfer')
            ->where('source_id', $id)
            ->where('source_item_id', $item->id)
            ->sole();

        $this->assertSame($to, (int) $child->store_id);
        $this->assertSame((int) $out->batch_id, (int) $child->parent_batch_id);
        $this->assertSame((int) $child->id, (int) $in->batch_id);
        $this->assertTransferRaceDecimal($quantity, $child->fact_qty);
        $this->assertTransferRaceDecimal($cost, $child->cost_total, 2);
    }

    public static function competingTransfers(): array
    {
        return [
            'enough stock' => ['7', '7', 2, '6', '14'],
            'insufficient stock' => ['12', '12', 1, '8', '12'],
        ];
    }

    #[DataProvider('competingTransfers')]
    public function test_competing_transfers_recalculate_available_stock(
        string $firstQty,
        string $secondQty,
        int $postedCount,
        string $sourceLeft,
        string $destinationLeft
    ): void {
        $f = $this->prepareTransferRaceFixture();
        $from = (int) $f['store_id'];
        $to = (int) $f['destination_id'];

        $first = $this->createTransferRaceDraft($f, $from, $to, $firstQty);
        $second = $this->createTransferRaceDraft($f, $from, $to, $secondQty);

        $snapshots = [
            $first => $this->transferRaceDocumentSnapshot($first),
            $second => $this->transferRaceDocumentSnapshot($second),
        ];

        $results = $this->runTransferRace($f, $from, [
            $this->transferRaceJob($f, $first),
            $this->transferRaceJob($f, $second),
        ]);

        $this->assertCount(
            $postedCount,
            array_filter($results, static fn ($r) => $r['status'] === 'posted')
        );

        foreach ([[$first, $firstQty], [$second, $secondQty]] as $index => [$id, $qty]) {
            $result = $results[$index];

            if ($result['status'] === 'posted') {
                $this->assertTransferRacePosted($f, $id, $from, $to, $qty, bcmul($qty, '10', 2));
            } else {
                $this->assertSame('rejected', $result['status']);
                $this->assertArrayHasKey('items', $result['errors']);
                $this->assertSame($snapshots[$id], $this->transferRaceDocumentSnapshot($id));
                $this->assertSame(0, $this->transferRaceMovements($id)->count());
                $this->assertFalse(DB::table($this->clinicTable('store_batches'))
                    ->where('source_type', 'stock_transfer')
                    ->where('source_id', $id)->exists());
            }
        }

        $this->assertTransferRaceBalance($f, $from, $sourceLeft, bcmul($sourceLeft, '10', 2));
        $this->assertTransferRaceBalance($f, $to, $destinationLeft, bcmul($destinationLeft, '10', 2));
    }

    public function test_two_workers_cannot_post_the_same_transfer_twice(): void
    {
        $f = $this->prepareTransferRaceFixture();
        $from = (int) $f['store_id'];
        $to = (int) $f['destination_id'];
        $id = $this->createTransferRaceDraft($f, $from, $to, '7');

        [$first, $second] = $this->runTransferRace($f, $from, [
            $this->transferRaceJob($f, $id),
            $this->transferRaceJob($f, $id),
        ], sameDocument: true);

        $this->assertSame('posted', $first['status']);
        $this->assertSame('rejected', $second['status']);
        $this->assertSame(
            ['Переміщення проведено, оновлення заборонено.'],
            $second['errors']['transfer']
        );

        $this->assertTransferRacePosted($f, $id, $from, $to, '7', '70');
        $this->assertTransferRaceBalance($f, $from, '13', '130');
        $this->assertTransferRaceBalance($f, $to, '7', '70');
    }

    public function test_opposite_transfers_lock_stores_in_the_same_order(): void
    {
        $f = $this->prepareTransferRaceFixture();
        $from = (int) $f['store_id'];
        $to = (int) $f['destination_id'];

        // Реальне початкове переміщення: A=15, B=5.
        $seed = $this->createTransferRaceDraft($f, $from, $to, '5');
        $this->postTransferRaceDocument($f, $seed);

        $this->assertTransferRaceBalance($f, $from, '15', '150');
        $this->assertTransferRaceBalance($f, $to, '5', '50');

        $forward = $this->createTransferRaceDraft($f, $from, $to, '4');
        $reverse = $this->createTransferRaceDraft($f, $to, $from, '3');

        // Обидва мають чекати один і той самий менший ID складу.
        [$a, $b] = $this->runTransferRace($f, min($from, $to), [
            $this->transferRaceJob($f, $forward),
            $this->transferRaceJob($f, $reverse),
        ]);

        $this->assertSame('posted', $a['status']);
        $this->assertSame('posted', $b['status']);

        $this->assertTransferRacePosted($f, $forward, $from, $to, '4', '40');
        $this->assertTransferRacePosted($f, $reverse, $to, $from, '3', '30');

        $this->assertTransferRaceBalance($f, $from, '14', '140');
        $this->assertTransferRaceBalance($f, $to, '6', '60');
    }

    public function test_act_and_transfer_use_the_same_store_lock(): void
    {
        $f = $this->prepareTransferRaceFixture();
        $from = (int) $f['store_id'];
        $to = (int) $f['destination_id'];
        $transfer = $this->createTransferRaceDraft($f, $from, $to, '8');

        [$a, $b] = $this->runTransferRace($f, $from, [
            $this->transferRaceJob($f, $transfer),
            $this->transferRaceStoreJob($f, 'act', (int) $f['act_id'], [
                'rows' => $f['rows'],
            ]),
        ]);

        $this->assertSame('posted', $a['status']);
        $this->assertSame('posted', $b['status']);

        $this->assertTransferRacePosted($f, $transfer, $from, $to, '8', '80');

        $act = DB::table($this->clinicTable('acts'))
            ->where('id', $f['act_id'])->sole();
        $this->assertSame('posted', $act->status);
        $this->assertTransferRaceDecimal('160', $act->total_amount, 2);

        $movement = DB::table($this->clinicTable('store_movements'))
            ->where('document_type', 'act')
            ->where('document_id', $f['act_id'])->sole();

        $this->assertSame(-1, (int) $movement->direction);
        $this->assertSame($from, (int) $movement->store_id);
        $this->assertSame((int) $f['material_id'], (int) $movement->material_id);
        $this->assertTransferRaceDecimal('1', $movement->fact_qty);
        $this->assertTransferRaceDecimal('10', $movement->cost_amount, 2);

        $financial = DB::table($this->clinicTable('act_service_financials'))
            ->where('act_id', $f['act_id'])->sole();
        $this->assertTransferRaceDecimal('10', $financial->materials_cost, 2);
        $this->assertTransferRaceDecimal('150', $financial->gross_margin, 2);

        $this->assertTransferRaceBalance($f, $from, '11', '110');
        $this->assertTransferRaceBalance($f, $to, '8', '80');
    }

    private function transferRaceInventoryDocumentSnapshot(): array
    {
        $id = $this->inventoryId;

        return [
            (array) DB::table($this->clinicTable('inventories'))->where('id', $id)->sole(),
            DB::table($this->clinicTable('inventory_items'))->where('inventory_id', $id)
                ->orderBy('id')->get()->map(static fn ($row) => (array) $row)->all(),
            DB::table($this->clinicTable('inventory_materials'))->where('inventory_id', $id)
                ->orderBy('material_id')->get()->map(static fn ($row) => (array) $row)->all(),
        ];
    }

    public function test_inventory_rejects_stale_snapshot_after_transfer(): void
    {
        $f = $this->prepareTransferRaceFixture();
        $from = (int) $f['store_id'];
        $to = (int) $f['destination_id'];
        $transfer = $this->createTransferRaceDraft($f, $from, $to, '8');

        $service = app(InventoryDraftService::class);
        $this->inventoryId = $service->create(
            (int) $f['clinic_id'],
            (int) $f['filial_id'],
            $from,
            (int) $f['user_id'],
            'partial'
        );

        $service->addMaterials(
            (int) $f['clinic_id'],
            (int) $f['filial_id'],
            $this->inventoryId,
            [(int) $f['material_id']]
        );

        $item = DB::table($this->clinicTable('inventory_items'))
            ->where('inventory_id', $this->inventoryId)->sole();
        $this->assertTransferRaceDecimal('20', $item->accounting_fact_qty);

        $service->saveCounts(
            (int) $f['clinic_id'],
            (int) $f['filial_id'],
            $this->inventoryId,
            [['id' => (int) $item->id, 'actual_fact_qty' => '15.0000']]
        );

        $document = $this->transferRaceInventoryDocumentSnapshot();
        $expected = null;

        [$result] = $this->runTransferRace(
            $f,
            $from,
            [$this->transferRaceStoreJob($f, 'inventory', $this->inventoryId)],
            beforeRelease: function () use ($f, $transfer, $document, &$expected): void {
                $this->assertSame($document, $this->transferRaceInventoryDocumentSnapshot());

                // Поточна транзакція власноруч тримає lock складу.
                // Конкуруюча інвентаризація отримає його після commit.
                $this->postTransferRaceDocument($f, $transfer);
                $expected = $this->transferRaceStockSnapshot($f);
            }
        );

        $this->assertSame('rejected', $result['status']);
        $this->assertArrayHasKey('snapshot', $result['errors']);
        $this->assertSame($document, $this->transferRaceInventoryDocumentSnapshot());
        $this->assertNotNull($expected);
        $this->assertSame($expected, $this->transferRaceStockSnapshot($f));

        $this->assertSame(0, DB::table($this->clinicTable('store_movements'))
            ->where('document_type', 'inventory')
            ->where('document_id', $this->inventoryId)->count());

        $this->assertTransferRacePosted($f, $transfer, $from, $to, '8', '80');
        $this->assertTransferRaceBalance($f, $from, '12', '120');
        $this->assertTransferRaceBalance($f, $to, '8', '80');
    }

    protected function tearDown(): void
    {
        try {
            if ($this->transferFixture !== []) {
                $this->assertSame(
                    'dentalcare_concurrency_test',
                    DB::selectOne('SELECT current_database() AS name')->name
                );
                $this->assertSame(0, DB::transactionLevel());

                DB::transaction(function (): void {
                    if ($this->inventoryId !== null) {
                        DB::table($this->clinicTable('store_movements'))
                            ->where('document_type', 'inventory')
                            ->where('document_id', $this->inventoryId)->delete();

                        DB::table($this->clinicTable('inventory_items'))
                            ->where('inventory_id', $this->inventoryId)->delete();

                        DB::table($this->clinicTable('inventory_materials'))
                            ->where('inventory_id', $this->inventoryId)->delete();

                        DB::table($this->clinicTable('inventories'))
                            ->where('id', $this->inventoryId)->delete();
                    }

                    if ($this->transferIds !== []) {
                        $itemIds = DB::table($this->clinicTable('stock_transfer_items'))
                            ->whereIn('transfer_id', $this->transferIds)
                            ->pluck('id');

                        DB::table($this->clinicTable('store_movements'))
                            ->where('document_type', 'stock_transfer')
                            ->whereIn('document_id', $this->transferIds)->delete();

                        DB::table($this->clinicTable('stock_transfer_item_batches'))
                            ->whereIn('transfer_item_id', $itemIds)->delete();

                        // Дочірні партії видаляємо першими.
                        $batchIds = DB::table($this->clinicTable('store_batches'))
                            ->where('source_type', 'stock_transfer')
                            ->whereIn('source_id', $this->transferIds)
                            ->orderByDesc('id')->pluck('id');

                        foreach ($batchIds as $batchId) {
                            DB::table($this->clinicTable('store_batches'))
                                ->where('id', $batchId)->delete();
                        }

                        DB::table($this->clinicTable('stock_transfer_items'))
                            ->whereIn('id', $itemIds)->delete();

                        DB::table($this->clinicTable('stock_transfers'))
                            ->whereIn('id', $this->transferIds)->delete();
                    }

                    if ($this->destinationId !== null) {
                        // Склад створений тільки цим тестом.
                        DB::table($this->clinicTable('store_balances'))
                            ->where('store_id', $this->destinationId)->delete();

                        DB::table($this->clinicTable('store_material_settings'))
                            ->where('store_id', $this->destinationId)->delete();

                        DB::table($this->clinicTable('stores'))
                            ->where('id', $this->destinationId)->delete();
                    }

                    foreach ($this->addedPermissions as $grant) {
                        DB::table($this->clinicTable('role_has_permissions'))
                            ->where('role_id', $grant['role_id'])
                            ->where('permission_id', $grant['permission_id'])
                            ->delete();
                    }
                });
            }
        } finally {
            parent::tearDown();
        }
    }
}
