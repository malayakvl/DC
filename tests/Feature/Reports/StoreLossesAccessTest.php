<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Services\Act\ActPostingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\StoreReportTestCase;

class StoreLossesAccessTest extends StoreReportTestCase
{
    private const REPORT_ROUTE = 'reports.store.losses';

    private const DETAILS_ROUTE = 'reports.store.losses.details';

    private const DATE_FROM = '2026-12-16';
    private const DATE_TO = '2026-12-17';
    private const CLINIC_ID = 1;
    private const ACT_ID = 9633;
    private const STORE_ID = 2;
    private const MATERIAL_ID = 16;
    private const BATCH_ID = 196;
    private const POSTING_DATE = self::DATE_TO;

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
                ->assertJsonPath('store_id', $fixture['store_id'])
                ->assertJsonPath('material_id', $fixture['material_id']);
            $report = $response->json();
        } else {
            $response->assertInertia(
                fn (Assert $page) => $page
                    ->component('Report/Store/Losses', false)
                    ->where('filters.store_id', $fixture['store_id'])
                    ->where('filters.date_from', self::DATE_FROM)
                    ->where('filters.date_to', self::DATE_TO)
                    ->etc()
            );
            $report = $response->viewData('page')['props']['report'];
        }

        $this->assertSame(self::DATE_FROM, $report['date_from']);
        $this->assertSame(self::DATE_TO, $report['date_to']);
        $this->assertSame([], $report['data']);
        $this->assertSame(0, $report['pagination']['total']);
        $this->assertSame(1, $report['pagination']['last_page']);
        $fields = $endpoint === self::DETAILS_ROUTE
            ? ['operations_count', 'documents_count', 'batches_count', 'qty', 'fact_qty', 'uses_qty', 'loss_amount']
            : ['materials_count', 'operations_count', 'documents_count', 'batches_count', 'instruments_qty', 'uses_qty', 'loss_amount', 'instrument_loss_amount', 'material_loss_amount'];
        $this->assertCount(9, $report['summary']);
        if ($endpoint === self::DETAILS_ROUTE) {
            foreach (['first_loss_at', 'last_loss_at'] as $field) {
                $this->assertArrayHasKey($field, $report['summary']);
                $this->assertNull($report['summary'][$field]);
            }
        }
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
            'losses report' => [
                self::REPORT_ROUTE,
            ],

            'losses details' => [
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
        $this->prepareContext();
        $this->postAct(true);
        $storeId = self::STORE_ID;
        $materialId = self::MATERIAL_ID;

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
                ->assertJsonCount(1, 'data');
            foreach (array_keys($maliciousContext) as $field) {
                $response->assertJsonMissingPath($field);
            }
            $report = $response->json();
            $this->assertSame($baseline->json(), $report);
            $this->assertSame(self::BATCH_ID, (int) $report['data'][0]['batch_id']);
            $this->assertSame('instrument_breakage', $report['data'][0]['loss_type']);
        } else {
            $response->assertInertia(fn (Assert $page) => $page
                ->component('Report/Store/Losses', false)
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

        $this->assertSame(self::DATE_FROM, $report['date_from']);
        $this->assertSame(self::DATE_TO, $report['date_to']);
        foreach ($report['data'] as $row) {
            $this->assertEquals($storeId, $row['store_id']);
            $this->assertEquals($materialId, $row['material_id']);
        }
        foreach ([
            'batches_count' => '1', 'operations_count' => '1',
            'documents_count' => '1', 'uses_qty' => '19',
            'loss_amount' => '298.30',
        ] as $field => $expected) {
            $this->assertNotNull($report['summary'][$field]);
            $this->assertSame(0, bccomp((string) $report['summary'][$field], $expected, 4), $field);
        }
    }

    private function prepareContext(): void
    {
        $this->assertTrue(
            app()->environment('testing')
        );

        $this->assertSame(
            'dentalcare_test',
            DB::connection()->getDatabaseName()
        );

        $this->assertSame(
            1,
            DB::transactionLevel()
        );

        $this->createClinicContext([
            'report-view',
            'store-view',
        ]);

        DB::table('core.clinics')
            ->where('id', self::CLINIC_ID)
            ->update([
                'user_id' => $this->clinicUser->id,
            ]);

        $this->assertSame(
            'draft',
            DB::table($this->clinicTable('acts'))
                ->where('id', self::ACT_ID)
                ->value('status')
        );

        $this->assertSame(
            0,
            $this->actMovements()->count()
        );
    }

    private function rows(bool $broken = false): array
    {
        $rows = [
            [
                'row_id' => 'store-losses-act-test',
                'pricing_id' => 19,
                'quantity' => '1',
                'components' => [
                    [
                        'material_id' => 2,
                        'quantity' => '1.0000',
                        'mark_up' => '25.0000',
                    ],
                    [
                        'material_id' => 13,
                        'quantity' => '1.0000',
                        'mark_up' => '15.0000',
                    ],
                    [
                        'material_id' => self::MATERIAL_ID,
                        'quantity' => '1.0000',
                        'mark_up' => '40.0000',
                    ],
                    [
                        'material_id' => 29,
                        'quantity' => '1.0000',
                        'mark_up' => '25.0000',
                    ],
                ],
            ],
        ];

        if ($broken) {
            $rows[0]['components'][2]['broken_batch_ids'] = [
                self::BATCH_ID,
            ];
        }

        return $rows;
    }

    private function actMovements()
    {
        return DB::table(
            $this->clinicTable('store_movements')
        )
            ->where('store_id', self::STORE_ID)
            ->where('document_type', 'act')
            ->where('document_id', self::ACT_ID);
    }

    private function postAct(bool $broken = false, int $uses = 1): void
    {
        $path = DB::selectOne(
            'SHOW search_path'
        )->search_path;

        try {
            DB::selectOne(
                "SELECT set_config('search_path', ?, false)",
                [$this->clinicSchema() . ', public, core']
            );

            $rows = $this->rows($broken);
            $rows[0]['components'][2]['quantity'] = (string) $uses;
            $result = app(ActPostingService::class)->post(
                self::CLINIC_ID,
                self::ACT_ID,
                self::STORE_ID,
                $rows
            );

            $this->assertTrue($result['posted']);

            $act = DB::table(
                $this->clinicTable('acts')
            )
                ->where('id', self::ACT_ID)
                ->sole();

            $this->assertSame('posted', $act->status);



            $this->assertSame(
                1,
                DB::transactionLevel()
            );

            $expectedMovements = $broken && $uses < 20 ? 7 : 6;


            $this->assertSame(
                $expectedMovements,
                $this->actMovements()->count()
            );

            // Дата фиксируется исключительно
            // внутри тестовой транзакции.

            $updated = $this->actMovements()->update([
                'created_at' =>
                    self::POSTING_DATE . ' 12:00:00',
            ]);

            $this->assertSame(
                $expectedMovements,
                $updated
            );
        } finally {
            DB::selectOne(
                "SELECT set_config('search_path', ?, false)",
                [$path]
            );
        }
    }
}
