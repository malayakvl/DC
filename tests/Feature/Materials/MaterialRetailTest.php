<?php

namespace Tests\Feature\Materials;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class MaterialRetailTest extends TestCase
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
                $join->on('c.user_id', '=', 'f.user_id')
                    ->on('c.clinic_id', '=', 'f.clinic_id');
            })
            ->join('clinic_1.role_has_permissions as rp', 'rp.role_id', '=', 'f.role_id')
            ->join('clinic_1.permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('f.clinic_id', 1)
            ->where('f.filial_id', 1)
            ->where('p.name', 'store-edit')
            ->orderBy('f.user_id')
            ->value('f.user_id');

        $this->assertNotNull($id);

        $this->actingAs(User::findOrFail($id))
            ->withSession([
                'clinic_id' => 1,
                'filial_id' => 1,
            ]);
    }

    private function payload(array $overrides = []): array
    {
        $category = DB::table('clinic_1.material_categories')
            ->orderBy('id')->value('id');

        $unit = DB::table('clinic_1.units')
            ->orderBy('id')->value('id');

        $this->assertNotNull($category);
        $this->assertNotNull($unit);

        return array_replace([
            'name' => 'Retail product '.Str::uuid(),
            'producer' => 'Retail producer '.Str::uuid(),
            'articul' => 'RETAIL-'.Str::uuid(),
            'category_id' => $category,
            'unit_id' => $unit,
            'weightunit_id' => $unit,
            'weight' => 1,
            'price' => 100,
            'retail_price' => 125,
            'percent' => 25,
            'price_per_unit' => 125,
            'is_instrument' => false,
            'is_kit' => false,
            'is_retail' => true,
            'expected_uses' => null,
            'kit_items' => [],
        ], $overrides);
    }

    private function save(array $payload): int
    {
        $this->post(route('material.update'), $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('material.index'));

        $id = DB::table('clinic_1.materials')
            ->where('name', $payload['name'])
            ->value('id');

        $this->assertNotNull($id);

        return (int) $id;
    }

    private function snapshot(): array
    {
        $result = [];

        foreach ([
                     'materials',
                     'producers',
                     'material_categories',
                     'units',
                     'material_kit_items',
                     'audit_logs',
                     'store_batches',
                     'store_balances',
                     'store_movements',
                     'act_service_financials',
                     'act_material_financials',
                 ] as $table) {
            $result[$table] = (array) DB::selectOne("
                SELECT
                    count(*) AS n,
                    md5(COALESCE(
                        string_agg(
                            row_to_json(t)::text,
                            ',' ORDER BY row_to_json(t)::text
                        ),
                        ''
                    )) AS checksum
                FROM clinic_1.{$table} t
            ");
        }

        return $result;
    }

    private function stock(): array
    {
        return array_intersect_key(
            $this->snapshot(),
            array_flip([
                'store_batches',
                'store_balances',
                'store_movements',
                'act_service_financials',
                'act_material_financials',
            ])
        );
    }

    private function kitComponent(
        int $unit,
        array $overrides = []
    ): array {
        return array_replace([
            'name' => 'Component '.Str::uuid(),
            'articul' => 'KIT-'.Str::uuid(),
            'is_instrument' => false,
            'unit_id' => $unit,
            'quantity' => 1,
        ], $overrides);
    }

    private function kit(): array
    {
        $payload = $this->payload([
            'is_retail' => false,
            'is_kit' => true,
            'weight' => null,
            'weightunit_id' => null,
            'price' => 300,
            'retail_price' => 375,
        ]);

        $payload['kit_items'] = [
            $this->kitComponent($payload['unit_id']),
            $this->kitComponent($payload['unit_id']),
        ];

        return $payload;
    }

    public function test_creates_retail_product(): void
    {
        $this->authenticateEditor();

        $payload = $this->payload();
        $before = $this->stock();

        $id = $this->save($payload);

        $this->assertDatabaseHas('clinic_1.materials', [
            'id' => $id,
            'is_retail' => true,
            'is_instrument' => false,
            'is_kit' => false,
            'expected_uses' => null,
            'weight' => 1,
            'price' => 100,
            'retail_price' => 125,
        ]);

        $this->assertSame($before, $this->stock());
    }

    public function test_updates_retail_product(): void
    {
        $this->authenticateEditor();

        $payload = $this->payload();
        $id = $this->save($payload);

        $payload['id'] = $id;
        $payload['name'] = 'Updated retail '.Str::uuid();
        $payload['price'] = 200;
        $payload['retail_price'] = 250;
        $payload['price_per_unit'] = 250;

        $before = $this->stock();

        $this->assertSame($id, $this->save($payload));

        $this->assertDatabaseHas('clinic_1.materials', [
            'id' => $id,
            'name' => $payload['name'],
            'is_retail' => true,
            'is_instrument' => false,
            'is_kit' => false,
            'price' => 200,
            'retail_price' => 250,
        ]);

        $this->assertSame($before, $this->stock());
    }

    public function test_legacy_payload_defaults_to_non_retail(): void
    {
        $this->authenticateEditor();

        $payload = $this->payload();

        unset($payload['is_retail']);

        $id = $this->save($payload);

        $this->assertDatabaseHas('clinic_1.materials', [
            'id' => $id,
            'is_retail' => false,
            'is_instrument' => false,
            'is_kit' => false,
        ]);
    }

    public function test_retail_cannot_be_instrument(): void
    {
        $this->authenticateEditor();

        $payload = $this->payload([
            'is_instrument' => true,
            'expected_uses' => 50,
        ]);

        $before = $this->snapshot();

        $this->postJson(route('material.update'), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['is_retail']);

        $this->assertSame($before, $this->snapshot());
    }

    public function test_retail_cannot_be_kit(): void
    {
        $this->authenticateEditor();

        $payload = $this->kit();
        $payload['is_retail'] = true;

        $before = $this->snapshot();

        $this->postJson(route('material.update'), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['is_retail']);

        $this->assertSame($before, $this->snapshot());
    }

    public function test_retail_cannot_be_kit_component_by_id(): void
    {
        $this->authenticateEditor();

        $retail = $this->payload();
        $retailId = $this->save($retail);

        $kit = $this->kit();

        $kit['kit_items'][0] = $this->kitComponent(
            $kit['unit_id'],
            [
                'material_id' => $retailId,
                'name' => $retail['name'],
                'articul' => $retail['articul'],
            ]
        );

        $before = $this->snapshot();

        $this->postJson(route('material.update'), $kit)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'kit_items.0.material_id',
            ]);

        $this->assertSame($before, $this->snapshot());
    }

    public function test_retail_cannot_be_kit_component_by_article(): void
    {
        $this->authenticateEditor();

        $kit = $this->kit();
        $item = $kit['kit_items'][0];

        $this->save($this->payload([
            'producer' => $kit['producer'],
            'name' => $item['name'],
            'articul' => $item['articul'],
        ]));

        $before = $this->snapshot();

        $this->postJson(route('material.update'), $kit)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['kit_items.0.name']);

        $this->assertSame($before, $this->snapshot());
    }

    public function test_retail_validation_does_not_leak_between_components(): void
    {
        $this->authenticateEditor();

        $retail = $this->payload();
        $retailId = $this->save($retail);

        $kit = $this->kit();

        $kit['kit_items'][0] = $this->kitComponent(
            $kit['unit_id'],
            [
                'material_id' => $retailId,
                'name' => $retail['name'],
                'articul' => $retail['articul'],
            ]
        );

        // The second component is new and is not retail.
        $before = $this->snapshot();

        $this->postJson(route('material.update'), $kit)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'kit_items.0.material_id',
            ])
            ->assertJsonMissingValidationErrors([
                'kit_items.1.material_id',
            ]);

        $this->assertSame($before, $this->snapshot());
    }

    public function test_existing_and_new_non_retail_components_are_allowed(): void
    {
        $this->authenticateEditor();

        $kit = $this->kit();

        $material = $this->payload([
            'is_retail' => false,
            'producer' => $kit['producer'],
        ]);

        $materialId = $this->save($material);

        $kit['kit_items'][0] = $this->kitComponent(
            $kit['unit_id'],
            [
                'material_id' => $materialId,
                'name' => $material['name'],
                'articul' => $material['articul'],
            ]
        );

        $before = $this->stock();

        $kitId = $this->save($kit);

        $this->assertDatabaseHas('clinic_1.material_kit_items', [
            'kit_id' => $kitId,
            'material_id' => $materialId,
        ]);

        $this->assertSame(
            2,
            DB::table('clinic_1.material_kit_items')
                ->where('kit_id', $kitId)
                ->count()
        );

        $this->assertSame($before, $this->stock());
    }
}