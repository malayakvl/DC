<?php

namespace Tests\Feature\Act;

use App\Services\Act\ActPostingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ActInstrumentPostingTest extends TestCase
{
    private const CLINIC_ID = 1;
    private const ACT_ID = 9633;
    private const STORE_ID = 2;

    private const TABLES = [
        'acts',
        'act_items',
        'store_batches',
        'store_balances',
        'store_movements',
        'act_service_financials',
        'act_material_financials',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        if (
            !app()->environment('testing')
            || DB::connection()->getDatabaseName() !== 'dentalcare_test'
        ) {
            throw new \LogicException(
                'Integration tests require dentalcare_test database.'
            );
        }

        $database = DB::selectOne(
            'SELECT current_database() AS db'
        )->db;

        if ($database !== 'dentalcare_test') {
            throw new \LogicException(
                'Unsafe database connection: ' . $database
            );
        }

        DB::statement(
            'SET search_path TO clinic_1, public, core'
        );
    }

    private function assertMoney(
        string $expected,
        mixed $actual,
        string $message = ''
    ): void {
        $this->assertNotNull($actual, $message);

        $this->assertSame(
            0,
            bccomp((string) $actual, $expected, 2),
            $message ?: "Expected {$expected}, got {$actual}"
        );
    }

    private function assertBatch(
        int $id,
        string $qty,
        string $fact,
        string $cost,
        ?int $uses
    ): void {
        $batch = DB::table('store_batches')
            ->where('id', $id)
            ->first();

        $this->assertNotNull($batch);

        $this->assertSame(
            0,
            bccomp((string) $batch->qty_left, $qty, 4),
            "Batch {$id}: qty_left"
        );

        $this->assertSame(
            0,
            bccomp((string) $batch->fact_qty_left, $fact, 4),
            "Batch {$id}: fact_qty_left"
        );

        $this->assertMoney(
            $cost,
            $batch->cost_left,
            "Batch {$id}: cost_left"
        );

        $this->assertSame(
            $uses,
            $batch->uses_left === null
                ? null
                : (int) $batch->uses_left,
            "Batch {$id}: uses_left"
        );
    }

    private function snapshot(): array
    {
        $result = [];

        foreach (self::TABLES as $table) {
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

    private function fixture(int $uses): array
    {
        $act = DB::table('acts')->where('id', self::ACT_ID)->sole();
        $this->assertSame('draft', $act->status);
        $template = DB::table('materials')->where('id', 16)->sole();
        $material = DB::table('materials')->insertGetId([
            'name' => 'Posting instrument ' . \Illuminate\Support\Str::uuid(),
            'category_id' => $template->category_id, 'producer_id' => $template->producer_id,
            'unit_id' => $template->unit_id, 'weightunit_id' => $template->weightunit_id,
            'weight' => 1, 'price' => 0, 'retail_price' => 0, 'price_per_unit' => 0,
            'percent' => 0, 'is_instrument' => true, 'is_kit' => false, 'expected_uses' => 50,
        ]);
        $batch = DB::table('store_batches')->insertGetId([
            'store_id' => self::STORE_ID, 'material_id' => $material,
            'arrived_at' => \Carbon\Carbon::parse($act->act_date)->subDay(),
            'qty' => 1, 'qty_left' => 1, 'fact_qty' => 1, 'fact_qty_left' => 1,
            'price_per_unit' => 1000, 'uses_total' => 50, 'uses_left' => $uses,
            'cost_total' => 1000, 'cost_left' => $uses * 20,
        ]);
        DB::table('store_balances')->insert([
            'store_id' => self::STORE_ID, 'material_id' => $material, 'qty' => 1, 'fact_qty' => 1,
        ]);
        return [(int) $material, (int) $batch];
    }

    private function makeRow(int $material, int $uses, array $broken = [], int $pricing = 19): array
    {
        return ['row_id' => (string) \Illuminate\Support\Str::uuid(), 'pricing_id' => $pricing,
            'quantity' => '1', 'components' => [['material_id' => $material,
                'quantity' => (string) $uses, 'mark_up' => '20', 'broken_batch_ids' => $broken]]];
    }

    private function scenario(int $initial, array $requests, bool $broken, array $expected): void
    {
        $before = $this->snapshot();
        DB::beginTransaction();
        try {
            [$material, $batch] = $this->fixture($initial);
            $rows = [];
            foreach ($requests as $i => $uses) {
                $rows[] = $this->makeRow($material, $uses, $broken ? [$batch] : [], $i === 0 ? 19 : 21);
            }
            $result = app(ActPostingService::class)->post(self::CLINIC_ID, self::ACT_ID, self::STORE_ID, $rows);
            $this->assertTrue($result['posted']);
            $this->assertSame('posted', DB::table('acts')->where('id', self::ACT_ID)->value('status'));
            $financials = DB::table('act_service_financials')->where('act_id', self::ACT_ID)->orderBy('id')->get();
            $this->assertCount(count($requests), $financials);
            $details = DB::table('act_material_financials')->whereIn('act_service_financial_id', $financials->pluck('id'))->get();
            $movements = DB::table('store_movements')->where('document_type', 'act')->where('document_id', self::ACT_ID)->get();
            $this->assertCount(count($expected), $details);
            $this->assertCount(count(array_filter($expected, fn ($e) => $e[0] !== 'zero_cost_use')), $movements);
            $actual = $details->sortBy('id')->values();
            foreach ($expected as $i => [$operation, $uses, $cost, $revenue, $physical]) {
                $d = $actual[$i];
                $this->assertSame($operation, $d->operation);
                $this->assertSame(self::STORE_ID, (int) $d->store_id);
                $this->assertSame($material, (int) $d->material_id);
                $this->assertTrue((bool) $d->is_instrument);
                $this->assertSame(0, bccomp((string) $d->uses_quantity, (string) $uses, 4));
                $this->assertSame(0, bccomp((string) $d->quantity, '0', 4));
                $this->assertMoney((string) $cost, $d->cost_amount);
                $this->assertMoney((string) $revenue, $d->revenue_amount);
                $this->assertMoney(bcsub((string) $revenue, (string) $cost, 2), $d->margin_amount);
                if ($operation === 'zero_cost_use') {
                    $this->assertNull($d->batch_id);
                    $this->assertNull($d->movement_id);
                    $this->assertSame(0, bccomp((string) $d->unit_cost, '0', 8));
                    $this->assertSame(0, bccomp((string) $d->markup_percent, '0', 4));
                } else {
                    $this->assertSame($batch, (int) $d->batch_id);
                    $m = $movements->firstWhere('id', $d->movement_id);
                    $this->assertNotNull($m);
                    $this->assertSame($batch, (int) $m->batch_id);
                    $this->assertSame(self::STORE_ID, (int) $m->store_id);
                    $this->assertSame($material, (int) $m->material_id);
                    $this->assertSame(-1, (int) $m->direction);
                    $this->assertSame(0, bccomp((string) $m->fact_qty, (string) $physical, 4));
                    $this->assertSame(0, bccomp((string) $m->uses_qty, (string) $uses, 4));
                    $this->assertMoney((string) $cost, $m->cost_amount);
                }
            }
            foreach ($financials as $i => $f) {
                $ds = $details->where('act_service_financial_id', $f->id);
                $used = $ds->where('operation', '!=', 'write_off');
                $this->assertSame(0, bccomp((string) $used->sum('uses_quantity'), (string) $requests[$i], 4));
                $this->assertMoney((string) $used->sum('cost_amount'), $f->materials_cost);
                $this->assertMoney((string) $used->sum('revenue_amount'), $f->materials_amount);
                $this->assertMoney((string) $ds->where('operation', 'write_off')->sum('cost_amount'), $f->loss_amount);
                $this->assertMoney(bcsub((string) $f->gross_margin, (string) $f->loss_amount, 2), $f->margin_after_losses);
            }
            $physical = $broken ? '0' : '1';
            $this->assertBatch($batch, $physical, $physical, '0', 0);
            $balance = DB::table('store_balances')->where('store_id', self::STORE_ID)->where('material_id', $material)->sole();
            $this->assertSame(0, bccomp((string) $balance->qty, $physical, 4));
            $this->assertSame(0, bccomp((string) $balance->fact_qty, $physical, 4));
            $this->assertSame(1, DB::transactionLevel());
        } finally {
            while (DB::transactionLevel() > 0) { DB::rollBack(); }
        }
        $this->assertSame($before, $this->snapshot());
    }

    public function test_exhaustion_preserves_physical_stock(): void
    { $this->scenario(5, [5], false, [['consume', 5, 100, 120, 0]]); }

    public function test_use_beyond_resource(): void
    { $this->scenario(5, [8], false, [['consume', 5, 100, 120, 0], ['zero_cost_use', 3, 0, 0, 0]]); }

    public function test_amortized_use(): void
    { $this->scenario(0, [3], false, [['zero_cost_use', 3, 0, 0, 0]]); }

    public function test_breakage_on_last_use(): void
    { $this->scenario(5, [5], true, [['consume', 5, 100, 120, 0], ['write_off', 0, 0, 0, 1]]); }

    public function test_amortized_breakage(): void
    { $this->scenario(0, [3], true, [['zero_cost_use', 3, 0, 0, 0], ['write_off', 0, 0, 0, 1]]); }

    public function test_shared_resource_between_services(): void
    { $this->scenario(5, [3, 4], false, [['consume', 3, 60, 72, 0], ['consume', 2, 40, 48, 0], ['zero_cost_use', 2, 0, 0, 0]]); }

    public function test_multiple_null_movement_ids(): void
    { $this->scenario(0, [3, 4], false, [['zero_cost_use', 3, 0, 0, 0], ['zero_cost_use', 4, 0, 0, 0]]); }

    public function test_zero_cost_financial_failure_rolls_back(): void
    {
        DB::beginTransaction();
        try {
            [$material] = $this->fixture(5);
            DB::statement("ALTER TABLE act_material_financials ADD CONSTRAINT test_zero_cost_failure CHECK (operation <> 'zero_cost_use') NOT VALID");
            $before = $this->snapshot();
            try {
                app(ActPostingService::class)->post(self::CLINIC_ID, self::ACT_ID, self::STORE_ID, [$this->makeRow($material, 8)]);
                $this->fail('Expected financial constraint violation.');
            } catch (\Illuminate\Database\QueryException $e) {
                $this->assertSame('23514', (string) $e->getCode());
                $this->assertStringContainsString('test_zero_cost_failure', $e->getMessage());
            }
            $this->assertSame(1, DB::transactionLevel());
            $this->assertSame($before, $this->snapshot());
        } finally {
            while (DB::transactionLevel() > 0) { DB::rollBack(); }
        }
    }

    public function test_invalid_financial_store_context_is_rejected(): void
    {
        DB::beginTransaction();
        try {
            [$material] = $this->fixture(0);
            $act = DB::table('acts')->where('id', self::ACT_ID)->sole();
            $row = app(\App\Services\Act\ActCalculationService::class)->calculate(self::STORE_ID,
                \Carbon\Carbon::parse($act->act_date)->toDateString(), [$this->makeRow($material, 3)], true)['rows'][0];
            $item = DB::table('act_items')->insertGetId(['act_id' => self::ACT_ID, 'service_id' => 19,
                'qty' => 1, 'price' => $row['total'], 'total' => $row['total']]);
            $context = ['act_id' => self::ACT_ID, 'store_id' => 0, 'filial_id' => $act->filial_id,
                'patient_id' => $act->patient_id, 'doctor_id' => $act->doctor_id,
                'currency_id' => $act->currency_id, 'performed_at' => $act->act_date];
            $before = $this->snapshot();
            try {
                app(\App\Services\Act\ActFinancialService::class)->saveService($context, $item, $row);
                $this->fail('Invalid financial store accepted.');
            } catch (\LogicException $e) {
                $this->assertSame('Некоректний склад фінансового запису.', $e->getMessage());
            }
            $this->assertSame($before, $this->snapshot());
        } finally {
            while (DB::transactionLevel() > 0) { DB::rollBack(); }
        }
    }
}
