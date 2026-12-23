<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\StoreReportTestCase;

class StoreCriticalStockFiltersTest extends StoreReportTestCase
{
    private function createFixture(): array
    {
        $this->createReportContext();

        $token = (string) Str::uuid();

        // Матеріал із критичним залишком.
        $first = $this->createInvoicePayload();

        $storeId = (int) $first['store_id'];
        $criticalId = (int) $first['rows'][0]['product_id'];

        DB::table($this->clinicTable('materials'))
            ->where('id', $criticalId)
            ->update([
                'name' => "Composite {$token}",
            ]);

        $first['status'] = 'posted';

        $this->saveInvoice($first);

        // Матеріал без доступного залишку.
        $second = $this->createInvoicePayload();

        $outOfStockId = (int) $second['rows'][0]['product_id'];

        DB::table($this->clinicTable('materials'))
            ->where('id', $outOfStockId)
            ->update([
                'name' => "Cement {$token}",
            ]);

        // Створюємо історію надходження.
        $second['store_id'] = $storeId;
        $second['status'] = 'posted';

        $invoice = $this->saveInvoice($second);

        $this->assertSame('posted', $invoice->status);

        // Прострочені партії не входять
        // до доступного залишку.
        $updated = DB::table($this->clinicTable('store_batches'))
            ->where('store_id', $storeId)
            ->where('material_id', $outOfStockId)
            ->update([
                'expiry_date' => DB::raw('CURRENT_DATE - 1'),
            ]);

        $this->assertGreaterThan(0, $updated);

        // Інструмент із залишком ресурсу.
        $third = $this->createInvoicePayload();

        $instrumentId = (int) $third['rows'][0]['product_id'];

        DB::table($this->clinicTable('materials'))
            ->where('id', $instrumentId)
            ->update([
                'name' => "Instrument {$token}",
                'is_instrument' => true,
                'expected_uses' => 20,
                'weight' => 3,
            ]);

        $third['store_id'] = $storeId;
        $third['rows'][0]['quantity'] = 1;
        $third['rows'][0]['fact_qty'] = 3;
        $third['rows'][0]['pack_qty'] = 3;
        $third['rows'][0]['price'] = 100;
        $third['status'] = 'posted';

        $this->saveInvoice($third);

        $defaults = [
            'store_id' => $storeId,
            'min_qty' => null,
            'min_fact_qty' => null,
            'min_uses_left' => null,
            'is_monitored' => true,
            'analysis_days' => 30,
            'lead_time_days' => 7,
            'safety_days' => 3,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        DB::table($this->clinicTable('store_material_settings'))
            ->insert([
                [
                    ...$defaults,
                    'material_id' => $criticalId,
                    'min_fact_qty' => '25.0000',
                ],
                [
                    ...$defaults,
                    'material_id' => $instrumentId,
                    'min_uses_left' => '5.0000',
                ],
            ]);

        $categoryId = (int) DB::table(
            $this->clinicTable('materials')
        )
            ->where('id', $criticalId)
            ->value('category_id');

        return [
            'store_id' => $storeId,
            'critical_id' => $criticalId,
            'out_of_stock_id' => $outOfStockId,
            'instrument_id' => $instrumentId,
            'category_id' => $categoryId,
            'token' => $token,
        ];
    }

    private function reportUrl(array $filters = []): string
    {
        return route('reports.critical-stock', $filters);
    }

    private function expectedSummary(): array
    {
        return [
            'total' => 3,
            'out_of_stock' => 1,
            'critical' => 1,
            'reorder' => 0,
            'insufficient_data' => 1,
            'sufficient' => 0,
        ];
    }

    private function assertSummaryUnchanged(array $actual): void
    {
        $this->assertEquals(
            $this->expectedSummary(),
            $actual
        );
    }

    public function test_search_filters_materials_case_insensitively(): void
    {
        $fixture = $this->createFixture();

        $response = $this->getJson($this->reportUrl([
            'store_id' => $fixture['store_id'],
            'search' => 'cOmPoSiTe',
        ]));

        $response
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath(
                'data.0.material_id',
                $fixture['critical_id']
            )
            ->assertJsonPath('pagination.total', 1);

        $this->assertSummaryUnchanged(
            $response->json('summary')
        );
    }

    public function test_search_trims_whitespace(): void
    {
        $fixture = $this->createFixture();

        $this->getJson($this->reportUrl([
            'store_id' => $fixture['store_id'],
            'search' => '   Composite   ',
        ]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath(
                'data.0.material_id',
                $fixture['critical_id']
            );
    }

    public function test_search_without_matches_returns_empty_data(): void
    {
        $fixture = $this->createFixture();

        $response = $this->getJson($this->reportUrl([
            'store_id' => $fixture['store_id'],
            'search' => 'missing-' . Str::uuid(),
        ]));

        $response
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('pagination.total', 0)
            ->assertJsonPath('pagination.last_page', 1);

        $this->assertSummaryUnchanged(
            $response->json('summary')
        );
    }

    public static function statusProvider(): array
    {
        return [
            'out of stock' => [
                'out_of_stock',
                'out_of_stock_id',
                1,
            ],
            'critical' => [
                'critical',
                'critical_id',
                1,
            ],
            'reorder' => [
                'reorder',
                null,
                0,
            ],
            'insufficient data' => [
                'insufficient_data',
                'instrument_id',
                1,
            ],
            'sufficient' => [
                'sufficient',
                null,
                0,
            ],
        ];
    }

    #[DataProvider('statusProvider')]
    public function test_status_filter(
        string $status,
        ?string $fixtureKey,
        int $expectedCount
    ): void {
        $fixture = $this->createFixture();

        $response = $this->getJson($this->reportUrl([
            'store_id' => $fixture['store_id'],
            'status' => $status,
        ]));

        $response
            ->assertOk()
            ->assertJsonCount($expectedCount, 'data')
            ->assertJsonPath(
                'pagination.total',
                $expectedCount
            );

        if ($fixtureKey !== null) {
            $response
                ->assertJsonPath(
                    'data.0.material_id',
                    $fixture[$fixtureKey]
                )
                ->assertJsonPath('data.0.status', $status);
        }

        $this->assertSummaryUnchanged(
            $response->json('summary')
        );
    }

    public function test_instrument_filter_returns_only_instruments(): void
    {
        $fixture = $this->createFixture();

        $response = $this->getJson($this->reportUrl([
            'store_id' => $fixture['store_id'],
            'is_instrument' => 1,
        ]));

        $response
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath(
                'data.0.material_id',
                $fixture['instrument_id']
            )
            ->assertJsonPath('data.0.is_instrument', true)
            ->assertJsonPath('pagination.total', 1);

        $this->assertSummaryUnchanged(
            $response->json('summary')
        );
    }

    public function test_material_filter_excludes_instruments(): void
    {
        $fixture = $this->createFixture();

        $response = $this->getJson($this->reportUrl([
            'store_id' => $fixture['store_id'],
            'is_instrument' => 0,
        ]));

        $response
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('pagination.total', 2);

        $this->assertEqualsCanonicalizing(
            [
                $fixture['critical_id'],
                $fixture['out_of_stock_id'],
            ],
            array_column(
                $response->json('data'),
                'material_id'
            )
        );

        foreach ($response->json('data') as $row) {
            $this->assertFalse($row['is_instrument']);
        }

        $this->assertSummaryUnchanged(
            $response->json('summary')
        );
    }

    public function test_category_filter(): void
    {
        $fixture = $this->createFixture();

        $materialIds = [
            $fixture['critical_id'],
            $fixture['out_of_stock_id'],
            $fixture['instrument_id'],
        ];

        $expectedIds = DB::table(
            $this->clinicTable('materials')
        )
            ->whereIn('id', $materialIds)
            ->where('category_id', $fixture['category_id'])
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $response = $this->getJson($this->reportUrl([
            'store_id' => $fixture['store_id'],
            'category_id' => $fixture['category_id'],
        ]));

        $response
            ->assertOk()
            ->assertJsonCount(count($expectedIds), 'data')
            ->assertJsonPath(
                'pagination.total',
                count($expectedIds)
            );

        $this->assertEqualsCanonicalizing(
            $expectedIds,
            array_column(
                $response->json('data'),
                'material_id'
            )
        );

        foreach ($response->json('data') as $row) {
            $this->assertSame(
                $fixture['category_id'],
                $row['category_id']
            );
        }

        $this->assertSummaryUnchanged(
            $response->json('summary')
        );
    }

    public function test_nonexistent_category_returns_empty_result(): void
    {
        $fixture = $this->createFixture();

        $categoryId = (int) DB::table(
                $this->clinicTable('material_categories')
            )->max('id') + 1;

        $response = $this->getJson($this->reportUrl([
            'store_id' => $fixture['store_id'],
            'category_id' => $categoryId,
        ]));

        $response
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('pagination.total', 0);

        $this->assertSummaryUnchanged(
            $response->json('summary')
        );
    }

    public function test_combined_filters(): void
    {
        $fixture = $this->createFixture();

        $response = $this->getJson($this->reportUrl([
            'store_id' => $fixture['store_id'],
            'search' => 'Composite',
            'category_id' => $fixture['category_id'],
            'status' => 'critical',
            'is_instrument' => 0,
            'page' => 1,
            'per_page' => 1,
        ]));

        $response
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath(
                'data.0.material_id',
                $fixture['critical_id']
            )
            ->assertJsonPath('data.0.status', 'critical')
            ->assertJsonPath('data.0.is_instrument', false)
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('pagination.last_page', 1);

        $this->assertSummaryUnchanged(
            $response->json('summary')
        );
    }

    public function test_conflicting_filters_return_empty_result(): void
    {
        $fixture = $this->createFixture();

        $response = $this->getJson($this->reportUrl([
            'store_id' => $fixture['store_id'],
            'status' => 'critical',
            'is_instrument' => 1,
        ]));

        $response
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('pagination.total', 0);

        $this->assertSummaryUnchanged(
            $response->json('summary')
        );
    }

    public function test_filtered_pagination_uses_filtered_total(): void
    {
        $fixture = $this->createFixture();

        $first = $this->getJson($this->reportUrl([
            'store_id' => $fixture['store_id'],
            'is_instrument' => 0,
            'page' => 1,
            'per_page' => 1,
        ]));

        $first
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath(
                'data.0.material_id',
                $fixture['out_of_stock_id']
            )
            ->assertJsonPath('pagination.total', 2)
            ->assertJsonPath('pagination.last_page', 2);

        $second = $this->getJson($this->reportUrl([
            'store_id' => $fixture['store_id'],
            'is_instrument' => 0,
            'page' => 2,
            'per_page' => 1,
        ]));

        $second
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath(
                'data.0.material_id',
                $fixture['critical_id']
            )
            ->assertJsonPath('pagination.current_page', 2)
            ->assertJsonPath('pagination.total', 2)
            ->assertJsonPath('pagination.last_page', 2);

        $this->assertSummaryUnchanged(
            $first->json('summary')
        );

        $this->assertSummaryUnchanged(
            $second->json('summary')
        );
    }

    public function test_empty_optional_filters_are_accepted(): void
    {
        $fixture = $this->createFixture();

        $response = $this->getJson($this->reportUrl([
            'store_id' => $fixture['store_id'],
            'search' => '',
            'category_id' => '',
            'status' => '',
            'is_instrument' => '',
        ]));

        $response
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('pagination.total', 3);

        $this->assertSummaryUnchanged(
            $response->json('summary')
        );
    }

    public function test_store_id_is_required(): void
    {
        $this->createReportContext();

        $this->getJson($this->reportUrl())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('store_id');
    }

    public static function invalidFiltersProvider(): array
    {
        return [
            'store zero' => ['store_id', 0],
            'store negative' => ['store_id', -1],
            'store decimal' => ['store_id', '1.5'],
            'store string' => ['store_id', 'abc'],
            'store array' => ['store_id', [1, 2]],

            'search too long' => [
                'search',
                str_repeat('a', 256),
            ],
            'search array' => ['search', ['abc']],

            'category zero' => ['category_id', 0],
            'category negative' => ['category_id', -1],
            'category decimal' => ['category_id', '1.5'],
            'category string' => ['category_id', 'abc'],
            'category array' => ['category_id', [1, 2]],

            'unknown status' => ['status', 'unknown'],
            'numeric status' => ['status', 123],
            'status array' => ['status', ['critical']],

            'instrument invalid number' => [
                'is_instrument',
                2,
            ],
            'instrument invalid string' => [
                'is_instrument',
                'yes',
            ],
            'instrument true string' => [
                'is_instrument',
                'true',
            ],
            'instrument false string' => [
                'is_instrument',
                'false',
            ],
            'instrument array' => [
                'is_instrument',
                [1],
            ],

            'page zero' => ['page', 0],
            'page negative' => ['page', -1],
            'page decimal' => ['page', '1.5'],
            'page string' => ['page', 'abc'],
            'page too large' => ['page', 1000001],
            'page array' => ['page', [1]],

            'per page zero' => ['per_page', 0],
            'per page negative' => ['per_page', -1],
            'per page decimal' => ['per_page', '1.5'],
            'per page string' => ['per_page', 'abc'],
            'per page too large' => ['per_page', 101],
            'per page array' => ['per_page', [25]],

            'injected clinic' => ['clinic_id', 999],
            'injected filial' => ['filial_id', 999],
            'injected schema' => ['schema', 'clinic_999'],
        ];
    }

    #[DataProvider('invalidFiltersProvider')]
    public function test_invalid_filters_are_rejected(
        string $field,
        mixed $value
    ): void {
        $this->createReportContext();

        $payload = $this->createInvoicePayload();

        $filters = [
            'store_id' => (int) $payload['store_id'],
        ];

        $filters[$field] = $value;

        $this->getJson($this->reportUrl($filters))
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);
    }

    public function test_maximum_per_page_is_accepted(): void
    {
        $fixture = $this->createFixture();

        $this->getJson($this->reportUrl([
            'store_id' => $fixture['store_id'],
            'per_page' => 100,
        ]))
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('pagination.per_page', 100)
            ->assertJsonPath('pagination.total', 3)
            ->assertJsonPath('pagination.last_page', 1);
    }
}
