<?php

declare(strict_types=1);

namespace Tests\Feature\Store;

use App\Services\Inventory\InventoryDraftService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\StoreReportTestCase;

final class CreateStoreBatchTest extends StoreReportTestCase
{
    private function context(bool $inventory, bool $instrument): array
    {
        $this->createReportContext(['inventory-create', 'inventory-edit', 'inventory-post', 'inventory-view']);
        $payload = $this->createInvoicePayload();
        $material = $payload['rows'][0]['product_id'];
        $invoice = $this->saveInvoice($payload);
        $schema = 'clinic_' . (int) $this->clinicId;
        DB::statement("SET LOCAL search_path TO {$schema}, public, core");
        if ($instrument) {
            DB::table($this->clinicTable('materials'))->where('id', $material)
                ->update(['is_instrument' => true, 'expected_uses' => 50]);
        }
        $item = DB::table($this->clinicTable('invoice_items'))->where('invoice_id', $invoice->id)->first();
        $args = [$schema, $payload['store_id'], $material, $payload['invoice_date'],
            '2', '20', '200', null, null, 'income', $invoice->id, $item->id,
            $payload['supplier_id'], null, null, false];
        if ($instrument) {
            $args[4] = '1'; $args[5] = '1'; $args[7] = '50'; $args[8] = '50';
        }
        if ($inventory) {
            $service = app(InventoryDraftService::class);
            $id = $service->create($this->clinicId, $this->filialId, $payload['store_id'], (int) $this->clinicUser->id, 'partial');
            $service->addMaterials($this->clinicId, $this->filialId, $id, [$material]);
            $itemId = DB::table($this->clinicTable('inventory_items'))->insertGetId([
                'inventory_id' => $id, 'material_id' => $material,
                'actual_qty' => $args[4], 'actual_fact_qty' => $args[5],
            ]);
            $args[9] = 'inventory'; $args[10] = $id; $args[11] = $itemId; $args[12] = null;
        }
        return $args;
    }

    private function createBatch(array $args): int
    {
        return (int) DB::selectOne('SELECT core.create_store_batch(
            ?::text, ?::bigint, ?::bigint, ?::date,
            ?::numeric, ?::numeric, ?::numeric, ?::numeric, ?::numeric,
            ?::text, ?::bigint, ?::bigint, ?::bigint, ?::bigint, ?::date, ?::boolean
        ) AS id', $args)->id;
    }

    public static function validCases(): array
    {
        return [
            'income material' => [false, false, []],
            'inventory material' => [true, false, []],
            'free material' => [true, false, [6 => '0']],
            'new instrument' => [false, true, []],
            'inventory new instrument' => [true, true, []],
            'known used instrument' => [true, true, [6 => '400', 7 => '20', 8 => '20']],
            'known exhausted instrument' => [true, true, [6 => '0', 8 => '0']],
            'unknown instrument' => [true, true, [6 => '0', 8 => '0', 15 => true]],
            'free instrument' => [false, true, [6 => '0']],
            'zero package quantity' => [false, true, [4 => '0']],
            'fractional material' => [true, false, [4 => '0.125', 5 => '1.25', 6 => '12.34']],
        ];
    }

    #[DataProvider('validCases')]
    public function test_creates_batch_and_movement(bool $inventory, bool $instrument, array $overrides): void
    {
        $args = array_replace($this->context($inventory, $instrument), $overrides);
        $before = $this->stockSnapshot();
        $id = $this->createBatch($args);
        $batch = DB::table($this->clinicTable('store_batches'))->where('id', $id)->first();
        $this->assertNotNull($batch);
        foreach (['qty' => 4, 'qty_left' => 4, 'fact_qty' => 5, 'fact_qty_left' => 5,
            'cost_total' => 6, 'cost_left' => 6, 'uses_total' => 7, 'uses_left' => 8] as $field => $index) {
            if ($args[$index] === null) $this->assertNull($batch->$field);
            else $this->assertSame(0, bccomp((string) $args[$index], (string) $batch->$field, 4), $field);
        }
        $this->assertEquals($args[1], $batch->store_id);
        $this->assertEquals($args[2], $batch->material_id);
        $this->assertSame($args[9], $batch->source_type);
        $this->assertEquals($args[10], $batch->source_id);
        $this->assertEquals($args[11], $batch->source_item_id);
        $this->assertEquals($args[12], $batch->supplier_id);
        $this->assertEquals($inventory ? null : $args[10], $batch->invoice_id);
        $this->assertSame($args[15], (bool) $batch->instrument_history_unknown);
        $price = DB::selectOne('SELECT round(?::numeric / ?::numeric, 8) AS price', [$args[6], $args[5]])->price;
        $this->assertSame(0, bccomp((string) $price, (string) $batch->price_per_unit, 8));
        $balance = DB::table($this->clinicTable('store_balances'))->where('store_id', $args[1])->where('material_id', $args[2])->first();
        $this->assertNotNull($balance);
        $this->assertSame(0, bccomp((string) $args[4], (string) $balance->qty, 4));
        $this->assertSame(0, bccomp((string) $args[5], (string) $balance->fact_qty, 4));
        $movements = DB::table($this->clinicTable('store_movements'))->where('batch_id', $id)->get();
        $this->assertCount(1, $movements);
        $m = $movements->first();
        $this->assertEquals(1, $m->direction);
        $this->assertSame($args[9], $m->document_type);
        $this->assertEquals($args[10], $m->document_id);
        $this->assertEquals($inventory ? $args[11] : null, $m->inventory_item_id);
        $this->assertEquals($inventory ? null : $args[11], $m->act_item_id);
        foreach (['qty' => 4, 'fact_qty' => 5, 'cost_amount' => 6, 'uses_qty' => 8] as $field => $index) {
            $this->assertSame(0, bccomp((string) ($args[$index] ?? '0'), (string) $m->$field, 4), $field);
        }
        $after = $this->stockSnapshot();
        $this->assertCount(count($before['store_batches']) + 1, $after['store_batches']);
        $this->assertCount(count($before['store_movements']) + 1, $after['store_movements']);
        $this->assertSame($before['supplier_movements'], $after['supplier_movements']);
    }

    public static function invalidCases(): array
    {
        return [
            'wrong store' => [false, false, [1 => 0], 'Invalid batch source or identity'],
            'wrong material' => [false, false, [2 => 0], 'Invalid batch source or identity'],
            'wrong item' => [false, false, [11 => PHP_INT_MAX], 'Invalid batch source document or supplier'],
            'wrong supplier' => [false, false, [12 => null], 'Invalid batch source document or supplier'],
            'inventory supplier' => [true, false, [12 => 1], 'Invalid batch source document or supplier'],
            'negative qty' => [false, false, [4 => '-1'], 'Invalid batch package quantity'],
            'zero material qty' => [false, false, [4 => '0'], 'Invalid batch package quantity'],
            'negative cost' => [false, false, [6 => '-1'], 'Invalid batch cost'],
            'fractional instrument' => [true, true, [5 => '0.5'], 'Invalid individual instrument batch'],
            'resource above norm' => [true, true, [7 => '51', 8 => '51'], 'Invalid individual instrument batch'],
            'income used instrument' => [false, true, [7 => '20', 8 => '20'], 'Invalid incoming instrument resource'],
            'unknown with cost' => [true, true, [8 => '0', 15 => true], 'Invalid unknown instrument history'],
            'unknown material' => [true, false, [15 => true], 'Invalid unknown instrument history'],
        ];
    }

    #[DataProvider('invalidCases')]
    public function test_rejects_invalid_batch(bool $inventory, bool $instrument, array $overrides, string $message): void
    {
        $args = array_replace($this->context($inventory, $instrument), $overrides);
        $this->assertRejected($args, $message);
    }

    private function assertRejected(array $args, string $message): void
    {
        $before = $this->stockSnapshot();
        try {
            DB::transaction(fn () => $this->createBatch($args));
            $this->fail('Invalid batch was accepted.');
        } catch (QueryException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }
        $this->assertStockUnchanged($before);
    }

    public function test_rejects_posted_invoice(): void
    {
        $args = $this->context(false, false);
        DB::table($this->clinicTable('invoices'))->where('id', $args[10])->update(['status' => 'posted']);
        $this->assertRejected($args, 'Invalid batch source document or supplier');
    }

    public function test_rolls_back_batch_when_aggregate_balance_overflows(): void
    {
        $args = $this->context(false, false);
        DB::table($this->clinicTable('store_balances'))->insert([
            'store_id' => $args[1], 'material_id' => $args[2], 'qty' => '99999999.9999', 'fact_qty' => '99999999.9999',
        ]);
        $this->assertRejected($args, 'numeric field overflow');
    }
}
