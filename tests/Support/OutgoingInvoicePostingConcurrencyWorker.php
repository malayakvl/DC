<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\User;
use App\Services\OutgoingInvoice\OutgoingInvoicePostingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class OutgoingInvoicePostingConcurrencyWorker extends ConcurrencyTestCase
{
    public function test_post_outgoing_invoice_worker(): void
    {
        $job = json_decode(
            (string) getenv('DC_CONCURRENCY_JOB'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $this->assertSame(
            'dentalcare_concurrency_test',
            DB::selectOne('SELECT current_database() AS name')->name
        );
        $this->assertSame(0, DB::transactionLevel());
        $this->assertSame('outgoing_invoice', $job['kind']);

        $clinicId = (int) $job['clinic'];
        $filialId = (int) $job['filial'];
        $invoiceId = (int) $job['document_id'];

        $this->assertGreaterThan(0, $clinicId);
        $this->assertGreaterThan(0, $filialId);
        $this->assertGreaterThan(0, $invoiceId);

        DB::selectOne(
            "SELECT set_config('application_name', ?, false)",
            [$job['name']]
        );

        DB::statement("SET lock_timeout = '25s'");
        DB::statement("SET statement_timeout = '35s'");
        DB::statement("SET search_path TO clinic_{$clinicId}, public, core");

        $pid = (int) DB::selectOne('SELECT pg_backend_pid() AS pid')->pid;
        $user = User::findOrFail((int) $job['user']);

        $this->actingAs($user, 'web')->withSession([
            'clinic_id' => $clinicId,
            'filial_id' => $filialId,
        ]);

        try {
            app(OutgoingInvoicePostingService::class)->post(
                $clinicId,
                $filialId,
                $invoiceId,
                $user
            );

            $this->assertSame(
                'posted',
                DB::table('outgoing_invoices')->where('id', $invoiceId)->value('status')
            );

            $result = ['status' => 'posted'];
        } catch (ValidationException $e) {
            // Бізнес-відмова допустима; SQL-помилки, deadlock і timeout — ні.
            $result = [
                'status' => 'rejected',
                'errors' => $e->errors(),
            ];
        }

        $this->assertSame(0, DB::transactionLevel());

        $written = file_put_contents(
            $job['result'],
            json_encode(array_merge([
                'name' => $job['name'],
                'pid' => $pid,
                'kind' => $job['kind'],
                'document_id' => $invoiceId,
                'user_id' => (int) $user->id,
            ], $result), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            LOCK_EX
        );

        $this->assertNotFalse($written);
    }
}
