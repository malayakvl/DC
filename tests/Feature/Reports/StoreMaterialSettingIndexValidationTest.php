<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\StoreReportTestCase;

class StoreMaterialSettingIndexValidationTest extends StoreReportTestCase
{
    private function fixture(): array
    {
        $this->createReportContext(['store-edit']);

        $invoice = $this->createPostedInvoice();

        $storeId = (int) $invoice['store_id'];
        $materialId = (int) $invoice['rows'][0]['product_id'];

        $this->postJson(
            route('store.material-settings.save'),
            [
                'store_id' => $storeId,
                'material_id' => $materialId,
                'min_qty' => '1.0000',
                'min_fact_qty' => '5.5000',
                'min_uses_left' => null,
                'is_monitored' => true,
                'analysis_days' => 60,
                'lead_time_days' => 14,
                'safety_days' => 5,
            ]
        )->assertOk();

        return [
            'store_id' => $storeId,
            'material_id' => $materialId,
        ];
    }

    private function snapshot(): array
    {
        return [
            'settings' => DB::table(
                $this->clinicTable('store_material_settings')
            )
                ->orderBy('id')
                ->get()
                ->toArray(),

            'stock' => $this->stockSnapshot(),

            'act_material_financials' => DB::table(
                $this->clinicTable('act_material_financials')
            )
                ->orderBy('id')
                ->get()
                ->toArray(),

            'act_service_financials' => DB::table(
                $this->clinicTable('act_service_financials')
            )
                ->orderBy('id')
                ->get()
                ->toArray(),
        ];
    }

    private function url(
        int $storeId,
        array $filters = []
    ): string {
        $url = route('store.material-settings.index', [
            'storeId' => $storeId,
        ]);

        if ($filters !== []) {
            $url .= '?' . http_build_query($filters);
        }

        return $url;
    }

    private function assertRejected(
        int $storeId,
        array $filters,
        string $field
    ): void {
        $before = $this->snapshot();

        $this->getJson(
            $this->url($storeId, $filters)
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field]);

        $this->assertEquals(
            $before,
            $this->snapshot(),
            'Rejected request changed database state.'
        );
    }

    public static function invalidValues(): array
    {
        return [
            // Пошук.
            'search too long' => [
                'search', str_repeat('a', 256),
            ],
            'search array' => [
                'search', ['cement', 'composite'],
            ],

            // Матеріал.
            'zero material' => ['material_id', 0],
            'negative material' => ['material_id', -1],
            'fractional material' => ['material_id', 1.5],
            'text material' => ['material_id', 'abc'],
            'array material' => ['material_id', [1, 2]],

            // Категорія.
            'zero category' => ['category_id', 0],
            'negative category' => ['category_id', -1],
            'fractional category' => ['category_id', 1.5],
            'text category' => ['category_id', 'abc'],
            'array category' => ['category_id', [1, 2]],

            // Тип матеріалу.
            'invalid instrument integer' => [
                'is_instrument', 2,
            ],
            'negative instrument' => [
                'is_instrument', -1,
            ],
            'fractional instrument' => [
                'is_instrument', 0.5,
            ],
            'invalid instrument text' => [
                'is_instrument', 'yes',
            ],
            'instrument true string' => [
                'is_instrument', 'true',
            ],
            'instrument false string' => [
                'is_instrument', 'false',
            ],
            'instrument array' => [
                'is_instrument', [0, 1],
            ],

            // Режим моніторингу.
            'unknown monitoring mode' => [
                'monitoring_mode', 'unknown',
            ],
            'numeric monitoring mode' => [
                'monitoring_mode', 1,
            ],
            'uppercase monitoring mode' => [
                'monitoring_mode', 'AUTOMATIC',
            ],
            'array monitoring mode' => [
                'monitoring_mode', ['automatic', 'custom'],
            ],

            // Номер сторінки.
            'zero page' => ['page', 0],
            'negative page' => ['page', -1],
            'fractional page' => ['page', 1.5],
            'text page' => ['page', 'abc'],
            'array page' => ['page', [1, 2]],
            'empty page' => ['page', ''],
            'excess page' => ['page', 1000001],

            // Кількість записів на сторінці.
            'zero per page' => ['per_page', 0],
            'negative per page' => ['per_page', -1],
            'fractional per page' => ['per_page', 1.5],
            'text per page' => ['per_page', 'abc'],
            'array per page' => ['per_page', [25, 50]],
            'empty per page' => ['per_page', ''],
            'excess per page' => ['per_page', 101],

            // Підміна контексту.
            'injected clinic' => ['clinic_id', 2],
            'injected filial' => ['filial_id', 999999],
            'injected schema' => ['schema', 'clinic_2'],
            'injected store' => ['store_id', 999999],
        ];
    }

    #[DataProvider('invalidValues')]
    public function test_invalid_values_are_rejected(
        string $field,
        mixed $value
    ): void {
        $data = $this->fixture();

        $this->assertRejected(
            $data['store_id'],
            [$field => $value],
            $field
        );
    }

    public function test_optional_filters_can_be_omitted(): void
    {
        $data = $this->fixture();

        $before = $this->snapshot();

        $this->getJson(
            $this->url($data['store_id'])
        )
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath(
                'data.0.material_id',
                $data['material_id']
            )
            ->assertJsonPath(
                'data.0.monitoring_mode',
                'custom'
            )
            ->assertJsonPath('summary.total', 1)
            ->assertJsonPath('summary.automatic', 0)
            ->assertJsonPath('summary.custom', 1)
            ->assertJsonPath('summary.excluded', 0)
            ->assertJsonPath('pagination.current_page', 1)
            ->assertJsonPath('pagination.per_page', 25)
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('pagination.last_page', 1);

        $this->assertEquals(
            $before,
            $this->snapshot()
        );
    }

    public function test_nullable_filters_accept_empty_values(): void
    {
        $data = $this->fixture();

        $before = $this->snapshot();

        $this->getJson(
            $this->url($data['store_id'], [
                'search' => '',
                'material_id' => '',
                'category_id' => '',
                'is_instrument' => '',
                'monitoring_mode' => '',
            ])
        )
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath(
                'data.0.material_id',
                $data['material_id']
            )
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('summary.total', 1);

        $this->assertEquals(
            $before,
            $this->snapshot()
        );
    }

    public function test_maximum_search_length_is_accepted(): void
    {
        $data = $this->fixture();

        $before = $this->snapshot();

        $this->getJson(
            $this->url($data['store_id'], [
                'search' => str_repeat('a', 255),
            ])
        )
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('pagination.total', 0)
            ->assertJsonPath('pagination.last_page', 1)
            ->assertJsonPath('summary.total', 1);

        $this->assertEquals(
            $before,
            $this->snapshot()
        );
    }

    public function test_minimum_pagination_values_are_accepted(): void
    {
        $data = $this->fixture();

        $before = $this->snapshot();

        $this->getJson(
            $this->url($data['store_id'], [
                'page' => 1,
                'per_page' => 1,
            ])
        )
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath(
                'data.0.material_id',
                $data['material_id']
            )
            ->assertJsonPath('pagination.current_page', 1)
            ->assertJsonPath('pagination.per_page', 1)
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('pagination.last_page', 1)
            ->assertJsonPath('summary.total', 1);

        $this->assertEquals(
            $before,
            $this->snapshot()
        );
    }

    public function test_maximum_pagination_values_are_accepted(): void
    {
        $data = $this->fixture();

        $before = $this->snapshot();

        $this->getJson(
            $this->url($data['store_id'], [
                'page' => 1000000,
                'per_page' => 100,
            ])
        )
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath(
                'pagination.current_page',
                1000000
            )
            ->assertJsonPath('pagination.per_page', 100)
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('pagination.last_page', 1)
            ->assertJsonPath('summary.total', 1);

        $this->assertEquals(
            $before,
            $this->snapshot()
        );
    }

    public function test_nonexistent_category_returns_empty_result(): void
    {
        $data = $this->fixture();

        $missingId = (int) DB::table(
                $this->clinicTable('material_categories')
            )->max('id') + 1;

        $before = $this->snapshot();

        $this->getJson(
            $this->url($data['store_id'], [
                'category_id' => $missingId,
            ])
        )
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('pagination.total', 0)
            ->assertJsonPath('pagination.last_page', 1)
            ->assertJsonPath('summary.total', 1)
            ->assertJsonPath('summary.custom', 1);

        $this->assertEquals(
            $before,
            $this->snapshot()
        );
    }

    public static function validInstrumentValues(): array
    {
        return [
            'ordinary material' => [0, 1],
            'instrument' => [1, 0],
        ];
    }

    #[DataProvider('validInstrumentValues')]
    public function test_valid_instrument_values_are_accepted(
        int $value,
        int $expectedCount
    ): void {
        $data = $this->fixture();

        $before = $this->snapshot();

        $this->getJson(
            $this->url($data['store_id'], [
                'is_instrument' => $value,
            ])
        )
            ->assertOk()
            ->assertJsonCount($expectedCount, 'data')
            ->assertJsonPath(
                'pagination.total',
                $expectedCount
            )
            ->assertJsonPath('summary.total', 1);

        $this->assertEquals(
            $before,
            $this->snapshot()
        );
    }

    public static function validMonitoringModes(): array
    {
        return [
            'automatic' => ['automatic', 0],
            'custom' => ['custom', 1],
            'excluded' => ['excluded', 0],
        ];
    }

    #[DataProvider('validMonitoringModes')]
    public function test_valid_monitoring_modes_are_accepted(
        string $mode,
        int $expectedCount
    ): void {
        $data = $this->fixture();

        $before = $this->snapshot();

        $this->getJson(
            $this->url($data['store_id'], [
                'monitoring_mode' => $mode,
            ])
        )
            ->assertOk()
            ->assertJsonCount($expectedCount, 'data')
            ->assertJsonPath(
                'pagination.total',
                $expectedCount
            )
            ->assertJsonPath('summary.total', 1)
            ->assertJsonPath('summary.custom', 1);

        $this->assertEquals(
            $before,
            $this->snapshot()
        );
    }


}