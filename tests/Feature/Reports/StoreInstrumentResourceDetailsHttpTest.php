<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use Tests\Support\StoreReportTestCase;

class StoreInstrumentResourceDetailsHttpTest extends StoreReportTestCase
{
    private const DATE = '2026-01-15';

    private function postInstrument(string $name = 'Resource HTTP Alpha', ?int $storeId = null): array
    {
        $payload = $this->createInvoicePayload();
        if ($storeId !== null) {
            $payload['store_id'] = $storeId;
        }
        $materialId = (int) $payload['rows'][0]['product_id'];
        DB::table($this->clinicTable('materials'))->where('id', $materialId)
            ->update(['name' => $name, 'is_instrument' => true, 'expected_uses' => 20, 'weight' => 3]);
        $payload['rows'][0]['quantity'] = 1;
        $payload['rows'][0]['fact_qty'] = 3;
        $payload['rows'][0]['pack_qty'] = 3;
        $payload['rows'][0]['price'] = 100;
        $payload['status'] = 'posted';
        $this->assertSame('posted', $this->saveInvoice($payload)->status);
        $storeId = (int) $payload['store_id'];
        $this->assertSame(3, DB::table($this->clinicTable('store_movements'))
            ->where('store_id', $storeId)->where('material_id', $materialId)
            ->update(['created_at' => self::DATE . ' 10:00:00']));
        $this->assertSame(3, DB::table($this->clinicTable('store_batches'))
            ->where('store_id', $storeId)->where('material_id', $materialId)
            ->update(['arrived_at' => self::DATE]));
        return ['store_id' => $storeId, 'material_id' => $materialId, 'name' => $name,
            'category_id' => (int) DB::table($this->clinicTable('materials'))->where('id', $materialId)->value('category_id')];
    }

    private function fixture(): array
    {
        $this->createReportContext();
        $this->assertSame('dentalcare_test', DB::connection()->getDatabaseName());
        $this->assertGreaterThan(0, DB::transactionLevel());
        return $this->postInstrument();
    }

    private function details(array $f, array $filters = []): array
    {
        return $this->getJson(route('reports.store.instrument-resource.details', array_replace([
            'store_id' => $f['store_id'], 'material_id' => $f['material_id'],
            'as_of' => self::DATE,
        ], $filters)))->assertOk()->assertHeader('Content-Type', 'application/json')
            ->assertJsonStructure(['data', 'summary', 'store_id', 'material_id', 'report_date',
                'pagination' => ['current_page', 'per_page', 'total', 'last_page']])->json();
    }

    private function assertResourceSummary(
        array $report,
        bool $empty = false
    ): void {
        $n = $empty ? 0 : 1;

        $expected = [
            'qty' => $n,
            'qty_left' => $n,
            'fact_qty' => 3 * $n,
            'fact_qty_left' => 3 * $n,
            'batches_count' => 3 * $n,
            'active_batches_count' => 3 * $n,
            'new_batches_count' => 3 * $n,
            'working_batches_count' => 0,
            'low_resource_batches_count' => 0,
            'fully_depreciated_batches_count' => 0,
            'depleted_batches_count' => 0,
            'unknown_batches_count' => 0,
            'uses_total' => 60 * $n,
            'uses_consumed' => 0,
            'uses_written_off' => 0,
            'uses_left' => 60 * $n,
            'cost_total' => 100 * $n,
            'consumed_cost' => 0,
            'written_off_cost' => 0,
            'cost_left' => 100 * $n,
        ];

        $this->assertCount(
            count($expected),
            $report['summary']
        );

        foreach ($expected as $key => $value) {
            $this->assertArrayHasKey(
                $key,
                $report['summary']
            );

            $actual = $report['summary'][$key];

            $this->assertTrue(is_numeric($actual), $key);

            $this->assertSame(
                0,
                bccomp((string) $value, (string) $actual, 4),
                $key
            );
        }
    }

    public function test_details_returns_batch_contract_and_values(): void
    {
        $f = $this->fixture();

        $r = $this->details($f);

        $this->assertCount(3, $r['data']);

        $this->assertEquals($f['store_id'], $r['store_id']);

        $this->assertEquals($f['material_id'], $r['material_id']);

        $this->assertSame(self::DATE, $r['report_date']);

        $this->assertResourceSummary($r);

        $batches = DB::table($this->clinicTable('store_batches'))
            ->where('store_id', $f['store_id'])
            ->where('material_id', $f['material_id'])
            ->orderBy('id')
            ->get();

        $this->assertCount(3, $batches);

        $fields = [
            'store_id',
            'material_id',
            'category_id',
            'batch_id',
            'material_name',
            'category_name',
            'arrived_at',
            'qty',
            'qty_left',
            'fact_qty',
            'fact_qty_left',
            'uses_total',
            'uses_consumed',
            'uses_written_off',
            'uses_left',
            'resource_left_percent',
            'cost_total',
            'consumed_cost',
            'written_off_cost',
            'cost_left',
            'resource_status',
            'is_active',
        ];

        foreach ($r['data'] as $i => $row) {
            $batch = $batches[$i];

            $this->assertCount(count($fields), $row);

            foreach ($fields as $key) {
                $this->assertArrayHasKey($key, $row);
            }

            $this->assertEquals($batch->id, $row['batch_id']);

            $this->assertEquals($f['store_id'], $row['store_id']);

            $this->assertEquals($f['material_id'], $row['material_id']);

            $this->assertEquals($f['category_id'], $row['category_id']);

            $this->assertSame($f['name'], $row['material_name']);

            $this->assertSame(self::DATE, $row['arrived_at']);

            $this->assertSame('new', $row['resource_status']);

            $this->assertTrue($row['is_active']);

            foreach ([
                         'qty',
                         'qty_left',
                         'fact_qty',
                         'fact_qty_left',
                         'cost_total',
                         'cost_left',
                     ] as $key) {
                $this->assertTrue(is_numeric($row[$key]), $key);

                $this->assertSame(
                    0,
                    bccomp(
                        (string) $batch->$key,
                        (string) $row[$key],
                        4
                    ),
                    $key
                );
            }

            $expected = [
                'fact_qty' => 1,
                'fact_qty_left' => 1,
                'uses_total' => 20,
                'uses_left' => 20,
                'uses_consumed' => 0,
                'uses_written_off' => 0,
                'resource_left_percent' => 100,
                'consumed_cost' => 0,
                'written_off_cost' => 0,
            ];

            foreach ($expected as $key => $value) {
                $this->assertTrue(is_numeric($row[$key]), $key);

                $this->assertSame(
                    0,
                    bccomp(
                        (string) $value,
                        (string) $row[$key],
                        4
                    ),
                    $key
                );
            }
        }
    }

    public function test_current_details_matches_historical_details(): void
    {
        $f = $this->fixture();
        $historical = $this->details($f);
        $current = $this->details($f, ['as_of' => null]);
        $this->assertSame(now('Europe/Kyiv')->toDateString(), $current['report_date']);
        $this->assertSame($historical['data'], $current['data']);
        $this->assertSame($historical['summary'], $current['summary']);
    }

    public function test_details_before_receipt_is_empty(): void
    {
        $r = $this->details($this->fixture(), ['as_of' => '2026-01-14']);
        $this->assertSame([], $r['data']);
        $this->assertResourceSummary($r, true);
        $this->assertEquals(0, $r['pagination']['total']);
        $this->assertEquals(1, $r['pagination']['last_page']);
    }

    public function test_unknown_material_returns_empty_details(): void
    {
        $r = $this->details($this->fixture(), ['material_id' => PHP_INT_MAX]);
        $this->assertSame([], $r['data']);
        $this->assertEquals(PHP_INT_MAX, $r['material_id']);
        $this->assertResourceSummary($r, true);
        $this->assertEquals(0, $r['pagination']['total']);
    }

    public function test_pagination_preserves_summary_and_batch_order(): void
    {
        $f = $this->fixture();
        $full = $this->details($f);
        $this->assertEquals(1, $full['pagination']['current_page']);
        $this->assertEquals(25, $full['pagination']['per_page']);
        $actual = [];
        for ($page = 1; $page <= 4; $page++) {
            $r = $this->details($f, ['page'=>$page, 'per_page'=>1]);
            $this->assertCount($page <= 3 ? 1 : 0, $r['data']);
            foreach (['current_page'=>$page, 'per_page'=>1, 'total'=>3, 'last_page'=>3] as $key=>$value) {
                $this->assertEquals($value, $r['pagination'][$key]);
            }
            $this->assertSame($full['summary'], $r['summary']);
            $actual = array_merge($actual, $r['data']);
        }
        $this->assertSame($full['data'], $actual);
        $this->assertCount(3, array_unique(array_column($actual, 'batch_id')));
    }

    public function test_details_matches_main_report(): void
    {
        $f = $this->fixture();
        foreach ([self::DATE, null] as $date) {
            $details = $this->details($f, ['as_of'=>$date]);
            $response = $this->get(route('reports.store.instrument-resource', [
                'store_id'=>$f['store_id'], 'as_of'=>$date,
            ]))->assertOk();
            $report = $response->viewData('page')['props']['report'];
            $this->assertCount(1, $report['data']);
            $row = $report['data'][0];
            $this->assertEquals($f['material_id'], $row['material_id']);
            $this->assertSame($report['report_date'], $details['report_date']);
            $this->assertResourceSummary($details);
            foreach ($details['summary'] as $key=>$value) {
                $this->assertArrayHasKey($key, $row);
                $this->assertEquals($value, $row[$key], $key);
            }
        }
    }

    public function test_other_material_does_not_affect_details(): void
    {
        $f = $this->fixture();
        $before = $this->details($f);
        $other = $this->postInstrument('Resource HTTP Beta', $f['store_id']);
        $this->assertNotEquals($f['material_id'], $other['material_id']);
        $this->assertSame($before, $this->details($f));
    }

    public function test_details_does_not_modify_stock(): void
    {
        $f = $this->fixture();
        $before = $this->stockSnapshot();
        $financials = DB::table($this->clinicTable('act_material_financials'))->orderBy('id')->get()->toArray();
        foreach ([[], ['as_of'=>null], ['as_of'=>'2026-01-14'], ['page'=>2,'per_page'=>1], ['page'=>999]] as $filters) {
            $this->details($f, $filters);
            $this->assertStockUnchanged($before);
            $this->assertEquals($financials, DB::table($this->clinicTable('act_material_financials'))->orderBy('id')->get()->toArray());
        }
    }
}
