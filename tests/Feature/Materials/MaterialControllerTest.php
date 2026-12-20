<?php

namespace Tests\Feature\Materials;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MaterialControllerTest extends TestCase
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

    private function saveMaterial(array $payload): object
    {
        $this->post(route('material.update'), $payload)
            ->assertSessionHasNoErrors()->assertRedirect(route('material.index'));
        $query = DB::table('clinic_1.materials')->where('name', $payload['name']);
        $this->assertSame(1, $query->count());
        return $query->first();
    }

    public function test_can_create_material(): void
    {
        $this->authenticateEditor();
        $payload = $this->payload();
        $material = $this->saveMaterial($payload);
        $this->assertSame($payload['articul'], $material->articul);
        $this->assertSame((int) $payload['category_id'], (int) $material->category_id);
        $this->assertSame((int) $payload['unit_id'], (int) $material->unit_id);
        $this->assertSame((int) $payload['weightunit_id'], (int) $material->weightunit_id);
        $this->assertEquals(5, $material->weight);
        $this->assertEquals(100, $material->price);
        $this->assertEquals(125, $material->retail_price);
        $this->assertEquals(25, $material->price_per_unit);
        $this->assertFalse((bool) $material->is_instrument);
        $this->assertFalse((bool) $material->is_kit);
        $this->assertNull($material->expected_uses);
        $this->assertDatabaseHas('clinic_1.producers', ['id' => $material->producer_id, 'name' => $payload['producer']]);
    }

    public function test_can_update_material(): void
    {
        $this->authenticateEditor();
        $payload = $this->payload();
        $material = $this->saveMaterial($payload);
        $count = DB::table('clinic_1.materials')->count();
        $updated = $this->saveMaterial(array_replace($payload, [
            'id' => $material->id, 'name' => $payload['name'].' updated',
            'price' => 200, 'retail_price' => 250, 'price_per_unit' => 50,
        ]));
        $this->assertSame((int) $material->id, (int) $updated->id);
        $this->assertEquals(200, $updated->price);
        $this->assertEquals(250, $updated->retail_price);
        $this->assertEquals(50, $updated->price_per_unit);
        $this->assertSame($count, DB::table('clinic_1.materials')->count());
    }

    public function test_can_open_material_edit(): void
    {
        $this->authenticateEditor();
        $payload = $this->payload();
        $material = $this->saveMaterial($payload);
        $this->get(route('material.edit', ['id' => $material->id]))
            ->assertOk()->assertInertia(fn (Assert $page) => $page
                ->component('Material/Edit')
                ->where('formData.id', $material->id)
                ->where('formData.name', $payload['name'])
                ->where('formData.producer', $payload['producer'])
                ->has('formData.kit_items', 0));
    }

    public function test_reuses_existing_producer(): void
    {
        $this->authenticateEditor();
        $payload = $this->payload();
        $first = $this->saveMaterial($payload);
        $count = DB::table('clinic_1.producers')->count();
        $second = $this->saveMaterial($this->payload(['producer' => strtoupper($payload['producer'])]));
        $this->assertSame((int) $first->producer_id, (int) $second->producer_id);
        $this->assertSame($count, DB::table('clinic_1.producers')->count());
    }

    private function stockSnapshot(): array
    {
        $snapshot = [];
        foreach (['store_batches', 'store_balances', 'store_movements', 'act_service_financials', 'act_material_financials'] as $table) {
            $snapshot[$table] = DB::selectOne("SELECT count(*) AS n, md5(COALESCE(string_agg(row_to_json(t)::text, ',' ORDER BY row_to_json(t)::text), '')) AS checksum FROM clinic_1.{$table} t");
            $snapshot[$table] = (array) $snapshot[$table];
        }
        return $snapshot;
    }

    public function test_material_save_does_not_affect_stock(): void
    {
        $this->authenticateEditor();
        $before = $this->stockSnapshot();
        $payload = $this->payload();
        $material = $this->saveMaterial($payload);
        $this->assertSame($before, $this->stockSnapshot());
        $this->saveMaterial(array_replace($payload, ['id' => $material->id, 'price' => 120]));
        $this->assertSame($before, $this->stockSnapshot());
    }
}
