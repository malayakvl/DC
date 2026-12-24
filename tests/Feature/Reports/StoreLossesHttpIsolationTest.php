<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\StoreReportTestCase;

class StoreLossesHttpIsolationTest extends StoreReportTestCase
{
    public static function reportDatesProvider(): array
    {
        return [
            'longer period' => ['2026-01-16'],
            'historical report' => ['2026-01-15'],
        ];
    }

    private function createPostedInstrument(): array
    {
        $payload = $this->createInvoicePayload();
        $materialId = (int) $payload['rows'][0]['product_id'];
        DB::table($this->clinicTable('materials'))
            ->where('id', $materialId)
            ->update(['is_instrument' => true, 'expected_uses' => 20, 'weight' => 3]);
        $payload['rows'][0]['quantity'] = 1;
        $payload['rows'][0]['fact_qty'] = 3;
        $payload['rows'][0]['pack_qty'] = 3;
        $payload['rows'][0]['price'] = 100;
        $payload['status'] = 'posted';
        $this->assertSame('posted', $this->saveInvoice($payload)->status);
        DB::table($this->clinicTable('store_movements'))->where('store_id', $payload['store_id'])->where('material_id', $materialId)->update(['created_at' => '2026-01-15 10:00:00']);
        DB::table($this->clinicTable('store_batches'))->where('store_id', $payload['store_id'])->where('material_id', $materialId)->update(['arrived_at' => '2026-01-15']);
        return $payload;
    }

    private function getReport(
        int $storeId,
        ?string $date = null
    ): TestResponse {
        $filters = [
            'store_id' => $storeId,
            'date_from' => '2026-01-01',
            'date_to' => $date ?? '2026-01-16',
        ];

        $response = $this->get(route('reports.store.losses', $filters));

        return $response;
    }

    private function getDetails(
        int $storeId,
        int $materialId,
        ?string $date = null
    ): TestResponse {
        return $this->getJson(route('reports.store.losses.details', [
            'store_id' => $storeId,
            'material_id' => $materialId,
            'date_from' => '2026-01-01',
            'date_to' => $date ?? '2026-01-16',
        ]));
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
            'act_material_financials',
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

        $own = $this->createPostedInstrument();

        $mainStoreId = $this->createMainStore();

        $this->getReport(
            (int) $own['store_id'],
            $date
        )->assertOk();

        $this->getReport(
            $mainStoreId,
            $date
        )->assertForbidden();

        $materialId = (int) $own['rows'][0]['product_id'];
        $this->getDetails((int) $own['store_id'], $materialId, $date)->assertOk();
        $this->getDetails($mainStoreId, $materialId, $date)->assertForbidden();
    }

    #[DataProvider('reportDatesProvider')]
    public function test_employee_cannot_access_foreign_filial_store(
        ?string $date
    ): void {
        $this->createReportContext([
            'report-all',
            'store-all',
        ]);

        $own = $this->createPostedInstrument();

        $foreignStoreId = $this->createForeignStore();

        $this->getReport(
            (int) $own['store_id'],
            $date
        )->assertOk();

        $this->getReport(
            $foreignStoreId,
            $date
        )->assertForbidden();

        $materialId = (int) $own['rows'][0]['product_id'];
        $this->getDetails((int) $own['store_id'], $materialId, $date)->assertOk();
        $this->getDetails($foreignStoreId, $materialId, $date)->assertForbidden();
    }

    #[DataProvider('reportDatesProvider')]
    public function test_employee_receives_only_authorized_stores(
        ?string $date
    ): void {
        $this->createReportContext([
            'report-all',
            'store-all',
        ]);

        $own = $this->createPostedInstrument();

        $ownStoreId = (int) $own['store_id'];

        $foreignStoreId = $this->createForeignStore();
        $mainStoreId = $this->createMainStore();

        $this->getReport($ownStoreId, $date)
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('Report/Store/Losses', false)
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

        $own = $this->createPostedInstrument();

        $expectedStoreIds = [
            (int) $own['store_id'],
            $this->createForeignStore(),
            $this->createMainStore(),
        ];

        foreach ($expectedStoreIds as $storeId) {
            $this->getDetails($storeId, (int) $own['rows'][0]['product_id'], $date)
                ->assertOk()
                ->assertJsonPath('store_id', $storeId);
            $this->getReport($storeId, $date)
                ->assertOk()
                ->assertInertia(
                    fn (Assert $page) => $page
                        ->component('Report/Store/Losses', false)
                        ->where('filters.store_id', $storeId)
                        ->where('filters.date_from', '2026-01-01')
                        ->where('filters.date_to', $date ?? '2026-01-16')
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

        $own = $this->createPostedInstrument();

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
        $this->getDetails($ownStoreId, (int) $own['rows'][0]['product_id'], $date)
            ->assertOk();

        $this->withSession([
            'clinic_id' => $this->clinicId,
            'filial_id' => $foreignFilialId,
        ]);

        $this->getReport($foreignStoreId, $date)
            ->assertForbidden();
        $this->getDetails($foreignStoreId, (int) $own['rows'][0]['product_id'], $date)
            ->assertForbidden();

        $this->withSession([
            'clinic_id' => $this->clinicId,
            'filial_id' => $this->filialId,
        ]);

        $this->getReport($ownStoreId, $date)
            ->assertOk();
        $this->getDetails($ownStoreId, (int) $own['rows'][0]['product_id'], $date)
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

        $own = $this->createPostedInstrument();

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

        $this->assertSame(3, DB::table($this->clinicTable('store_movements'))
            ->where('store_id', $storeId)->where('material_id', $materialId)
            ->update(['created_at' => '2026-01-15 10:00:00']));
        $this->assertSame(3, DB::table($this->clinicTable('store_batches'))
            ->where('store_id', $storeId)->where('material_id', $materialId)
            ->update(['arrived_at' => '2026-01-15']));

        foreach (['material_categories', 'units', 'suppliers'] as $table) {
            DB::statement("INSERT INTO {$schema}.{$table} SELECT * FROM clinic_1.{$table}");
        }
        foreach (['materials', 'store_balances', 'store_batches', 'store_movements'] as $table) {
            $column = $table === 'materials' ? 'id' : 'material_id';
            $where = $table === 'materials' ? '' : ' AND store_id = ?';
            $bindings = $table === 'materials' ? [$materialId] : [$materialId, $storeId];
            DB::statement("INSERT INTO {$schema}.{$table} SELECT * FROM clinic_1.{$table} WHERE {$column} = ?{$where}", $bindings);
        }
        DB::table("{$schema}.materials")->where('id', $materialId)
            ->update(['name' => 'Second Clinic Instrument', 'expected_uses' => 30]);
        $this->assertSame(3, DB::table("{$schema}.store_batches")
            ->where('store_id', $storeId)->where('material_id', $materialId)
            ->update(['uses_total' => 30, 'uses_left' => 30,
                'cost_total' => 100, 'cost_left' => 100, 'price_per_unit' => 100]));
        $this->assertSame(3, DB::table("{$schema}.store_movements")
            ->where('store_id', $storeId)->where('material_id', $materialId)
            ->update(['uses_qty' => 30, 'cost_amount' => 100, 'price_per_unit' => 100]));

        // Foreign tenant has a real loss row; the local tenant has none.
        $batch = DB::table("{$schema}.store_batches")->orderBy('id')->first();
        $movementId = (int) DB::table("{$schema}.store_movements")->max('id') + 1;
        DB::table("{$schema}.store_movements")->insert([
            'id' => $movementId, 'store_id' => $storeId, 'material_id' => $materialId,
            'batch_id' => $batch->id, 'direction' => -1,
            'qty' => $batch->qty_left, 'fact_qty' => $batch->fact_qty_left,
            'uses_qty' => 30, 'cost_amount' => 100, 'price_per_unit' => 100,
            'document_type' => 'act', 'document_id' => 999999,
            'created_at' => '2026-01-15 12:00:00',
        ]);
        DB::table("{$schema}.act_material_financials")->insert([
            'store_id' => $storeId,
            'id' => $movementId, 'act_service_financial_id' => 1,
            'material_id' => $materialId, 'batch_id' => $batch->id,
            'movement_id' => $movementId, 'is_instrument' => true,
            'quantity' => 0, 'uses_quantity' => 30, 'unit_cost' => '3.33333333',
            'cost_amount' => 100, 'markup_percent' => 0, 'gross_revenue' => 0,
            'discount_amount' => 0, 'operation' => 'write_off',
            'created_at' => '2026-01-15 12:00:00',
        ]);
        DB::table("{$schema}.store_batches")->where('id', $batch->id)->update([
            'qty_left' => 0, 'fact_qty_left' => 0, 'uses_left' => 0, 'cost_left' => 0,
        ]);
        $foreign = DB::selectOne('SELECT core.get_store_losses_report(?::text, ?::bigint, ?::date, ?::date) AS report',
            [$schema, $storeId, '2026-01-01', $date]);
        $foreignReport = json_decode($foreign->report, true, 512, JSON_THROW_ON_ERROR);
        $this->assertCount(1, $foreignReport['data']);
        $this->assertSame(0, bccomp((string) $foreignReport['summary']['loss_amount'], '100', 2));

        $baselineDetails = $this->getDetails($storeId, $materialId, $date)->assertOk()->assertJsonCount(0, 'data')->json();
        $baselineReport = $this->getReport($storeId, $date)->assertOk()->viewData('page')['props']['report'];
        $this->assertSame([], $baselineReport['data']);
        $this->assertSame(0, $baselineReport['summary']['loss_amount']);

        // Попытка переключиться на чужую клинику.
        $this->withSession([
            'clinic_id' => $secondClinicId,
            'filial_id' => $this->filialId,
        ]);

        $this->getReport($storeId, $date)
            ->assertForbidden();
        $this->getDetails($storeId, $materialId, $date)->assertForbidden();

        // Возвращаем корректный tenant-контекст.
        $this->withSession([
            'clinic_id' => $this->clinicId,
            'filial_id' => $this->filialId,
        ]);

        $details = $this->getDetails($storeId, $materialId, $date)->assertOk()->json();
        $this->assertSame($baselineDetails, $details);
        $report = $this->getReport($storeId, $date)->assertOk()->viewData('page')['props']['report'];
        $this->assertSame($baselineReport, $report);
    }

    public function test_employee_defaults_to_current_filial_store(): void
    {
        $this->createReportContext();

        $own = $this->createPostedInstrument();

        $storeId = (int) $own['store_id'];

        $this->createForeignStore();
        $this->createMainStore();

        $this->get(route('reports.store.losses'))
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('Report/Store/Losses', false)
                    ->where('filters.store_id', $storeId)
                    ->has('report.data', 0)
                    ->where('report.summary.materials_count', 0)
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

        $own = $this->createPostedInstrument();

        $storeId = (int) $own['store_id'];

        $this->createMainStore();
        $this->createForeignStore();

        $this->get(route('reports.store.losses'))
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('Report/Store/Losses', false)
                    ->where('filters.store_id', $storeId)
                    ->has('report.data', 0)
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

        $own = $this->createPostedInstrument();

        $mainStoreId = $this->createMainStore();

        $this->assertNotSame(
            (int) $own['store_id'],
            $mainStoreId
        );

        $this->getReport($mainStoreId)
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('Report/Store/Losses', false)
                    ->where('filters.store_id', $mainStoreId)
                    ->has('report.data', 0)
                    ->where('report.summary.materials_count', 0)
                    ->where('report.summary.loss_amount', 0)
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

        $this->get(route('reports.store.losses'))
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('Report/Store/Losses', false)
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

        $this->get(route('reports.store.losses', [
            'date_from' => '2026-01-01',
            'date_to' => '2026-01-15',
            'page' => 2,
            'per_page' => 50,
        ]))
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('Report/Store/Losses', false)

                    ->has('stores', 0)
                    ->has('categories', 0)

                    ->where('filters.store_id', null)
                    ->where('filters.date_from', '2026-01-01')
                    ->where('filters.date_to', '2026-01-15')
                    ->where('filters.page', 2)
                    ->where('filters.per_page', 50)

                    ->where('report.date_from', '2026-01-01')
                    ->where('report.date_to', '2026-01-15')
                    ->has('report.data', 0)

                    ->where('report.summary.materials_count', 0)
                    ->where('report.summary.operations_count', 0)
                    ->where('report.summary.documents_count', 0)
                    ->where('report.summary.batches_count', 0)
                    ->where('report.summary.instruments_qty', 0)
                    ->where('report.summary.uses_qty', 0)
                    ->where('report.summary.loss_amount', 0)
                    ->where('report.summary.instrument_loss_amount', 0)
                    ->where('report.summary.material_loss_amount', 0)

                    ->where('report.pagination.current_page', 2)
                    ->where('report.pagination.per_page', 50)
                    ->where('report.pagination.total', 0)
                    ->where('report.pagination.last_page', 1)

                    ->etc()
            );

        $this->assertStockUnchanged($before);
    }
}