<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use Tests\Support\StoreReportTestCase;

class StoreInstrumentResourceIsolationTest extends StoreReportTestCase
{
    private const DATE_BEFORE = '2026-01-14';
    private const REPORT_DATE = '2026-01-15';
    private const DATE_AFTER = '2026-01-16';
    private const TABLES = [
        'stores',
        'materials',
        'material_categories',
        'units',
        'suppliers',
        'store_balances',
        'store_batches',
        'store_movements',
        'act_material_financials',
        'inventories',
        'inventory_items',
        'inventory_materials',
    ];

    private function fixture(): array
    {
        $this->createReportContext();
        $this->assertSame('dentalcare_test', DB::selectOne('SELECT current_database() AS name')->name);
        $this->assertGreaterThan(0, DB::transactionLevel());
        $a = $this->clinicSchema();
        $b = 'clinic_2';
        $this->assertNotSame($a, $b);
        $payload = $this->createInvoicePayload();
        $store = (int) $payload['store_id'];
        $material = (int) $payload['rows'][0]['product_id'];
        DB::table("{$a}.materials")->where('id', $material)->update([
            'name' => 'First Clinic Resource', 'is_instrument' => true,
            'expected_uses' => 20, 'weight' => 3,
        ]);
        $payload['rows'][0] = array_replace($payload['rows'][0], [
            'quantity' => 1, 'fact_qty' => 3, 'pack_qty' => 3, 'price' => 100,
        ]);
        $payload['status'] = 'posted';
        $this->assertSame('posted', $this->saveInvoice($payload)->status);
        DB::table("{$a}.store_movements")->where('store_id', $store)->where('material_id', $material)
            ->update(['created_at' => self::REPORT_DATE . ' 10:00:00']);
        DB::table("{$a}.store_batches")->where('store_id', $store)->where('material_id', $material)
            ->update(['arrived_at' => self::REPORT_DATE]);
        DB::statement("CREATE SCHEMA {$b}");
        foreach (self::TABLES as $table) {
            DB::statement("CREATE TABLE {$b}.{$table} (LIKE {$a}.{$table} INCLUDING ALL)");
        }
        foreach (['material_categories', 'units', 'suppliers'] as $table) {
            DB::statement("INSERT INTO {$b}.{$table} SELECT * FROM {$a}.{$table}");
        }
        foreach (['stores' => $store, 'materials' => $material] as $table => $id) {
            DB::statement("INSERT INTO {$b}.{$table} SELECT * FROM {$a}.{$table} WHERE id = ?", [$id]);
        }
        foreach (['store_balances', 'store_batches', 'store_movements'] as $table) {
            DB::statement("INSERT INTO {$b}.{$table} SELECT * FROM {$a}.{$table} WHERE store_id = ? AND material_id = ?", [$store, $material]);
        }
        DB::table("{$b}.stores")->where('id', $store)->update(['clinic_id' => 2, 'name' => 'Second Clinic Warehouse']);
        DB::table("{$b}.materials")->where('id', $material)->update(['name' => 'Second Clinic Resource', 'expected_uses' => 30]);
        $batches = DB::table("{$b}.store_batches")->orderBy('id')->get();
        $this->assertCount(3, $batches);
        foreach ($batches as $batch) {
            DB::table("{$b}.store_batches")->where('id', $batch->id)->update([
                'uses_total' => 30, 'uses_left' => 30, 'cost_total' => 100, 'cost_left' => 100,
                'price_per_unit' => 100,
            ]);
            DB::table("{$b}.store_movements")->where('batch_id', $batch->id)->update([
                'uses_qty' => 30, 'cost_amount' => 100, 'price_per_unit' => 100,
            ]);
        }
        return compact('a', 'b', 'store', 'material') + ['batch' => (int) $batches[0]->id];
    }

    private function consume(array $f): void
    {
        $b = $f['b'];
        // Explicit ID: cloned defaults may reference the original sequence.
        $id = (int) DB::table("{$b}.store_movements")->max('id') + 1;
        DB::table("{$b}.store_movements")->insert([
            'id' => $id, 'store_id' => $f['store'], 'material_id' => $f['material'],
            'batch_id' => $f['batch'], 'direction' => -1, 'qty' => 0, 'fact_qty' => 0,
            'uses_qty' => 5, 'cost_amount' => '16.67', 'price_per_unit' => '3.33333333',
            'document_type' => 'act', 'document_id' => 999999,
            'created_at' => self::DATE_AFTER . ' 12:00:00', 'updated_at' => self::DATE_AFTER . ' 12:00:00',
        ]);
        DB::table("{$b}.act_material_financials")->insert([
            'id' => 1, 'act_service_financial_id' => 1, 'material_id' => $f['material'],
            'store_id' => $f['store'],
            'batch_id' => $f['batch'], 'movement_id' => $id, 'is_instrument' => true,
            'quantity' => 0, 'uses_quantity' => 5, 'unit_cost' => '3.33333333',
            'cost_amount' => '16.67', 'markup_percent' => 0, 'gross_revenue' => '16.67',
            'discount_amount' => 0,
            'operation' => 'consume', 'created_at' => self::DATE_AFTER . ' 12:00:00',
        ]);
        DB::table("{$b}.store_batches")->where('id', $f['batch'])->update([
            'uses_left' => 25, 'cost_left' => '83.33',
        ]);
    }

    private function report(array $f, string $schema, ?string $date = null, ?string $search = null, int $page = 1): array
    {
        $r = DB::selectOne('SELECT core.get_store_instrument_resources_report(?::text, ?::bigint, ?::date, NULL::bigint, ?::text, NULL::text, false, ?::integer, 25) AS report', [$schema, $f['store'], $date, $search, $page]);
        return json_decode($r->report, true, 512, JSON_THROW_ON_ERROR);
    }

    private function details(array $f, string $schema, ?string $date = null, int $page = 1, int $perPage = 25): array
    {
        $r = DB::selectOne('SELECT core.get_store_instrument_resource_details_report(?::text, ?::bigint, ?::bigint, ?::date, ?::integer, ?::integer) AS report', [$schema, $f['store'], $f['material'], $date, $page, $perPage]);
        return json_decode($r->report, true, 512, JSON_THROW_ON_ERROR);
    }

    private function decimal(string $expected, mixed $actual): void
    {
        $this->assertNotNull($actual);
        $this->assertSame(0, bccomp($expected, (string) $actual, 4));
    }

    private function check(array $f, string $schema, ?string $date, bool $consumed = false): void
    {
        $second = $schema === $f['b'];
        $expected = [
            'batches_count' => '3', 'active_batches_count' => '3',
            'new_batches_count' => $consumed ? '2' : '3', 'working_batches_count' => $consumed ? '1' : '0',
            'low_resource_batches_count' => '0', 'fully_depreciated_batches_count' => '0',
            'depleted_batches_count' => '0', 'unknown_batches_count' => '0',
            'qty_left' => '1', 'fact_qty_left' => '3', 'uses_total' => $second ? '90' : '60',
            'uses_consumed' => $consumed ? '5' : '0', 'uses_written_off' => '0',
            'uses_left' => $consumed ? '85' : ($second ? '90' : '60'),
            'cost_total' => $second ? '300' : '100', 'consumed_cost' => $consumed ? '16.67' : '0',
            'written_off_cost' => '0', 'cost_left' => $consumed ? '283.33' : ($second ? '300' : '100'),
        ];
        $r = $this->report($f, $schema, $date);
        $d = $this->details($f, $schema, $date);
        $this->assertCount(1, $r['data']);
        $this->assertCount(3, $d['data']);
        $this->assertEquals($f['material'], $r['data'][0]['material_id']);
        $this->assertSame($second ? 'Second Clinic Resource' : 'First Clinic Resource', $r['data'][0]['material_name']);
        $this->assertEquals(1, $r['pagination']['total']);
        $this->assertEquals(3, $d['pagination']['total']);
        foreach ($expected as $key => $value) {
            foreach ([$r['data'][0], $r['summary'], $d['summary']] as $row) {
                $this->decimal($value, $row[$key]);
            }
        }
        $this->decimal('3', $r['data'][0]['fact_qty']);
        $this->decimal('3', $d['summary']['fact_qty']);
        foreach ($d['data'] as $detail) {
            $this->decimal('1', $detail['fact_qty']);
            $this->decimal('1', $detail['fact_qty_left']);
        }
        $batch = collect($d['data'])->first(fn ($row) => (int) $row['batch_id'] === $f['batch']);
        $this->assertNotNull($batch);
        $this->assertSame($consumed ? 'working' : 'new', $batch['resource_status']);
        $this->decimal($consumed ? '5' : '0', $batch['uses_consumed']);
        $this->decimal($consumed ? '16.67' : '0', $batch['consumed_cost']);
    }

    public function test_current_and_historical_reports_isolate_clinics(): void
    {
        $f = $this->fixture();
        $this->consume($f);
        foreach ([null, self::REPORT_DATE, self::DATE_AFTER] as $date) {
            $this->check($f, $f['a'], $date);
            $this->check($f, $f['b'], $date, $date !== self::REPORT_DATE);
        }
    }

    public function test_explicit_schema_overrides_search_path(): void
    {
        $f = $this->fixture();
        $this->consume($f);
        $original = DB::selectOne('SHOW search_path')->search_path;
        try {
            foreach ([$f['a'], $f['b']] as $schema) {
                DB::selectOne("SELECT set_config('search_path', ?, false)", [$schema . ', public, core']);
                $before = DB::selectOne('SHOW search_path')->search_path;
                foreach ([null, self::DATE_AFTER] as $date) {
                    $this->check($f, $f['a'], $date);
                    $this->check($f, $f['b'], $date, true);
                }
                $this->assertSame($before, DB::selectOne('SHOW search_path')->search_path);
            }
        } finally {
            DB::selectOne("SELECT set_config('search_path', ?, false)", [$original]);
        }
    }

    public function test_before_receipt_reports_are_empty(): void
    {
        $f = $this->fixture();
        foreach ([$f['a'], $f['b']] as $schema) {
            foreach ([$this->report($f, $schema, self::DATE_BEFORE), $this->details($f, $schema, self::DATE_BEFORE)] as $r) {
                $this->assertSame([], $r['data']);
                $this->assertEquals(0, $r['pagination']['total']);
                foreach ($r['summary'] as $value) { $this->decimal('0', $value); }
            }
        }
    }

    public function test_consumption_does_not_change_other_clinic_or_previous_date(): void
    {
        $f = $this->fixture();
        $before = [$this->report($f, $f['a']), $this->details($f, $f['a']), $this->report($f, $f['b'], self::REPORT_DATE), $this->details($f, $f['b'], self::REPORT_DATE)];
        $this->consume($f);
        $this->assertSame($before, [$this->report($f, $f['a']), $this->details($f, $f['a']), $this->report($f, $f['b'], self::REPORT_DATE), $this->details($f, $f['b'], self::REPORT_DATE)]);
        $this->check($f, $f['b'], null, true);
    }

    public function test_search_and_pagination_are_isolated(): void
    {
        $f = $this->fixture();
        $this->consume($f);
        $this->assertSame([], $this->report($f, $f['a'], search: 'Second Clinic Resource')['data']);
        $this->assertCount(1, $this->report($f, $f['b'], search: 'Second Clinic Resource')['data']);
        foreach ([$f['a'], $f['b']] as $schema) {
            $full = $this->details($f, $schema);
            for ($page = 1; $page <= 4; $page++) {
                $r = $this->details($f, $schema, null, $page, 1);
                $this->assertSame($full['summary'], $r['summary']);
                $this->assertSame($page <= 3 ? [$full['data'][$page - 1]] : [], $r['data']);
            }
            $r = $this->report($f, $schema, page: 2);
            $this->assertSame([], $r['data']);
            $this->assertSame($this->report($f, $schema)['summary'], $r['summary']);
        }
    }

    private function snapshot(string $schema): array
    {
        $result = [];

        foreach (self::TABLES as $table) {
            $q = DB::table("{$schema}.{$table}");

            switch ($table) {
                case 'store_balances':
                    $q->orderBy('store_id')
                        ->orderBy('material_id');
                    break;

                case 'inventory_materials':
                    $q->orderBy('inventory_id')
                        ->orderBy('material_id');
                    break;

                default:
                    $q->orderBy('id');
                    break;
            }

            $result[$table] = $q->get()
                ->map(fn ($row) => (array) $row)
                ->all();
        }

        return $result;
    }

    public function test_reports_are_read_only(): void
    {
        $f = $this->fixture();
        $this->consume($f);
        foreach ([$f['a'], $f['b']] as $schema) {
            $before = $this->snapshot($schema);
            foreach ([null, self::DATE_BEFORE, self::REPORT_DATE, self::DATE_AFTER] as $date) {
                $this->report($f, $schema, $date);
                $this->details($f, $schema, $date);
            }
            $this->assertSame($before, $this->snapshot($schema));
        }
    }
}
