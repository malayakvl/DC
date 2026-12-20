<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\StoreReportTestCase;

class StoreTurnoverDetailsHttpTest extends StoreReportTestCase
{
    private const DATE_BEFORE = '2026-01-14';
    private const POSTING_DATE = '2026-01-15';
    private const DATE_AFTER = '2026-01-16';

    protected function setUp(): void
    {
        parent::setUp();

        $this->createReportContext();
    }

    // --------------------------------------------------
    // HTTP helpers
    // --------------------------------------------------

    private function getDetails(array $filters): TestResponse
    {
        return $this->getJson(
            route('reports.store.turnover.details', $filters)
        );
    }

    private function generateDetails(
        int $storeId,
        int $materialId,
        array $filters = []
    ): array {
        return $this->getDetails(
            array_replace(
                [
                    'store_id' => $storeId,
                    'material_id' => $materialId,
                    'date_from' => self::POSTING_DATE,
                    'date_to' => self::DATE_AFTER,
                ],
                $filters
            )
        )
            ->assertOk()
            ->assertJsonStructure([
                'data',
                'summary' => [
                    'movements_count',
                    'income_movements_count',
                    'outcome_movements_count',
                    'income_cost',
                    'outcome_cost',
                ],
                'store_id',
                'material_id',
                'period' => [
                    'date_from',
                    'date_to',
                ],
                'pagination' => [
                    'current_page',
                    'per_page',
                    'total',
                    'last_page',
                ],
            ])
            ->json();
    }

    // --------------------------------------------------
    // Fixtures
    // --------------------------------------------------

    private function createDetailsFixture(): array
    {
        $this->assertSame(
            'dentalcare_test',
            DB::connection()->getDatabaseName()
        );

        $this->assertGreaterThan(
            0,
            DB::transactionLevel()
        );

        $payload = $this->createPostedInvoice();

        $storeId = (int) $payload['store_id'];

        DB::table('clinic_1.store_movements')
            ->where('store_id', $storeId)
            ->update([
                'created_at' =>
                    self::POSTING_DATE . ' 12:00:00',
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
     * Synthetic movements for report testing only.
     * Real act posting is covered by integration tests.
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
                'created_at' =>
                    self::DATE_AFTER . ' 12:00:00',
                'updated_at' =>
                    self::DATE_AFTER . ' 12:00:00',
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
                'created_at' =>
                    self::DATE_AFTER . ' 10:00:00',
            ]
        );

        $secondOutcomeId = $this->addMovement(
            $fixture,
            [
                'created_at' =>
                    self::DATE_AFTER . ' 11:00:00',
            ]
        );

        $thirdOutcomeId = $this->addMovement(
            $fixture,
            [
                'created_at' =>
                    self::DATE_AFTER . ' 12:00:00',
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

    // --------------------------------------------------
    // Assertion helpers
    // --------------------------------------------------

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

    private function assertSummary(
        array $report,
        int $movements,
        int $incomeMovements,
        int $outcomeMovements,
        float $incomeCost,
        float $outcomeCost
    ): void {
        $summary = $report['summary'];

        $this->assertEquals(
            $movements,
            $summary['movements_count']
        );

        $this->assertEquals(
            $incomeMovements,
            $summary['income_movements_count']
        );

        $this->assertEquals(
            $outcomeMovements,
            $summary['outcome_movements_count']
        );

        $this->assertEqualsWithDelta(
            $incomeCost,
            $summary['income_cost'],
            0.000001
        );

        $this->assertEqualsWithDelta(
            $outcomeCost,
            $summary['outcome_cost'],
            0.000001
        );
    }

    private function assertEmptyDetails(array $report): void
    {
        $this->assertSame([], $report['data']);

        $this->assertSummary(
            $report,
            0,
            0,
            0,
            0,
            0
        );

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
    // Required parameters
    // --------------------------------------------------

    public static function requiredParametersProvider(): array
    {
        return [
            'missing store' => ['store_id'],
            'missing material' => ['material_id'],
            'missing date from' => ['date_from'],
            'missing date to' => ['date_to'],
        ];
    }

    #[DataProvider('requiredParametersProvider')]
    public function test_required_parameters_are_validated(
        string $field
    ): void {
        $filters = [
            'store_id' => 1,
            'material_id' => 1,
            'date_from' => self::POSTING_DATE,
            'date_to' => self::DATE_AFTER,
        ];

        unset($filters[$field]);

        $this->getDetails($filters)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field]);
    }

    // --------------------------------------------------
    // Invalid parameters
    // --------------------------------------------------

    public static function invalidParametersProvider(): array
    {
        return [
            // Store ID
            'store zero' => ['store_id', 0],
            'store negative' => ['store_id', -1],
            'store string' => ['store_id', 'invalid'],
            'store decimal' => ['store_id', '1.5'],
            'store array' => ['store_id', [1, 2]],
            'store empty' => ['store_id', ''],
            'store overflow' => [
                'store_id',
                '9223372036854775808',
            ],

            // Material ID
            'material zero' => ['material_id', 0],
            'material negative' => ['material_id', -1],
            'material string' => ['material_id', 'invalid'],
            'material decimal' => ['material_id', '1.5'],
            'material array' => ['material_id', [1, 2]],
            'material empty' => ['material_id', ''],
            'material overflow' => [
                'material_id',
                '9223372036854775808',
            ],

            // Date from
            'date from invalid format' => [
                'date_from',
                '15.01.2026',
            ],
            'date from impossible' => [
                'date_from',
                '2026-02-30',
            ],
            'date from infinity' => [
                'date_from',
                'infinity',
            ],
            'date from negative infinity' => [
                'date_from',
                '-infinity',
            ],
            'date from array' => [
                'date_from',
                ['2026-01-15'],
            ],
            'date from datetime' => [
                'date_from',
                '2026-01-15 12:00:00',
            ],
            'date from empty' => [
                'date_from',
                '',
            ],

            // Date to
            'date to invalid format' => [
                'date_to',
                '16.01.2026',
            ],
            'date to impossible' => [
                'date_to',
                '2026-02-30',
            ],
            'date to infinity' => [
                'date_to',
                'infinity',
            ],
            'date to negative infinity' => [
                'date_to',
                '-infinity',
            ],
            'date to array' => [
                'date_to',
                ['2026-01-16'],
            ],
            'date to datetime' => [
                'date_to',
                '2026-01-16 12:00:00',
            ],
            'date to empty' => [
                'date_to',
                '',
            ],

            // Page
            'page zero' => ['page', 0],
            'page negative' => ['page', -1],
            'page decimal' => ['page', '1.5'],
            'page string' => ['page', 'invalid'],
            'page array' => ['page', [1, 2]],
            'page empty' => ['page', ''],
            'page overflow' => [
                'page',
                '2147483648',
            ],

            // Per page
            'per page zero' => ['per_page', 0],
            'per page negative' => ['per_page', -1],
            'per page decimal' => ['per_page', '1.5'],
            'per page string' => ['per_page', 'invalid'],
            'per page array' => ['per_page', [25, 50]],
            'per page empty' => ['per_page', ''],
            'per page too large' => ['per_page', 101],
        ];
    }

    #[DataProvider('invalidParametersProvider')]
    public function test_invalid_parameters_are_rejected(
        string $field,
        mixed $value
    ): void {
        $filters = [
            'store_id' => 1,
            'material_id' => 1,
            'date_from' => self::POSTING_DATE,
            'date_to' => self::DATE_AFTER,
        ];

        $filters[$field] = $value;

        $this->getDetails($filters)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field]);
    }

    public function test_reversed_period_is_rejected(): void
    {
        $this->getDetails([
            'store_id' => 1,
            'material_id' => 1,
            'date_from' => self::DATE_AFTER,
            'date_to' => self::POSTING_DATE,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['date_to']);
    }

    public function test_future_start_date_is_rejected(): void
    {
        $tomorrow = now('Europe/Kyiv')
            ->addDay()
            ->toDateString();

        $this->getDetails([
            'store_id' => 1,
            'material_id' => 1,
            'date_from' => $tomorrow,
            'date_to' => now('Europe/Kyiv')->toDateString(),
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['date_from']);
    }

    public function test_future_end_date_is_rejected(): void
    {
        $this->getDetails([
            'store_id' => 1,
            'material_id' => 1,
            'date_from' => self::POSTING_DATE,
            'date_to' => now('Europe/Kyiv')
                ->addDay()
                ->toDateString(),
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['date_to']);
    }

    public function test_both_date_arrays_are_rejected(): void
    {
        $this->getDetails([
            'store_id' => 1,
            'material_id' => 1,
            'date_from' => [self::POSTING_DATE],
            'date_to' => [self::DATE_AFTER],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'date_from',
                'date_to',
            ]);
    }

    // --------------------------------------------------
    // JSON contract
    // --------------------------------------------------

    public function test_details_returns_json_contract(): void
    {
        $fixture = $this->createDetailsFixture();

        $this->getDetails([
            'store_id' => $fixture['store_id'],
            'material_id' => $fixture['material_id'],
            'date_from' => self::POSTING_DATE,
            'date_to' => self::DATE_AFTER,
        ])
            ->assertOk()
            ->assertHeader(
                'Content-Type',
                'application/json'
            )
            ->assertJsonCount(1, 'data')
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'movement_id',
                        'store_id',
                        'material_id',
                        'batch_id',
                        'movement_date',
                        'document_type',
                        'document_id',
                        'act_item_id',
                        'direction',
                        'qty',
                        'fact_qty',
                        'uses_qty',
                        'price_per_unit',
                        'cost_amount',
                        'running_qty',
                        'running_fact_qty',
                        'running_uses',
                        'running_cost',
                    ],
                ],
                'summary' => [
                    'movements_count',
                    'income_movements_count',
                    'outcome_movements_count',
                    'income_cost',
                    'outcome_cost',
                ],
                'store_id',
                'material_id',
                'period' => [
                    'date_from',
                    'date_to',
                ],
                'pagination' => [
                    'current_page',
                    'per_page',
                    'total',
                    'last_page',
                ],
            ]);
    }

    public function test_response_preserves_context(): void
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

    public function test_default_pagination_is_applied(): void
    {
        $fixture = $this->createDetailsFixture();

        $report = $this->generateDetails(
            $fixture['store_id'],
            $fixture['material_id']
        );

        $this->assertEquals(
            1,
            $report['pagination']['current_page']
        );

        $this->assertEquals(
            25,
            $report['pagination']['per_page']
        );

        $this->assertEquals(
            1,
            $report['pagination']['total']
        );

        $this->assertEquals(
            1,
            $report['pagination']['last_page']
        );
    }

    // --------------------------------------------------
    // Posted invoice and document metadata
    // --------------------------------------------------

    public function test_posted_invoice_is_returned(): void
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

        $this->assertSame(
            'income',
            $row['document_type']
        );

        $this->assertEquals(1, $row['direction']);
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

        $this->assertSummary(
            $report,
            1,
            1,
            0,
            200,
            0
        );
    }

    public function test_document_metadata_is_preserved(): void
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
            $income['batch_id'],
            $row['batch_id']
        );

        $this->assertEquals(
            $income['price_per_unit'],
            $row['price_per_unit']
        );

        $this->assertSame(
            self::POSTING_DATE . 'T12:00:00',
            $row['movement_date']
        );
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

        // Direction is separate from unsigned movement values.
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

        $this->assertSummary(
            $report,
            2,
            1,
            1,
            200,
            50
        );
    }

    public function test_multiple_movements_accumulate(): void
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

        $this->assertSummary(
            $report,
            4,
            1,
            3,
            200,
            150
        );
    }

    public function test_opening_balance_is_preserved(): void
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

        $this->assertSummary(
            $report,
            3,
            0,
            3,
            0,
            150
        );
    }

    public function test_full_consumption_returns_zero_balance(): void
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

        $this->assertSummary(
            $report,
            2,
            1,
            1,
            200,
            200
        );
    }

    public function test_negative_balance_is_not_hidden(): void
    {
        $fixture = $this->createDetailsFixture();

        // Intentionally inconsistent synthetic ledger.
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
    // Instrument resource
    // --------------------------------------------------

    public function test_resource_consumption_is_independent(): void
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

        $this->assertEquals(
            0,
            $report['data'][1]['qty']
        );

        $this->assertEquals(
            0,
            $report['data'][1]['fact_qty']
        );

        $this->assertEquals(
            2,
            $report['data'][1]['uses_qty']
        );

        $this->assertSummary(
            $report,
            2,
            1,
            1,
            200,
            20
        );
    }

    // --------------------------------------------------
    // Period boundaries
    // --------------------------------------------------

    public function test_single_day_period_is_allowed(): void
    {
        $fixture = $this->createDetailsFixture();

        $report = $this->generateDetails(
            $fixture['store_id'],
            $fixture['material_id'],
            [
                'date_from' => self::POSTING_DATE,
                'date_to' => self::POSTING_DATE,
            ]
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

    public function test_today_is_allowed_as_end_date(): void
    {
        $fixture = $this->createDetailsFixture();

        $today = now('Europe/Kyiv')->toDateString();

        $report = $this->generateDetails(
            $fixture['store_id'],
            $fixture['material_id'],
            [
                'date_to' => $today,
            ]
        );

        $this->assertSame(
            $today,
            $report['period']['date_to']
        );

        $this->assertCount(1, $report['data']);
    }

    public function test_period_before_income_is_empty(): void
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

    public function test_period_without_movements_is_empty(): void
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

    public function test_period_boundaries_are_inclusive(): void
    {
        $fixture = $this->createDetailsFixture();

        DB::table('clinic_1.store_movements')
            ->where('id', $fixture['income']['id'])
            ->update([
                'created_at' =>
                    self::POSTING_DATE . ' 00:00:00',
            ]);

        $includedId = $this->addMovement(
            $fixture,
            [
                'created_at' =>
                    self::DATE_AFTER . ' 23:59:59.999999',
            ]
        );

        $excludedId = $this->addMovement(
            $fixture,
            [
                'created_at' => '2026-01-17 00:00:00',
            ]
        );

        $report = $this->generateDetails(
            $fixture['store_id'],
            $fixture['material_id']
        );

        $this->assertCount(2, $report['data']);

        $ids = array_column(
            $report['data'],
            'movement_id'
        );

        $this->assertEquals(
            [
                $fixture['income']['id'],
                $includedId,
            ],
            $ids
        );

        $this->assertNotContains(
            $excludedId,
            $ids
        );

        $this->assertRunningBalance(
            $report['data'][1],
            1.5,
            15,
            0,
            150
        );
    }

    // --------------------------------------------------
    // Deterministic ordering
    // --------------------------------------------------

    public function test_movements_are_ordered_by_date_and_id(): void
    {
        $fixture = $this->createDetailsFixture();

        $laterId = $this->addMovement(
            $fixture,
            [
                'created_at' =>
                    self::DATE_AFTER . ' 15:00:00',
            ]
        );

        $earlierId = $this->addMovement(
            $fixture,
            [
                'created_at' =>
                    self::DATE_AFTER . ' 10:00:00',
            ]
        );

        $sameTimeId = $this->addMovement(
            $fixture,
            [
                'created_at' =>
                    self::DATE_AFTER . ' 10:00:00',
            ]
        );

        $report = $this->generateDetails(
            $fixture['store_id'],
            $fixture['material_id']
        );

        $this->assertEquals(
            [
                $fixture['income']['id'],
                $earlierId,
                $sameTimeId,
                $laterId,
            ],
            array_column(
                $report['data'],
                'movement_id'
            )
        );

        $this->assertRunningBalance(
            $report['data'][3],
            0.5,
            5,
            0,
            50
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

        $this->assertEquals(
            array_slice($fixture['movement_ids'], 2),
            array_column(
                $report['data'],
                'movement_id'
            )
        );

        $this->assertEquals(
            2,
            $report['pagination']['current_page']
        );

        $this->assertEquals(
            2,
            $report['pagination']['per_page']
        );

        $this->assertEquals(
            4,
            $report['pagination']['total']
        );

        $this->assertEquals(
            2,
            $report['pagination']['last_page']
        );

        $this->assertSummary(
            $report,
            4,
            1,
            3,
            200,
            150
        );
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

        $this->assertSummary(
            $report,
            3,
            0,
            3,
            0,
            150
        );
    }

    public function test_pagination_does_not_duplicate_movements(): void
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

            $this->assertSame(
                $full['summary'],
                $report['summary']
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

    public function test_page_outside_range_preserves_summary(): void
    {
        $fixture = $this->createMultipleMovements();

        $report = $this->generateDetails(
            $fixture['store_id'],
            $fixture['material_id'],
            [
                'page' => 999,
            ]
        );

        $this->assertSame([], $report['data']);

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

        $this->assertSummary(
            $report,
            4,
            1,
            3,
            200,
            150
        );
    }

    public function test_maximum_per_page_is_allowed(): void
    {
        $fixture = $this->createMultipleMovements();

        $report = $this->generateDetails(
            $fixture['store_id'],
            $fixture['material_id'],
            [
                'per_page' => 100,
            ]
        );

        $this->assertCount(4, $report['data']);

        $this->assertEquals(
            100,
            $report['pagination']['per_page']
        );
    }

    public function test_maximum_page_is_allowed(): void
    {
        $fixture = $this->createMultipleMovements();

        $report = $this->generateDetails(
            $fixture['store_id'],
            $fixture['material_id'],
            [
                'page' => 2147483647,
                'per_page' => 100,
            ]
        );

        $this->assertSame([], $report['data']);

        $this->assertEquals(
            2147483647,
            $report['pagination']['current_page']
        );

        $this->assertEquals(
            4,
            $report['pagination']['total']
        );

        $this->assertSummary(
            $report,
            4,
            1,
            3,
            200,
            150
        );
    }

    // --------------------------------------------------
    // Material and store filtering
    // --------------------------------------------------

    public function test_unknown_material_returns_empty_details(): void
    {
        $fixture = $this->createDetailsFixture();

        $report = $this->generateDetails(
            $fixture['store_id'],
            PHP_INT_MAX
        );

        $this->assertEmptyDetails($report);

        $this->assertEquals(
            PHP_INT_MAX,
            $report['material_id']
        );
    }

    public function test_other_material_does_not_affect_details(): void
    {
        $fixture = $this->createDetailsFixture();

        $before = $this->generateDetails(
            $fixture['store_id'],
            $fixture['material_id']
        );

        $this->createPostedInvoice(
            $fixture['store_id']
        );

        $otherMaterial = DB::table(
            'clinic_1.store_movements'
        )
            ->where('store_id', $fixture['store_id'])
            ->where(
                'material_id',
                '!=',
                $fixture['material_id']
            )
            ->where('direction', 1)
            ->first();

        $this->assertNotNull($otherMaterial);

        DB::table('clinic_1.store_movements')
            ->where('store_id', $fixture['store_id'])
            ->where(
                'material_id',
                $otherMaterial->material_id
            )
            ->update([
                'created_at' =>
                    self::POSTING_DATE . ' 10:00:00',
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

    public function test_details_matches_turnover_http_report(): void
    {
        $fixture = $this->createMultipleMovements();

        $periods = [
            [
                self::POSTING_DATE,
                self::POSTING_DATE,
            ],
            [
                self::POSTING_DATE,
                self::DATE_AFTER,
            ],
            [
                self::DATE_AFTER,
                self::DATE_AFTER,
            ],
        ];

        foreach ($periods as [$dateFrom, $dateTo]) {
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

            $response = $this->get(
                route('reports.store.turnover', [
                    'store_id' => $fixture['store_id'],
                    'date_from' => $dateFrom,
                    'date_to' => $dateTo,
                    'per_page' => 100,
                ])
            )->assertOk();

            $turnoverReport = $response->viewData(
                'page'
            )['props']['report'];

            $turnover = collect($turnoverReport['data'])
                ->firstWhere(
                    'material_id',
                    $fixture['material_id']
                );

            $this->assertNotNull($turnover);

            $this->assertRunningBalance(
                $last,
                (float) $turnover['closing_qty'],
                (float) $turnover['closing_fact_qty'],
                (float) $turnover['closing_uses'],
                (float) $turnover['closing_cost']
            );

            $this->assertEquals(
                $turnover['income_cost'],
                $details['summary']['income_cost']
            );

            $this->assertEquals(
                $turnover['outcome_cost'],
                $details['summary']['outcome_cost']
            );
        }
    }

    // --------------------------------------------------
    // Read-only behavior
    // --------------------------------------------------

    public function test_details_does_not_modify_stock(): void
    {
        $fixture = $this->createMultipleMovements();

        $before = $this->stockSnapshot();

        foreach ([
                     [],
                     [
                         'page' => 2,
                         'per_page' => 1,
                     ],
                     [
                         'page' => 999,
                     ],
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

            $this->assertStockUnchanged($before);
        }
    }
}