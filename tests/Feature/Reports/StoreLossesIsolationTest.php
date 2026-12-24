<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use Tests\Support\StoreReportTestCase;

class StoreLossesIsolationTest extends StoreReportTestCase
{
    private const DATE_BEFORE = '2026-01-14';
    private const REPORT_DATE = '2026-01-15';
    private const DATE_AFTER = '2026-01-16';
    private const TABLES = [
        'stores', 'materials', 'material_categories', 'units', 'suppliers',
        'store_balances', 'store_batches', 'store_movements', 'act_material_financials',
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

    private function loss(array $f, int $batchId, int $document): void
    {
        $s = $f['b'];
        $batch = DB::table("{$s}.store_batches")->where('id', $batchId)->sole();
        $id = (int) DB::table("{$s}.store_movements")->max('id') + 1;
        DB::table("{$s}.store_movements")->insert([
            'id' => $id, 'store_id' => $batch->store_id, 'material_id' => $batch->material_id,
            'batch_id' => $batchId, 'direction' => -1, 'qty' => $batch->qty_left,
            'fact_qty' => $batch->fact_qty_left, 'uses_qty' => $batch->uses_left,
            'cost_amount' => $batch->cost_left, 'price_per_unit' => $batch->price_per_unit,
            'document_type' => 'act', 'document_id' => $document,
            'created_at' => self::DATE_AFTER . ' 12:00:00', 'updated_at' => self::DATE_AFTER . ' 12:00:00',
        ]);
        DB::table("{$s}.act_material_financials")->insert([
            'store_id' => $batch->store_id,
            'id' => $id, 'act_service_financial_id' => 1, 'material_id' => $batch->material_id,
            'batch_id' => $batchId, 'movement_id' => $id, 'is_instrument' => true,
            'quantity' => 0, 'uses_quantity' => $batch->uses_left, 'unit_cost' => bcdiv((string) $batch->cost_left, (string) $batch->uses_left, 8),
            'cost_amount' => $batch->cost_left, 'markup_percent' => 0, 'gross_revenue' => 0,
            'discount_amount' => 0, 'operation' => 'write_off', 'created_at' => self::DATE_AFTER . ' 12:00:00',
        ]);
        DB::table("{$s}.store_batches")->where('id', $batchId)->update([
            'qty_left' => 0, 'fact_qty_left' => 0, 'uses_left' => 0, 'cost_left' => 0,
        ]);
    }

    private function report(array $f, string $schema, int $page = 1, int $per = 25, ?int $store = null, string $to = self::DATE_AFTER): array
    {
        $r = DB::selectOne('SELECT core.get_store_losses_report(?::text, ?::bigint, ?::date, ?::date, NULL::bigint, NULL::text, NULL::text, NULL::boolean, ?::integer, ?::integer) AS report', [$schema, $store ?? $f['store'], self::DATE_BEFORE, $to, $page, $per]);
        return json_decode($r->report, true, 512, JSON_THROW_ON_ERROR);
    }

    private function details(array $f, string $schema, int $page = 1, int $per = 25, ?int $store = null, string $to = self::DATE_AFTER): array
    {
        $r = DB::selectOne('SELECT core.get_store_losses_details_report(?::text, ?::bigint, ?::bigint, ?::date, ?::date, NULL::text, NULL::boolean, ?::integer, ?::integer) AS report', [$schema, $store ?? $f['store'], $f['material'], self::DATE_BEFORE, $to, $page, $per]);
        return json_decode($r->report, true, 512, JSON_THROW_ON_ERROR);
    }

    private function coreRows(array $f, string $schema): array
    {
        return DB::select('SELECT * FROM core.get_store_losses_core(?::text, ?::bigint, ?::date, ?::date)', [$schema, $f['store'], self::DATE_BEFORE, self::DATE_AFTER]);
    }

    private function decimal(string $expected, mixed $actual): void
    {
        $this->assertNotNull($actual);
        $this->assertSame(0, bccomp($expected, (string) $actual, 4));
    }

    public function test_losses_are_isolated_by_explicit_schema(): void
    {
        $f = $this->fixture();
        $this->loss($f, $f['batch'], 999999);
        $original = DB::selectOne('SHOW search_path')->search_path;
        try {
            foreach ([$f['a'], $f['b']] as $schema) {
                DB::selectOne("SELECT set_config('search_path', ?, false)", [$schema . ', public, core']);
                $before = DB::selectOne('SHOW search_path')->search_path;
                $this->assertSame([], $this->coreRows($f, $f['a']));
                $this->assertSame([], $this->report($f, $f['a'])['data']);
                $this->assertSame([], $this->details($f, $f['a'])['data']);
                $this->assertCount(1, $this->coreRows($f, $f['b']));
                $r = $this->report($f, $f['b']);
                $d = $this->details($f, $f['b']);
                $this->assertCount(1, $r['data']);
                $this->assertCount(1, $d['data']);
                $this->assertSame('Second Clinic Resource', $r['data'][0]['material_name']);
                $this->decimal('100', $r['summary']['loss_amount']);
                $this->decimal('100', $d['summary']['loss_amount']);
                $this->assertSame($before, DB::selectOne('SHOW search_path')->search_path);
            }
        } finally {
            DB::selectOne("SELECT set_config('search_path', ?, false)", [$original]);
        }
    }

    public function test_other_store_and_previous_period_exclude_losses(): void
    {
        $f = $this->fixture();
        $this->loss($f, $f['batch'], 999999);
        foreach ([$this->report($f, $f['b'], store: $f['store'] + 1), $this->details($f, $f['b'], store: $f['store'] + 1), $this->report($f, $f['b'], to: self::REPORT_DATE), $this->details($f, $f['b'], to: self::REPORT_DATE)] as $r) {
            $this->assertSame([], $r['data']);
            $this->decimal('0', $r['summary']['loss_amount']);
        }
    }

    public function test_multiple_batches_documents_and_detail_pages(): void
    {
        $f = $this->fixture();
        $ids = DB::table($f['b'] . '.store_batches')->orderBy('id')->pluck('id')->all();
        foreach ($ids as $i => $id) {
            $this->loss($f, (int) $id, $i === 2 ? 999998 : 999999);
        }
        $r = $this->report($f, $f['b']);
        $d = $this->details($f, $f['b']);
        $this->assertCount(1, $r['data']);
        $this->assertCount(3, $d['data']);
        $this->assertCount(3, $this->coreRows($f, $f['b']));
        foreach ([$r['summary'], $r['data'][0], $d['summary']] as $row) {
            foreach (['operations_count'=>'3','documents_count'=>'2','batches_count'=>'3','uses_qty'=>'90','loss_amount'=>'300'] as $key => $value) {
                $this->decimal($value, $row[$key]);
            }
        }
        $this->decimal('3', $r['summary']['instruments_qty']);
        $this->decimal('1', $d['summary']['qty']);
        $this->assertCount(3, array_unique(array_column($d['data'], 'movement_id')));
        for ($page = 1; $page <= 4; $page++) {
            $part = $this->details($f, $f['b'], $page, 1);
            $this->assertSame($d['summary'], $part['summary']);
            $this->assertSame($page <= 3 ? [$d['data'][$page - 1]] : [], $part['data']);
            $this->assertEquals(3, $part['pagination']['last_page']);
        }
    }

    public function test_zero_cost_loss_remains_visible(): void
    {
        $f = $this->fixture();
        DB::table($f['b'] . '.store_batches')->where('id', $f['batch'])->update(['cost_total'=>0, 'cost_left'=>0, 'price_per_unit'=>0]);
        DB::table($f['b'] . '.store_movements')->where('batch_id', $f['batch'])->update(['cost_amount'=>0, 'price_per_unit'=>0]);
        $this->loss($f, $f['batch'], 999999);
        $r = $this->report($f, $f['b']);
        $this->assertCount(1, $r['data']);
        $this->decimal('0', $r['summary']['loss_amount']);
        $this->decimal('30', $r['summary']['uses_qty']);
        $this->decimal('1', $r['summary']['instruments_qty']);
        $this->assertCount(1, $this->details($f, $f['b'])['data']);
    }

    public function test_multiple_materials_are_sorted_and_paginated_without_changing_summary(): void
    {
        $f = $this->fixture();
        $schema = $f['b'];
        $ids = DB::table("{$schema}.store_batches")->orderBy('id')->pluck('id')->all();
        $second = (int) DB::table("{$schema}.materials")->max('id') + 1;
        $material = (array) DB::table("{$schema}.materials")->where('id', $f['material'])->sole();
        $material['id'] = $second;
        $material['name'] = 'Second Loss Material';
        DB::table("{$schema}.materials")->insert($material);
        DB::table("{$schema}.store_batches")->where('id', $ids[2])->update(['material_id' => $second]);
        DB::table("{$schema}.store_movements")->where('batch_id', $ids[2])->update(['material_id' => $second]);

        foreach ($ids as $id) {
            $this->loss($f, (int) $id, 999999);
        }

        $full = $this->report($f, $schema);
        $this->assertCount(2, $full['data']);
        $this->assertEquals([$f['material'], $second], array_column($full['data'], 'material_id'));
        $this->decimal('200', $full['data'][0]['loss_amount']);
        $this->decimal('100', $full['data'][1]['loss_amount']);
        foreach (['materials_count'=>'2','operations_count'=>'3','documents_count'=>'1','batches_count'=>'3','instruments_qty'=>'3','uses_qty'=>'90','loss_amount'=>'300','instrument_loss_amount'=>'300','material_loss_amount'=>'0'] as $key => $value) {
            $this->decimal($value, $full['summary'][$key]);
        }
        $this->assertCount(3, $this->coreRows($f, $schema));
        foreach ($full['data'] as $row) {
            $detail = $this->details(array_replace($f, ['material' => (int) $row['material_id']]), $schema);
            foreach (['operations_count','documents_count','batches_count','qty','fact_qty','uses_qty','loss_amount'] as $key) {
                $this->decimal((string) $row[$key], $detail['summary'][$key]);
            }
        }
        for ($page = 1; $page <= 3; $page++) {
            $part = $this->report($f, $schema, $page, 1);
            $this->assertSame($full['summary'], $part['summary']);
            $this->assertSame($page <= 2 ? [$full['data'][$page - 1]] : [], $part['data']);
            $this->assertEquals(2, $part['pagination']['total']);
            $this->assertEquals(2, $part['pagination']['last_page']);
            $this->assertEquals($page, $part['pagination']['current_page']);
        }
    }

    public function test_two_populated_stores_have_independent_losses(): void
    {
        $f = $this->fixture();
        $schema = $f['b'];
        $ids = DB::table("{$schema}.store_batches")->orderBy('id')->pluck('id')->all();
        $second = (int) DB::table("{$schema}.stores")->max('id') + 1;
        $store = (array) DB::table("{$schema}.stores")->where('id', $f['store'])->sole();
        $store['id'] = $second;
        $store['name'] = 'Second Loss Warehouse';
        $store['is_main'] = false;
        DB::table("{$schema}.stores")->insert($store);
        DB::table("{$schema}.store_batches")->where('id', $ids[2])->update(['store_id' => $second]);
        DB::table("{$schema}.store_movements")->where('batch_id', $ids[2])->update(['store_id' => $second]);
        foreach ($ids as $id) {
            $this->loss($f, (int) $id, 999999);
        }
        foreach ([[$f['store'], 2, '200', '60'], [$second, 1, '100', '30']] as [$storeId, $count, $cost, $uses]) {
            $context = array_replace($f, ['store' => $storeId]);
            $r = $this->report($context, $schema);
            $d = $this->details($context, $schema);
            $core = $this->coreRows($context, $schema);
            $this->assertCount(1, $r['data']);
            $this->assertCount($count, $d['data']);
            $this->assertCount($count, $core);
            foreach ([$r['summary'], $r['data'][0], $d['summary']] as $row) {
                $this->decimal($cost, $row['loss_amount']);
                $this->decimal($uses, $row['uses_qty']);
                $this->decimal((string) $count, $row['operations_count']);
                $this->decimal((string) $count, $row['batches_count']);
                $this->decimal('1', $row['documents_count']);
            }
            $this->assertEquals($storeId, $r['data'][0]['store_id']);
            $this->assertEquals($storeId, $d['store_id']);
            foreach ($d['data'] as $row) {
                $this->assertEquals($storeId, $row['store_id']);
                $this->assertEquals($f['material'], $row['material_id']);
            }
            foreach ($core as $row) {
                $this->assertEquals($storeId, $row->store_id);
            }
        }
    }
}
