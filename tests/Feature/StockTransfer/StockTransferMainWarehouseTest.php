<?php

declare(strict_types=1);

namespace Tests\Feature\StockTransfer;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\StoreReportTestCase;

class StockTransferMainWarehouseTest extends StoreReportTestCase
{
    private const PERMISSIONS = [
        'stock-transfer-view',
        'stock-transfer-create',
        'stock-transfer-edit',
        'stock-transfer-delete',
        'stock-transfer-post',
    ];

    private function fixture(bool $owner): array
    {
        $this->withoutVite();
        $this->createReportContext(self::PERMISSIONS);

        $invoice = $this->createPostedInvoice();
        $schema = $this->clinicSchema();
        DB::statement("SET LOCAL search_path TO {$schema}, public, core");

        $originalOwner = DB::table('core.clinics')
            ->where('id', $this->clinicId)
            ->value('user_id');

        if ($owner) {
            DB::table('core.clinics')
                ->where('id', $this->clinicId)
                ->update(['user_id' => $this->clinicUser->id]);
        }

        $main = $this->createStore(null, true);
        $branch = (int) $invoice['store_id'];
        $material = (int) $invoice['rows'][0]['product_id'];

        return [$branch, $main, $material, $originalOwner];
    }

    private function createStore(?int $filialId, bool $main = false): int
    {
        return (int) DB::table($this->clinicTable('stores'))->insertGetId([
            'name' => 'Transfer Test ' . Str::uuid(),
            'clinic_id' => $this->clinicId,
            'filial_id' => $filialId,
            'user_id' => $this->clinicUser->id,
            'is_main' => $main,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function url(string $name, array $parameters = []): string
    {
        return route('stock-transfer.' . $name, $parameters);
    }

    private function createDraft(int $from, int $to): int
    {
        return (int) $this->postJson($this->url('update'), [
            'store_from_id' => $from,
            'store_to_id' => $to,
        ])->assertCreated()->json('id');
    }

    private function saveItems(
        int $id,
        int $from,
        int $to,
        int $material,
        string $quantity
    ): void {
        $this->postJson($this->url('update'), [
            'id' => $id,
            'store_from_id' => $from,
            'store_to_id' => $to,
            'items' => [[
                'material_id' => $material,
                'fact_qty' => $quantity,
            ]],
        ])->assertOk();
    }

    private function postDraft(int $id): void
    {
        $this->postJson($this->url('preview', ['id' => $id]))
            ->assertOk()
            ->assertJsonPath('can_post', true);

        $this->postJson($this->url('post', ['id' => $id]))
            ->assertOk();
    }

    private function assertBalance(
        int $storeId,
        int $material,
        string $quantity,
        string $cost
    ): void {
        $query = DB::table($this->clinicTable('store_batches'))
            ->where('store_id', $storeId)
            ->where('material_id', $material);

        $this->assertSame(0, bccomp($quantity, (string) (clone $query)->sum('fact_qty_left'), 4));
        $this->assertSame(0, bccomp($cost, (string) (clone $query)->sum('cost_left'), 2));
    }

    public function test_owner_can_move_stock_to_main_and_back(): void
    {
        [$branch, $main, $material] = $this->fixture(true);

        $this->get($this->url('create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('StockTransfer/Create', false)
                ->where('storeFromData', fn ($stores) => collect($stores)->contains(
                    fn ($store) => (int) data_get($store, 'id') === $main
                        && data_get($store, 'filial_id') === null
                ))
                ->where('storeToData', fn ($stores) => collect($stores)->contains(
                    fn ($store) => (int) data_get($store, 'id') === $main
                ))
                ->etc());

        $out = $this->createDraft($branch, $main);
        $this->saveItems($out, $branch, $main, $material, '5');
        $this->postDraft($out);
        $this->assertBalance($branch, $material, '15', '150');
        $this->assertBalance($main, $material, '5', '50');

        $back = $this->createDraft($main, $branch);
        $name = DB::table($this->clinicTable('materials'))
            ->where('id', $material)
            ->value('name');

        $this->get($this->url('edit', ['id' => $back]))->assertOk();

        $this->postJson($this->url('materials.search', ['id' => $back]), [
            'searchName' => $name,
        ])->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $material);

        $this->getJson($this->url('batches', [
            'id' => $back, 'material_id' => $material,
        ]))->assertOk()->assertJsonCount(1, 'items');

        $this->saveItems($back, $main, $branch, $material, '2');
        $this->postDraft($back);

        $this->assertBalance($branch, $material, '17', '170');
        $this->assertBalance($main, $material, '3', '30');

        foreach ([$out, $back] as $id) {
            $this->assertDatabaseHas($this->clinicTable('stock_transfers'), [
                'id' => $id,
                'filial_id' => $this->filialId,
                'status' => 'posted',
            ]);

            $this->get($this->url('view', ['id' => $id]))->assertOk();
        }

        $this->get($this->url('index', ['store_from_id' => $main]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('StockTransfer/List', false)
                ->where('total', 1)
                ->where('listData.0.id', $back)
                ->etc());

        $this->get($this->url('index', ['store_to_id' => $main]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('total', 1)
                ->where('listData.0.id', $out)
                ->etc());
    }

    public function test_employee_cannot_use_or_see_main_warehouse_documents(): void
    {
        [$branch, $main, $material, $originalOwner] = $this->fixture(true);
        $out = $this->createDraft($branch, $main);
        $back = $this->createDraft($main, $branch);

        // Залишаємо всі складські права, але забираємо статус власника.
        DB::table('core.clinics')->where('id', $this->clinicId)
            ->update(['user_id' => $originalOwner]);

        $this->get($this->url('create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('storeFromData', fn ($stores) => !collect($stores)->contains(
                    fn ($store) => (int) data_get($store, 'id') === $main
                ))
                ->where('storeToData', fn ($stores) => !collect($stores)->contains(
                    fn ($store) => (int) data_get($store, 'id') === $main
                ))
                ->etc());

        foreach ([[$branch, $main], [$main, $branch]] as [$from, $to]) {
            $this->postJson($this->url('update'), [
                'store_from_id' => $from,
                'store_to_id' => $to,
            ])->assertForbidden();
        }

        foreach ([$out, $back] as $id) {
            $params = ['id' => $id];
            $this->get($this->url('view', $params))->assertForbidden();
            $this->get($this->url('edit', $params))->assertForbidden();
            $this->postJson($this->url('preview', $params))->assertForbidden();
            $this->postJson($this->url('post', $params))->assertForbidden();
            $this->postJson($this->url('materials.search', $params), [
                'searchName' => 'Test',
            ])->assertForbidden();
            $this->getJson($this->url('batches', [
                ...$params, 'material_id' => $material,
            ]))->assertForbidden();
            $this->deleteJson($this->url('destroy', $params))->assertForbidden();
        }

        $this->get($this->url('index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('total', 0)
                ->etc());
        $this->assertBalance($branch, $material, '20', '200');
    }

    public function test_owner_cannot_send_from_main_to_another_filial_in_current_context(): void
    {
        [, $main] = $this->fixture(true);

        $otherFilial = (int) DB::table($this->clinicTable('clinic_filials'))
            ->insertGetId([
                'name' => 'Second Filial ' . Str::uuid(),
                'clinic_id' => $this->clinicId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

        DB::table($this->clinicTable('clinic_filial_user'))->insert([
            'clinic_id' => $this->clinicId,
            'filial_id' => $otherFilial,
            'user_id' => $this->clinicUser->id,
            'role_id' => $this->roleId,
            'in_scheduler' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $otherStore = $this->createStore($otherFilial);

        $this->postJson($this->url('update'), [
            'store_from_id' => $main,
            'store_to_id' => $otherStore,
        ])->assertUnprocessable()->assertJsonValidationErrors('store_to_id');

        $malformed = $this->createStore(null, false);
        $this->postJson($this->url('update'), [
            'store_from_id' => $main,
            'store_to_id' => $malformed,
        ])->assertUnprocessable()->assertJsonValidationErrors('store_to_id');
    }
}
