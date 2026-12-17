<?php

namespace Tests\Feature\Invoice;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\InvoiceTestCase;

class InvoiceBusinessValidationTest extends InvoiceTestCase
{
    private function documentSnapshot(): array
    {
        $snapshot = [];
        foreach (['invoices', 'invoice_items'] as $table) {
            $snapshot[$table] = DB::table($this->clinicTable($table))
                ->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        }
        return $snapshot;
    }

    private function assertRejectedWithoutChanges(
        array $payload, int $status, ?string $field = null
    ): void {
        $documents = $this->documentSnapshot();
        $stock = $this->stockSnapshot();
        $response = $this->postJson(route('invoice.incoming.updated'), $payload);
        $response->assertStatus($status);
        if ($field !== null) {
            $response->assertJsonValidationErrors([$field]);
        }
        $this->assertSame($documents, $this->documentSnapshot(), 'Rejected request changed invoices or items.');
        $this->assertStockUnchanged($stock);
    }

    private function missingMaterialId(): int
    {
        $id = (int) DB::table($this->clinicTable('materials'))->max('id') + 1;
        $this->assertDatabaseMissing($this->clinicTable('materials'), ['id' => $id]);
        return $id;
    }

    public static function invalidMaterialProvider(): array
    {
        return [
            'missing material' => ['missing', 404, null],
            'wrong actual unit' => ['unit', 422, 'rows.0'],
            'fractional instrument' => ['fractional', 422, 'rows.0'],
            'instrument without resource' => ['resource', 422, 'rows.0'],
            'kit disguised as material' => ['type', 422, 'rows.0'],
        ];
    }

    #[DataProvider('invalidMaterialProvider')]
    public function test_invalid_material_is_rejected(string $scenario, int $status, ?string $field): void
    {
        $this->createClinicContext(['invoice-incoming-create']);
        $payload = $this->createInvoicePayload();
        $material = DB::table($this->clinicTable('materials'))->where('id', $payload['rows'][0]['product_id']);
        switch ($scenario) {
            case 'missing':
                $payload['rows'][0]['product_id'] = $this->missingMaterialId();
                break;
            case 'unit':
                $payload['rows'][0]['fact_unit_id'] = $payload['rows'][0]['unit_id'];
                break;
            case 'fractional':
                $material->update(['is_instrument' => true, 'expected_uses' => 20]);
                $payload['rows'][0]['fact_qty'] = '20.5';
                break;
            case 'resource':
                $material->update(['is_instrument' => true, 'expected_uses' => null]);
                break;
            case 'type':
                $material->update(['is_kit' => true]);
                break;
        }
        $this->assertRejectedWithoutChanges($payload, $status, $field);
    }

    public static function invalidKitProvider(): array
    {
        return [
            'foreign component' => ['foreign', 'rows.0.kit_items.0'],
            'duplicate component' => ['duplicate', 'rows.0.kit_items.1.product_id'],
            'mixed packaging' => ['packaging', 'rows.0.kit_items.0'],
            'wrong parent unit' => ['unit', 'rows.0'],
        ];
    }

    #[DataProvider('invalidKitProvider')]
    public function test_invalid_kit_is_rejected(string $scenario, string $field): void
    {
        $this->createClinicContext(['invoice-incoming-create']);
        $payload = $this->createKitInvoicePayload();
        $row = &$payload['rows'][0];
        $componentId = $row['kit_items'][0]['product_id'];
        switch ($scenario) {
            case 'foreign':
                $component = (array) DB::table($this->clinicTable('materials'))->where('id', $componentId)->first();
                unset($component['id']);
                $component['name'] = 'Foreign component ' . Str::uuid();
                $row['kit_items'][0]['product_id'] = DB::table($this->clinicTable('materials'))->insertGetId($component);
                break;
            case 'duplicate':
                $row['kit_items'][1]['product_id'] = $componentId;
                break;
            case 'packaging':
                DB::table($this->clinicTable('materials'))->where('id', $componentId)->update(['weight' => 2]);
                break;
            case 'unit':
                $otherUnit = DB::table($this->clinicTable('units'))->where('id', '!=', $row['unit_id'])->orderBy('id')->value('id');
                $this->assertNotNull($otherUnit);
                $row['unit_id'] = $otherUnit;
                break;
        }
        unset($row);
        $this->assertRejectedWithoutChanges($payload, 422, $field);
    }

    public function test_creation_rolls_back_when_second_row_is_invalid(): void
    {
        $this->createClinicContext(['invoice-incoming-create']);
        $payload = $this->createInvoicePayload();
        $second = $payload['rows'][0];
        $second['product_id'] = $this->missingMaterialId();
        $payload['rows'][] = $second;
        $this->assertRejectedWithoutChanges($payload, 404);
    }

    public function test_update_restores_original_document_when_second_row_is_invalid(): void
    {
        $this->createClinicContext(['invoice-incoming-create', 'invoice-incoming-edit']);
        $payload = $this->createInvoicePayload();
        $invoice = $this->saveInvoice($payload);
        $this->assertDraftInvoice($invoice, $payload, 200, 10);
        $payload['id'] = $invoice->id;
        $payload['invoice_number'] .= '-EDIT';
        $payload['rows'][0]['quantity'] = 3;
        $payload['rows'][0]['fact_qty'] = 30;
        $payload['rows'][0]['price'] = 450;
        $second = $payload['rows'][0];
        $second['fact_unit_id'] = $second['unit_id'];
        $payload['rows'][] = $second;
        $this->assertRejectedWithoutChanges($payload, 422, 'rows.1');
    }
}
