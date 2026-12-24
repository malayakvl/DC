<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use Tests\Support\StoreReportTestCase;

class StoreCriticalStockIsolationTest extends StoreReportTestCase
{
    private function fixture(): array
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('dentalcare_test', DB::selectOne('SELECT current_database() AS name')->name);
        $this->assertSame(1, DB::transactionLevel());
        $this->createReportContext();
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
        DB::statement("CREATE SCHEMA {$b}");
        foreach (['stores', 'materials', 'material_categories', 'units', 'suppliers',
            'store_balances', 'store_batches', 'store_movements', 'act_material_financials', 'store_material_settings'] as $table) {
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
        DB::table("{$b}.stores")->where('id', $store)->update(['clinic_id' => 2]);
        DB::table("{$b}.materials")->where('id', $material)->update(['name' => 'Second Clinic Resource', 'expected_uses' => 30]);
        DB::table("{$b}.store_batches")->update(['uses_total' => 30, 'uses_left' => 30]);
        DB::table("{$b}.store_movements")->update(['uses_qty' => 30]);
        $this->assertSame(3, DB::table("{$b}.store_batches")->count());
        $this->settings($a, $store, $material, 10);
        $this->settings($b, $store, $material, 85);
        return compact('a', 'b', 'store', 'material');
    }

    private function settings(string $schema, int $store, int $material, int $minimum): void
    {
        DB::table("{$schema}.store_material_settings")->insert([
            'store_id' => $store, 'material_id' => $material, 'min_uses_left' => $minimum,
            'analysis_days' => 10, 'lead_time_days' => 7, 'safety_days' => 3,
        ]);
    }

    // Synthetic SQL fixtures only in the cloned schema; real posting is covered by IntegrationTest.
    private function consume(string $schema, int $store, int $material, int $uses): void
    {
        $batch = DB::table("{$schema}.store_batches")->where('store_id', $store)
            ->where('material_id', $material)->orderBy('id')->first();
        $this->assertNotNull($batch);
        $this->assertGreaterThan($uses, (int) $batch->uses_left);
        $id = (int) DB::table("{$schema}.store_movements")->max('id') + 1;
        $cost = bcdiv(bcmul((string) $batch->cost_left, (string) $uses, 8), (string) $batch->uses_left, 2);
        DB::table("{$schema}.store_movements")->insert([
            'id' => $id, 'store_id' => $store, 'material_id' => $material, 'batch_id' => $batch->id,
            'direction' => -1, 'qty' => 0, 'fact_qty' => 0, 'uses_qty' => $uses,
            'cost_amount' => $cost, 'price_per_unit' => $batch->price_per_unit,
            'document_type' => 'act', 'document_id' => 999999, 'created_at' => DB::raw('CURRENT_TIMESTAMP'),
        ]);
        DB::table("{$schema}.act_material_financials")->insert([
            'store_id' => $store,
            'id' => $id, 'act_service_financial_id' => 1, 'material_id' => $material,
            'batch_id' => $batch->id, 'movement_id' => $id, 'is_instrument' => true,
            'quantity' => 0, 'uses_quantity' => $uses, 'unit_cost' => bcdiv($cost, (string) $uses, 8),
            'cost_amount' => $cost, 'markup_percent' => 0, 'gross_revenue' => 0,
            'discount_amount' => 0, 'operation' => 'consume', 'created_at' => DB::raw('CURRENT_TIMESTAMP'),
        ]);
        DB::table("{$schema}.store_batches")->where('id', $batch->id)->update([
            'uses_left' => (int) $batch->uses_left - $uses,
            'cost_left' => bcsub((string) $batch->cost_left, $cost, 2),
        ]);
    }

    private function report(string $schema, int $store): array
    {
        return DB::select('SELECT * FROM core.get_critical_stock_report(?::text, ?::bigint)', [$schema, $store]);
    }

    private function row(string $schema, int $store, int $material): object
    {
        $rows = $this->report($schema, $store);
        $this->assertCount(1, $rows);
        $this->assertSame($material, (int) $rows[0]->material_id);
        return $rows[0];
    }

    private function decimal(string $expected, mixed $actual): void
    {
        $this->assertNotNull($actual);
        $this->assertSame(0, bccomp($expected, (string) $actual, 4));
    }

    public function test_explicit_schema_isolates_stock_settings_and_consumption(): void
    {
        $f = $this->fixture();
        $this->consume($f['b'], $f['store'], $f['material'], 10);
        $original = DB::selectOne('SHOW search_path')->search_path;
        try {
            foreach ([$f['a'], $f['b']] as $schema) {
                DB::selectOne("SELECT set_config('search_path', ?, false)", [$schema . ', public, core']);
                $before = DB::selectOne('SHOW search_path')->search_path;
                $a = $this->row($f['a'], $f['store'], $f['material']);
                $b = $this->row($f['b'], $f['store'], $f['material']);
                $this->assertSame('First Clinic Resource', $a->material_name);
                $this->assertSame('Second Clinic Resource', $b->material_name);
                foreach (['forecast_stock'=>'60', 'min_uses_left'=>'10', 'period_consumption'=>'0', 'period_losses'=>'0'] as $key => $value) {
                    $this->decimal($value, $a->$key);
                }
                foreach (['forecast_stock'=>'80', 'min_uses_left'=>'85', 'period_consumption'=>'10', 'period_losses'=>'0', 'avg_daily_consumption'=>'1', 'reorder_point'=>'95', 'days_remaining'=>'80'] as $key => $value) {
                    $this->decimal($value, $b->$key);
                }
                $this->assertSame('insufficient_data', $a->status);
                $this->assertNull($a->reorder_point);
                $this->assertSame('critical', $b->status);
                $this->assertSame(DB::selectOne('SELECT CURRENT_DATE AS d')->d, $b->recommended_order_date);
                $this->assertSame($before, DB::selectOne('SHOW search_path')->search_path);
            }
        } finally {
            DB::selectOne("SELECT set_config('search_path', ?, false)", [$original]);
        }
    }

    public function test_monitoring_settings_are_isolated_between_schemas(): void
    {
        $f = $this->fixture();

        $settings = DB::table($f['b'] . '.store_material_settings')
            ->where('store_id', $f['store'])
            ->where('material_id', $f['material']);

        // Отключаем мониторинг во второй клинике.
        $this->assertSame(
            1,
            $settings->update(['is_monitored' => false])
        );

        $this->assertSame([], $this->report($f['b'], $f['store']));

        // Первая клиника продолжает работать
        // со своими индивидуальными настройками.
        $a = $this->row($f['a'], $f['store'], $f['material']);

        $this->decimal('60', $a->forecast_stock);
        $this->decimal('10', $a->min_uses_left);

        $this->assertEquals(10, $a->analysis_days);

        // Сбрасываем настройки второй клиники.
        $this->assertSame(1, $settings->delete());

        // Вторая клиника возвращается
        // к автоматическому мониторингу.
        $b = $this->row($f['b'], $f['store'], $f['material']);

        $this->assertSame('Second Clinic Resource', $b->material_name);

        $this->decimal('90', $b->forecast_stock);

        $this->assertNull($b->min_qty);
        $this->assertNull($b->min_fact_qty);
        $this->assertNull($b->min_uses_left);

        $this->assertEquals(30, $b->analysis_days);
        $this->assertEquals(7, $b->lead_time_days);
        $this->assertEquals(3, $b->safety_days);

        $this->assertSame('insufficient_data', $b->status);

        $this->assertFalse($settings->exists());

        // Сброс настроек второй клиники
        // никак не влияет на первую.
        $after = $this->row($f['a'], $f['store'], $f['material']);

        $this->assertEquals($a, $after);
    }

    public function test_same_material_in_two_populated_stores_has_independent_forecasts(): void
    {
        $f = $this->fixture();
        $s = $f['b'];
        $second = $f['store'] + 1;
        $store = (array) DB::table("{$s}.stores")->where('id', $f['store'])->sole();
        $store['id'] = $second;
        $store['name'] = 'Second Warehouse';
        $store['is_main'] = false;
        DB::table("{$s}.stores")->insert($store);
        $batch = DB::table("{$s}.store_batches")->orderBy('id')->first();
        DB::table("{$s}.store_batches")->where('id', $batch->id)->update(['store_id' => $second]);
        DB::table("{$s}.store_movements")->where('batch_id', $batch->id)->update(['store_id' => $second]);
        DB::table("{$s}.store_balances")->where('store_id', $f['store'])->where('material_id', $f['material'])->update([
            'qty' => DB::raw('qty - ' . (string) $batch->qty_left), 'fact_qty' => DB::raw('fact_qty - ' . (string) $batch->fact_qty_left),
        ]);
        DB::table("{$s}.store_balances")->insert(['store_id' => $second, 'material_id' => $f['material'], 'qty' => $batch->qty_left, 'fact_qty' => $batch->fact_qty_left]);
        DB::table("{$s}.store_material_settings")->update(['min_uses_left' => 5]);
        $this->settings($s, $second, $f['material'], 15);
        $this->consume($s, $second, $f['material'], 10);
        $a = $this->row($s, $f['store'], $f['material']);
        $b = $this->row($s, $second, $f['material']);
        foreach (['forecast_stock'=>'60', 'min_uses_left'=>'5', 'period_consumption'=>'0', 'fact_qty'=>'2'] as $key => $value) {
            $this->decimal($value, $a->$key);
        }
        foreach (['forecast_stock'=>'20', 'min_uses_left'=>'15', 'period_consumption'=>'10', 'reorder_point'=>'25', 'days_remaining'=>'20', 'fact_qty'=>'1'] as $key => $value) {
            $this->decimal($value, $b->$key);
        }
        $this->assertSame('insufficient_data', $a->status);
        $this->assertSame('reorder', $b->status);
        $this->assertSame([], $this->report($s, $second + 1));
    }
}
