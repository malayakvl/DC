<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\StoreReportTestCase;

class StoreInstrumentResourceAccessTest extends StoreReportTestCase
{
    private const REPORT_ROUTE = 'reports.store.instrument-resource';

    private const DETAILS_ROUTE = 'reports.store.instrument-resource.details';

    private const AS_OF = '2026-01-16';

    // --------------------------------------------------
    // Helpers
    // --------------------------------------------------

    private function createStoreFixture(): array
    {
        $payload = $this->createInvoicePayload();

        return [
            'store_id' => (int) $payload['store_id'],
            'material_id' => (int) $payload['rows'][0]['product_id'],
        ];
    }

    private function requestEndpoint(
        string $endpoint,
        array $params = []
    ): TestResponse {
        $params = array_merge([
            'as_of' => self::AS_OF,
        ], $params);

        if ($endpoint === self::DETAILS_ROUTE) {
            return $this->getJson(
                route($endpoint, $params)
            );
        }

        return $this->get(
            route($endpoint, $params)
        );
    }

    private function assertEmptyReport(
        TestResponse $response,
        string $endpoint,
        array $fixture
    ): void {
        $response->assertOk();

        if ($endpoint === self::DETAILS_ROUTE) {
            $response
                ->assertJsonPath('store_id', $fixture['store_id'])
                ->assertJsonPath('material_id', $fixture['material_id']);
            $report = $response->json();
        } else {
            $response->assertInertia(
                fn (Assert $page) => $page
                    ->component('Report/Store/InstrumentResource', false)
                    ->where('filters.store_id', $fixture['store_id'])
                    ->where('filters.as_of', self::AS_OF)
                    ->etc()
            );
            $report = $response->viewData('page')['props']['report'];
        }

        $this->assertSame(self::AS_OF, $report['report_date']);
        $this->assertSame([], $report['data']);
        $this->assertSame(0, $report['pagination']['total']);
        $this->assertSame(1, $report['pagination']['last_page']);
        $fields = [
            'batches_count', 'active_batches_count', 'new_batches_count',
            'working_batches_count', 'low_resource_batches_count',
            'fully_depreciated_batches_count', 'depleted_batches_count',
            'unknown_batches_count', 'qty_left', 'fact_qty_left',
            'uses_total', 'uses_consumed', 'uses_written_off', 'uses_left',
            'cost_total', 'consumed_cost', 'written_off_cost', 'cost_left',
        ];

        if ($endpoint === self::DETAILS_ROUTE) {
            $fields[] = 'qty';
            $fields[] = 'fact_qty';
        } else {
            $fields[] = 'materials_count';
        }

        $this->assertCount(count($fields), $report['summary']);
        foreach ($fields as $field) {
            $this->assertArrayHasKey($field, $report['summary']);
            $this->assertNotNull($report['summary'][$field]);
            $this->assertSame(0, bccomp((string) $report['summary'][$field], '0', 4));
        }
    }

    // --------------------------------------------------
    // Data providers
    // --------------------------------------------------

    public static function endpointsProvider(): array
    {
        return [
            'instrument resource report' => [
                self::REPORT_ROUTE,
            ],

            'instrument resource details' => [
                self::DETAILS_ROUTE,
            ],
        ];
    }

    public static function allowedPermissionsProvider(): array
    {
        return [
            'view permissions' => [
                ['report-view', 'store-view'],
            ],

            'full permissions' => [
                ['report-all', 'store-all'],
            ],

            'report view and store all' => [
                ['report-view', 'store-all'],
            ],

            'report all and store view' => [
                ['report-all', 'store-view'],
            ],
        ];
    }

    public static function deniedPermissionsProvider(): array
    {
        return [
            'without report permission' => [
                ['store-view'],
            ],

            'without store permission' => [
                ['report-view'],
            ],

            'without both permissions' => [
                [],
            ],

            'store all without report permission' => [
                ['store-all'],
            ],

            'report all without store permission' => [
                ['report-all'],
            ],
        ];
    }

    public static function allowedEndpointPermissionsProvider(): array
    {
        $cases = [];

        foreach (self::endpointsProvider() as $endpointName => [$endpoint]) {
            foreach (
                self::allowedPermissionsProvider()
                as $permissionName => [$permissions]
            ) {
                $cases[
                "{$endpointName}: {$permissionName}"
                ] = [
                    $endpoint,
                    $permissions,
                ];
            }
        }

        return $cases;
    }

    public static function deniedEndpointPermissionsProvider(): array
    {
        $cases = [];

        foreach (self::endpointsProvider() as $endpointName => [$endpoint]) {
            foreach (
                self::deniedPermissionsProvider()
                as $permissionName => [$permissions]
            ) {
                $cases[
                "{$endpointName}: {$permissionName}"
                ] = [
                    $endpoint,
                    $permissions,
                ];
            }
        }

        return $cases;
    }

    // --------------------------------------------------
    // Allowed permissions
    // --------------------------------------------------

    #[DataProvider('allowedEndpointPermissionsProvider')]
    public function test_user_with_required_permissions_can_view_endpoint(
        string $endpoint,
        array $permissions
    ): void {
        $this->createClinicContext($permissions);

        $fixture = $this->createStoreFixture();

        $response = $this->requestEndpoint(
            $endpoint,
            $fixture
        );

        $this->assertEmptyReport(
            $response,
            $endpoint,
            $fixture
        );
    }

    // --------------------------------------------------
    // Denied permissions
    // --------------------------------------------------

    #[DataProvider('deniedEndpointPermissionsProvider')]
    public function test_user_without_required_permissions_cannot_view_endpoint(
        string $endpoint,
        array $permissions
    ): void {
        $this->createClinicContext($permissions);

        $fixture = $this->createStoreFixture();

        $this->requestEndpoint(
            $endpoint,
            $fixture
        )->assertForbidden();
    }

    #[DataProvider('deniedPermissionsProvider')]
    public function test_user_without_required_permissions_cannot_open_report_without_store(
        array $permissions
    ): void {
        $this->createClinicContext($permissions);

        $this->requestEndpoint(
            self::REPORT_ROUTE
        )->assertForbidden();
    }

    // --------------------------------------------------
    // Authentication
    // --------------------------------------------------

    #[DataProvider('endpointsProvider')]
    public function test_guest_cannot_view_endpoint(
        string $endpoint
    ): void {
        $this->getJson(
            route($endpoint, [
                'store_id' => 1,
                'material_id' => 1,
                'as_of' => self::AS_OF,
            ])
        )->assertUnauthorized();
    }

    // --------------------------------------------------
    // Store authorization
    // --------------------------------------------------

    #[DataProvider('endpointsProvider')]
    public function test_nonexistent_store_is_forbidden(
        string $endpoint
    ): void {
        $this->createReportContext();

        $fixture = $this->createStoreFixture();

        $this->requestEndpoint(
            $endpoint,
            [
                'store_id' => PHP_INT_MAX,
                'material_id' => $fixture['material_id'],
            ]
        )->assertForbidden();
    }

    // --------------------------------------------------
    // Clinic owner permissions
    // --------------------------------------------------

    #[DataProvider('endpointsProvider')]
    public function test_owner_without_report_permission_is_forbidden(
        string $endpoint
    ): void {
        $this->createClinicContext([
            'store-all',
        ]);

        DB::table('core.clinics')
            ->where('id', $this->clinicId)
            ->update([
                'user_id' => $this->clinicUser->id,
            ]);

        $fixture = $this->createStoreFixture();

        $this->requestEndpoint(
            $endpoint,
            $fixture
        )->assertForbidden();
    }

    #[DataProvider('endpointsProvider')]
    public function test_owner_without_store_permission_is_forbidden(
        string $endpoint
    ): void {
        $this->createClinicContext([
            'report-all',
        ]);

        DB::table('core.clinics')
            ->where('id', $this->clinicId)
            ->update([
                'user_id' => $this->clinicUser->id,
            ]);

        $fixture = $this->createStoreFixture();

        $this->requestEndpoint(
            $endpoint,
            $fixture
        )->assertForbidden();
    }

    #[DataProvider('endpointsProvider')]
    public function test_owner_with_required_permissions_can_view_endpoint(
        string $endpoint
    ): void {
        $this->createClinicContext([
            'report-all',
            'store-all',
        ]);

        DB::table('core.clinics')
            ->where('id', $this->clinicId)
            ->update([
                'user_id' => $this->clinicUser->id,
            ]);

        $fixture = $this->createStoreFixture();

        $response = $this->requestEndpoint(
            $endpoint,
            $fixture
        );

        $this->assertEmptyReport(
            $response,
            $endpoint,
            $fixture
        );
    }

    // --------------------------------------------------
    // Clinic membership
    // --------------------------------------------------

    #[DataProvider('endpointsProvider')]
    public function test_user_without_clinic_membership_is_forbidden(
        string $endpoint
    ): void {
        $this->createReportContext([
            'report-all',
            'store-all',
        ]);

        $payload = $this->createPostedInvoice();

        DB::table('core.clinic_user')
            ->where('clinic_id', $this->clinicId)
            ->where('user_id', $this->clinicUser->id)
            ->delete();

        $this->requestEndpoint(
            $endpoint,
            [
                'store_id' => (int) $payload['store_id'],
                'material_id' => (int) $payload['rows'][0]['product_id'],
            ]
        )->assertForbidden();
    }

    // --------------------------------------------------
    // Client-supplied tenant context
    // --------------------------------------------------

    #[DataProvider('endpointsProvider')]
    public function test_endpoint_ignores_client_supplied_tenant_context(
        string $endpoint
    ): void {
        $this->createReportContext();

        $this->assertSame('dentalcare_test', DB::connection()->getDatabaseName());
        $this->assertGreaterThan(0, DB::transactionLevel());

        $payload = $this->createInvoicePayload();
        $storeId = (int) $payload['store_id'];
        $materialId = (int) $payload['rows'][0]['product_id'];

        DB::table($this->clinicTable('materials'))
            ->where('id', $materialId)
            ->update(['is_instrument' => true, 'expected_uses' => 20, 'weight' => 3]);

        $payload['rows'][0] = array_replace($payload['rows'][0], [
            'quantity' => 1, 'fact_qty' => 3, 'pack_qty' => 3, 'price' => 100,
        ]);
        $payload['status'] = 'posted';
        $this->assertSame('posted', $this->saveInvoice($payload)->status);

        $movements = DB::table($this->clinicTable('store_movements'))
            ->where('store_id', $storeId)->where('material_id', $materialId)
            ->where('document_type', 'income');
        $this->assertSame(3, $movements->update(['created_at' => '2026-01-15 12:00:00']));

        $batches = DB::table($this->clinicTable('store_batches'))
            ->where('store_id', $storeId)->where('material_id', $materialId);
        $this->assertSame(3, $batches->update(['arrived_at' => '2026-01-15']));
        $batchIds = $batches->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();

        $params = ['store_id' => $storeId, 'material_id' => $materialId];
        $maliciousContext = [
            'clinic_id' => 999999, 'filial_id' => 999999,
            'schema' => 'core', 'p_schema' => 'public',
        ];
        $baseline = $this->requestEndpoint($endpoint, $params)->assertOk();
        $response = $this->requestEndpoint($endpoint, array_merge($params, $maliciousContext))->assertOk();

        if ($endpoint === self::DETAILS_ROUTE) {
            $response->assertJsonPath('store_id', $storeId)
                ->assertJsonPath('material_id', $materialId)
                ->assertJsonCount(3, 'data');
            foreach (array_keys($maliciousContext) as $field) {
                $response->assertJsonMissingPath($field);
            }
            $report = $response->json();
            $this->assertSame($baseline->json(), $report);
            $this->assertSame($batchIds, array_map(fn ($row) => (int) $row['batch_id'], $report['data']));
        } else {
            $response->assertInertia(fn (Assert $page) => $page
                ->component('Report/Store/InstrumentResource', false)
                ->where('filters.store_id', $storeId)
                ->has('report.data', 1)
                ->where('report.data.0.store_id', $storeId)
                ->where('report.data.0.material_id', $materialId)
                ->where('report.summary.materials_count', 1)
                ->missing('filters.clinic_id')->missing('filters.filial_id')
                ->missing('filters.schema')->missing('filters.p_schema')->etc());
            $baselineProps = $baseline->viewData('page')['props'];
            $responseProps = $response->viewData('page')['props'];
            $this->assertSame($baselineProps['report'], $responseProps['report']);
            $this->assertSame($baselineProps['filters'], $responseProps['filters']);
            $this->assertEquals($baselineProps['stores'], $responseProps['stores']);
            $this->assertEquals($baselineProps['categories'], $responseProps['categories']);
            $report = $responseProps['report'];
        }

        $this->assertSame(self::AS_OF, $report['report_date']);
        foreach ($report['data'] as $row) {
            $this->assertEquals($storeId, $row['store_id']);
            $this->assertEquals($materialId, $row['material_id']);
        }
        foreach ([
            'batches_count' => '3', 'active_batches_count' => '3',
            'new_batches_count' => '3', 'uses_total' => '60',
            'fact_qty_left' => '3', 'fully_depreciated_batches_count' => '0',
            'uses_left' => '60', 'uses_consumed' => '0',
            'uses_written_off' => '0', 'cost_total' => '100', 'cost_left' => '100',
        ] as $field => $expected) {
            $this->assertNotNull($report['summary'][$field]);
            $this->assertSame(0, bccomp((string) $report['summary'][$field], $expected, 4), $field);
        }
    }
}
