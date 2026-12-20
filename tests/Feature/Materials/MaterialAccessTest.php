<?php

namespace Tests\Feature\Materials;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MaterialAccessTest extends TestCase
{
    private int $initialLevel;

    protected function setUp(): void
    {
        parent::setUp();
        $this->initialLevel = DB::transactionLevel();
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->initialLevel)) {
                while (DB::transactionLevel() > $this->initialLevel) {
                    DB::rollBack();
                }
            }
        } finally {
            parent::tearDown();
        }
    }

    private function authenticateEditor(): void
    {
        $id = DB::table('clinic_1.clinic_filial_user as f')
            ->join('core.clinic_user as c', function ($join) {
                $join->on('c.user_id', '=', 'f.user_id')->on('c.clinic_id', '=', 'f.clinic_id');
            })
            ->join('clinic_1.role_has_permissions as rp', 'rp.role_id', '=', 'f.role_id')
            ->join('clinic_1.permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('f.clinic_id', 1)->where('f.filial_id', 1)
            ->where('p.name', 'store-edit')->orderBy('f.user_id')->value('f.user_id');
        $this->assertNotNull($id, 'No store-edit fixture in clinic 1, filial 1.');
        $user = User::findOrFail($id);
        $this->actingAs($user)->withSession(['clinic_id' => 1, 'filial_id' => 1]);
    }

    private function payload(array $overrides = []): array
    {
        $category = DB::table('clinic_1.material_categories')->orderBy('id')->value('id');
        $unit = DB::table('clinic_1.units')->orderBy('id')->value('id');
        $this->assertNotNull($category);
        $this->assertNotNull($unit);
        return array_replace([
            'name' => 'Test material '.Str::uuid(),
            'producer' => 'Test producer '.Str::uuid(),
            'articul' => 'TEST-'.Str::uuid(),
            'category_id' => $category,
            'unit_id' => $unit,
            'weightunit_id' => $unit,
            'weight' => 5,
            'price' => 100,
            'retail_price' => 125,
            'percent' => 25,
            'price_per_unit' => 25,
            'is_instrument' => false,
            'is_kit' => false,
            'kit_items' => [],
        ], $overrides);
    }

    private function revokeStorePermissions(): void
    {
        $role = DB::table('clinic_1.clinic_filial_user')->where('clinic_id', 1)
            ->where('filial_id', 1)->where('user_id', auth()->id())->value('role_id');
        $this->assertNotNull($role);
        DB::table('clinic_1.role_has_permissions')->where('role_id', $role)
            ->whereIn('permission_id', DB::table('clinic_1.permissions')
                ->whereIn('name', ['store-view', 'store-create', 'store-edit'])->select('id'))->delete();
    }

    private function snapshot(): array
    {
        $result = [];
        foreach (['materials', 'producers', 'material_categories', 'units', 'material_kit_items', 'audit_logs', 'store_batches', 'store_balances', 'store_movements', 'act_service_financials', 'act_material_financials'] as $table) {
            $result[$table] = (array) DB::selectOne("SELECT count(*) AS n, md5(COALESCE(string_agg(row_to_json(t)::text, ',' ORDER BY row_to_json(t)::text), '')) AS checksum FROM clinic_1.{$table} t");
        }
        return $result;
    }

    public function test_guest_cannot_access_material_routes(): void
    {
        $id = DB::table('clinic_1.materials')->value('id');
        foreach (['material.index', 'material.create'] as $name) {
            $this->getJson(route($name))->assertUnauthorized();
        }
        $this->getJson(route('material.edit', ['id' => $id]))->assertUnauthorized();
        foreach (['material.update', 'material.findMaterial', 'material.findMaterialCalc'] as $name) {
            $this->postJson(route($name), [])->assertUnauthorized();
        }
    }

    public function test_user_without_store_permissions_cannot_open_catalog_or_forms(): void
    {
        $this->authenticateEditor();
        $this->revokeStorePermissions();
        $id = DB::table('clinic_1.materials')->value('id');
        $this->get(route('material.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Currency/List')->where('error', 'Insufficient permissions')->missing('listData'));
        $this->get(route('material.create'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Store/Edit')->where('error', 'Insufficient permissions')->missing('formData'));
        $this->get(route('material.edit', ['id' => $id]))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Unit/List')->where('error', 'Insufficient permissions')->missing('formData'));
    }

    public function test_user_without_edit_permission_cannot_save(): void
    {
        $this->authenticateEditor();
        $this->revokeStorePermissions();
        $before = $this->snapshot();
        $this->postJson(route('material.update'), $this->payload())->assertForbidden();
        $this->assertSame($before, $this->snapshot());
    }

    public function test_save_rejects_unassigned_filial(): void
    {
        $this->authenticateEditor();
        $before = $this->snapshot();
        $this->withSession(['filial_id' => 2147483647])->postJson(route('material.update'), $this->payload())->assertForbidden();
        $this->assertSame($before, $this->snapshot());
    }

    public function test_save_rejects_missing_clinic_membership(): void
    {
        $this->authenticateEditor();
        DB::table('core.clinic_user')->where('clinic_id', 1)->where('user_id', auth()->id())->delete();
        $before = $this->snapshot();
        $this->postJson(route('material.update'), $this->payload())->assertForbidden();
        $this->assertSame($before, $this->snapshot());
    }

    public function test_save_rejects_nonexistent_clinic(): void
    {
        $this->authenticateEditor();
        $before = $this->snapshot();
        $this->withSession(['clinic_id' => 2147483647])->postJson(route('material.update'), $this->payload())->assertForbidden();
        $this->assertSame($before, $this->snapshot());
    }

    public function test_material_lookup_rejects_unassigned_filial(): void
    {
        $this->authenticateEditor();
        $this->withSession(['filial_id' => 2147483647])->postJson(route('material.findMaterial'), ['searchName' => 'test'])->assertForbidden();
    }

    public function test_calculation_lookup_rejects_unassigned_filial(): void
    {
        $this->authenticateEditor();
        $this->withSession(['filial_id' => 2147483647])->postJson(route('material.findMaterialCalc'), ['searchName' => 'test'])->assertForbidden();
    }

    public function test_material_lookup_rejects_missing_clinic_membership(): void
    {
        $this->authenticateEditor();
        DB::table('core.clinic_user')->where('clinic_id', 1)->where('user_id', auth()->id())->delete();
        $this->postJson(route('material.findMaterial'), ['searchName' => 'test'])->assertForbidden();
    }

    public function test_calculation_lookup_rejects_missing_clinic_membership(): void
    {
        $this->authenticateEditor();
        DB::table('core.clinic_user')->where('clinic_id', 1)->where('user_id', auth()->id())->delete();
        $this->postJson(route('material.findMaterialCalc'), ['searchName' => 'test'])->assertForbidden();
    }
}
