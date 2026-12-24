<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use Illuminate\Support\Facades\DB;
use Tests\Support\StoreReportTestCase;

final class InventoryControllerTest extends StoreReportTestCase
{
    private function context(array $permissions = ['inventory-create', 'inventory-view', 'inventory-edit', 'inventory-post']): array
    {
        $this->createReportContext($permissions);
        return $this->createInvoicePayload();
    }

    private function createDraft(array $payload, string $type = 'partial'): int
    {
        return (int) $this->postJson(route('inventory.updated'), [
            'store_id' => $payload['store_id'], 'inventory_type' => $type,
        ])->assertCreated()->json('id');
    }

    private function header(int $id): object
    {
        return DB::table($this->clinicTable('inventories'))->where('id', $id)->sole();
    }

    private function mutations(int $id, int $material, int $item): array
    {
        return [
            ['POST', 'inventory.updated', [], ['id' => $id, 'comment' => 'changed']],
            ['POST', 'inventory.materials.add', [$id], ['material_ids' => [$material]]],
            ['DELETE', 'inventory.materials.remove', [$id], ['material_ids' => [$material]]],
            ['POST', 'inventory.counts.save', [$id], ['items' => [['id' => $item, 'actual_fact_qty' => '0']]]],
            ['POST', 'inventory.surplus.save', [$id], ['items' => [['material_id' => $material, 'actual_qty' => '1', 'actual_fact_qty' => '10', 'cost_amount' => '100']]]],
            ['DELETE', 'inventory.surplus.destroy', [$id, $item], []],
            ['POST', 'inventory.recount', [$id], []],
            ['POST', 'inventory.confirm-empty', [$id], ['material_id' => $material]],
            ['POST', 'inventory.post', [$id], []],
            ['DELETE', 'inventory.destroy', [$id], []],
        ];
    }

    public function test_partial_inventory_http_lifecycle(): void
    {
        $payload = $this->context();
        $before = $this->stockSnapshot();
        $id = $this->createDraft($payload);
        $material = (int) $payload['rows'][0]['product_id'];
        $this->assertSame('draft', $this->header($id)->status);
        $this->postJson(route('inventory.updated'), ['id' => $id, 'comment' => 'HTTP test'])->assertOk();
        $this->assertSame('HTTP test', $this->header($id)->comment);
        $this->postJson(route('inventory.materials.add', $id), ['material_ids' => [$material]])->assertOk();
        $this->postJson(route('inventory.confirm-empty', $id), ['material_id' => $material])->assertOk();
        $row = ['material_id' => $material, 'actual_qty' => '2', 'actual_fact_qty' => '20', 'cost_amount' => '400'];
        $item = (int) $this->postJson(route('inventory.surplus.save', $id), ['items' => [$row]])->assertOk()->json('result.0');
        $this->assertGreaterThan(0, $item);
        $this->deleteJson(route('inventory.surplus.destroy', [$id, $item]))->assertOk();
        $this->postJson(route('inventory.recount', $id))->assertOk();
        $this->deleteJson(route('inventory.materials.remove', $id), ['material_ids' => [$material]])->assertOk();
        $this->postJson(route('inventory.materials.add', $id), ['material_ids' => [$material]])->assertOk();
        $this->postJson(route('inventory.surplus.save', $id), ['items' => [$row]])->assertOk();
        $this->assertStockUnchanged($before);
        $this->postJson(route('inventory.post', $id))->assertOk();
        $this->assertSame('posted', $this->header($id)->status);
        $this->assertSame(1, DB::table($this->clinicTable('store_movements'))->where('document_type', 'inventory')->where('document_id', $id)->count());
        $after = $this->stockSnapshot();
        foreach ($this->mutations($id, $material, $item) as [$verb, $name, $params, $data]) {
            $this->json($verb, route($name, $params), $data)->assertStatus(409);
        }
        $this->assertStockUnchanged($after);
    }

    public function test_counts_through_http(): void
    {
        $payload = $this->context();
        $payload['status'] = 'posted';
        $this->saveInvoice($payload);
        $id = $this->createDraft($payload, 'full');
        $item = DB::table($this->clinicTable('inventory_items'))->where('inventory_id', $id)->sole();
        $before = $this->stockSnapshot();
        $this->postJson(route('inventory.post', $id))->assertUnprocessable();
        $this->postJson(route('inventory.counts.save', $id), ['items' => [['id' => $item->id, 'actual_fact_qty' => '10']]])->assertOk();
        $this->assertStockUnchanged($before);
        $this->postJson(route('inventory.post', $id))->assertOk();
        $this->assertSame('posted', $this->header($id)->status);
    }

    public function test_create_only_cannot_mutate_or_post(): void
    {
        $payload = $this->context(['inventory-create']);
        $id = $this->createDraft($payload);
        $before = $this->stockSnapshot();
        foreach ($this->mutations($id, (int) $payload['rows'][0]['product_id'], 1) as [$verb, $name, $params, $data]) {
            $this->json($verb, route($name, $params), $data)->assertForbidden();
        }
        $this->getJson(route('inventory.index'))->assertForbidden();
        $this->getJson(route('inventory.edit', $id))->assertForbidden();
        $this->getJson(route('inventory.view', $id))->assertForbidden();
        $this->assertSame('draft', $this->header($id)->status);
        $this->assertStockUnchanged($before);
    }

    public function test_invalid_payload_and_immutable_header_fields(): void
    {
        $payload = $this->context();
        $id = $this->createDraft($payload);
        $before = $this->stockSnapshot();
        foreach (['store_id' => $payload['store_id'], 'inventory_type' => 'full', 'status' => 'posted', 'document_date' => '2020-01-01', 'document_number' => 'FORGED'] as $field => $value) {
            $this->postJson(route('inventory.updated'), ['id' => $id, $field => $value])->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->postJson(route('inventory.counts.save', $id), ['items' => []])->assertUnprocessable();
        $this->postJson(route('inventory.materials.add', $id), ['material_ids' => []])->assertUnprocessable();
        $this->assertSame('draft', $this->header($id)->status);
        $this->assertStockUnchanged($before);
        $this->deleteJson(route('inventory.destroy', $id))->assertOk();
        $this->assertFalse(DB::table($this->clinicTable('inventories'))->where('id', $id)->exists());
        $this->assertStockUnchanged($before);
    }

    public function test_inventory_pages_and_posted_view(): void
    {
        config(['inertia.testing.ensure_pages_exist' => false]);
        $payload = $this->context();
        $this->get(route('inventory.create'))->assertOk()->assertInertia(fn ($page) => $page
            ->component('Inventory/Create')->where('formData.status', 'draft')->where('formData.id', null));
        $id = $this->createDraft($payload, 'full');
        $this->get(route('inventory.edit', $id))->assertOk()->assertInertia(fn ($page) => $page
            ->component('Inventory/Edit')->where('formData.id', $id)->where('formData.status', 'draft'));
        $this->get(route('inventory.view', $id))->assertOk()->assertInertia(fn ($page) => $page
            ->component('Inventory/View')->where('formData.id', $id));
        $this->postJson(route('inventory.confirm-empty', $id))->assertOk();
        $this->postJson(route('inventory.post', $id))->assertOk();
        $this->get(route('inventory.view', $id))->assertOk()->assertInertia(fn ($page) => $page
            ->component('Inventory/View')->where('formData.status', 'posted'));
        $this->getJson(route('inventory.edit', $id))->assertStatus(409);
    }

    public function test_list_filters_and_pagination(): void
    {
        config(['inertia.testing.ensure_pages_exist' => false]);
        $payload = $this->context();
        $first = $this->createDraft($payload);
        $second = $this->createDraft($payload);
        $posted = $this->createDraft($payload, 'full');
        $this->postJson(route('inventory.confirm-empty', $posted))->assertOk();
        $this->postJson(route('inventory.post', $posted))->assertOk();
        $filters = ['store_id' => $payload['store_id'], 'status' => 'draft', 'limit' => 1];
        $this->get(route('inventory.index', $filters))->assertOk()->assertInertia(fn ($page) => $page
            ->component('Inventory/List')->where('total', 2)->has('listData', 1)->where('listData.0.id', $second));
        $this->get(route('inventory.index', $filters + ['offset' => 1]))->assertOk()->assertInertia(fn ($page) => $page
            ->where('total', 2)->has('listData', 1)->where('listData.0.id', $first));
        $this->get(route('inventory.index', ['store_id' => $payload['store_id'], 'status' => 'posted']))
            ->assertOk()->assertInertia(fn ($page) => $page->where('total', 1)->where('listData.0.id', $posted));
        $this->getJson(route('inventory.index', ['limit' => 101]))->assertUnprocessable();
    }

    public function test_other_filial_cannot_access_document(): void
    {
        $payload = $this->context();
        $id = $this->createDraft($payload);
        $before = $this->stockSnapshot();
        $header = (array) $this->header($id);
        $this->withSession(['filial_id' => $this->filialId + 1000000]);
        $this->getJson(route('inventory.edit', $id))->assertForbidden();

        $this->getJson(route('inventory.view', $id))->assertForbidden();

        foreach ($this->mutations($id, (int) $payload['rows'][0]['product_id'], 1) as [$verb, $name, $params, $data]) {
            $this->json($verb, route($name, $params), $data)
                ->assertForbidden();
        }
        $this->assertSame($header, (array) $this->header($id));
        $this->assertStockUnchanged($before);
    }

    public function test_view_permission_does_not_allow_edit_or_post(): void
    {
        config(['inertia.testing.ensure_pages_exist' => false]);
        $payload = $this->context(['inventory-create', 'inventory-view']);
        $id = $this->createDraft($payload);
        $this->get(route('inventory.view', $id))->assertOk();
        $this->get(route('inventory.index'))->assertOk();
        $this->getJson(route('inventory.edit', $id))->assertForbidden();
        $this->postJson(route('inventory.post', $id))->assertForbidden();
        $this->deleteJson(route('inventory.destroy', $id))->assertForbidden();
    }

    public function test_edit_permission_does_not_allow_view_or_post(): void
    {
        config(['inertia.testing.ensure_pages_exist' => false]);
        $payload = $this->context(['inventory-create', 'inventory-edit']);
        $id = $this->createDraft($payload, 'full');
        $this->get(route('inventory.edit', $id))->assertOk();
        $this->postJson(route('inventory.confirm-empty', $id))->assertOk();
        $this->getJson(route('inventory.view', $id))->assertForbidden();
        $this->getJson(route('inventory.index'))->assertForbidden();
        $this->postJson(route('inventory.post', $id))->assertForbidden();
        $before = $this->stockSnapshot();
        $this->deleteJson(route('inventory.destroy', $id))->assertOk();
        $this->assertFalse(DB::table($this->clinicTable('inventories'))->where('id', $id)->exists());
        $this->assertStockUnchanged($before);
    }

    public function test_post_permission_does_not_allow_edit_or_view(): void
    {
        $payload = $this->context(['inventory-create', 'inventory-post']);
        $payload['status'] = 'posted';
        $this->saveInvoice($payload);
        // Prepare a counted document through the service, not through an unauthorized HTTP edit.
        $id = $this->createDraft($payload, 'full');
        $item = DB::table($this->clinicTable('inventory_items'))->where('inventory_id', $id)->sole();
        $original = DB::selectOne('SHOW search_path')->search_path;
        try {
            DB::statement('SET search_path TO clinic_' . (int) $this->clinicId . ', public, core');
            app(\App\Services\Inventory\InventoryDraftService::class)->saveCounts(
                $this->clinicId, $this->filialId, $id,
                [['id' => (int) $item->id, 'actual_fact_qty' => (string) $item->accounting_fact_qty]]
            );
        } finally {
            DB::select("SELECT set_config('search_path', ?, false)", [$original]);
        }
        $this->getJson(route('inventory.edit', $id))->assertForbidden();
        $this->getJson(route('inventory.view', $id))->assertForbidden();
        $this->postJson(route('inventory.updated'), ['id' => $id, 'comment' => 'forbidden'])->assertForbidden();
        $this->postJson(route('inventory.post', $id))->assertOk();
        $this->assertSame('posted', $this->header($id)->status);
    }

    public function test_stale_snapshot_rejected_through_http(): void
    {
        $payload = $this->context();
        $id = $this->createDraft($payload, 'full');
        $this->postJson(route('inventory.confirm-empty', $id))->assertOk();
        $payload['status'] = 'posted';
        $this->saveInvoice($payload);
        $before = $this->stockSnapshot();
        $header = (array) $this->header($id);
        $this->postJson(route('inventory.post', $id))->assertUnprocessable()->assertJsonValidationErrors('snapshot');
        $this->assertSame($header, (array) $this->header($id));
        $this->assertStockUnchanged($before);
    }

    public function test_foreign_filial_document_is_not_accessible(): void
    {
        $payload = $this->context();
        $id = $this->createDraft($payload);

        $foreignFilialId = (int) DB::table(
            $this->clinicTable('clinic_filials')
        )->insertGetId([
            'name' => 'Foreign Filial ' . \Illuminate\Support\Str::uuid(),
            'clinic_id' => $this->clinicId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $foreignStoreId = (int) DB::table(
            $this->clinicTable('stores')
        )->insertGetId([
            'name' => 'Foreign Store ' . \Illuminate\Support\Str::uuid(),
            'clinic_id' => $this->clinicId,
            'filial_id' => $foreignFilialId,
            'user_id' => $this->clinicUser->id,
            'is_main' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table($this->clinicTable('inventories'))
            ->where('id', $id)
            ->update([
                'filial_id' => $foreignFilialId,
                'store_id' => $foreignStoreId,
            ]);

        $this->assertSame(
            $this->filialId,
            (int) session('filial_id')
        );

        $this->get(route('inventory.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('total', 0)
                ->has('listData', 0)
            );

        $before = $this->stockSnapshot();
        $header = (array) $this->header($id);

        $this->getJson(route('inventory.edit', $id))
            ->assertNotFound();

        $this->getJson(route('inventory.view', $id))
            ->assertNotFound();

        foreach (
            $this->mutations(
                $id,
                (int) $payload['rows'][0]['product_id'],
                1
            ) as [$verb, $name, $params, $data]
        ) {
            $this->json(
                $verb,
                route($name, $params),
                $data
            )->assertNotFound();
        }

        $this->assertSame(
            $header,
            (array) $this->header($id)
        );

        $this->assertStockUnchanged($before);
    }
}
