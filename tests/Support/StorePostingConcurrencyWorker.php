<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\User;
use App\Services\Inventory\InventoryPostingService;
use Illuminate\Validation\ValidationException;
use App\Services\Act\ActPostingService;
use Illuminate\Support\Facades\DB;

final class StorePostingConcurrencyWorker
    extends ConcurrencyTestCase
{
    public function test_post_document_worker(): void
    {
        $job = json_decode(
            (string) getenv('DC_CONCURRENCY_JOB'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $this->assertSame(
            'dentalcare_concurrency_test',
            DB::selectOne(
                'SELECT current_database() AS name'
            )->name
        );

        $this->assertSame(0, DB::transactionLevel());

        DB::selectOne(
            "SELECT set_config('application_name', ?, false)",
            [$job['name']]
        );

        DB::statement("SET lock_timeout = '25s'");
        DB::statement("SET statement_timeout = '35s'");

        $clinicId = (int) $job['clinic'];
        $filialId = (int) $job['filial'];
        $storeId = (int) $job['store'];

        $schema = "clinic_{$clinicId}";

        DB::statement(
            "SET search_path TO {$schema}, public, core"
        );

        $pid = (int) DB::selectOne(
            'SELECT pg_backend_pid() AS pid'
        )->pid;

        $this->actingAs(
            User::findOrFail($job['user']),
            'web'
        )->withSession([
            'clinic_id' => $clinicId,
            'filial_id' => $filialId,
        ]);

        $result = match ($job['kind']) {
            'act' => $this->postAct(
                $job,
                $clinicId,
                $storeId,
                $schema
            ),

            'income' => $this->postInvoice(
                $job,
                $schema
            ),

            'inventory' => $this->postInventory($job),

            default => throw new \LogicException(
                'Unknown document kind.'
            ),
        };

        $this->assertSame(0, DB::transactionLevel());

        $written = file_put_contents(
            $job['result'],
            json_encode(
                array_merge([
                    'name' => $job['name'],
                    'pid' => $pid,
                    'kind' => $job['kind'],
                ], $result),
                JSON_THROW_ON_ERROR
                | JSON_UNESCAPED_UNICODE
            ),
            LOCK_EX
        );

        $this->assertNotFalse($written);
    }

    private function postAct(
        array $job,
        int $clinicId,
        int $storeId,
        string $schema
    ): array {
        $actId = (int) $job['document_id'];

        $result = app(
            ActPostingService::class
        )->post(
            $clinicId,
            $actId,
            $storeId,
            $job['rows']
        );

        $this->assertTrue($result['posted']);
        $this->assertSame('posted', $result['status']);

        $act = DB::table("{$schema}.acts")
            ->where('id', $actId)
            ->sole();

        $this->assertSame('posted', $act->status);

        return [
            'document_id' => $actId,
            'status' => $act->status,
            'total_amount' => (string) $act->total_amount,
        ];
    }

    private function postInvoice(
        array $job,
        string $schema
    ): array {
        $invoiceId = (int) $job['document_id'];

        $payload = array_replace(
            $job['payload'],
            [
                'id' => $invoiceId,
                'status' => 'posted',
            ]
        );

        $response = $this->post(
            route('invoice.incoming.updated'),
            $payload
        );

        $response->assertSessionHasNoErrors();

        $response->assertRedirect(
            route('invoice.incoming.index')
        );

        $invoice = DB::table("{$schema}.invoices")
            ->where('id', $invoiceId)
            ->sole();

        $this->assertSame('posted', $invoice->status);

        return [
            'document_id' => $invoiceId,
            'status' => $invoice->status,
            'http_status' => $response->getStatusCode(),
            'total_amount' => (string) $invoice->total_amount,
        ];
    }
    private function postInventory(array $job): array
    {
        try {
            app(InventoryPostingService::class)->post(
                (int) $job['clinic'], (int) $job['filial'],
                (int) $job['document_id'], (int) $job['user']
            );
            return ['status' => 'posted'];
        } catch (ValidationException $e) {
            return ['status' => 'rejected', 'errors' => $e->errors()];
        }
    }
}
