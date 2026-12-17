<?php

namespace Tests\Feature\Invoice;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\InvoiceTestCase;

class InvoiceBoundaryTest extends InvoiceTestCase
{
    private function payload(): array
    {
        $this->createClinicContext(['invoice-incoming-create']);
        $payload = $this->createInvoicePayload();
        $payload['status'] = 'posted';
        return $payload;
    }

    private function documents(): array
    {
        $result = [];
        foreach (['invoices', 'invoice_items'] as $table) {
            $result[$table] = DB::table($this->clinicTable($table))
                ->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        }
        return $result;
    }

    private function rejectOverflow(array $payload): void
    {
        $documents = $this->documents();
        $stock = $this->stockSnapshot();
        $response = $this->postJson(route('invoice.incoming.updated'), $payload);
        $this->assertSame($documents, $this->documents());
        $this->assertStockUnchanged($stock);
        // A database exception (500) is deliberately NOT an acceptable result.
        $response->assertUnprocessable();
    }

    public static function validBoundaries(): array
    {
        return [
            'minimum quantity' => ['0.0001', '0.0001', '0.01', '100.00000000'],
            'zero cost' => ['2.0000', '20.0000', '0.00', '0.00000000'],
            'unit cost rounding' => ['1.0000', '3.0000', '0.01', '0.00333333'],
            'maximum quantity' => ['99999999.9999', '99999999.9999', '0.00', '0.00000000'],
            'maximum invoice total' => ['2.0000', '20.0000', '9999999999.99', '499999999.99950000'],
        ];
    }

    #[DataProvider('validBoundaries')]
    public function test_valid_boundary_posts(string $qty, string $fact, string $cost, string $unitCost): void
    {
        $payload = $this->payload();
        $payload['rows'][0] = array_replace($payload['rows'][0], [
            'quantity' => $qty, 'fact_qty' => $fact, 'price' => $cost,
        ]);
        $invoice = $this->saveInvoice($payload);
        $this->assertSame('posted', $invoice->status);
        $this->assertSame($cost, (string) $invoice->total_amount);
        $batches = DB::table($this->clinicTable('store_batches'))->where('invoice_id', $invoice->id)->get();
        $this->assertCount(1, $batches);
        $batch = $batches->first();
        foreach (['qty', 'qty_left'] as $field) $this->assertSame($qty, (string) $batch->$field);
        foreach (['fact_qty', 'fact_qty_left'] as $field) $this->assertSame($fact, (string) $batch->$field);
        foreach (['cost_total', 'cost_left'] as $field) $this->assertSame($cost, (string) $batch->$field);
        $this->assertSame($unitCost, (string) $batch->price_per_unit);
        $moves = DB::table($this->clinicTable('store_movements'))->where('batch_id', $batch->id)->get();
        $this->assertCount(1, $moves);
        $move = $moves->first();
        $this->assertSame($qty, (string) $move->qty);
        $this->assertSame($fact, (string) $move->fact_qty);
        $this->assertSame($cost, (string) $move->cost_amount);
        $this->assertSame($unitCost, (string) $move->price_per_unit);
        $balance = DB::table($this->clinicTable('store_balances'))->where('store_id', $payload['store_id'])->where('material_id', $batch->material_id)->first();
        $this->assertNotNull($balance);
        $this->assertSame($qty, (string) $balance->qty);
        $this->assertSame($fact, (string) $balance->fact_qty);
        $debts = DB::table($this->clinicTable('supplier_movements'))->where('document_type', 'income')->where('document_id', $invoice->id)->get();
        $this->assertCount(1, $debts);
        $this->assertSame($cost, (string) $debts->first()->total_sum);
    }

    public function test_invoice_total_overflow_is_rejected(): void
    {
        $payload = $this->payload();
        $payload['rows'][0]['price'] = '10000000000.00';
        $this->rejectOverflow($payload);
    }

    public function test_sum_of_valid_rows_overflow_is_rejected(): void
    {
        $payload = $this->payload();
        $payload['rows'][0]['price'] = '5000000000.00';
        $payload['rows'][] = $payload['rows'][0];
        $this->rejectOverflow($payload);
    }

    public function test_vat_overflow_is_rejected(): void
    {
        $payload = $this->payload();
        $taxId = DB::table($this->clinicTable('taxes'))->where('rate', 20)->value('id');
        $this->assertNotNull($taxId);
        $payload['tax_id'] = $taxId;
        $payload['rows'][0]['price'] = '9000000000.00';
        $this->rejectOverflow($payload);
    }

    public function test_unit_cost_overflow_is_rejected(): void
    {
        $payload = $this->payload();
        $payload['rows'][0]['fact_qty'] = '0.0001';
        $payload['rows'][0]['price'] = '100000000.00';
        $this->rejectOverflow($payload);
    }

    public function test_accumulated_balance_overflow_is_rejected(): void
    {
        $payload = $this->payload();
        $payload['rows'][0]['quantity'] = '99999999.9999';
        $payload['rows'][0]['fact_qty'] = '99999999.9999';
        $payload['rows'][0]['price'] = '0.00';
        $this->saveInvoice($payload);
        $payload['invoice_number'] = 'TEST-' . Str::uuid();
        $payload['rows'][0]['quantity'] = '0.0001';
        $payload['rows'][0]['fact_qty'] = '0.0001';
        $this->rejectOverflow($payload);
    }
}
