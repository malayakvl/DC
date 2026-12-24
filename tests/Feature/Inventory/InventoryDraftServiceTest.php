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


    private function addInventoryMaterials(
        int $inventoryId,
        array $materialIds
    ): int {
        return app(InventoryDraftService::class)
            ->addMaterials(
                $this->clinicId,
                $this->filialId,
                $inventoryId,
                $materialIds
            );
    }

    private function restoreInventorySchema(): void
    {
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
    }

    private function createAdditionalMaterial(
        int $templateId
    ): int {
        $template = DB::table('materials')
            ->where('id', $templateId)
            ->sole();

        return (int) DB::table('materials')->insertGetId([
            'name' => 'Inventory Material '
                . \Illuminate\Support\Str::uuid(),

            'category_id' => $template->category_id,
            'producer_id' => $template->producer_id,
            'unit_id' => $template->unit_id,
            'weightunit_id' => $template->weightunit_id,
            'weight' => $template->weight,

            'price' => 0,
            'retail_price' => 0,
            'price_per_unit' => 0,
            'percent' => 0,

            'is_instrument' => false,
            'is_kit' => false,
        ]);
    }

    private function postAdditionalIncome(
        array $payload,
        int $materialId
    ): void {
        unset($payload['id']);

        $payload['invoice_number'] =
            'TEST-' . \Illuminate\Support\Str::uuid();

        $payload['status'] = 'posted';

        $payload['rows'][0]['product_id'] = $materialId;

        $invoice = $this->saveInvoice($payload);

        $this->assertSame('posted', $invoice->status);

        $this->restoreInventorySchema();
    }

    public function test_can_add_material_to_partial_inventory(): void
    {
        $payload = $this->createContext();

        $storeId = (int) $payload['store_id'];
        $materialId = (int) $payload['rows'][0]['product_id'];

        $inventoryId = $this->createInventory(
            $storeId,
            Inventory::TYPE_PARTIAL
        );

        $before = $this->stockSnapshot();

        $added = $this->addInventoryMaterials(
            $inventoryId,
            [$materialId]
        );

        $this->assertSame(1, $added);

        $inventory = Inventory::query()
            ->findOrFail($inventoryId);

        $this->assertNotNull($inventory->snapshot_at);

        $scope = DB::table('inventory_materials')
            ->where('inventory_id', $inventoryId)
            ->sole();

        $this->assertSame(
            $materialId,
            (int) $scope->material_id
        );

        $this->assertNotNull($scope->snapshot_at);

        $batch = DB::table('store_batches')
            ->where('store_id', $storeId)
            ->where('material_id', $materialId)
            ->sole();

        $item = $inventory->items()->sole();

        $this->assertSame(
            (int) $batch->id,
            (int) $item->batch_id
        );

        $this->assertSame(
            $materialId,
            (int) $item->material_id
        );

        $this->assertSame(
            '2.0000',
            $item->accounting_qty
        );

        $this->assertSame(
            '20.0000',
            $item->accounting_fact_qty
        );

        $this->assertSame(
            '200.00',
            $item->accounting_cost_left
        );

        $this->assertFalse($item->isCounted());

        $this->assertStockUnchanged($before);
    }

    public function test_partial_snapshot_includes_all_material_batches(): void
    {
        $payload = $this->createContext();

        $storeId = (int) $payload['store_id'];
        $materialId = (int) $payload['rows'][0]['product_id'];

        $this->postAdditionalIncome(
            $payload,
            $materialId
        );

        $inventoryId = $this->createInventory(
            $storeId,
            Inventory::TYPE_PARTIAL
        );

        $before = $this->stockSnapshot();

        $this->assertSame(
            1,
            $this->addInventoryMaterials(
                $inventoryId,
                [$materialId]
            )
        );

        $expectedIds = DB::table('store_batches')
            ->where('store_id', $storeId)
            ->where('material_id', $materialId)
            ->where('fact_qty_left', '>', 0)
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $actualIds = DB::table('inventory_items')
            ->where('inventory_id', $inventoryId)
            ->orderBy('batch_id')
            ->pluck('batch_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $this->assertCount(2, $expectedIds);

        $this->assertSame(
            $expectedIds,
            $actualIds
        );

        $this->assertSame(
            1,
            DB::table('inventory_materials')
                ->where('inventory_id', $inventoryId)
                ->count()
        );

        $this->assertStockUnchanged($before);
    }

    public function test_adding_same_material_is_idempotent(): void
    {
        $payload = $this->createContext();

        $storeId = (int) $payload['store_id'];
        $materialId = (int) $payload['rows'][0]['product_id'];

        $inventoryId = $this->createInventory(
            $storeId,
            Inventory::TYPE_PARTIAL
        );

        $before = $this->stockSnapshot();

        $this->assertSame(
            1,
            $this->addInventoryMaterials(
                $inventoryId,
                [$materialId, $materialId]
            )
        );

        $itemsBefore = DB::table('inventory_items')
            ->where('inventory_id', $inventoryId)
            ->orderBy('id')
            ->get()
            ->toArray();

        $scopeBefore = DB::table('inventory_materials')
            ->where('inventory_id', $inventoryId)
            ->get()
            ->toArray();

        $headerBefore = DB::table('inventories')
            ->where('id', $inventoryId)
            ->sole();

        $this->assertSame(
            0,
            $this->addInventoryMaterials(
                $inventoryId,
                [$materialId]
            )
        );

        $this->assertEquals(
            $itemsBefore,
            DB::table('inventory_items')
                ->where('inventory_id', $inventoryId)
                ->orderBy('id')
                ->get()
                ->toArray()
        );

        $this->assertEquals(
            $scopeBefore,
            DB::table('inventory_materials')
                ->where('inventory_id', $inventoryId)
                ->get()
                ->toArray()
        );

        $this->assertEquals(
            $headerBefore,
            DB::table('inventories')
                ->where('id', $inventoryId)
                ->sole()
        );

        $this->assertStockUnchanged($before);
    }

    public function test_can_select_material_without_stock(): void
    {
        $payload = $this->createContext();

        $storeId = (int) $payload['store_id'];

        $materialId = $this->createAdditionalMaterial(
            (int) $payload['rows'][0]['product_id']
        );

        $inventoryId = $this->createInventory(
            $storeId,
            Inventory::TYPE_PARTIAL
        );

        $before = $this->stockSnapshot();

        $this->assertSame(
            1,
            $this->addInventoryMaterials(
                $inventoryId,
                [$materialId]
            )
        );

        $scope = DB::table('inventory_materials')
            ->where('inventory_id', $inventoryId)
            ->sole();

        $this->assertSame(
            $materialId,
            (int) $scope->material_id
        );

        $this->assertNotNull($scope->snapshot_at);

        $inventory = Inventory::query()
            ->findOrFail($inventoryId);

        $this->assertNotNull($inventory->snapshot_at);

        $this->assertSame(
            0,
            $inventory->items()->count()
        );

        $this->assertStockUnchanged($before);
    }

    public function test_can_add_multiple_materials_to_partial_inventory(): void
    {
        $payload = $this->createContext();

        $storeId = (int) $payload['store_id'];
        $firstId = (int) $payload['rows'][0]['product_id'];

        $secondId = $this->createAdditionalMaterial($firstId);
        $thirdId = $this->createAdditionalMaterial($firstId);

        $this->postAdditionalIncome(
            $payload,
            $secondId
        );

        $inventoryId = $this->createInventory(
            $storeId,
            Inventory::TYPE_PARTIAL
        );

        $before = $this->stockSnapshot();

        $this->assertSame(
            3,
            $this->addInventoryMaterials(
                $inventoryId,
                [$firstId, $secondId, $thirdId]
            )
        );

        $selectedIds = DB::table('inventory_materials')
            ->where('inventory_id', $inventoryId)
            ->pluck('material_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $this->assertEqualsCanonicalizing(
            [$firstId, $secondId, $thirdId],
            $selectedIds
        );

        $itemMaterialIds = DB::table('inventory_items')
            ->where('inventory_id', $inventoryId)
            ->pluck('material_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $this->assertEqualsCanonicalizing(
            [$firstId, $secondId],
            $itemMaterialIds
        );

        $this->assertStockUnchanged($before);
    }

    public function test_adding_material_preserves_existing_counts(): void
    {
        $payload = $this->createContext();

        $storeId = (int) $payload['store_id'];
        $firstId = (int) $payload['rows'][0]['product_id'];

        $secondId = $this->createAdditionalMaterial($firstId);

        $this->postAdditionalIncome(
            $payload,
            $secondId
        );

        $inventoryId = $this->createInventory(
            $storeId,
            Inventory::TYPE_PARTIAL
        );

        $this->addInventoryMaterials(
            $inventoryId,
            [$firstId]
        );

        $snapshotAt = DB::table('inventories')
            ->where('id', $inventoryId)
            ->value('snapshot_at');

        // Імітуємо вже збережений фактичний перерахунок.

        DB::table('inventory_items')
            ->where('inventory_id', $inventoryId)
            ->where('material_id', $firstId)
            ->update([
                'actual_qty' => '1.5000',
                'actual_fact_qty' => '15.0000',
            ]);

        $firstItemBefore = DB::table('inventory_items')
            ->where('inventory_id', $inventoryId)
            ->where('material_id', $firstId)
            ->sole();

        $firstScopeBefore = DB::table('inventory_materials')
            ->where('inventory_id', $inventoryId)
            ->where('material_id', $firstId)
            ->sole();

        $before = $this->stockSnapshot();

        $this->assertSame(
            1,
            $this->addInventoryMaterials(
                $inventoryId,
                [$firstId, $secondId]
            )
        );

        $firstItemAfter = DB::table('inventory_items')
            ->where('inventory_id', $inventoryId)
            ->where('material_id', $firstId)
            ->sole();

        $this->assertEquals(
            $firstItemBefore,
            $firstItemAfter
        );

        $this->assertEquals(
            $firstScopeBefore,
            DB::table('inventory_materials')
                ->where('inventory_id', $inventoryId)
                ->where('material_id', $firstId)
                ->sole()
        );

        $this->assertSame(
            $snapshotAt,
            DB::table('inventories')
                ->where('id', $inventoryId)
                ->value('snapshot_at')
        );

        $secondItem = DB::table('inventory_items')
            ->where('inventory_id', $inventoryId)
            ->where('material_id', $secondId)
            ->sole();

        $this->assertNull($secondItem->actual_qty);
        $this->assertNull($secondItem->actual_fact_qty);

        $this->assertStockUnchanged($before);
    }

    private function inventoryDocumentSnapshot(
        int $inventoryId
    ): array {
        return [
            'header' => DB::table('inventories')
                ->where('id', $inventoryId)
                ->sole(),

            'materials' => DB::table('inventory_materials')
                ->where('inventory_id', $inventoryId)
                ->orderBy('material_id')
                ->get()
                ->toArray(),

            'items' => DB::table('inventory_items')
                ->where('inventory_id', $inventoryId)
                ->orderBy('id')
                ->get()
                ->toArray(),
        ];
    }

    private function assertStaleSnapshotRejected(
        int $inventoryId,
        array $materialIds
    ): void {
        $documentBefore = $this->inventoryDocumentSnapshot(
            $inventoryId
        );

        $stockBefore = $this->stockSnapshot();

        try {
            $this->addInventoryMaterials(
                $inventoryId,
                $materialIds
            );

            $this->fail(
                'Stale inventory snapshot was accepted.'
            );
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'snapshot',
                $exception->errors()
            );
        }

        $this->assertEquals(
            $documentBefore,
            $this->inventoryDocumentSnapshot($inventoryId)
        );

        $this->assertStockUnchanged($stockBefore);
    }

    public function test_rejects_stale_snapshot_after_new_batch(): void
    {
        $payload = $this->createContext();

        $storeId = (int) $payload['store_id'];
        $firstId = (int) $payload['rows'][0]['product_id'];

        $secondId = $this->createAdditionalMaterial(
            $firstId
        );

        $inventoryId = $this->createInventory(
            $storeId,
            Inventory::TYPE_PARTIAL
        );

        $this->assertSame(
            1,
            $this->addInventoryMaterials(
                $inventoryId,
                [$firstId]
            )
        );

        // Реальний прихід після створення знімка.

        $this->postAdditionalIncome(
            $payload,
            $firstId
        );

        $this->assertSame(
            2,
            DB::table('store_batches')
                ->where('store_id', $storeId)
                ->where('material_id', $firstId)
                ->count()
        );

        $this->assertStaleSnapshotRejected(
            $inventoryId,
            [$secondId]
        );
    }

    public function test_rejects_snapshot_when_empty_material_receives_stock(): void
    {
        $payload = $this->createContext();

        $storeId = (int) $payload['store_id'];
        $firstId = (int) $payload['rows'][0]['product_id'];

        $emptyId = $this->createAdditionalMaterial(
            $firstId
        );

        $inventoryId = $this->createInventory(
            $storeId,
            Inventory::TYPE_PARTIAL
        );

        $this->assertSame(
            1,
            $this->addInventoryMaterials(
                $inventoryId,
                [$emptyId]
            )
        );

        $this->assertSame(
            0,
            DB::table('inventory_items')
                ->where('inventory_id', $inventoryId)
                ->count()
        );

        // Матеріал був відсутній на складі,
        // але після перерахунку надійшов.

        $this->postAdditionalIncome(
            $payload,
            $emptyId
        );

        $this->assertSame(
            1,
            DB::table('store_batches')
                ->where('store_id', $storeId)
                ->where('material_id', $emptyId)
                ->count()
        );

        $this->assertStaleSnapshotRejected(
            $inventoryId,
            [$firstId]
        );
    }

    public function test_unselected_material_income_does_not_invalidate_snapshot(): void
    {
        $payload = $this->createContext();

        $storeId = (int) $payload['store_id'];
        $firstId = (int) $payload['rows'][0]['product_id'];

        $secondId = $this->createAdditionalMaterial(
            $firstId
        );

        $inventoryId = $this->createInventory(
            $storeId,
            Inventory::TYPE_PARTIAL
        );

        $this->assertSame(
            1,
            $this->addInventoryMaterials(
                $inventoryId,
                [$firstId]
            )
        );

        $firstItemBefore = DB::table('inventory_items')
            ->where('inventory_id', $inventoryId)
            ->where('material_id', $firstId)
            ->sole();

        $firstScopeBefore = DB::table('inventory_materials')
            ->where('inventory_id', $inventoryId)
            ->where('material_id', $firstId)
            ->sole();

        // Прихід матеріалу, який ще не обрано.

        $this->postAdditionalIncome(
            $payload,
            $secondId
        );

        $before = $this->stockSnapshot();

        $this->assertSame(
            1,
            $this->addInventoryMaterials(
                $inventoryId,
                [$secondId]
            )
        );

        $this->assertEquals(
            $firstItemBefore,
            DB::table('inventory_items')
                ->where('inventory_id', $inventoryId)
                ->where('material_id', $firstId)
                ->sole()
        );

        $this->assertEquals(
            $firstScopeBefore,
            DB::table('inventory_materials')
                ->where('inventory_id', $inventoryId)
                ->where('material_id', $firstId)
                ->sole()
        );

        $secondItem = DB::table('inventory_items')
            ->where('inventory_id', $inventoryId)
            ->where('material_id', $secondId)
            ->sole();

        $this->assertSame(
            '20.0000',
            $secondItem->accounting_fact_qty
        );

        $this->assertNull(
            $secondItem->actual_fact_qty
        );

        $this->assertSame(
            2,
            DB::table('inventory_materials')
                ->where('inventory_id', $inventoryId)
                ->count()
        );

        $this->assertStockUnchanged($before);
    }


    public function test_duplicate_selection_does_not_bypass_stale_check(): void
    {
        $payload = $this->createContext();

        $storeId = (int) $payload['store_id'];
        $materialId = (int) $payload['rows'][0]['product_id'];

        $inventoryId = $this->createInventory(
            $storeId,
            Inventory::TYPE_PARTIAL
        );

        $this->assertSame(
            1,
            $this->addInventoryMaterials(
                $inventoryId,
                [$materialId]
            )
        );

        $this->postAdditionalIncome(
            $payload,
            $materialId
        );

        $this->assertStaleSnapshotRejected(
            $inventoryId,
            [$materialId]
        );
    }

    private function postInventoryAct(
        int $storeId,
        int $materialId,
        string $quantity,
        array $brokenBatchIds = []
    ): int {
        $token = \Illuminate\Support\Str::uuid()->toString();

        $material = DB::table('materials')
            ->where('id', $materialId)
            ->sole();

        $patientId = DB::table('patients')
            ->where('user_id', $this->clinicUser->id)
            ->value('id');

        if ($patientId === null) {
            $patientId = DB::table('patients')->insertGetId([
                'user_id' => $this->clinicUser->id,
                'registered_at' => now()->toDateString(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $pricingId = DB::table('pricings')->insertGetId([
            'name' => "Inventory Service {$token}",
            'price' => 150,
            'total_price' => 160,
            'duration' => 30,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('pricing_items')->insert([
            'pricing_id' => $pricingId,
            'material_id' => $materialId,
            'quantity' => 1,
            'unit_id' => $material->weightunit_id,
            'price' => 10,
            'base_price' => 10,
            'total' => 10,
            'mark_up' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $actId = DB::table('acts')->insertGetId([
            'filial_id' => $this->filialId,
            'act_number' => 'INV-' .
                \Illuminate\Support\Str::random(12),

            'act_date' => now(),
            'patient_id' => $patientId,
            'doctor_id' => $this->clinicUser->id,
            'visit_id' => null,

            'total_amount' => 0,
            'status' => 'draft',

            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $rows = [
            [
                'row_id' => $token,
                'pricing_id' => $pricingId,
                'quantity' => '1',

                'components' => [
                    [
                        'material_id' => $materialId,
                        'quantity' => $quantity,
                        'mark_up' => '0.0000',
                        'broken_batch_ids' => $brokenBatchIds,
                    ],
                ],
            ],
        ];

        $result = app(
            \App\Services\Act\ActPostingService::class
        )->post(
            $this->clinicId,
            (int) $actId,
            $storeId,
            $rows
        );

        $this->assertTrue($result['posted']);

        $this->assertSame(
            'posted',
            DB::table('acts')
                ->where('id', $actId)
                ->value('status')
        );

        return (int) $actId;
    }


    private function postInventoryInstrumentIncome(
        array $payload
    ): array {
        $template = DB::table('materials')
            ->where('is_instrument', true)
            ->first();

        $this->assertNotNull($template);

        $materialId = DB::table('materials')->insertGetId([
            'name' => 'Inventory Act Instrument '
                . \Illuminate\Support\Str::uuid(),

            'category_id' => $template->category_id,
            'producer_id' => $template->producer_id,

            'unit_id' => $template->unit_id,
            'weightunit_id' => $template->unit_id,
            'weight' => 1,

            'price' => 0,
            'retail_price' => 0,
            'price_per_unit' => 0,
            'percent' => 0,

            'is_instrument' => true,
            'is_kit' => false,
            'expected_uses' => 50,
        ]);

        unset($payload['id']);

        $payload['invoice_number'] =
            'TEST-INSTRUMENT-' .
            \Illuminate\Support\Str::uuid();

        $payload['status'] = 'posted';
        $payload['total_amount'] = 1000;

        $payload['rows'] = [
            [
                'product_id' => $materialId,

                'unit_id' => $template->unit_id,
                'fact_unit_id' => $template->unit_id,

                'quantity' => 1,
                'fact_qty' => 1,
                'pack_qty' => 1,

                'price' => 1000,
                'total' => 1000,

                'is_kit' => false,
                'expiry_date' => null,
            ],
        ];

        $invoice = $this->saveInvoice($payload);

        $this->assertSame('posted', $invoice->status);

        $this->restoreInventorySchema();

        $batch = DB::table('store_batches')
            ->where('invoice_id', $invoice->id)
            ->where('material_id', $materialId)
            ->sole();

        $this->assertSame(
            '1.0000',
            (string) $batch->fact_qty_left
        );

        $this->assertSame(
            '50.0000',
            (string) $batch->uses_left
        );

        $this->assertSame(
            '1000.00',
            (string) $batch->cost_left
        );

        return [
            'material_id' => (int) $materialId,
            'batch_id' => (int) $batch->id,
        ];
    }


    public function test_rejects_snapshot_after_material_consumption(): void
    {
        $payload = $this->createContext();

        $storeId = (int) $payload['store_id'];
        $materialId = (int) $payload['rows'][0]['product_id'];

        $additionalId = $this->createAdditionalMaterial(
            $materialId
        );

        $inventoryId = $this->createInventory(
            $storeId,
            Inventory::TYPE_PARTIAL
        );

        $this->assertSame(
            1,
            $this->addInventoryMaterials(
                $inventoryId,
                [$materialId]
            )
        );

        $this->postInventoryAct(
            $storeId,
            $materialId,
            '1.0000'
        );

        $batch = DB::table('store_batches')
            ->where('store_id', $storeId)
            ->where('material_id', $materialId)
            ->sole();

        $this->assertSame(
            '19.0000',
            (string) $batch->fact_qty_left
        );

        $this->assertSame(
            '190.00',
            (string) $batch->cost_left
        );

        $this->assertStaleSnapshotRejected(
            $inventoryId,
            [$additionalId]
        );
    }

    public function test_rejects_snapshot_after_instrument_resource_consumption(): void
    {
        $payload = $this->createContext();

        $storeId = (int) $payload['store_id'];

        $additionalId =
            (int) $payload['rows'][0]['product_id'];

        $instrument = $this->postInventoryInstrumentIncome(
            $payload
        );

        $inventoryId = $this->createInventory(
            $storeId,
            Inventory::TYPE_PARTIAL
        );

        $this->assertSame(
            1,
            $this->addInventoryMaterials(
                $inventoryId,
                [$instrument['material_id']]
            )
        );

        $this->postInventoryAct(
            $storeId,
            $instrument['material_id'],
            '1.0000'
        );

        $batch = DB::table('store_batches')
            ->where('id', $instrument['batch_id'])
            ->sole();

        // Фізична кількість не змінилася.

        $this->assertSame(
            '1.0000',
            (string) $batch->fact_qty_left
        );

        $this->assertSame(
            '1.0000',
            (string) $batch->qty_left
        );

        // Але ресурс і залишкова вартість змінилися.

        $this->assertSame(
            '49.0000',
            (string) $batch->uses_left
        );

        $this->assertSame(
            '980.00',
            (string) $batch->cost_left
        );

        $this->assertStaleSnapshotRejected(
            $inventoryId,
            [$additionalId]
        );
    }

    public function test_rejects_snapshot_after_instrument_write_off(): void
    {
        $payload = $this->createContext();

        $storeId = (int) $payload['store_id'];

        $additionalId =
            (int) $payload['rows'][0]['product_id'];

        $instrument = $this->postInventoryInstrumentIncome(
            $payload
        );

        $inventoryId = $this->createInventory(
            $storeId,
            Inventory::TYPE_PARTIAL
        );

        $this->assertSame(
            1,
            $this->addInventoryMaterials(
                $inventoryId,
                [$instrument['material_id']]
            )
        );

        $actId = $this->postInventoryAct(
            $storeId,
            $instrument['material_id'],
            '1.0000',
            [$instrument['batch_id']]
        );

        $batch = DB::table('store_batches')
            ->where('id', $instrument['batch_id'])
            ->sole();

        $this->assertSame(
            '0.0000',
            (string) $batch->fact_qty_left
        );

        $this->assertSame(
            '0.0000',
            (string) $batch->qty_left
        );

        $this->assertSame(
            '0.0000',
            (string) $batch->uses_left
        );

        $this->assertSame(
            '0.00',
            (string) $batch->cost_left
        );

        $writeOff = DB::table('store_movements')
            ->where('document_type', 'act')
            ->where('document_id', $actId)
            ->where('batch_id', $instrument['batch_id'])
            ->where('direction', -1)
            ->where('fact_qty', '>', 0)
            ->sole();

        $this->assertSame(
            '1.0000',
            (string) $writeOff->fact_qty
        );

        $this->assertSame(
            '49.0000',
            (string) $writeOff->uses_qty
        );

        $this->assertSame(
            '980.00',
            (string) $writeOff->cost_amount
        );

        $this->assertStaleSnapshotRejected(
            $inventoryId,
            [$additionalId]
        );
    }

    public function test_unselected_material_consumption_does_not_invalidate_snapshot(): void
    {
        $payload = $this->createContext();

        $storeId = (int) $payload['store_id'];
        $firstId = (int) $payload['rows'][0]['product_id'];

        $secondId = $this->createAdditionalMaterial(
            $firstId
        );

        $this->postAdditionalIncome(
            $payload,
            $secondId
        );

        $inventoryId = $this->createInventory(
            $storeId,
            Inventory::TYPE_PARTIAL
        );

        $this->assertSame(
            1,
            $this->addInventoryMaterials(
                $inventoryId,
                [$firstId]
            )
        );

        $firstItemBefore = DB::table('inventory_items')
            ->where('inventory_id', $inventoryId)
            ->where('material_id', $firstId)
            ->sole();

        $firstScopeBefore = DB::table('inventory_materials')
            ->where('inventory_id', $inventoryId)
            ->where('material_id', $firstId)
            ->sole();

        $this->postInventoryAct(
            $storeId,
            $secondId,
            '1.0000'
        );

        $before = $this->stockSnapshot();

        $this->assertSame(
            1,
            $this->addInventoryMaterials(
                $inventoryId,
                [$secondId]
            )
        );

        $this->assertEquals(
            $firstItemBefore,
            DB::table('inventory_items')
                ->where('inventory_id', $inventoryId)
                ->where('material_id', $firstId)
                ->sole()
        );

        $this->assertEquals(
            $firstScopeBefore,
            DB::table('inventory_materials')
                ->where('inventory_id', $inventoryId)
                ->where('material_id', $firstId)
                ->sole()
        );

        $secondItem = DB::table('inventory_items')
            ->where('inventory_id', $inventoryId)
            ->where('material_id', $secondId)
            ->sole();

        $this->assertSame(
            '19.0000',
            (string) $secondItem->accounting_fact_qty
        );

        $this->assertSame(
            '190.00',
            (string) $secondItem->accounting_cost_left
        );

        $this->assertNull($secondItem->actual_fact_qty);

        $this->assertStockUnchanged($before);
    }

    private function assertAddMaterialsRejected(
        int $inventoryId,
        array $materialIds,
        string $field,
        string $message,
        ?int $filialId = null,
        ?int $targetId = null
    ): void {
        $documentBefore = $this->inventoryDocumentSnapshot($inventoryId);
        $stockBefore = $this->stockSnapshot();
        $countBefore = DB::table('inventories')->count();

        try {
            app(InventoryDraftService::class)->addMaterials(
                $this->clinicId,
                $filialId ?? $this->filialId,
                $targetId ?? $inventoryId,
                $materialIds
            );
            $this->fail('Invalid addMaterials request was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
            $this->assertContains($message, $exception->errors()[$field]);
        }

        $this->assertEquals($documentBefore, $this->inventoryDocumentSnapshot($inventoryId));
        $this->assertSame($countBefore, DB::table('inventories')->count());
        $this->assertStockUnchanged($stockBefore);
    }

    public function test_cannot_add_materials_to_posted_inventory(): void
    {
        $payload = $this->createContext();
        $materialId = (int) $payload['rows'][0]['product_id'];
        $inventoryId = $this->createInventory((int) $payload['store_id'], Inventory::TYPE_PARTIAL);
        $this->addInventoryMaterials($inventoryId, [$materialId]);
        $additionalId = $this->createAdditionalMaterial($materialId);

        // Імітуємо проведений документ: сервіс проведення ще не реалізовано.
        $timestamp = DB::selectOne('SELECT clock_timestamp()::timestamp AS value')->value;
        DB::table('inventories')->where('id', $inventoryId)->update([
            'status' => Inventory::STATUS_POSTED,
            'posted_by' => $this->clinicUser->id,
            'posted_at' => $timestamp,
            'document_date' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        $this->assertAddMaterialsRejected($inventoryId, [$additionalId], 'inventory',
            'Інвентаризацію проведено, оновлення заборонено.');
    }

    public function test_cannot_add_materials_from_another_filial(): void
    {
        $payload = $this->createContext();
        $inventoryId = $this->createInventory((int) $payload['store_id'], Inventory::TYPE_PARTIAL);
        $this->assertAddMaterialsRejected($inventoryId, [(int) $payload['rows'][0]['product_id']],
            'inventory', 'Інвентаризацію не знайдено.', $this->filialId + 1000000);
    }

    public function test_cannot_add_materials_in_wrong_schema(): void
    {
        $payload = $this->createContext();
        $inventoryId = $this->createInventory((int) $payload['store_id'], Inventory::TYPE_PARTIAL);
        $documentBefore = $this->inventoryDocumentSnapshot($inventoryId);
        $stockBefore = $this->stockSnapshot();
        $countBefore = DB::table('inventories')->count();

        try {
            app(InventoryDraftService::class)->addMaterials(
                $this->clinicId + 1000000, $this->filialId, $inventoryId,
                [(int) $payload['rows'][0]['product_id']]
            );
            $this->fail('Invalid clinic context was accepted.');
        } catch (LogicException $exception) {
            $this->assertSame('Контекст клініки не відповідає інвентаризації.', $exception->getMessage());
        }

        $this->assertEquals($documentBefore, $this->inventoryDocumentSnapshot($inventoryId));
        $this->assertSame($countBefore, DB::table('inventories')->count());
        $this->assertStockUnchanged($stockBefore);
    }

    public function test_cannot_add_materials_to_nonexistent_inventory(): void
    {
        $payload = $this->createContext();
        $inventoryId = $this->createInventory((int) $payload['store_id'], Inventory::TYPE_PARTIAL);
        $missingId = (int) DB::table('inventories')->max('id') + 1;
        $this->assertAddMaterialsRejected($inventoryId, [(int) $payload['rows'][0]['product_id']],
            'inventory', 'Інвентаризацію не знайдено.', null, $missingId);
        $this->assertFalse(DB::table('inventories')->where('id', $missingId)->exists());
    }

    public function test_cannot_add_materials_to_full_inventory(): void
    {
        $payload = $this->createContext();
        $inventoryId = $this->createInventory((int) $payload['store_id']);
        $this->assertAddMaterialsRejected($inventoryId, [(int) $payload['rows'][0]['product_id']],
            'inventory_type', 'Вибір матеріалів доступний лише для часткової інвентаризації.');
    }

    public function test_cannot_add_empty_material_list(): void
    {
        $payload = $this->createContext();
        $inventoryId = $this->createInventory((int) $payload['store_id'], Inventory::TYPE_PARTIAL);
        $this->assertAddMaterialsRejected($inventoryId, [], 'materials', 'Не обрано жодного матеріалу.');
    }

    public function test_cannot_add_invalid_material_ids(): void
    {
        $payload = $this->createContext();
        $materialId = (int) $payload['rows'][0]['product_id'];
        $inventoryId = $this->createInventory((int) $payload['store_id'], Inventory::TYPE_PARTIAL);

        foreach ([0, -1, true, false, null, [], 1.5, (float) $materialId,
            '', 'abc', '1.0', '1e2', ' 1', '+1', '01', str_repeat('9', 30)] as $invalidId) {
            $this->assertAddMaterialsRejected($inventoryId, [$materialId, $invalidId],
                'materials', 'Некоректний ідентифікатор матеріалу.');
        }
    }

    public function test_cannot_add_nonexistent_material(): void
    {
        $payload = $this->createContext();
        $inventoryId = $this->createInventory((int) $payload['store_id'], Inventory::TYPE_PARTIAL);
        $missingId = (int) DB::table('materials')->max('id') + 1;
        $this->assertAddMaterialsRejected($inventoryId, [(int) $payload['rows'][0]['product_id'], $missingId],
            'materials', 'Один або декілька матеріалів не знайдено.');
    }

    public function test_cannot_add_virtual_kit(): void
    {
        $payload = $this->createContext();
        $kitPayload = $this->createKitInvoicePayload();
        $kitId = (int) $kitPayload['rows'][0]['product_id'];
        $this->assertTrue((bool) DB::table('materials')->where('id', $kitId)->value('is_kit'));
        $inventoryId = $this->createInventory((int) $payload['store_id'], Inventory::TYPE_PARTIAL);
        $this->assertAddMaterialsRejected($inventoryId, [$kitId], 'materials',
            'Комплекти не підлягають інвентаризації. Оберіть їх фізичні компоненти.');
    }

    public function test_mixed_material_and_kit_selection_is_rejected_atomically(): void
    {
        $payload = $this->createContext();
        $kitPayload = $this->createKitInvoicePayload();
        $kitId = (int) $kitPayload['rows'][0]['product_id'];
        $materialId = (int) $payload['rows'][0]['product_id'];
        $inventoryId = $this->createInventory((int) $payload['store_id'], Inventory::TYPE_PARTIAL);
        $existingId = $this->createAdditionalMaterial($materialId);
        $this->assertSame(1, $this->addInventoryMaterials($inventoryId, [$existingId]));
        $this->assertAddMaterialsRejected($inventoryId, [$materialId, $kitId], 'materials',
            'Комплекти не підлягають інвентаризації. Оберіть їх фізичні компоненти.');
    }

    public function test_can_add_material_using_string_id(): void
    {
        $payload = $this->createContext();
        $materialId = (int) $payload['rows'][0]['product_id'];
        $inventoryId = $this->createInventory((int) $payload['store_id'], Inventory::TYPE_PARTIAL);
        $stockBefore = $this->stockSnapshot();
        $this->assertSame(1, $this->addInventoryMaterials($inventoryId, [(string) $materialId, $materialId]));
        $this->assertSame($materialId, (int) DB::table('inventory_materials')
            ->where('inventory_id', $inventoryId)->sole()->material_id);
        $item = DB::table('inventory_items')->where('inventory_id', $inventoryId)->sole();
        $this->assertSame($materialId, (int) $item->material_id);
        $this->assertSame('20.0000', (string) $item->accounting_fact_qty);
        $this->assertNull($item->actual_fact_qty);
        $this->assertStockUnchanged($stockBefore);
    }

    private function movementCheckpoint(int $storeId, ?int $materialId = null): int
    {
        $query = DB::table('store_movements')->where('store_id', $storeId);
        if ($materialId !== null) {
            $query->where('material_id', $materialId);
        }
        return (int) $query->max('id');
    }

    private function materialCheckpoint(int $inventoryId, int $materialId): int
    {
        $scope = DB::table('inventory_materials')->where('inventory_id', $inventoryId)
            ->where('material_id', $materialId)->sole();
        $this->assertNotNull($scope->snapshot_movement_id);
        return (int) $scope->snapshot_movement_id;
    }

    public function test_full_inventory_captures_latest_store_movement(): void
    {
        $payload = $this->createContext();
        $store = (int) $payload['store_id'];
        $this->postAdditionalIncome($payload, (int) $payload['rows'][0]['product_id']);
        $expected = $this->movementCheckpoint($store);
        $this->assertGreaterThan(0, $expected);
        $before = $this->stockSnapshot();
        $id = $this->createInventory($store);
        $header = DB::table('inventories')->where('id', $id)->sole();
        $this->assertNotNull($header->snapshot_movement_id);
        $this->assertSame($expected, (int) $header->snapshot_movement_id);
        $this->assertStockUnchanged($before);
    }

    public function test_empty_store_has_zero_movement_checkpoint(): void
    {
        $this->createReportContext(['inventory-create']);
        $payload = $this->createInvoicePayload();
        $this->restoreInventorySchema();
        $store = (int) $payload['store_id'];
        $this->assertSame(0, $this->movementCheckpoint($store));
        $id = $this->createInventory($store);
        $header = DB::table('inventories')->where('id', $id)->sole();
        $this->assertNotNull($header->snapshot_movement_id);
        $this->assertSame(0, (int) $header->snapshot_movement_id);
    }

    public function test_partial_inventory_captures_separate_material_checkpoints(): void
    {
        $payload = $this->createContext();
        $store = (int) $payload['store_id'];
        $first = (int) $payload['rows'][0]['product_id'];
        $second = $this->createAdditionalMaterial($first);
        $this->postAdditionalIncome($payload, $second);
        $id = $this->createInventory($store, Inventory::TYPE_PARTIAL);
        $this->assertSame(2, $this->addInventoryMaterials($id, [$first, $second]));
        $a = $this->materialCheckpoint($id, $first);
        $b = $this->materialCheckpoint($id, $second);
        $this->assertSame($this->movementCheckpoint($store, $first), $a);
        $this->assertSame($this->movementCheckpoint($store, $second), $b);
        $this->assertGreaterThan($a, $b);
        $this->assertNull(DB::table('inventories')->where('id', $id)->value('snapshot_movement_id'));
    }

    public function test_material_without_movements_has_zero_checkpoint(): void
    {
        $payload = $this->createContext();
        $store = (int) $payload['store_id'];
        $material = $this->createAdditionalMaterial((int) $payload['rows'][0]['product_id']);
        $id = $this->createInventory($store, Inventory::TYPE_PARTIAL);
        $this->assertSame(1, $this->addInventoryMaterials($id, [$material]));
        $this->assertSame(0, $this->materialCheckpoint($id, $material));
    }

    public function test_duplicate_selection_preserves_movement_checkpoint(): void
    {
        $payload = $this->createContext();
        $material = (int) $payload['rows'][0]['product_id'];
        $id = $this->createInventory((int) $payload['store_id'], Inventory::TYPE_PARTIAL);
        $this->assertSame(1, $this->addInventoryMaterials($id, [$material]));
        $before = $this->inventoryDocumentSnapshot($id);
        $checkpoint = $this->materialCheckpoint($id, $material);
        $this->assertSame(0, $this->addInventoryMaterials($id, [$material]));
        $this->assertSame($checkpoint, $this->materialCheckpoint($id, $material));
        $this->assertEquals($before, $this->inventoryDocumentSnapshot($id));
    }

    public function test_new_material_captures_current_checkpoint(): void
    {
        $payload = $this->createContext();
        $store = (int) $payload['store_id'];
        $first = (int) $payload['rows'][0]['product_id'];
        $second = $this->createAdditionalMaterial($first);
        $id = $this->createInventory($store, Inventory::TYPE_PARTIAL);
        $this->addInventoryMaterials($id, [$first]);
        $checkpoint = $this->materialCheckpoint($id, $first);
        $this->postAdditionalIncome($payload, $second);
        $this->assertSame(1, $this->addInventoryMaterials($id, [$second]));
        $this->assertSame($checkpoint, $this->materialCheckpoint($id, $first));
        $this->assertSame($this->movementCheckpoint($store, $second), $this->materialCheckpoint($id, $second));
        $this->assertGreaterThan($checkpoint, $this->materialCheckpoint($id, $second));
    }

    public function test_unselected_movement_does_not_change_existing_checkpoint(): void
    {
        $payload = $this->createContext();
        $store = (int) $payload['store_id'];
        $first = (int) $payload['rows'][0]['product_id'];
        $second = $this->createAdditionalMaterial($first);
        $id = $this->createInventory($store, Inventory::TYPE_PARTIAL);
        $this->addInventoryMaterials($id, [$first]);
        $before = $this->inventoryDocumentSnapshot($id);
        $checkpoint = $this->materialCheckpoint($id, $first);
        $this->postAdditionalIncome($payload, $second);
        $this->assertGreaterThan($checkpoint, $this->movementCheckpoint($store));
        $this->assertSame(0, $this->addInventoryMaterials($id, [$first]));
        $this->assertEquals($before, $this->inventoryDocumentSnapshot($id));
    }

    public function test_other_store_movement_does_not_invalidate_checkpoint(): void
    {
        $payload = $this->createContext();
        $store = (int) $payload['store_id'];
        $material = (int) $payload['rows'][0]['product_id'];
        $id = $this->createInventory($store, Inventory::TYPE_PARTIAL);
        $this->addInventoryMaterials($id, [$material]);
        $before = $this->inventoryDocumentSnapshot($id);
        $checkpoint = $this->materialCheckpoint($id, $material);
        $other = $this->createInvoicePayload();
        $this->restoreInventorySchema();
        $this->assertNotSame($store, (int) $other['store_id']);
        $payload['store_id'] = $other['store_id'];
        $this->postAdditionalIncome($payload, $material);
        $this->assertGreaterThan($checkpoint, $this->movementCheckpoint((int) $other['store_id'], $material));
        $stock = $this->stockSnapshot();
        $this->assertSame(0, $this->addInventoryMaterials($id, [$material]));
        $this->assertEquals($before, $this->inventoryDocumentSnapshot($id));
        $this->assertStockUnchanged($stock);
    }

    public function test_changed_movement_history_rejects_identical_batch_balances(): void
    {
        $payload = $this->createContext();
        $store = (int) $payload['store_id'];
        $material = (int) $payload['rows'][0]['product_id'];
        $id = $this->createInventory($store, Inventory::TYPE_PARTIAL);
        $this->addInventoryMaterials($id, [$material]);
        $checkpoint = $this->materialCheckpoint($id, $material);
        $before = $this->inventoryStockSnapshot($store);
        $batch = DB::table('store_batches')->where('store_id', $store)->where('material_id', $material)->sole();
        $source = DB::table('store_movements')->where('id', $checkpoint)->sole();
        $schema = 'clinic_' . $this->clinicId;
        // Лише тестова імітація двох протилежних рухів, не скасування документа.
        DB::transaction(function () use ($schema, $store, $material, $batch, $source): void {
            DB::selectOne('SELECT core.lock_store(CAST(? AS text), CAST(? AS bigint))', [$schema, $store]);
            foreach ([-1, 1] as $direction) {
                DB::selectOne('SELECT core.apply_store_movement(CAST(? AS text), CAST(? AS bigint), CAST(? AS bigint), CAST(? AS bigint), CAST(? AS integer), CAST(? AS numeric), CAST(? AS numeric), CAST(? AS numeric), CAST(? AS numeric), CAST(? AS text), CAST(? AS bigint), CAST(? AS bigint), CAST(? AS date)) AS id', [
                    $schema, $store, $material, $batch->id, $direction,
                    '0.1000', '1.0000', '0.0000', '10.00',
                    $source->document_type, $source->document_id, $source->act_item_id, $batch->expiry_date,
                ]);
            }
        });
        $after = $this->inventoryStockSnapshot($store);
        // updated_at може змінитися; усі облікові поля мають збігатися.
        foreach (['batches', 'balances'] as $key) {
            $normalize = static function (array $rows): array {
                return array_map(static function ($row): array {
                    $values = (array) $row;
                    unset($values['updated_at']);
                    return $values;
                }, $rows);
            };
            $this->assertEquals($normalize($before[$key]), $normalize($after[$key]));
        }
        $this->assertCount(count($before['movements']) + 2, $after['movements']);
        $this->assertGreaterThan($checkpoint, $this->movementCheckpoint($store, $material));
        $this->assertAddMaterialsRejected($id, [$material], 'snapshot',
            'Історія рухів складу змінилася або контрольна точка відсутня. Необхідно повторити перерахунок.');
    }

    public function test_legacy_material_snapshot_without_checkpoint_is_rejected(): void
    {
        $payload = $this->createContext();
        $material = (int) $payload['rows'][0]['product_id'];
        $id = $this->createInventory((int) $payload['store_id'], Inventory::TYPE_PARTIAL);
        $this->addInventoryMaterials($id, [$material]);
        DB::table('inventory_materials')->where('inventory_id', $id)->where('material_id', $material)
            ->update(['snapshot_movement_id' => null]);
        $this->assertAddMaterialsRejected($id, [$material], 'snapshot',
            'Історія рухів складу змінилася або контрольна точка відсутня. Необхідно повторити перерахунок.');
    }

    private function saveInventoryCounts(int $id, array $items): int
    {
        return app(InventoryDraftService::class)->saveCounts(
            $this->clinicId, $this->filialId, $id, $items
        );
    }

    private function countRow(int $id, mixed $qty): array
    {
        return ['id' => $id, 'actual_fact_qty' => $qty];
    }

    private function countItem(int $inventoryId, ?int $batchId = null): object
    {
        $query = DB::table('inventory_items')->where('inventory_id', $inventoryId);
        if ($batchId !== null) {
            $query->where('batch_id', $batchId);
        }
        return $query->sole();
    }

    private function assertCountValues(object $item, ?string $qty, ?string $fact, string $cost): void
    {
        $this->assertSame($qty, $item->actual_qty);
        $this->assertSame($fact, $item->actual_fact_qty);
        $this->assertSame($cost, $item->cost_amount);
    }

    private function assertCountsRejected(int $id, array $rows, string $field, ?int $filial = null, ?int $target = null): void
    {
        $before = $this->inventoryDocumentSnapshot($id);
        $stock = $this->stockSnapshot();
        try {
            app(InventoryDraftService::class)->saveCounts($this->clinicId, $filial ?? $this->filialId, $target ?? $id, $rows);
            $this->fail('Invalid count accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());
        }
        $this->assertEquals($before, $this->inventoryDocumentSnapshot($id));
        $this->assertStockUnchanged($stock);
    }

    public function test_save_counts_partial_shortage(): void
    {
        $payload = $this->createContext();
        $id = $this->createInventory((int) $payload['store_id']);
        $item = $this->countItem($id);
        $stock = $this->stockSnapshot();
        $this->assertSame(1, $this->saveInventoryCounts($id, [$this->countRow((int) $item->id, '12')]));
        $after = $this->countItem($id);
        $this->assertCountValues($after, '1.2000', '12.0000', '80.00');
        foreach (['accounting_qty', 'accounting_fact_qty', 'accounting_cost_left', 'accounting_uses_left', 'uses_total', 'uses_left', 'price_per_unit', 'batch_id'] as $field) {
            $this->assertSame($item->$field, $after->$field);
        }
        $this->assertStockUnchanged($stock);
    }

    public function test_save_counts_full_shortage(): void
    {
        $payload = $this->createContext();
        $id = $this->createInventory((int) $payload['store_id']);
        $item = $this->countItem($id);
        $stock = $this->stockSnapshot();
        $this->assertSame(1, $this->saveInventoryCounts($id, [$this->countRow((int) $item->id, '0')]));
        $after = $this->countItem($id);
        $this->assertCountValues($after, '0.0000', '0.0000', '200.00');
        foreach (['accounting_qty', 'accounting_fact_qty', 'accounting_cost_left', 'accounting_uses_left', 'uses_total', 'uses_left', 'price_per_unit', 'batch_id'] as $field) {
            $this->assertSame($item->$field, $after->$field);
        }
        $this->assertStockUnchanged($stock);
    }

    public function test_save_counts_matching_count(): void
    {
        $payload = $this->createContext();
        $id = $this->createInventory((int) $payload['store_id']);
        $item = $this->countItem($id);
        $stock = $this->stockSnapshot();
        $this->assertSame(1, $this->saveInventoryCounts($id, [$this->countRow((int) $item->id, '20')]));
        $after = $this->countItem($id);
        $this->assertCountValues($after, '2.0000', '20.0000', '0.00');
        foreach (['accounting_qty', 'accounting_fact_qty', 'accounting_cost_left', 'accounting_uses_left', 'uses_total', 'uses_left', 'price_per_unit', 'batch_id'] as $field) {
            $this->assertSame($item->$field, $after->$field);
        }
        $this->assertStockUnchanged($stock);
    }

    public function test_save_counts_fractional_count(): void
    {
        $payload = $this->createContext();
        $id = $this->createInventory((int) $payload['store_id']);
        $item = $this->countItem($id);
        $stock = $this->stockSnapshot();
        $this->assertSame(1, $this->saveInventoryCounts($id, [$this->countRow((int) $item->id, '12.3456')]));
        $after = $this->countItem($id);
        $this->assertCountValues($after, '1.2346', '12.3456', '76.54');
        foreach (['accounting_qty', 'accounting_fact_qty', 'accounting_cost_left', 'accounting_uses_left', 'uses_total', 'uses_left', 'price_per_unit', 'batch_id'] as $field) {
            $this->assertSame($item->$field, $after->$field);
        }
        $this->assertStockUnchanged($stock);
    }

    public function test_save_counts_instrument_present(): void
    {
        $payload = $this->createContext();
        $store = (int) $payload['store_id'];
        $instrument = $this->postInventoryInstrumentIncome($payload);
        $batchId = $instrument['batch_id'];
        $this->postInventoryAct($store, $instrument['material_id'], '1');
        $id = $this->createInventory($store);
        $item = $this->countItem($id, $batchId);
        $stock = $this->stockSnapshot();
        $this->saveInventoryCounts($id, [$this->countRow((int) $item->id, '1')]);
        $after = $this->countItem($id, $batchId);
        $this->assertCountValues($after, '1.0000', '1.0000', '0.00');
        foreach (['uses_total', 'uses_left', 'accounting_uses_left', 'accounting_cost_left'] as $field) {
            $this->assertSame($item->$field, $after->$field);
        }
        $this->assertStockUnchanged($stock);
    }

    public function test_save_counts_instrument_missing(): void
    {
        $payload = $this->createContext();
        $store = (int) $payload['store_id'];
        $instrument = $this->postInventoryInstrumentIncome($payload);
        $batchId = $instrument['batch_id'];
        $this->postInventoryAct($store, $instrument['material_id'], '1');
        $id = $this->createInventory($store);
        $item = $this->countItem($id, $batchId);
        $stock = $this->stockSnapshot();
        $this->saveInventoryCounts($id, [$this->countRow((int) $item->id, '0')]);
        $after = $this->countItem($id, $batchId);
        $this->assertCountValues($after, '0.0000', '0.0000', '980.00');
        foreach (['uses_total', 'uses_left', 'accounting_uses_left', 'accounting_cost_left'] as $field) {
            $this->assertSame($item->$field, $after->$field);
        }
        $this->assertStockUnchanged($stock);
    }

    public function test_save_counts_instrument_amortized_missing(): void
    {
        $payload = $this->createContext();
        $store = (int) $payload['store_id'];
        $batchId = $this->createInventoryInstrumentBatch($store, true);
        $id = $this->createInventory($store);
        $item = $this->countItem($id, $batchId);
        $stock = $this->stockSnapshot();
        $this->saveInventoryCounts($id, [$this->countRow((int) $item->id, '0')]);
        $after = $this->countItem($id, $batchId);
        $this->assertCountValues($after, '0.0000', '0.0000', '0.00');
        foreach (['uses_total', 'uses_left', 'accounting_uses_left', 'accounting_cost_left'] as $field) {
            $this->assertSame($item->$field, $after->$field);
        }
        $this->assertStockUnchanged($stock);
    }

    public function test_save_counts_repeat_reset_and_omitted_rows(): void
    {
        $payload = $this->createContext();
        $this->postAdditionalIncome($payload, (int) $payload['rows'][0]['product_id']);
        $id = $this->createInventory((int) $payload['store_id']);
        [$a, $b] = DB::table('inventory_items')->where('inventory_id', $id)->orderBy('id')->get()->all();
        $stock = $this->stockSnapshot();
        $this->assertSame(2, $this->saveInventoryCounts($id, [$this->countRow((int) $a->id, '12'), $this->countRow((int) $b->id, '15')]));
        $second = $this->countItem($id, (int) $b->batch_id);
        $this->saveInventoryCounts($id, [$this->countRow((int) $a->id, '18')]);
        $this->assertCountValues($this->countItem($id, (int) $a->batch_id), '1.8000', '18.0000', '20.00');
        $this->saveInventoryCounts($id, [$this->countRow((int) $a->id, null)]);
        $this->assertCountValues($this->countItem($id, (int) $a->batch_id), null, null, '0.00');
        $this->assertEquals($second, $this->countItem($id, (int) $b->batch_id));
        $this->assertStockUnchanged($stock);
    }

    public function test_save_counts_rejects_invalid_quantities(): void
    {
        $payload = $this->createContext();
        $id = $this->createInventory((int) $payload['store_id']);
        $item = $this->countItem($id);
        foreach (['21', '-1', '1.00001', '1e1', '', ' 1', true, false, [], 1.5, '100000000'] as $qty) {
            $this->assertCountsRejected($id, [$this->countRow((int) $item->id, $qty)], 'actual_fact_qty');
        }
    }

    public function test_save_counts_rejects_invalid_rows(): void
    {
        $payload = $this->createContext();
        $id = $this->createInventory((int) $payload['store_id']);
        $item = $this->countItem($id);
        $row = $this->countRow((int) $item->id, '12');
        foreach ([[], [$row, $row], [['id' => $item->id]], [array_merge($row, ['cost_amount' => 0])], [$this->countRow(0, '1')], [$this->countRow((int) DB::table('inventory_items')->max('id') + 1, '1')]] as $rows) {
            $this->assertCountsRejected($id, $rows, 'items');
        }
    }

    public function test_save_counts_rejects_foreign_row_and_filial(): void
    {
        $payload = $this->createContext();
        $id = $this->createInventory((int) $payload['store_id']);
        $other = $this->createInventory((int) $payload['store_id']);
        $foreign = $this->countItem($other);
        $before = $this->inventoryDocumentSnapshot($other);
        $this->assertCountsRejected($id, [$this->countRow((int) $foreign->id, '1')], 'items');
        $this->assertEquals($before, $this->inventoryDocumentSnapshot($other));
        $this->assertCountsRejected($id, [$this->countRow((int) $this->countItem($id)->id, '1')], 'inventory', $this->filialId + 1000000);
    }

    public function test_save_counts_rejects_wrong_clinic(): void
    {
        $payload = $this->createContext();
        $id = $this->createInventory((int) $payload['store_id']);
        $before = $this->inventoryDocumentSnapshot($id);
        $stock = $this->stockSnapshot();
        try {
            app(InventoryDraftService::class)->saveCounts($this->clinicId + 1000000, $this->filialId, $id, [$this->countRow((int) $this->countItem($id)->id, '1')]);
            $this->fail('Wrong clinic accepted.');
        } catch (LogicException $e) {
            $this->assertSame('Контекст клініки не відповідає інвентаризації.', $e->getMessage());
        }
        $this->assertEquals($before, $this->inventoryDocumentSnapshot($id));
        $this->assertStockUnchanged($stock);
    }

    public function test_save_counts_rejects_posted_document(): void
    {
        $payload = $this->createContext();
        $id = $this->createInventory((int) $payload['store_id']);
        $timestamp = DB::selectOne('SELECT clock_timestamp()::timestamp AS value')->value;
        DB::table('inventories')->where('id', $id)->update(['status' => Inventory::STATUS_POSTED, 'posted_by' => $this->clinicUser->id, 'posted_at' => $timestamp, 'document_date' => $timestamp, 'updated_at' => $timestamp]);
        $this->assertCountsRejected($id, [$this->countRow((int) $this->countItem($id)->id, '1')], 'inventory');
    }

    public function test_save_counts_rejects_stale_snapshot(): void
    {
        $payload = $this->createContext();
        $id = $this->createInventory((int) $payload['store_id']);
        $item = $this->countItem($id);
        $this->postAdditionalIncome($payload, (int) $payload['rows'][0]['product_id']);
        $this->assertCountsRejected($id, [$this->countRow((int) $item->id, '1')], 'snapshot');
    }

    public function test_save_counts_rolls_back_when_one_row_has_excess(): void
    {
        $payload = $this->createContext();
        $this->postAdditionalIncome($payload, (int) $payload['rows'][0]['product_id']);
        $id = $this->createInventory((int) $payload['store_id']);
        [$a, $b] = DB::table('inventory_items')->where('inventory_id', $id)->orderBy('id')->get()->all();
        $this->saveInventoryCounts($id, [$this->countRow((int) $a->id, '15'), $this->countRow((int) $b->id, '15')]);
        $this->assertCountsRejected($id, [$this->countRow((int) $a->id, '12'), $this->countRow((int) $b->id, '21')], 'actual_fact_qty');
    }
}
