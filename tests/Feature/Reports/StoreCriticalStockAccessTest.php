<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\StoreReportTestCase;

class StoreCriticalStockAccessTest extends StoreReportTestCase
{
    private function reportUrl(int $storeId): string
    {
        return route('reports.critical-stock', [
            'store_id' => $storeId,
        ]);
    }

    private function createStore(?int $filialId = null): int
    {
        return (int) DB::table($this->clinicTable('stores'))
            ->insertGetId([
                'name' => 'Test Store ' . Str::uuid(),
                'clinic_id' => $this->clinicId,
                'filial_id' => $filialId ?? $this->filialId,
                'user_id' => $this->clinicUser->id,
                'is_main' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
    }

    private function createForeignFilial(): int
    {
        return (int) DB::table(
            $this->clinicTable('clinic_filials')
        )->insertGetId([
            'name' => 'Test Filial ' . Str::uuid(),
            'clinic_id' => $this->clinicId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function makeClinicOwner(): void
    {
        DB::table('core.clinics')
            ->where('id', $this->clinicId)
            ->update([
                'user_id' => $this->clinicUser->id,
            ]);
    }

    private function inventorySnapshot(): array
    {
        return [
            'stock' => $this->stockSnapshot(),

            'settings' => DB::table(
                $this->clinicTable('store_material_settings')
            )
                ->orderBy('id')
                ->get()
                ->toArray(),

            'material_financials' => DB::table(
                $this->clinicTable('act_material_financials')
            )
                ->orderBy('id')
                ->get()
                ->toArray(),

            'service_financials' => DB::table(
                $this->clinicTable('act_service_financials')
            )
                ->orderBy('id')
                ->get()
                ->toArray(),
        ];
    }

    private function assertReportForbidden(int $storeId): void
    {
        $before = $this->inventorySnapshot();

        $this->getJson($this->reportUrl($storeId))
            ->assertForbidden()
            ->assertJsonMissingPath('data')
            ->assertJsonMissingPath('summary');

        $this->assertEquals(
            $before,
            $this->inventorySnapshot()
        );
    }

    public function test_guest_cannot_access_report(): void
    {
        $this->createClinicContext([
            'report-view',
            'store-view',
        ]);

        $storeId = $this->createStore();

        Auth::guard('web')->logout();

        $this->getJson($this->reportUrl($storeId))
            ->assertUnauthorized()
            ->assertJsonMissingPath('data')
            ->assertJsonMissingPath('summary');
    }

    public static function allowedPermissionsProvider(): array
    {
        return [
            'report view and store view' => [
                ['report-view', 'store-view'],
            ],

            'report all and store view' => [
                ['report-all', 'store-view'],
            ],

            'report view and store all' => [
                ['report-view', 'store-all'],
            ],

            'report all and store all' => [
                ['report-all', 'store-all'],
            ],

            'report view store view and store edit' => [
                ['report-view', 'store-view', 'store-edit'],
            ],
        ];
    }

    #[DataProvider('allowedPermissionsProvider')]
    public function test_user_with_required_permissions_can_access_report(
        array $permissions
    ): void {
        $this->createClinicContext($permissions);

        $storeId = $this->createStore();

        $this->getJson($this->reportUrl($storeId))
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('summary.total', 0)
            ->assertJsonPath('pagination.total', 0);
    }

    public static function forbiddenPermissionsProvider(): array
    {
        return [
            'no permissions' => [
                [],
            ],

            'report view only' => [
                ['report-view'],
            ],

            'report all only' => [
                ['report-all'],
            ],

            'store view only' => [
                ['store-view'],
            ],

            'store all only' => [
                ['store-all'],
            ],

            'store edit only' => [
                ['store-edit'],
            ],

            'report view and store edit without store view' => [
                ['report-view', 'store-edit'],
            ],

            'report all and store edit without store view' => [
                ['report-all', 'store-edit'],
            ],

            'store view and store edit without report access' => [
                ['store-view', 'store-edit'],
            ],
        ];
    }

    #[DataProvider('forbiddenPermissionsProvider')]
    public function test_user_without_required_permissions_cannot_access_report(
        array $permissions
    ): void {
        $this->createClinicContext($permissions);

        $storeId = $this->createStore();

        $this->assertReportForbidden($storeId);
    }

    public function test_employee_cannot_access_store_from_another_filial(): void
    {
        $this->createClinicContext([
            'report-view',
            'store-view',
        ]);

        $ownStoreId = $this->createStore();

        $foreignFilialId = $this->createForeignFilial();

        $foreignStoreId = $this->createStore(
            $foreignFilialId
        );

        $this->getJson($this->reportUrl($ownStoreId))
            ->assertOk();

        $this->assertReportForbidden($foreignStoreId);
    }

    public function test_store_all_does_not_bypass_filial_isolation(): void
    {
        $this->createClinicContext([
            'report-all',
            'store-all',
        ]);

        $ownStoreId = $this->createStore();

        $foreignFilialId = $this->createForeignFilial();

        $foreignStoreId = $this->createStore(
            $foreignFilialId
        );

        $this->getJson($this->reportUrl($ownStoreId))
            ->assertOk();

        $this->assertReportForbidden($foreignStoreId);
    }

    public function test_clinic_owner_can_access_stores_from_other_filials(): void
    {
        $this->createClinicContext([
            'report-view',
            'store-view',
        ]);

        $this->makeClinicOwner();

        $ownStoreId = $this->createStore();

        $foreignFilialId = $this->createForeignFilial();

        $foreignStoreId = $this->createStore(
            $foreignFilialId
        );

        $this->getJson($this->reportUrl($ownStoreId))
            ->assertOk()
            ->assertJsonPath('summary.total', 0);

        $this->getJson($this->reportUrl($foreignStoreId))
            ->assertOk()
            ->assertJsonPath('summary.total', 0);
    }

    public function test_clinic_owner_without_report_permission_is_denied(): void
    {
        $this->createClinicContext([
            'store-all',
        ]);

        $this->makeClinicOwner();

        $storeId = $this->createStore();

        $this->assertReportForbidden($storeId);
    }

    public function test_clinic_owner_without_store_permission_is_denied(): void
    {
        $this->createClinicContext([
            'report-all',
        ]);

        $this->makeClinicOwner();

        $storeId = $this->createStore();

        $this->assertReportForbidden($storeId);
    }

    public function test_nonexistent_store_is_forbidden(): void
    {
        $this->createClinicContext([
            'report-view',
            'store-view',
        ]);

        $storeId = (int) DB::table(
                $this->clinicTable('stores')
            )->max('id') + 1;

        $this->assertReportForbidden($storeId);
    }

    public function test_user_cannot_access_report_with_unassigned_filial_in_session(): void
    {
        $this->createClinicContext([
            'report-view',
            'store-view',
        ]);

        $storeId = $this->createStore();

        $foreignFilialId = $this->createForeignFilial();

        $this->withSession([
            'clinic_id' => $this->clinicId,
            'filial_id' => $foreignFilialId,
        ]);

        $this->assertReportForbidden($storeId);
    }

    public function test_user_without_clinic_membership_cannot_access_report(): void
    {
        $this->createClinicContext([
            'report-view',
            'store-view',
        ]);

        $storeId = $this->createStore();

        DB::table('core.clinic_user')
            ->where('clinic_id', $this->clinicId)
            ->where('user_id', $this->clinicUser->id)
            ->delete();

        $this->assertReportForbidden($storeId);
    }

    public function test_user_without_filial_membership_cannot_access_report(): void
    {
        $this->createClinicContext([
            'report-view',
            'store-view',
        ]);

        $storeId = $this->createStore();

        DB::table(
            $this->clinicTable('clinic_filial_user')
        )
            ->where('clinic_id', $this->clinicId)
            ->where('filial_id', $this->filialId)
            ->where('user_id', $this->clinicUser->id)
            ->delete();

        $this->assertReportForbidden($storeId);
    }
}
