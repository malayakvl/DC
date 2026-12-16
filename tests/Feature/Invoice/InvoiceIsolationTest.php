<?php

namespace Tests\Feature\Invoice;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\InvoiceTestCase;

class InvoiceIsolationTest extends InvoiceTestCase
{
    private function documents(): array
    {
        $result = [];
        foreach (['invoices', 'invoice_items'] as $table) {
            $result[$table] = DB::table($this->clinicTable($table))
                ->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        }
        return $result;
    }

    private function rejectPosting(array $payload, int $status): void
    {
        $payload['status'] = 'posted';
        $documents = $this->documents();
        $stock = $this->stockSnapshot();
        $this->postJson(route('invoice.incoming.updated'), $payload)
            ->assertStatus($status);
        $this->assertSame($documents, $this->documents(), 'Rejected posting changed documents.');
        $this->assertStockUnchanged($stock);
    }

    private function foreignStore(): array
    {
        $token = Str::uuid()->toString();
        $filial = DB::table($this->clinicTable('clinic_filials'))->insertGetId([
            'name' => "Foreign filial {$token}",
            'clinic_id' => $this->clinicId,
        ]);
        $store = DB::table($this->clinicTable('stores'))->insertGetId([
            'name' => "Foreign store {$token}",
            'clinic_id' => $this->clinicId,
            'filial_id' => $filial,
            'is_main' => true,
        ]);
        return [$filial, $store];
    }

    public function test_cannot_post_foreign_filial_draft(): void
    {
        $this->createClinicContext(['invoice-incoming-create', 'invoice-incoming-edit']);
        $payload = $this->createInvoicePayload();
        $invoice = $this->saveInvoice($payload);
        [$filial, $store] = $this->foreignStore();
        DB::table($this->clinicTable('invoices'))->where('id', $invoice->id)
            ->update(['filial_id' => $filial, 'store_id' => $store]);
        $payload['id'] = $invoice->id;
        // Keep the submitted store local to isolate the document ownership check.
        $this->rejectPosting($payload, 404);
    }

    public function test_cannot_create_posted_invoice_in_foreign_store(): void
    {
        $this->createClinicContext(['invoice-incoming-create']);
        $payload = $this->createInvoicePayload();
        [, $store] = $this->foreignStore();
        $payload['store_id'] = $store;
        $this->rejectPosting($payload, 404);
    }

    public function test_cannot_post_own_draft_with_foreign_store(): void
    {
        $this->createClinicContext(['invoice-incoming-create', 'invoice-incoming-edit']);
        $payload = $this->createInvoicePayload();
        $invoice = $this->saveInvoice($payload);
        [, $store] = $this->foreignStore();
        $payload['id'] = $invoice->id;
        $payload['store_id'] = $store;
        $this->rejectPosting($payload, 404);
    }

    public function test_cannot_create_posted_invoice_without_create_permission(): void
    {
        $this->createClinicContext(['invoice-incoming-edit']);
        $this->rejectPosting($this->createInvoicePayload(), 403);
    }

    public function test_cannot_post_draft_without_edit_permission(): void
    {
        $this->createClinicContext(['invoice-incoming-create']);
        $payload = $this->createInvoicePayload();
        $invoice = $this->saveInvoice($payload);
        $payload['id'] = $invoice->id;
        $this->rejectPosting($payload, 403);
    }
}
