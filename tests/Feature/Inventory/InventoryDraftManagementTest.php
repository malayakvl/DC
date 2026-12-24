<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Services\Inventory\InventoryDraftService;
use App\Services\Inventory\InventoryPostingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\StoreReportTestCase;

final class InventoryDraftManagementTest extends StoreReportTestCase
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

    private function confirm(int $id, ?int $material = null): void
    {
        app(InventoryDraftService::class)->confirmEmpty($this->clinicId, $this->filialId, $id, $material);
    }

    private function confirmation(int $id, ?int $material = null): ?string
    {
        $query = $material === null
            ? DB::table('inventories')->where('id', $id)
            : DB::table('inventory_materials')->where('inventory_id', $id)->where('material_id', $material);
        return $query->value('empty_confirmed_at');
    }

    private function exclude(int $id, array $ids): int
    {
        return app(InventoryDraftService::class)->removeMaterials($this->clinicId, $this->filialId, $id, $ids);
    }

    private function erase(int $id): void
    {
        app(InventoryDraftService::class)->destroy($this->clinicId, $this->filialId, $id);
    }

    public function test_destroy_stale_draft_cascades_without_stock_changes(): void
    {
        [$id, $row, $payload] = $this->context();
        $this->save($id, [$row]);
        $this->postIncomeForSurplus($payload);
        $before = $this->stockSnapshot();
        $this->erase($id);
        $this->assertFalse(DB::table('inventories')->where('id', $id)->exists());
        $this->assertFalse(DB::table('inventory_items')->where('inventory_id', $id)->exists());
        $this->assertFalse(DB::table('inventory_materials')->where('inventory_id', $id)->exists());
        $this->assertStockUnchanged($before);
    }

    public function test_remove_last_material_from_stale_draft(): void
    {
        [$id, $row, $payload] = $this->context();
        $this->save($id, [$row]);
        $this->postIncomeForSurplus($payload);
        $before = $this->stockSnapshot();
        $this->assertSame(1, $this->exclude($id, [$row['material_id'], $row['material_id']]));
        $this->assertFalse(DB::table('inventory_items')->where('inventory_id', $id)->exists());
        $this->assertFalse(DB::table('inventory_materials')->where('inventory_id', $id)->exists());
        $header = DB::table('inventories')->where('id', $id)->sole();
        $this->assertNull($header->snapshot_at);
        $this->assertNull($header->snapshot_movement_id);
        $this->assertSame('draft', $header->status);
        $this->assertStockUnchanged($before);
        $this->assertSame(1, app(InventoryDraftService::class)->addMaterials($this->clinicId, $this->filialId, $id, [$row['material_id']]));
        $this->assertTrue(DB::table('inventory_items')->where('inventory_id', $id)->whereNotNull('batch_id')->exists());
    }

    public function test_exclusion_preserves_other_material(): void
    {
        [$id, $row] = $this->context();
        $other = $this->createAdditionalMaterial($row['material_id']);
        app(InventoryDraftService::class)->addMaterials($this->clinicId, $this->filialId, $id, [$other]);
        $this->confirm($id, $other);
        $this->save($id, [$row]);
        $scope = DB::table('inventory_materials')->where('inventory_id', $id)->where('material_id', $other);
        $saved = (array) $scope->sole();
        $before = $this->stockSnapshot();
        $this->assertSame(1, $this->exclude($id, [$row['material_id']]));
        $this->assertSame($saved, (array) $scope->sole());
        $this->assertFalse(DB::table('inventory_items')->where('inventory_id', $id)->exists());
        $this->assertSame($saved['snapshot_at'], DB::table('inventories')->where('id', $id)->value('snapshot_at'));
        $this->assertStockUnchanged($before);
    }

    public function test_invalid_scope_is_atomic(): void
    {
        [$id, $row] = $this->context();
        $this->save($id, [$row]);
        $other = $this->createAdditionalMaterial($row['material_id']);
        foreach ([[], [0], [$row['material_id'], $other]] as $ids) {
            $this->reject($id, fn () => $this->exclude($id, $ids));
        }
    }

    public function test_full_cannot_exclude_but_can_be_destroyed(): void
    {
        [$id, $row] = $this->context(false, 'full');
        $this->save($id, [$row]);
        $this->reject($id, fn () => $this->exclude($id, [$row['material_id']]));
        $before = $this->stockSnapshot();
        $this->erase($id);
        $this->assertFalse(DB::table('inventories')->where('id', $id)->exists());
        $this->assertFalse(DB::table('inventory_items')->where('inventory_id', $id)->exists());
        $this->assertStockUnchanged($before);
    }

    public function test_posted_document_cannot_be_changed(): void
    {
        [$id, $row] = $this->context();
        $this->save($id, [$row]);
        app(InventoryPostingService::class)->post($this->clinicId, $this->filialId, $id, (int) $this->clinicUser->id);
        $this->reject($id, fn () => $this->erase($id));
        $this->reject($id, fn () => $this->exclude($id, [$row['material_id']]));
    }

    public function test_wrong_filial_rejected(): void
    {
        [$id, $row] = $this->context();
        $service = app(InventoryDraftService::class);
        $this->reject($id, fn () => $service->destroy($this->clinicId, $this->filialId + 1, $id));
        $this->reject($id, fn () => $service->removeMaterials($this->clinicId, $this->filialId + 1, $id, [$row['material_id']]));
    }

    public function test_wrong_clinic_rejected(): void
    {
        [$id, $row] = $this->context();
        $service = app(InventoryDraftService::class);
        $before = $this->snapshot($id);
        foreach ([fn () => $service->destroy($this->clinicId + 1, $this->filialId, $id), fn () => $service->removeMaterials($this->clinicId + 1, $this->filialId, $id, [$row['material_id']])] as $action) {
            try {
                $action();
                $this->fail('Expected LogicException.');
            } catch (\LogicException $e) {
                $this->assertSame('Контекст клініки не відповідає інвентаризації.', $e->getMessage());
            }
            $this->assertSame($before, $this->snapshot($id));
        }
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
}
