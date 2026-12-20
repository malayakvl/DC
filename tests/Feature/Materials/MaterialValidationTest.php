<?php

namespace Tests\Feature\Materials;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MaterialValidationTest extends TestCase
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

    public static function invalidPayloads(): array
    {
        return [
            'missing name' => [['name' => null], 'name'],
            'long name' => [['name' => str_repeat('x', 256)], 'name'],
            'missing producer' => [['producer' => null], 'producer'],
            'long producer' => [['producer' => str_repeat('x', 256)], 'producer'],
            'long article' => [['articul' => str_repeat('x', 256)], 'articul'],
            'unknown id' => [['id' => -1], 'id'],
            'missing category' => [['category_id' => null], 'category_id'],
            'unknown category' => [['category_id' => -1], 'category_id'],
            'missing unit' => [['unit_id' => null], 'unit_id'],
            'unknown unit' => [['unit_id' => -1], 'unit_id'],
            'missing weight unit' => [['weightunit_id' => null], 'weightunit_id'],
            'unknown weight unit' => [['weightunit_id' => -1], 'weightunit_id'],
            'missing weight' => [['weight' => null], 'weight'],
            'zero weight' => [['weight' => 0], 'weight'],
            'negative weight' => [['weight' => -1], 'weight'],
            'non numeric weight' => [['weight' => 'abc'], 'weight'],
            'missing price' => [['price' => null], 'price'],
            'negative price' => [['price' => -1], 'price'],
            'non numeric price' => [['price' => 'abc'], 'price'],
            'missing retail price' => [['retail_price' => null], 'retail_price'],
            'negative retail price' => [['retail_price' => -1], 'retail_price'],
            'negative markup' => [['percent' => -1], 'percent'],
            'negative unit price' => [['price_per_unit' => -1], 'price_per_unit'],
            'invalid instrument flag' => [['is_instrument' => 'invalid'], 'is_instrument'],
            'invalid kit flag' => [['is_kit' => 'invalid'], 'is_kit'],
            'ordinary with resource' => [['expected_uses' => 10], 'expected_uses'],
            'instrument missing resource' => [['is_instrument' => true, 'expected_uses' => null], 'expected_uses'],
            'instrument zero resource' => [['is_instrument' => true, 'expected_uses' => 0], 'expected_uses'],
            'instrument negative resource' => [['is_instrument' => true, 'expected_uses' => -1], 'expected_uses'],
            'instrument fractional resource' => [['is_instrument' => true, 'expected_uses' => 1.5], 'expected_uses'],
            'instrument overflow resource' => [['is_instrument' => true, 'expected_uses' => 2147483648], 'expected_uses'],
            'ordinary with components' => [['kit_items' => [[]]], 'kit_items'],
            'empty kit' => [['is_kit' => true], 'kit_items'],
        ];
    }

    #[DataProvider('invalidPayloads')]
    public function test_rejects_invalid_material(array $overrides, string $field): void
    {
        $this->authenticateEditor();
        $payload = $this->payload($overrides);
        $before = $this->snapshot();
        $this->postJson(route('material.update'), $payload)
            ->assertUnprocessable()->assertJsonValidationErrors([$field]);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_rejects_combined_instrument_and_kit(): void
    {
        $this->authenticateEditor();
        $payload = $this->payload(['is_instrument' => true, 'is_kit' => true, 'expected_uses' => 50]);
        $payload['kit_items'] = [[
            'name' => 'Test component', 'is_instrument' => false,
            'unit_id' => $payload['unit_id'], 'quantity' => 1,
        ]];
        $before = $this->snapshot();
        $this->postJson(route('material.update'), $payload)
            ->assertUnprocessable()->assertJsonValidationErrors(['is_kit']);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_accepts_valid_instrument(): void
    {
        $this->authenticateEditor();
        $payload = $this->payload(['is_instrument' => true, 'expected_uses' => 50]);
        $this->post(route('material.update'), $payload)
            ->assertSessionHasNoErrors()->assertRedirect(route('material.index'));
        $this->assertDatabaseHas('clinic_1.materials', [
            'name' => $payload['name'], 'is_instrument' => true,
            'is_kit' => false, 'expected_uses' => 50,
        ]);
    }
}
