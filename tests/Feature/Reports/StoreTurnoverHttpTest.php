<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\StoreReportTestCase;

class StoreTurnoverHttpTest extends StoreReportTestCase
{
    private const DATE_BEFORE = '2026-01-14';
    private const REPORT_DATE = '2026-01-15';
    private const DATE_AFTER = '2026-01-16';

    public static function invalidFiltersProvider(): array
    {
        $cases = [
            'store zero' => ['store_id', 0],
            'store negative' => ['store_id', -1],
            'store string' => ['store_id', 'abc'],
            'store array' => ['store_id', [1]],
            'store overflow' => [
                'store_id',
                '9223372036854775808',
            ],

            'category zero' => ['category_id', 0],
            'category negative' => ['category_id', -1],
            'category string' => ['category_id', 'abc'],
            'category array' => ['category_id', [1]],
            'category overflow' => [
                'category_id',
                '9223372036854775808',
            ],

            'search array' => ['search', ['material']],
            'search too long' => [
                'search',
                str_repeat('a', 256),
            ],

            'instrument invalid string' => [
                'is_instrument',
                'abc',
            ],
            'instrument invalid number' => [
                'is_instrument',
                2,
            ],
            'instrument array' => [
                'is_instrument',
                [1],
            ],

            'hide inactive invalid string' => [
                'hide_inactive',
                'abc',
            ],
            'hide inactive invalid number' => [
                'hide_inactive',
                2,
            ],
            'hide inactive array' => [
                'hide_inactive',
                [1],
            ],

            'page zero' => ['page', 0],
            'page negative' => ['page', -1],
            'page string' => ['page', 'abc'],
            'page fractional' => ['page', '1.5'],
            'page array' => ['page', [1]],
            'page overflow' => ['page', '2147483648'],

            'per page zero' => ['per_page', 0],
            'per page negative' => ['per_page', -1],
            'per page string' => ['per_page', 'abc'],
            'per page fractional' => ['per_page', '1.5'],
            'per page array' => ['per_page', [25]],
            'per page above limit' => ['per_page', 101],
        ];

        foreach (['date_from', 'date_to'] as $field) {
            foreach ([
                         'invalid format' => '15.01.2026',
                         'impossible' => '2026-02-30',
                         'infinity' => 'infinity',
                         'negative infinity' => '-infinity',
                         'array' => ['2026-01-15'],
                         'datetime' => '2026-01-15 10:00:00',
                         'empty' => '',
                     ] as $name => $value) {
                $cases["{$field} {$name}"] = [
                    $field,
                    $value,
                ];
            }
        }

        return $cases;
    }

    private function createHistoricalFixture(): array
    {
        $this->createReportContext();

        $payload = $this->createPostedInvoice();

        $schema = $this->clinicSchema();
        $storeId = (int) $payload['store_id'];
        $materialId = (int) $payload['rows'][0]['product_id'];

        $this->assertSame(
            'dentalcare_test',
            DB::connection()->getDatabaseName()
        );

        $this->assertGreaterThan(
            0,
            DB::transactionLevel()
        );

        $batch = DB::table("{$schema}.store_batches")
            ->where('store_id', $storeId)
            ->where('material_id', $materialId)
            ->sole();

        $updated = DB::table("{$schema}.store_movements")
            ->where('store_id', $storeId)
            ->where('material_id', $materialId)
            ->where('batch_id', $batch->id)
            ->where('direction', 1)
            ->update([
                'created_at' => self::REPORT_DATE . ' 10:00:00',
            ]);

        $this->assertSame(1, $updated);

        $material = DB::table("{$schema}.materials")
            ->where('id', $materialId)
            ->sole();

        return [
            'store_id' => $storeId,
            'batch_id' => (int) $batch->id,
            'material_id' => $materialId,
            'material_name' => $material->name,
            'category_id' => (int) $material->category_id,
            'is_instrument' => (bool) $material->is_instrument,
        ];
    }

    private function getReport(
        array $filters = []
    ): TestResponse {
        return $this->get(
            route('reports.store.turnover', $filters)
        );
    }

    private function periodFilters(
        array $fixture,
        array $overrides = []
    ): array {
        return array_replace(
            [
                'store_id' => $fixture['store_id'],
                'date_from' => self::REPORT_DATE,
                'date_to' => self::REPORT_DATE,
            ],
            $overrides
        );
    }

    private function decimal(
        string $expected,
        int $scale = 4
    ): \Closure {
        return static fn ($value): bool =>
            bccomp(
                (string) $value,
                $expected,
                $scale
            ) === 0;
    }

    private function assertIncomeReport(
        TestResponse $response,
        array $fixture,
        string $dateFrom = self::REPORT_DATE,
        string $dateTo = self::REPORT_DATE
    ): void {
        $response
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('Report/Store/Turnover', false)

                    ->where(
                        'filters.store_id',
                        $fixture['store_id']
                    )

                    ->where('filters.date_from', $dateFrom)
                    ->where('filters.date_to', $dateTo)

                    ->where('report.period.date_from', $dateFrom)
                    ->where('report.period.date_to', $dateTo)

                    ->has('report.data', 1)

                    ->where(
                        'report.data.0.store_id',
                        $fixture['store_id']
                    )

                    ->where(
                        'report.data.0.material_id',
                        $fixture['material_id']
                    )

                    ->where(
                        'report.data.0.material_name',
                        $fixture['material_name']
                    )

                    ->where(
                        'report.data.0.category_id',
                        $fixture['category_id']
                    )

                    ->where(
                        'report.data.0.is_instrument',
                        $fixture['is_instrument']
                    )

                    ->where(
                        'report.data.0.opening_qty',
                        $this->decimal('0')
                    )
                    ->where(
                        'report.data.0.income_qty',
                        $this->decimal('2')
                    )
                    ->where(
                        'report.data.0.outcome_qty',
                        $this->decimal('0')
                    )
                    ->where(
                        'report.data.0.closing_qty',
                        $this->decimal('2')
                    )

                    ->where(
                        'report.data.0.opening_fact_qty',
                        $this->decimal('0')
                    )
                    ->where(
                        'report.data.0.income_fact_qty',
                        $this->decimal('20')
                    )
                    ->where(
                        'report.data.0.outcome_fact_qty',
                        $this->decimal('0')
                    )
                    ->where(
                        'report.data.0.closing_fact_qty',
                        $this->decimal('20')
                    )

                    ->where(
                        'report.data.0.opening_uses',
                        $this->decimal('0')
                    )
                    ->where(
                        'report.data.0.income_uses',
                        $this->decimal('0')
                    )
                    ->where(
                        'report.data.0.outcome_uses',
                        $this->decimal('0')
                    )
                    ->where(
                        'report.data.0.closing_uses',
                        $this->decimal('0')
                    )

                    ->where(
                        'report.data.0.opening_cost',
                        $this->decimal('0', 2)
                    )
                    ->where(
                        'report.data.0.income_cost',
                        $this->decimal('200', 2)
                    )
                    ->where(
                        'report.data.0.outcome_cost',
                        $this->decimal('0', 2)
                    )
                    ->where(
                        'report.data.0.closing_cost',
                        $this->decimal('200', 2)
                    )

                    ->where('report.data.0.has_movements', true)
                    ->where('report.data.0.has_opening_balance', false)
                    ->where('report.data.0.has_closing_balance', true)

                    ->where('report.summary.materials_count', 1)

                    ->where(
                        'report.summary.instruments_count',
                        (int) $fixture['is_instrument']
                    )
                    ->where(
                        'report.summary.consumables_count',
                        (int) !$fixture['is_instrument']
                    )

                    ->where(
                        'report.summary.materials_with_movements_count',
                        1
                    )
                    ->where(
                        'report.summary.materials_without_movements_count',
                        0
                    )
                    ->where('report.summary.opening_balance_count', 0)
                    ->where('report.summary.closing_balance_count', 1)

                    ->where(
                        'report.summary.opening_cost',
                        $this->decimal('0', 2)
                    )
                    ->where(
                        'report.summary.income_cost',
                        $this->decimal('200', 2)
                    )
                    ->where(
                        'report.summary.outcome_cost',
                        $this->decimal('0', 2)
                    )
                    ->where(
                        'report.summary.closing_cost',
                        $this->decimal('200', 2)
                    )

                    ->where('report.pagination.total', 1)
                    ->where('report.pagination.last_page', 1)

                    ->etc()
            );
    }

    private function assertEmptyReport(
        TestResponse $response
    ): void {
        $response
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('Report/Store/Turnover', false)

                    ->has('report.data', 0)

                    ->where('report.summary.materials_count', 0)
                    ->where('report.summary.instruments_count', 0)
                    ->where('report.summary.consumables_count', 0)

                    ->where(
                        'report.summary.materials_with_movements_count',
                        0
                    )
                    ->where(
                        'report.summary.materials_without_movements_count',
                        0
                    )
                    ->where('report.summary.opening_balance_count', 0)
                    ->where('report.summary.closing_balance_count', 0)

                    ->where(
                        'report.summary.opening_cost',
                        $this->decimal('0', 2)
                    )
                    ->where(
                        'report.summary.income_cost',
                        $this->decimal('0', 2)
                    )
                    ->where(
                        'report.summary.outcome_cost',
                        $this->decimal('0', 2)
                    )
                    ->where(
                        'report.summary.closing_cost',
                        $this->decimal('0', 2)
                    )

                    ->where('report.pagination.total', 0)
                    ->where('report.pagination.last_page', 1)

                    ->etc()
            );
    }

    private function addOutcomeMovement(
        array $fixture,
        bool $full = false
    ): void {
        $schema = $this->clinicSchema();

        $income = DB::table("{$schema}.store_movements")
            ->where('store_id', $fixture['store_id'])
            ->where('material_id', $fixture['material_id'])
            ->where('batch_id', $fixture['batch_id'])
            ->where('direction', 1)
            ->sole();

        $movement = (array) $income;

        unset($movement['id']);

        $movement['direction'] = -1;
        $movement['document_type'] = 'act';

        $movement['qty'] = $full ? 2 : 0.5;
        $movement['fact_qty'] = $full ? 20 : 5;
        $movement['uses_qty'] = 0;
        $movement['cost_amount'] = $full ? 200 : 50;

        $movement['created_at'] =
            self::DATE_AFTER . ' 12:00:00';

        $movement['updated_at'] =
            self::DATE_AFTER . ' 12:00:00';

        DB::table("{$schema}.store_movements")
            ->insert($movement);
    }

    #[DataProvider('invalidFiltersProvider')]
    public function test_invalid_filters_are_rejected(
        string $field,
        mixed $value
    ): void {
        $fixture = $this->createHistoricalFixture();

        $before = $this->stockSnapshot();

        $filters = $this->periodFilters(
            $fixture,
            [$field => $value]
        );

        $this->getJson(
            route('reports.store.turnover', $filters)
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field]);

        $this->assertStockUnchanged($before);
    }

    public function test_future_start_date_is_rejected(): void
    {
        $fixture = $this->createHistoricalFixture();

        $tomorrow = now('Europe/Kyiv')
            ->addDay()
            ->toDateString();

        $this->getJson(
            route('reports.store.turnover', [
                'store_id' => $fixture['store_id'],
                'date_from' => $tomorrow,
                'date_to' => $tomorrow,
            ])
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['date_from']);
    }

    public function test_future_end_date_is_rejected(): void
    {
        $fixture = $this->createHistoricalFixture();

        $this->getJson(
            route('reports.store.turnover', [
                'store_id' => $fixture['store_id'],
                'date_from' => self::REPORT_DATE,
                'date_to' => now('Europe/Kyiv')
                    ->addDay()
                    ->toDateString(),
            ])
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['date_to']);
    }

    public function test_reversed_period_is_rejected(): void
    {
        $fixture = $this->createHistoricalFixture();

        $before = $this->stockSnapshot();

        $this->getJson(
            route('reports.store.turnover', [
                'store_id' => $fixture['store_id'],
                'date_from' => self::DATE_AFTER,
                'date_to' => self::DATE_BEFORE,
            ])
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['date_to']);

        $this->assertStockUnchanged($before);
    }

    public function test_default_period_is_current_month(): void
    {
        $fixture = $this->createHistoricalFixture();

        $today = now('Europe/Kyiv');

        $dateFrom = $today->copy()
            ->startOfMonth()
            ->toDateString();

        $dateTo = $today->toDateString();

        $this->getReport([
            'store_id' => $fixture['store_id'],
        ])
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('Report/Store/Turnover', false)

                    ->where(
                        'filters.store_id',
                        $fixture['store_id']
                    )

                    ->where('filters.date_from', $dateFrom)
                    ->where('filters.date_to', $dateTo)

                    ->where('report.period.date_from', $dateFrom)
                    ->where('report.period.date_to', $dateTo)

                    ->where('filters.category_id', null)
                    ->where('filters.search', '')
                    ->where('filters.is_instrument', null)
                    ->where('filters.hide_inactive', true)

                    ->where('filters.page', 1)
                    ->where('filters.per_page', 25)

                    ->where('report.pagination.current_page', 1)
                    ->where('report.pagination.per_page', 25)

                    ->etc()
            );
    }

    public function test_single_day_period_is_allowed(): void
    {
        $fixture = $this->createHistoricalFixture();

        $response = $this->getReport(
            $this->periodFilters($fixture)
        );

        $this->assertIncomeReport($response, $fixture);
    }

    public function test_today_is_allowed_as_end_date(): void
    {
        $fixture = $this->createHistoricalFixture();

        $today = now('Europe/Kyiv')->toDateString();

        $response = $this->getReport(
            $this->periodFilters($fixture, [
                'date_to' => $today,
            ])
        );

        $this->assertIncomeReport(
            $response,
            $fixture,
            self::REPORT_DATE,
            $today
        );
    }

    public function test_report_before_first_income_is_empty(): void
    {
        $fixture = $this->createHistoricalFixture();

        $response = $this->getReport(
            $this->periodFilters($fixture, [
                'date_from' => self::DATE_BEFORE,
                'date_to' => self::DATE_BEFORE,
            ])
        );

        $this->assertEmptyReport($response);
    }

    public function test_report_includes_income_inside_period(): void
    {
        $fixture = $this->createHistoricalFixture();

        $response = $this->getReport(
            $this->periodFilters($fixture, [
                'date_from' => self::DATE_BEFORE,
                'date_to' => self::DATE_AFTER,
            ])
        );

        $this->assertIncomeReport(
            $response,
            $fixture,
            self::DATE_BEFORE,
            self::DATE_AFTER
        );
    }

    public function test_report_returns_opening_balance(): void
    {
        $fixture = $this->createHistoricalFixture();

        $this->getReport(
            $this->periodFilters($fixture, [
                'date_from' => self::DATE_AFTER,
                'date_to' => self::DATE_AFTER,
            ])
        )
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->has('report.data', 1)

                    ->where(
                        'report.data.0.material_id',
                        $fixture['material_id']
                    )

                    ->where(
                        'report.data.0.opening_qty',
                        $this->decimal('2')
                    )
                    ->where(
                        'report.data.0.closing_qty',
                        $this->decimal('2')
                    )
                    ->where(
                        'report.data.0.opening_fact_qty',
                        $this->decimal('20')
                    )
                    ->where(
                        'report.data.0.closing_fact_qty',
                        $this->decimal('20')
                    )

                    ->where(
                        'report.data.0.opening_cost',
                        $this->decimal('200', 2)
                    )
                    ->where(
                        'report.data.0.income_cost',
                        $this->decimal('0', 2)
                    )
                    ->where(
                        'report.data.0.outcome_cost',
                        $this->decimal('0', 2)
                    )
                    ->where(
                        'report.data.0.closing_cost',
                        $this->decimal('200', 2)
                    )

                    ->where('report.data.0.has_movements', false)
                    ->where('report.data.0.has_opening_balance', true)
                    ->where('report.data.0.has_closing_balance', true)

                    ->where(
                        'report.summary.materials_without_movements_count',
                        1
                    )
                    ->where(
                        'report.summary.materials_with_movements_count',
                        0
                    )

                    ->where('report.summary.opening_balance_count', 1)
                    ->where('report.summary.closing_balance_count', 1)

                    ->etc()
            );
    }

    public function test_report_returns_partial_outcome(): void
    {
        $fixture = $this->createHistoricalFixture();

        $this->addOutcomeMovement($fixture);

        $this->getReport(
            $this->periodFilters($fixture, [
                'date_from' => self::DATE_AFTER,
                'date_to' => self::DATE_AFTER,
            ])
        )
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->has('report.data', 1)

                    ->where(
                        'report.data.0.opening_qty',
                        $this->decimal('2')
                    )
                    ->where(
                        'report.data.0.outcome_qty',
                        $this->decimal('0.5')
                    )
                    ->where(
                        'report.data.0.closing_qty',
                        $this->decimal('1.5')
                    )

                    ->where(
                        'report.data.0.opening_fact_qty',
                        $this->decimal('20')
                    )
                    ->where(
                        'report.data.0.outcome_fact_qty',
                        $this->decimal('5')
                    )
                    ->where(
                        'report.data.0.closing_fact_qty',
                        $this->decimal('15')
                    )

                    ->where(
                        'report.summary.opening_cost',
                        $this->decimal('200', 2)
                    )
                    ->where(
                        'report.summary.income_cost',
                        $this->decimal('0', 2)
                    )
                    ->where(
                        'report.summary.outcome_cost',
                        $this->decimal('50', 2)
                    )
                    ->where(
                        'report.summary.closing_cost',
                        $this->decimal('150', 2)
                    )

                    ->where('report.data.0.has_movements', true)
                    ->where('report.data.0.has_opening_balance', true)
                    ->where('report.data.0.has_closing_balance', true)

                    ->etc()
            );
    }

    public function test_future_outcome_does_not_change_previous_period(): void
    {
        $fixture = $this->createHistoricalFixture();

        $this->addOutcomeMovement($fixture);

        $response = $this->getReport(
            $this->periodFilters($fixture)
        );

        $this->assertIncomeReport($response, $fixture);
    }

    public function test_fully_consumed_material_remains_visible_during_period(): void
    {
        $fixture = $this->createHistoricalFixture();

        $this->addOutcomeMovement($fixture, true);

        $this->getReport(
            $this->periodFilters($fixture, [
                'date_to' => self::DATE_AFTER,
                'hide_inactive' => 1,
            ])
        )
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->has('report.data', 1)

                    ->where(
                        'report.data.0.income_cost',
                        $this->decimal('200', 2)
                    )
                    ->where(
                        'report.data.0.outcome_cost',
                        $this->decimal('200', 2)
                    )
                    ->where(
                        'report.data.0.closing_cost',
                        $this->decimal('0', 2)
                    )

                    ->where('report.data.0.has_movements', true)
                    ->where('report.data.0.has_closing_balance', false)

                    ->where('report.summary.materials_count', 1)
                    ->where('report.summary.closing_balance_count', 0)

                    ->etc()
            );
    }

    public function test_report_supports_hide_inactive_filter(): void
    {
        $fixture = $this->createHistoricalFixture();

        $this->addOutcomeMovement($fixture, true);

        $filters = $this->periodFilters($fixture, [
            'date_from' => '2026-01-17',
            'date_to' => '2026-01-17',
        ]);

        $this->assertEmptyReport(
            $this->getReport($filters)
        );

        $this->getReport(
            array_replace($filters, [
                'hide_inactive' => 0,
            ])
        )
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->where('filters.hide_inactive', false)

                    ->has('report.data', 1)

                    ->where(
                        'report.data.0.material_id',
                        $fixture['material_id']
                    )

                    ->where('report.data.0.has_movements', false)
                    ->where('report.data.0.has_opening_balance', false)
                    ->where('report.data.0.has_closing_balance', false)

                    ->where('report.summary.materials_count', 1)
                    ->where(
                        'report.summary.materials_without_movements_count',
                        1
                    )
                    ->where(
                        'report.summary.closing_cost',
                        $this->decimal('0', 2)
                    )

                    ->etc()
            );
    }

    public function test_report_returns_filter_dictionaries(): void
    {
        $fixture = $this->createHistoricalFixture();

        $this->getReport(
            $this->periodFilters($fixture)
        )
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('Report/Store/Turnover', false)

                    ->has('stores')
                    ->has('categories')

                    ->where(
                        'stores',
                        fn ($stores) => collect($stores)
                            ->contains(
                                fn ($store) =>
                                    (int) $store['id']
                                    === $fixture['store_id']
                            )
                    )

                    ->where(
                        'categories',
                        fn ($categories) => collect($categories)
                            ->contains(
                                fn ($category) =>
                                    (int) $category['id']
                                    === $fixture['category_id']
                            )
                    )

                    ->etc()
            );
    }

    public function test_report_supports_category_filter(): void
    {
        $fixture = $this->createHistoricalFixture();

        $response = $this->getReport(
            $this->periodFilters($fixture, [
                'category_id' => $fixture['category_id'],
            ])
        );

        $this->assertIncomeReport($response, $fixture);

        $response->assertInertia(
            fn (Assert $page) => $page
                ->where(
                    'filters.category_id',
                    $fixture['category_id']
                )
                ->etc()
        );
    }

    public function test_unknown_category_returns_empty_report(): void
    {
        $fixture = $this->createHistoricalFixture();

        $this->assertEmptyReport(
            $this->getReport(
                $this->periodFilters($fixture, [
                    'category_id' => PHP_INT_MAX,
                ])
            )
        );
    }

    public function test_report_supports_material_search(): void
    {
        $fixture = $this->createHistoricalFixture();

        $search = mb_strtoupper($fixture['material_name']);

        $response = $this->getReport(
            $this->periodFilters($fixture, [
                'search' => '  ' . $search . '  ',
            ])
        );

        $this->assertIncomeReport($response, $fixture);

        $response->assertInertia(
            fn (Assert $page) => $page
                ->where('filters.search', $search)
                ->etc()
        );
    }

    public function test_search_is_literal_and_parameterized(): void
    {
        $fixture = $this->createHistoricalFixture();

        $before = $this->stockSnapshot();

        foreach ([
                     '%',
                     "' OR 1=1 --",
                     "'; DROP TABLE materials; --",
                 ] as $search) {
            $this->assertEmptyReport(
                $this->getReport(
                    $this->periodFilters($fixture, [
                        'search' => $search,
                    ])
                )
            );
        }

        $this->assertStockUnchanged($before);

        $this->assertIncomeReport(
            $this->getReport(
                $this->periodFilters($fixture)
            ),
            $fixture
        );
    }

    public function test_report_supports_material_type_filter(): void
    {
        $fixture = $this->createHistoricalFixture();

        $response = $this->getReport(
            $this->periodFilters($fixture, [
                'is_instrument' => (int) $fixture['is_instrument'],
            ])
        );

        $this->assertIncomeReport($response, $fixture);

        $response->assertInertia(
            fn (Assert $page) => $page
                ->where(
                    'filters.is_instrument',
                    $fixture['is_instrument']
                )
                ->etc()
        );

        $this->assertEmptyReport(
            $this->getReport(
                $this->periodFilters($fixture, [
                    'is_instrument' => (int) !$fixture['is_instrument'],
                ])
            )
        );
    }

    public function test_maximum_per_page_is_allowed(): void
    {
        $fixture = $this->createHistoricalFixture();

        $response = $this->getReport(
            $this->periodFilters($fixture, [
                'per_page' => 100,
            ])
        );

        $this->assertIncomeReport($response, $fixture);

        $response->assertInertia(
            fn (Assert $page) => $page
                ->where('filters.per_page', 100)
                ->where('report.pagination.per_page', 100)
                ->etc()
        );
    }

    public function test_pagination_preserves_applied_filters(): void
    {
        $fixture = $this->createHistoricalFixture();

        $this->getReport(
            $this->periodFilters($fixture, [
                'category_id' => $fixture['category_id'],
                'search' => $fixture['material_name'],
                'is_instrument' => (int) $fixture['is_instrument'],
                'hide_inactive' => 0,
                'page' => 2,
                'per_page' => 1,
            ])
        )
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->where(
                        'filters.store_id',
                        $fixture['store_id']
                    )
                    ->where('filters.date_from', self::REPORT_DATE)
                    ->where('filters.date_to', self::REPORT_DATE)

                    ->where(
                        'filters.category_id',
                        $fixture['category_id']
                    )
                    ->where(
                        'filters.search',
                        $fixture['material_name']
                    )
                    ->where(
                        'filters.is_instrument',
                        $fixture['is_instrument']
                    )

                    ->where('filters.hide_inactive', false)
                    ->where('filters.page', 2)
                    ->where('filters.per_page', 1)

                    ->where(
                        'report.period.date_from',
                        self::REPORT_DATE
                    )
                    ->where(
                        'report.period.date_to',
                        self::REPORT_DATE
                    )

                    ->has('report.data', 0)

                    ->where('report.pagination.current_page', 2)
                    ->where('report.pagination.per_page', 1)
                    ->where('report.pagination.total', 1)
                    ->where('report.pagination.last_page', 1)

                    ->where('report.summary.materials_count', 1)
                    ->where(
                        'report.summary.materials_with_movements_count',
                        1
                    )
                    ->where(
                        'report.summary.income_cost',
                        $this->decimal('200', 2)
                    )
                    ->where(
                        'report.summary.closing_cost',
                        $this->decimal('200', 2)
                    )

                    ->etc()
            );
    }

    public function test_maximum_page_is_allowed(): void
    {
        $fixture = $this->createHistoricalFixture();

        $this->getReport(
            $this->periodFilters($fixture, [
                'page' => 2147483647,
                'per_page' => 100,
            ])
        )
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->has('report.data', 0)
                    ->where('filters.page', 2147483647)
                    ->where(
                        'report.pagination.current_page',
                        2147483647
                    )
                    ->where('report.pagination.total', 1)
                    ->where('report.pagination.last_page', 1)
                    ->where(
                        'report.summary.closing_cost',
                        $this->decimal('200', 2)
                    )
                    ->etc()
            );
    }

    public function test_report_does_not_modify_stock(): void
    {
        $fixture = $this->createHistoricalFixture();

        $this->addOutcomeMovement($fixture);

        $before = $this->stockSnapshot();

        foreach ([
                     [self::DATE_BEFORE, self::DATE_BEFORE],
                     [self::REPORT_DATE, self::REPORT_DATE],
                     [self::DATE_AFTER, self::DATE_AFTER],
                     [self::DATE_BEFORE, self::DATE_AFTER],
                 ] as [$dateFrom, $dateTo]) {
            $this->getReport(
                $this->periodFilters($fixture, [
                    'date_from' => $dateFrom,
                    'date_to' => $dateTo,
                ])
            )->assertOk();

            $this->assertStockUnchanged($before);
        }
    }
}