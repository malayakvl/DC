<?php

namespace Tests\Feature\Materials;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MaterialProtectionTest extends TestCase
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
            'is_retail' => false,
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

    private function historicalPayload(bool $instrument): array
    {
        $row = DB::table('clinic_1.materials as m')
            ->join('clinic_1.producers as p', 'p.id', '=', 'm.producer_id')
            ->where('m.is_kit', false)
            ->where('m.is_instrument', $instrument)
            ->where('m.is_retail', false)
            ->where('m.weight', '>', 0)->whereNotNull('m.weightunit_id')
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('clinic_1.store_batches as b')->whereColumn('b.material_id', 'm.id'))
            ->orderBy('m.id')->first(['m.*', 'p.name as producer']);
        $this->assertNotNull($row, 'Missing historical material fixture.');
        $p = (array) $row;
        unset($p['producer_id'], $p['image'], $p['created_at'], $p['updated_at']);
        $p['is_instrument'] = $instrument;
        $p['is_kit'] = false;
        $p['kit_items'] = [];
        $p['price'] ??= 0;
        $p['retail_price'] ??= 0;
        return $p;
    }

    private function changedField(array $p, string $field): array
    {
        switch ($field) {
            case 'is_kit':
                $p['is_kit'] = true;
                $p['kit_items'] = [$this->kitComponent($p['unit_id'])];
                break;
            case 'is_instrument':
                $p['is_instrument'] = true;
                $p['expected_uses'] = 50;
                break;
            case 'is_retail':
                $p['is_retail'] = true;
                break;
            case 'unit_id':
            case 'weightunit_id':
                $p[$field] = DB::table('clinic_1.units')->where('id', '<>', $p[$field])->orderBy('id')->value('id');
                $this->assertNotNull($p[$field]);
                break;
            case 'weight': $p['weight'] = (float) $p['weight'] + 1; break;
            case 'expected_uses': $p['expected_uses'] = (int) $p['expected_uses'] === 50 ? 51 : 50; break;
        }
        return $p;
    }

    public static function protectedFields(): array
    {
        $fields = [
            'is_kit',
            'is_instrument',
            'is_retail',
            'unit_id',
            'weightunit_id',
            'weight',
            'expected_uses',
        ];

        return array_combine(
            $fields,
            array_map(fn ($f) => [$f], $fields)
        );
    }

    public function test_unused_material_can_change_retail_type(): void
    {
        $this->authenticateEditor();

        $p = $this->payload([
            'weight' => 1,
            'price_per_unit' => 125,
        ]);

        $p['id'] = $this->save($p);

        $before = $this->stock();

        foreach ([true, false] as $isRetail) {
            $p['is_retail'] = $isRetail;

            $this->assertSame(
                $p['id'],
                $this->save($p)
            );

            $this->assertDatabaseHas('clinic_1.materials', [
                'id' => $p['id'],
                'is_retail' => $isRetail,
                'is_instrument' => false,
                'is_kit' => false,
            ]);

            $this->assertSame($before, $this->stock());
        }
    }

    public function test_historical_retail_cannot_become_material(): void
    {
        $this->authenticateEditor();

        $p = $this->payload([
            'is_retail' => true,
            'weight' => 1,
            'price_per_unit' => 125,
        ]);

        $p['id'] = $this->save($p);

        $storeId = DB::table('clinic_1.stores')
            ->insertGetId([
                'name' => 'Retail Protection Store '.Str::uuid(),
                'clinic_id' => 1,
                'filial_id' => 1,
                'user_id' => auth()->id(),
                'is_main' => false,
            ]);

        DB::table('clinic_1.store_batches')->insertGetId([
            'store_id' => $storeId,
            'material_id' => $p['id'],
            'arrived_at' => now()->toDateString(),
            'expiry_date' => null,
            'qty' => 5,
            'qty_left' => 5,
            'fact_qty' => 5,
            'fact_qty_left' => 5,
            'price_per_unit' => 100,
            'uses_total' => null,
            'uses_left' => null,
            'cost_total' => 500,
            'cost_left' => 500,
        ]);

        $this->assertDatabaseHas('clinic_1.materials', [
            'id' => $p['id'],
            'is_retail' => true,
        ]);

        $before = $this->snapshot();

        $p['is_retail'] = false;

        $this->postJson(route('material.update'), $p)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('is_retail');

        $this->assertSame($before, $this->snapshot());

        $this->assertDatabaseHas('clinic_1.materials', [
            'id' => $p['id'],
            'is_retail' => true,
        ]);
    }

    #[DataProvider('protectedFields')]
    public function test_history_protects_accounting_field(string $field): void
    {
        $this->authenticateEditor();
        $p = $this->changedField($this->historicalPayload($field === 'expected_uses'), $field);
        $before = $this->snapshot();
        $this->postJson(route('material.update'), $p)->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertSame($before, $this->snapshot());
    }

    #[DataProvider('protectedFields')]
    public function test_kit_membership_protects_accounting_field(string $field): void
    {
        $this->authenticateEditor();
        $kit = $this->kit();
        if ($field === 'expected_uses') {
            $kit['kit_items'][0]['is_instrument'] = true;
            $kit['kit_items'][0]['expected_uses'] = 50;
        }
        $id = $this->save($kit);
        $child = $this->children($id)->first();
        $p = $this->payload(['id' => $child->id, 'name' => $child->name, 'articul' => $child->articul,
            'producer' => $kit['producer'], 'weight' => $child->weight, 'unit_id' => $child->unit_id,
            'weightunit_id' => $child->weightunit_id, 'is_instrument' => (bool) $child->is_instrument,
            'expected_uses' => $child->expected_uses]);
        $this->assertFalse(DB::table('clinic_1.store_batches')->where('material_id', $child->id)->exists());
        $p = $this->changedField($p, $field);
        $before = $this->snapshot();
        $this->postJson(route('material.update'), $p)->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_historical_material_allows_catalog_changes(): void
    {
        $this->authenticateEditor();
        $p = $this->historicalPayload(false);
        $before = $this->stock();
        $p = array_replace($p, ['name' => 'Renamed '.Str::uuid(), 'articul' => 'NEW-'.Str::uuid(), 'price' => 200, 'retail_price' => 250]);
        $this->assertSame((int) $p['id'], $this->save($p));
        $this->assertDatabaseHas('clinic_1.materials', ['id' => $p['id'], 'name' => $p['name'], 'articul' => $p['articul'], 'price' => 200, 'retail_price' => 250]);
        $this->assertSame($before, $this->stock());
    }

    public function test_unused_material_allows_accounting_changes(): void
    {
        $this->authenticateEditor();
        $p = $this->payload();
        $p['id'] = $this->save($p);
        $before = $this->stock();
        $p = $this->changedField($p, 'unit_id');
        $p = $this->changedField($p, 'weightunit_id');
        $p = $this->changedField($p, 'weight');
        $p = $this->changedField($p, 'is_instrument');
        $this->assertSame($p['id'], $this->save($p));
        $this->assertDatabaseHas('clinic_1.materials', ['id' => $p['id'], 'unit_id' => $p['unit_id'], 'weightunit_id' => $p['weightunit_id'], 'weight' => $p['weight'], 'is_instrument' => true, 'expected_uses' => 50]);
        $this->assertSame($before, $this->stock());
    }
}
