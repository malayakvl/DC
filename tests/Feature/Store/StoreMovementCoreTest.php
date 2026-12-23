<?php

namespace Tests\Feature\Store;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ClinicTestCase;

class StoreMovementCoreTest extends ClinicTestCase
{
    private int $storeId;
    private int $materialId;
    private int $batchId;

    private function createBatch(bool $instrument = true): void
    {
        $this->createClinicContext();
        $token = (string) Str::uuid();
        $template = DB::table($this->clinicTable('materials'))->orderBy('id')->first();
        $this->assertNotNull($template);
        $unit = DB::table($this->clinicTable('units'))->orderBy('id')->value('id');
        $this->assertNotNull($unit);
        $this->storeId = DB::table($this->clinicTable('stores'))->insertGetId([
            'name' => "Core Store {$token}", 'clinic_id' => $this->clinicId,
            'filial_id' => $this->filialId, 'user_id' => $this->clinicUser->id,
            'is_main' => true,
        ]);
        $this->materialId = DB::table($this->clinicTable('materials'))->insertGetId([
            'name' => "Core Material {$token}", 'category_id' => $template->category_id,
            'producer_id' => $template->producer_id, 'unit_id' => $unit,
            'weight' => 1, 'weightunit_id' => $unit, 'price' => 0,
            'retail_price' => 0, 'price_per_unit' => 0, 'percent' => 0,
            'is_instrument' => $instrument, 'is_kit' => false,
            'expected_uses' => $instrument ? 50 : null,
        ]);
        $qty = $instrument ? 1 : 10;
        $this->batchId = DB::table($this->clinicTable('store_batches'))->insertGetId([
            'store_id' => $this->storeId, 'material_id' => $this->materialId,
            'arrived_at' => now()->toDateString(), 'qty' => $qty, 'qty_left' => 0,
            'fact_qty' => $qty, 'fact_qty_left' => 0,
            'price_per_unit' => $instrument ? 1000 : 100,
            'uses_total' => $instrument ? 50 : null, 'uses_left' => $instrument ? 0 : null,
            'cost_total' => 1000, 'cost_left' => 0,
        ]);
        $this->move(1, $qty, $qty, $instrument ? 50 : 0, 1000);
        $this->assertState($qty, $qty, $instrument ? 50 : null, 1000, 1);
    }

    private function move(int $direction, int $qty, int $fact, int $uses, int $cost): void
    {
        $row = DB::selectOne('SELECT core.apply_store_movement(
            CAST(? AS text), CAST(? AS bigint), CAST(? AS bigint), CAST(? AS bigint),
            CAST(? AS integer), CAST(? AS numeric), CAST(? AS numeric),
            CAST(? AS numeric), CAST(? AS numeric), CAST(? AS text),
            CAST(? AS bigint), CAST(? AS bigint), CAST(? AS date)
        ) AS id', [$this->clinicSchema(), $this->storeId, $this->materialId,
            $this->batchId, $direction, $qty, $fact, $uses, $cost,
            'core_test', $this->batchId, $this->batchId, null]);
        $this->assertGreaterThan(0, (int) $row->id);
        $movement = DB::table($this->clinicTable('store_movements'))->where('id', $row->id)->first();
        $this->assertNotNull($movement);
        foreach (['store_id' => $this->storeId, 'material_id' => $this->materialId,
            'batch_id' => $this->batchId, 'direction' => $direction, 'qty' => $qty,
            'fact_qty' => $fact, 'uses_qty' => $uses, 'cost_amount' => $cost] as $key => $value) {
            $this->assertEquals($value, $movement->$key, $key);
        }
    }

    private function snapshot(): array
    {
        return [
            'batch' => (array) DB::table($this->clinicTable('store_batches'))->where('id', $this->batchId)->first(),
            'balance' => (array) DB::table($this->clinicTable('store_balances'))->where('store_id', $this->storeId)->where('material_id', $this->materialId)->first(),
            'movements' => DB::table($this->clinicTable('store_movements'))->where('batch_id', $this->batchId)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
        ];
    }

    private function assertState(int $qty, int $fact, ?int $uses, int $cost, int $count): void
    {
        $state = $this->snapshot();
        $this->assertEquals($qty, $state['batch']['qty_left']);
        $this->assertEquals($fact, $state['batch']['fact_qty_left']);
        if ($uses === null) {
            $this->assertNull($state['batch']['uses_left']);
        } else {
            $this->assertNotNull($state['batch']['uses_left']);
            $this->assertEquals($uses, $state['batch']['uses_left']);
        }
        $this->assertEquals($cost, $state['batch']['cost_left']);
        $this->assertEquals($qty, $state['balance']['qty']);
        $this->assertEquals($fact, $state['balance']['fact_qty']);
        $this->assertCount($count, $state['movements']);
    }

    private function assertRejected(int $qty, int $fact, int $uses, int $cost, string $message): void
    {
        $before = $this->snapshot();
        try {
            DB::transaction(fn () => $this->move(-1, $qty, $fact, $uses, $cost));
            $this->fail('Expected PostgreSQL to reject movement.');
        } catch (QueryException $e) {
            $this->assertSame('P0001', (string) $e->getCode());
            $this->assertStringContainsString($message, $e->getMessage());
        }
        $this->assertSame($before, $this->snapshot());
    }

    public function test_last_use_preserves_physical_stock_and_allows_later_disposal(): void
    {
        $this->createBatch();
        $this->move(-1, 0, 0, 30, 600);
        $this->assertState(1, 1, 20, 400, 2);
        $this->move(-1, 0, 0, 20, 400);
        $this->assertState(1, 1, 0, 0, 3);
        $this->move(-1, 1, 1, 0, 0);
        $this->assertState(0, 0, 0, 0, 4);
    }

    public function test_zero_resource_with_remaining_cost_is_rejected(): void
    {
        $this->createBatch();
        $this->assertRejected(0, 0, 50, 999, 'Fully amortized instrument must have zero remaining cost');
    }

    public function test_physical_disposal_with_remaining_resource_is_rejected(): void
    {
        $this->createBatch();
        $this->assertRejected(1, 1, 0, 0, 'Physically written-off instrument must have zero remaining balances');
    }

    public function test_early_disposal_removes_remaining_resource_and_cost(): void
    {
        $this->createBatch();
        $this->move(-1, 0, 0, 30, 600);
        $this->move(-1, 1, 1, 20, 400);
        $this->assertState(0, 0, 0, 0, 3);
    }

    public function test_empty_movement_is_rejected_after_amortization(): void
    {
        $this->createBatch();
        $this->move(-1, 0, 0, 50, 1000);
        $this->assertRejected(0, 0, 0, 0, 'Empty stock movement');
        $this->assertRejected(0, 0, 1, 0, 'Insufficient balance in batch');
    }

    public function test_consumable_lifecycle_is_unchanged(): void
    {
        $this->createBatch(false);
        $this->move(-1, 3, 3, 0, 300);
        $this->assertState(7, 7, null, 700, 2);
        $this->assertRejected(7, 7, 0, 699, 'Exhausted consumable must be fully written off');
        $this->move(-1, 7, 7, 0, 700);
        $this->assertState(0, 0, null, 0, 3);
    }
}
