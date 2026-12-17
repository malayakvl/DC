<?php
namespace Tests\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class InvoiceConcurrencyWorker extends TestCase
{
    public function test_post_invoice_worker(): void
    {
        $job = json_decode((string) getenv('DC_CONCURRENCY_JOB'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('dentalcare_test', DB::selectOne('SELECT current_database() AS name')->name);
        DB::selectOne("SELECT set_config('application_name', ?, false)", [$job['name']]);
        DB::statement("SET lock_timeout = '25s'");
        DB::statement("SET statement_timeout = '35s'");
        $this->actingAs(User::findOrFail($job['user']), 'web')->withSession([
            'clinic_id' => 1, 'filial_id' => $job['filial'],
        ]);
        $response = $this->postJson(route('invoice.incoming.updated'), $job['payload']);
        file_put_contents($job['result'], json_encode(['status' => $response->getStatusCode()], JSON_THROW_ON_ERROR), LOCK_EX);
    }
}
