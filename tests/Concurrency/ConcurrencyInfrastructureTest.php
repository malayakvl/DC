<?php

namespace Tests\Concurrency;

use Illuminate\Support\Facades\DB;
use Tests\Support\ConcurrencyTestCase;

class ConcurrencyInfrastructureTest extends ConcurrencyTestCase
{
    public function test_concurrency_database_is_safe(): void
    {
        $this->assertTrue(app()->environment('testing'));

        $this->assertSame(
            'pgsql',
            DB::connection()->getDriverName()
        );

        $this->assertSame(
            'dentalcare_concurrency_test',
            DB::selectOne(
                'SELECT current_database() AS name'
            )->name
        );

        $this->assertSame(
            0,
            DB::connection()->transactionLevel()
        );

        $this->assertTrue(
            DB::table('information_schema.schemata')
                ->where('schema_name', 'core')
                ->exists()
        );

        $this->assertTrue(
            DB::table('information_schema.schemata')
                ->where('schema_name', 'clinic_1')
                ->exists()
        );

        $this->assertTrue(
            DB::table('information_schema.tables')
                ->where('table_schema', 'clinic_1')
                ->where('table_name', 'store_material_settings')
                ->exists()
        );
    }

    public function test_connections_are_independent(): void
    {
        $default = DB::getDefaultConnection();
        $secondary = 'concurrency_secondary';

        config([
            "database.connections.{$secondary}" =>
                config("database.connections.{$default}"),
        ]);

        DB::purge($secondary);

        try {
            $first = DB::connection($default);
            $second = DB::connection($secondary);

            $firstInfo = $first->selectOne(
                'SELECT current_database() AS name,
                        pg_backend_pid() AS pid'
            );

            $secondInfo = $second->selectOne(
                'SELECT current_database() AS name,
                        pg_backend_pid() AS pid'
            );

            $this->assertSame(
                'dentalcare_concurrency_test',
                $firstInfo->name
            );

            $this->assertSame(
                'dentalcare_concurrency_test',
                $secondInfo->name
            );

            $this->assertNotSame(
                (int) $firstInfo->pid,
                (int) $secondInfo->pid
            );

            $this->assertSame(0, $first->transactionLevel());
            $this->assertSame(0, $second->transactionLevel());

            $first->beginTransaction();

            try {
                $this->assertSame(
                    1,
                    $first->transactionLevel()
                );

                $this->assertSame(
                    0,
                    $second->transactionLevel()
                );

                $this->assertSame(
                    1,
                    (int) $second->selectOne(
                        'SELECT 1 AS value'
                    )->value
                );
            } finally {
                $first->rollBack();
            }

            $this->assertSame(
                0,
                $first->transactionLevel()
            );
        } finally {
            DB::purge($secondary);

            config([
                "database.connections.{$secondary}" => null,
            ]);
        }
    }
}
