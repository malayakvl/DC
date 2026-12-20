<?php

namespace Tests\Feature\Materials;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MaterialKitTest extends TestCase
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

    private function snapshot(): array
    {
        $result = [];
        foreach (['materials', 'producers', 'material_categories', 'units', 'material_kit_items', 'audit_logs', 'store_batches', 'store_balances', 'store_movements', 'act_service_financials', 'act_material_financials'] as $table) {
            $result[$table] = (array) DB::selectOne("SELECT count(*) AS n, md5(COALESCE(string_agg(row_to_json(t)::text, ',' ORDER BY row_to_json(t)::text), '')) AS checksum FROM clinic_1.{$table} t");
        }
        return $result;
    }

    private function kitComponent(int $unit, array $overrides = []): array
    {
        return array_replace(['name' => 'Component '.Str::uuid(), 'articul' => 'KIT-'.Str::uuid(), 'is_instrument' => false, 'unit_id' => $unit, 'quantity' => 1], $overrides);
    }

    private function kit(): array
    {
        $p = $this->payload(['is_kit' => true, 'weight' => null, 'weightunit_id' => null, 'price' => 300, 'retail_price' => 375]);
        $p['kit_items'] = [$this->kitComponent($p['unit_id']), $this->kitComponent($p['unit_id'], ['quantity' => 2])];
        return $p;
    }

    private function save(array $p): int
    {
        $this->post(route('material.update'), $p)->assertSessionHasNoErrors()->assertRedirect(route('material.index'));
        $id = DB::table('clinic_1.materials')->where('name', $p['name'])->value('id');
        $this->assertNotNull($id);
        return (int) $id;
    }

    private function children(int $id)
    {
        return DB::table('clinic_1.material_kit_items as k')->join('clinic_1.materials as m', 'm.id', '=', 'k.material_id')->where('k.kit_id', $id)->orderBy('k.id')->get(['m.*', 'k.quantity']);
    }

    private function stock(): array
    {
        return array_intersect_key($this->snapshot(), array_flip(['store_batches','store_balances','store_movements','act_service_financials','act_material_financials']));
    }

    public function test_creates_kit_and_allocates_component_prices(): void
    {
        $this->authenticateEditor();
        $p = $this->kit();
        $before = $this->stock();
        $id = $this->save($p);
        $this->assertDatabaseHas('clinic_1.materials', ['id' => $id, 'is_kit' => true, 'weight' => null, 'weightunit_id' => null, 'price_per_unit' => 0]);
        $children = $this->children($id);
        $this->assertCount(2, $children);
        foreach ($children as $child) {
            $this->assertEquals(100, $child->price);
            $this->assertEquals(1, $child->weight);
        }
        $this->assertEquals(300, $children->sum(fn ($c) => $c->price * $c->quantity));
        $this->assertSame($before, $this->stock());
    }

    public function test_updates_composition_without_duplicate_components(): void
    {
        $this->authenticateEditor();
        $p = $this->kit();
        $id = $this->save($p);
        $children = $this->children($id);
        $p['id'] = $id;
        $p['kit_items'][0]['material_id'] = $children[0]->id;
        $p['kit_items'][0]['quantity'] = 4;
        $p['kit_items'][1] = $this->kitComponent($p['unit_id']);
        $before = $this->stock();
        $this->assertSame($id, $this->save($p));
        $this->assertDatabaseHas('clinic_1.material_kit_items', ['kit_id' => $id, 'material_id' => $children[0]->id, 'quantity' => 4]);
        $this->assertDatabaseMissing('clinic_1.material_kit_items', ['kit_id' => $id, 'material_id' => $children[1]->id]);
        $this->assertDatabaseHas('clinic_1.materials', ['id' => $children[1]->id]);
        $this->assertCount(2, $this->children($id));
        $this->assertSame($before, $this->stock());
    }

    public function test_reuses_existing_component_by_article_and_preserves_price(): void
    {
        $this->authenticateEditor();
        $p = $this->kit();
        $item = $p['kit_items'][0];
        $child = $this->save($this->payload(['producer' => $p['producer'], 'name' => $item['name'], 'articul' => $item['articul'], 'weight' => 1, 'price' => 70, 'retail_price' => 91]));
        $id = $this->save($p);
        $this->assertDatabaseHas('clinic_1.material_kit_items', ['kit_id' => $id, 'material_id' => $child]);
        $this->assertDatabaseHas('clinic_1.materials', ['id' => $child, 'price' => 70, 'retail_price' => 91]);
    }

    public function test_instrument_kit_preserves_resource(): void
    {
        $this->authenticateEditor();
        $p = $this->kit();
        foreach ($p['kit_items'] as &$item) { $item['is_instrument'] = true; $item['expected_uses'] = 50; }
        unset($item);
        $id = $this->save($p);
        $this->assertCount(2, $this->children($id));
        foreach ($this->children($id) as $child) {
            $this->assertTrue((bool) $child->is_instrument);
            $this->assertEquals(50, $child->expected_uses);
            $this->assertEquals(100, $child->price);
        }
    }

    public function test_mixed_kit_does_not_initialize_prices(): void
    {
        $this->authenticateEditor();
        $p = $this->kit();
        $p['kit_items'][0]['is_instrument'] = true;
        $p['kit_items'][0]['expected_uses'] = 50;
        $id = $this->save($p);
        $this->assertCount(2, $this->children($id));
        foreach ($this->children($id) as $child) { $this->assertEquals(0, $child->price); }
    }

    public static function invalidComponents(): array
    {
        return [
            'zero quantity' => [['quantity' => 0], 'quantity'],
            'negative quantity' => [['quantity' => -1], 'quantity'],
            'precision' => [['quantity' => 0.12345], 'quantity'],
            'overflow' => [['quantity' => 100000000], 'quantity'],
            'unknown unit' => [['unit_id' => -1], 'unit_id'],
            'unknown material' => [['material_id' => -1], 'material_id'],
            'missing name' => [['name' => null], 'name'],
            'missing resource' => [['is_instrument' => true], 'expected_uses'],
            'fractional instrument' => [['is_instrument' => true, 'expected_uses' => 50, 'quantity' => 1.5], 'quantity'],
            'ordinary resource' => [['expected_uses' => 50], 'expected_uses'],
        ];
    }

    #[DataProvider('invalidComponents')]
    public function test_rejects_invalid_component(array $overrides, string $field): void
    {
        $this->authenticateEditor();
        $p = $this->kit();
        $p['kit_items'][0] = array_replace($p['kit_items'][0], $overrides);
        $before = $this->snapshot();
        $this->postJson(route('material.update'), $p)->assertUnprocessable()->assertJsonValidationErrors(['kit_items.0.'.$field]);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_duplicate_article_rolls_back_new_kit_and_components(): void
    {
        $this->authenticateEditor();
        $p = $this->kit();
        $p['kit_items'][1] = $p['kit_items'][0];
        $before = $this->snapshot();
        $this->postJson(route('material.update'), $p)->assertUnprocessable()->assertJsonValidationErrors(['kit_items.1.name']);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_rejects_self_reference_and_nested_kit(): void
    {
        $this->authenticateEditor();
        $p = $this->kit();
        $id = $this->save($p);
        $other = $this->kit();
        $otherId = $this->save($other);
        $p['id'] = $id;
        foreach ([$id, $otherId] as $invalidId) {
            $p['kit_items'][0]['material_id'] = $invalidId;
            $before = $this->snapshot();
            $this->postJson(route('material.update'), $p)->assertUnprocessable()->assertJsonValidationErrors(['kit_items.0.material_id']);
            $this->assertSame($before, $this->snapshot());
        }
    }

    public function test_rejects_duplicate_existing_component(): void
    {
        $this->authenticateEditor();
        $p = $this->kit();
        $id = $this->save($p);
        $p['id'] = $id;
        $p['kit_items'][0]['material_id'] = $this->children($id)[0]->id;
        $p['kit_items'][1] = $p['kit_items'][0];
        $before = $this->snapshot();
        $this->postJson(route('material.update'), $p)->assertUnprocessable()->assertJsonValidationErrors(['kit_items.1.material_id']);
        $this->assertSame($before, $this->snapshot());
    }
}
