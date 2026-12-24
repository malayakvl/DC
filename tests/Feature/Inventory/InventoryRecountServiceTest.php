<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Services\Inventory\InventoryDraftService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\StoreReportTestCase;

final class InventoryRecountServiceTest extends StoreReportTestCase
{
    private function context(bool $instrument = false, string $type = 'partial', bool $select = true): array
    {
        $this->createReportContext(['inventory-create', 'inventory-view', 'inventory-edit', 'inventory-post']);
        $payload = $this->createInvoicePayload();
        $schema = 'clinic_' . (int) $this->clinicId;
        DB::statement("SET LOCAL search_path TO {$schema}, public, core");
        $material = (int) $payload['rows'][0]['product_id'];
        if ($instrument) {
            DB::table('materials')->where('id', $material)->update(['is_instrument' => true, 'expected_uses' => 50]);
        }
        $service = app(InventoryDraftService::class);
        $id = $service->create($this->clinicId, $this->filialId, (int) $payload['store_id'], (int) $this->clinicUser->id, $type);
        if ($type === 'partial' && $select) {
            $service->addMaterials($this->clinicId, $this->filialId, $id, [$material]);
        }
        return [$id, ['material_id' => $material, 'actual_qty' => '2', 'actual_fact_qty' => '20', 'cost_amount' => '400'], $payload];
    }

    private function save(int $id, array $items): array
    {
        return app(InventoryDraftService::class)->saveSurplus($this->clinicId, $this->filialId, $id, $items);
    }

    private function remove(int $id, int $item): void
    {
        app(InventoryDraftService::class)->deleteSurplus($this->clinicId, $this->filialId, $id, $item);
    }

    private function snapshot(int $id): array
    {
        return [
            (array) DB::table('inventories')->where('id', $id)->first(),
            DB::table('inventory_items')->where('inventory_id', $id)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(),
            DB::table('inventory_materials')->where('inventory_id', $id)->orderBy('material_id')->get()->map(fn ($r) => (array) $r)->all(),
            $this->stockSnapshot(),
        ];
    }

    private function reject(int $id, callable $action): void
    {
        $before = $this->snapshot($id);
        try {
            $action();
            $this->fail('Expected validation error.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }
        $this->assertSame($before, $this->snapshot($id));
    }

    private function postIncomeForSurplus(array $payload): void
    {
        unset($payload['id']);
        $payload['invoice_number'] = 'TEST-' . \Illuminate\Support\Str::uuid();
        $payload['status'] = 'posted';
        $invoice = $this->saveInvoice($payload);
        $this->assertSame('posted', $invoice->status);
        $schema = 'clinic_' . (int) $this->clinicId;
        DB::statement("SET LOCAL search_path TO {$schema}, public, core");
        $this->assertSame($schema, DB::selectOne('SELECT current_schema() AS schema')->schema);
    }

    private function recount(int $id): void
    {
        app(InventoryDraftService::class)->recount($this->clinicId, $this->filialId, $id);
    }

    public function test_full_recount_refreshes_stock_and_clears_surplus(): void
    {
        [$id, $row, $payload] = $this->context(false, 'full');
        [$surplus] = $this->save($id, [$row]);
        $this->postIncomeForSurplus($payload);
        $before = $this->stockSnapshot();
        $header = DB::table('inventories')->where('id', $id)->first();
        $this->recount($id);
        $after = DB::table('inventories')->where('id', $id)->first();
        foreach (['id','document_number','document_date','store_id','filial_id','comment','status','created_by','created_at'] as $key) {
            $this->assertSame($header->$key, $after->$key, $key);
        }
        $this->assertFalse(DB::table('inventory_items')->where('id', $surplus)->exists());
        $item = DB::table('inventory_items')->where('inventory_id', $id)->sole();
        $this->assertNotNull($item->batch_id);
        $this->assertNull($item->actual_fact_qty);
        $this->assertNull($item->actual_qty);
        $this->assertEquals('20.0000', $item->accounting_fact_qty);
        $this->assertEquals(DB::table('store_movements')->where('store_id', $payload['store_id'])->max('id'), $after->snapshot_movement_id);
        $this->assertStockUnchanged($before);
    }

    public function test_partial_recount_preserves_scope_and_resets_counts(): void
    {
        [$id, $row, $payload] = $this->context();
        $this->postIncomeForSurplus($payload);
        $this->recount($id);
        $item = DB::table('inventory_items')->where('inventory_id', $id)->sole();
        app(InventoryDraftService::class)->saveCounts($this->clinicId, $this->filialId, $id, [['id'=>(int)$item->id,'actual_fact_qty'=>'10']]);
        [$surplus] = $this->save($id, [$row]);
        $this->postIncomeForSurplus($payload);
        $before = $this->stockSnapshot();
        $this->recount($id);
        $scope = DB::table('inventory_materials')->where('inventory_id', $id)->sole();
        $this->assertEquals($row['material_id'], $scope->material_id);
        $this->assertEquals(DB::table('store_movements')->where('store_id',$payload['store_id'])->where('material_id',$row['material_id'])->max('id'), $scope->snapshot_movement_id);
        $items = DB::table('inventory_items')->where('inventory_id',$id)->get();
        $this->assertCount(2,$items);
        foreach ($items as $fresh) {
            $this->assertNotNull($fresh->batch_id);
            $this->assertNull($fresh->actual_qty);
            $this->assertNull($fresh->actual_fact_qty);
            $this->assertEquals('0.00',$fresh->cost_amount);
        }
        $this->assertFalse(DB::table('inventory_items')->whereIn('id',[$item->id,$surplus])->exists());
        $this->assertStockUnchanged($before);
    }

    public function test_empty_full_recount(): void
    {
        [$id] = $this->context(false,'full');
        $before = $this->stockSnapshot();
        $this->recount($id);
        $header = DB::table('inventories')->where('id',$id)->first();
        $this->assertNotNull($header->snapshot_at);
        $this->assertEquals(0,$header->snapshot_movement_id);
        $this->assertFalse(DB::table('inventory_items')->where('inventory_id',$id)->exists());
        $this->assertStockUnchanged($before);
    }

    public function test_empty_partial_recount(): void
    {
        [$id] = $this->context(false,'partial',false);
        $before = $this->stockSnapshot();
        $this->recount($id);
        $header = DB::table('inventories')->where('id',$id)->first();
        $this->assertNull($header->snapshot_at);
        $this->assertNull($header->snapshot_movement_id);
        $this->assertFalse(DB::table('inventory_items')->where('inventory_id',$id)->exists());
        $this->assertStockUnchanged($before);
    }

    public function test_posted_recount_rejected(): void
    {
        [$id,$row] = $this->context();
        $this->save($id,[$row]);
        $time = DB::selectOne('SELECT clock_timestamp()::timestamp AS value')->value;
        DB::table('inventories')->where('id',$id)->update(['status'=>'posted','posted_by'=>$this->clinicUser->id,'posted_at'=>$time,'document_date'=>$time,'updated_at'=>$time]);
        $this->reject($id,fn () => $this->recount($id));
    }

    public function test_wrong_filial_rejected(): void
    {
        [$id] = $this->context();
        $this->reject($id,fn () => app(InventoryDraftService::class)->recount($this->clinicId,$this->filialId+1,$id));
    }

    public function test_wrong_clinic_context_rejected(): void
    {
        [$id] = $this->context();

        $before = $this->snapshot($id);

        try {
            app(InventoryDraftService::class)->recount(
                $this->clinicId + 1,
                $this->filialId,
                $id
            );

            $this->fail('Expected LogicException.');
        } catch (\LogicException $e) {
            $this->assertSame(
                'Контекст клініки не відповідає інвентаризації.',
                $e->getMessage()
            );
        }

        $this->assertSame($before, $this->snapshot($id));
    }
}
