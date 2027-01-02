<?php

declare(strict_types=1);

namespace Tests\Concurrency;

use App\Models\User;
use App\Services\OutgoingInvoice\OutgoingInvoiceDraftService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ConcurrencyProcessRunner;
use Tests\Support\ConcurrencyTestCase;

final class OutgoingInvoicePostingConcurrencyTest extends ConcurrencyTestCase
{
    private const WORKER = 'tests/Support/OutgoingInvoicePostingConcurrencyWorker.php';
    private const CLINIC_ID = 1;

    private array $fixture = [];
    private ?string $originalSearchPath = null;

    private function schema(): string
    {
        return 'clinic_' . self::CLINIC_ID;
    }

    private function table(string $table): string
    {
        return $this->schema() . '.' . $table;
    }

    /**
     * Окремі користувачі, філія, роль, склад і товар.
     * Фікстура комітиться до запуску незалежних процесів.
     * Наявний запас створюємо як узгоджену пару batch + balance.
     */
    private function prepareFixture(int $quantity): array
    {
        $this->assertSame(0, DB::transactionLevel());
        $this->assertSame(
            'dentalcare_concurrency_test',
            DB::selectOne('SELECT current_database() AS name')->name
        );
        $this->assertTrue(
            DB::table('core.clinics')->where('id', self::CLINIC_ID)->exists()
        );

        $this->originalSearchPath = DB::selectOne('SHOW search_path')->search_path;
        DB::statement("SET search_path TO {$this->schema()}, public, core");

        $this->fixture = DB::transaction(function () use ($quantity): array {
            $token = (string) Str::uuid();

            $template = DB::table($this->table('materials'))
                ->orderBy('id')->first();
            $this->assertNotNull($template);

            $unit = (int) DB::table($this->table('units'))->orderBy('id')->value('id');
            $currency = (int) DB::table($this->table('currencies'))->where('name', 'UAH')->value('id');
            $tax = (int) DB::table($this->table('taxes'))->where('rate', 20)->value('id');

            $this->assertGreaterThan(0, $unit);
            $this->assertGreaterThan(0, $currency);
            $this->assertGreaterThan(0, $tax);

            $filial = (int) DB::table($this->table('clinic_filials'))->insertGetId([
                'name' => "Retail Race Filial {$token}",
                'clinic_id' => self::CLINIC_ID,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $role = (int) DB::table($this->table('roles'))->insertGetId([
                'name' => "retail-race-{$token}",
                'guard_name' => 'web',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach (['invoice-outgoing-create', 'invoice-outgoing-post'] as $permission) {
                $permissionId = DB::table($this->table('permissions'))
                    ->where('name', $permission)
                    ->where('guard_name', 'web')
                    ->value('id');

                $this->assertNotNull($permissionId, "Missing permission: {$permission}");

                DB::table($this->table('role_has_permissions'))->insert([
                    'permission_id' => $permissionId,
                    'role_id' => $role,
                ]);
            }

            $users = [];

            foreach ([1, 2] as $index) {
                $user = (int) DB::table('core.users')->insertGetId([
                    'name' => "Race Employee {$index}",
                    'first_name' => 'Race',
                    'last_name' => "Employee {$index}",
                    'email' => "retail-race-{$token}-{$index}@example.test",
                    'password' => Hash::make(Str::random(32)),
                    'locale' => 'uk',
                    'email_verified_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $users[] = $user;

                DB::table('core.clinic_user')->insert([
                    'clinic_id' => self::CLINIC_ID,
                    'user_id' => $user,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                DB::table($this->table('clinic_filial_user'))->insert([
                    'clinic_id' => self::CLINIC_ID,
                    'filial_id' => $filial,
                    'user_id' => $user,
                    'role_id' => $role,
                    'in_scheduler' => false,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $store = (int) DB::table($this->table('stores'))->insertGetId([
                'name' => "Retail Race Store {$token}",
                'clinic_id' => self::CLINIC_ID,
                'filial_id' => $filial,
                'user_id' => $users[0],
                'is_main' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $material = (int) DB::table($this->table('materials'))->insertGetId([
                'name' => "Retail Race Material {$token}",
                'category_id' => $template->category_id,
                'producer_id' => $template->producer_id,
                'unit_id' => $unit,
                'weightunit_id' => $unit,
                'weight' => 1,
                'price' => 100,
                'retail_price' => 150,
                'price_per_unit' => 100,
                'percent' => 50,
                'is_retail' => true,
                'is_instrument' => false,
                'is_kit' => false,
                'expected_uses' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $date = now()->toDateString();
            $cost = bcmul((string) $quantity, '100', 2);

            $batch = (int) DB::table($this->table('store_batches'))->insertGetId([
                'store_id' => $store,
                'material_id' => $material,
                'arrived_at' => $date,
                'expiry_date' => null,
                'qty' => $quantity,
                'qty_left' => $quantity,
                'fact_qty' => $quantity,
                'fact_qty_left' => $quantity,
                'price_per_unit' => '100.00000000',
                'cost_total' => $cost,
                'cost_left' => $cost,
                'uses_total' => null,
                'uses_left' => null,
            ]);

            DB::table($this->table('store_balances'))->insert([
                'store_id' => $store,
                'material_id' => $material,
                'qty' => $quantity,
                'fact_qty' => $quantity,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return [
                'filial' => $filial,
                'role' => $role,
                'users' => $users,
                'store' => $store,
                'material' => $material,
                'batch' => $batch,
                'unit' => $unit,
                'currency' => $currency,
                'tax' => $tax,
                'date' => $date,
            ];
        });

        $this->assertSame(0, DB::transactionLevel());
        $this->assertBalance($quantity);

        return $this->fixture;
    }

    private function createDraft(array $f, int $userId, int $quantity = 1): int
    {
        $user = User::findOrFail($userId);
        $this->actingAs($user, 'web')->withSession([
            'clinic_id' => self::CLINIC_ID,
            'filial_id' => $f['filial'],
        ]);

        $id = app(OutgoingInvoiceDraftService::class)->create(
            self::CLINIC_ID,
            $f['filial'],
            $user,
            [
                'store_id' => $f['store'],
                'currency_id' => $f['currency'],
                'patient_id' => null,
                'tax_id' => $f['tax'],
                'invoice_date' => $f['date'],
                'comment' => 'Concurrent retail sale',
                'items' => [[
                    'material_id' => $f['material'],
                    'fact_qty' => (string) $quantity,
                    'price' => '150.00',
                    'discount_amount' => '0.00',
                ]],
            ]
        );

        $this->assertSame(0, DB::transactionLevel());
        $this->assertSame('draft', $this->header($id)->status);
        $this->assertSame(0, $this->movements($id)->count());

        return $id;
    }

    private function job(array $f, int $id, int $userId): array
    {
        return [
            'kind' => 'outgoing_invoice',
            'clinic' => self::CLINIC_ID,
            'filial' => $f['filial'],
            'user' => $userId,
            'document_id' => $id,
        ];
    }

    private function assertWaitingOnStore(string $worker): void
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

    private function assertWaitingOnWorker(string $waiting, string $blocking): void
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

        $this->assertSame(1, (int) $n, 'Second worker must wait on the first document lock.');
    }

    /**
     * Батьківський процес тримає advisory lock складу,
     * доки обидві незалежні транзакції не дійдуть до блокування.
     */
    private function runRace(array $jobs, bool $sameDocument = false): array
    {
        $this->assertSame(0, DB::transactionLevel());
        $this->assertCount(2, $jobs);

        $f = $this->fixture;
        $before = $this->stockSnapshot();
        $documents = [];

        foreach ($jobs as $job) {
            $id = $job['document_id'];
            $documents[$id] = $this->documentSnapshot($id);
        }

        $runner = new ConcurrencyProcessRunner();
        $success = false;

        try {
            DB::beginTransaction();

            DB::selectOne(
                'SELECT core.lock_store(CAST(? AS text), CAST(? AS bigint))',
                [$this->schema(), $f['store']]
            );

            $names = [];

            foreach ($jobs as $job) {
                $name = $runner->start(self::WORKER, $job);
                $names[] = $name;

                $runner->waitUntilBlocked($names);

                if ($sameDocument && count($names) === 2) {
                    $this->assertWaitingOnWorker($name, $names[0]);
                } else {
                    $this->assertWaitingOnStore($name);
                }
            }

            $this->assertSame($before, $this->stockSnapshot());

            foreach ($documents as $id => $snapshot) {
                $this->assertSame($snapshot, $this->documentSnapshot($id));
                $this->assertSame('draft', $this->header($id)->status);
                $this->assertSame(0, $this->movements($id)->count());
            }

            DB::commit();

            $results = $runner->collect();
            $this->assertCount(2, $results);

            $ordered = array_map(
                static fn (string $name): array => $results[$name],
                $names
            );

            $this->assertCount(2, array_unique(array_column($ordered, 'pid')));

            foreach ($ordered as $index => $result) {
                $this->assertSame($jobs[$index]['document_id'], $result['document_id']);
                $this->assertSame($jobs[$index]['user'], $result['user_id']);
            }

            $success = true;
            return $ordered;
        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            $runner->close($success);
        }
    }

    private function rows($query): array
    {
        return $query->get()->map(static fn ($row) => (array) $row)->all();
    }

    private function stockSnapshot(): array
    {
        $f = $this->fixture;
        $result = [];

        foreach (['store_batches', 'store_balances', 'store_movements'] as $table) {
            $query = DB::table($this->table($table))
                ->where('store_id', $f['store'])
                ->where('material_id', $f['material']);

            if ($table === 'store_balances') {
                $query->orderBy('store_id')->orderBy('material_id');
            } else {
                $query->orderBy('id');
            }

            $result[$table] = $this->rows($query);
        }

        return $result;
    }

    private function header(int $id): object
    {
        return DB::table($this->table('outgoing_invoices'))->where('id', $id)->sole();
    }

    private function movements(int $id)
    {
        return DB::table($this->table('store_movements'))
            ->where('document_type', 'outgoing_invoice')
            ->where('document_id', $id);
    }

    private function documentSnapshot(int $id): array
    {
        $items = DB::table($this->table('outgoing_invoice_items'))
            ->where('invoice_id', $id)->orderBy('id')->get();

        return [
            (array) $this->header($id),
            $items->map(static fn ($row) => (array) $row)->all(),
            $this->rows(
                DB::table($this->table('outgoing_invoice_item_batches'))
                    ->whereIn('invoice_item_id', $items->pluck('id'))
                    ->orderBy('id')
            ),
        ];
    }

    private function decimal(string $expected, mixed $actual, int $scale = 4): void
    {
        $this->assertNotNull($actual);
        $this->assertSame(
            0,
            bccomp($expected, (string) $actual, $scale),
            "Expected {$expected}, actual {$actual}"
        );
    }

    private function assertBalance(int $quantity): void
    {
        $f = $this->fixture;

        $batch = DB::table($this->table('store_batches'))
            ->where('store_id', $f['store'])
            ->where('material_id', $f['material'])
            ->sole();

        $this->assertSame($f['batch'], (int) $batch->id);

        $balance = DB::table($this->table('store_balances'))
            ->where('store_id', $f['store'])
            ->where('material_id', $f['material'])->sole();

        foreach ([$batch->qty_left, $batch->fact_qty_left, $balance->qty, $balance->fact_qty] as $actual) {
            $this->decimal((string) $quantity, $actual);
        }

        $this->decimal(bcmul((string) $quantity, '100', 2), $batch->cost_left, 2);
    }

    private function assertPosted(int $id, int $userId): void
    {
        $f = $this->fixture;

        $header = $this->header($id);
        $this->assertSame('posted', $header->status);
        $this->assertSame($userId, (int) $header->posted_by);
        $this->assertNotNull($header->posted_at);

        foreach ([
            'total_net' => '150',
            'total_tax' => '30',
            'total_amount' => '180',
            'cost_amount' => '100',
        ] as $field => $expected) {
            $this->decimal($expected, $header->{$field}, 2);
        }

        $item = DB::table($this->table('outgoing_invoice_items'))
            ->where('invoice_id', $id)->sole();

        $this->assertSame($f['material'], (int) $item->material_id);
        $this->assertSame($f['unit'], (int) $item->unit_id);
        $this->decimal('1', $item->qty);
        $this->decimal('1', $item->fact_qty);
        $this->decimal('100', $item->cost_amount, 2);

        $movement = $this->movements($id)->sole();
        $this->assertSame(-1, (int) $movement->direction);
        $this->assertSame($f['store'], (int) $movement->store_id);
        $this->assertSame($f['material'], (int) $movement->material_id);
        $this->assertSame($f['batch'], (int) $movement->batch_id);
        $this->assertSame((int) $item->id, (int) $movement->outgoing_invoice_item_id);
        $this->assertNull($movement->act_item_id);
        $this->assertNull($movement->inventory_item_id);
        $this->assertNull($movement->transfer_item_id);

        $allocation = DB::table($this->table('outgoing_invoice_item_batches'))
            ->where('invoice_item_id', $item->id)->sole();

        $this->assertSame($f['batch'], (int) $allocation->batch_id);
        foreach ([$movement, $allocation] as $row) {
            $this->decimal('1', $row->qty);
            $this->decimal('1', $row->fact_qty);
            $this->decimal('100', $row->cost_amount, 2);
        }
        $this->decimal('0', $movement->uses_qty);
    }

    public static function competingSales(): array
    {
        return [
            'last unit' => [1, 1],
            'enough stock' => [2, 2],
        ];
    }

    #[DataProvider('competingSales')]
    public function test_two_employees_compete_for_same_stock(
        int $stock,
        int $postedCount
    ): void {
        $f = $this->prepareFixture($stock);

        $first = $this->createDraft($f, $f['users'][0]);
        $second = $this->createDraft($f, $f['users'][1]);

        $before = [
            $first => $this->documentSnapshot($first),
            $second => $this->documentSnapshot($second),
        ];

        $results = $this->runRace([
            $this->job($f, $first, $f['users'][0]),
            $this->job($f, $second, $f['users'][1]),
        ]);

        $this->assertCount(
            $postedCount,
            array_filter($results, static fn (array $r): bool => $r['status'] === 'posted')
        );

        foreach ([$first, $second] as $index => $id) {
            if ($results[$index]['status'] === 'posted') {
                $this->assertPosted($id, $f['users'][$index]);
            } else {
                $this->assertSame('rejected', $results[$index]['status']);
                $this->assertArrayHasKey('items', $results[$index]['errors']);
                $this->assertSame($before[$id], $this->documentSnapshot($id));
                $this->assertSame(0, $this->movements($id)->count());
            }
        }

        $this->assertBalance($stock - $postedCount);

        $this->assertSame($postedCount, DB::table($this->table('store_movements'))
            ->where('store_id', $f['store'])
            ->where('material_id', $f['material'])->count());
    }

    public function test_two_employees_cannot_post_same_invoice_twice(): void
    {
        // Запасу достатньо для двох списань: перевіряємо саме lock документа.
        $f = $this->prepareFixture(2);
        $id = $this->createDraft($f, $f['users'][0]);

        [$first, $second] = $this->runRace([
            $this->job($f, $id, $f['users'][0]),
            $this->job($f, $id, $f['users'][1]),
        ], sameDocument: true);

        $this->assertSame('posted', $first['status']);
        $this->assertSame('rejected', $second['status']);

        $this->assertSame(
            ['Видаткову накладну проведено, оновлення заборонено.'],
            $second['errors']['invoice'] ?? null
        );

        $this->assertPosted($id, $f['users'][0]);
        $this->assertBalance(1);

        $this->assertSame(1, DB::table($this->table('store_movements'))
            ->where('store_id', $f['store'])
            ->where('material_id', $f['material'])->count());
    }

    protected function tearDown(): void
    {
        try {
            if ($this->fixture !== []) {
                $this->assertSame(
                    'dentalcare_concurrency_test',
                    DB::selectOne('SELECT current_database() AS name')->name
                );
                $this->assertSame(0, DB::transactionLevel());

                $f = $this->fixture;

                // Видаляємо лише приватні тестові дані після зупинки worker-процесів.
                DB::transaction(function () use ($f): void {
                    $invoiceIds = DB::table($this->table('outgoing_invoices'))
                        ->where('store_id', $f['store'])
                        ->where('filial_id', $f['filial'])
                        ->pluck('id');

                    $itemIds = DB::table($this->table('outgoing_invoice_items'))
                        ->whereIn('invoice_id', $invoiceIds)->pluck('id');

                    DB::table($this->table('store_movements'))
                        ->where('store_id', $f['store'])
                        ->where('material_id', $f['material'])
                        ->delete();

                    DB::table($this->table('outgoing_invoice_item_batches'))
                        ->whereIn('invoice_item_id', $itemIds)->delete();

                    DB::table($this->table('outgoing_invoice_items'))
                        ->whereIn('id', $itemIds)->delete();

                    DB::table($this->table('outgoing_invoices'))
                        ->whereIn('id', $invoiceIds)->delete();

                    DB::table($this->table('store_balances'))
                        ->where('store_id', $f['store'])
                        ->where('material_id', $f['material'])->delete();

                    DB::table($this->table('store_batches'))
                        ->where('store_id', $f['store'])
                        ->where('material_id', $f['material'])->delete();

                    DB::table($this->table('store_material_settings'))
                        ->where('store_id', $f['store'])->delete();

                    DB::table($this->table('stores'))
                        ->where('id', $f['store'])->delete();

                    DB::table($this->table('materials'))
                        ->where('id', $f['material'])->delete();

                    DB::table($this->table('clinic_filial_user'))
                        ->where('filial_id', $f['filial'])
                        ->whereIn('user_id', $f['users'])->delete();

                    DB::table($this->table('role_has_permissions'))
                        ->where('role_id', $f['role'])->delete();

                    DB::table($this->table('roles'))
                        ->where('id', $f['role'])->delete();

                    DB::table($this->table('clinic_filials'))
                        ->where('id', $f['filial'])->delete();

                    DB::table('core.clinic_user')
                        ->where('clinic_id', self::CLINIC_ID)
                        ->whereIn('user_id', $f['users'])->delete();

                    DB::table('core.users')->whereIn('id', $f['users'])->delete();
                });
            }
        } finally {
            try {
                if ($this->originalSearchPath !== null) {
                    DB::selectOne(
                        "SELECT set_config('search_path', ?, false)",
                        [$this->originalSearchPath]
                    );
                }
            } finally {
                parent::tearDown();
            }
        }
    }
}
