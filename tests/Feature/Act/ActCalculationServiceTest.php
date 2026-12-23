<?php

namespace Tests\Feature\Act;

use App\Services\Act\ActCalculationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Support\ClinicTestCase;

class ActCalculationServiceTest extends ClinicTestCase
{
    private int $store;
    private int $pricing;
    private int $instrument;
    private int $unit;
    private object $template;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createClinicContext();
        DB::statement('SET LOCAL search_path TO ' . $this->clinicSchema() . ', public, core');
        $this->template = DB::table('materials')->orderBy('id')->first();
        $this->unit = (int) DB::table('units')->orderBy('id')->value('id');
        $this->assertGreaterThan(0, $this->unit);
        $this->store = DB::table('stores')->insertGetId([
            'name' => 'Calculation Store ' . Str::uuid(), 'clinic_id' => $this->clinicId,
            'filial_id' => $this->filialId, 'user_id' => $this->clinicUser->id, 'is_main' => true,
        ]);
        $this->pricing = DB::table('pricings')->insertGetId([
            'name' => 'Calculation Service ' . Str::uuid(), 'price' => 150, 'total_price' => 150,
            'category_id' => DB::table('pricings')->whereNotNull('category_id')->value('category_id'),
        ]);
        $this->instrument = $this->material(true);
    }

    private function material(bool $instrument): int
    {
        return DB::table('materials')->insertGetId([
            'name' => 'Calculation Material ' . Str::uuid(), 'category_id' => $this->template->category_id,
            'producer_id' => $this->template->producer_id, 'unit_id' => $this->unit,
            'weight' => 1, 'weightunit_id' => $this->unit, 'price' => 0, 'retail_price' => 0,
            'price_per_unit' => 0, 'percent' => 0, 'is_instrument' => $instrument,
            'is_kit' => false, 'expected_uses' => $instrument ? 50 : null,
        ]);
    }

    private function batch(int $uses = 50, ?int $material = null, ?string $expiry = null, ?int $store = null): int
    {
        return DB::table('store_batches')->insertGetId([
            'store_id' => $store ?? $this->store, 'material_id' => $material ?? $this->instrument,
            'arrived_at' => '2026-01-01', 'expiry_date' => $expiry,
            'qty' => 1, 'qty_left' => 1, 'fact_qty' => 1, 'fact_qty_left' => 1,
            'price_per_unit' => 1000, 'uses_total' => 50, 'uses_left' => $uses,
            'cost_total' => 1000, 'cost_left' => $uses * 20,
        ]);
    }

    private function row(string $uses, array $broken = [], ?int $material = null): array
    {
        return ['row_id' => (string) Str::uuid(), 'pricing_id' => $this->pricing, 'quantity' => '1',
            'components' => [['material_id' => $material ?? $this->instrument, 'quantity' => $uses,
                'mark_up' => '20', 'broken_batch_ids' => $broken]]];
    }

    private function snapshot(): array
    {
        $result = [];
        foreach (['store_batches', 'store_balances', 'store_movements', 'acts', 'act_items',
            'act_service_financials', 'act_material_financials'] as $table) {
            $result[$table] = DB::selectOne("SELECT md5(COALESCE(string_agg(row_to_json(t)::text, ',' ORDER BY row_to_json(t)::text), '')) AS hash FROM {$table} t")->hash;
        }
        return $result;
    }

    private function calculate(array $rows): array
    {
        $before = $this->snapshot();
        try {
            return app(ActCalculationService::class)->calculate($this->store, '2026-01-10', $rows, true);
        } finally {
            $this->assertSame($before, $this->snapshot(), 'Calculation must not change persistent data.');
        }
    }

    private function makeComponent(array $result, int $row = 0): array
    {
        return $result['rows'][$row]['components'][0];
    }

    private function totals(array $result, string $cost, string $amount, string $loss, string $revenue, string $margin): void
    {
        foreach (['materials_cost' => $cost, 'materials_amount' => $amount, 'loss_amount' => $loss,
            'gross_revenue' => $revenue, 'margin_after_losses' => $margin, 'total' => $revenue] as $key => $value) {
            $this->assertSame($value, $result['totals'][$key], $key);
        }
    }

    public function test_partial_use(): void
    {
        $id = $this->batch();
        $r = $this->calculate([$this->row('10')]);
        $c = $this->makeComponent($r);
        $this->assertTrue($r['can_post']);
        $this->assertSame($id, $c['batches'][0]['batch_id']);
        $this->assertSame('40.0000', $c['batches'][0]['uses_left']);
        $this->assertSame('800.00', $c['batches'][0]['cost_left']);
        $this->assertSame([], $c['zero_cost_uses']);
        $this->totals($r, '200.00', '240.00', '0.00', '390.00', '190.00');
    }

    public function test_last_use_preserves_physical_stock(): void
    {
        $this->batch(5);
        $r = $this->calculate([$this->row('5')]);
        $b = $this->makeComponent($r)['batches'][0];
        $this->assertTrue($r['can_post']);
        $this->assertTrue($b['is_exhausted']);
        $this->assertEquals(1, $b['fact_qty_left']);
        $this->assertEquals(0, $b['fact_qty']);
        $this->assertEquals(0, $b['uses_left']);
        $this->assertSame([], $this->makeComponent($r)['write_offs']);
        $this->totals($r, '100.00', '120.00', '0.00', '270.00', '170.00');
    }

    public function test_use_beyond_resource(): void
    {
        $this->batch(5);
        $r = $this->calculate([$this->row('8')]);
        $c = $this->makeComponent($r);
        $this->assertTrue($r['can_post']);
        $this->assertCount(1, $c['batches']);
        $this->assertCount(1, $c['zero_cost_uses']);
        $z = $c['zero_cost_uses'][0];
        $this->assertSame('3.0000', $z['uses_qty']);
        $this->assertSame('8.0000', $c['available_qty']);
        $this->assertNull($z['batch_id']);
        $this->assertNull($z['movement_id']);
        $this->assertSame($this->store, $z['store_id']);
        $this->totals($r, '100.00', '120.00', '0.00', '270.00', '170.00');
    }

    public function test_amortized_use(): void
    {
        $this->batch(0);
        $r = $this->calculate([$this->row('3')]);
        $c = $this->makeComponent($r);
        $this->assertTrue($r['can_post']);
        $this->assertSame([], $c['batches']);
        $this->assertSame('3.0000', $c['zero_cost_uses'][0]['uses_qty']);
        $this->totals($r, '0.00', '0.00', '0.00', '150.00', '150.00');
    }

    public function test_early_breakage(): void
    {
        $id = $this->batch();
        $r = $this->calculate([$this->row('10', [$id])]);
        $w = $this->makeComponent($r)['write_offs'][0];
        $this->assertEquals(40, $w['uses_qty']);
        $this->assertEquals(1, $w['fact_qty']);
        $this->assertSame('800.00', $w['loss_amount']);
        $this->totals($r, '200.00', '240.00', '800.00', '390.00', '-610.00');
    }

    public function test_breakage_on_last_use(): void
    {
        $id = $this->batch(5);
        $r = $this->calculate([$this->row('5', [$id])]);
        $w = $this->makeComponent($r)['write_offs'][0];
        $this->assertEquals(1, $w['fact_qty']);
        $this->assertEquals(0, $w['uses_qty']);
        $this->assertSame('0.00', $w['loss_amount']);
        $this->totals($r, '100.00', '120.00', '0.00', '270.00', '170.00');
    }

    public function test_amortized_breakage(): void
    {
        $id = $this->batch(0);
        $r = $this->calculate([$this->row('2', [$id])]);
        $c = $this->makeComponent($r);
        $this->assertCount(1, $c['zero_cost_uses']);
        $this->assertCount(1, $c['write_offs']);
        $this->assertEquals(1, $c['write_offs'][0]['fact_qty']);
        $this->assertEquals(0, $c['write_offs'][0]['uses_qty']);
        $this->totals($r, '0.00', '0.00', '0.00', '150.00', '150.00');
    }

//    public function test_breakage_outside_resource_allocation(): void
//    {
//        $first = $this->batch(50, null, '2026-02-01');
//        $second = $this->batch(0);
//        $r = $this->calculate([$this->row('1', [$second])]);
//        $c = $this->makeComponent($r);
//        $this->assertSame($first, $c['batches'][0]['batch_id']);
//        $this->assertSame($second, $c['write_offs'][0]['batch_id']);
//        $this->totals($r, '20.00', '24.00', '0.00', '174.00', '154.00');
//    }
    public function test_amortized_breakage_outside_allocation_is_rejected(): void
    {
        $this->batch(50, null, '2026-02-01');
        $second = $this->batch(0);

        $this->assertRejected(
            [$this->row('1', [$second])],
            'rows.0.components.0.broken_batch_ids'
        );
    }

    public function test_unused_instrument_cannot_be_written_off(): void
    {
        $this->batch(50, null, '2026-02-01');
        $second = $this->batch(50);

        $this->assertRejected(
            [$this->row('1', [$second])],
            'rows.0.components.0.broken_batch_ids'
        );
    }

    public function test_write_off_candidates_include_only_used_instruments(): void
    {
        $first = $this->batch(50, null, '2026-02-01');
        $this->batch(50);

        $r = $this->calculate([$this->row('1')]);
        $c = $this->makeComponent($r);

        $this->assertSame(
            [$first],
            array_column($c['write_off_batches'], 'batch_id')
        );
    }

    private function assertRejected(array $rows, string $key): void
    {
        try {
            $this->calculate($rows);
            $this->fail('Invalid breakage selection accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($key, $e->errors());
        }
    }

    public function test_other_material_and_expired_batch_are_rejected(): void
    {
        $this->batch();
        $other = $this->batch(50, $this->material(true));
        $expired = $this->batch(50, null, '2026-01-09');
        foreach ([$other, $expired] as $id) {
            $this->assertRejected([$this->row('1', [$id])], 'rows.0.components.0.broken_batch_ids');
        }
    }

    public function test_duplicate_breakage_is_rejected(): void
    {
        $id = $this->batch();
        $this->assertRejected([$this->row('1', [$id, $id])], 'rows.0.components.0.broken_batch_ids');
        $this->assertRejected([$this->row('1', [$id]), $this->row('1', [$id])], 'rows.1.components.0.broken_batch_ids');
    }

    public function test_shared_pool_and_shortage_after_disposal(): void
    {
        $id = $this->batch(2);
        $r = $this->calculate([$this->row('2'), $this->row('3', [$id]), $this->row('1')]);
        $this->assertSame('3.0000', $this->makeComponent($r, 1)['zero_cost_uses'][0]['uses_qty']);
        $this->assertTrue($this->makeComponent($r, 2)['has_shortage']);
        $this->assertSame('1.0000', $this->makeComponent($r, 2)['shortage_qty']);
        $this->assertFalse($r['can_post']);
        $this->assertCount(1, $r['deficits']);
        $this->totals($r, '40.00', '48.00', '0.00', '498.00', '458.00');
    }

    public function test_ordinary_material_and_service_quantity(): void
    {
        $material = $this->material(false);
        DB::table('store_batches')->insert([
            'store_id' => $this->store, 'material_id' => $material, 'arrived_at' => '2026-01-01',
            'qty' => 1, 'qty_left' => 1, 'fact_qty' => 10, 'fact_qty_left' => 10,
            'price_per_unit' => 10, 'cost_total' => 100, 'cost_left' => 100,
        ]);
        $row = $this->row('2', [], $material);
        $row['quantity'] = '2';
        $r = $this->calculate([$row]);
        $c = $this->makeComponent($r);
        $this->assertTrue($r['can_post']);
        $this->assertEquals(2, $c['batches'][0]['fact_qty']);
        $this->assertSame([], $c['zero_cost_uses']);
        $this->totals($r, '20.00', '24.00', '0.00', '324.00', '304.00');
    }
}
