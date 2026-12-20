<?php

namespace Tests\Feature\Materials;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class MaterialSecurityTest extends TestCase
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
        $this->actingAs(User::findOrFail($id))->withSession(['clinic_id' => 1, 'filial_id' => 1]);
    }

    private function createSizeFixture(string $name): int
    {
        return (int) DB::table('clinic_1.sizes')->insertGetId(['name' => $name, 'clinic_id' => 1]);
    }

    private function lookupSizes(array $payload): array
    {
        return $this->postJson(route('material.findSize'), $payload)
            ->assertOk()->assertJsonStructure(['items'])->json('items');
    }

    public function test_size_search_matches_prefix(): void
    {
        $this->authenticateViewer();
        $tag = (string) Str::uuid();
        $id = $this->createSizeFixture($tag.' A');
        $this->createSizeFixture('Other '.$tag);
        $this->assertEquals([['name' => $tag.' A', 'id' => $id]], $this->lookupSizes(['searchName' => $tag]));
    }

    public function test_empty_size_search_returns_no_items(): void
    {
        $this->authenticateViewer();
        $this->createSizeFixture((string) Str::uuid());
        foreach ([[], ['searchName' => null], ['searchName' => ''], ['searchName' => '   ']] as $payload) {
            $this->assertSame([], $this->lookupSizes($payload));
        }
    }

    public function test_size_search_rejects_invalid_types(): void
    {
        $this->authenticateViewer();
        foreach ([[], ['bad'], 123, true] as $value) {
            $this->postJson(route('material.findSize'), ['searchName' => $value])
                ->assertUnprocessable()->assertJsonValidationErrors('searchName');
        }
    }

    public function test_size_search_rejects_overlong_input(): void
    {
        $this->authenticateViewer();
        $this->postJson(route('material.findSize'), ['searchName' => str_repeat('a', 256)])
            ->assertUnprocessable()->assertJsonValidationErrors('searchName');
    }

    public function test_size_search_treats_sql_like_input_as_data(): void
    {
        $this->authenticateViewer();
        $tag = (string) Str::uuid();
        $this->createSizeFixture($tag.' normal');
        $this->assertSame([], $this->lookupSizes(['searchName' => $tag."' OR 1=1 --"]));
    }

    public function test_size_search_treats_wildcards_as_literal_characters(): void
    {
        $this->authenticateViewer();
        $tag = (string) Str::uuid();
        $this->createSizeFixture($tag.'X match');
        foreach (['%', '_', '\\'] as $character) {
            $name = $tag.$character.' match';
            $id = $this->createSizeFixture($name);
            $this->assertEquals([['name' => $name, 'id' => $id]], $this->lookupSizes(['searchName' => $tag.$character]));
        }
    }

    public function test_size_search_limits_and_orders_results(): void
    {
        $this->authenticateViewer();
        $tag = (string) Str::uuid();
        $expected = [];
        for ($i = 52; $i >= 0; $i--) {
            $name = $tag.sprintf(' %03d', $i);
            $expected[$i] = ['name' => $name, 'id' => $this->createSizeFixture($name)];
        }
        ksort($expected);
        $this->assertEquals(array_slice(array_values($expected), 0, 50), $this->lookupSizes(['searchName' => $tag]));
    }

    public function test_percent_returns_existing_category_value(): void
    {
        $this->authenticateViewer();
        $id = DB::table('clinic_1.material_categories')->insertGetId(['name' => 'Security '.Str::uuid(), 'percent' => 17.5]);
        foreach ([$id, (string) $id] as $value) {
            $response = $this->postJson(route('material.findPercent'), ['searchId' => $value])->assertOk()->assertJsonStructure(['percent']);
            $this->assertEquals(17.5, $response->json('percent'));
        }
    }

    public function test_percent_returns_not_found_for_missing_category(): void
    {
        $this->authenticateViewer();
        $id = (int) DB::table('clinic_1.material_categories')->max('id') + 1;
        $this->assertFalse(DB::table('clinic_1.material_categories')->where('id', $id)->exists());
        $this->postJson(route('material.findPercent'), ['searchId' => $id])->assertNotFound();
    }

    public function test_percent_rejects_invalid_ids(): void
    {
        $this->authenticateViewer();
        foreach ([[], ['searchId' => null], ['searchId' => ''], ['searchId' => 0], ['searchId' => -1], ['searchId' => 1.5], ['searchId' => [1]], ['searchId' => '1 OR 1=1']] as $payload) {
            $this->postJson(route('material.findPercent'), $payload)
                ->assertUnprocessable()->assertJsonValidationErrors('searchId');
        }
    }
}
