<?php

namespace Tests\Feature\Invoice;

use Illuminate\Support\Facades\DB;
use Tests\Support\InvoiceTestCase;

class InvoicePostingTest extends InvoiceTestCase
{
    private function assertPostedStock(object $invoice, array $payload, array $expected, string $net, string $tax, string $gross): void
    {
        $this->assertSame('posted', $invoice->status);
        $this->assertSame('income', $invoice->document_type);
        $this->assertSame($net, (string) $invoice->net_amount);
        $this->assertSame($tax, (string) $invoice->total_tax);
        $this->assertSame($gross, (string) $invoice->total_amount);
        $batches = DB::table($this->clinicTable('store_batches'))->where('invoice_id', $invoice->id)->orderBy('id')->get();
        $movements = DB::table($this->clinicTable('store_movements'))->where('document_type', 'income')->where('document_id', $invoice->id)->get();
        $items = DB::table($this->clinicTable('invoice_items'))->where('invoice_id', $invoice->id)->get()->keyBy('id');
        $this->assertCount(count($expected), $batches);
        $this->assertCount(count($expected), $movements);
        $balances = [];
        foreach ($expected as $index => $e) {
            $batch = $batches[$index];
            $this->assertEquals($e['material'], $batch->material_id);
            $this->assertEquals($payload['store_id'], $batch->store_id);
            $this->assertEquals($payload['supplier_id'], $batch->supplier_id);
            $this->assertSame($payload['invoice_date'], (string) $batch->arrived_at);
            $this->assertSame('income', $batch->source_type);
            $this->assertEquals($invoice->id, $batch->source_id);
            $item = $items->get($batch->source_item_id);
            $this->assertNotNull($item);
            $this->assertFalse((bool) $item->is_kit);
            $this->assertEquals($batch->material_id, $item->material_id);
            $this->assertSame($e['expiry'] ?? null, $batch->expiry_date);
            foreach (['qty', 'qty_left'] as $field) $this->assertSame($e['qty'], (string) $batch->$field);
            foreach (['fact_qty', 'fact_qty_left'] as $field) $this->assertSame($e['fact'], (string) $batch->$field);
            foreach (['cost_total', 'cost_left'] as $field) $this->assertSame($e['cost'], (string) $batch->$field);
            $this->assertSame($e['price'], (string) $batch->price_per_unit);
            foreach (['uses_total', 'uses_left'] as $field) {
                $this->assertSame($e['uses'], $batch->$field === null ? null : (string) $batch->$field);
            }
            $matching = $movements->where('batch_id', $batch->id)->values();
            $this->assertCount(1, $matching);
            $movement = $matching->first();
            $this->assertEquals(1, $movement->direction);
            $this->assertEquals($batch->store_id, $movement->store_id);
            $this->assertEquals($batch->material_id, $movement->material_id);
            $this->assertEquals($item->id, $movement->act_item_id);
            $this->assertSame($e['qty'], (string) $movement->qty);
            $this->assertSame($e['fact'], (string) $movement->fact_qty);
            $this->assertSame($e['cost'], (string) $movement->cost_amount);
            $this->assertSame($e['price'], (string) $movement->price_per_unit);
            $this->assertSame($e['uses'] ?? '0.0000', (string) $movement->uses_qty);
            $this->assertSame($e['expiry'] ?? null, $movement->expiry_date);
            $id = $e['material'];
            $balances[$id] ??= [0, 0];
            $balances[$id][0] += (int) str_replace('.', '', $e['qty']);
            $balances[$id][1] += (int) str_replace('.', '', $e['fact']);
        }
        $actualBalances = DB::table($this->clinicTable('store_balances'))->where('store_id', $payload['store_id'])->get();
        $this->assertCount(count($balances), $actualBalances);
        foreach ($actualBalances as $balance) {
            $this->assertArrayHasKey($balance->material_id, $balances);
            $this->assertSame($balances[$balance->material_id][0], (int) str_replace('.', '', (string) $balance->qty));
            $this->assertSame($balances[$balance->material_id][1], (int) str_replace('.', '', (string) $balance->fact_qty));
        }
        $debts = DB::table($this->clinicTable('supplier_movements'))->where('document_type', 'income')->where('document_id', $invoice->id)->get();
        $this->assertCount(1, $debts);
        $debt = $debts->first();
        $this->assertEquals($payload['supplier_id'], $debt->supplier_id);
        $this->assertEquals($payload['currency_id'], $debt->currency_id);
        $this->assertEquals($payload['tax_id'], $debt->tax_type);
        $this->assertSame($net, (string) $debt->net_sum);
        $this->assertSame($tax, (string) $debt->tax_sum);
        $this->assertSame($gross, (string) $debt->total_sum);
    }

    public function test_regular_material_can_be_posted(): void
    {
        $this->createClinicContext(['invoice-incoming-create']);
        $payload = $this->createInvoicePayload();
        $payload['status'] = 'posted';
        $payload['rows'][0]['expiry_date'] = now()->addYear()->toDateString();
        $invoice = $this->saveInvoice($payload);
        $this->assertPostedStock($invoice, $payload, [[
            'material' => $payload['rows'][0]['product_id'], 'qty' => '2.0000', 'fact' => '20.0000',
            'cost' => '200.00', 'price' => '10.00000000', 'uses' => null, 'expiry' => $payload['rows'][0]['expiry_date'],
        ]], '200.00', '0.00', '200.00');
    }

    public function test_draft_can_be_posted_with_vat(): void
    {
        $this->createClinicContext(['invoice-incoming-create', 'invoice-incoming-edit']);
        $payload = $this->createInvoicePayload();
        $draft = $this->saveInvoice($payload);
        $taxId = DB::table($this->clinicTable('taxes'))->where('rate', 20)->value('id');
        $this->assertNotNull($taxId, '20% VAT not found.');
        $payload['tax_id'] = $taxId;
        $payload['id'] = $draft->id;
        $payload['status'] = 'posted';
        $invoice = $this->saveInvoice($payload);
        $this->assertEquals($draft->id, $invoice->id);
        $this->assertPostedStock($invoice, $payload, [[
            'material' => $payload['rows'][0]['product_id'], 'qty' => '2.0000', 'fact' => '20.0000',
            'cost' => '200.00', 'price' => '10.00000000', 'uses' => null,
        ]], '200.00', '40.00', '240.00');
    }

    public function test_instruments_have_individual_batches_and_exact_cost(): void
    {
        $this->createClinicContext(['invoice-incoming-create']);
        $payload = $this->createInvoicePayload();
        $id = $payload['rows'][0]['product_id'];
        DB::table($this->clinicTable('materials'))->where('id', $id)->update(['is_instrument' => true, 'expected_uses' => 20, 'weight' => 3]);
        $payload['rows'][0] = array_replace($payload['rows'][0], ['quantity' => 1, 'fact_qty' => 3, 'pack_qty' => 3, 'price' => 100]);
        $payload['status'] = 'posted';
        $invoice = $this->saveInvoice($payload);
        $expected = [];
        foreach ([0, 1, 2] as $i) {
            $expected[] = ['material' => $id, 'qty' => $i === 0 ? '0.3334' : '0.3333', 'fact' => '1.0000',
                'cost' => $i === 0 ? '33.34' : '33.33', 'price' => $i === 0 ? '33.34000000' : '33.33000000', 'uses' => '20.0000'];
        }
        $this->assertPostedStock($invoice, $payload, $expected, '100.00', '0.00', '100.00');
    }

    public function test_kit_posts_only_physical_components(): void
    {
        $this->createClinicContext(['invoice-incoming-create']);
        $payload = $this->createKitInvoicePayload();
        $payload['status'] = 'posted';
        $invoice = $this->saveInvoice($payload);
        $expected = [];
        foreach ($payload['rows'][0]['kit_items'] as $i => $child) {
            $expected[] = ['material' => $child['product_id'], 'qty' => '1.0000', 'fact' => '1.0000',
                'cost' => $i === 0 ? '33.34' : '33.33', 'price' => $i === 0 ? '33.34000000' : '33.33000000', 'uses' => null];
        }
        $this->assertPostedStock($invoice, $payload, $expected, '100.00', '0.00', '100.00');
        $this->assertDatabaseMissing($this->clinicTable('store_batches'), ['invoice_id' => $invoice->id, 'material_id' => $payload['rows'][0]['product_id']]);
    }

    public function test_posted_invoice_cannot_be_edited_deleted_or_posted_again(): void
    {
        $this->createClinicContext(['invoice-incoming-create', 'invoice-incoming-edit', 'invoice-incoming-delete']);
        $payload = $this->createInvoicePayload();
        $payload['status'] = 'posted';
        $invoice = $this->saveInvoice($payload);
        $before = $this->stockSnapshot();
        $header = (array) DB::table($this->clinicTable('invoices'))->where('id', $invoice->id)->first();
        $items = DB::table($this->clinicTable('invoice_items'))->where('invoice_id', $invoice->id)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
        $payload['id'] = $invoice->id;
        $this->postJson(route('invoice.incoming.updated'), $payload)->assertStatus(409);
        $payload['status'] = 'draft';
        $payload['rows'][0]['price'] = 450;
        $this->postJson(route('invoice.incoming.updated'), $payload)->assertStatus(409);
        $this->delete(route('invoice.incoming.destroy', ['id' => $invoice->id]))->assertStatus(409);
        $this->assertSame($header, (array) DB::table($this->clinicTable('invoices'))->where('id', $invoice->id)->first());
        $this->assertSame($items, DB::table($this->clinicTable('invoice_items'))->where('invoice_id', $invoice->id)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all());
        $this->assertStockUnchanged($before);
    }
}
