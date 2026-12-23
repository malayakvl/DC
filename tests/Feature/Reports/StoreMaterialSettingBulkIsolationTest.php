<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\StoreReportTestCase;

class StoreMaterialSettingBulkIsolationTest extends StoreReportTestCase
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

    private function bulk(array $data, bool $monitored)
    {
        return $this->postJson(route('store.material-settings.bulk'), [
            'store_id' => $data['store_id'],
            'material_ids' => $data['material_ids'] ?? [$data['material_id']],
            'is_monitored' => $monitored,
        ]);
    }

    private function assertDecimal(string $expected, mixed $actual): void
    {
        $this->assertNotNull($actual);
        $this->assertSame(0, bccomp($expected, (string) $actual, 4));
    }

    private function assertCounts($response, int $created, int $updated, int $unchanged): void
    {
        $response->assertOk()
            ->assertJsonPath('data.requested', $created + $updated + $unchanged)
            ->assertJsonPath('data.created', $created)
            ->assertJsonPath('data.updated', $updated)
            ->assertJsonPath('data.unchanged', $unchanged);
    }

    private function bothSettings(): array
    {
        return [
            $this->settingsSnapshot($this->clinicSchema()),
            $this->settingsSnapshot($this->secondSchema),
        ];
    }

    public function test_bulk_updates_are_isolated_in_both_directions(): void
    {
        $data = $this->fixture();
        $inventory = $this->bothInventories();

        foreach ([
            [$this->clinicId, $this->clinicSchema(), $this->secondSchema],
            [$this->secondClinicId, $this->secondSchema, $this->clinicSchema()],
        ] as [$clinicId, $schema, $otherSchema]) {
            $this->switchToClinic($clinicId);
            $other = $this->settingsSnapshot($otherSchema);
            $original = $this->settingsQuery($schema, $data)->sole();

            foreach ([false, true] as $monitored) {
                $this->travel(2)->seconds();
                $this->assertCounts($this->bulk($data, $monitored), 0, 1, 0);
                $actual = $this->settingsQuery($schema, $data)->sole();
                $this->assertSame($monitored, (bool) $actual->is_monitored);
                $expected = clone $original;
                $expected->is_monitored = $actual->is_monitored;
                $expected->updated_at = $actual->updated_at;
                $this->assertEquals($expected, $actual);
                $this->assertEquals($other, $this->settingsSnapshot($otherSchema));
                $this->assertEquals($inventory, $this->bothInventories());
                $this->getJson(route('store.material-settings.index', ['storeId' => $data['store_id']]))
                    ->assertOk()->assertJsonCount(1, 'data')
                    ->assertJsonPath('data.0.is_monitored', $monitored)
                    ->assertJsonPath('data.0.monitoring_mode', $monitored ? 'custom' : 'excluded');
                $before = $this->bothSettings();
                $this->travel(2)->seconds();
                $this->assertCounts($this->bulk($data, $monitored), 0, 0, 1);
                $this->assertEquals($before, $this->bothSettings());
                $this->assertEquals($inventory, $this->bothInventories());
            }
        }
    }

    public function test_bulk_insert_does_not_overwrite_other_clinic(): void
    {
        $data = $this->fixture();
        $inventory = $this->bothInventories();
        foreach ([
            [$this->clinicId, $this->clinicSchema(), $this->secondSchema],
            [$this->secondClinicId, $this->secondSchema, $this->clinicSchema()],
        ] as [$clinicId, $schema, $otherSchema]) {
            $this->switchToClinic($clinicId);
            $this->deleteJson(route('store.material-settings.destroy', [
                'storeId' => $data['store_id'], 'materialId' => $data['material_id'],
            ]))->assertOk();
            $other = $this->settingsSnapshot($otherSchema);
            $this->assertCounts($this->bulk($data, true), 0, 0, 1);
            $this->assertSame(0, $this->settingsQuery($schema, $data)->count());
            $this->assertCounts($this->bulk($data, false), 1, 0, 0);
            $row = $this->settingsQuery($schema, $data)->sole();
            $this->assertFalse((bool) $row->is_monitored);
            foreach (['min_qty', 'min_fact_qty', 'min_uses_left'] as $field) {
                $this->assertNull($row->{$field});
            }
            $this->assertEquals(30, $row->analysis_days);
            $this->assertEquals(7, $row->lead_time_days);
            $this->assertEquals(3, $row->safety_days);
            $this->assertEquals($other, $this->settingsSnapshot($otherSchema));
            $this->assertEquals($inventory, $this->bothInventories());
        }
    }

    public function test_receipt_history_is_not_shared_between_clinics(): void
    {
        $data = $this->fixture();
        // Прибираємо історію лише у тестовій копії tenant-схеми.
        DB::table("{$this->secondSchema}.store_movements")
            ->where('store_id', $data['store_id'])
            ->where('material_id', $data['material_id'])
            ->where('direction', 1)->delete();
        $this->switchToClinic($this->secondClinicId);
        $settings = $this->bothSettings();
        $inventory = $this->bothInventories();
        foreach ([false, true] as $monitored) {
            $this->bulk($data, $monitored)->assertUnprocessable()
                ->assertJsonValidationErrors(['material_ids']);
            $this->assertEquals($settings, $this->bothSettings());
            $this->assertEquals($inventory, $this->bothInventories());
        }
        $this->switchToClinic($this->clinicId);
        $this->assertCounts($this->bulk($data, false), 0, 1, 0);
        $this->assertEquals($settings[1], $this->settingsSnapshot($this->secondSchema));
        $this->assertEquals($inventory, $this->bothInventories());
    }

    public function test_clinic_without_membership_cannot_use_bulk(): void
    {
        $data = $this->fixture();
        DB::table('core.clinic_user')->where('clinic_id', $this->secondClinicId)
            ->where('user_id', $this->clinicUser->id)->delete();
        $settings = $this->bothSettings();
        $inventory = $this->bothInventories();
        $this->switchToClinic($this->secondClinicId);
        foreach ([false, true] as $monitored) {
            $this->bulk($data, $monitored)->assertForbidden();
            $this->assertEquals($settings, $this->bothSettings());
            $this->assertEquals($inventory, $this->bothInventories());
        }
    }

    public function test_bulk_restores_previous_search_path(): void
    {
        $data = $this->fixture();
        $original = DB::selectOne('SHOW search_path')->search_path;
        $other = $this->settingsSnapshot($this->secondSchema);
        $inventory = $this->bothInventories();
        try {
            DB::selectOne("SELECT set_config('search_path', ?, false)", ["{$this->secondSchema}, public, core"]);
            $previous = DB::selectOne('SHOW search_path')->search_path;
            $this->switchToClinic($this->clinicId);
            $this->assertCounts($this->bulk($data, false), 0, 1, 0);
            $this->assertFalse((bool) $this->settingsQuery($this->clinicSchema(), $data)->sole()->is_monitored);
            $this->assertSame($previous, DB::selectOne('SHOW search_path')->search_path);
            $settings = $this->bothSettings();
            $invalid = array_replace($data, ['material_ids' => []]);
            $this->bulk($invalid, true)->assertUnprocessable()->assertJsonValidationErrors(['material_ids']);
            $this->assertSame($previous, DB::selectOne('SHOW search_path')->search_path);
            $this->assertEquals($settings, $this->bothSettings());
            $this->assertEquals($other, $this->settingsSnapshot($this->secondSchema));
            $this->assertEquals($inventory, $this->bothInventories());
        } finally {
            DB::selectOne("SELECT set_config('search_path', ?, false)", [$original]);
        }
    }
}
