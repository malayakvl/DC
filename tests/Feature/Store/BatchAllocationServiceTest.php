<?php

namespace Tests\Feature\Store;

use App\Services\Inventory\BatchAllocationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Support\ClinicTestCase;

class BatchAllocationServiceTest extends ClinicTestCase
{
    private function service(): BatchAllocationService
    {
        return new BatchAllocationService();
    }

    private function instrument(int $id = 1, array $overrides = []): array
    {
        return array_replace([
            'id' => $id, 'store_id' => 1, 'material_id' => 1,
            'arrived_at' => '2026-01-01', 'expiry_date' => null,
            'qty' => '1.0000', 'qty_left' => '1.0000',
            'fact_qty' => '1.0000', 'fact_qty_left' => '1.0000',
            'price_per_unit' => '1000.00000000',
            'cost_total' => '1000.00', 'cost_left' => '1000.00',
            'uses_total' => '50.0000', 'uses_left' => '50.0000',
        ], $overrides);
    }

    private function assertZeroUse(array $result, string $uses): void
    {
        $this->assertFalse($result['has_shortage']);
        $this->assertSame('0.0000', $result['shortage_qty']);
        $this->assertCount(1, $result['zero_cost_uses']);
        $this->assertSame([
            'operation' => 'zero_cost_use', 'material_id' => 1,
            'store_id' => 1, 'is_instrument' => true,
            'batch_id' => null, 'movement_id' => null,
            'quantity' => '0.0000', 'uses_qty' => $uses,
            'unit_cost' => '0.00000000', 'cost_amount' => '0.00',
        ], $result['zero_cost_uses'][0]);
    }

    public function test_partial_and_last_use_preserve_physical_stock(): void
    {
        $pool = [1 => [$this->instrument()]];
        $service = $this->service();
        foreach ([['30', '600.00', '20.0000', '400.00', false],
                  ['20', '400.00', '0.0000', '0.00', true]] as [$uses, $cost, $left, $costLeft, $last]) {
            $r = $service->allocate($pool, 1, $uses, true);
            $this->assertFalse($r['has_shortage']);
            $this->assertSame([], $r['zero_cost_uses']);
            $this->assertCount(1, $r['batches']);
            $this->assertSame($cost, $r['raw_cost']);
            $this->assertSame('0.0000', $r['batches'][0]['qty']);
            $this->assertSame('0.0000', $r['batches'][0]['fact_qty']);
            $this->assertSame($last, $r['batches'][0]['is_exhausted']);
            $this->assertSame($left, $pool[1][0]['uses_left']);
            $this->assertSame($costLeft, $pool[1][0]['cost_left']);
            $this->assertSame('1.0000', $pool[1][0]['qty_left']);
            $this->assertSame('1.0000', $pool[1][0]['fact_qty_left']);
        }
    }

    public function test_crossing_resource_boundary_in_one_allocation(): void
    {
        $pool = [1 => [$this->instrument()]];
        $r = $this->service()->allocate($pool, 1, '60', true);
        $this->assertZeroUse($r, '10.0000');
        $this->assertCount(1, $r['batches']);
        $this->assertSame('50.0000', $r['batches'][0]['uses_qty']);
        $this->assertSame('60.0000', $r['available_qty']);
        $this->assertSame('1000.00', $r['raw_cost']);
        $this->assertSame('16.66666667', $r['average_unit_cost']);
        $this->assertSame('1.0000', $pool[1][0]['fact_qty_left']);
    }

    public function test_amortized_instrument_has_no_stock_allocation(): void
    {
        $pool = [1 => [$this->instrument(1, ['uses_left' => '0.0000', 'cost_left' => '0.00'])]];
        $before = $pool;
        $r = $this->service()->allocate($pool, 1, '10', true);
        $this->assertZeroUse($r, '10.0000');
        $this->assertSame([], $r['batches']);
        $this->assertSame('0.00', $r['raw_cost']);
        $this->assertSame('0.00000000', $r['average_unit_cost']);
        $this->assertSame($before, $pool);
    }

    public function test_positive_resource_has_priority_over_amortized_batches(): void
    {
        $pool = [1 => [
            $this->instrument(1, ['uses_left' => '0.0000', 'cost_left' => '0.00']),
            $this->instrument(2), $this->instrument(3),
        ]];
        $r = $this->service()->allocate($pool, 1, '110', true);
        $this->assertZeroUse($r, '10.0000');
        $this->assertSame([2, 3], array_column($r['batches'], 'batch_id'));
        $this->assertSame('2000.00', $r['raw_cost']);
        $this->assertSame('110.0000', $r['available_qty']);
    }

    public function test_early_disposal_records_remaining_cost_as_loss(): void
    {
        $pool = [1 => [$this->instrument()]];
        $service = $this->service();
        $service->allocate($pool, 1, '30', true);
        $r = $service->writeOffInstrument($pool, 1);
        $this->assertSame('write_off', $r['operation']);
        $this->assertSame('20.0000', $r['uses_qty']);
        $this->assertSame('400.00', $r['loss_amount']);
        $this->assertSame('400.00', $r['cost_amount']);
        $this->assertSame('1.0000', $r['fact_qty']);
        $this->assertEmptyBalances($pool[1][0]);
    }

    private function assertEmptyBalances(array $batch): void
    {
        foreach (['qty_left', 'fact_qty_left', 'uses_left'] as $key) {
            $this->assertSame('0.0000', $batch[$key]);
        }
        $this->assertSame('0.00', $batch['cost_left']);
    }

    public function test_amortized_disposal_and_subsequent_shortage(): void
    {
        $pool = [1 => [$this->instrument()]];
        $service = $this->service();
        $service->allocate($pool, 1, '50', true);
        $r = $service->writeOffInstrument($pool, 1);
        $this->assertSame('1.0000', $r['qty']);
        $this->assertSame('1.0000', $r['fact_qty']);
        $this->assertSame('0.0000', $r['uses_qty']);
        $this->assertSame('0.00', $r['loss_amount']);
        $this->assertEmptyBalances($pool[1][0]);
        $r = $service->allocate($pool, 1, '1', true);
        $this->assertTrue($r['has_shortage']);
        $this->assertSame('1.0000', $r['shortage_qty']);
        $this->assertSame([], $r['batches']);
        $this->assertSame([], $r['zero_cost_uses']);
        $before = $pool;
        try {
            $service->writeOffInstrument($pool, 1);
            $this->fail('Repeated disposal must be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('batch_id', $e->errors());
        }
        $this->assertSame($before, $pool);
    }

    public function test_missing_material_is_shortage(): void
    {
        $pool = [];
        $r = $this->service()->allocate($pool, 1, '3', true);
        $this->assertTrue($r['has_shortage']);
        $this->assertSame('3.0000', $r['shortage_qty']);
        $this->assertSame('0.0000', $r['available_qty']);
        $this->assertSame([], $r['zero_cost_uses']);
    }

    public function test_fractional_instrument_use_is_rejected(): void
    {
        $pool = [1 => [$this->instrument()]];
        $this->expectException(ValidationException::class);
        $this->service()->allocate($pool, 1, '1.5', true);
    }

    public function test_instrument_rounding_preserves_every_cent(): void
    {
        $pool = [1 => [$this->instrument(1, [
            'uses_total' => '3.0000', 'uses_left' => '3.0000',
            'cost_total' => '100.00', 'cost_left' => '100.00',
        ])]];
        foreach (['33.33', '33.34', '33.33'] as $expected) {
            $r = $this->service()->allocate($pool, 1, '1', true);
            $this->assertSame($expected, $r['raw_cost']);
        }
        $this->assertSame('0.00', $pool[1][0]['cost_left']);
        $this->assertSame('1.0000', $pool[1][0]['fact_qty_left']);
    }

    public function test_consumable_allocation_preserves_order_and_rounding(): void
    {
        $ordinary = ['uses_total' => null, 'uses_left' => null,
            'fact_qty' => '3.0000', 'fact_qty_left' => '3.0000',
            'cost_total' => '100.00', 'cost_left' => '100.00'];
        $pool = [1 => [$this->instrument(1, $ordinary), $this->instrument(2, $ordinary)]];
        $service = $this->service();
        $r = $service->allocate($pool, 1, '1', false);
        $this->assertSame('33.33', $r['raw_cost']);
        $r = $service->allocate($pool, 1, '3', false);
        $this->assertSame([1, 2], array_column($r['batches'], 'batch_id'));
        $this->assertSame('100.00', $r['raw_cost']);
        $this->assertSame([], $r['zero_cost_uses']);
        $this->assertSame('0.0000', $pool[1][0]['qty_left']);
        $this->assertSame('0.0000', $pool[1][0]['fact_qty_left']);
        $this->assertSame('0.00', $pool[1][0]['cost_left']);
        $r = $service->allocate($pool, 1, '3', false);
        $this->assertTrue($r['has_shortage']);
        $this->assertSame('1.0000', $r['shortage_qty']);
        $this->assertSame('66.67', $r['raw_cost']);
    }

    public function test_load_batches_filters_and_orders_physical_stock(): void
    {
        $this->createClinicContext();
        $token = (string) Str::uuid();
        $template = DB::table($this->clinicTable('materials'))->orderBy('id')->first();
        $unit = DB::table($this->clinicTable('units'))->orderBy('id')->value('id');
        $this->assertNotNull($template);
        $this->assertNotNull($unit);
        $store = DB::table($this->clinicTable('stores'))->insertGetId([
            'name' => "Allocation Store {$token}", 'clinic_id' => $this->clinicId,
            'filial_id' => $this->filialId, 'user_id' => $this->clinicUser->id, 'is_main' => true,
        ]);
        $material = DB::table($this->clinicTable('materials'))->insertGetId([
            'name' => "Allocation Instrument {$token}", 'category_id' => $template->category_id,
            'producer_id' => $template->producer_id, 'unit_id' => $unit,
            'weight' => 1, 'weightunit_id' => $unit, 'price' => 0, 'retail_price' => 0,
            'price_per_unit' => 0, 'percent' => 0, 'is_instrument' => true,
            'is_kit' => false, 'expected_uses' => 50,
        ]);
        $insert = function (string $arrival, ?string $expiry, int $physical, int $uses) use ($store, $material): int {
            return DB::table($this->clinicTable('store_batches'))->insertGetId([
                'store_id' => $store, 'material_id' => $material, 'arrived_at' => $arrival,
                'expiry_date' => $expiry, 'qty' => 1, 'qty_left' => $physical,
                'fact_qty' => 1, 'fact_qty_left' => $physical, 'price_per_unit' => 1000,
                'uses_total' => 50, 'uses_left' => $uses, 'cost_total' => 1000,
                'cost_left' => $uses * 20,
            ]);
        };
        $noExpiry = $insert('2026-01-01', null, 1, 50);
        $amortized = $insert('2026-01-02', '2026-02-01', 1, 0);
        $earliest = $insert('2026-01-01', '2026-02-01', 1, 50);
        $insert('2026-01-01', '2026-01-09', 1, 50); // expired
        $insert('2026-01-11', null, 1, 50); // future arrival
        $insert('2026-01-01', null, 0, 0); // disposed
        // The service queries unqualified tenant tables. SET LOCAL is transaction scoped.
        DB::statement('SET LOCAL search_path TO ' . $this->clinicSchema() . ', core, public');
        $service = $this->service();
        $pool = $service->loadBatches($store, [$material], '2026-01-10', true);
        $this->assertSame([$earliest, $amortized, $noExpiry], array_column($pool[$material], 'id'));
        $this->assertEquals(0, $pool[$material][1]['uses_left']);
        $this->assertEquals(1, $pool[$material][1]['fact_qty_left']);
        $this->assertSame([], $service->loadBatches($store, [], '2026-01-10'));
        $this->assertSame([], $service->loadBatches($store, [$material], '2025-12-31'));
    }

    private function shortageMaterial(array $overrides = []): array
    {
        return $this->instrument(7, array_replace([
            'uses_total' => null, 'uses_left' => null,
            'qty' => '2.0000', 'qty_left' => '1.5000',
            'fact_qty' => '20.0000', 'fact_qty_left' => '15.0000',
            'cost_total' => '200.00', 'cost_left' => '150.00',
            'price_per_unit' => '10.00000000',
        ], $overrides));
    }

    public function test_batch_shortage_partial_material(): void
    {
        $batch = $this->shortageMaterial();
        $before = $batch;
        $r = $this->service()->allocateBatchShortage($batch, '12');
        $this->assertSame(7, $r['batch_id']);
        $this->assertFalse($r['is_instrument']);
        $this->assertSame('3.0000', $r['fact_qty']);
        $this->assertSame('0.3000', $r['qty']);
        $this->assertSame('30.00', $r['cost_amount']);
        $this->assertSame('1.2000', $r['qty_left']);
        $this->assertSame('12.0000', $r['fact_qty_left']);
        $this->assertSame('120.00', $r['cost_left']);
        $this->assertSame('0.0000', $r['uses_qty']);
        $this->assertFalse($r['is_exhausted']);
        $this->assertSame($before, $batch);
    }

    public function test_batch_shortage_full_material_closes_exact_remainder(): void
    {
        $batch = $this->shortageMaterial(['qty_left' => '0.6667',
            'fact_qty_left' => '6.6667', 'cost_left' => '66.67']);
        $r = $this->service()->allocateBatchShortage($batch, '0');
        $this->assertSame('0.6667', $r['qty']);
        $this->assertSame('6.6667', $r['fact_qty']);
        $this->assertSame('66.67', $r['cost_amount']);
        $this->assertSame('0.0000', $r['qty_left']);
        $this->assertSame('0.0000', $r['fact_qty_left']);
        $this->assertSame('0.00', $r['cost_left']);
        $this->assertTrue($r['is_exhausted']);
    }

    public function test_batch_shortage_cumulative_rounding_matches_act(): void
    {
        $batch = $this->shortageMaterial([
            'qty' => '1.0000', 'qty_left' => '0.6667',
            'fact_qty' => '3.0000', 'fact_qty_left' => '2.0000',
            'cost_total' => '100.00', 'cost_left' => '66.67',
        ]);
        $service = $this->service();
        $pool = [1 => [$batch]];
        $r = $service->allocateBatchShortage($batch, '1');
        $act = $service->allocate($pool, 1, '1', false);
        $this->assertSame($act['batches'][0], $r);
        $this->assertSame('0.3334', $r['qty']);
        $this->assertSame('33.34', $r['cost_amount']);
        $this->assertSame('0.3333', $r['qty_left']);
        $this->assertSame('33.33', $r['cost_left']);
        $last = $service->allocateBatchShortage($pool[1][0], '0');
        $this->assertSame('0.3333', $last['qty']);
        $this->assertSame('33.33', $last['cost_amount']);
    }

    public function test_batch_shortage_fractional_material(): void
    {
        $r = $this->service()->allocateBatchShortage($this->shortageMaterial(), '14.1250');
        $this->assertSame('0.8750', $r['fact_qty']);
        $this->assertSame('0.0875', $r['qty']);
        $this->assertSame('8.75', $r['cost_amount']);
    }

    public function test_batch_shortage_equal_material_count_returns_null(): void
    {
        $this->assertNull($this->service()->allocateBatchShortage($this->shortageMaterial(), '15'));
    }

    public function test_batch_shortage_accepts_expired_batch(): void
    {
        $batch = $this->shortageMaterial(['expiry_date' => '2020-01-01']);
        $r = $this->service()->allocateBatchShortage($batch, '12');
        $this->assertSame('2020-01-01', $r['expiry_date']);
        $this->assertSame('3.0000', $r['fact_qty']);
    }

    public function test_batch_shortage_present_instrument_preserves_resource(): void
    {
        foreach ([$this->instrument(), $this->instrument(1, [
            'uses_left' => '0.0000', 'cost_left' => '0.00',
        ])] as $batch) {
            $before = $batch;
            $this->assertNull($this->service()->allocateBatchShortage($batch, '1'));
            $this->assertSame($before, $batch);
        }
    }

    public function test_batch_shortage_missing_instrument_writes_off_remaining_resource(): void
    {
        $batch = $this->instrument(9, ['uses_left' => '20.0000', 'cost_left' => '400.00']);
        $before = $batch;
        $r = $this->service()->allocateBatchShortage($batch, '0');
        $this->assertSame(9, $r['batch_id']);
        $this->assertSame('write_off', $r['operation']);
        $this->assertSame('1.0000', $r['qty']);
        $this->assertSame('1.0000', $r['fact_qty']);
        $this->assertSame('20.0000', $r['uses_qty']);
        $this->assertSame('400.00', $r['cost_amount']);
        $this->assertSame('400.00', $r['loss_amount']);
        $this->assertEmptyBalances($r);
        $this->assertSame($before, $batch);
    }

    public function test_batch_shortage_missing_amortized_instrument(): void
    {
        $batch = $this->instrument(1, ['uses_left' => '0.0000', 'cost_left' => '0.00']);
        $r = $this->service()->allocateBatchShortage($batch, '0');
        $this->assertSame('1.0000', $r['fact_qty']);
        $this->assertSame('1.0000', $r['qty']);
        $this->assertSame('0.0000', $r['uses_qty']);
        $this->assertSame('0.00', $r['cost_amount']);
        $this->assertSame('0.00', $r['loss_amount']);
        $this->assertEmptyBalances($r);
    }

    private function assertBatchShortageRejected(array $batch, string $actual, string $field): void
    {
        $before = $batch;
        try {
            $this->service()->allocateBatchShortage($batch, $actual);
            $this->fail('Invalid batch count was accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());
        }
        $this->assertSame($before, $batch);
    }

    public function test_batch_shortage_rejects_material_surplus(): void
    {
        $this->assertBatchShortageRejected($this->shortageMaterial(), '15.0001', 'actual_fact_qty');
    }

    public function test_batch_shortage_rejects_invalid_decimal_quantities(): void
    {
        foreach (['-1', '', 'abc', '1e0', ' 1', '+1', '1.00001', '100000000', '1.'] as $actual) {
            $this->assertBatchShortageRejected($this->shortageMaterial(), $actual, 'actual_fact_qty');
        }
    }

    public function test_batch_shortage_rejects_invalid_instrument_counts(): void
    {
        foreach (['0.5', '1.0001', '2'] as $actual) {
            $this->assertBatchShortageRejected($this->instrument(), $actual, 'actual_fact_qty');
        }
    }

    public function test_batch_shortage_rejects_empty_batch(): void
    {
        $this->assertBatchShortageRejected($this->shortageMaterial([
            'qty_left' => '0.0000', 'fact_qty_left' => '0.0000', 'cost_left' => '0.00',
        ]), '0', 'batch_id');
    }

    public function test_batch_shortage_rejects_invalid_instrument_batch_physical_quantity(): void
    {
        $this->assertBatchShortageRejected($this->instrument(1, [
            'fact_qty_left' => '2.0000', 'fact_qty' => '2.0000',
        ]), '1', 'actual_fact_qty');
    }
}
