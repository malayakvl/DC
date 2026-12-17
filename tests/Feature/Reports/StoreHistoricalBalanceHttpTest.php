<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\StoreReportTestCase;

class StoreHistoricalBalanceHttpTest extends StoreReportTestCase
{
    private const DATE_BEFORE = '2026-01-14';
    private const REPORT_DATE = '2026-01-15';
    private const DATE_AFTER = '2026-01-16';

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

        // Фиксируем дату движения только в тестовой транзакции.
        $updated = DB::table("{$schema}.store_movements")
            ->where('store_id', $storeId)
            ->where('material_id', $materialId)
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
            route('reports.store.balances', $filters)
        );
    }

    private function assertHistoricalReport(
        TestResponse $response,
        array $fixture,
        string $date
    ): void {
        $response
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('Report/Store/Balance')
                    ->where('filters.store_id', $fixture['store_id'])
                    ->where('filters.as_of', $date)
                    ->has('report.data', 1)
                    ->where(
                        'report.data.0.material_id',
                        $fixture['material_id']
                    )
                    ->where(
                        'report.data.0.material_name',
                        $fixture['material_name']
                    )
                    ->where(
                        'report.data.0.qty',
                        fn ($value) => bccomp(
                                (string) $value,
                                '2',
                                4
                            ) === 0
                    )
                    ->where(
                        'report.data.0.fact_qty',
                        fn ($value) => bccomp(
                                (string) $value,
                                '20',
                                4
                            ) === 0
                    )
                    ->where(
                        'report.data.0.cost_left',
                        fn ($value) => bccomp(
                                (string) $value,
                                '200',
                                2
                            ) === 0
                    )
                    ->where('report.summary.materials_count', 1)
                    ->where(
                        'report.summary.cost_total',
                        fn ($value) => bccomp(
                                (string) $value,
                                '200',
                                2
                            ) === 0
                    )
                    ->where('report.pagination.total', 1)
            );
    }

    public function test_report_without_date_returns_current_balances(): void
    {
        $fixture = $this->createHistoricalFixture();

        $expected = $this->generateBalanceReport(
            $fixture['store_id']
        );

        // Нормализуем ожидаемый результат так же,
        // как при JSON-сериализации HTTP-ответа.
        $expected = json_decode(
            json_encode($expected, JSON_THROW_ON_ERROR),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $this->getReport([
            'store_id' => $fixture['store_id'],
        ])
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('Report/Store/Balance')
                    ->where('filters.as_of', null)
                    ->where('report', $expected)
                    ->etc()
            );
    }

    public function test_report_returns_balances_on_selected_date(): void
    {
        $fixture = $this->createHistoricalFixture();

        $response = $this->getReport([
            'store_id' => $fixture['store_id'],
            'as_of' => self::REPORT_DATE,
        ]);

        $this->assertHistoricalReport(
            $response,
            $fixture,
            self::REPORT_DATE
        );
    }

    public function test_report_before_first_income_is_empty(): void
    {
        $fixture = $this->createHistoricalFixture();

        $this->getReport([
            'store_id' => $fixture['store_id'],
            'as_of' => self::DATE_BEFORE,
        ])
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('Report/Store/Balance')
                    ->where('filters.as_of', self::DATE_BEFORE)
                    ->has('report.data', 0)
                    ->where('report.summary.materials_count', 0)
                    ->where('report.summary.cost_total', 0)
                    ->where('report.pagination.total', 0)
                    ->where('report.pagination.last_page', 1)
            );
    }

    public function test_report_after_income_preserves_balances(): void
    {
        $fixture = $this->createHistoricalFixture();

        $response = $this->getReport([
            'store_id' => $fixture['store_id'],
            'as_of' => self::DATE_AFTER,
        ]);

        $this->assertHistoricalReport(
            $response,
            $fixture,
            self::DATE_AFTER
        );
    }

    public function test_historical_report_supports_category_filter(): void
    {
        $fixture = $this->createHistoricalFixture();

        $response = $this->getReport([
            'store_id' => $fixture['store_id'],
            'as_of' => self::REPORT_DATE,
            'category_id' => $fixture['category_id'],
        ]);

        $this->assertHistoricalReport(
            $response,
            $fixture,
            self::REPORT_DATE
        );

        $response->assertInertia(
            fn (Assert $page) => $page
                ->where(
                    'filters.category_id',
                    $fixture['category_id']
                )
                ->etc()
        );
    }

    public function test_historical_report_supports_search(): void
    {
        $fixture = $this->createHistoricalFixture();

        $search = mb_strtoupper(
            $fixture['material_name']
        );

        $response = $this->getReport([
            'store_id' => $fixture['store_id'],
            'as_of' => self::REPORT_DATE,
            'search' => '  ' . $search . '  ',
        ]);

        $this->assertHistoricalReport(
            $response,
            $fixture,
            self::REPORT_DATE
        );

        $response->assertInertia(
            fn (Assert $page) => $page
                ->where('filters.search', $search)
                ->etc()
        );
    }

    public function test_historical_report_supports_material_type_filter(): void
    {
        $fixture = $this->createHistoricalFixture();

        $response = $this->getReport([
            'store_id' => $fixture['store_id'],
            'as_of' => self::REPORT_DATE,
            'is_instrument' => (int) $fixture['is_instrument'],
        ]);

        $this->assertHistoricalReport(
            $response,
            $fixture,
            self::REPORT_DATE
        );

        $this->getReport([
            'store_id' => $fixture['store_id'],
            'as_of' => self::REPORT_DATE,
            'is_instrument' => (int) !$fixture['is_instrument'],
        ])
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->has('report.data', 0)
                    ->where('report.summary.materials_count', 0)
                    ->etc()
            );
    }

    public function test_historical_report_preserves_date_during_pagination(): void
    {
        $fixture = $this->createHistoricalFixture();

        $this->getReport([
            'store_id' => $fixture['store_id'],
            'as_of' => self::REPORT_DATE,
            'page' => 2,
            'per_page' => 1,
        ])
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->where('filters.as_of', self::REPORT_DATE)
                    ->where('filters.page', 2)
                    ->where('filters.per_page', 1)
                    ->has('report.data', 0)
                    ->where('report.pagination.current_page', 2)
                    ->where('report.pagination.total', 1)
                    ->where('report.pagination.last_page', 1)
                    ->where('report.summary.materials_count', 1)
                    ->where(
                        'report.summary.cost_total',
                        fn ($value) => bccomp(
                                (string) $value,
                                '200',
                                2
                            ) === 0
                    )
                    ->etc()
            );
    }

    public static function invalidDates(): array
    {
        return [
            'invalid format' => ['15.01.2026'],
            'impossible date' => ['2026-02-30'],
            'infinity' => ['infinity'],
            'array' => [['2026-01-15']],
            'datetime instead of date' => [
                '2026-01-15 10:00:00',
            ],
        ];
    }

    #[DataProvider('invalidDates')]
    public function test_invalid_report_date_is_rejected(
        mixed $date
    ): void {
        $fixture = $this->createHistoricalFixture();

        $before = $this->stockSnapshot();

        $this->getJson(
            route('reports.store.balances', [
                'store_id' => $fixture['store_id'],
                'as_of' => $date,
            ])
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['as_of']);

        $this->assertStockUnchanged($before);
    }

    public function test_future_report_date_is_rejected(): void
    {
        $fixture = $this->createHistoricalFixture();

        $before = $this->stockSnapshot();

        $tomorrow = now('Europe/Kyiv')
            ->addDay()
            ->toDateString();

        $this->getJson(
            route('reports.store.balances', [
                'store_id' => $fixture['store_id'],
                'as_of' => $tomorrow,
            ])
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['as_of']);

        $this->assertStockUnchanged($before);
    }

    public function test_historical_report_does_not_modify_stock(): void
    {
        $fixture = $this->createHistoricalFixture();

        $before = $this->stockSnapshot();

        foreach ([
                     self::DATE_BEFORE,
                     self::REPORT_DATE,
                     self::DATE_AFTER,
                 ] as $date) {
            $this->getReport([
                'store_id' => $fixture['store_id'],
                'as_of' => $date,
            ])->assertOk();

            $this->assertStockUnchanged($before);
        }
    }
}