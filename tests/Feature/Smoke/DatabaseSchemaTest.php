<?php

namespace Tests\Feature\Smoke;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseSchemaTest extends TestCase
{
    public function test_required_schemas_exist(): void
    {
        foreach (['core', 'clinic_1'] as $schema) {
            $exists = DB::table('information_schema.schemata')
                ->where('schema_name', $schema)
                ->exists();

            $this->assertTrue(
                $exists,
                "Missing schema: {$schema}"
            );
        }
    }

    public function test_required_core_tables_exist(): void
    {
        foreach ([
                     'users',
                     'clinics',
                     'clinic_user',
                     'clinic_invitations',
                 ] as $table) {
            $this->assertTableExists('core', $table);
        }
    }

    public function test_required_clinic_tables_exist(): void
    {
        foreach ([
                     'clinic_filials',
                     'clinic_filial_user',
                 ] as $table) {
            $this->assertTableExists('clinic_1', $table);
        }
    }

    public function test_required_stock_tables_exist(): void
    {
        foreach ([
                     'materials',
                     'invoices',
                     'invoice_items',
                     'store_batches',
                     'store_movements',
                     'store_balances',
                 ] as $table) {
            $this->assertTableExists('clinic_1', $table);
        }
    }

    public function test_inspect_clinic_tables(): void
    {
        $tables = DB::table('information_schema.tables')
            ->whereIn('table_schema', ['core', 'clinic_1'])
            ->where('table_name', 'like', '%clinic%')
            ->orderBy('table_schema')
            ->orderBy('table_name')
            ->get(['table_schema', 'table_name']);

        dump($tables->toArray());

        $this->assertNotEmpty($tables);
    }

    private function assertTableExists(
        string $schema,
        string $table
    ): void {
        $exists = DB::table('information_schema.tables')
            ->where('table_schema', $schema)
            ->where('table_name', $table)
            ->exists();

        $this->assertTrue(
            $exists,
            "Missing table: {$schema}.{$table}"
        );
    }
}