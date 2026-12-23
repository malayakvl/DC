<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\StoreReportTestCase;

class StoreMaterialSettingIsolationTest extends StoreReportTestCase
{
    private int $secondClinicId;
    private string $secondSchema;

    private function fixture(): array
    {
        $this->createReportContext(['store-edit']);

        $invoice = $this->createPostedInvoice();

        $data = [
            'store_id' => (int) $invoice['store_id'],
            'material_id' => (int) $invoice['rows'][0]['product_id'],
            'min_qty' => '1.0000',
            'min_fact_qty' => '5.5000',
            'min_uses_left' => null,
            'is_monitored' => true,
            'analysis_days' => 30,
            'lead_time_days' => 7,
            'safety_days' => 3,
        ];

        $this->postJson(
            route('store.material-settings.save'),
            $data
        )->assertOk();

        $this->createSecondClinic($data);

        return $data;
    }


    private function createSecondClinic(array $data): void
    {
        $this->assertSame(
            'dentalcare_test',
            DB::selectOne(
                'SELECT current_database() AS name'
            )->name
        );

        $this->assertSame(1, DB::transactionLevel());

        $sourceSchema = $this->clinicSchema();

        $clinic = (array) DB::table('core.clinics')
            ->where('id', $this->clinicId)
            ->sole();

        unset($clinic['id']);

        $clinic['name'] = 'Isolation Clinic ' . Str::uuid();
        $clinic['created_at'] = now();
        $clinic['updated_at'] = now();

        $this->secondClinicId = (int) DB::table(
            'core.clinics'
        )->insertGetId($clinic);

        $this->secondSchema = 'clinic_' . $this->secondClinicId;

        $targetSchema = $this->secondSchema;

        $this->assertMatchesRegularExpression(
            '/^clinic_[1-9][0-9]*$/',
            $targetSchema
        );

        $this->assertFalse(
            DB::table('information_schema.schemata')
                ->where('schema_name', $targetSchema)
                ->exists()
        );

        DB::statement("CREATE SCHEMA {$targetSchema}");

        $tables = [
            'clinic_filials',
            'clinic_filial_user',
            'roles',
            'permissions',
            'role_has_permissions',
            'stores',
            'materials',
            'material_categories',
            'units',
            'suppliers',
            'store_material_settings',
            'store_balances',
            'store_batches',
            'store_movements',
            'supplier_movements',
            'act_material_financials',
            'act_service_financials',
        ];

        foreach ($tables as $table) {
            DB::statement("
            CREATE TABLE {$targetSchema}.{$table}
            (
                LIKE {$sourceSchema}.{$table}
                INCLUDING ALL
            )
        ");

            // Получаем только столбцы, доступные для INSERT.
            // Generated columns PostgreSQL рассчитает сам.
            $columns = DB::table('information_schema.columns')
                ->where('table_schema', $sourceSchema)
                ->where('table_name', $table)
                ->where('is_generated', 'NEVER')
                ->orderBy('ordinal_position')
                ->pluck('column_name')
                ->map(
                    static fn (string $column): string =>
                        '"' . str_replace('"', '""', $column) . '"'
                )
                ->implode(', ');

            $this->assertNotEmpty(
                $columns,
                "No insertable columns found for {$table}"
            );

            // Сохраняем исходные идентификаторы,
            // включая GENERATED ALWAYS AS IDENTITY.
            DB::statement("
            INSERT INTO {$targetSchema}.{$table}
                ({$columns})
            OVERRIDING SYSTEM VALUE
            SELECT {$columns}
            FROM {$sourceSchema}.{$table}
        ");

            // Синхронизируем независимые identity sequences.
            // Обычные serial sequences не изменяем:
            // их defaults могут ссылаться на исходную схему.
            $identityColumns = DB::table(
                'information_schema.columns'
            )
                ->where('table_schema', $targetSchema)
                ->where('table_name', $table)
                ->where('is_identity', 'YES')
                ->pluck('column_name');

            foreach ($identityColumns as $column) {
                $sequence = DB::selectOne(
                    'SELECT pg_get_serial_sequence(?, ?) AS name',
                    [
                        "{$targetSchema}.{$table}",
                        $column,
                    ]
                )->name;

                $this->assertNotNull($sequence);

                $maxId = DB::table(
                    "{$targetSchema}.{$table}"
                )->max($column);

                if ($maxId !== null) {
                    DB::selectOne(
                        'SELECT setval(CAST(? AS regclass), ?, true)',
                        [$sequence, $maxId]
                    );
                }
            }

            $this->assertEquals(
                DB::table("{$sourceSchema}.{$table}")->count(),
                DB::table("{$targetSchema}.{$table}")->count(),
                "Row count mismatch for {$table}"
            );
        }

        DB::table("{$targetSchema}.clinic_filials")
            ->update([
                'clinic_id' => $this->secondClinicId,
            ]);

        DB::table("{$targetSchema}.clinic_filial_user")
            ->update([
                'clinic_id' => $this->secondClinicId,
            ]);

        DB::table("{$targetSchema}.stores")
            ->update([
                'clinic_id' => $this->secondClinicId,
            ]);

        DB::table("{$targetSchema}.stores")
            ->where('id', $data['store_id'])
            ->update([
                'name' => 'Second Clinic Store',
            ]);

        DB::table("{$targetSchema}.materials")
            ->where('id', $data['material_id'])
            ->update([
                'name' => 'Second Clinic Material',
            ]);

        $this->settingsQuery($targetSchema, $data)
            ->update([
                'min_qty' => '99.0000',
                'min_fact_qty' => '500.0000',
                'analysis_days' => 90,
                'lead_time_days' => 21,
                'safety_days' => 10,
            ]);

        DB::table('core.clinic_user')->insert([
            'clinic_id' => $this->secondClinicId,
            'user_id' => $this->clinicUser->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $first = $this
            ->settingsQuery($sourceSchema, $data)
            ->sole();

        $second = $this
            ->settingsQuery($targetSchema, $data)
            ->sole();

        $this->assertEquals($first->id, $second->id);
        $this->assertEquals($first->store_id, $second->store_id);
        $this->assertEquals($first->material_id, $second->material_id);

        $this->assertDecimal('1', $first->min_qty);
        $this->assertDecimal('99', $second->min_qty);
    }


    private function settingsQuery(
        string $schema,
        array $data
    ) {
        return DB::table("{$schema}.store_material_settings")
            ->where('store_id', $data['store_id'])
            ->where('material_id', $data['material_id']);
    }

    private function settingsSnapshot(string $schema): array
    {
        return DB::table("{$schema}.store_material_settings")
            ->orderBy('id')
            ->get()
            ->toArray();
    }

    private function inventorySnapshot(string $schema): array
    {
        $snapshot = [];

        $tables = [
            'store_batches',
            'store_movements',
            'supplier_movements',
            'act_material_financials',
            'act_service_financials',
            'materials',
            'stores',
        ];

        foreach ($tables as $table) {
            $snapshot[$table] = DB::table("{$schema}.{$table}")
                ->orderBy('id')
                ->get()
                ->toArray();
        }

        $snapshot['store_balances'] = DB::table(
            "{$schema}.store_balances"
        )
            ->orderBy('store_id')
            ->orderBy('material_id')
            ->get()
            ->toArray();

        return $snapshot;
    }

    private function bothInventories(): array
    {
        return [
            'first' => $this->inventorySnapshot(
                $this->clinicSchema()
            ),

            'second' => $this->inventorySnapshot(
                $this->secondSchema
            ),
        ];
    }

    private function switchToClinic(int $clinicId): void
    {
        $this->withSession([
            'clinic_id' => $clinicId,
            'filial_id' => $this->filialId,
        ]);
    }

    private function indexUrl(array $data): string
    {
        return route('store.material-settings.index', [
            'storeId' => $data['store_id'],
        ]);
    }

    private function destroyUrl(array $data): string
    {
        return route('store.material-settings.destroy', [
            'storeId' => $data['store_id'],
            'materialId' => $data['material_id'],
        ]);
    }

    private function saveUrl(): string
    {
        return route('store.material-settings.save');
    }

    private function assertDecimal(
        string $expected,
        mixed $actual
    ): void {
        $this->assertNotNull($actual);

        $this->assertSame(
            0,
            bccomp($expected, (string) $actual, 4)
        );
    }

    public function test_get_returns_only_current_clinic_settings(): void
    {
        $data = $this->fixture();

        $firstSchema = $this->clinicSchema();

        $beforeFirst = $this->settingsSnapshot($firstSchema);
        $beforeSecond = $this->settingsSnapshot($this->secondSchema);
        $beforeInventory = $this->bothInventories();

        $firstMaterial = DB::table("{$firstSchema}.materials")
            ->where('id', $data['material_id'])
            ->sole();

        $this->switchToClinic($this->clinicId);

        $first = $this->getJson(
            $this->indexUrl($data)
        )
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath(
                'data.0.material_name',
                $firstMaterial->name
            )
            ->json('data.0');

        $this->assertDecimal('1', $first['min_qty']);
        $this->assertDecimal('5.5', $first['min_fact_qty']);

        $this->switchToClinic($this->secondClinicId);

        $second = $this->getJson(
            $this->indexUrl($data)
        )
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath(
                'data.0.material_name',
                'Second Clinic Material'
            )
            ->json('data.0');

        $this->assertDecimal('99', $second['min_qty']);
        $this->assertDecimal('500', $second['min_fact_qty']);

        $this->assertEquals($first['id'], $second['id']);

        $this->assertEquals(
            $beforeFirst,
            $this->settingsSnapshot($firstSchema)
        );

        $this->assertEquals(
            $beforeSecond,
            $this->settingsSnapshot($this->secondSchema)
        );

        $this->assertEquals(
            $beforeInventory,
            $this->bothInventories()
        );
    }

    public function test_update_does_not_modify_another_clinic(): void
    {
        $data = $this->fixture();

        $firstSchema = $this->clinicSchema();

        $beforeSecond = $this->settingsSnapshot(
            $this->secondSchema
        );

        $beforeInventory = $this->bothInventories();

        $this->switchToClinic($this->clinicId);

        $this->postJson(
            $this->saveUrl(),
            array_replace($data, [
                'min_qty' => '7.0000',
                'min_fact_qty' => '25.0000',
                'analysis_days' => 45,
            ])
        )->assertOk();

        $first = $this->settingsQuery(
            $firstSchema,
            $data
        )->sole();

        $this->assertDecimal('7', $first->min_qty);
        $this->assertDecimal('25', $first->min_fact_qty);
        $this->assertEquals(45, $first->analysis_days);

        $this->assertEquals(
            $beforeSecond,
            $this->settingsSnapshot($this->secondSchema)
        );

        $beforeFirst = $this->settingsSnapshot($firstSchema);

        $this->switchToClinic($this->secondClinicId);

        $this->postJson(
            $this->saveUrl(),
            array_replace($data, [
                'min_qty' => '123.0000',
                'min_fact_qty' => '750.0000',
                'analysis_days' => 120,
            ])
        )->assertOk();

        $second = $this->settingsQuery(
            $this->secondSchema,
            $data
        )->sole();

        $this->assertDecimal('123', $second->min_qty);
        $this->assertDecimal('750', $second->min_fact_qty);
        $this->assertEquals(120, $second->analysis_days);

        $this->assertEquals(
            $beforeFirst,
            $this->settingsSnapshot($firstSchema)
        );

        $this->assertEquals(
            $beforeInventory,
            $this->bothInventories()
        );
    }

    public function test_delete_does_not_remove_another_clinic_settings(): void
    {
        $data = $this->fixture();

        $firstSchema = $this->clinicSchema();

        $beforeSecond = $this->settingsSnapshot(
            $this->secondSchema
        );

        $beforeInventory = $this->bothInventories();

        $this->switchToClinic($this->clinicId);

        $this->deleteJson(
            $this->destroyUrl($data)
        )->assertOk();

        $this->assertSame(
            0,
            $this->settingsQuery($firstSchema, $data)->count()
        );

        $this->assertEquals(
            $beforeSecond,
            $this->settingsSnapshot($this->secondSchema)
        );

        // Перша клініка повертається до автоматичного моніторингу.
        $this->getJson(
            $this->indexUrl($data)
        )
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', null)
            ->assertJsonPath('data.0.store_id', $data['store_id'])
            ->assertJsonPath('data.0.material_id', $data['material_id'])
            ->assertJsonPath('data.0.monitoring_mode', 'automatic')
            ->assertJsonPath('data.0.is_monitored', true)
            ->assertJsonPath('data.0.min_qty', null)
            ->assertJsonPath('data.0.min_fact_qty', null)
            ->assertJsonPath('data.0.min_uses_left', null)
            ->assertJsonPath('data.0.analysis_days', 30)
            ->assertJsonPath('data.0.lead_time_days', 7)
            ->assertJsonPath('data.0.safety_days', 3)
            ->assertJsonPath('summary.total', 1)
            ->assertJsonPath('summary.automatic', 1)
            ->assertJsonPath('summary.custom', 0)
            ->assertJsonPath('summary.excluded', 0);

        // Автоматичний моніторинг не створює запис налаштувань.
        $this->assertSame(
            0,
            $this->settingsQuery($firstSchema, $data)->count()
        );

        $this->switchToClinic($this->secondClinicId);

        // Друга клініка зберігає власні налаштування.
        $result = $this->getJson(
            $this->indexUrl($data)
        )
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.store_id', $data['store_id'])
            ->assertJsonPath('data.0.material_id', $data['material_id'])
            ->assertJsonPath(
                'data.0.material_name',
                'Second Clinic Material'
            )
            ->assertJsonPath('data.0.monitoring_mode', 'custom')
            ->assertJsonPath('data.0.is_monitored', true)
            ->assertJsonPath('data.0.analysis_days', 90)
            ->assertJsonPath('data.0.lead_time_days', 21)
            ->assertJsonPath('data.0.safety_days', 10)
            ->assertJsonPath('summary.total', 1)
            ->assertJsonPath('summary.automatic', 0)
            ->assertJsonPath('summary.custom', 1)
            ->assertJsonPath('summary.excluded', 0)
            ->json('data.0');

        $this->assertDecimal('99', $result['min_qty']);
        $this->assertDecimal('500', $result['min_fact_qty']);

        $this->switchToClinic($this->clinicId);

        // Повторне видалення неіснуючих налаштувань.
        $this->deleteJson(
            $this->destroyUrl($data)
        )->assertNotFound();

        $this->assertSame(
            0,
            $this->settingsQuery($firstSchema, $data)->count()
        );

        $this->assertEquals(
            $beforeSecond,
            $this->settingsSnapshot($this->secondSchema)
        );

        $this->assertEquals(
            $beforeInventory,
            $this->bothInventories()
        );
    }

    public function test_create_does_not_overwrite_another_clinic_settings(): void
    {
        $data = $this->fixture();

        $firstSchema = $this->clinicSchema();

        $this->switchToClinic($this->clinicId);

        $this->deleteJson(
            $this->destroyUrl($data)
        )->assertOk();

        $beforeSecond = $this->settingsSnapshot(
            $this->secondSchema
        );

        $beforeInventory = $this->bothInventories();

        $this->postJson(
            $this->saveUrl(),
            array_replace($data, [
                'min_qty' => '4.0000',
                'min_fact_qty' => '15.0000',
            ])
        )->assertOk();

        $this->assertSame(
            1,
            $this->settingsQuery($firstSchema, $data)->count()
        );

        $first = $this->settingsQuery(
            $firstSchema,
            $data
        )->sole();

        $this->assertDecimal('4', $first->min_qty);
        $this->assertDecimal('15', $first->min_fact_qty);

        $this->assertEquals(
            $beforeSecond,
            $this->settingsSnapshot($this->secondSchema)
        );

        $this->assertEquals(
            $beforeInventory,
            $this->bothInventories()
        );
    }

    public function test_clinic_without_membership_cannot_be_accessed(): void
    {
        $data = $this->fixture();

        DB::table('core.clinic_user')
            ->where('clinic_id', $this->secondClinicId)
            ->where('user_id', $this->clinicUser->id)
            ->delete();

        $beforeFirst = $this->settingsSnapshot(
            $this->clinicSchema()
        );

        $beforeSecond = $this->settingsSnapshot(
            $this->secondSchema
        );

        $beforeInventory = $this->bothInventories();

        $this->switchToClinic($this->secondClinicId);

        $this->getJson(
            $this->indexUrl($data)
        )->assertForbidden();

        $this->postJson(
            $this->saveUrl(),
            array_replace($data, [
                'min_qty' => '999.0000',
            ])
        )->assertForbidden();

        $this->deleteJson(
            $this->destroyUrl($data)
        )->assertForbidden();

        $this->assertEquals(
            $beforeFirst,
            $this->settingsSnapshot($this->clinicSchema())
        );

        $this->assertEquals(
            $beforeSecond,
            $this->settingsSnapshot($this->secondSchema)
        );

        $this->assertEquals(
            $beforeInventory,
            $this->bothInventories()
        );
    }

    public function test_middleware_restores_previous_search_path(): void
    {
        $data = $this->fixture();

        $originalPath = DB::selectOne(
            'SHOW search_path'
        )->search_path;

        try {
            DB::selectOne(
                "SELECT set_config('search_path', ?, false)",
                [
                    "{$this->secondSchema}, public, core",
                ]
            );

            $previousPath = DB::selectOne(
                'SHOW search_path'
            )->search_path;

            $this->switchToClinic($this->clinicId);

            $result = $this->getJson(
                $this->indexUrl($data)
            )
                ->assertOk()
                ->assertJsonCount(1, 'data')
                ->json('data.0');

            $this->assertDecimal('1', $result['min_qty']);

            $this->assertSame(
                $previousPath,
                DB::selectOne('SHOW search_path')->search_path
            );

            $this->postJson(
                $this->saveUrl(),
                array_replace($data, [
                    'min_qty' => '-1',
                ])
            )->assertUnprocessable();

            $this->assertSame(
                $previousPath,
                DB::selectOne('SHOW search_path')->search_path
            );
        } finally {
            DB::selectOne(
                "SELECT set_config('search_path', ?, false)",
                [$originalPath]
            );
        }
    }
}
