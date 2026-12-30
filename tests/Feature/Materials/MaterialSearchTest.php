<?php

namespace Tests\Feature\Materials;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MaterialSearchTest extends TestCase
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

    private function authenticateViewer(): void
    {
        $id = DB::table('clinic_1.clinic_filial_user as f')
            ->join('core.clinic_user as c', function ($join) {
                $join->on('c.user_id', '=', 'f.user_id')->on('c.clinic_id', '=', 'f.clinic_id');
            })
            ->join('clinic_1.role_has_permissions as rp', 'rp.role_id', '=', 'f.role_id')
            ->join('clinic_1.permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('f.clinic_id', 1)->where('f.filial_id', 1)
            ->where('p.name', 'store-view')->orderBy('f.user_id')->value('f.user_id');
        $this->assertNotNull($id, 'No store-view fixture in clinic 1, filial 1.');
        $user = User::findOrFail($id);
        $this->actingAs($user)->withSession(['clinic_id' => 1, 'filial_id' => 1]);
    }

    private function fixture(array $overrides = []): object
    {
        $unit = DB::table('clinic_1.units')->orderBy('id')->value('id');
        $category = DB::table('clinic_1.material_categories')->orderBy('id')->value('id');
        $producer = DB::table('clinic_1.producers')->orderBy('id')->value('id');
        $id = DB::table('clinic_1.materials')->insertGetId(array_replace([
            'name' => 'Search '.Str::uuid(), 'articul' => 'ART-'.Str::uuid(),
            'category_id' => $category, 'producer_id' => $producer,
            'unit_id' => $unit, 'weightunit_id' => $unit, 'weight' => 5,
            'price' => 100, 'retail_price' => 125, 'percent' => 25,
            'is_kit' => false, 'is_instrument' => false, 'is_retail' => false, 'expected_uses' => null,
        ], $overrides));
        return DB::table('clinic_1.materials')->where('id', $id)->first();
    }

    private function listing(array $filters): array
    {
        $response = $this->get(route('material.index', $filters))->assertOk();
        $response->assertInertia(fn (Assert $page) => $page->component('Material/List')->has('listData.data'));
        return $response->viewData('page')['props']['listData'];
    }

    private function lookup(string $route, string $search): array
    {
        return $this->postJson(route($route), ['searchName' => $search])
            ->assertOk()->assertJsonStructure(['items'])->json('items');
    }

    private function ids(array $rows): array
    {
        return array_map('intval', array_column($rows, 'id'));
    }

    public function test_list_searches_name_case_insensitively(): void
    {
        $this->authenticateViewer();
        $m = $this->fixture();
        $this->assertSame([(int) $m->id], $this->ids($this->listing(['search' => ' '.strtoupper($m->name).' '])['data']));
    }

    public function test_list_searches_article_case_insensitively(): void
    {
        $this->authenticateViewer();
        $m = $this->fixture();
        $this->assertSame([(int) $m->id], $this->ids($this->listing(['search' => strtolower($m->articul)])['data']));
    }

    public function test_combined_category_and_producer_filters(): void
    {
        $this->authenticateViewer();
        $tag = (string) Str::uuid();
        $a = $this->fixture(['name' => $tag.' A']);
        $otherCategory = DB::table('clinic_1.material_categories')->where('id', '<>', $a->category_id)->value('id');
        $otherProducer = DB::table('clinic_1.producers')->where('id', '<>', $a->producer_id)->value('id');
        $this->assertNotNull($otherCategory);
        $this->assertNotNull($otherProducer);
        $this->fixture(['name' => $tag.' B', 'category_id' => $otherCategory]);
        $this->fixture(['name' => $tag.' C', 'producer_id' => $otherProducer]);
        $this->assertSame([(int) $a->id], $this->ids($this->listing(['search' => $tag, 'category_id' => $a->category_id, 'supplier_id' => $a->producer_id])['data']));
    }

    public function test_type_filters(): void
    {
        $this->authenticateViewer();

        $tag = (string) Str::uuid();

        $a = $this->fixture([
            'name' => $tag.' A',
        ]);

        $b = $this->fixture([
            'name' => $tag.' B',
            'is_instrument' => true,
            'expected_uses' => 50,
        ]);

        $c = $this->fixture([
            'name' => $tag.' C',
            'is_kit' => true,
            'weight' => null,
            'weightunit_id' => null,
        ]);

        $d = $this->fixture([
            'name' => $tag.' D',
            'is_retail' => true,
            'weight' => 1,
        ]);

        foreach ([
                     'material' => $a,
                     'instrument' => $b,
                     'kit' => $c,
                     'retail' => $d,
                 ] as $type => $m) {
            $this->assertSame(
                [(int) $m->id],
                $this->ids($this->listing([
                    'search' => $tag,
                    'type' => $type,
                ])['data'])
            );
        }

        $expected = [
            (int) $a->id,
            (int) $b->id,
            (int) $c->id,
            (int) $d->id,
        ];

        foreach (['all', 'invalid'] as $type) {
            $this->assertSame(
                $expected,
                $this->ids($this->listing([
                    'search' => $tag,
                    'type' => $type,
                ])['data'])
            );
        }
    }

    public function test_calculation_excludes_retail_products(): void
    {
        $this->authenticateViewer();

        $tag = (string) Str::uuid();

        $material = $this->fixture([
            'name' => $tag.' A',
        ]);

        $retail = $this->fixture([
            'name' => $tag.' B',
            'is_retail' => true,
            'weight' => 1,
        ]);

        $this->assertSame(
            [(int) $material->id],
            $this->ids(
                $this->lookup('material.findMaterialCalc', $tag)
            )
        );

        $this->assertSame(
            [],
            $this->lookup(
                'material.findMaterialCalc',
                $retail->articul
            )
        );
    }

    public function test_incoming_lookup_includes_retail_products(): void
    {
        $this->authenticateViewer();

        $retail = $this->fixture([
            'is_retail' => true,
            'weight' => 1,
        ]);

        foreach ([
                     strtoupper($retail->name),
                     strtolower($retail->articul),
                 ] as $search) {
            $rows = $this->lookup(
                'material.findMaterial',
                $search
            );

            $this->assertSame(
                [(int) $retail->id],
                $this->ids($rows)
            );
        }
    }

    public function test_retail_combined_filters(): void
    {
        $this->authenticateViewer();

        $tag = (string) Str::uuid();

        $retail = $this->fixture([
            'name' => $tag.' A',
            'is_retail' => true,
            'weight' => 1,
        ]);

        $this->fixture([
            'name' => $tag.' B',
            'category_id' => $retail->category_id,
            'producer_id' => $retail->producer_id,
        ]);

        $otherCategory = DB::table('clinic_1.material_categories')
            ->where('id', '<>', $retail->category_id)
            ->value('id');

        $otherProducer = DB::table('clinic_1.producers')
            ->where('id', '<>', $retail->producer_id)
            ->value('id');

        $this->assertNotNull($otherCategory);
        $this->assertNotNull($otherProducer);

        $this->fixture([
            'name' => $tag.' C',
            'is_retail' => true,
            'category_id' => $otherCategory,
            'weight' => 1,
        ]);

        $this->fixture([
            'name' => $tag.' D',
            'is_retail' => true,
            'producer_id' => $otherProducer,
            'weight' => 1,
        ]);

        $this->assertSame(
            [(int) $retail->id],
            $this->ids($this->listing([
                'search' => $tag,
                'type' => 'retail',
                'category_id' => $retail->category_id,
                'supplier_id' => $retail->producer_id,
            ])['data'])
        );
    }

    public function test_components_hidden_in_default_list_but_searchable(): void
    {
        $this->authenticateViewer();
        $producer = DB::table('clinic_1.producers')->insertGetId(['name' => 'Search '.Str::uuid(), 'percent' => 0]);
        $child = $this->fixture(['producer_id' => $producer]);
        $kit = $this->fixture(['producer_id' => $producer, 'is_kit' => true, 'weight' => null, 'weightunit_id' => null]);
        DB::table('clinic_1.material_kit_items')->insert(['kit_id' => $kit->id, 'material_id' => $child->id, 'quantity' => 2]);
        $rows = $this->listing(['supplier_id' => $producer])['data'];
        $this->assertSame([(int) $kit->id], $this->ids($rows));
//        $this->assertSame((int) $child->id, (int) $rows[0]['kit_items'][0]['id']);
//        $this->assertEquals(2, $rows[0]['kit_items'][0]['quantity']);
        $kitRow = (array) $rows[0];
        $kitItem = (array) $kitRow['kit_items'][0];

        $this->assertSame((int) $child->id, (int) $kitItem['id']);
        $this->assertEquals(2, $kitItem['quantity']);

        $this->assertSame([(int) $child->id], $this->ids($this->listing(['search' => $child->articul])['data']));
        $found = $this->lookup('material.findMaterial', strtoupper($kit->articul));
        $this->assertSame([(int) $kit->id], $this->ids($found));
        $this->assertSame((int) $child->id, (int) $found[0]['kit_items'][0]['material_id']);
    }

    public function test_pagination_and_calculation_limit(): void
    {
        $this->authenticateViewer();
        $tag = (string) Str::uuid();
        $expected = [];
        for ($i = 52; $i >= 0; $i--) {
            $expected[$i] = (int) $this->fixture(['name' => $tag.sprintf(' %03d', $i)])->id;
        }
        ksort($expected);
        $expected = array_values($expected);
        $first = $this->listing(['search' => $tag, 'page' => 1]);
        $second = $this->listing(['search' => $tag, 'page' => 2]);
        $this->assertEquals(53, $first['total']);
        $this->assertEquals(50, $first['per_page']);
        $this->assertSame(array_slice($expected, 0, 50), $this->ids($first['data']));
        $this->assertSame(array_slice($expected, 50), $this->ids($second['data']));
        $this->assertSame(array_slice($expected, 0, 50), $this->ids($this->lookup('material.findMaterialCalc', $tag)));
    }

    public function test_calculation_prices_and_kit_exclusion(): void
    {
        $this->authenticateViewer();
        $tag = (string) Str::uuid();
        $a = $this->fixture(['name' => $tag.' A', 'percent' => 17]);
        $b = $this->fixture(['name' => $tag.' B', 'is_instrument' => true, 'expected_uses' => 50, 'weight' => 2, 'price' => 150, 'percent' => null]);
        $this->fixture(['name' => $tag.' C', 'is_kit' => true, 'weight' => null, 'weightunit_id' => null]);
        $rows = $this->lookup('material.findMaterialCalc', strtoupper($tag));
        $this->assertSame([(int) $a->id, (int) $b->id], $this->ids($rows));
        $this->assertEquals(20, $rows[0]['price']);
        $this->assertEquals(1.5, $rows[1]['price']);
        $this->assertEquals(17, $rows[0]['category_percent']);
        $percent = DB::table('clinic_1.material_categories')->where('id', $b->category_id)->value('percent');
        $this->assertEquals($percent ?? 0, $rows[1]['category_percent']);
        $this->assertEquals($b->weightunit_id, $rows[1]['unit_id']);
        $this->assertSame([(int) $a->id], $this->ids($this->lookup('material.findMaterialCalc', strtolower($a->articul))));
    }

    public function test_calculation_rejects_short_search(): void
    {
        $this->authenticateViewer();
        foreach (['', 'a', ' ab '] as $term) {
            $this->assertSame([], $this->lookup('material.findMaterialCalc', $term));
        }
    }
}
