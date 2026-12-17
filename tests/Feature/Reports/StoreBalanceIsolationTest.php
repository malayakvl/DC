<?php

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\StoreReportTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class StoreBalanceIsolationTest extends StoreReportTestCase
{
    private const REPORT_DATE = '2026-01-15';

    public static function reportModes(): array
    {
        return [
            'current' => [null],
            'historical' => [self::REPORT_DATE],
        ];
    }

    private function reportUrl(array $filters, ?string $asOf): string
    {
        if ($asOf !== null) {
            $filters['as_of'] = $asOf;
        }

        return route('reports.store.balances', $filters);
    }

    private function dateInvoiceMovements(array $payload): void
    {
        $this->assertSame('dentalcare_test', DB::connection()->getDatabaseName());
        $this->assertGreaterThan(0, DB::transactionLevel());

        $updated = DB::table($this->clinicTable('store_movements'))
            ->where('store_id', $payload['store_id'])
            ->where('material_id', $payload['rows'][0]['product_id'])
            ->where('direction', 1)
            ->update(['created_at' => self::REPORT_DATE . ' 10:00:00']);

        $this->assertSame(1, $updated);
    }

    protected function createMainStore(): int
    {
        return DB::table(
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

    protected function createForeignStore(): int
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

        return DB::table(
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

    #[DataProvider('reportModes')]
    public function test_employee_cannot_access_main_store(?string $asOf): void
    {
        $this->createReportContext([
            'report-all',
            'store-all',
        ]);

        $mainStoreId = $this->createMainStore();

        $this->get($this->reportUrl([
            'store_id' => $mainStoreId,
        ], $asOf))->assertForbidden();

        $stores = app(
            \App\Services\Reports\StoreAccessService::class
        )->availableStores($this->clinicUser);

        $storeIds = $stores->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $this->assertNotContains(
            $mainStoreId,
            $storeIds
        );
    }

    #[DataProvider('reportModes')]
    public function test_owner_can_access_all_clinic_stores(?string $asOf): void
    {
        $this->createReportContext();

        DB::table('core.clinics')
            ->where('id', $this->clinicId)
            ->update([
                'user_id' => $this->clinicUser->id,
            ]);

        $own = $this->createPostedInvoice();

        $foreignStoreId = $this->createForeignStore();
        $mainStoreId = $this->createMainStore();

        $expectedStoreIds = [
            (int) $own['store_id'],
            $foreignStoreId,
            $mainStoreId,
        ];

        foreach ($expectedStoreIds as $storeId) {
            $this->get($this->reportUrl([
                'store_id' => $storeId,
            ], $asOf))->assertOk();
        }

        $stores = app(
            \App\Services\Reports\StoreAccessService::class
        )->availableStores($this->clinicUser);

        $storeIds = $stores->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        foreach ($expectedStoreIds as $storeId) {
            $this->assertContains($storeId, $storeIds);
        }

        $this->assertEqualsCanonicalizing(
            DB::table($this->clinicTable('stores'))
                ->where('clinic_id', $this->clinicId)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all(),
            $storeIds
        );
    }

    #[DataProvider('reportModes')]
    public function test_owner_without_required_permissions_cannot_view_report(?string $asOf): void
    {
        $this->createClinicContext([
            'store-all',
        ]);

        DB::table('core.clinics')
            ->where('id', $this->clinicId)
            ->update([
                'user_id' => $this->clinicUser->id,
            ]);

        $mainStoreId = $this->createMainStore();

        $this->get($this->reportUrl([
            'store_id' => $mainStoreId,
        ], $asOf))->assertForbidden();
    }

    #[DataProvider('reportModes')]
    public function test_employee_cannot_spoof_filial_context(?string $asOf): void
    {
        $this->createReportContext([
            'report-all',
            'store-all',
        ]);

        $own = $this->createPostedInvoice();

        $foreignStoreId = $this->createForeignStore();

        $foreignFilialId = DB::table(
            $this->clinicTable('stores')
        )
            ->where('id', $foreignStoreId)
            ->value('filial_id');

        $this->assertNotNull($foreignFilialId);

        $this->get($this->reportUrl([
            'store_id' => $own['store_id'],
        ], $asOf))->assertOk();

        $this->withSession([
            'clinic_id' => $this->clinicId,
            'filial_id' => $foreignFilialId,
        ]);

        $this->get($this->reportUrl([
            'store_id' => $foreignStoreId,
        ], $asOf))->assertForbidden();
    }

    #[DataProvider('reportModes')]
    public function test_user_without_clinic_membership_cannot_view_report(?string $asOf): void
    {
        $this->createReportContext([
            'report-all',
            'store-all',
        ]);

        $own = $this->createPostedInvoice();

        DB::table('core.clinic_user')
            ->where('clinic_id', $this->clinicId)
            ->where('user_id', $this->clinicUser->id)
            ->delete();

        $this->get($this->reportUrl([
            'store_id' => $own['store_id'],
        ], $asOf))->assertForbidden();
    }

    #[DataProvider('reportModes')]
    public function test_report_ignores_client_supplied_tenant_context(?string $asOf): void
    {
        $this->createReportContext();

        $own = $this->createPostedInvoice();
        $this->dateInvoiceMovements($own);

        $this->get($this->reportUrl([
            'store_id' => $own['store_id'],
            'clinic_id' => 999999,
            'filial_id' => 999999,
            'schema' => 'core',
            'p_schema' => 'public',
        ], $asOf))
            ->assertOk()
            ->assertInertia(fn (
                \Inertia\Testing\AssertableInertia $page
            ) => $page
                ->component('Report/Store/Balance')
                ->where('filters.as_of', $asOf)
                ->has('report.data', 1)
                ->where(
                    'report.data.0.material_id',
                    (int) $own['rows'][0]['product_id']
                )
                ->where(
                    'report.data.0.store_id',
                    (int) $own['store_id']
                )
                ->where(
                    'report.summary.materials_count',
                    1
                )
            );
    }


    public function test_second_clinic_schema_can_be_created(): void
    {
        $schema = $this->createSecondClinicSchema();

        $tables = DB::table('information_schema.tables')
            ->where('table_schema', $schema)
            ->pluck('table_name')
            ->all();

        $this->assertEqualsCanonicalizing([
            'stores',
            'materials',
            'material_categories',
            'units',
            'store_balances',
            'store_batches',
            'store_movements',
        ], $tables);
    }


    public function test_sql_report_isolates_clinic_schemas(): void
    {
        $this->createReportContext();

        $payload = $this->createPostedInvoice();

        $storeId = (int) $payload['store_id'];
        $materialId = (int) $payload['rows'][0]['product_id'];

        $schema = $this->createSecondClinicSchema();

        // Копируем справочники.
        foreach (['material_categories', 'units'] as $table) {
            DB::statement("
            INSERT INTO {$schema}.{$table}
            SELECT * FROM clinic_1.{$table}
        ");
        }

        // Копируем только тестовый склад.
        DB::statement("
        INSERT INTO {$schema}.stores
        SELECT * FROM clinic_1.stores
        WHERE id = ?
    ", [$storeId]);

        // Копируем только тестовый материал.
        DB::statement("
        INSERT INTO {$schema}.materials
        SELECT * FROM clinic_1.materials
        WHERE id = ?
    ", [$materialId]);

        // Копируем остатки и партии тестового материала.
        foreach (['store_balances', 'store_batches'] as $table) {
            DB::statement("
            INSERT INTO {$schema}.{$table}
            SELECT * FROM clinic_1.{$table}
            WHERE store_id = ?
              AND material_id = ?
        ", [$storeId, $materialId]);
        }

        // Меняем данные исключительно во второй схеме.
        DB::table("{$schema}.stores")
            ->where('id', $storeId)
            ->update([
                'clinic_id' => 2,
            ]);

        DB::table("{$schema}.materials")
            ->where('id', $materialId)
            ->update([
                'name' => 'Second Clinic Material',
            ]);

        DB::table("{$schema}.store_balances")
            ->where('store_id', $storeId)
            ->where('material_id', $materialId)
            ->update([
                'qty' => 5,
                'fact_qty' => 50,
            ]);

        DB::table("{$schema}.store_batches")
            ->where('store_id', $storeId)
            ->where('material_id', $materialId)
            ->update([
                'qty' => 5,
                'qty_left' => 5,
                'fact_qty' => 50,
                'fact_qty_left' => 50,
                'price_per_unit' => 18,
                'cost_total' => 900,
                'cost_left' => 900,
            ]);

        // Формируем отчёт первой клиники.
        $first = DB::selectOne("
        SELECT core.get_store_balances_report(
            CAST(? AS text),
            CAST(? AS bigint)
        ) AS report
    ", ['clinic_1', $storeId]);

        // Формируем отчёт второй клиники.
        $second = DB::selectOne("
        SELECT core.get_store_balances_report(
            CAST(? AS text),
            CAST(? AS bigint)
        ) AS report
    ", [$schema, $storeId]);

        $firstReport = json_decode(
            $first->report,
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $secondReport = json_decode(
            $second->report,
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $this->assertCount(1, $firstReport['data']);
        $this->assertCount(1, $secondReport['data']);

        $firstRow = $firstReport['data'][0];
        $secondRow = $secondReport['data'][0];

        // Идентификаторы совпадают.
        $this->assertEquals($storeId, $firstRow['store_id']);
        $this->assertEquals($storeId, $secondRow['store_id']);

        $this->assertEquals($materialId, $firstRow['material_id']);
        $this->assertEquals($materialId, $secondRow['material_id']);

        // Первая клиника.
        $this->assertEquals(2, $firstRow['qty']);
        $this->assertEquals(20, $firstRow['fact_qty']);
        $this->assertEquals(200, $firstRow['cost_left']);
        $this->assertEquals(200, $firstReport['summary']['cost_total']);

        // Вторая клиника.
        $this->assertEquals(5, $secondRow['qty']);
        $this->assertEquals(50, $secondRow['fact_qty']);
        $this->assertEquals(900, $secondRow['cost_left']);
        $this->assertEquals(900, $secondReport['summary']['cost_total']);

        $this->assertSame(
            'Second Clinic Material',
            $secondRow['material_name']
        );

        $this->assertNotSame(
            $firstRow['material_name'],
            $secondRow['material_name']
        );

        $this->assertEquals(1, $firstReport['summary']['materials_count']);
        $this->assertEquals(1, $secondReport['summary']['materials_count']);
    }

    protected function createSecondClinicSchema(
        int $clinicId = 2,
        bool $withAccessTables = false
    ): string {
        $this->assertSame(
            'dentalcare_test',
            DB::selectOne('SELECT current_database() AS name')->name
        );

        $this->assertGreaterThan(0, $clinicId);
        $this->assertNotSame($this->clinicId, $clinicId);

        $schema = "clinic_{$clinicId}";

        DB::statement("CREATE SCHEMA {$schema}");

        $tables = [
            'stores',
            'materials',
            'material_categories',
            'units',
            'store_balances',
            'store_batches',
            'store_movements',
        ];

        if ($withAccessTables) {
            $tables = array_merge($tables, [
                'clinic_filials',
                'clinic_filial_user',
                'roles',
                'permissions',
                'role_has_permissions',
            ]);
        }

        foreach ($tables as $table) {
            DB::statement("
            CREATE TABLE {$schema}.{$table}
            (LIKE clinic_1.{$table} INCLUDING ALL)
        ");
        }

        return $schema;
    }

    protected function createSecondClinic(): int
    {
        $token = Str::uuid()->toString();

        return (int) DB::table('core.clinics')->insertGetId([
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


    #[DataProvider('reportModes')]
    public function test_employee_cannot_access_another_clinic_report(?string $asOf): void
    {
        $this->createReportContext([
            'report-all',
            'store-all',
        ]);

        $own = $this->createPostedInvoice();

        $storeId = (int) $own['store_id'];

        $secondClinicId = $this->createSecondClinic();

        $schema = $this->createSecondClinicSchema(
            $secondClinicId
        );

        // Создаём склад с таким же ID в другой клинике.
        DB::statement("
        INSERT INTO {$schema}.stores
        SELECT * FROM clinic_1.stores
        WHERE id = ?
    ", [$storeId]);

        DB::table("{$schema}.stores")
            ->where('id', $storeId)
            ->update([
                'clinic_id' => $secondClinicId,
                'name' => 'Second Clinic Warehouse',
            ]);

        // Проверяем существование чужого склада.
        $this->assertTrue(
            DB::table("{$schema}.stores")
                ->where('id', $storeId)
                ->where('clinic_id', $secondClinicId)
                ->exists()
        );

        // Пользователь не является сотрудником второй клиники.
        $this->assertFalse(
            DB::table('core.clinic_user')
                ->where('clinic_id', $secondClinicId)
                ->where('user_id', $this->clinicUser->id)
                ->exists()
        );

        // В собственной клинике доступ разрешён.
        $this->get($this->reportUrl([
            'store_id' => $storeId,
        ], $asOf))->assertOk();

        // Подменяем tenant-контекст.
        $this->withSession([
            'clinic_id' => $secondClinicId,
            'filial_id' => $this->filialId,
        ]);

        // Несмотря на совпадающий ID склада,
        // доступ к чужой клинике запрещён.
        $this->get($this->reportUrl([
            'store_id' => $storeId,
        ], $asOf))->assertForbidden();

        // Возвращаем исходный контекст.
        $this->withSession([
            'clinic_id' => $this->clinicId,
            'filial_id' => $this->filialId,
        ]);

        $this->get($this->reportUrl([
            'store_id' => $storeId,
        ], $asOf))->assertOk();
    }

    #[DataProvider('reportModes')]
    public function test_employee_cannot_access_foreign_filial_store(?string $asOf): void
    {
        $this->createReportContext([
            'report-all',
            'store-all',
        ]);

        $own = $this->createPostedInvoice();

        $foreignStoreId = $this->createForeignStore();

        $this->get($this->reportUrl([
            'store_id' => $own['store_id'],
        ], $asOf))->assertOk();

        $this->get($this->reportUrl([
            'store_id' => $foreignStoreId,
        ], $asOf))->assertForbidden();
    }

    public function test_foreign_store_is_not_in_available_stores(): void
    {
        $this->createReportContext([
            'report-all',
            'store-all',
        ]);

        $own = $this->createPostedInvoice();

        $foreignStoreId = $this->createForeignStore();

        $stores = app(
            \App\Services\Reports\StoreAccessService::class
        )->availableStores($this->clinicUser);

        $storeIds = $stores->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $this->assertContains(
            (int) $own['store_id'],
            $storeIds
        );

        $this->assertNotContains(
            $foreignStoreId,
            $storeIds
        );
    }

    #[DataProvider('reportModes')]
    public function test_authorized_user_can_switch_between_clinics_without_data_leakage(?string $asOf): void
    {
        $this->createReportContext();
        $payload = $this->createPostedInvoice();
        $this->dateInvoiceMovements($payload);
        $storeId = (int) $payload['store_id'];
        $materialId = (int) $payload['rows'][0]['product_id'];
        $firstSchema = $this->clinicSchema();
        $secondClinicId = $this->createSecondClinic();
        $schema = $this->createSecondClinicSchema($secondClinicId, true);

        DB::table('core.clinic_user')->insert([
            'clinic_id' => $secondClinicId,
            'user_id' => $this->clinicUser->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach (['material_categories', 'units', 'permissions'] as $table) {
            DB::statement("INSERT INTO {$schema}.{$table} SELECT * FROM {$firstSchema}.{$table}");
        }

        $secondFilialId = DB::table("{$schema}.clinic_filials")->insertGetId([
            'name' => 'Second Clinic Filial',
            'clinic_id' => $secondClinicId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $secondRoleId = DB::table("{$schema}.roles")->insertGetId([
            'name' => 'second-clinic-report-role',
            'guard_name' => 'web',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        foreach (['report-view', 'store-view'] as $permission) {
            $permissionId = DB::table("{$schema}.permissions")
                ->where('name', $permission)->where('guard_name', 'web')->value('id');
            $this->assertNotNull($permissionId);
            DB::table("{$schema}.role_has_permissions")->insert([
                'role_id' => $secondRoleId,
                'permission_id' => $permissionId,
            ]);
        }
        DB::table("{$schema}.clinic_filial_user")->insert([
            'clinic_id' => $secondClinicId,
            'filial_id' => $secondFilialId,
            'user_id' => $this->clinicUser->id,
            'role_id' => $secondRoleId,
            'in_scheduler' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach (['stores' => $storeId, 'materials' => $materialId] as $table => $id) {
            DB::statement("INSERT INTO {$schema}.{$table} SELECT * FROM {$firstSchema}.{$table} WHERE id = ?", [$id]);
        }
        foreach (['store_balances', 'store_batches', 'store_movements'] as $table) {
            DB::statement("INSERT INTO {$schema}.{$table} SELECT * FROM {$firstSchema}.{$table} WHERE store_id = ? AND material_id = ?", [$storeId, $materialId]);
        }
        DB::table("{$schema}.stores")->where('id', $storeId)->update([
            'clinic_id' => $secondClinicId,
            'filial_id' => $secondFilialId,
            'name' => 'Second Clinic Warehouse',
        ]);
        DB::table("{$schema}.materials")->where('id', $materialId)->update([
            'name' => 'Second Clinic Material',
        ]);
        DB::table("{$schema}.store_balances")->where('store_id', $storeId)->where('material_id', $materialId)->update([
            'qty' => 5, 'fact_qty' => 50,
        ]);
        DB::table("{$schema}.store_batches")->where('store_id', $storeId)->where('material_id', $materialId)->update([
            'qty' => 5, 'qty_left' => 5, 'fact_qty' => 50, 'fact_qty_left' => 50,
            'price_per_unit' => 18, 'cost_total' => 900, 'cost_left' => 900,
        ]);

        DB::table("{$schema}.store_movements")
            ->where('store_id', $storeId)
            ->where('material_id', $materialId)
            ->update([
                'qty' => 5,
                'fact_qty' => 50,
                'uses_qty' => 0,
                'price_per_unit' => 18,
                'cost_amount' => 900,
            ]);

        $firstName = DB::table("{$firstSchema}.materials")->where('id', $materialId)->value('name');
        $firstStoreName = DB::table("{$firstSchema}.stores")->where('id', $storeId)->value('name');
        $firstRole = DB::table("{$firstSchema}.roles")->where('id', $this->roleId)->value('name');
        $originalSearchPath = DB::selectOne('SHOW search_path')->search_path;

        $contexts = [
            [$this->clinicId, $this->filialId, $firstName, $firstStoreName, $firstRole, 2, 20, 200],
            [$secondClinicId, $secondFilialId, 'Second Clinic Material', 'Second Clinic Warehouse', 'second-clinic-report-role', 5, 50, 900],
            [$this->clinicId, $this->filialId, $firstName, $firstStoreName, $firstRole, 2, 20, 200],
        ];

        foreach ($contexts as [$clinicId, $filialId, $name, $storeName, $role, $qty, $factQty, $cost]) {
            $this->withSession(['clinic_id' => $clinicId, 'filial_id' => $filialId]);
            $this->get($this->reportUrl(['store_id' => $storeId], $asOf))
                ->assertOk()
                ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                    ->component('Report/Store/Balance')
                    ->where('filters.as_of', $asOf)
                    ->where('auth.clinic_id', $clinicId)
                    ->where('auth.filial_id', $filialId)
                    ->where('auth.role', [$role])
                    ->where('auth.can.report-view', true)
                    ->where('auth.can.store-view', true)
                    ->has('stores', 1)
                    ->where('stores.0.id', $storeId)
                    ->where('stores.0.name', $storeName)
                    ->has('report.data', 1)
                    ->where('report.data.0.store_id', $storeId)
                    ->where('report.data.0.material_id', $materialId)
                    ->where('report.data.0.material_name', $name)
                    ->where('report.data.0.qty', fn ($value) => (float) $value === (float) $qty)
                    ->where('report.data.0.fact_qty', fn ($value) => (float) $value === (float) $factQty)
                    ->where('report.data.0.cost_left', fn ($value) => (float) $value === (float) $cost)
                    ->where('report.summary.cost_total', fn ($value) => (float) $value === (float) $cost)
                    ->where('report.summary.materials_count', 1)
                );
            $this->assertSame($originalSearchPath, DB::selectOne('SHOW search_path')->search_path);
        }
    }

    #[DataProvider('reportModes')]
    public function test_owner_defaults_to_current_filial_store(?string $asOf): void
    {
        $this->createReportContext();
        DB::table('core.clinics')->where('id', $this->clinicId)
            ->update(['user_id' => $this->clinicUser->id]);

        $own = $this->createPostedInvoice();
        $this->dateInvoiceMovements($own);
        $mainStoreId = $this->createMainStore();
        $this->createForeignStore();

        $this->get($this->reportUrl([], $asOf))
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->component('Report/Store/Balance')
                ->where('filters.store_id', (int) $own['store_id'])
                ->where('filters.as_of', $asOf)
                ->has('report.data', 1)
                ->where('report.summary.cost_total', fn ($value) => (float) $value === 200.0)
                ->etc());

        $this->get($this->reportUrl(['store_id' => $mainStoreId], $asOf))
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->where('filters.store_id', $mainStoreId)
                ->where('filters.as_of', $asOf)
                ->has('report.data', 0)
                ->etc());
    }

    #[DataProvider('reportModes')]
    public function test_employee_defaults_to_current_filial_store(?string $asOf): void
    {
        $this->createReportContext();
        $own = $this->createPostedInvoice();
        $this->dateInvoiceMovements($own);
        $this->createMainStore();
        $this->createForeignStore();

        $this->get($this->reportUrl([], $asOf))
            ->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->where('filters.store_id', (int) $own['store_id'])
                ->where('filters.as_of', $asOf)
                ->has('report.data', 1)
                ->etc());
    }
}
