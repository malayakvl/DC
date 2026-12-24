<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Models\Inventory;
use App\Services\Inventory\InventoryDraftService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\Support\StoreReportTestCase;

final class InventoryDraftServiceTest
    extends StoreReportTestCase
{
    private function createContext(): array
    {
        $this->createReportContext([
            'inventory-create',
            'inventory-view',
            'inventory-edit',
            'inventory-post',
        ]);

        $payload = $this->createPostedInvoice();

        // Після HTTP-запиту відновлюємо
        // контекст поточної клініки.

        $schema = 'clinic_' . (int) $this->clinicId;

        DB::statement(
            "SET LOCAL search_path TO {$schema}, public, core"
        );

        $this->assertSame(
            $schema,
            DB::selectOne(
                'SELECT current_schema() AS schema'
            )->schema
        );

        return $payload;
    }

    private function createInventory(
        int $storeId,
        string $type = Inventory::TYPE_FULL
    ): int {
        return app(InventoryDraftService::class)->create(
            $this->clinicId,
            $this->filialId,
            $storeId,
            (int) $this->clinicUser->id,
            $type
        );
    }

    private function inventoryStockSnapshot(int $storeId): array
    {
        return [
            'batches' => DB::table('store_batches')
                ->where('store_id', $storeId)
                ->orderBy('id')
                ->get()
                ->toArray(),

            'balances' => DB::table('store_balances')
                ->where('store_id', $storeId)
                ->orderBy('material_id')
                ->get()
                ->toArray(),

            'movements' => DB::table('store_movements')
                ->where('store_id', $storeId)
                ->orderBy('id')
                ->get()
                ->toArray(),
        ];
    }

    public function test_can_create_full_inventory(): void
    {
        $payload = $this->createContext();

        $storeId = (int) $payload['store_id'];

        $before = $this->inventoryStockSnapshot($storeId);

        $inventoryId = $this->createInventory($storeId);

        $inventory = Inventory::query()
            ->findOrFail($inventoryId);

        $this->assertTrue($inventory->isDraft());
        $this->assertTrue($inventory->isFull());

        $this->assertSame(
            $this->filialId,
            $inventory->filial_id
        );

        $this->assertSame(
            $storeId,
            $inventory->store_id
        );

        $this->assertSame(
            (int) $this->clinicUser->id,
            $inventory->created_by
        );

        $this->assertNotEmpty(
            $inventory->document_number
        );

        $this->assertNotNull($inventory->snapshot_at);
        $this->assertNull($inventory->posted_at);
        $this->assertNull($inventory->posted_by);

        $batches = DB::table('store_batches')
            ->where('store_id', $storeId)
            ->where('fact_qty_left', '>', 0)
            ->orderBy('id')
            ->get();

        $items = $inventory->items()
            ->orderBy('batch_id')
            ->get();

        $this->assertNotEmpty($batches);

        $this->assertCount(
            $batches->count(),
            $items
        );

        foreach ($batches as $index => $batch) {
            $item = $items[$index];

            $this->assertSame(
                (int) $batch->id,
                $item->batch_id
            );

            $this->assertSame(
                (int) $batch->material_id,
                $item->material_id
            );

            $this->assertSame(
                (string) $batch->qty_left,
                $item->accounting_qty
            );

            $this->assertSame(
                (string) $batch->fact_qty_left,
                $item->accounting_fact_qty
            );

            $this->assertSame(
                (string) $batch->cost_left,
                $item->accounting_cost_left
            );

            $this->assertSame(
                (string) $batch->price_per_unit,
                $item->price_per_unit
            );

            $this->assertNull($item->actual_qty);
            $this->assertNull($item->actual_fact_qty);

            $this->assertFalse($item->isCounted());
            $this->assertFalse($item->isNewBatch());
        }

        $this->assertEquals(
            $before,
            $this->inventoryStockSnapshot($storeId)
        );

        $this->assertFalse(
            DB::table('store_movements')
                ->where('document_type', 'inventory')
                ->where('document_id', $inventoryId)
                ->exists()
        );
    }

    public function test_can_create_partial_inventory(): void
    {
        $payload = $this->createContext();

        $storeId = (int) $payload['store_id'];

        $before = $this->inventoryStockSnapshot($storeId);

        $inventoryId = $this->createInventory(
            $storeId,
            Inventory::TYPE_PARTIAL
        );

        $inventory = Inventory::query()
            ->findOrFail($inventoryId);

        $this->assertTrue($inventory->isDraft());
        $this->assertTrue($inventory->isPartial());

        $this->assertNull($inventory->snapshot_at);

        $this->assertSame(
            0,
            $inventory->items()->count()
        );

        $this->assertEquals(
            $before,
            $this->inventoryStockSnapshot($storeId)
        );
    }

    public function test_inventory_numbers_are_unique(): void
    {
        $payload = $this->createContext();

        $storeId = (int) $payload['store_id'];

        $firstId = $this->createInventory($storeId);
        $secondId = $this->createInventory($storeId);

        $first = Inventory::query()
            ->findOrFail($firstId);

        $second = Inventory::query()
            ->findOrFail($secondId);

        $this->assertNotSame($firstId, $secondId);

        $this->assertNotSame(
            $first->document_number,
            $second->document_number
        );
    }

    public function test_cannot_create_inventory_for_another_filial(): void
    {
        $payload = $this->createContext();

        $before = DB::table('inventories')->count();

        try {
            app(InventoryDraftService::class)->create(
                $this->clinicId,
                $this->filialId + 1000000,
                (int) $payload['store_id'],
                (int) $this->clinicUser->id,
                Inventory::TYPE_FULL
            );

            $this->fail(
                'Inventory was created for another filial.'
            );

        } catch (ValidationException $e) {
            $this->assertArrayHasKey(
                'store_id',
                $e->errors()
            );
        }

        $this->assertSame(
            $before,
            DB::table('inventories')->count()
        );
    }

    public function test_cannot_create_inventory_with_invalid_type(): void
    {
        $payload = $this->createContext();

        $before = DB::table('inventories')->count();

        try {
            $this->createInventory(
                (int) $payload['store_id'],
                'invalid'
            );

            $this->fail(
                'Invalid inventory type was accepted.'
            );

        } catch (ValidationException $e) {
            $this->assertArrayHasKey(
                'inventory_type',
                $e->errors()
            );
        }

        $this->assertSame(
            $before,
            DB::table('inventories')->count()
        );
    }

    public function test_cannot_create_inventory_in_wrong_schema(): void
    {
        $payload = $this->createContext();

        $before = DB::table('inventories')->count();

        try {
            app(InventoryDraftService::class)->create(
                $this->clinicId + 1000000,
                $this->filialId,
                (int) $payload['store_id'],
                (int) $this->clinicUser->id,
                Inventory::TYPE_FULL
            );

            $this->fail(
                'Invalid clinic context was accepted.'
            );

        } catch (LogicException $e) {
            $this->assertSame(
                'Контекст клініки не відповідає інвентаризації.',
                $e->getMessage()
            );
        }

        $this->assertSame(
            $before,
            DB::table('inventories')->count()
        );
    }

    public function test_snapshot_includes_expired_batches(): void
    {
        $payload = $this->createContext();

        $storeId = (int) $payload['store_id'];

        $batch = DB::table('store_batches')
            ->where('store_id', $storeId)
            ->where('fact_qty_left', '>', 0)
            ->first();

        $this->assertNotNull($batch);

        $expiryDate = now()->subDay()->toDateString();

        DB::table('store_batches')
            ->where('id', $batch->id)
            ->update([
                'expiry_date' => $expiryDate,
            ]);

        $before = $this->inventoryStockSnapshot($storeId);

        $inventoryId = $this->createInventory($storeId);

        $item = Inventory::query()
            ->findOrFail($inventoryId)
            ->items()
            ->where('batch_id', $batch->id)
            ->sole();

        $this->assertSame(
            $expiryDate,
            $item->expiry_date->toDateString()
        );

        $this->assertNull($item->actual_fact_qty);

        $this->assertEquals(
            $before,
            $this->inventoryStockSnapshot($storeId)
        );
    }

    private function createInventoryInstrumentBatch(
        int $storeId,
        bool $physicallyPresent
    ): int {
        $template = DB::table('materials')
            ->where('is_instrument', true)
            ->first();

        $this->assertNotNull($template);

        $materialId = DB::table('materials')
            ->insertGetId([
                'name' => 'Inventory instrument '
                    . \Illuminate\Support\Str::uuid(),

                'category_id' => $template->category_id,
                'producer_id' => $template->producer_id,
                'unit_id' => $template->unit_id,
                'weightunit_id' => $template->weightunit_id,

                'weight' => 1,
                'price' => 0,
                'retail_price' => 0,
                'price_per_unit' => 0,
                'percent' => 0,

                'is_instrument' => true,
                'is_kit' => false,
                'expected_uses' => 50,
            ]);

        $physical = $physicallyPresent ? 1 : 0;

        $batchId = DB::table('store_batches')
            ->insertGetId([
                'store_id' => $storeId,
                'material_id' => $materialId,

                'arrived_at' => now()
                    ->subDay()
                    ->toDateString(),

                'qty' => 1,
                'qty_left' => $physical,

                'fact_qty' => 1,
                'fact_qty_left' => $physical,

                'price_per_unit' => '1000.00000000',

                'uses_total' => 50,
                'uses_left' => 0,

                'cost_total' => '1000.00',
                'cost_left' => '0.00',
            ]);

        DB::table('store_balances')->insert([
            'store_id' => $storeId,
            'material_id' => $materialId,
            'qty' => $physical,
            'fact_qty' => $physical,
        ]);

        return (int) $batchId;
    }

    public function test_snapshot_includes_fully_depreciated_instrument(): void
    {
        $payload = $this->createContext();

        $storeId = (int) $payload['store_id'];

        $batchId = $this->createInventoryInstrumentBatch(
            $storeId,
            true
        );

        $before = $this->inventoryStockSnapshot($storeId);

        $inventoryId = $this->createInventory($storeId);

        $item = Inventory::query()
            ->findOrFail($inventoryId)
            ->items()
            ->where('batch_id', $batchId)
            ->sole();

        $this->assertSame(
            '1.0000',
            $item->accounting_qty
        );

        $this->assertSame(
            '1.0000',
            $item->accounting_fact_qty
        );

        $this->assertSame(
            '0.0000',
            $item->accounting_uses_left
        );

        $this->assertSame(
            '50.0000',
            $item->uses_total
        );

        $this->assertSame(
            '0.00',
            $item->accounting_cost_left
        );

        $this->assertSame(
            '1000.00000000',
            $item->price_per_unit
        );

        $this->assertNull($item->actual_qty);
        $this->assertNull($item->actual_fact_qty);

        $this->assertFalse($item->isCounted());

        $this->assertEquals(
            $before,
            $this->inventoryStockSnapshot($storeId)
        );
    }

    public function test_snapshot_excludes_physically_written_off_batch(): void
    {
        $payload = $this->createContext();

        $storeId = (int) $payload['store_id'];

        $batchId = $this->createInventoryInstrumentBatch(
            $storeId,
            false
        );

        $before = $this->inventoryStockSnapshot($storeId);

        $inventoryId = $this->createInventory($storeId);

        $inventory = Inventory::query()
            ->findOrFail($inventoryId);

        $this->assertFalse(
            $inventory->items()
                ->where('batch_id', $batchId)
                ->exists()
        );

        // Історична партія залишається в базі.

        $this->assertTrue(
            DB::table('store_batches')
                ->where('id', $batchId)
                ->exists()
        );

        $this->assertEquals(
            $before,
            $this->inventoryStockSnapshot($storeId)
        );
    }

    public function test_can_create_full_inventory_for_empty_store(): void
    {
        $this->createReportContext([
            'inventory-create',
            'inventory-view',
            'inventory-edit',
            'inventory-post',
        ]);

        // Створюємо склад, але не проводимо прихід.

        $payload = $this->createInvoicePayload();

        $storeId = (int) $payload['store_id'];

        $schema = 'clinic_' . (int) $this->clinicId;

        DB::statement(
            "SET LOCAL search_path TO {$schema}, public, core"
        );

        $this->assertFalse(
            DB::table('store_batches')
                ->where('store_id', $storeId)
                ->exists()
        );

        $before = $this->inventoryStockSnapshot($storeId);

        $inventoryId = $this->createInventory($storeId);

        $inventory = Inventory::query()
            ->findOrFail($inventoryId);

        $this->assertTrue($inventory->isDraft());
        $this->assertTrue($inventory->isFull());

        $this->assertNotNull($inventory->snapshot_at);

        $this->assertSame(
            0,
            $inventory->items()->count()
        );

        $this->assertEquals(
            $before,
            $this->inventoryStockSnapshot($storeId)
        );
    }
}