<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\StoreReportTestCase;

class StoreBatchesIsolationTest extends StoreReportTestCase
{
    public static function reportDatesProvider(): array
    {
        return [
            'current report' => [null],
            'historical report' => ['2026-01-15'],
        ];
    }

    private function getReport(
        int $storeId,
        ?string $date = null
    ): TestResponse {
        $filters = [
            'store_id' => $storeId,
        ];

        if ($date !== null) {
            $filters['as_of'] = $date;
        }

        return $this->get(
            route('reports.store.batches', $filters)
        );
    }

    private function createMainStore(): int
    {
        return (int) DB::table(
            $this->clinicTable('stores')
        )->insertGetId([
            'name' => 'Main Store ' . Str::uuid(),
            'clinic_id' => $this->clinicId,
            'filial_id' => null,
            'user_id' => $this->clinicUser->id,
            'is_main' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createForeignStore(): int
    {
        $token = Str::uuid()->toString();

        $foreignFilialId = DB::table(
            $this->clinicTable('clinic_filials')
        )->insertGetId([
            'name' => "Foreign Filial {$token}",
            'clinic_id' => $this->clinicId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return (int) DB::table(
            $this->clinicTable('stores')
        )->insertGetId([
            'name' => "Foreign Store {$token}",
            'clinic_id' => $this->clinicId,
            'filial_id' => $foreignFilialId,
            'user_id' => $this->clinicUser->id,
            'is_main' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createSecondClinic(): int
    {
        $token = Str::uuid()->toString();

        return (int) DB::table('core.clinics')
            ->insertGetId([
                'name' => "Second Clinic {$token}",
                'address' => 'Test address',
                'uraddress' => 'Test legal address',
                'inn' => '9876543210',
                'edrpou' => '98765432',
                'phone' => '+380990000002',
                'is_filial' => false,
                'user_id' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
    }

    private function createSecondClinicSchema(
        int $clinicId
    ): string {
        $this->assertSame(
            'dentalcare_test',
            DB::connection()->getDatabaseName()
        );

        $this->assertGreaterThan(
            0,
            DB::transactionLevel()
        );

        $this->assertGreaterThan(0, $clinicId);

        $this->assertNotSame(
            $this->clinicId,
            $clinicId
        );

        $schema = "clinic_{$clinicId}";

        DB::statement("CREATE SCHEMA {$schema}");

        $tables = [
            'stores',
            'materials',
            'material_categories',
            'units',
            'suppliers',
            'store_balances',
            'store_batches',
            'store_movements',
            'clinic_filials',
            'clinic_filial_user',
            'roles',
            'permissions',
            'role_has_permissions',
        ];

        foreach ($tables as $table) {
            DB::statement("
                CREATE TABLE {$schema}.{$table}
                (LIKE clinic_1.{$table} INCLUDING ALL)
            ");
        }

        return $schema;
    }

    #[DataProvider('reportDatesProvider')]
    public function test_employee_cannot_access_main_store(
        ?string $date
    ): void {
        $this->createReportContext([
            'report-all',
            'store-all',
        ]);

        $own = $this->createPostedInvoice();

        $mainStoreId = $this->createMainStore();

        $this->getReport(
            (int) $own['store_id'],
            $date
        )->assertOk();

        $this->getReport(
            $mainStoreId,
            $date
        )->assertForbidden();
    }

    #[DataProvider('reportDatesProvider')]
    public function test_employee_cannot_access_foreign_filial_store(
        ?string $date
    ): void {
        $this->createReportContext([
            'report-all',
            'store-all',
        ]);

        $own = $this->createPostedInvoice();

        $foreignStoreId = $this->createForeignStore();

        $this->getReport(
            (int) $own['store_id'],
            $date
        )->assertOk();

        $this->getReport(
            $foreignStoreId,
            $date
        )->assertForbidden();
    }

    #[DataProvider('reportDatesProvider')]
    public function test_employee_receives_only_authorized_stores(
        ?string $date
    ): void {
        $this->createReportContext([
            'report-all',
            'store-all',
        ]);

        $own = $this->createPostedInvoice();

        $ownStoreId = (int) $own['store_id'];

        $foreignStoreId = $this->createForeignStore();
        $mainStoreId = $this->createMainStore();

        $this->getReport($ownStoreId, $date)
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('Report/Store/Batches', false)
                    ->where(
                        'stores',
                        function ($stores) use (
                            $ownStoreId,
                            $foreignStoreId,
                            $mainStoreId
                        ) {
                            $ids = collect($stores)
                                ->pluck('id')
                                ->map(fn ($id) => (int) $id);

                            return $ids->contains($ownStoreId)
                                && !$ids->contains($foreignStoreId)
                                && !$ids->contains($mainStoreId);
                        }
                    )
                    ->etc()
            );
    }

    #[DataProvider('reportDatesProvider')]
    public function test_owner_can_access_all_clinic_stores(
        ?string $date
    ): void {
        $this->createReportContext();

        DB::table('core.clinics')
            ->where('id', $this->clinicId)
            ->update([
                'user_id' => $this->clinicUser->id,
            ]);

        $own = $this->createPostedInvoice();

        $expectedStoreIds = [
            (int) $own['store_id'],
            $this->createForeignStore(),
            $this->createMainStore(),
        ];

        foreach ($expectedStoreIds as $storeId) {
            $this->getReport($storeId, $date)
                ->assertOk()
                ->assertInertia(
                    fn (Assert $page) => $page
                        ->component('Report/Store/Batches', false)
                        ->where('filters.store_id', $storeId)
                        ->where('filters.as_of', $date)
                        ->where(
                            'stores',
                            function ($stores) use (
                                $expectedStoreIds
                            ) {
                                $ids = collect($stores)
                                    ->pluck('id')
                                    ->map(fn ($id) => (int) $id)
                                    ->all();

                                return empty(
                                array_diff(
                                    $expectedStoreIds,
                                    $ids
                                )
                                );
                            }
                        )
                        ->etc()
                );
        }
    }

    #[DataProvider('reportDatesProvider')]
    public function test_employee_cannot_spoof_filial_context(
        ?string $date
    ): void {
        $this->createReportContext([
            'report-all',
            'store-all',
        ]);

        $own = $this->createPostedInvoice();

        $ownStoreId = (int) $own['store_id'];

        $foreignStoreId = $this->createForeignStore();

        $foreignFilialId = DB::table(
            $this->clinicTable('stores')
        )
            ->where('id', $foreignStoreId)
            ->value('filial_id');

        $this->assertNotNull($foreignFilialId);

        $this->getReport($ownStoreId, $date)
            ->assertOk();

        $this->withSession([
            'clinic_id' => $this->clinicId,
            'filial_id' => $foreignFilialId,
        ]);

        $this->getReport($foreignStoreId, $date)
            ->assertForbidden();

        $this->withSession([
            'clinic_id' => $this->clinicId,
            'filial_id' => $this->filialId,
        ]);

        $this->getReport($ownStoreId, $date)
            ->assertOk();
    }

    #[DataProvider('reportDatesProvider')]
    public function test_employee_cannot_access_another_clinic_report(
        ?string $date
    ): void {
        $this->createReportContext([
            'report-all',
            'store-all',
        ]);

        $own = $this->createPostedInvoice();

        $storeId = (int) $own['store_id'];
        $materialId = (int) $own['rows'][0]['product_id'];

        $secondClinicId = $this->createSecondClinic();

        $schema = $this->createSecondClinicSchema(
            $secondClinicId
        );

        // Одинаковые ID склада в разных tenant-схемах.
        DB::statement("
            INSERT INTO {$schema}.stores
            SELECT *
            FROM clinic_1.stores
            WHERE id = ?
        ", [$storeId]);

        DB::table("{$schema}.stores")
            ->where('id', $storeId)
            ->update([
                'clinic_id' => $secondClinicId,
                'name' => 'Second Clinic Warehouse',
            ]);

        $this->assertTrue(
            DB::table("{$schema}.stores")
                ->where('id', $storeId)
                ->where('clinic_id', $secondClinicId)
                ->exists()
        );

        $this->assertFalse(
            DB::table('core.clinic_user')
                ->where('clinic_id', $secondClinicId)
                ->where('user_id', $this->clinicUser->id)
                ->exists()
        );

        // Фиксируем дату прихода для исторического отчёта.
        DB::table(
            $this->clinicTable('store_movements')
        )
            ->where('store_id', $storeId)
            ->where('material_id', $materialId)
            ->update([
                'created_at' => '2026-01-15 10:00:00',
            ]);

        $this->getReport($storeId, $date)
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->has('report.data', 1)
                    ->where(
                        'report.data.0.material_id',
                        $materialId
                    )
                    ->etc()
            );

        // Попытка переключиться на чужую клинику.
        $this->withSession([
            'clinic_id' => $secondClinicId,
            'filial_id' => $this->filialId,
        ]);

        $this->getReport($storeId, $date)
            ->assertForbidden();

        // Возвращаем корректный tenant-контекст.
        $this->withSession([
            'clinic_id' => $this->clinicId,
            'filial_id' => $this->filialId,
        ]);

        $this->getReport($storeId, $date)
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->has('report.data', 1)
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
                    ->etc()
            );
    }

    public function test_employee_defaults_to_current_filial_store(): void
    {
        $this->createReportContext();

        $own = $this->createPostedInvoice();

        $storeId = (int) $own['store_id'];

        $this->createForeignStore();
        $this->createMainStore();

        $this->get(route('reports.store.batches'))
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('Report/Store/Batches', false)
                    ->where('filters.store_id', $storeId)
                    ->has('report.data', 1)
                    ->where('report.data.0.store_id', $storeId)
                    ->where('report.summary.batches_count', 1)
                    ->etc()
            );
    }

    public function test_owner_defaults_to_current_filial_store(): void
    {
        $this->createReportContext();

        DB::table('core.clinics')
            ->where('id', $this->clinicId)
            ->update([
                'user_id' => $this->clinicUser->id,
            ]);

        $own = $this->createPostedInvoice();

        $storeId = (int) $own['store_id'];

        $this->createMainStore();
        $this->createForeignStore();

        $this->get(route('reports.store.batches'))
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('Report/Store/Batches', false)
                    ->where('filters.store_id', $storeId)
                    ->has('report.data', 1)
                    ->where('report.data.0.store_id', $storeId)
                    ->etc()
            );
    }

    public function test_explicit_store_selection_has_priority(): void
    {
        $this->createReportContext();

        DB::table('core.clinics')
            ->where('id', $this->clinicId)
            ->update([
                'user_id' => $this->clinicUser->id,
            ]);

        $own = $this->createPostedInvoice();

        $mainStoreId = $this->createMainStore();

        $this->assertNotSame(
            (int) $own['store_id'],
            $mainStoreId
        );

        $this->getReport($mainStoreId)
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('Report/Store/Batches', false)
                    ->where('filters.store_id', $mainStoreId)
                    ->has('report.data', 0)
                    ->where('report.summary.batches_count', 0)
                    ->where('report.summary.cost_total', 0)
                    ->etc()
            );
    }

    public function test_owner_falls_back_to_first_available_store(): void
    {
        $this->createReportContext();

        DB::table('core.clinics')
            ->where('id', $this->clinicId)
            ->update([
                'user_id' => $this->clinicUser->id,
            ]);

        $this->createMainStore();
        $this->createForeignStore();

        $this->assertFalse(
            DB::table($this->clinicTable('stores'))
                ->where('filial_id', $this->filialId)
                ->exists()
        );

        $stores = app(
            \App\Services\Reports\StoreAccessService::class
        )->availableStores($this->clinicUser);

        $this->assertNotEmpty($stores);

        $expectedStoreId = (int) $stores->first()->id;

        $this->get(route('reports.store.batches'))
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('Report/Store/Batches', false)
                    ->where('filters.store_id', $expectedStoreId)
                    ->etc()
            );
    }

    public function test_report_without_available_stores_is_empty(): void
    {
        $this->createReportContext();

        $this->createMainStore();
        $this->createForeignStore();

        $before = $this->stockSnapshot();

        $this->get(route('reports.store.batches', [
            'as_of' => '2026-01-15',
            'page' => 2,
            'per_page' => 50,
        ]))
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('Report/Store/Batches', false)

                    ->has('stores', 0)
                    ->has('categories', 0)
                    ->has('suppliers', 0)

                    ->where('filters.store_id', null)
                    ->where('filters.as_of', '2026-01-15')
                    ->where('filters.page', 2)
                    ->where('filters.per_page', 50)

                    ->where('report.report_date', '2026-01-15')
                    ->has('report.data', 0)

                    ->where('report.summary.batches_count', 0)
                    ->where('report.summary.materials_count', 0)
                    ->where('report.summary.active_batches_count', 0)
                    ->where('report.summary.zero_batches_count', 0)
                    ->where('report.summary.instrument_batches_count', 0)
                    ->where('report.summary.expired_batches_count', 0)
                    ->where('report.summary.expiring_batches_count', 0)
                    ->where('report.summary.no_expiry_batches_count', 0)
                    ->where('report.summary.initial_cost_total', 0)
                    ->where('report.summary.cost_total', 0)
                    ->where('report.summary.expired_cost_total', 0)
                    ->where('report.summary.expiring_cost_total', 0)

                    ->where('report.pagination.current_page', 2)
                    ->where('report.pagination.per_page', 50)
                    ->where('report.pagination.total', 0)
                    ->where('report.pagination.last_page', 1)

                    ->etc()
            );

        $this->assertStockUnchanged($before);
    }
}