<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Services\Inventory\InventoryDraftService;
use App\Services\Inventory\InventoryPostingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\StoreReportTestCase;

final class InventoryPostingServiceTest extends StoreReportTestCase
{
    private function context(bool $instrument = false, string $type = 'partial', bool $select = true): array
    {
        $this->createReportContext(['inventory-create', 'inventory-view', 'inventory-edit', 'inventory-post']);
        $payload = $this->createInvoicePayload();
        $schema = 'clinic_' . (int) $this->clinicId;
        DB::statement("SET LOCAL search_path TO {$schema}, public, core");
        $material = (int) $payload['rows'][0]['product_id'];
        if ($instrument) {
            DB::table('materials')->where('id', $material)->update(['is_instrument' => true, 'expected_uses' => 50]);
        }
        $service = app(InventoryDraftService::class);
        $id = $service->create($this->clinicId, $this->filialId, (int) $payload['store_id'], (int) $this->clinicUser->id, $type);
        if ($type === 'partial' && $select) {
            $service->addMaterials($this->clinicId, $this->filialId, $id, [$material]);
        }
        return [$id, ['material_id' => $material, 'actual_qty' => '2', 'actual_fact_qty' => '20', 'cost_amount' => '400'], $payload];
    }

    private function save(int $id, array $items): array
    {
        return app(InventoryDraftService::class)->saveSurplus($this->clinicId, $this->filialId, $id, $items);
    }

    private function remove(int $id, int $item): void
    {
        app(InventoryDraftService::class)->deleteSurplus($this->clinicId, $this->filialId, $id, $item);
    }

    private function snapshot(int $id): array
    {
        return [
            (array) DB::table('inventories')->where('id', $id)->first(),
            DB::table('inventory_items')->where('inventory_id', $id)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(),
            DB::table('inventory_materials')->where('inventory_id', $id)->orderBy('material_id')->get()->map(fn ($r) => (array) $r)->all(),
            $this->stockSnapshot(),
        ];
    }

    private function reject(int $id, callable $action): void
    {
        $before = $this->snapshot($id);
        try {
            $action();
            $this->fail('Expected validation error.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }
        $this->assertSame($before, $this->snapshot($id));
    }

    private function postIncomeForSurplus(array $payload): void
    {
        unset($payload['id']);
        $payload['invoice_number'] = 'TEST-' . \Illuminate\Support\Str::uuid();
        $payload['status'] = 'posted';
        $invoice = $this->saveInvoice($payload);
        $this->assertSame('posted', $invoice->status);
        $schema = 'clinic_' . (int) $this->clinicId;
        DB::statement("SET LOCAL search_path TO {$schema}, public, core");
        $this->assertSame($schema, DB::selectOne('SELECT current_schema() AS schema')->schema);
    }

    private function recount(int $id): void
    {
        app(InventoryDraftService::class)->recount($this->clinicId, $this->filialId, $id);
    }

    private function confirm(int $id, ?int $material = null): void
    {
        app(InventoryDraftService::class)->confirmEmpty($this->clinicId, $this->filialId, $id, $material);
    }

    private function confirmation(int $id, ?int $material = null): ?string
    {
        $query = $material === null
            ? DB::table('inventories')->where('id', $id)
            : DB::table('inventory_materials')->where('inventory_id', $id)->where('material_id', $material);
        return $query->value('empty_confirmed_at');
    }

    private function postInventory(int $id): void
    {
        app(InventoryPostingService::class)->post($this->clinicId, $this->filialId, $id, (int) $this->clinicUser->id);
    }

    private function assertPosted(int $id): void
    {
        $header = DB::table('inventories')->where('id', $id)->first();
        $this->assertSame('posted', $header->status);
        $this->assertEquals($this->clinicUser->id, $header->posted_by);
        $this->assertNotNull($header->posted_at);
        $this->assertSame($header->posted_at, $header->document_date);
    }

    public function test_surplus_creates_batch_and_movement_without_supplier_debt(): void
    {
        [$id, $row, $payload] = $this->context();
        [$item] = $this->save($id, [$row]);
        $before = $this->stockSnapshot();
        $this->postInventory($id);
        $this->assertPosted($id);
        $batch = DB::table('store_batches')->where('source_type','inventory')->where('source_id',$id)->sole();
        $this->assertEquals($item,$batch->source_item_id);
        $this->assertEquals('20.0000',$batch->fact_qty_left);
        $this->assertEquals('2.0000',$batch->qty_left);
        $this->assertEquals('400.00',$batch->cost_left);
        $this->assertNull($batch->supplier_id);
        $this->assertNull($batch->invoice_id);
        $movement = DB::table('store_movements')->where('document_type','inventory')->where('document_id',$id)->sole();
        $this->assertEquals(1,$movement->direction);
        $this->assertEquals($item,$movement->inventory_item_id);
        $this->assertEquals($batch->id,$movement->batch_id);
        $this->assertEquals('400.00',$movement->cost_amount);
        $this->assertNull($movement->act_item_id);
        $balance = DB::table('store_balances')->where('store_id',$payload['store_id'])->where('material_id',$row['material_id'])->sole();
        $this->assertEquals('20.0000',$balance->fact_qty);
        $this->assertEquals('2.0000',$balance->qty);
        $this->assertSame($before['supplier_movements'],$this->stockSnapshot()['supplier_movements']);
        $this->reject($id,fn () => $this->postInventory($id));
    }

    public static function counts(): array
    {
        return [['20'],['10'],['0']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('counts')]
    public function test_count_posting(string $actual): void
    {
        [$id, $row, $payload] = $this->context();
        $this->postIncomeForSurplus($payload);
        $this->recount($id);
        $item = DB::table('inventory_items')->where('inventory_id',$id)->sole();
        app(InventoryDraftService::class)->saveCounts($this->clinicId,$this->filialId,$id,[['id'=>(int)$item->id,'actual_fact_qty'=>$actual]]);
        $saved = DB::table('inventory_items')->where('id',$item->id)->first();
        $before = $this->stockSnapshot();
        $this->postInventory($id);
        $this->assertPosted($id);
        $batch = DB::table('store_batches')->where('id',$item->batch_id)->first();
        $this->assertSame(0, bccomp((string) $actual, (string) $batch->fact_qty_left, 4));
        $this->assertEquals($saved->actual_qty,$batch->qty_left);
        $this->assertEquals(bcsub((string)$item->accounting_cost_left,(string)$saved->cost_amount,2),$batch->cost_left);
        $moves = DB::table('store_movements')->where('document_type','inventory')->where('document_id',$id);
        if ($actual === '20') {
            $this->assertFalse($moves->exists());
            $this->assertStockUnchanged($before);
        } else {
            $move = $moves->sole();
            $this->assertEquals(-1,$move->direction);
            $this->assertEquals($item->batch_id,$move->batch_id);
            $this->assertEquals($item->id,$move->inventory_item_id);
            $this->assertEquals(bcsub('20',$actual,4),$move->fact_qty);
            $this->assertEquals($saved->cost_amount,$move->cost_amount);
        }
        $this->assertSame($before['supplier_movements'],$this->stockSnapshot()['supplier_movements']);
    }

    public static function instrumentRows(): array
    {
        return [
            ['new','3','100',null,'50','50',false],
            ['known','1','400','20','20','20',false],
            ['known','1','0','0','50','0',false],
            ['unknown','1','0',null,'50','0',true],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('instrumentRows')]
    public function test_instrument_surplus(string $state,string $fact,string $cost,?string $remaining,string $total,string $left,bool $unknown): void
    {
        [$id,$row] = $this->context(true);
        $row = array_replace($row,['actual_qty'=>'1','actual_fact_qty'=>$fact,'cost_amount'=>$cost,'instrument_state'=>$state]);
        if ($remaining !== null) $row['uses_left']=$remaining;
        $this->save($id,[$row]);
        $this->postInventory($id);
        $this->assertPosted($id);
        $batches = DB::table('store_batches')->where('source_type','inventory')->where('source_id',$id)->orderBy('id')->get();
        $this->assertCount((int)$fact,$batches);
        $this->assertEquals($cost,$batches->sum('cost_left'));
        if ($state === 'new') {
            $this->assertSame(['33.34','33.33','33.33'], $batches->pluck('cost_left')->map(fn ($v) => (string)$v)->all());
        }
        $this->assertEquals(1,$batches->sum('qty_left'));
        foreach ($batches as $batch) {
            $this->assertEquals(1,$batch->fact_qty_left);
            $this->assertSame(0, bccomp((string) $total, (string) $batch->uses_total, 4));
            $this->assertSame(0, bccomp((string) $left, (string) $batch->uses_left, 4));
            $this->assertSame($unknown,(bool)$batch->instrument_history_unknown);
        }
        $this->assertEquals((int)$fact,DB::table('store_movements')->where('document_type','inventory')->where('document_id',$id)->count());
    }

    public static function inventoryTypes(): array { return [['full'],['partial']]; }

    #[\PHPUnit\Framework\Attributes\DataProvider('inventoryTypes')]
    public function test_empty_requires_confirmation(string $type): void
    {
        [$id,$row] = $this->context(false,$type);
        $this->reject($id,fn () => $this->postInventory($id));
        $this->confirm($id,$type === 'full' ? null : $row['material_id']);
        $before = $this->stockSnapshot();
        $this->postInventory($id);
        $this->assertPosted($id);
        $this->assertStockUnchanged($before);
    }

    public function test_uncounted_and_stale_rejected(): void
    {
        [$id,$row,$payload] = $this->context();
        $this->postIncomeForSurplus($payload);
        $this->reject($id,fn () => $this->postInventory($id));
        $this->recount($id);
        $this->reject($id,fn () => $this->postInventory($id));
    }

    public function test_empty_scope_rejected(): void
    {
        [$id] = $this->context(false,'partial',false);
        $this->reject($id,fn () => $this->postInventory($id));
    }
    private function postInventoryAct(
        int $storeId,
        int $materialId,
        string $quantity,
        array $brokenBatchIds = []
    ): int {
        $token = \Illuminate\Support\Str::uuid()->toString();

        $material = DB::table('materials')
            ->where('id', $materialId)
            ->sole();

        $patientId = DB::table('patients')
            ->where('user_id', $this->clinicUser->id)
            ->value('id');

        if ($patientId === null) {
            $patientId = DB::table('patients')->insertGetId([
                'user_id' => $this->clinicUser->id,
                'registered_at' => now()->toDateString(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $pricingId = DB::table('pricings')->insertGetId([
            'name' => "Inventory Service {$token}",
            'price' => 150,
            'total_price' => 160,
            'duration' => 30,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('pricing_items')->insert([
            'pricing_id' => $pricingId,
            'material_id' => $materialId,
            'quantity' => 1,
            'unit_id' => $material->weightunit_id,
            'price' => 10,
            'base_price' => 10,
            'total' => 10,
            'mark_up' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $actId = DB::table('acts')->insertGetId([
            'filial_id' => $this->filialId,
            'act_number' => 'INV-' .
                \Illuminate\Support\Str::random(12),

            'act_date' => now(),
            'patient_id' => $patientId,
            'doctor_id' => $this->clinicUser->id,
            'visit_id' => null,

            'total_amount' => 0,
            'status' => 'draft',

            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $rows = [
            [
                'row_id' => $token,
                'pricing_id' => $pricingId,
                'quantity' => '1',

                'components' => [
                    [
                        'material_id' => $materialId,
                        'quantity' => $quantity,
                        'mark_up' => '0.0000',
                        'broken_batch_ids' => $brokenBatchIds,
                    ],
                ],
            ],
        ];

        $result = app(
            \App\Services\Act\ActPostingService::class
        )->post(
            $this->clinicId,
            (int) $actId,
            $storeId,
            $rows
        );

        $this->assertTrue($result['posted']);

        $this->assertSame(
            'posted',
            DB::table('acts')
                ->where('id', $actId)
                ->value('status')
        );

        return (int) $actId;
    }


    public static function instrumentShortages(): array
    {
        return [['20','400','20'], ['0','0','0']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('instrumentShortages')]
    public function test_instrument_shortage(string $resource, string $cost, string $lost): void
    {
        [$id,$row,$payload] = $this->context(true);
        $this->save($id,[array_replace($row,['actual_qty'=>'1','actual_fact_qty'=>'1','instrument_state'=>'known','uses_left'=>$resource,'cost_amount'=>$cost])]);
        $this->postInventory($id);
        $batch = DB::table('store_batches')->where('source_type','inventory')->where('source_id',$id)->sole();
        $draft = app(InventoryDraftService::class);
        $next = $draft->create($this->clinicId,$this->filialId,(int)$payload['store_id'],(int)$this->clinicUser->id,'full');
        $item = DB::table('inventory_items')->where('inventory_id',$next)->where('batch_id',$batch->id)->sole();
        $draft->saveCounts($this->clinicId,$this->filialId,$next,[['id'=>(int)$item->id,'actual_fact_qty'=>'0']]);
        $this->postInventory($next);
        $this->assertPosted($next);
        $fresh = DB::table('store_batches')->where('id',$batch->id)->sole();
        foreach (['qty_left','fact_qty_left','uses_left','cost_left'] as $field) {
            $this->assertSame(0,bccomp('0',(string)$fresh->$field,4));
        }
        $move = DB::table('store_movements')->where('document_type','inventory')->where('document_id',$next)->sole();
        $this->assertEquals(-1,$move->direction);
        $this->assertEquals($batch->id,$move->batch_id);
        $this->assertSame(0,bccomp('1',(string)$move->fact_qty,4));
        $this->assertSame(0,bccomp($lost,(string)$move->uses_qty,4));
        $this->assertSame(0,bccomp($cost,(string)$move->cost_amount,2));
    }

    public function test_unknown_instrument_can_be_used_in_act(): void
    {
        [$id,$row,$payload] = $this->context(true);
        $this->save($id,[array_replace($row,['actual_qty'=>'1','actual_fact_qty'=>'1','instrument_state'=>'unknown','cost_amount'=>'0'])]);
        $this->postInventory($id);
        $batch = DB::table('store_batches')->where('source_type','inventory')->where('source_id',$id)->sole();
        $this->postInventoryAct((int)$payload['store_id'],(int)$row['material_id'],'3');
        $fresh = DB::table('store_batches')->where('id',$batch->id)->sole();
        foreach (['qty_left','fact_qty_left','uses_left','cost_left'] as $field) {
            $this->assertSame($batch->$field,$fresh->$field);
        }
        $this->assertTrue((bool)$fresh->instrument_history_unknown);
    }

    public function test_mixed_document_and_expired_batch(): void
    {
        [$id,$row,$payload] = $this->context();
        $this->postIncomeForSurplus($payload);
        $this->postIncomeForSurplus($payload);
        $batches = DB::table('store_batches')->where('store_id',$payload['store_id'])->where('material_id',$row['material_id'])->orderBy('id')->get();
        $this->assertCount(2,$batches);
        DB::table('store_batches')->where('id',$batches[0]->id)->update(['expiry_date'=>'2000-01-01']);
        $this->recount($id);
        $items = DB::table('inventory_items')->where('inventory_id',$id)->orderBy('batch_id')->get();
        app(InventoryDraftService::class)->saveCounts($this->clinicId,$this->filialId,$id,[['id'=>(int)$items[0]->id,'actual_fact_qty'=>'0'],['id'=>(int)$items[1]->id,'actual_fact_qty'=>'20']]);
        $this->save($id,[$row]);
        $this->postInventory($id);
        $this->assertPosted($id);
        $moves = DB::table('store_movements')->where('document_type','inventory')->where('document_id',$id)->orderBy('id')->get();
        $this->assertCount(2,$moves);
        $this->assertEquals(-1,$moves[0]->direction);
        $this->assertEquals($batches[0]->id,$moves[0]->batch_id);
        $this->assertEquals(1,$moves[1]->direction);
        $this->assertSame((array)$batches[1],(array)DB::table('store_batches')->where('id',$batches[1]->id)->sole());
        $this->assertSame(0,bccomp('40',(string)DB::table('store_balances')->where('store_id',$payload['store_id'])->where('material_id',$row['material_id'])->value('fact_qty'),4));
    }

    public function test_posting_isolation(): void
    {
        [$id,$row] = $this->context();
        $this->save($id,[$row]);
        $this->reject($id,fn()=>app(InventoryPostingService::class)->post($this->clinicId,$this->filialId+1,$id,(int)$this->clinicUser->id));
        $before=$this->snapshot($id);
        try {
            app(InventoryPostingService::class)->post($this->clinicId+1,$this->filialId,$id,(int)$this->clinicUser->id);
            $this->fail('Expected LogicException.');
        } catch (\LogicException $e) {
            $this->assertSame('Контекст клініки не відповідає інвентаризації.',$e->getMessage());
        }
        $this->assertSame($before,$this->snapshot($id));
    }

    public function test_rollback_after_shortage_when_surplus_becomes_invalid(): void
    {
        [$id,$row,$payload] = $this->context();
        $this->postIncomeForSurplus($payload);
        $this->recount($id);
        $item=DB::table('inventory_items')->where('inventory_id',$id)->sole();
        app(InventoryDraftService::class)->saveCounts($this->clinicId,$this->filialId,$id,[['id'=>(int)$item->id,'actual_fact_qty'=>'10']]);
        [$surplus]=$this->save($id,[$row]);
        // Simulate invalid persisted surplus, rejected only after shortage processing.
        DB::table('inventory_items')->where('id',$surplus)->update(['instrument_state'=>'new']);
        $this->reject($id,fn()=>$this->postInventory($id));
        $this->assertSame('draft',DB::table('inventories')->where('id',$id)->value('status'));
    }
}
