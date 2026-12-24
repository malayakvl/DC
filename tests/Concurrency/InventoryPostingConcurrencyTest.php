<?php

declare(strict_types=1);

namespace Tests\Concurrency;

use App\Services\Act\ActPostingService;
use App\Services\Inventory\InventoryDraftService;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ConcurrencyProcessRunner;
use Tests\Support\StorePostingConcurrencyTestCase;

final class InventoryPostingConcurrencyTest extends StorePostingConcurrencyTestCase
{
    private const WORKER = 'tests/Support/StorePostingConcurrencyWorker.php';
    private ?int $inventoryId = null;

    private function prepareInventory(): array
    {
        $f = $this->createPostingFixture();
        DB::statement("SET search_path TO clinic_{$f['clinic_id']}, public, core");
        $service = app(InventoryDraftService::class);
        $this->inventoryId = $service->create($f['clinic_id'], $f['filial_id'], $f['store_id'], $f['user_id'], 'partial');
        $service->addMaterials($f['clinic_id'], $f['filial_id'], $this->inventoryId, [$f['material_id']]);
        $item = DB::table($this->clinicTable('inventory_items'))->where('inventory_id', $this->inventoryId)->sole();
        $this->assertEquals(20, $item->accounting_fact_qty);
        $service->saveCounts($f['clinic_id'], $f['filial_id'], $this->inventoryId, [['id' => (int) $item->id, 'actual_fact_qty' => '15.0000']]);
        return $f;
    }

    private function job(array $f): array
    {
        return ['kind' => 'inventory', 'clinic' => $f['clinic_id'], 'filial' => $f['filial_id'], 'store' => $f['store_id'], 'user' => $f['user_id'], 'document_id' => $this->inventoryId];
    }

    private function lockStore(array $f): void
    {
        DB::selectOne('SELECT core.lock_store(CAST(? AS text), CAST(? AS bigint))', ["clinic_{$f['clinic_id']}", $f['store_id']]);
    }

    private function assertWaitingOnStore(string $worker): void
    {
        DB::select('SELECT pg_stat_clear_snapshot()');
        $n = DB::selectOne("SELECT count(*) AS n FROM pg_stat_activity a JOIN pg_locks w ON w.pid=a.pid AND w.locktype='advisory' AND NOT w.granted JOIN pg_locks h ON h.locktype=w.locktype AND h.database=w.database AND h.classid=w.classid AND h.objid=w.objid AND h.objsubid=w.objsubid AND h.granted AND h.pid=pg_backend_pid() WHERE a.datname=current_database() AND a.application_name=?", [$worker])->n;
        $this->assertSame(1, (int) $n);
    }

    private function documentSnapshot(): array
    {
        return [
            (array) DB::table($this->clinicTable('inventories'))->where('id', $this->inventoryId)->sole(),
            DB::table($this->clinicTable('inventory_items'))->where('inventory_id', $this->inventoryId)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(),
            DB::table($this->clinicTable('inventory_materials'))->where('inventory_id', $this->inventoryId)->orderBy('material_id')->get()->map(fn ($r) => (array) $r)->all(),
        ];
    }

    private function movements()
    {
        return DB::table($this->clinicTable('store_movements'))->where('document_type', 'inventory')->where('document_id', $this->inventoryId);
    }

    private function assertBalance(array $f, int $qty, int $cost): void
    {
        $balance = DB::table($this->clinicTable('store_balances'))->where('store_id', $f['store_id'])->where('material_id', $f['material_id'])->sole();
        $batches = DB::table($this->clinicTable('store_batches'))->where('store_id', $f['store_id'])->where('material_id', $f['material_id'])->get();
        $this->assertEquals($qty, $balance->fact_qty);
        $this->assertEquals($qty, $batches->sum('fact_qty_left'));
        $this->assertEquals($cost, $batches->sum('cost_left'));
    }

    public static function competingDocuments(): array
    {
        return ['act' => ['act', 19, 190], 'income' => ['income', 40, 400]];
    }

    #[DataProvider('competingDocuments')]
    public function test_inventory_rejects_stale_snapshot_after_waiting(string $kind, int $qty, int $cost): void
    {
        $f = $this->prepareInventory();
        $document = $this->documentSnapshot();
        $before = $this->inventorySnapshot();
        $runner = new ConcurrencyProcessRunner();
        $success = false;
        try {
            DB::beginTransaction();
            $this->lockStore($f);
            $worker = $runner->start(self::WORKER, $this->job($f));
            $runner->waitUntilBlocked([$worker]);
            $this->assertWaitingOnStore($worker);
            $this->assertSame($before, $this->inventorySnapshot());
            $this->assertSame($document, $this->documentSnapshot());
            if ($kind === 'act') {
                $result = app(ActPostingService::class)->post($f['clinic_id'], $f['act_id'], $f['store_id'], $f['rows']);
                $this->assertTrue($result['posted']);
            } else {
                $this->post(route('invoice.incoming.updated'), array_replace($f['invoice_payload'], ['id' => $f['invoice_id'], 'status' => 'posted']))->assertSessionHasNoErrors()->assertRedirect(route('invoice.incoming.index'));
            }
            $table = $kind === 'act' ? 'acts' : 'invoices';
            $id = $kind === 'act' ? $f['act_id'] : $f['invoice_id'];
            $this->assertSame('posted', DB::table($this->clinicTable($table))->where('id', $id)->value('status'));
            $expected = $this->inventorySnapshot();
            DB::commit();
            $result = $runner->collect()[$worker];
            $this->assertSame('rejected', $result['status']);
            $this->assertArrayHasKey('snapshot', $result['errors']);
            $this->assertSame($document, $this->documentSnapshot());
            $this->assertSame($expected, $this->inventorySnapshot());
            $this->assertSame(0, $this->movements()->count());
            $this->assertBalance($f, $qty, $cost);
            $success = true;
        } finally {
            while (DB::transactionLevel() > 0) { DB::rollBack(); }
            $runner->close($success);
        }
    }

    public function test_two_workers_cannot_post_same_inventory_twice(): void
    {
        $f = $this->prepareInventory();
        $runner = new ConcurrencyProcessRunner();
        $success = false;
        try {
            DB::beginTransaction();
            $this->lockStore($f);
            $first = $runner->start(self::WORKER, $this->job($f));
            $runner->waitUntilBlocked([$first]);
            $this->assertWaitingOnStore($first);
            $second = $runner->start(self::WORKER, $this->job($f));
            $runner->waitUntilBlocked([$first, $second]);
            $this->assertSame('draft', $this->documentSnapshot()[0]['status']);
            $this->assertSame(0, $this->movements()->count());
            DB::commit();
            $results = $runner->collect();
            $this->assertNotSame($results[$first]['pid'], $results[$second]['pid']);
            $this->assertSame('posted', $results[$first]['status']);
            $this->assertSame('rejected', $results[$second]['status']);
            $this->assertSame(['Інвентаризацію проведено, оновлення заборонено.'], $results[$second]['errors']['inventory']);
            $this->assertSame('posted', $this->documentSnapshot()[0]['status']);
            $movement = $this->movements()->sole();
            $this->assertSame(-1, (int) $movement->direction);
            $this->assertEquals(5, $movement->fact_qty);
            $this->assertEquals(50, $movement->cost_amount);
            $this->assertBalance($f, 15, 150);
            $success = true;
        } finally {
            while (DB::transactionLevel() > 0) { DB::rollBack(); }
            $runner->close($success);
        }
    }

    protected function tearDown(): void
    {
        try {
            if ($this->inventoryId !== null) {
                $this->assertSame('dentalcare_concurrency_test', DB::selectOne('SELECT current_database() AS name')->name);
                $this->assertSame(0, DB::transactionLevel());
                DB::transaction(function (): void {
                    $this->movements()->delete();
                    DB::table($this->clinicTable('inventories'))->where('id', $this->inventoryId)->delete();
                });
            }
        } finally {
            parent::tearDown();
        }
    }
}
