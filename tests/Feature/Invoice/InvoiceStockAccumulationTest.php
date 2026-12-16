<?php

namespace Tests\Feature\Invoice;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\InvoiceTestCase;

class InvoiceStockAccumulationTest extends InvoiceTestCase
{
    public function test_repeated_supplies_accumulate_stock_without_changing_previous_batches(): void
    {
        $this->createClinicContext(['invoice-incoming-create']);
        $payload = $this->createInvoicePayload();
        $payload['status'] = 'posted';
        $store = $payload['store_id'];
        $material = $payload['rows'][0]['product_id'];
        $supplier = $payload['supplier_id'];
        $initial = $this->stockSnapshot();
        $previous = [];
        $ids = [];
        $cases = [
            [2, 20, 200, '2.0000', '20.0000', '200.00', '10.00000000', '2.0000', '20.0000', '200.00'],
            [3, 30, 450, '3.0000', '30.0000', '450.00', '15.00000000', '5.0000', '50.0000', '650.00'],
            [1, 10, 125, '1.0000', '10.0000', '125.00', '12.50000000', '6.0000', '60.0000', '775.00'],
        ];
        foreach ($cases as $i => [$qty, $fact, $price, $q, $f, $cost, $unit, $sumQ, $sumF, $sumCost]) {
            $payload['invoice_number'] = 'TEST-' . Str::uuid();
            $payload['invoice_date'] = now()->subDays(2 - $i)->toDateString();
            $payload['rows'][0] = array_replace($payload['rows'][0], [
                'quantity' => $qty, 'fact_qty' => $fact, 'price' => $price,
            ]);
            $invoice = $this->saveInvoice($payload);
            $ids[] = $invoice->id;
            $this->assertSame('posted', $invoice->status);
            $this->assertSame($cost, (string) $invoice->total_amount);
            $batches = DB::table($this->clinicTable('store_batches'))->where('invoice_id', $invoice->id)->get();
            $this->assertCount(1, $batches);
            $batch = $batches->first();
            $this->assertEquals($store, $batch->store_id);
            $this->assertEquals($material, $batch->material_id);
            $this->assertEquals($supplier, $batch->supplier_id);
            $this->assertSame($payload['invoice_date'], (string) $batch->arrived_at);
            $this->assertSame('income', $batch->source_type);
            $this->assertEquals($invoice->id, $batch->source_id);
            foreach (['qty', 'qty_left'] as $field) $this->assertSame($q, (string) $batch->$field);
            foreach (['fact_qty', 'fact_qty_left'] as $field) $this->assertSame($f, (string) $batch->$field);
            foreach (['cost_total', 'cost_left'] as $field) $this->assertSame($cost, (string) $batch->$field);
            $this->assertSame($unit, (string) $batch->price_per_unit);
            $this->assertNull($batch->uses_left);
            $moves = DB::table($this->clinicTable('store_movements'))->where('document_type', 'income')->where('document_id', $invoice->id)->get();
            $this->assertCount(1, $moves);
            $move = $moves->first();
            $this->assertEquals($batch->id, $move->batch_id);
            $this->assertEquals(1, $move->direction);
            $this->assertSame($q, (string) $move->qty);
            $this->assertSame($f, (string) $move->fact_qty);
            $this->assertSame($cost, (string) $move->cost_amount);
            $this->assertSame($unit, (string) $move->price_per_unit);
            $debts = DB::table($this->clinicTable('supplier_movements'))->where('document_type', 'income')->where('document_id', $invoice->id)->get();
            $this->assertCount(1, $debts);
            $this->assertEquals($supplier, $debts->first()->supplier_id);
            $this->assertSame($cost, (string) $debts->first()->total_sum);
            foreach ($previous as $table => $records) {
                foreach ($records as $id => $record) {
                    $this->assertSame($record, (array) DB::table($this->clinicTable($table))->where('id', $id)->first(), "Previous {$table} record changed.");
                }
            }
            foreach (['store_batches' => $batch, 'store_movements' => $move, 'supplier_movements' => $debts->first()] as $table => $record) {
                $previous[$table][$record->id] = (array) $record;
            }
            $balance = DB::table($this->clinicTable('store_balances'))->where('store_id', $store)->where('material_id', $material)->get();
            $this->assertCount(1, $balance);
            $this->assertSame($sumQ, (string) $balance->first()->qty);
            $this->assertSame($sumF, (string) $balance->first()->fact_qty);
            $totals = DB::table($this->clinicTable('store_batches'))->where('store_id', $store)->where('material_id', $material)
                ->selectRaw('COUNT(*) AS n, SUM(qty_left) AS qty, SUM(fact_qty_left) AS fact, SUM(cost_left) AS cost')->first();
            $this->assertEquals($i + 1, $totals->n);
            $this->assertSame($sumQ, (string) $totals->qty);
            $this->assertSame($sumF, (string) $totals->fact);
            $this->assertSame($sumCost, (string) $totals->cost);
            $debtTotal = DB::table($this->clinicTable('supplier_movements'))->where('supplier_id', $supplier)->where('document_type', 'income')->whereIn('document_id', $ids)->selectRaw('SUM(total_sum) AS total')->first();
            $this->assertSame($sumCost, (string) $debtTotal->total);
        }
        $after = $this->stockSnapshot();
        foreach ($initial as $table => $records) {
            $unrelated = array_values(array_filter($after[$table], function ($row) use ($table, $store, $supplier) {
                return $table === 'supplier_movements' ? (int) $row['supplier_id'] !== (int) $supplier : (int) $row['store_id'] !== (int) $store;
            }));
            $this->assertSame($records, $unrelated, "Unrelated {$table} records changed.");
        }
    }
}
