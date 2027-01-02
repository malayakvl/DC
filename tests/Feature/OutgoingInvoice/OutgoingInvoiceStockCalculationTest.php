<?php

declare(strict_types=1);

namespace Tests\Feature\OutgoingInvoice;

use App\Services\OutgoingInvoice\OutgoingInvoiceCalculationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Support\ClinicTestCase;

class OutgoingInvoiceStockCalculationTest extends ClinicTestCase
{
    private int $store;
    private int $retail;
    private int $unit;
    private object $template;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createClinicContext();

        DB::statement(
            'SET LOCAL search_path TO '
            . $this->clinicSchema()
            . ', public, core'
        );

        $this->template = DB::table('materials')
            ->orderBy('id')
            ->first();

        $this->assertNotNull($this->template);

        $this->unit = (int) DB::table('units')
            ->orderBy('id')
            ->value('id');

        $this->assertGreaterThan(0, $this->unit);

        $this->store = $this->createStore();
        $this->retail = $this->material();
    }

    private function createStore(): int
    {
        return DB::table('stores')->insertGetId([
            'name' => 'Retail Store ' . Str::uuid(),
            'clinic_id' => $this->clinicId,
            'filial_id' => $this->filialId,
            'user_id' => $this->clinicUser->id,
            'is_main' => false,
        ]);
    }

    private function material(
        bool $retail = true,
        bool $instrument = false,
        bool $kit = false,
        string $weight = '1'
    ): int {
        return DB::table('materials')->insertGetId([
            'name' => 'Retail Material ' . Str::uuid(),
            'category_id' => $this->template->category_id,
            'producer_id' => $this->template->producer_id,
            'unit_id' => $this->unit,
            'weightunit_id' => $this->unit,
            'weight' => $weight,
            'price' => 0,
            'retail_price' => 150,
            'price_per_unit' => 0,
            'percent' => 0,
            'is_retail' => $retail,
            'is_instrument' => $instrument,
            'is_kit' => $kit,
            'expected_uses' => $instrument ? 50 : null,
        ]);
    }

    private function batch(
        string $factQty = '5',
        string $cost = '500.00',
        ?int $material = null,
        ?int $store = null,
        string $arrived = '2026-01-01',
        ?string $expiry = null,
        ?string $packQty = null
    ): int {
        $packQty ??= $factQty;

        return DB::table('store_batches')->insertGetId([
            'store_id' => $store ?? $this->store,
            'material_id' => $material ?? $this->retail,
            'arrived_at' => $arrived,
            'expiry_date' => $expiry,

            'qty' => $packQty,
            'qty_left' => $packQty,

            'fact_qty' => $factQty,
            'fact_qty_left' => $factQty,

            'price_per_unit' => bcdiv(
                $cost,
                $factQty,
                8
            ),

            'cost_total' => $cost,
            'cost_left' => $cost,

            'uses_total' => null,
            'uses_left' => null,
        ]);
    }

    private function row(
        string $quantity = '1',
        string $price = '150.00',
        string $discount = '0.00',
        ?int $material = null
    ): array {
        return [
            'material_id' => $material ?? $this->retail,
            'fact_qty' => $quantity,
            'price' => $price,
            'discount_amount' => $discount,
        ];
    }

    private function snapshot(): array
    {
        $result = [];

        foreach ([
                     'store_batches',
                     'store_balances',
                     'store_movements',
                     'outgoing_invoices',
                     'outgoing_invoice_items',
                     'outgoing_invoice_item_batches',
                 ] as $table) {
            $result[$table] = DB::selectOne(
                "SELECT md5(
                    COALESCE(
                        string_agg(
                            row_to_json(t)::text,
                            ',' ORDER BY row_to_json(t)::text
                        ),
                        ''
                    )
                ) AS hash
                FROM {$table} t"
            )->hash;
        }

        return $result;
    }

    private function calculate(
        array $items,
        string $taxRate = '20',
        bool $lockForUpdate = true
    ): array {
        $before = $this->snapshot();

        try {
            return app(
                OutgoingInvoiceCalculationService::class
            )->calculateStock(
                $this->store,
                $items,
                $taxRate,
                '2026-01-10',
                $lockForUpdate
            );
        } finally {
            $this->assertSame(
                $before,
                $this->snapshot(),
                'Calculation must not change persistent data.'
            );
        }
    }

    private function assertRejected(
        array $items,
        string $field
    ): void {
        try {
            $this->calculate($items);

            $this->fail(
                'Expected ValidationException.'
            );
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                $field,
                $exception->errors()
            );
        }
    }

    public function test_sale_from_single_batch(): void
    {
        $batchId = $this->batch();

        $r = $this->calculate([
            $this->row('2'),
        ]);

        $item = $r['items'][0];

        $this->assertTrue($r['can_post']);
        $this->assertFalse($r['has_shortage']);

        $this->assertSame('200.00', $r['cost_amount']);
        $this->assertSame('300.00', $r['total_net']);
        $this->assertSame('60.00', $r['total_tax']);
        $this->assertSame('360.00', $r['total_amount']);
        $this->assertSame('100.00', $r['gross_profit']);

        $this->assertSame($this->unit, $item['unit_id']);
        $this->assertSame('2.0000', $item['qty']);
        $this->assertSame('2.0000', $item['fact_qty']);
        $this->assertSame('2.0000', $item['available_qty']);
        $this->assertSame('0.0000', $item['shortage_qty']);
        $this->assertSame('100.00000000', $item['average_unit_cost']);

        $this->assertCount(1, $item['batches']);

        $batch = $item['batches'][0];

        $this->assertSame($batchId, $batch['batch_id']);
        $this->assertSame('2.0000', $batch['fact_qty']);
        $this->assertSame('3.0000', $batch['fact_qty_left']);
        $this->assertSame('200.00', $batch['cost_amount']);
        $this->assertSame('300.00', $batch['cost_left']);
        $this->assertSame('0.0000', $batch['uses_qty']);
    }

    public function test_sale_from_multiple_batches(): void
    {
        $first = $this->batch(
            factQty: '2',
            cost: '200.00'
        );

        $second = $this->batch(
            factQty: '3',
            cost: '360.00',
            arrived: '2026-01-02'
        );

        $r = $this->calculate([
            $this->row('4'),
        ]);

        $batches = $r['items'][0]['batches'];

        $this->assertTrue($r['can_post']);
        $this->assertCount(2, $batches);

        $this->assertSame($first, $batches[0]['batch_id']);
        $this->assertSame($second, $batches[1]['batch_id']);

        $this->assertSame('2.0000', $batches[0]['fact_qty']);
        $this->assertSame('2.0000', $batches[1]['fact_qty']);

        $this->assertSame('200.00', $batches[0]['cost_amount']);
        $this->assertSame('240.00', $batches[1]['cost_amount']);

        $this->assertSame('440.00', $r['cost_amount']);
        $this->assertSame('160.00', $r['gross_profit']);
    }

    public function test_fefo_priority(): void
    {
        $this->batch(
            expiry: '2026-03-01'
        );

        $priority = $this->batch(
            arrived: '2026-01-05',
            expiry: '2026-02-01'
        );

        $r = $this->calculate([
            $this->row(),
        ]);

        $this->assertSame(
            $priority,
            $r['items'][0]['batches'][0]['batch_id']
        );
    }

    public function test_fifo_for_equal_expiry_dates(): void
    {
        $this->batch(
            arrived: '2026-01-05',
            expiry: '2026-02-01'
        );

        $priority = $this->batch(
            arrived: '2026-01-01',
            expiry: '2026-02-01'
        );

        $r = $this->calculate([
            $this->row(),
        ]);

        $this->assertSame(
            $priority,
            $r['items'][0]['batches'][0]['batch_id']
        );
    }

    public function test_expired_batches_are_excluded(): void
    {
        $this->batch(
            expiry: '2026-01-09'
        );

        $valid = $this->batch(
            expiry: '2026-02-01'
        );

        $r = $this->calculate([
            $this->row(),
        ]);

        $this->assertTrue($r['can_post']);

        $this->assertSame(
            $valid,
            $r['items'][0]['batches'][0]['batch_id']
        );
    }

    public function test_batch_expiring_today_is_available(): void
    {
        $valid = $this->batch(
            expiry: '2026-01-10'
        );

        $r = $this->calculate([
            $this->row(),
        ]);

        $this->assertTrue($r['can_post']);

        $this->assertSame(
            $valid,
            $r['items'][0]['batches'][0]['batch_id']
        );
    }

    public function test_future_batches_are_excluded(): void
    {
        $this->batch(
            arrived: '2026-01-11'
        );

        $r = $this->calculate([
            $this->row(),
        ]);

        $this->assertFalse($r['can_post']);
        $this->assertTrue($r['has_shortage']);
        $this->assertSame([], $r['items'][0]['batches']);
    }

    public function test_batches_from_another_store_are_excluded(): void
    {
        $anotherStore = $this->createStore();

        $this->batch(
            store: $anotherStore
        );

        $r = $this->calculate([
            $this->row(),
        ]);

        $this->assertFalse($r['can_post']);
        $this->assertSame('1.0000', $r['items'][0]['shortage_qty']);
        $this->assertSame([], $r['items'][0]['batches']);
    }

    public function test_repeated_material_uses_shared_pool(): void
    {
        $batchId = $this->batch(
            factQty: '3',
            cost: '300.00'
        );

        $r = $this->calculate([
            $this->row('2'),
            $this->row('2'),
        ]);

        $first = $r['items'][0];
        $second = $r['items'][1];

        $this->assertFalse($r['can_post']);
        $this->assertTrue($r['has_shortage']);

        $this->assertTrue($first['can_post']);
        $this->assertFalse($second['can_post']);

        $this->assertSame('2.0000', $first['available_qty']);
        $this->assertSame('1.0000', $second['available_qty']);
        $this->assertSame('1.0000', $second['shortage_qty']);

        $this->assertSame(
            $batchId,
            $first['batches'][0]['batch_id']
        );

        $this->assertSame(
            $batchId,
            $second['batches'][0]['batch_id']
        );

        $this->assertSame('300.00', $r['allocated_cost_amount']);
        $this->assertNull($r['cost_amount']);
        $this->assertNull($r['gross_profit']);
    }

    public function test_multiple_materials_and_discount(): void
    {
        $other = $this->material();

        $this->batch(
            factQty: '3',
            cost: '300.00'
        );

        $this->batch(
            factQty: '2',
            cost: '400.00',
            material: $other
        );

        $r = $this->calculate([
            $this->row('2', '150.00', '20.00'),
            $this->row('1', '300.00', '10.00', $other),
        ]);

        $this->assertTrue($r['can_post']);

        $this->assertSame('200.00', $r['items'][0]['cost_amount']);
        $this->assertSame('200.00', $r['items'][1]['cost_amount']);

        $this->assertSame('30.00', $r['total_discount']);
        $this->assertSame('570.00', $r['total_net']);
        $this->assertSame('114.00', $r['total_tax']);
        $this->assertSame('684.00', $r['total_amount']);
        $this->assertSame('400.00', $r['cost_amount']);
        $this->assertSame('170.00', $r['gross_profit']);
    }

    public function test_negative_profit_is_allowed(): void
    {
        $this->batch();

        $r = $this->calculate([
            $this->row('1', '80.00'),
        ]);

        $this->assertTrue($r['can_post']);
        $this->assertSame('100.00', $r['cost_amount']);
        $this->assertSame('-20.00', $r['gross_profit']);
    }

    public function test_last_allocation_consumes_remaining_cents(): void
    {
        $this->batch(
            factQty: '3',
            cost: '100.00'
        );

        $r = $this->calculate([
            $this->row(),
            $this->row(),
            $this->row(),
        ]);

        $this->assertTrue($r['can_post']);

        $this->assertSame('33.33', $r['items'][0]['cost_amount']);
        $this->assertSame('33.34', $r['items'][1]['cost_amount']);
        $this->assertSame('33.33', $r['items'][2]['cost_amount']);

        $last = $r['items'][2]['batches'][0];

        $this->assertTrue($last['is_exhausted']);
        $this->assertSame('0.00', $last['cost_left']);
        $this->assertSame('0.0000', $last['qty_left']);
        $this->assertSame('0.0000', $last['fact_qty_left']);

        $this->assertSame('100.00', $r['cost_amount']);
    }

    public function test_partial_shortage_hides_final_cost_and_profit(): void
    {
        $this->batch(
            factQty: '2',
            cost: '200.00'
        );

        $r = $this->calculate([
            $this->row('3'),
        ]);

        $item = $r['items'][0];

        $this->assertFalse($r['can_post']);
        $this->assertTrue($r['has_shortage']);

        $this->assertSame('3.0000', $item['required_qty']);
        $this->assertSame('2.0000', $item['available_qty']);
        $this->assertSame('1.0000', $item['shortage_qty']);

        $this->assertSame('200.00', $item['allocated_cost_amount']);

        $this->assertNull($item['cost_amount']);
        $this->assertNull($item['gross_profit']);
        $this->assertNull($item['average_unit_cost']);
        $this->assertNull($item['qty']);

        $this->assertNull($r['cost_amount']);
        $this->assertNull($r['gross_profit']);

        $this->assertSame('540.00', $r['total_amount']);
    }

    public function test_complete_shortage(): void
    {
        $r = $this->calculate([
            $this->row('2'),
        ]);

        $item = $r['items'][0];

        $this->assertFalse($r['can_post']);
        $this->assertTrue($r['has_shortage']);

        $this->assertSame('0.0000', $item['available_qty']);
        $this->assertSame('2.0000', $item['shortage_qty']);
        $this->assertSame('0.00', $r['allocated_cost_amount']);
        $this->assertSame([], $item['batches']);

        $this->assertNull($r['cost_amount']);
        $this->assertNull($r['gross_profit']);
    }

    public function test_ordinary_material_is_rejected(): void
    {
        $material = $this->material(
            retail: false
        );

        $this->assertRejected(
            [$this->row(material: $material)],
            'items.0.material_id'
        );
    }

    public function test_instrument_is_rejected(): void
    {
        $material = $this->material(
            retail: false,
            instrument: true
        );

        $this->assertRejected(
            [$this->row(material: $material)],
            'items.0.material_id'
        );
    }

    public function test_kit_is_rejected(): void
    {
        $material = $this->material(
            retail: false,
            kit: true
        );

        $this->assertRejected(
            [$this->row(material: $material)],
            'items.0.material_id'
        );
    }

    public function test_nonexistent_material_is_rejected(): void
    {
        $this->assertRejected(
            [$this->row(material: PHP_INT_MAX)],
            'items.0.material_id'
        );
    }

    public function test_fractional_sale_quantity_is_rejected(): void
    {
        $this->assertRejected(
            [$this->row('1.5')],
            'items.0.fact_qty'
        );
    }

    public function test_fractional_batch_balance_is_rejected(): void
    {
        $this->batch(
            factQty: '2.5',
            cost: '250.00'
        );

        $this->assertRejected(
            [$this->row()],
            'items'
        );
    }

    public function test_sale_of_single_unit_from_package(): void
    {
        $material = $this->material(
            weight: '10'
        );

        $this->batch(
            factQty: '10',
            cost: '1000.00',
            material: $material,
            packQty: '1'
        );

        $r = $this->calculate([
            $this->row(material: $material),
        ]);

        $item = $r['items'][0];
        $batch = $item['batches'][0];

        $this->assertTrue($r['can_post']);

        $this->assertSame('1.0000', $item['fact_qty']);
        $this->assertSame('0.1000', $item['qty']);
        $this->assertSame('0.1000', $batch['qty']);
        $this->assertSame('0.9000', $batch['qty_left']);
        $this->assertSame('9.0000', $batch['fact_qty_left']);
        $this->assertSame('100.00', $r['cost_amount']);
    }

    public function test_empty_invoice_cannot_be_posted(): void
    {
        $r = $this->calculate([]);

        $this->assertFalse($r['can_post']);
        $this->assertFalse($r['has_shortage']);
        $this->assertSame([], $r['items']);
        $this->assertSame('0.00', $r['total_amount']);
        $this->assertSame('0.00', $r['allocated_cost_amount']);

        $this->assertNull($r['cost_amount']);
        $this->assertNull($r['gross_profit']);
    }

    public function test_preview_without_batch_locks(): void
    {
        $this->batch();

        $locked = $this->calculate(
            [$this->row()],
            lockForUpdate: true
        );

        $unlocked = $this->calculate(
            [$this->row()],
            lockForUpdate: false
        );

        $this->assertSame($locked, $unlocked);
    }
}
