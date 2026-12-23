<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use Tests\Support\StoreReportTestCase;

class StoreInstrumentResourceFiltersTest extends StoreReportTestCase
{
    private function report(
        int $storeId,
        array $filters = []
    ): array {
        $filters = array_replace([
            'as_of' => null,
            'category_id' => null,
            'search' => null,
            'resource_status' => null,
            'hide_zero' => true,
            'page' => 1,
            'per_page' => 25,
        ], $filters);

        $result = DB::selectOne(
            "
            SELECT core.get_store_instrument_resources_report(
                ?::text,
                ?::bigint,
                ?::date,
                ?::bigint,
                ?::text,
                ?::text,
                ?::boolean,
                ?::integer,
                ?::integer
            ) AS report
            ",
            [
                'clinic_' . $this->clinicId,
                $storeId,
                $filters['as_of'],
                $filters['category_id'],
                $filters['search'],
                $filters['resource_status'],
                $filters['hide_zero'] ? 'true' : 'false',
                $filters['page'],
                $filters['per_page'],
            ]
        );

        return json_decode(
            $result->report,
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    }

    private function postInstrument(
        string $name,
        ?int $storeId = null
    ): array {
        $payload = $this->createInvoicePayload();

        if ($storeId !== null) {
            $payload['store_id'] = $storeId;
        }

        $materialId = (int) $payload['rows'][0]['product_id'];

        DB::table($this->clinicTable('materials'))
            ->where('id', $materialId)
            ->update([
                'name' => $name,
                'is_instrument' => true,
                'expected_uses' => 20,
                'weight' => 3,
            ]);

        $payload['rows'][0] = array_replace(
            $payload['rows'][0],
            [
                'quantity' => 1,
                'fact_qty' => 3,
                'pack_qty' => 3,
                'price' => 100,
            ]
        );

        $payload['status'] = 'posted';

        $invoice = $this->saveInvoice($payload);

        $this->assertSame('posted', $invoice->status);

        $material = DB::table(
            $this->clinicTable('materials')
        )
            ->where('id', $materialId)
            ->sole();

        return [
            'store_id' => (int) $payload['store_id'],
            'material_id' => $materialId,
            'category_id' => (int) $material->category_id,
        ];
    }

    private function assertDecimal(
        string $expected,
        mixed $actual,
        int $scale = 4
    ): void {
        $this->assertNotNull($actual);

        $this->assertSame(
            0,
            bccomp((string) $actual, $expected, $scale),
            "Expected {$expected}, actual {$actual}"
        );
    }

    private function assertEmptyReport(array $report): void
    {
        $this->assertSame([], $report['data']);

        $this->assertSame(
            0,
            $report['pagination']['total']
        );

        $this->assertSame(
            1,
            $report['pagination']['last_page']
        );

        $this->assertZeroSummary($report['summary']);
    }

    private function assertZeroSummary(array $summary, bool $details = false): void
    {
        $fields = [
            'batches_count', 'active_batches_count', 'new_batches_count',
            'working_batches_count', 'low_resource_batches_count',
            'fully_depreciated_batches_count', 'depleted_batches_count',
            'unknown_batches_count', 'qty_left', 'fact_qty_left',
            'uses_total', 'uses_consumed', 'uses_written_off', 'uses_left',
            'cost_total', 'consumed_cost', 'written_off_cost', 'cost_left',
        ];
        $fields = array_merge($fields, $details ? ['qty', 'fact_qty'] : ['materials_count']);
        $this->assertCount(count($fields), $summary);
        foreach ($fields as $field) {
            $this->assertArrayHasKey($field, $summary);
            $this->assertDecimal('0', $summary[$field]);
        }
    }

    private function assertSingleMaterial(
        array $report,
        int $materialId
    ): void {
        $this->assertCount(1, $report['data']);

        $this->assertEquals(
            $materialId,
            $report['data'][0]['material_id']
        );

        $this->assertEquals(
            1,
            $report['pagination']['total']
        );

        $summary = $report['summary'];

        $this->assertEquals(
            1,
            $summary['materials_count']
        );

        $this->assertEquals(
            3,
            $summary['batches_count']
        );

        $this->assertEquals(
            3,
            $summary['new_batches_count']
        );

        $this->assertEquals(
            3,
            $summary['active_batches_count']
        );

        $this->assertDecimal('1', $summary['qty_left']);
        $this->assertDecimal('3', $summary['fact_qty_left']);
        $this->assertEquals(0, $summary['fully_depreciated_batches_count']);

        $this->assertDecimal('60', $summary['uses_total']);

        $this->assertDecimal('60', $summary['uses_left']);

        $this->assertDecimal(
            '100',
            $summary['cost_total'],
            2
        );

        $this->assertDecimal(
            '100',
            $summary['cost_left'],
            2
        );
    }

    public function test_new_status_returns_new_instruments(): void
    {
        $this->createReportContext();

        $item = $this->postInstrument(
            'Resource Test Alpha'
        );

        $report = $this->report(
            $item['store_id'],
            ['resource_status' => 'new']
        );

        $this->assertSingleMaterial(
            $report,
            $item['material_id']
        );
    }

    public function test_other_statuses_exclude_new_instruments(): void
    {
        $this->createReportContext();

        $item = $this->postInstrument(
            'Resource Test Alpha'
        );

        foreach ([
                     'working',
                     'low_resource',
                     'fully_depreciated',
                     'depleted',
                     'unknown',
                 ] as $status) {
            $report = $this->report(
                $item['store_id'],
                [
                    'resource_status' => $status,
                    'hide_zero' => false,
                ]
            );

            $this->assertEmptyReport($report);
        }
    }

    public function test_search_is_case_insensitive_and_trimmed(): void
    {
        $this->createReportContext();

        $alpha = $this->postInstrument(
            'Resource Test Alpha'
        );

        $this->postInstrument(
            'Resource Test Beta',
            $alpha['store_id']
        );

        foreach ([
                     'alpha',
                     'ALPHA',
                     '  Alpha  ',
                     'Test Alpha',
                 ] as $search) {
            $report = $this->report(
                $alpha['store_id'],
                ['search' => $search]
            );

            $this->assertSingleMaterial(
                $report,
                $alpha['material_id']
            );
        }
    }

    public function test_search_treats_wildcards_as_literal_text(): void
    {
        $this->createReportContext();

        $item = $this->postInstrument(
            'Resource Test Alpha'
        );

        foreach ([
                     '%',
                     '_',
                     'nonexistent-resource',
                 ] as $search) {
            $report = $this->report(
                $item['store_id'],
                ['search' => $search]
            );

            $this->assertEmptyReport($report);
        }
    }

    public function test_empty_search_does_not_filter_results(): void
    {
        $this->createReportContext();

        $item = $this->postInstrument(
            'Resource Test Alpha'
        );

        $expected = $this->report(
            $item['store_id']
        );

        foreach (['', '   '] as $search) {
            $actual = $this->report(
                $item['store_id'],
                ['search' => $search]
            );

            $this->assertSame(
                $expected,
                $actual
            );
        }
    }

    public function test_category_filter(): void
    {
        $this->createReportContext();

        $item = $this->postInstrument(
            'Resource Test Alpha'
        );

        $report = $this->report(
            $item['store_id'],
            ['category_id' => $item['category_id']]
        );

        $this->assertSingleMaterial(
            $report,
            $item['material_id']
        );

        $missingCategory = (int) DB::table(
                $this->clinicTable('material_categories')
            )->max('id') + 1;

        $report = $this->report(
            $item['store_id'],
            ['category_id' => $missingCategory]
        );

        $this->assertEmptyReport($report);
    }

    public function test_combined_filters(): void
    {
        $this->createReportContext();

        $alpha = $this->postInstrument(
            'Resource Test Alpha'
        );

        $this->postInstrument(
            'Resource Test Beta',
            $alpha['store_id']
        );

        $filters = [
            'category_id' => $alpha['category_id'],
            'search' => 'alpha',
            'resource_status' => 'new',
            'hide_zero' => true,
        ];

        $report = $this->report(
            $alpha['store_id'],
            $filters
        );

        $this->assertSingleMaterial(
            $report,
            $alpha['material_id']
        );

        $filters['resource_status'] = 'working';

        $report = $this->report(
            $alpha['store_id'],
            $filters
        );

        $this->assertEmptyReport($report);
    }

    public function test_hide_zero_preserves_active_instruments(): void
    {
        $this->createReportContext();

        $item = $this->postInstrument(
            'Resource Test Alpha'
        );

        $visible = $this->report(
            $item['store_id'],
            ['hide_zero' => true]
        );

        $all = $this->report(
            $item['store_id'],
            ['hide_zero' => false]
        );

        $this->assertSame($all, $visible);

        $this->assertSingleMaterial(
            $visible,
            $item['material_id']
        );
    }

    public function test_pagination_preserves_full_summary(): void
    {
        $this->createReportContext();

        $alpha = $this->postInstrument(
            'Resource Test Alpha'
        );

        $beta = $this->postInstrument(
            'Resource Test Beta',
            $alpha['store_id']
        );

        $gamma = $this->postInstrument(
            'Resource Test Gamma',
            $alpha['store_id']
        );

        $full = $this->report(
            $alpha['store_id']
        );

        $this->assertCount(3, $full['data']);

        $this->assertEquals(
            3,
            $full['summary']['materials_count']
        );

        $this->assertEquals(
            9,
            $full['summary']['batches_count']
        );

        $this->assertDecimal(
            '180',
            $full['summary']['uses_left']
        );

        $this->assertDecimal(
            '300',
            $full['summary']['cost_left'],
            2
        );

        $seen = [];

        for ($page = 1; $page <= 4; $page++) {
            $report = $this->report(
                $alpha['store_id'],
                [
                    'page' => $page,
                    'per_page' => 1,
                ]
            );

            $this->assertSame(
                $full['summary'],
                $report['summary']
            );

            $this->assertEquals(
                $page,
                $report['pagination']['current_page']
            );

            $this->assertEquals(
                1,
                $report['pagination']['per_page']
            );

            $this->assertEquals(
                3,
                $report['pagination']['total']
            );

            $this->assertEquals(
                3,
                $report['pagination']['last_page']
            );

            if ($page <= 3) {
                $this->assertCount(
                    1,
                    $report['data']
                );

                $this->assertSame(
                    $full['data'][$page - 1],
                    $report['data'][0]
                );

                $seen[] = (int) $report['data'][0]['material_id'];
            } else {
                $this->assertSame(
                    [],
                    $report['data']
                );
            }
        }

        $this->assertCount(
            3,
            array_unique($seen)
        );

        $this->assertEqualsCanonicalizing(
            [
                $alpha['material_id'],
                $beta['material_id'],
                $gamma['material_id'],
            ],
            $seen
        );
    }

    public function test_filtered_pagination_uses_filtered_summary(): void
    {
        $this->createReportContext();

        $alpha = $this->postInstrument(
            'Resource Test Alpha'
        );

        $this->postInstrument(
            'Resource Test Beta',
            $alpha['store_id']
        );

        $this->postInstrument(
            'Resource Test Gamma',
            $alpha['store_id']
        );

        $report = $this->report(
            $alpha['store_id'],
            [
                'search' => 'alpha',
                'page' => 1,
                'per_page' => 1,
            ]
        );

        $this->assertSingleMaterial(
            $report,
            $alpha['material_id']
        );

        $this->assertEquals(
            1,
            $report['pagination']['last_page']
        );
    }

    public function test_report_isolates_stores(): void
    {
        $this->createReportContext();

        $alpha = $this->postInstrument(
            'Resource Test Alpha'
        );

        $beta = $this->postInstrument(
            'Resource Test Beta'
        );

        $this->assertNotSame(
            $alpha['store_id'],
            $beta['store_id']
        );

        $alphaReport = $this->report(
            $alpha['store_id']
        );

        $betaReport = $this->report(
            $beta['store_id']
        );

        $this->assertSingleMaterial(
            $alphaReport,
            $alpha['material_id']
        );

        $this->assertSingleMaterial(
            $betaReport,
            $beta['material_id']
        );

        $report = $this->report(
            $alpha['store_id'],
            ['search' => 'beta']
        );

        $this->assertEmptyReport($report);
    }

    public function test_unknown_filter_returns_inconsistent_instrument(): void
    {
        $this->createReportContext();

        $item = $this->postInstrument(
            'Resource Test Unknown'
        );

        $batches = DB::table(
            $this->clinicTable('store_batches')
        )
            ->where('store_id', $item['store_id'])
            ->where('material_id', $item['material_id']);

        $this->assertSame(3, $batches->count());

        // Навмисно створюємо аномалію
        // лише в межах тестової транзакції.

        $updated = $batches->update([
            'uses_total' => null,
            'uses_left' => null,
        ]);

        $this->assertSame(3, $updated);

        $report = $this->report(
            $item['store_id'],
            [
                'resource_status' => 'unknown',
                'hide_zero' => true,
            ]
        );

        $this->assertCount(1, $report['data']);

        $material = $report['data'][0];

        $this->assertEquals(
            $item['material_id'],
            $material['material_id']
        );

        $this->assertEquals(
            3,
            $material['unknown_batches_count']
        );

        $this->assertEquals(
            0,
            $material['active_batches_count']
        );

        foreach ([
                     'new_batches_count',
                     'working_batches_count',
                     'low_resource_batches_count',
                     'fully_depreciated_batches_count',
                     'depleted_batches_count',
                 ] as $field) {
            $this->assertEquals(0, $material[$field]);
        }

        $this->assertDecimal(
            '1',
            $material['qty_left']
        );

        $this->assertDecimal(
            '0',
            $material['uses_left']
        );

        $this->assertDecimal('3', $material['fact_qty_left']);

        $this->assertDecimal(
            '100',
            $material['cost_left'],
            2
        );

        $this->assertNull(
            $material['active_resource_left_percent']
        );

        $this->assertNull(
            $material['min_active_resource_percent']
        );

        $this->assertEquals(
            3,
            $report['summary']['unknown_batches_count']
        );

        $this->assertEquals(
            0,
            $report['summary']['active_batches_count']
        );

        foreach ([
                     'new',
                     'working',
                     'low_resource',
                     'fully_depreciated',
                     'depleted',
                 ] as $status) {
            $this->assertEmptyReport(
                $this->report(
                    $item['store_id'],
                    [
                        'resource_status' => $status,
                        'hide_zero' => false,
                    ]
                )
            );
        }
    }

    public function test_hide_zero_preserves_unknown_instruments(): void
    {
        $this->createReportContext();

        $item = $this->postInstrument(
            'Resource Test Unknown Zero'
        );

        $updated = DB::table(
            $this->clinicTable('store_batches')
        )
            ->where('store_id', $item['store_id'])
            ->where('material_id', $item['material_id'])
            ->update([
                'qty_left' => 0,
                'fact_qty_left' => 0,
                'uses_total' => null,
                'uses_left' => null,
                'cost_left' => 0,
            ]);

        $this->assertSame(3, $updated);

        $visible = $this->report(
            $item['store_id'],
            ['hide_zero' => true]
        );

        $all = $this->report(
            $item['store_id'],
            ['hide_zero' => false]
        );

        $unknown = $this->report(
            $item['store_id'],
            [
                'resource_status' => 'unknown',
                'hide_zero' => true,
            ]
        );

        $this->assertSame($all, $visible);

        $this->assertSame($all, $unknown);

        $this->assertCount(1, $visible['data']);

        $material = $visible['data'][0];

        $this->assertEquals(
            $item['material_id'],
            $material['material_id']
        );

        $this->assertEquals(
            3,
            $material['unknown_batches_count']
        );

        $this->assertEquals(
            0,
            $material['active_batches_count']
        );

        foreach ([
                     'qty_left',
                     'fact_qty_left',
                     'uses_total',
                     'uses_left',
                     'cost_left',
                 ] as $field) {
            $this->assertDecimal(
                '0',
                $material[$field]
            );

            $this->assertDecimal(
                '0',
                $visible['summary'][$field]
            );
        }

        $this->assertEquals(
            3,
            $visible['summary']['unknown_batches_count']
        );

        $this->assertEquals(
            1,
            $visible['pagination']['total']
        );
    }

    public function test_fully_depreciated_instruments_remain_visible(): void
    {
        $this->createReportContext();
        $item = $this->postInstrument('Resource Fully Depreciated');
        $batches = DB::table($this->clinicTable('store_batches'))
            ->where('store_id', $item['store_id'])
            ->where('material_id', $item['material_id']);

        // Fixture for current-state filtering, not a posting operation.
        $this->assertSame(3, $batches->update(['uses_left' => 0, 'cost_left' => 0]));
        $all = $this->report($item['store_id'], ['hide_zero' => false]);
        $visible = $this->report($item['store_id'], [
            'resource_status' => 'fully_depreciated', 'hide_zero' => true,
        ]);
        $this->assertSame($all, $visible);
        $this->assertCount(1, $visible['data']);
        $this->assertEquals($item['material_id'], $visible['data'][0]['material_id']);
        foreach ([$visible['data'][0], $visible['summary']] as $row) {
            $this->assertEquals(3, $row['fully_depreciated_batches_count']);
            $this->assertEquals(0, $row['depleted_batches_count']);
            $this->assertEquals(0, $row['active_batches_count']);
            $this->assertDecimal('3', $row['fact_qty_left']);
            $this->assertDecimal('0', $row['uses_left']);
            $this->assertDecimal('0', $row['cost_left'], 2);
        }
        $this->assertEmptyReport($this->report($item['store_id'], [
            'resource_status' => 'depleted', 'hide_zero' => false,
        ]));
    }

    public function test_depleted_instruments_are_hidden_only_when_requested(): void
    {
        $this->createReportContext();
        $item = $this->postInstrument('Resource Depleted');
        $batches = DB::table($this->clinicTable('store_batches'))
            ->where('store_id', $item['store_id'])
            ->where('material_id', $item['material_id']);
        $this->assertSame(3, $batches->update([
            'qty_left' => 0, 'fact_qty_left' => 0, 'uses_left' => 0, 'cost_left' => 0,
        ]));
        $all = $this->report($item['store_id'], [
            'resource_status' => 'depleted', 'hide_zero' => false,
        ]);
        $this->assertCount(1, $all['data']);
        $this->assertEquals($item['material_id'], $all['data'][0]['material_id']);
        foreach ([$all['data'][0], $all['summary']] as $row) {
            $this->assertEquals(3, $row['depleted_batches_count']);
            $this->assertEquals(0, $row['fully_depreciated_batches_count']);
            $this->assertDecimal('0', $row['fact_qty_left']);
        }
        $this->assertEmptyReport($this->report($item['store_id'], [
            'resource_status' => 'depleted', 'hide_zero' => true,
        ]));
        $this->assertEmptyReport($this->report($item['store_id'], [
            'resource_status' => 'fully_depreciated', 'hide_zero' => false,
        ]));
    }

    public function test_status_filter_preserves_all_batches_of_matching_material(): void
    {
        $this->createReportContext();
        $item = $this->postInstrument('Resource Mixed');
        $batches = DB::table($this->clinicTable('store_batches'))
            ->where('store_id', $item['store_id'])
            ->where('material_id', $item['material_id']);
        $ids = (clone $batches)->orderBy('id')->pluck('id');
        $this->assertCount(3, $ids);
        $this->assertSame(1, (clone $batches)->where('id', $ids[0])->update([
            'uses_left' => 0, 'cost_left' => 0,
        ]));
        $this->assertSame(1, (clone $batches)->where('id', $ids[1])->update([
            'qty_left' => 0, 'fact_qty_left' => 0, 'uses_left' => 0, 'cost_left' => 0,
        ]));
        $all = $this->report($item['store_id']);
        $this->assertCount(1, $all['data']);
        foreach ([$all['data'][0], $all['summary']] as $row) {
            $this->assertEquals(3, $row['batches_count']);
            $this->assertEquals(1, $row['new_batches_count']);
            $this->assertEquals(1, $row['fully_depreciated_batches_count']);
            $this->assertEquals(1, $row['depleted_batches_count']);
            $this->assertDecimal('2', $row['fact_qty_left']);
            $this->assertDecimal('20', $row['uses_left']);
        }
        foreach (['new', 'fully_depreciated', 'depleted'] as $status) {
            $this->assertSame($all, $this->report($item['store_id'], [
                'resource_status' => $status, 'hide_zero' => true,
            ]));
        }
    }

    private function assertInvalidSqlParameter(
        callable $callback
    ): void {
        $transactionLevel = DB::transactionLevel();

        try {
            DB::transaction(function () use ($callback) {
                $callback();
            });

            $this->fail(
                'Expected PostgreSQL invalid parameter exception.'
            );
        } catch (\Illuminate\Database\QueryException $e) {
            $this->assertSame(
                '22023',
                $e->errorInfo[0] ?? null,
                $e->getMessage()
            );
        }

        $this->assertSame(
            $transactionLevel,
            DB::transactionLevel()
        );

        // Перевіряємо, що транзакція залишається працездатною.
        $this->assertEquals(
            1,
            DB::selectOne('SELECT 1 AS value')->value
        );
    }

    public function test_report_rejects_invalid_parameters(): void
    {
        $this->createReportContext();

        $item = $this->postInstrument(
            'Resource Validation Test'
        );

        $storeId = $item['store_id'];

        $before = $this->report($storeId);

        $invalidFilters = [
            ['category_id' => 0],
            ['category_id' => -1],

            ['resource_status' => 'invalid'],
            ['resource_status' => 'NEW'],
            ['resource_status' => ''],

            ['page' => 0],
            ['page' => -1],
            ['page' => null],

            ['per_page' => 0],
            ['per_page' => -1],
            ['per_page' => 101],
            ['per_page' => null],
        ];

        foreach ($invalidFilters as $filters) {
            $this->assertInvalidSqlParameter(
                fn () => $this->report(
                    $storeId,
                    $filters
                )
            );
        }

        foreach ([0, -1] as $invalidStoreId) {
            $this->assertInvalidSqlParameter(
                fn () => $this->report(
                    $invalidStoreId
                )
            );
        }

        $this->assertSame(
            $before,
            $this->report($storeId)
        );
    }

    public function test_details_reject_invalid_parameters(): void
    {
        $this->createReportContext();

        $item = $this->postInstrument(
            'Resource Details Validation Test'
        );

        $storeId = $item['store_id'];
        $materialId = $item['material_id'];

        $invalidParameters = [
            [$storeId, 0, 1, 25],
            [$storeId, -1, 1, 25],
            [$storeId, null, 1, 25],

            [0, $materialId, 1, 25],
            [-1, $materialId, 1, 25],

            [$storeId, $materialId, 0, 25],
            [$storeId, $materialId, -1, 25],
            [$storeId, $materialId, null, 25],

            [$storeId, $materialId, 1, 0],
            [$storeId, $materialId, 1, -1],
            [$storeId, $materialId, 1, 101],
            [$storeId, $materialId, 1, null],
        ];

        foreach ($invalidParameters as $parameters) {
            $this->assertInvalidSqlParameter(
                function () use ($parameters) {
                    DB::selectOne(
                        "
                    SELECT core.get_store_instrument_resource_details_report(
                        ?::text,
                        ?::bigint,
                        ?::bigint,
                        NULL::date,
                        ?::integer,
                        ?::integer
                    ) AS report
                    ",
                        [
                            $this->clinicSchema(),
                            ...$parameters,
                        ]
                    );
                }
            );
        }
    }

    private function details(
        int $storeId,
        int $materialId,
        ?string $date = null,
        int $page = 1,
        int $perPage = 25
    ): array {
        $result = DB::selectOne(
            "
        SELECT core.get_store_instrument_resource_details_report(
            ?::text,
            ?::bigint,
            ?::bigint,
            ?::date,
            ?::integer,
            ?::integer
        ) AS report
        ",
            [
                $this->clinicSchema(),
                $storeId,
                $materialId,
                $date,
                $page,
                $perPage,
            ]
        );

        return json_decode(
            $result->report,
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    }

    public function test_details_pagination_preserves_full_summary(): void
    {
        $this->createReportContext();

        $item = $this->postInstrument(
            'Resource Details Pagination'
        );

        $storeId = $item['store_id'];
        $materialId = $item['material_id'];

        $full = $this->details(
            $storeId,
            $materialId
        );

        $this->assertCount(3, $full['data']);

        $this->assertEquals(
            3,
            $full['summary']['batches_count']
        );

        $this->assertDecimal(
            '60',
            $full['summary']['uses_left']
        );

        $this->assertDecimal(
            '100',
            $full['summary']['cost_left'],
            2
        );

        $seen = [];

        for ($page = 1; $page <= 4; $page++) {
            $report = $this->details(
                $storeId,
                $materialId,
                null,
                $page,
                1
            );

            $this->assertSame(
                $full['summary'],
                $report['summary']
            );

            $this->assertEquals(
                $storeId,
                $report['store_id']
            );

            $this->assertEquals(
                $materialId,
                $report['material_id']
            );

            $this->assertSame(
                $full['report_date'],
                $report['report_date']
            );

            $this->assertEquals(
                $page,
                $report['pagination']['current_page']
            );

            $this->assertEquals(
                1,
                $report['pagination']['per_page']
            );

            $this->assertEquals(
                3,
                $report['pagination']['total']
            );

            $this->assertEquals(
                3,
                $report['pagination']['last_page']
            );

            if ($page <= 3) {
                $this->assertCount(
                    1,
                    $report['data']
                );

                $this->assertSame(
                    $full['data'][$page - 1],
                    $report['data'][0]
                );

                $seen[] = (int) $report['data'][0]['batch_id'];
            } else {
                $this->assertSame(
                    [],
                    $report['data']
                );
            }
        }

        $this->assertCount(
            3,
            array_unique($seen)
        );

        // Усі партії мають однакову дату надходження,
        // тому додаткове сортування відбувається за ID.

        $sorted = $seen;

        sort($sorted, SORT_NUMERIC);

        $this->assertSame($sorted, $seen);
    }

    public function test_details_pagination_returns_partial_last_page(): void
    {
        $this->createReportContext();

        $item = $this->postInstrument(
            'Resource Partial Page'
        );

        $full = $this->details(
            $item['store_id'],
            $item['material_id']
        );

        $first = $this->details(
            $item['store_id'],
            $item['material_id'],
            null,
            1,
            2
        );

        $second = $this->details(
            $item['store_id'],
            $item['material_id'],
            null,
            2,
            2
        );

        $this->assertCount(2, $first['data']);

        $this->assertCount(1, $second['data']);

        $this->assertSame(
            $full['data'],
            array_merge(
                $first['data'],
                $second['data']
            )
        );

        foreach ([$first, $second] as $report) {
            $this->assertSame(
                $full['summary'],
                $report['summary']
            );

            $this->assertEquals(
                3,
                $report['pagination']['total']
            );

            $this->assertEquals(
                2,
                $report['pagination']['last_page']
            );

            $this->assertEquals(
                2,
                $report['pagination']['per_page']
            );
        }
    }

    public function test_details_do_not_return_batches_from_another_store(): void
    {
        $this->createReportContext();

        $alpha = $this->postInstrument(
            'Resource Details Alpha'
        );

        $beta = $this->postInstrument(
            'Resource Details Beta'
        );

        $this->assertNotSame(
            $alpha['store_id'],
            $beta['store_id']
        );

        $report = $this->details(
            $alpha['store_id'],
            $beta['material_id']
        );

        $this->assertSame([], $report['data']);

        $this->assertEquals(
            $alpha['store_id'],
            $report['store_id']
        );

        $this->assertEquals(
            $beta['material_id'],
            $report['material_id']
        );

        $this->assertEquals(
            0,
            $report['pagination']['total']
        );

        $this->assertEquals(
            1,
            $report['pagination']['last_page']
        );

        $this->assertZeroSummary($report['summary'], true);

        // На власному складі партії доступні.

        $own = $this->details(
            $beta['store_id'],
            $beta['material_id']
        );

        $this->assertCount(3, $own['data']);

        $this->assertDecimal(
            '60',
            $own['summary']['uses_left']
        );

        $this->assertDecimal(
            '100',
            $own['summary']['cost_left'],
            2
        );
    }
}
