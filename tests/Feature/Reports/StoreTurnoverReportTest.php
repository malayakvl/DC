<?php

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use Tests\Support\StoreReportTestCase;

class StoreTurnoverReportTest extends StoreReportTestCase
{
    private const DATE_BEFORE = '2026-01-14';
    private const POSTING_DATE = '2026-01-15';
    private const DATE_AFTER = '2026-01-16';

    protected function setUp(): void
    {
        parent::setUp();

        $this->createReportContext();
    }

    protected function generateTurnoverReport(
        int $storeId,
        array $filters = []
    ): array {
        $result = DB::selectOne(
            '
                SELECT core.get_store_turnover_report(
                    CAST(? AS text),
                    CAST(? AS bigint),
                    CAST(? AS date),
                    CAST(? AS date),
                    CAST(? AS bigint),
                    CAST(? AS text),
                    CAST(? AS boolean),
                    CAST(? AS boolean),
                    CAST(? AS integer),
                    CAST(? AS integer)
                ) AS report
            ',
            [
                'clinic_1',
                $storeId,
                $filters['date_from'] ?? self::POSTING_DATE,
                $filters['date_to'] ?? self::DATE_AFTER,
                $filters['category_id'] ?? null,
                $filters['search'] ?? null,
                isset($filters['is_instrument'])
                    ? (int) $filters['is_instrument']
                    : null,
                (int) ($filters['hide_inactive'] ?? true),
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

    private function createTurnoverFixture(
        int $invoicesCount = 1
    ): int {
        $payload = $this->createPostedInvoice();

        $storeId = (int) $payload['store_id'];

        for ($i = 1; $i < $invoicesCount; $i++) {
            $this->createPostedInvoice($storeId);
        }

        DB::table('clinic_1.store_movements')
            ->where('store_id', $storeId)
            ->update([
                'created_at' => self::POSTING_DATE . ' 12:00:00',
            ]);

        return $storeId;
    }

    private function assertTurnoverIdentity(
        array $row
    ): void {
        foreach (['qty', 'fact_qty', 'uses', 'cost'] as $metric) {
            $expected =
                $row['opening_' . $metric]
                + $row['income_' . $metric]
                - $row['outcome_' . $metric];

            $this->assertEqualsWithDelta(
                $expected,
                $row['closing_' . $metric],
                0.000001,
                'Invalid turnover identity: ' . $metric
            );
        }
    }

    private function assertEmptyReport(
        array $report
    ): void {
        $this->assertSame([], $report['data']);

        foreach ([
                     'materials_count',
                     'instruments_count',
                     'consumables_count',
                     'materials_with_movements_count',
                     'materials_without_movements_count',
                     'opening_balance_count',
                     'closing_balance_count',
                     'opening_cost',
                     'income_cost',
                     'outcome_cost',
                     'closing_cost',
                 ] as $key) {
            $this->assertEquals(
                0,
                $report['summary'][$key],
                $key
            );
        }

        $this->assertEquals(
            0,
            $report['pagination']['total']
        );

        $this->assertEquals(
            1,
            $report['pagination']['last_page']
        );
    }

    /**
     * Synthetic movement for SQL report testing only.
     *
     * Real act posting is tested separately
     * in integration tests.
     */
    private function addOutcomeMovement(
        int $storeId,
        string $date = self::DATE_AFTER,
        bool $full = false
    ): void {
        $income = DB::table('clinic_1.store_movements')
            ->where('store_id', $storeId)
            ->where('direction', 1)
            ->first();

        $this->assertNotNull($income);

        $movement = (array) $income;

        unset($movement['id']);

        $movement['direction'] = -1;
        $movement['document_type'] = 'act';

        $movement['qty'] = $full ? 2 : 0.5;
        $movement['fact_qty'] = $full ? 20 : 5;
        $movement['uses_qty'] = 0;
        $movement['cost_amount'] = $full ? 200 : 50;

        $movement['created_at'] = $date . ' 15:00:00';
        $movement['updated_at'] = $date . ' 15:00:00';

        DB::table('clinic_1.store_movements')
            ->insert($movement);
    }

    // --------------------------------------------------
    // Posted and draft invoices
    // --------------------------------------------------

    public function test_posted_invoice_creates_turnover(): void
    {
        $storeId = $this->createTurnoverFixture();

        $report = $this->generateTurnoverReport($storeId);

        $this->assertCount(1, $report['data']);

        $row = $report['data'][0];

        $this->assertEquals($storeId, $row['store_id']);

        $this->assertEquals(0, $row['opening_qty']);
        $this->assertEquals(2, $row['income_qty']);
        $this->assertEquals(0, $row['outcome_qty']);
        $this->assertEquals(2, $row['closing_qty']);

        $this->assertEquals(0, $row['opening_fact_qty']);
        $this->assertEquals(20, $row['income_fact_qty']);
        $this->assertEquals(0, $row['outcome_fact_qty']);
        $this->assertEquals(20, $row['closing_fact_qty']);

        $this->assertEquals(0, $row['opening_cost']);
        $this->assertEquals(200, $row['income_cost']);
        $this->assertEquals(0, $row['outcome_cost']);
        $this->assertEquals(200, $row['closing_cost']);

        $this->assertTrue($row['has_movements']);
        $this->assertFalse($row['has_opening_balance']);
        $this->assertTrue($row['has_closing_balance']);

        $this->assertTurnoverIdentity($row);
    }

    public function test_posted_invoice_report_summary(): void
    {
        $storeId = $this->createTurnoverFixture();

        $report = $this->generateTurnoverReport($storeId);

        $summary = $report['summary'];

        $this->assertEquals(1, $summary['materials_count']);

        $this->assertEquals(
            1,
            $summary['materials_with_movements_count']
        );

        $this->assertEquals(
            0,
            $summary['materials_without_movements_count']
        );

        $this->assertEquals(0, $summary['opening_balance_count']);
        $this->assertEquals(1, $summary['closing_balance_count']);

        $this->assertEquals(0, $summary['opening_cost']);
        $this->assertEquals(200, $summary['income_cost']);
        $this->assertEquals(0, $summary['outcome_cost']);
        $this->assertEquals(200, $summary['closing_cost']);

        $this->assertEquals(
            $summary['materials_count'],
            $summary['instruments_count']
            + $summary['consumables_count']
        );

        $this->assertEquals(1, $report['pagination']['total']);
        $this->assertEquals(1, $report['pagination']['current_page']);
        $this->assertEquals(1, $report['pagination']['last_page']);
        $this->assertEquals(25, $report['pagination']['per_page']);
    }

    public function test_draft_invoice_does_not_create_turnover(): void
    {
        $payload = $this->createInvoicePayload();

        $payload['status'] = 'draft';

        $invoice = $this->saveInvoice($payload);

        $this->assertSame('draft', $invoice->status);

        $report = $this->generateTurnoverReport(
            $payload['store_id']
        );

        $this->assertEmptyReport($report);
    }

    public function test_empty_store_returns_empty_report(): void
    {
        $payload = $this->createInvoicePayload();

        $report = $this->generateTurnoverReport(
            $payload['store_id']
        );

        $this->assertEmptyReport($report);
    }

    // --------------------------------------------------
    // Historical periods
    // --------------------------------------------------

    public function test_report_before_first_movement_is_empty(): void
    {
        $storeId = $this->createTurnoverFixture();

        $report = $this->generateTurnoverReport(
            $storeId,
            [
                'date_from' => self::DATE_BEFORE,
                'date_to' => self::DATE_BEFORE,
            ]
        );

        $this->assertEmptyReport($report);
    }

    public function test_report_includes_posting_date(): void
    {
        $storeId = $this->createTurnoverFixture();

        $report = $this->generateTurnoverReport(
            $storeId,
            [
                'date_from' => self::POSTING_DATE,
                'date_to' => self::POSTING_DATE,
            ]
        );

        $this->assertCount(1, $report['data']);

        $this->assertEquals(
            200,
            $report['summary']['income_cost']
        );

        $this->assertEquals(
            200,
            $report['summary']['closing_cost']
        );
    }

    public function test_period_without_movements_preserves_balance(): void
    {
        $storeId = $this->createTurnoverFixture();

        $report = $this->generateTurnoverReport(
            $storeId,
            [
                'date_from' => self::DATE_AFTER,
                'date_to' => self::DATE_AFTER,
            ]
        );

        $this->assertCount(1, $report['data']);

        $row = $report['data'][0];

        $this->assertEquals(2, $row['opening_qty']);
        $this->assertEquals(2, $row['closing_qty']);

        $this->assertEquals(20, $row['opening_fact_qty']);
        $this->assertEquals(20, $row['closing_fact_qty']);

        $this->assertEquals(200, $row['opening_cost']);
        $this->assertEquals(200, $row['closing_cost']);

        $this->assertEquals(0, $row['income_cost']);
        $this->assertEquals(0, $row['outcome_cost']);

        $this->assertFalse($row['has_movements']);
        $this->assertTrue($row['has_opening_balance']);
        $this->assertTrue($row['has_closing_balance']);

        $this->assertEquals(
            1,
            $report['summary']['materials_without_movements_count']
        );

        $this->assertTurnoverIdentity($row);
    }

    public function test_period_is_returned_in_response(): void
    {
        $storeId = $this->createTurnoverFixture();

        $report = $this->generateTurnoverReport(
            $storeId,
            [
                'date_from' => self::DATE_BEFORE,
                'date_to' => self::DATE_AFTER,
            ]
        );

        $this->assertSame(
            self::DATE_BEFORE,
            $report['period']['date_from']
        );

        $this->assertSame(
            self::DATE_AFTER,
            $report['period']['date_to']
        );
    }

    public function test_period_start_midnight_is_included(): void
    {
        $storeId = $this->createTurnoverFixture();

        DB::table('clinic_1.store_movements')
            ->where('store_id', $storeId)
            ->update([
                'created_at' => self::POSTING_DATE . ' 00:00:00',
            ]);

        $report = $this->generateTurnoverReport($storeId);

        $this->assertEquals(0, $report['summary']['opening_cost']);
        $this->assertEquals(200, $report['summary']['income_cost']);
        $this->assertEquals(200, $report['summary']['closing_cost']);
    }

    public function test_period_end_includes_last_microsecond(): void
    {
        $storeId = $this->createTurnoverFixture();

        DB::table('clinic_1.store_movements')
            ->where('store_id', $storeId)
            ->update([
                'created_at' => self::DATE_AFTER . ' 23:59:59.999999',
            ]);

        $report = $this->generateTurnoverReport($storeId);

        $this->assertEquals(200, $report['summary']['income_cost']);
        $this->assertEquals(200, $report['summary']['closing_cost']);
    }

    public function test_next_day_midnight_is_excluded(): void
    {
        $storeId = $this->createTurnoverFixture();

        DB::table('clinic_1.store_movements')
            ->where('store_id', $storeId)
            ->update([
                'created_at' => '2026-01-17 00:00:00',
            ]);

        $report = $this->generateTurnoverReport($storeId);

        $this->assertEmptyReport($report);
    }

    // --------------------------------------------------
    // Outcome and inactive materials
    // --------------------------------------------------

    public function test_partial_outcome_reduces_closing_balance(): void
    {
        $storeId = $this->createTurnoverFixture();

        $this->addOutcomeMovement($storeId);

        $report = $this->generateTurnoverReport($storeId);

        $this->assertCount(1, $report['data']);

        $row = $report['data'][0];

        $this->assertEquals(2, $row['income_qty']);
        $this->assertEquals(0.5, $row['outcome_qty']);
        $this->assertEquals(1.5, $row['closing_qty']);

        $this->assertEquals(20, $row['income_fact_qty']);
        $this->assertEquals(5, $row['outcome_fact_qty']);
        $this->assertEquals(15, $row['closing_fact_qty']);

        $this->assertEquals(200, $row['income_cost']);
        $this->assertEquals(50, $row['outcome_cost']);
        $this->assertEquals(150, $row['closing_cost']);

        $this->assertTrue($row['has_movements']);
        $this->assertTrue($row['has_closing_balance']);

        $this->assertTurnoverIdentity($row);
    }

    public function test_outcome_period_uses_opening_balance(): void
    {
        $storeId = $this->createTurnoverFixture();

        $this->addOutcomeMovement($storeId);

        $report = $this->generateTurnoverReport(
            $storeId,
            [
                'date_from' => self::DATE_AFTER,
                'date_to' => self::DATE_AFTER,
            ]
        );

        $this->assertCount(1, $report['data']);

        $row = $report['data'][0];

        $this->assertEquals(200, $row['opening_cost']);
        $this->assertEquals(0, $row['income_cost']);
        $this->assertEquals(50, $row['outcome_cost']);
        $this->assertEquals(150, $row['closing_cost']);

        $this->assertTrue($row['has_opening_balance']);
        $this->assertTrue($row['has_movements']);
        $this->assertTrue($row['has_closing_balance']);

        $this->assertTurnoverIdentity($row);
    }

    public function test_fully_consumed_material_with_movements_is_visible(): void
    {
        $storeId = $this->createTurnoverFixture();

        $this->addOutcomeMovement(
            $storeId,
            self::DATE_AFTER,
            true
        );

        $report = $this->generateTurnoverReport($storeId);

        $this->assertCount(1, $report['data']);

        $row = $report['data'][0];

        $this->assertEquals(0, $row['opening_cost']);
        $this->assertEquals(200, $row['income_cost']);
        $this->assertEquals(200, $row['outcome_cost']);
        $this->assertEquals(0, $row['closing_cost']);

        $this->assertEquals(0, $row['closing_qty']);
        $this->assertEquals(0, $row['closing_fact_qty']);

        $this->assertTrue($row['has_movements']);
        $this->assertFalse($row['has_opening_balance']);
        $this->assertFalse($row['has_closing_balance']);

        $this->assertTurnoverIdentity($row);
    }

    public function test_inactive_material_is_hidden_by_default(): void
    {
        $storeId = $this->createTurnoverFixture();

        $this->addOutcomeMovement(
            $storeId,
            self::DATE_AFTER,
            true
        );

        $report = $this->generateTurnoverReport(
            $storeId,
            [
                'date_from' => '2026-01-17',
                'date_to' => '2026-01-17',
            ]
        );

        $this->assertEmptyReport($report);
    }

    public function test_inactive_material_can_be_included(): void
    {
        $storeId = $this->createTurnoverFixture();

        $this->addOutcomeMovement(
            $storeId,
            self::DATE_AFTER,
            true
        );

        $report = $this->generateTurnoverReport(
            $storeId,
            [
                'date_from' => '2026-01-17',
                'date_to' => '2026-01-17',
                'hide_inactive' => false,
            ]
        );

        $this->assertCount(1, $report['data']);

        $row = $report['data'][0];

        $this->assertFalse($row['has_movements']);
        $this->assertFalse($row['has_opening_balance']);
        $this->assertFalse($row['has_closing_balance']);

        foreach (['qty', 'fact_qty', 'uses', 'cost'] as $metric) {
            foreach ([
                         'opening',
                         'income',
                         'outcome',
                         'closing',
                     ] as $operation) {
                $this->assertEquals(
                    0,
                    $row[$operation . '_' . $metric]
                );
            }
        }

        $this->assertEquals(1, $report['summary']['materials_count']);
        $this->assertEquals(0, $report['summary']['closing_cost']);

        $this->assertEquals(
            1,
            $report['summary']['materials_without_movements_count']
        );
    }

    public function test_future_outcome_does_not_change_previous_report(): void
    {
        $storeId = $this->createTurnoverFixture();

        $filters = [
            'date_from' => self::POSTING_DATE,
            'date_to' => self::POSTING_DATE,
        ];

        $before = $this->generateTurnoverReport(
            $storeId,
            $filters
        );

        $this->addOutcomeMovement($storeId);

        $after = $this->generateTurnoverReport(
            $storeId,
            $filters
        );

        $this->assertSame($before, $after);
    }

    // --------------------------------------------------
    // Filters
    // --------------------------------------------------

    public function test_search_is_case_insensitive_and_trimmed(): void
    {
        $storeId = $this->createTurnoverFixture();

        $report = $this->generateTurnoverReport($storeId);

        $name = $report['data'][0]['material_name'];

        $filtered = $this->generateTurnoverReport(
            $storeId,
            [
                'search' => '  ' . mb_strtoupper($name) . '  ',
            ]
        );

        $this->assertSame($report, $filtered);
    }

    public function test_search_without_matches_returns_empty_report(): void
    {
        $storeId = $this->createTurnoverFixture();

        $report = $this->generateTurnoverReport(
            $storeId,
            ['search' => 'nonexistent_material_xyz_987654']
        );

        $this->assertEmptyReport($report);
    }

    public function test_search_treats_wildcards_as_literal_characters(): void
    {
        $storeId = $this->createTurnoverFixture();

        $full = $this->generateTurnoverReport($storeId);

        foreach (['%', '_'] as $character) {
            $expected = array_values(array_filter(
                $full['data'],
                fn (array $row) => str_contains(
                    $row['material_name'],
                    $character
                )
            ));

            $filtered = $this->generateTurnoverReport(
                $storeId,
                ['search' => $character]
            );

            $this->assertSame(
                $expected,
                $filtered['data']
            );

            $this->assertEquals(
                count($expected),
                $filtered['summary']['materials_count']
            );
        }
    }

    public function test_filter_by_category(): void
    {
        $storeId = $this->createTurnoverFixture();

        $report = $this->generateTurnoverReport($storeId);

        $categoryId = $report['data'][0]['category_id'];

        $this->assertNotNull($categoryId);

        $matching = $this->generateTurnoverReport(
            $storeId,
            ['category_id' => $categoryId]
        );

        $this->assertSame($report, $matching);

        $empty = $this->generateTurnoverReport(
            $storeId,
            ['category_id' => PHP_INT_MAX]
        );

        $this->assertEmptyReport($empty);
    }

    public function test_filter_by_material_type(): void
    {
        $storeId = $this->createTurnoverFixture();

        $report = $this->generateTurnoverReport($storeId);

        $isInstrument = $report['data'][0]['is_instrument'];

        $this->assertIsBool($isInstrument);

        $matching = $this->generateTurnoverReport(
            $storeId,
            ['is_instrument' => $isInstrument]
        );

        $this->assertSame($report, $matching);

        $opposite = $this->generateTurnoverReport(
            $storeId,
            ['is_instrument' => !$isInstrument]
        );

        $this->assertEmptyReport($opposite);
    }

    public function test_combined_filters(): void
    {
        $storeId = $this->createTurnoverFixture();

        $report = $this->generateTurnoverReport($storeId);

        $row = $report['data'][0];

        $filters = [
            'category_id' => $row['category_id'],
            'search' => $row['material_name'],
            'is_instrument' => $row['is_instrument'],
            'hide_inactive' => true,
        ];

        $matching = $this->generateTurnoverReport(
            $storeId,
            $filters
        );

        $this->assertSame($report, $matching);

        $filters['category_id'] = PHP_INT_MAX;

        $empty = $this->generateTurnoverReport(
            $storeId,
            $filters
        );

        $this->assertEmptyReport($empty);
    }

    // --------------------------------------------------
    // Aggregation and pagination
    // --------------------------------------------------

    public function test_multiple_receipts_are_included_in_summary(): void
    {
        $storeId = $this->createTurnoverFixture(3);

        $report = $this->generateTurnoverReport(
            $storeId,
            ['per_page' => 100]
        );

        $this->assertEquals(
            600,
            $report['summary']['income_cost']
        );

        $this->assertEquals(
            600,
            $report['summary']['closing_cost']
        );

        $this->assertEquals(
            6,
            array_sum(array_column(
                $report['data'],
                'income_qty'
            ))
        );

        $this->assertEquals(
            60,
            array_sum(array_column(
                $report['data'],
                'income_fact_qty'
            ))
        );

        $materialIds = array_column(
            $report['data'],
            'material_id'
        );

        $this->assertCount(
            count($materialIds),
            array_unique($materialIds)
        );

        foreach ($report['data'] as $row) {
            $this->assertTurnoverIdentity($row);
        }
    }

    public function test_pagination_does_not_duplicate_or_skip_materials(): void
    {
        $storeId = $this->createTurnoverFixture(5);

        $full = $this->generateTurnoverReport(
            $storeId,
            ['per_page' => 100]
        );

        $total = count($full['data']);

        $this->assertGreaterThan(1, $total);

        $expectedIds = array_column(
            $full['data'],
            'material_id'
        );

        $actualIds = [];

        $lastPage = (int) ceil($total / 2);

        for ($page = 1; $page <= $lastPage + 1; $page++) {
            $report = $this->generateTurnoverReport(
                $storeId,
                [
                    'page' => $page,
                    'per_page' => 2,
                ]
            );

            $this->assertEquals(
                $page,
                $report['pagination']['current_page']
            );

            $this->assertEquals(
                $total,
                $report['pagination']['total']
            );

            $this->assertEquals(
                $lastPage,
                $report['pagination']['last_page']
            );

            $this->assertCount(
                max(0, min(2, $total - (($page - 1) * 2))),
                $report['data']
            );

            $this->assertSame(
                $full['summary'],
                $report['summary']
            );

            $actualIds = array_merge(
                $actualIds,
                array_column(
                    $report['data'],
                    'material_id'
                )
            );
        }

        $this->assertSame($expectedIds, $actualIds);

        $this->assertCount(
            $total,
            array_unique($actualIds)
        );
    }

    public function test_summary_is_independent_of_pagination(): void
    {
        $storeId = $this->createTurnoverFixture(5);

        $full = $this->generateTurnoverReport(
            $storeId,
            ['per_page' => 100]
        );

        $this->assertEquals(
            1000,
            $full['summary']['closing_cost']
        );

        foreach ([
                     [1, 1],
                     [2, 1],
                     [1, 2],
                     [2, 2],
                     [999, 25],
                 ] as [$page, $perPage]) {
            $report = $this->generateTurnoverReport(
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
        }
    }

    public function test_page_outside_range_preserves_summary(): void
    {
        $storeId = $this->createTurnoverFixture();

        $full = $this->generateTurnoverReport($storeId);

        $report = $this->generateTurnoverReport(
            $storeId,
            ['page' => 999]
        );

        $this->assertSame([], $report['data']);

        $this->assertSame(
            $full['summary'],
            $report['summary']
        );

        $this->assertEquals(
            999,
            $report['pagination']['current_page']
        );

        $this->assertEquals(1, $report['pagination']['total']);
        $this->assertEquals(1, $report['pagination']['last_page']);
    }

    // --------------------------------------------------
    // Store isolation and read-only behavior
    // --------------------------------------------------

    public function test_turnover_is_isolated_between_stores(): void
    {
        $firstStoreId = $this->createTurnoverFixture();

        $secondStoreId = $this->createTurnoverFixture(2);

        $this->assertNotEquals(
            $firstStoreId,
            $secondStoreId
        );

        $first = $this->generateTurnoverReport(
            $firstStoreId
        );

        $second = $this->generateTurnoverReport(
            $secondStoreId
        );

        $this->assertEquals(
            200,
            $first['summary']['closing_cost']
        );

        $this->assertEquals(
            400,
            $second['summary']['closing_cost']
        );

        foreach ($first['data'] as $row) {
            $this->assertEquals(
                $firstStoreId,
                $row['store_id']
            );
        }

        foreach ($second['data'] as $row) {
            $this->assertEquals(
                $secondStoreId,
                $row['store_id']
            );
        }
    }

    public function test_report_does_not_modify_stock(): void
    {
        $storeId = $this->createTurnoverFixture();

        $before = $this->stockSnapshot();

        $this->generateTurnoverReport($storeId);

        $this->generateTurnoverReport(
            $storeId,
            [
                'hide_inactive' => false,
                'page' => 2,
                'per_page' => 1,
            ]
        );

        $this->generateTurnoverReport(
            $storeId,
            [
                'date_from' => self::DATE_BEFORE,
                'date_to' => self::DATE_BEFORE,
            ]
        );

        $after = $this->stockSnapshot();

        $this->assertSame($before, $after);
    }
}