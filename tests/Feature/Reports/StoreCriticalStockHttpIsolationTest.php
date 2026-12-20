<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\StoreReportTestCase;

class StoreCriticalStockHttpIsolationTest extends StoreReportTestCase
{
    private function createFixture(): array
    {
        $this->createReportContext();

        $payload = $this->createPostedInvoice();

        $storeId = (int) $payload['store_id'];
        $materialId = (int) $payload['rows'][0]['product_id'];

        DB::table($this->clinicTable('materials'))
            ->where('id', $materialId)
            ->update([
                'name' => 'Clinic A Material',
            ]);

        DB::table($this->clinicTable('store_material_settings'))
            ->insert([
                'store_id' => $storeId,
                'material_id' => $materialId,
                'min_qty' => null,
                'min_fact_qty' => '25.0000',
                'min_uses_left' => null,
                'is_monitored' => true,
                'analysis_days' => 30,
                'lead_time_days' => 7,
                'safety_days' => 3,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

        $secondClinic = $this->createSecondClinic();

        $schemaB = $secondClinic['schema'];

        DB::table("{$schemaB}.materials")
            ->where('id', $materialId)
            ->update([
                'name' => 'Clinic B Material',
            ]);

        DB::table("{$schemaB}.store_material_settings")
            ->where('store_id', $storeId)
            ->where('material_id', $materialId)
            ->update([
                'min_fact_qty' => '5.0000',
                'analysis_days' => 90,
                'lead_time_days' => 21,
                'safety_days' => 10,
            ]);

        return [
            'clinic_a' => $this->clinicId,
            'clinic_b' => $secondClinic['clinic_id'],
            'schema_a' => $this->clinicSchema(),
            'schema_b' => $schemaB,
            'store_id' => $storeId,
            'material_id' => $materialId,
        ];
    }

    private function createSecondClinic(): array
    {
        $this->assertSame(
            'dentalcare_test',
            DB::selectOne(
                'SELECT current_database() AS name'
            )->name
        );

        $this->assertSame(
            1,
            DB::transactionLevel()
        );

        $sourceSchema = $this->clinicSchema();

        $clinic = (array) DB::table('core.clinics')
            ->where('id', $this->clinicId)
            ->first();

        unset($clinic['id']);

        $clinic['name'] = 'Isolation Clinic ' . Str::uuid();
        $clinic['created_at'] = now();
        $clinic['updated_at'] = now();

        $clinicId = (int) DB::table('core.clinics')
            ->insertGetId($clinic);

        $targetSchema = "clinic_{$clinicId}";

        DB::statement(
            "CREATE SCHEMA {$targetSchema}"
        );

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

            // Generated columns обчислюються PostgreSQL.
            $columns = DB::table('information_schema.columns')
                ->where('table_schema', $sourceSchema)
                ->where('table_name', $table)
                ->where('is_generated', 'NEVER')
                ->orderBy('ordinal_position')
                ->pluck('column_name')
                ->map(
                    fn ($column) =>
                        '"' . str_replace('"', '""', $column) . '"'
                )
                ->implode(', ');

            DB::statement("
                INSERT INTO {$targetSchema}.{$table}
                    ({$columns})
                OVERRIDING SYSTEM VALUE
                SELECT {$columns}
                FROM {$sourceSchema}.{$table}
            ");

            // Синхронізуємо лише незалежні identity sequences.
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

                $maximum = DB::table(
                    "{$targetSchema}.{$table}"
                )->max($column);

                if ($sequence !== null && $maximum !== null) {
                    DB::selectOne(
                        'SELECT setval(CAST(? AS regclass), ?, true)',
                        [
                            $sequence,
                            $maximum,
                        ]
                    );
                }
            }

            $this->assertSame(
                DB::table(
                    "{$sourceSchema}.{$table}"
                )->count(),
                DB::table(
                    "{$targetSchema}.{$table}"
                )->count()
            );
        }

        foreach ([
                     'clinic_filials',
                     'clinic_filial_user',
                     'stores',
                 ] as $table) {
            DB::table("{$targetSchema}.{$table}")
                ->update([
                    'clinic_id' => $clinicId,
                ]);
        }

        DB::table('core.clinic_user')
            ->insert([
                'clinic_id' => $clinicId,
                'user_id' => $this->clinicUser->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

        return [
            'clinic_id' => $clinicId,
            'schema' => $targetSchema,
        ];
    }

    private function switchClinic(int $clinicId): void
    {
        $this->withSession([
            'clinic_id' => $clinicId,
            'filial_id' => $this->filialId,
        ]);
    }

    private function reportUrl(
        int $storeId,
        array $filters = []
    ): string {
        return route('reports.critical-stock', [
            ...$filters,
            'store_id' => $storeId,
        ]);
    }

    private function searchPath(): string
    {
        return DB::selectOne(
            'SHOW search_path'
        )->search_path;
    }

    private function schemaSnapshot(string $schema): array
    {
        $snapshot = [];

        $tables = [
            'stores',
            'materials',
            'store_material_settings',
            'store_batches',
            'store_movements',
            'supplier_movements',
            'act_material_financials',
            'act_service_financials',
        ];

        foreach ($tables as $table) {
            $snapshot[$table] = DB::table(
                "{$schema}.{$table}"
            )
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

    public function test_same_ids_return_data_from_current_clinic_only(): void
    {
        $fixture = $this->createFixture();

        $this->switchClinic($fixture['clinic_a']);

        $this->getJson(
            $this->reportUrl($fixture['store_id'])
        )
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath(
                'data.0.material_id',
                $fixture['material_id']
            )
            ->assertJsonPath(
                'data.0.material_name',
                'Clinic A Material'
            )
            ->assertJsonPath('data.0.analysis_days', 30)
            ->assertJsonPath('data.0.status', 'critical')
            ->assertJsonPath('summary.critical', 1)
            ->assertJsonPath('summary.insufficient_data', 0);

        $this->switchClinic($fixture['clinic_b']);

        $this->getJson(
            $this->reportUrl($fixture['store_id'])
        )
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath(
                'data.0.material_id',
                $fixture['material_id']
            )
            ->assertJsonPath(
                'data.0.material_name',
                'Clinic B Material'
            )
            ->assertJsonPath('data.0.analysis_days', 90)
            ->assertJsonPath('data.0.lead_time_days', 21)
            ->assertJsonPath('data.0.safety_days', 10)
            ->assertJsonPath(
                'data.0.status',
                'insufficient_data'
            )
            ->assertJsonPath('summary.critical', 0)
            ->assertJsonPath('summary.insufficient_data', 1);

        $this->switchClinic($fixture['clinic_a']);

        $this->getJson(
            $this->reportUrl($fixture['store_id'])
        )
            ->assertOk()
            ->assertJsonPath(
                'data.0.material_name',
                'Clinic A Material'
            )
            ->assertJsonPath('data.0.status', 'critical');
    }

    public function test_stock_values_are_isolated_between_clinics(): void
    {
        $fixture = $this->createFixture();

        $schemaB = $fixture['schema_b'];

        // У другій клініці весь залишок прострочений.
        DB::table("{$schemaB}.store_batches")
            ->where('store_id', $fixture['store_id'])
            ->where('material_id', $fixture['material_id'])
            ->update([
                'expiry_date' => DB::raw('CURRENT_DATE - 1'),
            ]);

        $this->switchClinic($fixture['clinic_a']);

        $first = $this->getJson(
            $this->reportUrl($fixture['store_id'])
        );

        $first
            ->assertOk()
            ->assertJsonPath('data.0.status', 'critical')
            ->assertJsonPath('summary.out_of_stock', 0);

        $this->assertSame(
            0,
            bccomp(
                (string) $first->json(
                    'data.0.available_fact_qty'
                ),
                '20.0000',
                4
            )
        );

        $this->switchClinic($fixture['clinic_b']);

        $second = $this->getJson(
            $this->reportUrl($fixture['store_id'])
        );

        $second
            ->assertOk()
            ->assertJsonPath(
                'data.0.status',
                'out_of_stock'
            )
            ->assertJsonPath('summary.out_of_stock', 1);

        $this->assertSame(
            0,
            bccomp(
                (string) $second->json(
                    'data.0.available_fact_qty'
                ),
                '0.0000',
                4
            )
        );

        // Фізичний залишок не зникає через прострочення.
        $this->assertSame(
            0,
            bccomp(
                (string) $second->json('data.0.fact_qty'),
                '20.0000',
                4
            )
        );
    }

    public function test_search_does_not_leak_materials_from_other_clinic(): void
    {
        $fixture = $this->createFixture();

        $this->switchClinic($fixture['clinic_a']);

        $this->getJson($this->reportUrl(
            $fixture['store_id'],
            ['search' => 'Clinic B Material']
        ))
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('pagination.total', 0)
            ->assertJsonPath('summary.total', 1);

        $this->switchClinic($fixture['clinic_b']);

        $this->getJson($this->reportUrl(
            $fixture['store_id'],
            ['search' => 'Clinic A Material']
        ))
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('pagination.total', 0)
            ->assertJsonPath('summary.total', 1);

        $this->getJson($this->reportUrl(
            $fixture['store_id'],
            ['search' => 'Clinic B Material']
        ))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath(
                'data.0.material_name',
                'Clinic B Material'
            );
    }

    public function test_removed_clinic_membership_prevents_access(): void
    {
        $fixture = $this->createFixture();

        $this->switchClinic($fixture['clinic_b']);

        $this->getJson(
            $this->reportUrl($fixture['store_id'])
        )->assertOk();

        DB::table('core.clinic_user')
            ->where('clinic_id', $fixture['clinic_b'])
            ->where('user_id', $this->clinicUser->id)
            ->delete();

        $this->getJson(
            $this->reportUrl($fixture['store_id'])
        )
            ->assertForbidden()
            ->assertJsonMissingPath('data')
            ->assertJsonMissingPath('summary');

        $this->switchClinic($fixture['clinic_a']);

        $this->getJson(
            $this->reportUrl($fixture['store_id'])
        )
            ->assertOk()
            ->assertJsonPath(
                'data.0.material_name',
                'Clinic A Material'
            );
    }

    public function test_search_path_is_restored_after_successful_requests(): void
    {
        $fixture = $this->createFixture();

        $originalPath = $this->searchPath();

        try {
            // Початковий search_path навмисно вказує
            // на іншу клініку.
            DB::selectOne(
                "SELECT set_config('search_path', ?, false)",
                [
                    "{$fixture['schema_b']}, public, core",
                ]
            );

            $before = $this->searchPath();

            $this->switchClinic($fixture['clinic_a']);

            $this->getJson(
                $this->reportUrl($fixture['store_id'])
            )
                ->assertOk()
                ->assertJsonPath(
                    'data.0.material_name',
                    'Clinic A Material'
                );

            $this->assertSame(
                $before,
                $this->searchPath()
            );

            DB::selectOne(
                "SELECT set_config('search_path', ?, false)",
                [
                    "{$fixture['schema_a']}, public, core",
                ]
            );

            $before = $this->searchPath();

            $this->switchClinic($fixture['clinic_b']);

            $this->getJson(
                $this->reportUrl($fixture['store_id'])
            )
                ->assertOk()
                ->assertJsonPath(
                    'data.0.material_name',
                    'Clinic B Material'
                );

            $this->assertSame(
                $before,
                $this->searchPath()
            );
        } finally {
            DB::selectOne(
                "SELECT set_config('search_path', ?, false)",
                [$originalPath]
            );
        }
    }

    public function test_search_path_is_restored_after_validation_error(): void
    {
        $fixture = $this->createFixture();

        $originalPath = $this->searchPath();

        try {
            DB::selectOne(
                "SELECT set_config('search_path', ?, false)",
                [
                    "{$fixture['schema_a']}, public, core",
                ]
            );

            $before = $this->searchPath();

            $this->switchClinic($fixture['clinic_b']);

            $this->getJson($this->reportUrl(
                $fixture['store_id'],
                ['status' => 'invalid-status']
            ))
                ->assertUnprocessable()
                ->assertJsonValidationErrors('status');

            $this->assertSame(
                $before,
                $this->searchPath()
            );
        } finally {
            DB::selectOne(
                "SELECT set_config('search_path', ?, false)",
                [$originalPath]
            );
        }
    }

    public function test_search_path_is_restored_after_forbidden_request(): void
    {
        $fixture = $this->createFixture();

        $originalPath = $this->searchPath();

        try {
            DB::selectOne(
                "SELECT set_config('search_path', ?, false)",
                [
                    "{$fixture['schema_a']}, public, core",
                ]
            );

            $before = $this->searchPath();

            $this->switchClinic($fixture['clinic_b']);

            $missingStoreId = (int) DB::table(
                    "{$fixture['schema_b']}.stores"
                )->max('id') + 1;

            $this->getJson(
                $this->reportUrl($missingStoreId)
            )
                ->assertForbidden()
                ->assertJsonMissingPath('data');

            $this->assertSame(
                $before,
                $this->searchPath()
            );
        } finally {
            DB::selectOne(
                "SELECT set_config('search_path', ?, false)",
                [$originalPath]
            );
        }
    }

    public function test_reports_do_not_modify_data_in_either_clinic(): void
    {
        $fixture = $this->createFixture();

        $beforeA = $this->schemaSnapshot(
            $fixture['schema_a']
        );

        $beforeB = $this->schemaSnapshot(
            $fixture['schema_b']
        );

        $this->switchClinic($fixture['clinic_a']);

        $this->getJson(
            $this->reportUrl($fixture['store_id'])
        )->assertOk();

        $this->switchClinic($fixture['clinic_b']);

        $this->getJson(
            $this->reportUrl($fixture['store_id'])
        )->assertOk();

        $this->getJson($this->reportUrl(
            $fixture['store_id'],
            ['per_page' => 101]
        ))->assertUnprocessable();

        $this->assertEquals(
            $beforeA,
            $this->schemaSnapshot($fixture['schema_a'])
        );

        $this->assertEquals(
            $beforeB,
            $this->schemaSnapshot($fixture['schema_b'])
        );
    }
}
