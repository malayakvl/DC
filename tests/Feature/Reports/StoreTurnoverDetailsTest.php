<?php

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use Tests\Support\StoreReportTestCase;
use Illuminate\Database\QueryException;

class StoreTurnoverDetailsTest extends StoreReportTestCase
{
    private const DATE_BEFORE = '2026-01-14';
    private const POSTING_DATE = '2026-01-15';
    private const DATE_AFTER = '2026-01-16';

    protected function setUp(): void
    {
        parent::setUp();

        $this->createReportContext();
    }

    private function generateDetails(
        int $storeId,
        int $materialId,
        array $filters = []
    ): array {
        $result = DB::selectOne(
            '
                SELECT core.get_store_turnover_details_report(
                    CAST(? AS text),
                    CAST(? AS bigint),
                    CAST(? AS bigint),
                    CAST(? AS date),
                    CAST(? AS date),
                    CAST(? AS integer),
                    CAST(? AS integer)
                ) AS report
            ',
            [
                'clinic_1',
                $storeId,
                $materialId,
                $filters['date_from'] ?? self::POSTING_DATE,
                $filters['date_to'] ?? self::DATE_AFTER,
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

    private function createDetailsFixture(): array
    {
        $payload = $this->createPostedInvoice();

        $storeId = (int) $payload['store_id'];

        DB::table('clinic_1.store_movements')
            ->where('store_id', $storeId)
            ->update([
                'created_at' => self::POSTING_DATE . ' 12:00:00',
            ]);

        $income = DB::table('clinic_1.store_movements')
            ->where('store_id', $storeId)
            ->where('direction', 1)
            ->first();

        $this->assertNotNull($income);

        return [
            'store_id' => $storeId,
            'material_id' => (int) $income->material_id,
            'batch_id' => (int) $income->batch_id,
            'income' => (array) $income,
        ];
    }

    /**
     * Synthetic movements for SQL testing only.
     * Real document posting is covered by integration tests.
     */
    private function addMovement(
        array $fixture,
        array $attributes = []
    ): int {
        $movement = $fixture['income'];

        unset($movement['id']);

        $movement = array_replace(
            $movement,
            [
                'direction' => -1,
                'document_type' => 'act',
                'qty' => 0.5,
                'fact_qty' => 5,
                'uses_qty' => 0,
                'cost_amount' => 50,
                'created_at' => self::DATE_AFTER . ' 12:00:00',
                'updated_at' => self::DATE_AFTER . ' 12:00:00',
            ],
            $attributes
        );

        return (int) DB::table('clinic_1.store_movements')
            ->insertGetId($movement);
    }

    private function createMultipleMovements(): array
    {
        $fixture = $this->createDetailsFixture();

        $firstOutcomeId = $this->addMovement(
            $fixture,
            [
                'created_at' => self::DATE_AFTER . ' 10:00:00',
            ]
        );

        $secondOutcomeId = $this->addMovement(
            $fixture,
            [
                'created_at' => self::DATE_AFTER . ' 11:00:00',
            ]
        );

        $thirdOutcomeId = $this->addMovement(
            $fixture,
            [
                'created_at' => self::DATE_AFTER . ' 12:00:00',
            ]
        );

        $fixture['movement_ids'] = [
            (int) $fixture['income']['id'],
            $firstOutcomeId,
            $secondOutcomeId,
            $thirdOutcomeId,
        ];

        return $fixture;
    }

    private function assertRunningBalance(
        array $row,
        float $qty,
        float $factQty,
        float $uses,
        float $cost
    ): void {
        $this->assertEqualsWithDelta(
            $qty,
            $row['running_qty'],
            0.000001
        );

        $this->assertEqualsWithDelta(
            $factQty,
            $row['running_fact_qty'],
            0.000001
        );

        $this->assertEqualsWithDelta(
            $uses,
            $row['running_uses'],
            0.000001
        );

        $this->assertEqualsWithDelta(
            $cost,
            $row['running_cost'],
            0.000001
        );
    }

    private function assertEmptyDetails(
        array $report
    ): void {
        $this->assertSame([], $report['data']);

        foreach ([
                     'movements_count',
                     'income_movements_count',
                     'outcome_movements_count',
                     'income_cost',
                     'outcome_cost',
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

    // --------------------------------------------------
    // Income and document metadata
    // --------------------------------------------------

    public function test_posted_invoice_creates_detail_row(): void
    {
        $fixture = $this->createDetailsFixture();

        $report = $this->generateDetails(
            $fixture['store_id'],
            $fixture['material_id']
        );

        $this->assertCount(1, $report['data']);

        $row = $report['data'][0];

        $this->assertEquals(
            $fixture['store_id'],
            $row['store_id']
        );

        $this->assertEquals(
            $fixture['material_id'],
            $row['material_id']
        );

        $this->assertEquals(
            $fixture['batch_id'],
            $row['batch_id']
        );

        $this->assertEquals(1, $row['direction']);
        $this->assertSame('income', $row['document_type']);

        $this->assertEquals(2, $row['qty']);
        $this->assertEquals(20, $row['fact_qty']);
        $this->assertEquals(0, $row['uses_qty']);
        $this->assertEquals(200, $row['cost_amount']);

        $this->assertRunningBalance(
            $row,
            2,
            20,
            0,
            200
        );
    }

    public function test_detail_preserves_document_metadata(): void
    {
        $fixture = $this->createDetailsFixture();

        $report = $this->generateDetails(
            $fixture['store_id'],
            $fixture['material_id']
        );

        $row = $report['data'][0];

        $income = $fixture['income'];

        $this->assertEquals(
            $income['id'],
            $row['movement_id']
        );

        $this->assertEquals(
            $income['document_id'],
            $row['document_id']
        );

        $this->assertEquals(
            $income['act_item_id'],
            $row['act_item_id']
        );

        $this->assertEquals(
            $income['price_per_unit'],
            $row['price_per_unit']
        );

        $this->assertEquals(
            $income['batch_id'],
            $row['batch_id']
        );

        $this->assertSame(
            '2026-01-15T12:00:00',
            $row['movement_date']
        );
    }

    public function test_response_contains_context_and_period(): void
    {
        $fixture = $this->createDetailsFixture();

        $report = $this->generateDetails(
            $fixture['store_id'],
            $fixture['material_id']
        );

        $this->assertEquals(
            $fixture['store_id'],
            $report['store_id']
        );

        $this->assertEquals(
            $fixture['material_id'],
            $report['material_id']
        );

        $this->assertSame(
            self::POSTING_DATE,
            $report['period']['date_from']
        );

        $this->assertSame(
            self::DATE_AFTER,
            $report['period']['date_to']
        );
    }

    public function test_income_summary(): void
    {
        $fixture = $this->createDetailsFixture();

        $report = $this->generateDetails(
            $fixture['store_id'],
            $fixture['material_id']
        );

        $summary = $report['summary'];

        $this->assertEquals(1, $summary['movements_count']);
        $this->assertEquals(1, $summary['income_movements_count']);
        $this->assertEquals(0, $summary['outcome_movements_count']);

        $this->assertEquals(200, $summary['income_cost']);
        $this->assertEquals(0, $summary['outcome_cost']);

        $this->assertEquals(1, $report['pagination']['total']);
        $this->assertEquals(1, $report['pagination']['current_page']);
        $this->assertEquals(1, $report['pagination']['last_page']);
        $this->assertEquals(25, $report['pagination']['per_page']);
    }

    // --------------------------------------------------
    // Running balances
    // --------------------------------------------------

    public function test_outcome_reduces_running_balance(): void
    {
        $fixture = $this->createDetailsFixture();

        $movementId = $this->addMovement($fixture);

        $report = $this->generateDetails(
            $fixture['store_id'],
            $fixture['material_id']
        );

        $this->assertCount(2, $report['data']);

        [$income, $outcome] = $report['data'];

        $this->assertRunningBalance(
            $income,
            2,
            20,
            0,
            200
        );

        $this->assertEquals(
            $movementId,
            $outcome['movement_id']
        );

        $this->assertEquals(-1, $outcome['direction']);
        $this->assertSame('act', $outcome['document_type']);

        // Movement quantities remain unsigned.
        $this->assertEquals(0.5, $outcome['qty']);
        $this->assertEquals(5, $outcome['fact_qty']);
        $this->assertEquals(50, $outcome['cost_amount']);

        $this->assertRunningBalance(
            $outcome,
            1.5,
            15,
            0,
            150
        );
    }

    public function test_multiple_movements_accumulate_balance(): void
    {
        $fixture = $this->createMultipleMovements();

        $report = $this->generateDetails(
            $fixture['store_id'],
            $fixture['material_id']
        );

        $this->assertCount(4, $report['data']);

        $expected = [
            [2, 20, 0, 200],
            [1.5, 15, 0, 150],
            [1, 10, 0, 100],
            [0.5, 5, 0, 50],
        ];

        foreach ($expected as $index => $balance) {
            $this->assertRunningBalance(
                $report['data'][$index],
                ...$balance
            );
        }

        $this->assertEquals(
            $fixture['movement_ids'],
            array_column(
                $report['data'],
                'movement_id'
            )
        );

        $this->assertEquals(
            200,
            $report['summary']['income_cost']
        );

        $this->assertEquals(
            150,
            $report['summary']['outcome_cost']
        );
    }

    public function test_opening_balance_is_included_in_running_balance(): void
    {
        $fixture = $this->createMultipleMovements();

        $report = $this->generateDetails(
            $fixture['store_id'],
            $fixture['material_id'],
            [
                'date_from' => self::DATE_AFTER,
                'date_to' => self::DATE_AFTER,
            ]
        );

        $this->assertCount(3, $report['data']);

        $expected = [
            [1.5, 15, 0, 150],
            [1, 10, 0, 100],
            [0.5, 5, 0, 50],
        ];

        foreach ($expected as $index => $balance) {
            $this->assertRunningBalance(
                $report['data'][$index],
                ...$balance
            );
        }

        $this->assertEquals(
            0,
            $report['summary']['income_cost']
        );

        $this->assertEquals(
            150,
            $report['summary']['outcome_cost']
        );

        $this->assertEquals(
            3,
            $report['summary']['movements_count']
        );
    }

    public function test_full_consumption_produces_zero_running_balance(): void
    {
        $fixture = $this->createDetailsFixture();

        $this->addMovement(
            $fixture,
            [
                'qty' => 2,
                'fact_qty' => 20,
                'cost_amount' => 200,
            ]
        );

        $report = $this->generateDetails(
            $fixture['store_id'],
            $fixture['material_id']
        );

        $this->assertCount(2, $report['data']);

        $this->assertRunningBalance(
            $report['data'][1],
            0,
            0,
            0,
            0
        );

        $this->assertEquals(
            200,
            $report['summary']['income_cost']
        );

        $this->assertEquals(
            200,
            $report['summary']['outcome_cost']
        );
    }

    public function test_negative_running_balance_is_not_hidden(): void
    {
        $fixture = $this->createDetailsFixture();

        // Intentionally inconsistent ledger for SQL testing.
        $this->addMovement(
            $fixture,
            [
                'qty' => 3,
                'fact_qty' => 30,
                'cost_amount' => 300,
            ]
        );

        $report = $this->generateDetails(
            $fixture['store_id'],
            $fixture['material_id']
        );

        $this->assertCount(2, $report['data']);

        $this->assertRunningBalance(
            $report['data'][1],
            -1,
            -10,
            0,
            -100
        );
    }

    // --------------------------------------------------
    // Resource and cost independence
    // --------------------------------------------------

    public function test_resource_consumption_does_not_reduce_quantity(): void
    {
        $fixture = $this->createDetailsFixture();

        // Synthetic instrument ledger.
        DB::table('clinic_1.store_movements')
            ->where('id', $fixture['income']['id'])
            ->update([
                'qty' => 1,
                'fact_qty' => 1,
                'uses_qty' => 20,
                'cost_amount' => 200,
            ]);

        $this->addMovement(
            $fixture,
            [
                'qty' => 0,
                'fact_qty' => 0,
                'uses_qty' => 2,
                'cost_amount' => 20,
            ]
        );

        $report = $this->generateDetails(
            $fixture['store_id'],
            $fixture['material_id']
        );

        $this->assertCount(2, $report['data']);

        $this->assertRunningBalance(
            $report['data'][0],
            1,
            1,
            20,
            200
        );

        $this->assertRunningBalance(
            $report['data'][1],
            1,
            1,
            18,
            180
        );
    }

    public function test_resource_opening_balance_is_preserved(): void
    {
        $fixture = $this->createDetailsFixture();

        DB::table('clinic_1.store_movements')
            ->where('id', $fixture['income']['id'])
            ->update([
                'qty' => 1,
                'fact_qty' => 1,
                'uses_qty' => 20,
                'cost_amount' => 200,
            ]);

        $this->addMovement(
            $fixture,
            [
                'qty' => 0,
                'fact_qty' => 0,
                'uses_qty' => 5,
                'cost_amount' => 50,
            ]
        );

        $report = $this->generateDetails(
            $fixture['store_id'],
            $fixture['material_id'],
            [
                'date_from' => self::DATE_AFTER,
                'date_to' => self::DATE_AFTER,
            ]
        );

        $this->assertCount(1, $report['data']);

        $this->assertRunningBalance(
            $report['data'][0],
            1,
            1,
            15,
            150
        );
    }

    public function test_cost_only_movement_is_rejected(): void
    {
        $fixture = $this->createDetailsFixture();

        $this->expectException(QueryException::class);

        $this->expectExceptionMessage(
            'store_movements_quantity_check'
        );

        $this->addMovement(
            $fixture,
            [
                'qty' => 0,
                'fact_qty' => 0,
                'uses_qty' => 0,
                'cost_amount' => 25,
            ]
        );
    }

    public function test_zero_value_movement_is_rejected(): void
    {
        $fixture = $this->createDetailsFixture();

        $this->expectException(QueryException::class);

        $this->expectExceptionMessage(
            'store_movements_quantity_check'
        );

        $this->addMovement(
            $fixture,
            [
                'qty' => 0,
                'fact_qty' => 0,
                'uses_qty' => 0,
                'cost_amount' => 0,
            ]
        );
    }

//    public function test_cost_only_movement_is_included(): void
//    {
//        $fixture = $this->createDetailsFixture();
//
//        $this->addMovement(
//            $fixture,
//            [
//                'qty' => 0,
//                'fact_qty' => 0,
//                'uses_qty' => 0,
//                'cost_amount' => 25,
//            ]
//        );
//
//        $report = $this->generateDetails(
//            $fixture['store_id'],
//            $fixture['material_id']
//        );
//
//        $this->assertCount(2, $report['data']);
//
//        $this->assertRunningBalance(
//            $report['data'][1],
//            2,
//            20,
//            0,
//            175
//        );
//
//        $this->assertEquals(
//            25,
//            $report['summary']['outcome_cost']
//        );
//    }

//    public function test_zero_value_movement_is_preserved(): void
//    {
//        $fixture = $this->createDetailsFixture();
//
//        $movementId = $this->addMovement(
//            $fixture,
//            [
//                'qty' => 0,
//                'fact_qty' => 0,
//                'uses_qty' => 0,
//                'cost_amount' => 0,
//            ]
//        );
//
//        $report = $this->generateDetails(
//            $fixture['store_id'],
//            $fixture['material_id']
//        );
//
//        $this->assertCount(2, $report['data']);
//
//        $this->assertEquals(
//            $movementId,
//            $report['data'][1]['movement_id']
//        );
//
//        $this->assertRunningBalance(
//            $report['data'][1],
//            2,
//            20,
//            0,
//            200
//        );
//
//        $this->assertEquals(
//            2,
//            $report['summary']['movements_count']
//        );
//
//        $this->assertEquals(
//            1,
//            $report['summary']['outcome_movements_count']
//        );
//
//        $this->assertEquals(
//            0,
//            $report['summary']['outcome_cost']
//        );
//    }

    // --------------------------------------------------
    // Date boundaries
    // --------------------------------------------------

    public function test_period_before_first_movement_is_empty(): void
    {
        $fixture = $this->createDetailsFixture();

        $report = $this->generateDetails(
            $fixture['store_id'],
            $fixture['material_id'],
            [
                'date_from' => self::DATE_BEFORE,
                'date_to' => self::DATE_BEFORE,
            ]
        );

        $this->assertEmptyDetails($report);
    }

    public function test_period_with_balance_but_without_movements_is_empty(): void
    {
        $fixture = $this->createDetailsFixture();

        $report = $this->generateDetails(
            $fixture['store_id'],
            $fixture['material_id'],
            [
                'date_from' => self::DATE_AFTER,
                'date_to' => self::DATE_AFTER,
            ]
        );

        $this->assertEmptyDetails($report);
    }

    public function test_period_start_midnight_is_included(): void
    {
        $fixture = $this->createDetailsFixture();

        DB::table('clinic_1.store_movements')
            ->where('id', $fixture['income']['id'])
            ->update([
                'created_at' => self::POSTING_DATE . ' 00:00:00',
            ]);

        $report = $this->generateDetails(
            $fixture['store_id'],
            $fixture['material_id']
        );

        $this->assertCount(1, $report['data']);

        $this->assertRunningBalance(
            $report['data'][0],
            2,
            20,
            0,
            200
        );
    }

    public function test_period_end_last_microsecond_is_included(): void
    {
        $fixture = $this->createDetailsFixture();

        $movementId = $this->addMovement(
            $fixture,
            [
                'created_at' =>
                    self::DATE_AFTER . ' 23:59:59.999999',
            ]
        );

        $report = $this->generateDetails(
            $fixture['store_id'],
            $fixture['material_id']
        );

        $this->assertCount(2, $report['data']);

        $this->assertEquals(
            $movementId,
            $report['data'][1]['movement_id']
        );

        $this->assertRunningBalance(
            $report['data'][1],
            1.5,
            15,
            0,
            150
        );
    }

    public function test_next_day_midnight_is_excluded(): void
    {
        $fixture = $this->createDetailsFixture();

        $before = $this->generateDetails(
            $fixture['store_id'],
            $fixture['material_id']
        );

        $this->addMovement(
            $fixture,
            [
                'created_at' => '2026-01-17 00:00:00',
            ]
        );

        $after = $this->generateDetails(
            $fixture['store_id'],
            $fixture['material_id']
        );

        $this->assertSame($before, $after);
    }

    // --------------------------------------------------
    // Deterministic movement ordering
    // --------------------------------------------------

    public function test_movements_are_ordered_by_date_before_id(): void
    {
        $fixture = $this->createDetailsFixture();

        $laterId = $this->addMovement(
            $fixture,
            [
                'created_at' => self::DATE_AFTER . ' 15:00:00',
            ]
        );

        $earlierId = $this->addMovement(
            $fixture,
            [
                'created_at' => self::DATE_AFTER . ' 10:00:00',
            ]
        );

        $this->assertGreaterThan(
            $laterId,
            $earlierId
        );

        $report = $this->generateDetails(
            $fixture['store_id'],
            $fixture['material_id']
        );

        $this->assertEquals(
            [
                $fixture['income']['id'],
                $earlierId,
                $laterId,
            ],
            array_column(
                $report['data'],
                'movement_id'
            )
        );

        $this->assertRunningBalance(
            $report['data'][1],
            1.5,
            15,
            0,
            150
        );

        $this->assertRunningBalance(
            $report['data'][2],
            1,
            10,
            0,
            100
        );
    }

    public function test_equal_timestamps_are_ordered_by_movement_id(): void
    {
        $fixture = $this->createDetailsFixture();

        $firstId = $this->addMovement(
            $fixture,
            [
                'qty' => 0.25,
                'fact_qty' => 2.5,
                'cost_amount' => 25,
            ]
        );

        $secondId = $this->addMovement($fixture);

        $report = $this->generateDetails(
            $fixture['store_id'],
            $fixture['material_id']
        );

        $this->assertCount(3, $report['data']);

        $this->assertEquals(
            $firstId,
            $report['data'][1]['movement_id']
        );

        $this->assertEquals(
            $secondId,
            $report['data'][2]['movement_id']
        );

        $this->assertSame(
            $report['data'][1]['movement_date'],
            $report['data'][2]['movement_date']
        );

        $this->assertRunningBalance(
            $report['data'][1],
            1.75,
            17.5,
            0,
            175
        );

        $this->assertRunningBalance(
            $report['data'][2],
            1.25,
            12.5,
            0,
            125
        );
    }

    // --------------------------------------------------
    // Pagination
    // --------------------------------------------------

    public function test_running_balance_does_not_reset_on_second_page(): void
    {
        $fixture = $this->createMultipleMovements();

        $report = $this->generateDetails(
            $fixture['store_id'],
            $fixture['material_id'],
            [
                'page' => 2,
                'per_page' => 2,
            ]
        );

        $this->assertCount(2, $report['data']);

        $this->assertRunningBalance(
            $report['data'][0],
            1,
            10,
            0,
            100
        );

        $this->assertRunningBalance(
            $report['data'][1],
            0.5,
            5,
            0,
            50
        );

        $this->assertEquals(4, $report['pagination']['total']);
        $this->assertEquals(2, $report['pagination']['current_page']);
        $this->assertEquals(2, $report['pagination']['last_page']);
        $this->assertEquals(2, $report['pagination']['per_page']);
    }

    public function test_pagination_preserves_opening_balance(): void
    {
        $fixture = $this->createMultipleMovements();

        $report = $this->generateDetails(
            $fixture['store_id'],
            $fixture['material_id'],
            [
                'date_from' => self::DATE_AFTER,
                'date_to' => self::DATE_AFTER,
                'page' => 2,
                'per_page' => 1,
            ]
        );

        $this->assertCount(1, $report['data']);

        $this->assertRunningBalance(
            $report['data'][0],
            1,
            10,
            0,
            100
        );

        $this->assertEquals(
            3,
            $report['pagination']['total']
        );

        $this->assertEquals(
            3,
            $report['pagination']['last_page']
        );
    }

    public function test_pagination_does_not_skip_or_duplicate_movements(): void
    {
        $fixture = $this->createMultipleMovements();

        $full = $this->generateDetails(
            $fixture['store_id'],
            $fixture['material_id'],
            ['per_page' => 100]
        );

        $actual = [];

        for ($page = 1; $page <= 5; $page++) {
            $report = $this->generateDetails(
                $fixture['store_id'],
                $fixture['material_id'],
                [
                    'page' => $page,
                    'per_page' => 1,
                ]
            );

            $this->assertCount(
                $page <= 4 ? 1 : 0,
                $report['data']
            );

            $this->assertEquals(
                $page,
                $report['pagination']['current_page']
            );

            $this->assertEquals(
                4,
                $report['pagination']['total']
            );

            $this->assertEquals(
                4,
                $report['pagination']['last_page']
            );

            $actual = array_merge(
                $actual,
                $report['data']
            );
        }

        $this->assertSame(
            $full['data'],
            $actual
        );

        $this->assertCount(
            4,
            array_unique(
                array_column(
                    $actual,
                    'movement_id'
                )
            )
        );
    }

    public function test_summary_is_independent_of_pagination(): void
    {
        $fixture = $this->createMultipleMovements();

        $full = $this->generateDetails(
            $fixture['store_id'],
            $fixture['material_id']
        );

        $this->assertEquals(
            4,
            $full['summary']['movements_count']
        );

        $this->assertEquals(
            1,
            $full['summary']['income_movements_count']
        );

        $this->assertEquals(
            3,
            $full['summary']['outcome_movements_count']
        );

        $this->assertEquals(
            200,
            $full['summary']['income_cost']
        );

        $this->assertEquals(
            150,
            $full['summary']['outcome_cost']
        );

        foreach ([
                     [1, 1],
                     [2, 1],
                     [3, 1],
                     [4, 1],
                     [1, 2],
                     [2, 2],
                     [999, 25],
                 ] as [$page, $perPage]) {
            $report = $this->generateDetails(
                $fixture['store_id'],
                $fixture['material_id'],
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
                4,
                $report['pagination']['total']
            );

            $this->assertEquals(
                (int) ceil(4 / $perPage),
                $report['pagination']['last_page']
            );
        }
    }

    public function test_page_outside_range_preserves_summary(): void
    {
        $fixture = $this->createMultipleMovements();

        $full = $this->generateDetails(
            $fixture['store_id'],
            $fixture['material_id']
        );

        $report = $this->generateDetails(
            $fixture['store_id'],
            $fixture['material_id'],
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

        $this->assertEquals(
            4,
            $report['pagination']['total']
        );

        $this->assertEquals(
            1,
            $report['pagination']['last_page']
        );
    }

    // --------------------------------------------------
    // Isolation
    // --------------------------------------------------

    public function test_unknown_material_returns_empty_details(): void
    {
        $fixture = $this->createDetailsFixture();

        $report = $this->generateDetails(
            $fixture['store_id'],
            PHP_INT_MAX
        );

        $this->assertEmptyDetails($report);
    }

    public function test_unknown_store_returns_empty_details(): void
    {
        $fixture = $this->createDetailsFixture();

        $report = $this->generateDetails(
            PHP_INT_MAX,
            $fixture['material_id']
        );

        $this->assertEmptyDetails($report);
    }

    public function test_other_material_does_not_affect_running_balance(): void
    {
        $fixture = $this->createDetailsFixture();

        $before = $this->generateDetails(
            $fixture['store_id'],
            $fixture['material_id']
        );

        $this->createPostedInvoice(
            $fixture['store_id']
        );

        $otherMaterial = DB::table('clinic_1.store_movements')
            ->where('store_id', $fixture['store_id'])
            ->where('material_id', '!=', $fixture['material_id'])
            ->where('direction', 1)
            ->first();

        $this->assertNotNull($otherMaterial);

        DB::table('clinic_1.store_movements')
            ->where('store_id', $fixture['store_id'])
            ->where('material_id', $otherMaterial->material_id)
            ->update([
                'created_at' => self::DATE_BEFORE . ' 10:00:00',
            ]);

        $after = $this->generateDetails(
            $fixture['store_id'],
            $fixture['material_id']
        );

        $this->assertSame($before, $after);
    }

    public function test_other_store_does_not_affect_details(): void
    {
        $first = $this->createDetailsFixture();

        $before = $this->generateDetails(
            $first['store_id'],
            $first['material_id']
        );

        $second = $this->createDetailsFixture();

        $this->assertNotEquals(
            $first['store_id'],
            $second['store_id']
        );

        $this->addMovement($second);

        $after = $this->generateDetails(
            $first['store_id'],
            $first['material_id']
        );

        $this->assertSame($before, $after);
    }

    // --------------------------------------------------
    // Cross-report reconciliation
    // --------------------------------------------------

    public function test_last_running_balance_matches_turnover_closing(): void
    {
        $fixture = $this->createMultipleMovements();

        $cases = [
            [self::POSTING_DATE, self::POSTING_DATE],
            [self::POSTING_DATE, self::DATE_AFTER],
            [self::DATE_AFTER, self::DATE_AFTER],
        ];

        foreach ($cases as [$dateFrom, $dateTo]) {
            $details = $this->generateDetails(
                $fixture['store_id'],
                $fixture['material_id'],
                [
                    'date_from' => $dateFrom,
                    'date_to' => $dateTo,
                ]
            );

            $this->assertNotEmpty($details['data']);

            $last = $details['data'][
            count($details['data']) - 1
            ];

            $turnover = DB::selectOne(
                '
                    SELECT *
                    FROM core.get_store_turnover(
                        CAST(? AS text),
                        CAST(? AS bigint),
                        CAST(? AS date),
                        CAST(? AS date)
                    )
                    WHERE material_id = CAST(? AS bigint)
                ',
                [
                    'clinic_1',
                    $fixture['store_id'],
                    $dateFrom,
                    $dateTo,
                    $fixture['material_id'],
                ]
            );

            $this->assertNotNull($turnover);

            $this->assertRunningBalance(
                $last,
                (float) $turnover->closing_qty,
                (float) $turnover->closing_fact_qty,
                (float) $turnover->closing_uses,
                (float) $turnover->closing_cost
            );

            $this->assertEquals(
                $turnover->income_cost,
                $details['summary']['income_cost']
            );

            $this->assertEquals(
                $turnover->outcome_cost,
                $details['summary']['outcome_cost']
            );
        }
    }

    // --------------------------------------------------
    // Read-only behavior
    // --------------------------------------------------

    public function test_details_report_does_not_modify_stock(): void
    {
        $fixture = $this->createMultipleMovements();

        $before = $this->stockSnapshot();

        foreach ([
                     [],
                     ['page' => 2, 'per_page' => 1],
                     ['page' => 999],
                     [
                         'date_from' => self::DATE_AFTER,
                         'date_to' => self::DATE_AFTER,
                     ],
                     [
                         'date_from' => self::DATE_BEFORE,
                         'date_to' => self::DATE_BEFORE,
                     ],
                 ] as $filters) {
            $this->generateDetails(
                $fixture['store_id'],
                $fixture['material_id'],
                $filters
            );
        }

        $after = $this->stockSnapshot();

        $this->assertSame($before, $after);
    }
}