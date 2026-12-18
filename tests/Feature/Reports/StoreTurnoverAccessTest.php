<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\StoreReportTestCase;

class StoreTurnoverAccessTest extends StoreReportTestCase
{
    private const REPORT_ROUTE = 'reports.store.turnover';

    private const DETAILS_ROUTE = 'reports.store.turnover.details';

    private const DATE_FROM = '2026-01-14';

    private const DATE_TO = '2026-01-16';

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
            'date_from' => self::DATE_FROM,
            'date_to' => self::DATE_TO,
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
                ->assertJsonPath(
                    'store_id',
                    $fixture['store_id']
                )
                ->assertJsonPath(
                    'material_id',
                    $fixture['material_id']
                )
                ->assertJsonPath(
                    'period.date_from',
                    self::DATE_FROM
                )
                ->assertJsonPath(
                    'period.date_to',
                    self::DATE_TO
                )
                ->assertJsonCount(0, 'data')
                ->assertJsonPath(
                    'summary.movements_count',
                    0
                )
                ->assertJsonPath(
                    'pagination.total',
                    0
                );

            return;
        }

        $response->assertInertia(
            fn (Assert $page) => $page
                ->component('Report/Store/Turnover')
                ->where(
                    'filters.store_id',
                    $fixture['store_id']
                )
                ->where(
                    'report.period.date_from',
                    self::DATE_FROM
                )
                ->where(
                    'report.period.date_to',
                    self::DATE_TO
                )
                ->has('report.data', 0)
                ->where(
                    'report.summary.materials_count',
                    0
                )
                ->where(
                    'report.pagination.total',
                    0
                )
                ->etc()
        );
    }

    // --------------------------------------------------
    // Data providers
    // --------------------------------------------------

    public static function endpointsProvider(): array
    {
        return [
            'turnover report' => [
                self::REPORT_ROUTE,
            ],

            'turnover details' => [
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
                'date_from' => self::DATE_FROM,
                'date_to' => self::DATE_TO,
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

        $payload = $this->createPostedInvoice();

        $storeId = (int) $payload['store_id'];

        $materialId = (int) $payload['rows'][0]['product_id'];

        // Historical fixture changes must remain inside
        // the test database transaction.

        $this->assertSame(
            'dentalcare_test',
            DB::connection()->getDatabaseName()
        );

        $this->assertGreaterThan(
            0,
            DB::transactionLevel()
        );

        $movementsTable = $this->clinicTable(
            'store_movements'
        );

        $affected = DB::table($movementsTable)
            ->where('store_id', $storeId)
            ->where('material_id', $materialId)
            ->where('document_type', 'income')
            ->update([
                'created_at' => '2026-01-15 12:00:00',
            ]);

        $this->assertSame(1, $affected);

        $movement = DB::table($movementsTable)
            ->where('store_id', $storeId)
            ->where('material_id', $materialId)
            ->where('document_type', 'income')
            ->sole();

        $params = [
            'store_id' => $storeId,
            'material_id' => $materialId,
        ];

        $maliciousContext = [
            'clinic_id' => 999999,
            'filial_id' => 999999,
            'schema' => 'core',
            'p_schema' => 'public',
        ];

        // First obtain the legitimate response.

        $baseline = $this->requestEndpoint(
            $endpoint,
            $params
        )->assertOk();

        // Then repeat with a forged tenant context.

        $response = $this->requestEndpoint(
            $endpoint,
            array_merge(
                $params,
                $maliciousContext
            )
        )->assertOk();

        if ($endpoint === self::DETAILS_ROUTE) {
            $response
                ->assertJsonPath(
                    'store_id',
                    $storeId
                )
                ->assertJsonPath(
                    'material_id',
                    $materialId
                )
                ->assertJsonCount(1, 'data')
                ->assertJsonPath(
                    'data.0.movement_id',
                    (int) $movement->id
                )
                ->assertJsonPath(
                    'data.0.batch_id',
                    (int) $movement->batch_id
                )
                ->assertJsonPath(
                    'data.0.store_id',
                    $storeId
                )
                ->assertJsonPath(
                    'data.0.material_id',
                    $materialId
                )
                ->assertJsonPath(
                    'data.0.direction',
                    1
                )
                ->assertJsonPath(
                    'summary.movements_count',
                    1
                )
                ->assertJsonMissingPath('clinic_id')
                ->assertJsonMissingPath('filial_id')
                ->assertJsonMissingPath('schema')
                ->assertJsonMissingPath('p_schema');

            $this->assertSame(
                0,
                bccomp(
                    (string) $response->json(
                        'summary.income_cost'
                    ),
                    '200',
                    2
                )
            );

            $this->assertSame(
                0,
                bccomp(
                    (string) $response->json(
                        'data.0.running_cost'
                    ),
                    '200',
                    2
                )
            );

            $this->assertSame(
                $baseline->json(),
                $response->json()
            );

            return;
        }

        $response->assertInertia(
            fn (Assert $page) => $page
                ->component('Report/Store/Turnover')
                ->where(
                    'filters.store_id',
                    $storeId
                )
                ->has('report.data', 1)
                ->where(
                    'report.data.0.store_id',
                    $storeId
                )
                ->where(
                    'report.data.0.material_id',
                    $materialId
                )
                ->where(
                    'report.data.0.has_movements',
                    true
                )
                ->where(
                    'report.summary.materials_count',
                    1
                )
                ->where(
                    'report.summary.income_cost',
                    fn ($value) => bccomp(
                            (string) $value,
                            '200',
                            2
                        ) === 0
                )
                ->where(
                    'report.summary.closing_cost',
                    fn ($value) => bccomp(
                            (string) $value,
                            '200',
                            2
                        ) === 0
                )
                ->missing('filters.clinic_id')
                ->missing('filters.filial_id')
                ->missing('filters.schema')
                ->missing('filters.p_schema')
                ->etc()
        );

        $baselineProps = $baseline
            ->viewData('page')['props'];

        $responseProps = $response
            ->viewData('page')['props'];

        $this->assertSame(
            $baselineProps['report'],
            $responseProps['report']
        );

        $this->assertSame(
            $baselineProps['filters'],
            $responseProps['filters']
        );

        $this->assertEquals(
            $baselineProps['stores'],
            $responseProps['stores']
        );

        $this->assertEquals(
            $baselineProps['categories'],
            $responseProps['categories']
        );
    }
}