<?php

namespace Tests\Feature\Materials;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MaterialTenantIsolationTest extends TestCase
{
    private int $initialLevel;
    private int $clinicId;
    private int $materialId;
    private int $userId;
    private string $schema;
    private string $tag;
    private array $payload;

    protected function setUp(): void
    {
        parent::setUp();
        $this->initialLevel = DB::transactionLevel();
        DB::beginTransaction();
        $this->assertSame('dentalcare_test', DB::selectOne('SELECT current_database() AS db')->db);
        $this->clinicId = (int) DB::table('core.clinics')->max('id') + 1;
        $this->schema = 'clinic_'.$this->clinicId;
        $this->tag = 'Isolation '.Str::uuid();
        $assignment = DB::table('clinic_1.clinic_filial_user as f')
            ->join('core.clinic_user as c', function ($join) {
                $join->on('c.user_id', '=', 'f.user_id')->on('c.clinic_id', '=', 'f.clinic_id');
            })
            ->join('clinic_1.role_has_permissions as rp', 'rp.role_id', '=', 'f.role_id')
            ->join('clinic_1.permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('f.clinic_id', 1)->where('f.filial_id', 1)
            ->where('p.name', 'store-edit')->select('f.*')->orderBy('f.user_id')->first();
        $this->assertNotNull($assignment);
        $this->userId = (int) $assignment->user_id;
        $clinic = (array) DB::table('core.clinics')->where('id', 1)->first();
        $clinic['id'] = $this->clinicId;
        $clinic['name'] = $this->tag;
        $clinic['name'] = $this->tag;
        DB::table('core.clinics')->insert($clinic);

        DB::statement('CREATE SCHEMA '.$this->schema);

        foreach (['clinic_filials','clinic_filial_user','roles','permissions','role_has_permissions','materials','material_categories','producers','units','material_kit_items','store_batches','audit_logs','currencies'] as $table) {
            DB::statement("CREATE TABLE {$this->schema}.{$table} (LIKE clinic_1.{$table} INCLUDING ALL EXCLUDING DEFAULTS)");
        }

// Restore retail accounting default.
        DB::statement("
    ALTER TABLE {$this->schema}.materials
    ALTER COLUMN is_retail SET DEFAULT false
");

        foreach (['audit_logs','materials','producers'] as $table) {
            DB::statement("CREATE SEQUENCE {$this->schema}.{$table}_fixture_seq");
            DB::statement("ALTER TABLE {$this->schema}.{$table} ALTER COLUMN id SET DEFAULT nextval('{$this->schema}.{$table}_fixture_seq'::regclass)");
        }

        foreach (['roles','permissions','role_has_permissions','material_categories','producers','units','currencies'] as $table) {
            DB::statement("INSERT INTO {$this->schema}.{$table} SELECT * FROM clinic_1.{$table}");
        }
        $filial = (array) DB::table('clinic_1.clinic_filials')->where('id', 1)->first();
        $filial['clinic_id'] = $this->clinicId;
        DB::table($this->schema.'.clinic_filials')->insert($filial);
        $assignment = (array) $assignment;
        $assignment['clinic_id'] = $this->clinicId;
        DB::table($this->schema.'.clinic_filial_user')->insert($assignment);
        DB::table('core.clinic_user')->insert([
            'id' => (int) DB::table('core.clinic_user')->max('id') + 1,
            'clinic_id' => $this->clinicId, 'user_id' => $this->userId,
        ]);
        $unit = DB::table('clinic_1.units')->orderBy('id')->value('id');
        $category = DB::table('clinic_1.material_categories')->orderBy('id')->value('id');
        $producer = DB::table('clinic_1.producers')->orderBy('id')->first();
        $this->materialId = (int) DB::table('clinic_1.materials')->max('id') + 1;
        $row = ['id'=>$this->materialId,'name'=>$this->tag.' A','articul'=>$this->tag,
            'category_id'=>$category,'producer_id'=>$producer->id,'unit_id'=>$unit,'weightunit_id'=>$unit,
            'weight'=>5,'price'=>100,'retail_price'=>125,'percent'=>25,'price_per_unit'=>25,
            'is_kit'=>false,'is_instrument'=>false,'expected_uses'=>null];
        DB::table('clinic_1.materials')->insert($row);
        DB::table($this->schema.'.materials')->insert(array_replace($row,['name'=>$this->tag.' B','price'=>200]));
        $this->payload = array_replace($row,['producer'=>$producer->name,'kit_items'=>[]]);
        unset($this->payload['producer_id']);
        $this->actingAs(User::findOrFail($this->userId));
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->initialLevel)) {
                while (DB::transactionLevel() > $this->initialLevel) DB::rollBack();
            }
        } finally { parent::tearDown(); }
    }

    private function selectClinic(int $id): void
    {
        $this->withSession(['clinic_id'=>$id,'filial_id'=>1]);
    }

    public function test_search_isolated_in_both_directions_and_restores_search_path(): void
    {
        $path = DB::selectOne('SHOW search_path')->search_path;
        foreach ([[1,' A'],[$this->clinicId,' B'],[1,' A']] as [$id,$suffix]) {
            $this->selectClinic($id);
            $rows = $this->postJson(route('material.findMaterial'), ['searchName'=>$this->tag])->assertOk()->json('items');
            $this->assertCount(1,$rows);
            $this->assertEquals($this->materialId,$rows[0]['id']);
            $this->assertSame($this->tag.$suffix,$rows[0]['name']);
            $this->assertSame($path,DB::selectOne('SHOW search_path')->search_path);
        }
    }

    public function test_edit_reads_only_selected_clinic(): void
    {
        foreach ([1=>' A',$this->clinicId=>' B'] as $id=>$suffix) {
            $this->selectClinic($id);
            $this->get(route('material.edit',['id'=>$this->materialId]))->assertOk()
                ->assertInertia(fn (Assert $page)=>$page->component('Material/Edit')->where('formData.name',$this->tag.$suffix));
        }
    }

    public function test_update_changes_only_selected_clinic(): void
    {
        $before = (array) DB::table('clinic_1.materials')->where('id',$this->materialId)->first();
        $this->selectClinic($this->clinicId);
        $this->post(route('material.update'),array_replace($this->payload,['name'=>$this->tag.' updated','price'=>300]))
            ->assertSessionHasNoErrors()->assertRedirect(route('material.index'));
        $this->assertSame($before,(array) DB::table('clinic_1.materials')->where('id',$this->materialId)->first());
        $this->assertDatabaseHas($this->schema.'.materials',['id'=>$this->materialId,'name'=>$this->tag.' updated','price'=>300]);
        $this->assertDatabaseHas($this->schema.'.audit_logs',['entity_id'=>$this->materialId,'action'=>'material.updated']);
    }

    public function test_foreign_clinic_without_membership_is_forbidden(): void
    {
        DB::table('core.clinic_user')->where('clinic_id',$this->clinicId)->where('user_id',$this->userId)->delete();
        $this->selectClinic($this->clinicId);
        $this->postJson(route('material.findMaterial'),['searchName'=>$this->tag])->assertForbidden();
        $this->getJson(route('material.edit',['id'=>$this->materialId]))->assertForbidden();
        $this->postJson(route('material.update'),$this->payload)->assertForbidden();
    }
}
