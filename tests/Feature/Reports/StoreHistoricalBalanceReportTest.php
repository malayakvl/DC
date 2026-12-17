<?php

namespace Tests\Feature\Reports;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\StoreReportTestCase;

class StoreHistoricalBalanceReportTest extends StoreReportTestCase
{
    private const SCHEMA = 'clinic_1';

    private const DATE = '2026-01-15';

    private function report(
        int $storeId,
        ?string $date = self::DATE,
        array $filters = []
    ): array {
        $result = DB::selectOne(
            '
                SELECT core.get_store_balances_report(
                    CAST(? AS text),
                    CAST(? AS bigint),
                    CAST(? AS bigint),
                    CAST(? AS text),
                    CAST(? AS boolean),
                    CAST(? AS boolean),
                    CAST(? AS integer),
                    CAST(? AS integer),
                    CAST(? AS date)
                ) AS report
            ',
            [
                self::SCHEMA,
                $storeId,
                $filters['category_id'] ?? null,
                $filters['search'] ?? null,
                isset($filters['is_instrument'])
                    ? (int) $filters['is_instrument']
                    : null,
                (int) ($filters['hide_zero'] ?? true),
                $filters['page'] ?? 1,
                $filters['per_page'] ?? 25,
                $date,
            ]
        );

        return json_decode(
            $result->report,
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    }

    private function postInvoiceAt(
        string $timestamp,
        ?int $storeId = null
    ): array {
        $payload = $this->createInvoicePayload();

        if ($storeId !== null) {
            $payload['store_id'] = $storeId;
        }

        $payload['status'] = 'posted';

        $invoice = $this->saveInvoice($payload);

        $this->assertSame('posted', $invoice->status);

        $updated = DB::table(
            self::SCHEMA . '.store_movements'
        )
            ->where('store_id', $payload['store_id'])
            ->where('document_type', 'income')
            ->where('document_id', $invoice->id)
            ->update([
                'created_at' => $timestamp,
            ]);

        $this->assertGreaterThan(0, $updated);

        return $payload;
    }

    private function assertSummary(
        array $report,
        int $materials,
        float $cost,
        int $batches,
        int $instruments = 0,
        int $zeroBalances = 0
    ): void {
        $summary = $report['summary'];

        $this->assertSame(
            $materials,
            (int) $summary['materials_count']
        );

        $this->assertEqualsWithDelta(
            $cost,
            (float) $summary['cost_total'],
            0.000001
        );

        $this->assertSame(
            $batches,
            (int) $summary['batches_count']
        );

        $this->assertSame(
            $instruments,
            (int) $summary['instruments_count']
        );

        $this->assertSame(
            $zeroBalances,
            (int) $summary['zero_balance_count']
        );
    }

    private function assertPagination(
        array $report,
        int $page,
        int $perPage,
        int $total,
        int $lastPage,
        int $rows
    ): void {
        $pagination = $report['pagination'];

        $this->assertSame(
            $page,
            (int) $pagination['current_page']
        );

        $this->assertSame(
            $perPage,
            (int) $pagination['per_page']
        );

        $this->assertSame(
            $total,
            (int) $pagination['total']
        );

        $this->assertSame(
            $lastPage,
            (int) $pagination['last_page']
        );

        $this->assertCount(
            $rows,
            $report['data']
        );
    }

    private function materialIds(array $report): array
    {
        return array_map(
            static fn (array $row): int =>
            (int) $row['material_id'],
            $report['data']
        );
    }

    public function test_report_has_expected_json_structure(): void
    {
        $this->createReportContext();

        $payload = $this->postInvoiceAt(
            '2026-01-15 12:00:00'
        );

        $report = $this->report(
            (int) $payload['store_id']
        );

        $this->assertEqualsCanonicalizing(
            ['data', 'summary', 'pagination'],
            array_keys($report)
        );

        $this->assertEqualsCanonicalizing(
            [
                'materials_count',
                'cost_total',
                'batches_count',
                'instruments_count',
                'zero_balance_count',
            ],
            array_keys($report['summary'])
        );

        $this->assertEqualsCanonicalizing(
            [
                'current_page',
                'per_page',
                'total',
                'last_page',
            ],
            array_keys($report['pagination'])
        );

        $this->assertCount(1, $report['data']);

        $this->assertEqualsCanonicalizing(
            [
                'store_id',
                'material_id',
                'material_name',
                'category_id',
                'category_name',
                'is_instrument',
                'qty',
                'fact_qty',
                'unit_name',
                'weight_unit_name',
                'uses_left',
                'cost_left',
                'batches_count',
            ],
            array_keys($report['data'][0])
        );

        $this->assertSummary($report, 1, 200, 1);

        $this->assertPagination(
            $report,
            1, 25, 1, 1, 1
        );
    }

    public function test_null_date_preserves_legacy_report(): void
    {
        $this->createReportContext();

        $payload = $this->postInvoiceAt(
            '2026-01-15 12:00:00'
        );

        $storeId = (int) $payload['store_id'];

        $legacy = $this->generateBalanceReport($storeId);

        $current = $this->report($storeId, null);

        $this->assertSame($legacy, $current);

        $this->assertSummary($current, 1, 200, 1);
    }

    public function test_legacy_default_parameters_are_preserved(): void
    {
        $this->createReportContext();

        $payload = $this->postInvoiceAt(
            '2026-01-15 12:00:00'
        );

        $storeId = (int) $payload['store_id'];

        $result = DB::selectOne(
            '
                SELECT core.get_store_balances_report(
                    CAST(? AS text),
                    CAST(? AS bigint)
                ) AS report
            ',
            [self::SCHEMA, $storeId]
        );

        $legacy = json_decode(
            $result->report,
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $this->assertSame(
            $legacy,
            $this->report($storeId, null)
        );
    }

    public function test_report_before_first_income_is_empty(): void
    {
        $this->createReportContext();

        $payload = $this->postInvoiceAt(
            '2026-01-15 12:00:00'
        );

        $report = $this->report(
            (int) $payload['store_id'],
            '2026-01-14'
        );

        $this->assertSame([], $report['data']);

        $this->assertSummary($report, 0, 0, 0);

        $this->assertPagination(
            $report,
            1, 25, 0, 1, 0
        );
    }

    public function test_report_uses_historical_not_current_balances(): void
    {
        $this->createReportContext();

        $first = $this->postInvoiceAt(
            '2026-01-15 12:00:00'
        );

        $storeId = (int) $first['store_id'];

        $before = $this->report(
            $storeId,
            '2026-01-15'
        );

        $this->postInvoiceAt(
            '2026-01-16 12:00:00',
            $storeId
        );

        $historical = $this->report(
            $storeId,
            '2026-01-15'
        );

        $current = $this->report(
            $storeId,
            null
        );

        $this->assertSame($before, $historical);

        $this->assertSummary(
            $historical,
            1, 200, 1
        );

        $this->assertSummary(
            $current,
            2, 400, 2
        );

        $row = $historical['data'][0];

        $this->assertEquals(2, $row['qty']);
        $this->assertEquals(20, $row['fact_qty']);
        $this->assertEquals(0, $row['uses_left']);
        $this->assertEquals(200, $row['cost_left']);
    }

    public function test_category_filter_applies_to_historical_data(): void
    {
        $this->createReportContext();

        $first = $this->postInvoiceAt(
            '2026-01-15 10:00:00'
        );

        $storeId = (int) $first['store_id'];

        $this->postInvoiceAt(
            '2026-01-15 11:00:00',
            $storeId
        );

        $all = $this->report($storeId);

        $categoryId = $all['data'][0]['category_id'];

        $this->assertNotNull($categoryId);

        $expected = array_values(array_filter(
            $all['data'],
            static fn (array $row): bool =>
                (int) $row['category_id'] === (int) $categoryId
        ));

        $filtered = $this->report(
            $storeId,
            self::DATE,
            ['category_id' => $categoryId]
        );

        $this->assertSame(
            $expected,
            $filtered['data']
        );

        $this->assertSummary(
            $filtered,
            count($expected),
            count($expected) * 200,
            count($expected)
        );

        $empty = $this->report(
            $storeId,
            self::DATE,
            ['category_id' => -1]
        );

        $this->assertSummary($empty, 0, 0, 0);

        $this->assertSame([], $empty['data']);
    }

    public function test_search_is_trimmed_and_case_insensitive(): void
    {
        $this->createReportContext();

        $payload = $this->postInvoiceAt(
            '2026-01-15 12:00:00'
        );

        $storeId = (int) $payload['store_id'];

        $all = $this->report($storeId);

        $name = $all['data'][0]['material_name'];

        $filtered = $this->report(
            $storeId,
            self::DATE,
            [
                'search' => '  ' .
                    mb_strtoupper($name) .
                    '  ',
            ]
        );

        $this->assertSame($all, $filtered);
    }

    public function test_search_does_not_include_future_income(): void
    {
        $this->createReportContext();

        $first = $this->postInvoiceAt(
            '2026-01-15 12:00:00'
        );

        $storeId = (int) $first['store_id'];

        $before = $this->report($storeId);

        $this->postInvoiceAt(
            '2026-01-16 12:00:00',
            $storeId
        );

        $later = $this->report(
            $storeId,
            '2026-01-16'
        );

        $newRows = array_values(array_filter(
            $later['data'],
            fn (array $row): bool =>
            !in_array(
                (int) $row['material_id'],
                $this->materialIds($before),
                true
            )
        ));

        $this->assertCount(1, $newRows);

        $filtered = $this->report(
            $storeId,
            self::DATE,
            ['search' => $newRows[0]['material_name']]
        );

        $this->assertSame([], $filtered['data']);

        $this->assertSummary($filtered, 0, 0, 0);
    }

    public function test_consumable_filter_returns_consumables(): void
    {
        $this->createReportContext();

        $payload = $this->postInvoiceAt(
            '2026-01-15 12:00:00'
        );

        $storeId = (int) $payload['store_id'];

        $consumables = $this->report(
            $storeId,
            self::DATE,
            ['is_instrument' => false]
        );

        $instruments = $this->report(
            $storeId,
            self::DATE,
            ['is_instrument' => true]
        );

        $this->assertSummary(
            $consumables,
            1, 200, 1
        );

        $this->assertFalse(
            $consumables['data'][0]['is_instrument']
        );

        $this->assertSummary(
            $instruments,
            0, 0, 0
        );

        $this->assertSame([], $instruments['data']);
    }

    public function test_instrument_filter_returns_instruments(): void
    {
        $this->createReportContext();

        $payload = $this->postInvoiceAt(
            '2026-01-15 12:00:00'
        );

        $storeId = (int) $payload['store_id'];

        $all = $this->report($storeId);

        $materialId = (int) $all['data'][0]['material_id'];

        // Изменяем классификацию исключительно
        // для проверки фильтра SQL-обёртки.
        DB::table(self::SCHEMA . '.materials')
            ->where('id', $materialId)
            ->update(['is_instrument' => true]);

        $instruments = $this->report(
            $storeId,
            self::DATE,
            ['is_instrument' => true]
        );

        $consumables = $this->report(
            $storeId,
            self::DATE,
            ['is_instrument' => false]
        );

        $this->assertSummary(
            $instruments,
            1, 200, 1, 1
        );

        $this->assertTrue(
            $instruments['data'][0]['is_instrument']
        );

        $this->assertSummary(
            $consumables,
            0, 0, 0
        );

        $this->assertSame([], $consumables['data']);
    }

    public function test_fully_consumed_historical_balance_can_be_hidden(): void
    {
        $this->createReportContext();

        $payload = $this->postInvoiceAt(
            '2026-01-15 12:00:00'
        );

        $storeId = (int) $payload['store_id'];

        $income = DB::table(
            self::SCHEMA . '.store_movements'
        )
            ->where('store_id', $storeId)
            ->where('direction', 1)
            ->sole();

        // Синтетическое расходное движение.
        // Проверяем историческую агрегацию и hide_zero,
        // а не механизм проведения расходного документа.
        $expense = (array) $income;

        unset($expense['id']);

        $expense['direction'] = -1;
        $expense['created_at'] = '2026-01-16 12:00:00';
        $expense['updated_at'] = '2026-01-16 12:00:00';

        DB::table(
            self::SCHEMA . '.store_movements'
        )->insert($expense);

        $before = $this->report(
            $storeId,
            '2026-01-15'
        );

        $this->assertSummary($before, 1, 200, 1);

        $hidden = $this->report(
            $storeId,
            '2026-01-16',
            ['hide_zero' => true]
        );

        $this->assertSame([], $hidden['data']);

        $this->assertSummary(
            $hidden,
            0, 0, 0
        );

        $this->assertPagination(
            $hidden,
            1, 25, 0, 1, 0
        );

        $visible = $this->report(
            $storeId,
            '2026-01-16',
            ['hide_zero' => false]
        );

        $this->assertSummary(
            $visible,
            1, 0, 0, 0, 1
        );

        $this->assertPagination(
            $visible,
            1, 25, 1, 1, 1
        );

        $row = $visible['data'][0];

        foreach ([
                     'qty',
                     'fact_qty',
                     'uses_left',
                     'cost_left',
                     'batches_count',
                 ] as $column) {
            $this->assertEquals(
                0,
                $row[$column],
                "Non-zero balance: {$column}"
            );
        }
    }

    public function test_pagination_does_not_change_summary(): void
    {
        $this->createReportContext();

        $first = $this->postInvoiceAt(
            '2026-01-15 10:00:00'
        );

        $storeId = (int) $first['store_id'];

        $this->postInvoiceAt(
            '2026-01-15 11:00:00',
            $storeId
        );

        $this->postInvoiceAt(
            '2026-01-15 12:00:00',
            $storeId
        );

        $all = $this->report($storeId);

        $this->assertSummary($all, 3, 600, 3);

        $firstPage = $this->report(
            $storeId,
            self::DATE,
            ['page' => 1, 'per_page' => 2]
        );

        $secondPage = $this->report(
            $storeId,
            self::DATE,
            ['page' => 2, 'per_page' => 2]
        );

        $this->assertSame(
            $all['summary'],
            $firstPage['summary']
        );

        $this->assertSame(
            $all['summary'],
            $secondPage['summary']
        );

        $this->assertPagination(
            $firstPage,
            1, 2, 3, 2, 2
        );

        $this->assertPagination(
            $secondPage,
            2, 2, 3, 2, 1
        );

        $this->assertSame(
            $all['data'],
            array_merge(
                $firstPage['data'],
                $secondPage['data']
            )
        );
    }

    public function test_page_outside_range_preserves_summary(): void
    {
        $this->createReportContext();

        $payload = $this->postInvoiceAt(
            '2026-01-15 12:00:00'
        );

        $report = $this->report(
            (int) $payload['store_id'],
            self::DATE,
            ['page' => 999]
        );

        $this->assertSame([], $report['data']);

        $this->assertSummary($report, 1, 200, 1);

        $this->assertPagination(
            $report,
            999, 25, 1, 1, 0
        );
    }

    public function test_search_without_results_returns_empty_report(): void
    {
        $this->createReportContext();

        $payload = $this->postInvoiceAt(
            '2026-01-15 12:00:00'
        );

        $report = $this->report(
            (int) $payload['store_id'],
            self::DATE,
            ['search' => 'nonexistent_material_987654321']
        );

        $this->assertSame([], $report['data']);

        $this->assertSummary($report, 0, 0, 0);

        $this->assertPagination(
            $report,
            1, 25, 0, 1, 0
        );
    }

    public function test_empty_warehouse_returns_empty_report(): void
    {
        $this->createReportContext();

        $payload = $this->createInvoicePayload();

        $report = $this->report(
            (int) $payload['store_id']
        );

        $this->assertSame([], $report['data']);

        $this->assertSummary($report, 0, 0, 0);

        $this->assertPagination(
            $report,
            1, 25, 0, 1, 0
        );
    }

    public function test_reports_are_isolated_by_warehouse(): void
    {
        $this->createReportContext();

        $first = $this->postInvoiceAt(
            '2026-01-15 10:00:00'
        );

        $second = $this->postInvoiceAt(
            '2026-01-15 11:00:00'
        );

        $firstStore = (int) $first['store_id'];
        $secondStore = (int) $second['store_id'];

        $this->assertNotSame(
            $firstStore,
            $secondStore
        );

        $this->postInvoiceAt(
            '2026-01-15 12:00:00',
            $secondStore
        );

        $firstReport = $this->report($firstStore);
        $secondReport = $this->report($secondStore);

        $this->assertSummary(
            $firstReport,
            1, 200, 1
        );

        $this->assertSummary(
            $secondReport,
            2, 400, 2
        );

        $this->assertSame(
            [],
            array_values(array_intersect(
                $this->materialIds($firstReport),
                $this->materialIds($secondReport)
            ))
        );

        foreach ($firstReport['data'] as $row) {
            $this->assertSame(
                $firstStore,
                (int) $row['store_id']
            );
        }

        foreach ($secondReport['data'] as $row) {
            $this->assertSame(
                $secondStore,
                (int) $row['store_id']
            );
        }
    }

    public function test_report_is_read_only(): void
    {
        $this->createReportContext();

        $payload = $this->postInvoiceAt(
            '2026-01-15 12:00:00'
        );

        $storeId = (int) $payload['store_id'];

        $before = $this->stockSnapshot();

        $first = $this->report($storeId);

        $this->report($storeId, null);

        $this->report(
            $storeId,
            '2026-01-14'
        );

        $this->report(
            $storeId,
            self::DATE,
            ['hide_zero' => false]
        );

        $this->report(
            $storeId,
            self::DATE,
            ['page' => 999]
        );

        $second = $this->report($storeId);

        $this->assertSame($first, $second);

        $this->assertStockUnchanged($before);
    }

    #[DataProvider('invalidParameters')]
    public function test_invalid_parameters_are_rejected(
        ?string $schema,
        ?int $storeId,
        ?string $date,
        ?int $page,
        ?int $perPage,
        string $expectedError
    ): void {
        $this->expectException(QueryException::class);

        $this->expectExceptionMessage(
            $expectedError
        );

        DB::selectOne(
            '
                SELECT core.get_store_balances_report(
                    CAST(? AS text),
                    CAST(? AS bigint),
                    NULL::bigint,
                    NULL::text,
                    NULL::boolean,
                    true,
                    CAST(? AS integer),
                    CAST(? AS integer),
                    CAST(? AS date)
                ) AS report
            ',
            [
                $schema,
                $storeId,
                $page,
                $perPage,
                $date,
            ]
        );
    }

    public static function invalidParameters(): array
    {
        return [
            'null schema' => [
                null, 2, self::DATE, 1, 25,
                'Invalid clinic schema',
            ],

            'invalid schema' => [
                'public', 2, self::DATE, 1, 25,
                'Invalid clinic schema',
            ],

            'missing schema' => [
                'clinic_999999999',
                2, self::DATE, 1, 25,
                'Clinic schema does not exist',
            ],

            'null store' => [
                self::SCHEMA,
                null, self::DATE, 1, 25,
                'Invalid store ID',
            ],

            'zero store' => [
                self::SCHEMA,
                0, self::DATE, 1, 25,
                'Invalid store ID',
            ],

            'negative store' => [
                self::SCHEMA,
                -1, self::DATE, 1, 25,
                'Invalid store ID',
            ],

            'infinite date' => [
                self::SCHEMA,
                2, 'infinity', 1, 25,
                'Invalid report date',
            ],

            'negative infinite date' => [
                self::SCHEMA,
                2, '-infinity', 1, 25,
                'Invalid report date',
            ],

            'null page' => [
                self::SCHEMA,
                2, self::DATE, null, 25,
                'Invalid pagination parameters',
            ],

            'zero page' => [
                self::SCHEMA,
                2, self::DATE, 0, 25,
                'Invalid pagination parameters',
            ],

            'negative page' => [
                self::SCHEMA,
                2, self::DATE, -1, 25,
                'Invalid pagination parameters',
            ],

            'null per page' => [
                self::SCHEMA,
                2, self::DATE, 1, null,
                'Invalid pagination parameters',
            ],

            'zero per page' => [
                self::SCHEMA,
                2, self::DATE, 1, 0,
                'Invalid pagination parameters',
            ],

            'negative per page' => [
                self::SCHEMA,
                2, self::DATE, 1, -1,
                'Invalid pagination parameters',
            ],

            'per page exceeds limit' => [
                self::SCHEMA,
                2, self::DATE, 1, 101,
                'Invalid pagination parameters',
            ],
        ];
    }
}