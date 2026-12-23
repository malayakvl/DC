<?php

namespace Tests\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class StoreMaterialSettingConcurrencyWorker extends ConcurrencyTestCase
{
    public function test_bulk_monitoring_worker(): void
    {
        $job = json_decode(
            (string) getenv('DC_CONCURRENCY_JOB'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $this->assertIsArray($job);

        foreach ([
                     'name',
                     'result',
                     'user',
                     'clinic',
                     'filial',
                     'payload',
                 ] as $key) {
            $this->assertArrayHasKey($key, $job);
        }

        $connection = DB::selectOne(
            'SELECT current_database() AS name,
                    pg_backend_pid() AS pid'
        );

        $this->assertSame(
            'dentalcare_concurrency_test',
            $connection->name
        );

        $this->assertSame(0, DB::transactionLevel());

        DB::selectOne(
            "SELECT set_config('application_name', ?, false)",
            [$job['name']]
        );

        DB::statement("SET lock_timeout = '25s'");
        DB::statement("SET statement_timeout = '35s'");

        $this->actingAs(
            User::findOrFail($job['user']),
            'web'
        )->withSession([
            'clinic_id' => $job['clinic'],
            'filial_id' => $job['filial'],
        ]);

        $response = $this->postJson(
            route('store.material-settings.bulk'),
            $job['payload']
        );

        $this->assertSame(0, DB::transactionLevel());

        $result = [
            'name' => $job['name'],
            'pid' => (int) $connection->pid,
            'status' => $response->getStatusCode(),
            'body' => $response->json(),
        ];

        $written = file_put_contents(
            $job['result'],
            json_encode(
                $result,
                JSON_THROW_ON_ERROR
                | JSON_UNESCAPED_UNICODE
            ),
            LOCK_EX
        );

        $this->assertNotFalse($written);
        $this->assertGreaterThan(0, $written);
    }
}
