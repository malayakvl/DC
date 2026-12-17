<?php

namespace Tests\Feature\Smoke;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseConnectionTest extends TestCase
{
    public function test_application_uses_safe_testing_database(): void
    {
        $this->assertTrue(app()->environment('testing'));

        $this->assertSame(
            'pgsql',
            DB::connection()->getDriverName()
        );

        $database = DB::selectOne(
            'SELECT current_database() AS name'
        );

        $this->assertSame(
            'dentalcare_test',
            $database->name
        );
    }
}