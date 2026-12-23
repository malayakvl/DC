<?php

namespace Tests\Feature\Store;

use App\Services\Act\ActPostingService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StoreInstrumentResourceLifecycleTest extends TestCase
{
    private const CLINIC_ID = 1;
    private const ACT_ID = 9633;
    private const STORE_ID = 2;

    private const TABLES = [
        'materials',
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
            'name' => 'Resource lifecycle ' . \Illuminate\Support\Str::uuid(),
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

    private function report(int $material, ?string $status, bool $hideZero): array
    {
        $name = DB::table('materials')->where('id', $material)->value('name');
        $result = DB::selectOne(
            'SELECT core.get_store_instrument_resources_report(?, ?, NULL::date, NULL::bigint, ?, ?, ?, 1, 25) AS report',
            ['clinic_1', self::STORE_ID, $name, $status, $hideZero ? 'true' : 'false']
        );
        return json_decode($result->report, true, 512, JSON_THROW_ON_ERROR);
    }

    private function details(int $material): array
    {
        $result = DB::selectOne(
            'SELECT core.get_store_instrument_resource_details_report(?, ?, ?, NULL::date, 1, 25) AS report',
            ['clinic_1', self::STORE_ID, $material]
        );
        return json_decode($result->report, true, 512, JSON_THROW_ON_ERROR);
    }

    private function assertReportState(int $material, int $batch, string $status, int $physical, int $consumed): void
    {
        $details = $this->details($material);
        $this->assertCount(1, $details['data']);
        $this->assertSame(1, (int) $details['pagination']['total']);
        $row = $details['data'][0];
        $this->assertSame($batch, (int) $row['batch_id']);
        $this->assertSame($status, $row['resource_status']);
        $report = $this->report($material, $status, false);
        $this->assertCount(1, $report['data']);
        $this->assertSame(1, (int) $report['pagination']['total']);
        $this->assertSame($material, (int) $report['data'][0]['material_id']);
        foreach ([$row, $details['summary'], $report['data'][0], $report['summary']] as $data) {
            foreach (['fact_qty_left' => $physical, 'qty_left' => $physical,
                'uses_total' => 50, 'uses_consumed' => $consumed,
                'uses_written_off' => 0, 'uses_left' => 50 - $consumed] as $key => $expected) {
                $this->assertArrayHasKey($key, $data);
                $this->assertSame(0, bccomp((string) $data[$key], (string) $expected, 4), $key);
            }
            $this->assertMoney('1000', $data['cost_total']);
            $this->assertMoney((string) ($consumed * 20), $data['consumed_cost']);
            $this->assertMoney('0', $data['written_off_cost']);
            $this->assertMoney((string) ((50 - $consumed) * 20), $data['cost_left']);
        }
        foreach ([$details['summary'], $report['data'][0], $report['summary']] as $data) {
            $this->assertSame(1, (int) $data['batches_count']);
            $this->assertSame($status === 'new' ? 1 : 0, (int) $data['active_batches_count']);
            foreach (['new', 'working', 'low_resource', 'fully_depreciated', 'depleted', 'unknown'] as $candidate) {
                $this->assertArrayHasKey($candidate . '_batches_count', $data);
                $this->assertSame($candidate === $status ? 1 : 0, (int) $data[$candidate . '_batches_count']);
            }
        }
        $visible = $this->report($material, $status, true);
        $this->assertCount($physical, $visible['data']);
        $this->assertSame($physical, (int) $visible['pagination']['total']);
        $this->assertSame($physical, (int) $visible['summary']['batches_count']);
        $wrong = $this->report($material, $status === 'new' ? 'fully_depreciated' : 'new', false);
        $this->assertSame([], $wrong['data']);
        $this->assertSame(0, (int) $wrong['summary']['batches_count']);
    }

    private function runLifecycle(int $requested, bool $broken): void
    {
        $before = $this->snapshot();
        DB::beginTransaction();
        try {
            [$material, $batch] = $this->fixture(50);
            $this->assertReportState($material, $batch, 'new', 1, 0);
            $result = app(ActPostingService::class)->post(self::CLINIC_ID, self::ACT_ID, self::STORE_ID,
                [$this->makeRow($material, $requested, $broken ? [$batch] : [])]);
            $this->assertTrue($result['posted']);
            $physical = $broken ? 0 : 1;
            $this->assertBatch($batch, (string) $physical, (string) $physical, '0', 0);
            $this->assertReportState($material, $batch, $broken ? 'depleted' : 'fully_depreciated', $physical, 50);
            $financials = DB::table('act_material_financials')->where('material_id', $material)->get();
            $zero = $financials->where('operation', 'zero_cost_use');
            $this->assertCount($requested > 50 ? 1 : 0, $zero);
            foreach ($zero as $entry) {
                $this->assertNull($entry->batch_id);
                $this->assertNull($entry->movement_id);
                $this->assertSame($requested - 50, (int) $entry->uses_quantity);
                $this->assertMoney('0', $entry->cost_amount);
            }
            $this->assertCount($broken ? 1 : 0, $financials->where('operation', 'write_off'));
            $this->assertSame(1, DB::transactionLevel());
        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        }
        $this->assertSame($before, $this->snapshot());
    }

    public function test_full_amortization_remains_visible(): void
    {
        $this->runLifecycle(50, false);
    }

    public function test_zero_cost_uses_do_not_inflate_batch_resource(): void
    {
        $this->runLifecycle(53, false);
    }

    public function test_physical_write_off_preserves_batch_history(): void
    {
        $this->runLifecycle(53, true);
    }
}
