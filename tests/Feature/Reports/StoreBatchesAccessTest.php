<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\StoreReportTestCase;

class StoreBatchesAccessTest extends StoreReportTestCase
{
    private function createStore(): int
    {
        $payload = $this->createInvoicePayload();

        return (int) $payload['store_id'];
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

    #[DataProvider('allowedPermissionsProvider')]
    public function test_user_with_required_permissions_can_view_report(
        array $permissions
    ): void {
        $this->createClinicContext($permissions);

        $storeId = $this->createStore();

        $this->get(route('reports.store.batches', [
            'store_id' => $storeId,
        ]))
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('Report/Store/Batches', false)
                    ->where('filters.store_id', $storeId)
                    ->has('report.data', 0)
                    ->etc()
            );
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

    #[DataProvider('deniedPermissionsProvider')]
    public function test_user_without_required_permissions_cannot_view_report(
        array $permissions
    ): void {
        $this->createClinicContext($permissions);

        $storeId = $this->createStore();

        $this->get(route('reports.store.batches', [
            'store_id' => $storeId,
        ]))->assertForbidden();
    }

    #[DataProvider('deniedPermissionsProvider')]
    public function test_user_without_required_permissions_cannot_open_report_without_store(
        array $permissions
    ): void {
        $this->createClinicContext($permissions);

        $this->get(
            route('reports.store.batches')
        )->assertForbidden();
    }

    public function test_guest_cannot_view_report(): void
    {
        $this->getJson(
            route('reports.store.batches')
        )->assertUnauthorized();
    }

    public function test_nonexistent_store_is_forbidden(): void
    {
        $this->createReportContext();

        $this->get(route('reports.store.batches', [
            'store_id' => PHP_INT_MAX,
        ]))->assertForbidden();
    }

    public function test_owner_without_report_permission_is_forbidden(): void
    {
        $this->createClinicContext([
            'store-all',
        ]);

        DB::table('core.clinics')
            ->where('id', $this->clinicId)
            ->update([
                'user_id' => $this->clinicUser->id,
            ]);

        $storeId = $this->createStore();

        $this->get(route('reports.store.batches', [
            'store_id' => $storeId,
        ]))->assertForbidden();
    }

    public function test_owner_without_store_permission_is_forbidden(): void
    {
        $this->createClinicContext([
            'report-all',
        ]);

        DB::table('core.clinics')
            ->where('id', $this->clinicId)
            ->update([
                'user_id' => $this->clinicUser->id,
            ]);

        $storeId = $this->createStore();

        $this->get(route('reports.store.batches', [
            'store_id' => $storeId,
        ]))->assertForbidden();
    }

    public function test_user_without_clinic_membership_is_forbidden(): void
    {
        $this->createReportContext([
            'report-all',
            'store-all',
        ]);

        $payload = $this->createPostedInvoice();

        DB::table('core.clinic_user')
            ->where('clinic_id', $this->clinicId)
            ->where('user_id', $this->clinicUser->id)
            ->delete();

        $this->get(route('reports.store.batches', [
            'store_id' => $payload['store_id'],
        ]))->assertForbidden();
    }

    public function test_report_ignores_client_supplied_tenant_context(): void
    {
        $this->createReportContext();

        $payload = $this->createPostedInvoice();

        $storeId = (int) $payload['store_id'];
        $materialId = (int) $payload['rows'][0]['product_id'];

        $batchId = (int) DB::table(
            $this->clinicTable('store_batches')
        )
            ->where('store_id', $storeId)
            ->where('material_id', $materialId)
            ->sole()
            ->id;

        $this->get(route('reports.store.batches', [
            'store_id' => $storeId,
            'clinic_id' => 999999,
            'filial_id' => 999999,
            'schema' => 'core',
            'p_schema' => 'public',
        ]))
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('Report/Store/Batches', false)
                    ->where('filters.store_id', $storeId)
                    ->has('report.data', 1)
                    ->where(
                        'report.data.0.batch_id',
                        $batchId
                    )
                    ->where(
                        'report.data.0.store_id',
                        $storeId
                    )
                    ->where(
                        'report.data.0.material_id',
                        $materialId
                    )
                    ->where(
                        'report.summary.batches_count',
                        1
                    )
                    ->where(
                        'report.summary.cost_total',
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
    }
}