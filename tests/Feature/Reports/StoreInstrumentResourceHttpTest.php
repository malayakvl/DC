<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\StoreReportTestCase;

class StoreInstrumentResourceHttpTest extends StoreReportTestCase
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

    private function report(array $f, array $filters = []): TestResponse
    {
        return $this->get(route('reports.store.instrument-resource', array_replace([
            'store_id' => $f['store_id'], 'as_of' => self::DATE,
        ], $filters)))->assertOk();
    }

    private function summary(int $count = 1): array
    {
        return [
            'materials_count' => $count,
            'batches_count' => 3 * $count,
            'active_batches_count' => 3 * $count,
            'new_batches_count' => 3 * $count,
            'working_batches_count' => 0,
            'low_resource_batches_count' => 0,
            'fully_depreciated_batches_count' => 0,
            'depleted_batches_count' => 0,
            'unknown_batches_count' => 0,
            'qty_left' => $count,
            'fact_qty_left' => 3 * $count,
            'uses_total' => 60 * $count,
            'uses_consumed' => 0,
            'uses_written_off' => 0,
            'uses_left' => 60 * $count,
            'cost_total' => 100 * $count,
            'consumed_cost' => 0,
            'written_off_cost' => 0,
            'cost_left' => 100 * $count,
        ];
    }

    private function assertSummary(Assert $page, int $count = 1): void
    {
        $expected = $this->summary($count);

        $page->has('report.summary', count($expected));

        foreach ($expected as $key => $value) {
            $page->where(
                'report.summary.' . $key,
                fn ($actual) =>
                    is_numeric($actual)
                    && bccomp(
                        (string) $actual,
                        (string) $value,
                        4
                    ) === 0
            );
        }
    }

    private function assertIncome(
        TestResponse $response,
        array $f,
        string $date = self::DATE
    ): void {
        $response->assertInertia(function (Assert $page) use ($f, $date) {
            $page->component('Report/Store/InstrumentResource', false)
                ->where('filters.store_id', $f['store_id'])
                ->where('report.report_date', $date)
                ->has('report.data', 1)
                ->where('report.data.0.store_id', $f['store_id'])
                ->where('report.data.0.material_id', $f['material_id'])
                ->where('report.data.0.material_name', $f['name'])
                ->where('report.data.0.category_id', $f['category_id'])
                ->where('report.pagination.total', 1)
                ->where('report.pagination.last_page', 1);

            $this->assertSummary($page);

            $expected = array_diff_key(
                    $this->summary(),
                    ['materials_count' => true]
                ) + [
                    'qty' => 1,
                    'fact_qty' => 3,
                    'resource_left_percent' => 100,
                    'active_resource_left_percent' => 100,
                    'min_active_resource_percent' => 100,
                ];

            foreach ($expected as $key => $value) {
                $page->where(
                    'report.data.0.' . $key,
                    fn ($actual) =>
                        is_numeric($actual)
                        && bccomp(
                            (string) $actual,
                            (string) $value,
                            4
                        ) === 0
                );
            }

            $page->etc();
        });
    }

    private function assertEmptyReport(TestResponse $response): void
    {
        $response->assertInertia(function (Assert $page) {
            $page->component('Report/Store/InstrumentResource', false)->has('report.data', 0)
                ->where('report.pagination.total', 0)->where('report.pagination.last_page', 1);
            $this->assertSummary($page, 0);
            $page->etc();
        });
    }

    public function test_historical_report_contains_received_resource(): void
    {
        $f = $this->fixture();
        $this->assertIncome($this->report($f), $f);
    }

    public function test_current_report_and_default_filters(): void
    {
        $f = $this->fixture();
        $response = $this->report($f, ['as_of' => null]);
        $this->assertIncome($response, $f, now('Europe/Kyiv')->toDateString());
        $response->assertInertia(fn (Assert $page) => $page->where('filters.as_of', null)
            ->where('filters.category_id', null)->where('filters.search', '')
            ->where('filters.resource_status', null)->where('filters.hide_zero', true)
            ->where('filters.page', 1)->where('filters.per_page', 25)->etc());
    }

    public function test_before_receipt_is_empty(): void
    {
        $f = $this->fixture();
        $this->assertEmptyReport($this->report($f, ['as_of' => '2026-01-14']));
    }

    public function test_today_is_allowed(): void
    {
        $f = $this->fixture();
        $today = now('Europe/Kyiv')->toDateString();
        $this->assertIncome($this->report($f, ['as_of' => $today]), $f, $today);
    }

    public function test_filter_dictionaries(): void
    {
        $f = $this->fixture();
        $this->report($f)->assertInertia(fn (Assert $page) => $page
            ->where('stores', fn ($rows) => collect($rows)->contains(fn ($r) => (int)$r['id'] === $f['store_id']))
            ->where('categories', fn ($rows) => collect($rows)->contains(fn ($r) => (int)$r['id'] === $f['category_id']))->etc());
    }

    public function test_category_and_trimmed_search_filters(): void
    {
        $f = $this->fixture();
        $response = $this->report($f, ['category_id' => $f['category_id'], 'search' => '  RESOURCE HTTP ALPHA  ']);
        $this->assertIncome($response, $f);
        $response->assertInertia(fn (Assert $page) => $page->where('filters.category_id', $f['category_id'])
            ->where('filters.search', 'RESOURCE HTTP ALPHA')->etc());
    }

    public function test_unknown_category_is_empty(): void
    {
        $f = $this->fixture();
        $this->assertEmptyReport($this->report($f, ['category_id' => PHP_INT_MAX]));
    }

    public function test_search_is_literal(): void
    {
        $f = $this->fixture();
        $before = $this->stockSnapshot();
        foreach (['%', '_', "' OR 1=1 --"] as $search) {
            $this->assertEmptyReport($this->report($f, ['search' => $search]));
        }
        $this->assertStockUnchanged($before);
        $this->assertIncome($this->report($f), $f);
    }

    public static function statuses(): array
    {
        return [
            ['new', true],
            ['working', false],
            ['low_resource', false],
            ['fully_depreciated', false],
            ['depleted', false],
            ['unknown', false],
        ];
    }

    #[DataProvider('statuses')]
    public function test_status_filter(string $status, bool $matches): void
    {
        $f = $this->fixture();
        $response = $this->report($f, ['resource_status' => $status, 'hide_zero' => 0]);
        $response->assertInertia(fn (Assert $page) => $page->where('filters.resource_status', $status)->where('filters.hide_zero', false)->etc());
        if ($matches) { $this->assertIncome($response, $f); }
        else { $this->assertEmptyReport($response); }
    }

    public function test_pagination_preserves_filters_and_full_summary(): void
    {
        $f = $this->fixture();
        $filters = ['category_id' => $f['category_id'], 'search' => $f['name'], 'resource_status' => 'new', 'hide_zero' => 0, 'per_page' => 1, 'page' => 2];
        $this->report($f, $filters)->assertInertia(function (Assert $page) use ($f, $filters) {
            foreach ($filters as $key => $value) { $page->where('filters.'.$key, $key === 'hide_zero' ? false : $value); }
            $page->where('filters.store_id', $f['store_id'])->where('filters.as_of', self::DATE)
                ->has('report.data', 0)->where('report.pagination.current_page', 2)
                ->where('report.pagination.per_page', 1)->where('report.pagination.total', 1)->where('report.pagination.last_page', 1);
            $this->assertSummary($page);
            $page->etc();
        });
    }

    public function test_report_is_read_only(): void
    {
        $f = $this->fixture();
        $before = $this->stockSnapshot();
        $financials = DB::table($this->clinicTable('act_material_financials'))->orderBy('id')->get()->toArray();
        foreach ([null, '2026-01-14', self::DATE, '2026-01-16'] as $date) {
            $this->report($f, ['as_of' => $date]);
            $this->assertStockUnchanged($before);
            $this->assertEquals($financials, DB::table($this->clinicTable('act_material_financials'))->orderBy('id')->get()->toArray());
        }
    }
}
