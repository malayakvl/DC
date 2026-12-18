<?php

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use Tests\Support\StoreReportTestCase;

class StoreBatchesReportTest extends StoreReportTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createReportContext();
    }

    protected function generateBatchesReport(
        int $storeId,
        array $filters = []
    ): array {
        $result = DB::selectOne(
            '
                SELECT core.get_store_batches_report(
                    CAST(? AS text),
                    CAST(? AS bigint),
                    CAST(? AS date),
                    CAST(? AS bigint),
                    CAST(? AS text),
                    CAST(? AS boolean),
                    CAST(? AS bigint),
                    CAST(? AS text),
                    CAST(? AS boolean),
                    CAST(? AS integer),
                    CAST(? AS integer)
                ) AS report
            ',
            [
                'clinic_1',
                $storeId,
                $filters['as_of'] ?? null,
                $filters['category_id'] ?? null,
                $filters['search'] ?? null,
                $filters['is_instrument'] ?? null,
                $filters['supplier_id'] ?? null,
                $filters['expiry_status'] ?? null,
                $filters['hide_zero'] ?? true,
                $filters['page'] ?? 1,
                $filters['per_page'] ?? 25,
            ]
        );

        return json_decode(
            $result->report,
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    }

    public function test_posted_invoice_creates_batch_in_report(): void
    {
        $payload = $this->createPostedInvoice();

        $report = $this->generateBatchesReport(
            $payload['store_id']
        );

        $this->assertCount(1, $report['data']);

        $batch = $report['data'][0];

        $this->assertSame(
            (int) $payload['store_id'],
            (int) $batch['store_id']
        );

        $this->assertEquals(2, $batch['qty']);
        $this->assertEquals(2, $batch['qty_left']);

        $this->assertEquals(20, $batch['fact_qty']);
        $this->assertEquals(20, $batch['fact_qty_left']);

        $this->assertEquals(200, $batch['cost_total']);
        $this->assertEquals(200, $batch['cost_left']);

        $this->assertTrue($batch['is_active']);

        $this->assertSame('income', $batch['source_type']);

        $this->assertNotNull($batch['invoice_id']);
        $this->assertNotNull($batch['batch_id']);
    }

    public function test_posted_invoice_report_summary(): void
    {
        $payload = $this->createPostedInvoice();

        $report = $this->generateBatchesReport(
            $payload['store_id']
        );

        $summary = $report['summary'];

        $this->assertEquals(1, $summary['batches_count']);
        $this->assertEquals(1, $summary['materials_count']);
        $this->assertEquals(1, $summary['active_batches_count']);
        $this->assertEquals(0, $summary['zero_batches_count']);

        $this->assertEquals(200, $summary['initial_cost_total']);
        $this->assertEquals(200, $summary['cost_total']);

        $this->assertEquals(1, $report['pagination']['total']);
        $this->assertEquals(1, $report['pagination']['current_page']);
        $this->assertEquals(1, $report['pagination']['last_page']);
        $this->assertEquals(25, $report['pagination']['per_page']);
    }

    public function test_draft_invoice_does_not_create_batches(): void
    {
        $payload = $this->createInvoicePayload();

        $payload['status'] = 'draft';

        $invoice = $this->saveInvoice($payload);

        $this->assertSame('draft', $invoice->status);

        $report = $this->generateBatchesReport(
            $payload['store_id']
        );

        $this->assertSame([], $report['data']);

        $this->assertEquals(0, $report['summary']['batches_count']);
        $this->assertEquals(0, $report['summary']['materials_count']);
        $this->assertEquals(0, $report['summary']['active_batches_count']);
        $this->assertEquals(0, $report['summary']['initial_cost_total']);
        $this->assertEquals(0, $report['summary']['cost_total']);
    }

    public function test_empty_store_returns_empty_report(): void
    {
        $payload = $this->createInvoicePayload();

        $report = $this->generateBatchesReport(
            $payload['store_id']
        );

        $this->assertSame([], $report['data']);

        $this->assertEquals(0, $report['summary']['batches_count']);
        $this->assertEquals(0, $report['summary']['materials_count']);
        $this->assertEquals(0, $report['summary']['cost_total']);

        $this->assertEquals(0, $report['pagination']['total']);
        $this->assertEquals(1, $report['pagination']['last_page']);
    }

    public function test_report_does_not_modify_stock(): void
    {
        $payload = $this->createPostedInvoice();

        $before = $this->stockSnapshot();

        $this->generateBatchesReport(
            $payload['store_id']
        );

        $this->generateBatchesReport(
            $payload['store_id'],
            [
                'hide_zero' => false,
                'page' => 2,
                'per_page' => 1,
            ]
        );

        $after = $this->stockSnapshot();

        $this->assertSame($before, $after);
    }

    public function test_page_outside_range_preserves_summary(): void
    {
        $payload = $this->createPostedInvoice();

        $storeId = $payload['store_id'];

        $firstPage = $this->generateBatchesReport($storeId);

        $emptyPage = $this->generateBatchesReport(
            $storeId,
            ['page' => 999]
        );

        $this->assertSame([], $emptyPage['data']);

        $this->assertSame(
            $firstPage['summary'],
            $emptyPage['summary']
        );

        $this->assertEquals(999, $emptyPage['pagination']['current_page']);
        $this->assertEquals(1, $emptyPage['pagination']['total']);
        $this->assertEquals(1, $emptyPage['pagination']['last_page']);
    }

    public function test_filter_by_material_name(): void
    {
        $payload = $this->createPostedInvoice();

        $storeId = $payload['store_id'];

        $report = $this->generateBatchesReport($storeId);

        $materialName = $report['data'][0]['material_name'];

        $filtered = $this->generateBatchesReport(
            $storeId,
            [
                'search' => '  ' . mb_strtoupper($materialName) . '  ',
            ]
        );

        $this->assertCount(1, $filtered['data']);
        $this->assertSame($report['data'], $filtered['data']);
        $this->assertSame($report['summary'], $filtered['summary']);
    }

    public function test_search_without_matches_returns_empty_report(): void
    {
        $payload = $this->createPostedInvoice();

        $report = $this->generateBatchesReport(
            $payload['store_id'],
            ['search' => 'nonexistent_material_xyz_987654']
        );

        $this->assertSame([], $report['data']);
        $this->assertEquals(0, $report['summary']['batches_count']);
        $this->assertEquals(0, $report['summary']['cost_total']);
        $this->assertEquals(0, $report['pagination']['total']);
    }

    public function test_search_treats_wildcards_as_literal_characters(): void
    {
        $payload = $this->createPostedInvoice();

        foreach (['%', '_'] as $character) {
            $report = $this->generateBatchesReport(
                $payload['store_id']
            );

            $expected = array_values(array_filter(
                $report['data'],
                fn (array $batch) => str_contains(
                    $batch['material_name'],
                    $character
                )
            ));

            $filtered = $this->generateBatchesReport(
                $payload['store_id'],
                ['search' => $character]
            );

            $this->assertSame($expected, $filtered['data']);
            $this->assertEquals(
                count($expected),
                $filtered['summary']['batches_count']
            );
        }
    }

    public function test_filter_by_category(): void
    {
        $payload = $this->createPostedInvoice();

        $storeId = $payload['store_id'];

        $report = $this->generateBatchesReport($storeId);

        $categoryId = $report['data'][0]['category_id'];

        $this->assertNotNull($categoryId);

        $filtered = $this->generateBatchesReport(
            $storeId,
            ['category_id' => $categoryId]
        );

        $this->assertSame($report['data'], $filtered['data']);
        $this->assertSame($report['summary'], $filtered['summary']);

        $empty = $this->generateBatchesReport(
            $storeId,
            ['category_id' => PHP_INT_MAX]
        );

        $this->assertSame([], $empty['data']);
        $this->assertEquals(0, $empty['summary']['cost_total']);
    }

    public function test_filter_by_supplier(): void
    {
        $payload = $this->createPostedInvoice();

        $storeId = $payload['store_id'];

        $report = $this->generateBatchesReport($storeId);

        $supplierId = $report['data'][0]['supplier_id'];

        $this->assertNotNull($supplierId);

        $filtered = $this->generateBatchesReport(
            $storeId,
            ['supplier_id' => $supplierId]
        );

        $this->assertSame($report['data'], $filtered['data']);
        $this->assertSame($report['summary'], $filtered['summary']);

        $empty = $this->generateBatchesReport(
            $storeId,
            ['supplier_id' => PHP_INT_MAX]
        );

        $this->assertSame([], $empty['data']);
        $this->assertEquals(0, $empty['summary']['cost_total']);
    }

    public function test_filter_by_material_type(): void
    {
        $payload = $this->createPostedInvoice();

        $storeId = $payload['store_id'];

        $report = $this->generateBatchesReport($storeId);

        $isInstrument = $report['data'][0]['is_instrument'];

        $this->assertIsBool($isInstrument);

        $matching = $this->generateBatchesReport(
            $storeId,
            ['is_instrument' => $isInstrument]
        );

        $this->assertSame($report['data'], $matching['data']);
        $this->assertSame($report['summary'], $matching['summary']);

        $opposite = $this->generateBatchesReport(
            $storeId,
            ['is_instrument' => !$isInstrument]
        );

        $this->assertSame([], $opposite['data']);
        $this->assertEquals(0, $opposite['summary']['cost_total']);
    }

    public function test_combined_filters(): void
    {
        $payload = $this->createPostedInvoice();

        $storeId = $payload['store_id'];

        $report = $this->generateBatchesReport($storeId);

        $batch = $report['data'][0];

        $filters = [
            'category_id' => $batch['category_id'],
            'supplier_id' => $batch['supplier_id'],
            'search' => $batch['material_name'],
            'is_instrument' => $batch['is_instrument'],
            'hide_zero' => true,
        ];

        $filtered = $this->generateBatchesReport(
            $storeId,
            $filters
        );

        $this->assertSame($report['data'], $filtered['data']);
        $this->assertSame($report['summary'], $filtered['summary']);

        $filters['supplier_id'] = PHP_INT_MAX;

        $empty = $this->generateBatchesReport(
            $storeId,
            $filters
        );

        $this->assertSame([], $empty['data']);
        $this->assertEquals(0, $empty['summary']['batches_count']);
        $this->assertEquals(0, $empty['summary']['cost_total']);
    }

    public function test_expiry_status_boundaries(): void
    {
        $payload = $this->createPostedInvoice();

        $storeId = $payload['store_id'];

        $report = $this->generateBatchesReport($storeId);

        $batchId = $report['data'][0]['batch_id'];

        $reportDate = now('Europe/Kyiv')->startOfDay();

        $cases = [
            [-1, 'expired'],
            [0, 'expiring'],
            [1, 'expiring'],
            [30, 'expiring'],
            [31, 'valid'],
            [null, 'no_expiry'],
        ];

        foreach ($cases as [$days, $expectedStatus]) {
            $expiryDate = $days === null
                ? null
                : $reportDate->copy()->addDays($days)->toDateString();

            DB::table('clinic_1.store_batches')
                ->where('id', $batchId)
                ->where('store_id', $storeId)
                ->update([
                    'expiry_date' => $expiryDate,
                ]);

            $report = $this->generateBatchesReport($storeId);

            $this->assertCount(1, $report['data']);

            $batch = $report['data'][0];

            $this->assertSame(
                $expectedStatus,
                $batch['expiry_status']
            );

            $this->assertSame(
                $days,
                $batch['days_until_expiry']
            );

            $this->assertSame(
                $expiryDate,
                $batch['expiry_date']
            );

            $this->assertEquals(200, $batch['cost_left']);
        }
    }

    public function test_expiry_summary_counts_and_costs(): void
    {
        $payload = $this->createPostedInvoice();

        $storeId = $payload['store_id'];

        $report = $this->generateBatchesReport($storeId);

        $batchId = $report['data'][0]['batch_id'];

        $reportDate = now('Europe/Kyiv')->startOfDay();

        $cases = [
            [-1, 1, 0, 0, 200, 0],
            [0, 0, 1, 0, 0, 200],
            [30, 0, 1, 0, 0, 200],
            [31, 0, 0, 0, 0, 0],
            [null, 0, 0, 1, 0, 0],
        ];

        foreach ($cases as [
                 $days,
                 $expiredCount,
                 $expiringCount,
                 $noExpiryCount,
                 $expiredCost,
                 $expiringCost,
        ]) {
            DB::table('clinic_1.store_batches')
                ->where('id', $batchId)
                ->where('store_id', $storeId)
                ->update([
                    'expiry_date' => $days === null
                        ? null
                        : $reportDate->copy()
                            ->addDays($days)
                            ->toDateString(),
                ]);

            $report = $this->generateBatchesReport($storeId);

            $summary = $report['summary'];

            $this->assertEquals(
                $expiredCount,
                $summary['expired_batches_count']
            );

            $this->assertEquals(
                $expiringCount,
                $summary['expiring_batches_count']
            );

            $this->assertEquals(
                $noExpiryCount,
                $summary['no_expiry_batches_count']
            );

            $this->assertEquals(
                $expiredCost,
                $summary['expired_cost_total']
            );

            $this->assertEquals(
                $expiringCost,
                $summary['expiring_cost_total']
            );

            $this->assertEquals(200, $summary['cost_total']);
            $this->assertEquals(200, $summary['initial_cost_total']);
            $this->assertEquals(1, $summary['active_batches_count']);
        }
    }


    public function test_filter_by_expiry_status(): void
    {
        $payload = $this->createPostedInvoice();

        $storeId = $payload['store_id'];

        $report = $this->generateBatchesReport($storeId);

        $batchId = $report['data'][0]['batch_id'];

        $reportDate = now('Europe/Kyiv')->startOfDay();

        $cases = [
            'expired' => -1,
            'expiring' => 15,
            'valid' => 31,
            'no_expiry' => null,
        ];

        foreach ($cases as $expectedStatus => $days) {
            DB::table('clinic_1.store_batches')
                ->where('id', $batchId)
                ->where('store_id', $storeId)
                ->update([
                    'expiry_date' => $days === null
                        ? null
                        : $reportDate->copy()
                            ->addDays($days)
                            ->toDateString(),
                ]);

            foreach (array_keys($cases) as $filterStatus) {
                $filtered = $this->generateBatchesReport(
                    $storeId,
                    ['expiry_status' => $filterStatus]
                );

                if ($filterStatus === $expectedStatus) {
                    $this->assertCount(1, $filtered['data']);

                    $this->assertSame(
                        $expectedStatus,
                        $filtered['data'][0]['expiry_status']
                    );

                    $this->assertEquals(
                        1,
                        $filtered['summary']['batches_count']
                    );

                    $this->assertEquals(
                        200,
                        $filtered['summary']['cost_total']
                    );
                } else {
                    $this->assertSame([], $filtered['data']);

                    $this->assertEquals(
                        0,
                        $filtered['summary']['batches_count']
                    );

                    $this->assertEquals(
                        0,
                        $filtered['summary']['cost_total']
                    );
                }
            }
        }
    }


    public function test_historical_report_excludes_future_batches(): void
    {
        $payload = $this->createPostedInvoice();

        $storeId = $payload['store_id'];

        $current = $this->generateBatchesReport($storeId);

        $batchId = $current['data'][0]['batch_id'];

        DB::table('clinic_1.store_movements')
            ->where('store_id', $storeId)
            ->where('batch_id', $batchId)
            ->update([
                'created_at' => '2026-01-15 12:00:00',
            ]);

        $report = $this->generateBatchesReport(
            $storeId,
            ['as_of' => '2026-01-14']
        );

        $this->assertSame([], $report['data']);
        $this->assertEquals(0, $report['summary']['batches_count']);
        $this->assertEquals(0, $report['summary']['cost_total']);
        $this->assertSame('2026-01-14', $report['report_date']);

        $this->assertEquals(0, $report['pagination']['total']);
        $this->assertEquals(1, $report['pagination']['last_page']);
    }


    public function test_historical_report_includes_received_batch(): void
    {
        $payload = $this->createPostedInvoice();

        $storeId = $payload['store_id'];

        $current = $this->generateBatchesReport($storeId);

        $batchId = $current['data'][0]['batch_id'];

        DB::table('clinic_1.store_movements')
            ->where('store_id', $storeId)
            ->where('batch_id', $batchId)
            ->update([
                'created_at' => '2026-01-15 12:00:00',
            ]);

        foreach (['2026-01-15', '2026-01-16'] as $date) {
            $report = $this->generateBatchesReport(
                $storeId,
                ['as_of' => $date]
            );

            $this->assertCount(1, $report['data']);

            $batch = $report['data'][0];

            $this->assertEquals($batchId, $batch['batch_id']);

            $this->assertEquals(2, $batch['qty']);
            $this->assertEquals(2, $batch['qty_left']);

            $this->assertEquals(20, $batch['fact_qty']);
            $this->assertEquals(20, $batch['fact_qty_left']);

            $this->assertEquals(200, $batch['cost_total']);
            $this->assertEquals(200, $batch['cost_left']);

            $this->assertTrue($batch['is_active']);

            $this->assertEquals(1, $report['summary']['batches_count']);
            $this->assertEquals(1, $report['summary']['active_batches_count']);

            $this->assertEquals(200, $report['summary']['cost_total']);
            $this->assertEquals(200, $report['summary']['initial_cost_total']);

            $this->assertSame($date, $report['report_date']);
        }
    }


    public function test_historical_expiry_status_uses_report_date(): void
    {
        $payload = $this->createPostedInvoice();

        $storeId = $payload['store_id'];

        $current = $this->generateBatchesReport($storeId);

        $batchId = $current['data'][0]['batch_id'];

        DB::table('clinic_1.store_movements')
            ->where('store_id', $storeId)
            ->where('batch_id', $batchId)
            ->update([
                'created_at' => '2026-01-01 12:00:00',
            ]);

        DB::table('clinic_1.store_batches')
            ->where('store_id', $storeId)
            ->where('id', $batchId)
            ->update([
                'expiry_date' => '2026-03-01',
            ]);

        $cases = [
            ['2026-01-29', 'valid', 31, 0, 0],
            ['2026-01-30', 'expiring', 30, 0, 200],
            ['2026-02-28', 'expiring', 1, 0, 200],
            ['2026-03-01', 'expiring', 0, 0, 200],
            ['2026-03-02', 'expired', -1, 200, 0],
        ];

        foreach ($cases as [
                 $date,
                 $expectedStatus,
                 $expectedDays,
                 $expiredCost,
                 $expiringCost,
        ]) {
            $report = $this->generateBatchesReport(
                $storeId,
                ['as_of' => $date]
            );

            $this->assertCount(1, $report['data']);

            $batch = $report['data'][0];

            $this->assertSame(
                $expectedStatus,
                $batch['expiry_status']
            );

            $this->assertSame(
                $expectedDays,
                $batch['days_until_expiry']
            );

            $this->assertSame($date, $report['report_date']);

            $this->assertEquals(
                $expiredCost,
                $report['summary']['expired_cost_total']
            );

            $this->assertEquals(
                $expiringCost,
                $report['summary']['expiring_cost_total']
            );

            $this->assertEquals(200, $report['summary']['cost_total']);
        }
    }


    public function test_partially_consumed_batch_preserves_initial_values(): void
    {
        $payload = $this->createPostedInvoice();

        $storeId = $payload['store_id'];

        $initial = $this->generateBatchesReport($storeId);

        $batchId = $initial['data'][0]['batch_id'];

        DB::table('clinic_1.store_batches')
            ->where('store_id', $storeId)
            ->where('id', $batchId)
            ->update([
                'qty_left' => 1.5,
                'fact_qty_left' => 15,
                'cost_left' => 150,
            ]);

        $report = $this->generateBatchesReport($storeId);

        $this->assertCount(1, $report['data']);

        $batch = $report['data'][0];

        $this->assertEquals(2, $batch['qty']);
        $this->assertEquals(1.5, $batch['qty_left']);

        $this->assertEquals(20, $batch['fact_qty']);
        $this->assertEquals(15, $batch['fact_qty_left']);

        $this->assertEquals(200, $batch['cost_total']);
        $this->assertEquals(150, $batch['cost_left']);

        $this->assertTrue($batch['is_active']);

        $this->assertEquals(
            200,
            $report['summary']['initial_cost_total']
        );

        $this->assertEquals(
            150,
            $report['summary']['cost_total']
        );

        $this->assertEquals(
            1,
            $report['summary']['active_batches_count']
        );
    }


    public function test_exhausted_batch_is_hidden_by_default(): void
    {
        $payload = $this->createPostedInvoice();

        $storeId = $payload['store_id'];

        $initial = $this->generateBatchesReport($storeId);

        $batchId = $initial['data'][0]['batch_id'];

//        DB::table('clinic_1.store_batches')
//            ->where('store_id', $storeId)
//            ->where('id', $batchId)
//            ->update([
//                'qty_left' => 0,
//                'fact_qty_left' => 0,
//                'uses_left' => 0,
//                'cost_left' => 0,
//            ]);
        DB::table('clinic_1.store_batches')
            ->where('store_id', $storeId)
            ->where('id', $batchId)
            ->update([
                'qty_left' => 0,
                'fact_qty_left' => 0,
                'cost_left' => 0,
            ]);

        $report = $this->generateBatchesReport($storeId);

        $this->assertSame([], $report['data']);

        $this->assertEquals(0, $report['summary']['batches_count']);
        $this->assertEquals(0, $report['summary']['active_batches_count']);
        $this->assertEquals(0, $report['summary']['zero_batches_count']);
        $this->assertEquals(0, $report['summary']['initial_cost_total']);
        $this->assertEquals(0, $report['summary']['cost_total']);

        $this->assertEquals(0, $report['pagination']['total']);
    }

    public function test_exhausted_batch_can_be_included_in_report(): void
    {
        $payload = $this->createPostedInvoice();

        $storeId = $payload['store_id'];

        $initial = $this->generateBatchesReport($storeId);

        $batchId = $initial['data'][0]['batch_id'];

//        DB::table('clinic_1.store_batches')
//            ->where('store_id', $storeId)
//            ->where('id', $batchId)
//            ->update([
//                'qty_left' => 0,
//                'fact_qty_left' => 0,
//                'uses_left' => 0,
//                'cost_left' => 0,
//            ]);
        DB::table('clinic_1.store_batches')
            ->where('store_id', $storeId)
            ->where('id', $batchId)
            ->update([
                'qty_left' => 0,
                'fact_qty_left' => 0,
                'cost_left' => 0,
            ]);

        $report = $this->generateBatchesReport(
            $storeId,
            ['hide_zero' => false]
        );

        $this->assertCount(1, $report['data']);

        $batch = $report['data'][0];

        $this->assertFalse($batch['is_active']);

        $this->assertEquals(2, $batch['qty']);
        $this->assertEquals(20, $batch['fact_qty']);
        $this->assertEquals(200, $batch['cost_total']);

        $this->assertEquals(0, $batch['qty_left']);
        $this->assertEquals(0, $batch['fact_qty_left']);
        $this->assertEquals(0, $batch['uses_left']);
        $this->assertEquals(0, $batch['cost_left']);

        $this->assertEquals(1, $report['summary']['batches_count']);
        $this->assertEquals(0, $report['summary']['active_batches_count']);
        $this->assertEquals(1, $report['summary']['zero_batches_count']);

        $this->assertEquals(200, $report['summary']['initial_cost_total']);
        $this->assertEquals(0, $report['summary']['cost_total']);

        $this->assertEquals(1, $report['pagination']['total']);
    }

    public function test_exhausted_batches_do_not_affect_expiry_summary(): void
    {
        $payload = $this->createPostedInvoice();

        $storeId = $payload['store_id'];

        $initial = $this->generateBatchesReport($storeId);

        $batchId = $initial['data'][0]['batch_id'];

        $reportDate = now('Europe/Kyiv')->startOfDay();

//        DB::table('clinic_1.store_batches')
//            ->where('store_id', $storeId)
//            ->where('id', $batchId)
//            ->update([
//                'qty_left' => 0,
//                'fact_qty_left' => 0,
//                'uses_left' => 0,
//                'cost_left' => 0,
//            ]);
        DB::table('clinic_1.store_batches')
            ->where('store_id', $storeId)
            ->where('id', $batchId)
            ->update([
                'qty_left' => 0,
                'fact_qty_left' => 0,
                'cost_left' => 0,
            ]);

        $cases = [
            ['expired', $reportDate->copy()->subDay()->toDateString()],
            ['expiring', $reportDate->copy()->addDays(15)->toDateString()],
            ['no_expiry', null],
        ];

        foreach ($cases as [$expectedStatus, $expiryDate]) {
            DB::table('clinic_1.store_batches')
                ->where('store_id', $storeId)
                ->where('id', $batchId)
                ->update([
                    'expiry_date' => $expiryDate,
                ]);

            $report = $this->generateBatchesReport(
                $storeId,
                ['hide_zero' => false]
            );

            $this->assertCount(1, $report['data']);

            $batch = $report['data'][0];

            $this->assertSame(
                $expectedStatus,
                $batch['expiry_status']
            );

            $this->assertFalse($batch['is_active']);

            $summary = $report['summary'];

            $this->assertEquals(1, $summary['zero_batches_count']);
            $this->assertEquals(0, $summary['active_batches_count']);

            $this->assertEquals(0, $summary['expired_batches_count']);
            $this->assertEquals(0, $summary['expiring_batches_count']);
            $this->assertEquals(0, $summary['no_expiry_batches_count']);

            $this->assertEquals(0, $summary['expired_cost_total']);
            $this->assertEquals(0, $summary['expiring_cost_total']);
            $this->assertEquals(0, $summary['cost_total']);

            $this->assertEquals(200, $summary['initial_cost_total']);
        }
    }


    public function test_multiple_batches_summary(): void
    {
        $first = $this->createPostedInvoice();

        $storeId = $first['store_id'];

        $this->createPostedInvoice($storeId);
        $this->createPostedInvoice($storeId);

        $report = $this->generateBatchesReport($storeId);

        $this->assertCount(3, $report['data']);

        $summary = $report['summary'];

        $this->assertEquals(3, $summary['batches_count']);
        $this->assertEquals(3, $summary['active_batches_count']);
        $this->assertEquals(0, $summary['zero_batches_count']);

        $this->assertEquals(600, $summary['initial_cost_total']);
        $this->assertEquals(600, $summary['cost_total']);

        $batchIds = array_column($report['data'], 'batch_id');

        $this->assertCount(3, array_unique($batchIds));

        $this->assertEquals(3, $report['pagination']['total']);
        $this->assertEquals(1, $report['pagination']['last_page']);

        foreach ($report['data'] as $batch) {
            $this->assertEquals($storeId, $batch['store_id']);
            $this->assertEquals(200, $batch['cost_left']);
            $this->assertTrue($batch['is_active']);
        }
    }

    public function test_pagination_does_not_duplicate_or_skip_batches(): void
    {
        $first = $this->createPostedInvoice();

        $storeId = $first['store_id'];

        for ($i = 0; $i < 4; $i++) {
            $this->createPostedInvoice($storeId);
        }

        $full = $this->generateBatchesReport(
            $storeId,
            ['per_page' => 100]
        );

        $this->assertCount(5, $full['data']);

        $expectedIds = array_column($full['data'], 'batch_id');

        $actualIds = [];

        $expectedPageSizes = [
            1 => 2,
            2 => 2,
            3 => 1,
            4 => 0,
        ];

        foreach ($expectedPageSizes as $page => $expectedSize) {
            $report = $this->generateBatchesReport(
                $storeId,
                [
                    'page' => $page,
                    'per_page' => 2,
                ]
            );

            $this->assertCount($expectedSize, $report['data']);

            $this->assertEquals(
                $page,
                $report['pagination']['current_page']
            );

            $this->assertEquals(2, $report['pagination']['per_page']);
            $this->assertEquals(5, $report['pagination']['total']);
            $this->assertEquals(3, $report['pagination']['last_page']);

            $actualIds = array_merge(
                $actualIds,
                array_column($report['data'], 'batch_id')
            );
        }

        $this->assertSame($expectedIds, $actualIds);

        $this->assertCount(5, array_unique($actualIds));
    }

    public function test_summary_is_independent_of_pagination(): void
    {
        $first = $this->createPostedInvoice();

        $storeId = $first['store_id'];

        for ($i = 0; $i < 4; $i++) {
            $this->createPostedInvoice($storeId);
        }

        $full = $this->generateBatchesReport(
            $storeId,
            ['per_page' => 100]
        );

        $this->assertCount(5, $full['data']);

        $this->assertEquals(
            1000,
            $full['summary']['initial_cost_total']
        );

        $this->assertEquals(
            1000,
            $full['summary']['cost_total']
        );

        $cases = [
            [1, 1],
            [2, 1],
            [5, 1],
            [6, 1],
            [1, 2],
            [2, 2],
            [3, 2],
            [999, 25],
        ];

        foreach ($cases as [$page, $perPage]) {
            $report = $this->generateBatchesReport(
                $storeId,
                [
                    'page' => $page,
                    'per_page' => $perPage,
                ]
            );

            $this->assertSame(
                $full['summary'],
                $report['summary']
            );

            $this->assertEquals(
                $full['pagination']['total'],
                $report['pagination']['total']
            );

            $this->assertEquals(
                (int) ceil(5 / $perPage),
                $report['pagination']['last_page']
            );
        }
    }

    public function test_batches_are_isolated_between_stores(): void
    {
        $first = $this->createPostedInvoice();
        $second = $this->createPostedInvoice();

        $firstStoreId = $first['store_id'];
        $secondStoreId = $second['store_id'];

        $this->assertNotEquals(
            $firstStoreId,
            $secondStoreId
        );

        $this->createPostedInvoice($secondStoreId);

        $firstReport = $this->generateBatchesReport(
            $firstStoreId
        );

        $secondReport = $this->generateBatchesReport(
            $secondStoreId
        );

        $this->assertCount(1, $firstReport['data']);
        $this->assertCount(2, $secondReport['data']);

        $this->assertEquals(
            200,
            $firstReport['summary']['cost_total']
        );

        $this->assertEquals(
            400,
            $secondReport['summary']['cost_total']
        );

        foreach ($firstReport['data'] as $batch) {
            $this->assertEquals(
                $firstStoreId,
                $batch['store_id']
            );
        }

        foreach ($secondReport['data'] as $batch) {
            $this->assertEquals(
                $secondStoreId,
                $batch['store_id']
            );
        }

        $this->assertEmpty(
            array_intersect(
                array_column($firstReport['data'], 'batch_id'),
                array_column($secondReport['data'], 'batch_id')
            )
        );
    }

    public function test_receipt_in_another_store_does_not_change_report(): void
    {
        $first = $this->createPostedInvoice();

        $storeId = $first['store_id'];

        $before = $this->generateBatchesReport($storeId);

        $second = $this->createPostedInvoice();

        $this->assertNotEquals(
            $storeId,
            $second['store_id']
        );

        $this->createPostedInvoice($second['store_id']);

        $after = $this->generateBatchesReport($storeId);

        $this->assertSame(
            $before['data'],
            $after['data']
        );

        $this->assertSame(
            $before['summary'],
            $after['summary']
        );

        $this->assertSame(
            $before['pagination'],
            $after['pagination']
        );
    }

    public function test_historical_batches_are_isolated_between_stores(): void
    {
        $first = $this->createPostedInvoice();
        $second = $this->createPostedInvoice();

        $firstStoreId = $first['store_id'];
        $secondStoreId = $second['store_id'];

        $this->assertNotEquals(
            $firstStoreId,
            $secondStoreId
        );

        $this->createPostedInvoice($secondStoreId);

        $postingDate = '2026-01-15';

        DB::table('clinic_1.store_movements')
            ->whereIn('store_id', [
                $firstStoreId,
                $secondStoreId,
            ])
            ->update([
                'created_at' => $postingDate . ' 12:00:00',
            ]);

        foreach ([
                     '2026-01-15',
                     '2026-01-16',
                 ] as $date) {
            $firstReport = $this->generateBatchesReport(
                $firstStoreId,
                ['as_of' => $date]
            );

            $secondReport = $this->generateBatchesReport(
                $secondStoreId,
                ['as_of' => $date]
            );

            $this->assertCount(1, $firstReport['data']);
            $this->assertCount(2, $secondReport['data']);

            $this->assertEquals(
                200,
                $firstReport['summary']['cost_total']
            );

            $this->assertEquals(
                400,
                $secondReport['summary']['cost_total']
            );

            foreach ($firstReport['data'] as $batch) {
                $this->assertEquals(
                    $firstStoreId,
                    $batch['store_id']
                );
            }

            foreach ($secondReport['data'] as $batch) {
                $this->assertEquals(
                    $secondStoreId,
                    $batch['store_id']
                );
            }

            $this->assertEmpty(
                array_intersect(
                    array_column(
                        $firstReport['data'],
                        'batch_id'
                    ),
                    array_column(
                        $secondReport['data'],
                        'batch_id'
                    )
                )
            );
        }

        foreach ([
                     $firstStoreId,
                     $secondStoreId,
                 ] as $storeId) {
            $report = $this->generateBatchesReport(
                $storeId,
                ['as_of' => '2026-01-14']
            );

            $this->assertSame([], $report['data']);

            $this->assertEquals(
                0,
                $report['summary']['cost_total']
            );
        }
    }
}