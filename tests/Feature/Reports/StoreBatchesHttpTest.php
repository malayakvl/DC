<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\StoreReportTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class StoreBatchesHttpTest extends StoreReportTestCase
{
    private const DATE_BEFORE = '2026-01-14';
    private const REPORT_DATE = '2026-01-15';
    private const DATE_AFTER = '2026-01-16';

    public static function invalidFiltersProvider(): array
    {
        return [
            // Склад.
            'store zero' => ['store_id', 0],
            'store negative' => ['store_id', -1],
            'store string' => ['store_id', 'abc'],
            'store array' => ['store_id', [1]],
            'store overflow' => [
                'store_id',
                '9223372036854775808',
            ],

            // Категория.
            'category zero' => ['category_id', 0],
            'category negative' => ['category_id', -1],
            'category string' => ['category_id', 'abc'],
            'category array' => ['category_id', [1]],
            'category overflow' => [
                'category_id',
                '9223372036854775808',
            ],

            // Поставщик.
            'supplier zero' => ['supplier_id', 0],
            'supplier negative' => ['supplier_id', -1],
            'supplier string' => ['supplier_id', 'abc'],
            'supplier array' => ['supplier_id', [1]],
            'supplier overflow' => [
                'supplier_id',
                '9223372036854775808',
            ],

            // Поиск.
            'search array' => ['search', ['material']],
            'search too long' => [
                'search',
                str_repeat('a', 256),
            ],

            // Тип материала.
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

            // Срок годности.
            'expiry unknown' => [
                'expiry_status',
                'unknown',
            ],
            'expiry number' => [
                'expiry_status',
                123,
            ],
            'expiry array' => [
                'expiry_status',
                ['expired'],
            ],

            // Скрытие нулевых остатков.
            'hide zero invalid string' => [
                'hide_zero',
                'abc',
            ],
            'hide zero invalid number' => [
                'hide_zero',
                2,
            ],
            'hide zero array' => [
                'hide_zero',
                [1],
            ],

            // Пагинация.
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

            // Историческая дата.
            'date invalid format' => [
                'as_of',
                '15.01.2026',
            ],
            'date impossible' => [
                'as_of',
                '2026-02-30',
            ],
            'date infinity' => [
                'as_of',
                'infinity',
            ],
            'date negative infinity' => [
                'as_of',
                '-infinity',
            ],
            'date array' => [
                'as_of',
                ['2026-01-15'],
            ],
            'date datetime' => [
                'as_of',
                '2026-01-15 10:00:00',
            ],
        ];
    }

    #[DataProvider('invalidFiltersProvider')]
    public function test_invalid_filters_are_rejected(
        string $field,
        mixed $value
    ): void {
        $fixture = $this->createHistoricalFixture();

        $before = $this->stockSnapshot();

        $filters = array_replace(
            [
                'store_id' => $fixture['store_id'],
            ],
            [
                $field => $value,
            ]
        );

        $this->getJson(
            route('reports.store.batches', $filters)
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field]);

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
            route('reports.store.batches', [
                'store_id' => $fixture['store_id'],
                'as_of' => $tomorrow,
            ])
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['as_of']);

        $this->assertStockUnchanged($before);
    }

    public function test_today_is_allowed_as_report_date(): void
    {
        $fixture = $this->createHistoricalFixture();

        $today = now('Europe/Kyiv')->toDateString();

        $response = $this->getReport([
            'store_id' => $fixture['store_id'],
            'as_of' => $today,
        ]);

        $this->assertBatchReport(
            $response,
            $fixture,
            $today
        );

        $response->assertInertia(
            fn (Assert $page) => $page
                ->where('report.report_date', $today)
                ->etc()
        );
    }

    public function test_maximum_per_page_is_allowed(): void
    {
        $fixture = $this->createHistoricalFixture();

        $response = $this->getReport([
            'store_id' => $fixture['store_id'],
            'per_page' => 100,
        ]);

        $this->assertBatchReport(
            $response,
            $fixture
        );

        $response->assertInertia(
            fn (Assert $page) => $page
                ->where('filters.per_page', 100)
                ->where('report.pagination.per_page', 100)
                ->where('report.pagination.total', 1)
                ->where('report.pagination.last_page', 1)
                ->etc()
        );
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
            'supplier_id' => (int) $batch->supplier_id,
            'invoice_id' => (int) $batch->invoice_id,
        ];
    }

    private function getReport(
        array $filters = []
    ): TestResponse {
        return $this->get(
            route('reports.store.batches', $filters)
        );
    }

    private function assertBatchReport(
        TestResponse $response,
        array $fixture,
        ?string $date = null
    ): void {
        $response
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('Report/Store/Batches', false)

                    ->where(
                        'filters.store_id',
                        $fixture['store_id']
                    )

                    ->where('filters.as_of', $date)

                    ->has('report.data', 1)

                    ->where(
                        'report.data.0.batch_id',
                        $fixture['batch_id']
                    )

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
                        'report.data.0.supplier_id',
                        $fixture['supplier_id']
                    )

                    ->where(
                        'report.data.0.invoice_id',
                        $fixture['invoice_id']
                    )

                    ->where(
                        'report.data.0.source_type',
                        'income'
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
                        'report.data.0.qty_left',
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
                        'report.data.0.fact_qty_left',
                        fn ($value) => bccomp(
                                (string) $value,
                                '20',
                                4
                            ) === 0
                    )

                    ->where(
                        'report.data.0.cost_total',
                        fn ($value) => bccomp(
                                (string) $value,
                                '200',
                                2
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

                    ->where(
                        'report.data.0.is_active',
                        true
                    )

                    ->where(
                        'report.summary.batches_count',
                        1
                    )

                    ->where(
                        'report.summary.materials_count',
                        1
                    )

                    ->where(
                        'report.summary.active_batches_count',
                        1
                    )

                    ->where(
                        'report.summary.zero_batches_count',
                        0
                    )

                    ->where(
                        'report.summary.cost_total',
                        fn ($value) => bccomp(
                                (string) $value,
                                '200',
                                2
                            ) === 0
                    )

                    ->where(
                        'report.summary.initial_cost_total',
                        fn ($value) => bccomp(
                                (string) $value,
                                '200',
                                2
                            ) === 0
                    )

                    ->where('report.pagination.total', 1)

                    ->etc()
            );
    }

    public function test_report_returns_current_batches(): void
    {
        $fixture = $this->createHistoricalFixture();

        $response = $this->getReport([
            'store_id' => $fixture['store_id'],
        ]);

        $this->assertBatchReport(
            $response,
            $fixture
        );

        $response->assertInertia(
            fn (Assert $page) => $page
                ->where(
                    'report.report_date',
                    now('Europe/Kyiv')->toDateString()
                )
                ->where('filters.hide_zero', true)
                ->where('filters.page', 1)
                ->where('filters.per_page', 25)
                ->where('filters.category_id', null)
                ->where('filters.supplier_id', null)
                ->where('filters.expiry_status', null)
                ->where('filters.is_instrument', null)
                ->where('filters.search', '')
                ->etc()
        );
    }

    public function test_report_returns_batches_on_selected_date(): void
    {
        $fixture = $this->createHistoricalFixture();

        $response = $this->getReport([
            'store_id' => $fixture['store_id'],
            'as_of' => self::REPORT_DATE,
        ]);

        $this->assertBatchReport(
            $response,
            $fixture,
            self::REPORT_DATE
        );

        $response->assertInertia(
            fn (Assert $page) => $page
                ->where(
                    'report.report_date',
                    self::REPORT_DATE
                )
                ->etc()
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
                    ->component('Report/Store/Batches', false)

                    ->where(
                        'filters.as_of',
                        self::DATE_BEFORE
                    )

                    ->where(
                        'report.report_date',
                        self::DATE_BEFORE
                    )

                    ->has('report.data', 0)

                    ->where('report.summary.batches_count', 0)
                    ->where('report.summary.materials_count', 0)
                    ->where('report.summary.active_batches_count', 0)
                    ->where('report.summary.cost_total', 0)
                    ->where('report.summary.initial_cost_total', 0)
                    ->where('report.pagination.total', 0)
                    ->where('report.pagination.last_page', 1)

                    ->etc()
            );
    }

    public function test_report_after_income_preserves_batches(): void
    {
        $fixture = $this->createHistoricalFixture();

        $response = $this->getReport([
            'store_id' => $fixture['store_id'],
            'as_of' => self::DATE_AFTER,
        ]);

        $this->assertBatchReport(
            $response,
            $fixture,
            self::DATE_AFTER
        );
    }

    public function test_report_returns_filter_dictionaries(): void
    {
        $fixture = $this->createHistoricalFixture();

        $this->getReport([
            'store_id' => $fixture['store_id'],
        ])
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('Report/Store/Batches', false)

                    ->has('stores')
                    ->has('categories')
                    ->has('suppliers')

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

                    ->where(
                        'suppliers',
                        fn ($suppliers) => collect($suppliers)
                            ->contains(
                                fn ($supplier) =>
                                    (int) $supplier['id']
                                    === $fixture['supplier_id']
                            )
                    )

                    ->etc()
            );
    }

    public function test_report_does_not_modify_stock(): void
    {
        $fixture = $this->createHistoricalFixture();

        $before = $this->stockSnapshot();

        foreach ([
                     null,
                     self::DATE_BEFORE,
                     self::REPORT_DATE,
                     self::DATE_AFTER,
                 ] as $date) {
            $filters = [
                'store_id' => $fixture['store_id'],
            ];

            if ($date !== null) {
                $filters['as_of'] = $date;
            }

            $this->getReport($filters)->assertOk();

            $this->assertStockUnchanged($before);
        }
    }

    public function test_report_supports_category_filter(): void
    {
        $fixture = $this->createHistoricalFixture();

        $response = $this->getReport([
            'store_id' => $fixture['store_id'],
            'as_of' => self::REPORT_DATE,
            'category_id' => $fixture['category_id'],
        ]);

        $this->assertBatchReport(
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

    public function test_report_supports_material_search(): void
    {
        $fixture = $this->createHistoricalFixture();

        $search = mb_strtoupper($fixture['material_name']);

        $response = $this->getReport([
            'store_id' => $fixture['store_id'],
            'as_of' => self::REPORT_DATE,
            'search' => '  ' . $search . '  ',
        ]);

        $this->assertBatchReport(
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

    public function test_report_supports_material_type_filter(): void
    {
        $fixture = $this->createHistoricalFixture();

        $response = $this->getReport([
            'store_id' => $fixture['store_id'],
            'is_instrument' => (int) $fixture['is_instrument'],
        ]);

        $this->assertBatchReport($response, $fixture);

        $response->assertInertia(
            fn (Assert $page) => $page
                ->where(
                    'filters.is_instrument',
                    $fixture['is_instrument']
                )
                ->etc()
        );

        $this->getReport([
            'store_id' => $fixture['store_id'],
            'is_instrument' => (int) !$fixture['is_instrument'],
        ])
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->where(
                        'filters.is_instrument',
                        !$fixture['is_instrument']
                    )
                    ->has('report.data', 0)
                    ->where('report.summary.batches_count', 0)
                    ->where('report.summary.cost_total', 0)
                    ->etc()
            );
    }

    public function test_report_supports_supplier_filter(): void
    {
        $fixture = $this->createHistoricalFixture();

        $response = $this->getReport([
            'store_id' => $fixture['store_id'],
            'as_of' => self::REPORT_DATE,
            'supplier_id' => $fixture['supplier_id'],
        ]);

        $this->assertBatchReport(
            $response,
            $fixture,
            self::REPORT_DATE
        );

        $response->assertInertia(
            fn (Assert $page) => $page
                ->where(
                    'filters.supplier_id',
                    $fixture['supplier_id']
                )
                ->etc()
        );

        $this->getReport([
            'store_id' => $fixture['store_id'],
            'supplier_id' => PHP_INT_MAX,
        ])
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->has('report.data', 0)
                    ->where('report.summary.batches_count', 0)
                    ->where('report.summary.cost_total', 0)
                    ->etc()
            );
    }

    public function test_report_supports_expiry_status_filter(): void
    {
        $fixture = $this->createHistoricalFixture();

        $schema = $this->clinicSchema();

        $cases = [
            ['2026-01-14', 'expired'],
            ['2026-02-14', 'expiring'],
            ['2026-02-15', 'valid'],
            [null, 'no_expiry'],
        ];

        foreach ($cases as [$expiryDate, $status]) {
            DB::table("{$schema}.store_batches")
                ->where('id', $fixture['batch_id'])
                ->update([
                    'expiry_date' => $expiryDate,
                ]);

            $response = $this->getReport([
                'store_id' => $fixture['store_id'],
                'as_of' => self::REPORT_DATE,
                'expiry_status' => $status,
            ]);

            $this->assertBatchReport(
                $response,
                $fixture,
                self::REPORT_DATE
            );

            $response->assertInertia(
                fn (Assert $page) => $page
                    ->where('filters.expiry_status', $status)
                    ->where('report.data.0.expiry_status', $status)
                    ->where('report.data.0.expiry_date', $expiryDate)
                    ->etc()
            );

            $oppositeStatus = $status === 'expired'
                ? 'valid'
                : 'expired';

            $this->getReport([
                'store_id' => $fixture['store_id'],
                'as_of' => self::REPORT_DATE,
                'expiry_status' => $oppositeStatus,
            ])
                ->assertOk()
                ->assertInertia(
                    fn (Assert $page) => $page
                        ->where(
                            'filters.expiry_status',
                            $oppositeStatus
                        )
                        ->has('report.data', 0)
                        ->where('report.summary.batches_count', 0)
                        ->where('report.summary.cost_total', 0)
                        ->etc()
                );
        }
    }

    public function test_report_supports_hide_zero_filter(): void
    {
        $fixture = $this->createHistoricalFixture();

        $schema = $this->clinicSchema();

        DB::table("{$schema}.store_batches")
            ->where('id', $fixture['batch_id'])
            ->update([
                'qty_left' => 0,
                'fact_qty_left' => 0,
                'cost_left' => 0,
            ]);

        $this->getReport([
            'store_id' => $fixture['store_id'],
        ])
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->where('filters.hide_zero', true)
                    ->has('report.data', 0)
                    ->where('report.summary.batches_count', 0)
                    ->etc()
            );

        $this->getReport([
            'store_id' => $fixture['store_id'],
            'hide_zero' => 0,
        ])
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->where('filters.hide_zero', false)
                    ->has('report.data', 1)
                    ->where(
                        'report.data.0.batch_id',
                        $fixture['batch_id']
                    )
                    ->where('report.data.0.is_active', false)
                    ->where('report.summary.batches_count', 1)
                    ->where('report.summary.active_batches_count', 0)
                    ->where('report.summary.zero_batches_count', 1)
                    ->where('report.summary.cost_total', 0)
                    ->where(
                        'report.summary.initial_cost_total',
                        fn ($value) => bccomp(
                                (string) $value,
                                '200',
                                2
                            ) === 0
                    )
                    ->etc()
            );
    }

    public function test_pagination_preserves_applied_filters(): void
    {
        $fixture = $this->createHistoricalFixture();

        $schema = $this->clinicSchema();

        DB::table("{$schema}.store_batches")
            ->where('id', $fixture['batch_id'])
            ->update([
                'expiry_date' => '2026-02-14',
            ]);

        $this->getReport([
            'store_id' => $fixture['store_id'],
            'as_of' => self::REPORT_DATE,
            'category_id' => $fixture['category_id'],
            'search' => $fixture['material_name'],
            'is_instrument' => (int) $fixture['is_instrument'],
            'supplier_id' => $fixture['supplier_id'],
            'expiry_status' => 'expiring',
            'hide_zero' => 0,
            'page' => 2,
            'per_page' => 1,
        ])
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->where(
                        'filters.store_id',
                        $fixture['store_id']
                    )
                    ->where('filters.as_of', self::REPORT_DATE)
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
                    ->where(
                        'filters.supplier_id',
                        $fixture['supplier_id']
                    )
                    ->where('filters.expiry_status', 'expiring')
                    ->where('filters.hide_zero', false)
                    ->where('filters.page', 2)
                    ->where('filters.per_page', 1)

                    ->where(
                        'report.report_date',
                        self::REPORT_DATE
                    )

                    ->has('report.data', 0)

                    ->where('report.pagination.current_page', 2)
                    ->where('report.pagination.per_page', 1)
                    ->where('report.pagination.total', 1)
                    ->where('report.pagination.last_page', 1)

                    ->where('report.summary.batches_count', 1)
                    ->where('report.summary.active_batches_count', 1)
                    ->where('report.summary.expiring_batches_count', 1)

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
}