<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Services\Inventory\InventoryDraftService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\StoreReportTestCase;

final class InventorySurplusServiceTest extends StoreReportTestCase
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

    public static function validCases(): array
    {
        return [
            'material' => [false, [], null, null, '20'],
            'fractional material' => [false, ['actual_qty'=>'0.125','actual_fact_qty'=>'1.25','cost_amount'=>'12.50'], null, null, '10'],
            'free material' => [false, ['cost_amount'=>'0'], null, null, '0'],
            'new instruments' => [true, ['actual_qty'=>'1','actual_fact_qty'=>'3','cost_amount'=>'100','instrument_state'=>'new'], '50', '50', '33.33333333'],
            'known used' => [true, ['actual_qty'=>'1','actual_fact_qty'=>'1','instrument_state'=>'known','uses_left'=>'20'], '20', '20', '400'],
            'known exhausted' => [true, ['actual_qty'=>'1','actual_fact_qty'=>'1','instrument_state'=>'known','uses_left'=>'0','cost_amount'=>'0'], '50', '0', '0'],
            'unknown' => [true, ['actual_qty'=>'1','actual_fact_qty'=>'1','instrument_state'=>'unknown','cost_amount'=>'0'], '50', '0', '0'],
        ];
    }

    #[DataProvider('validCases')]
    public function test_saves_surplus_without_stock_changes(bool $instrument, array $changes, ?string $total, ?string $left, string $price): void
    {
        [$id, $row] = $this->context($instrument);
        $row = array_replace($row, $changes);
        $before = $this->stockSnapshot();
        [$item] = $this->save($id, [$row]);
        $saved = DB::table('inventory_items')->where('id', $item)->first();
        $this->assertEquals($id, $saved->inventory_id);
        $this->assertEquals($row['material_id'], $saved->material_id);
        $this->assertNull($saved->batch_id);
        $this->assertNull($saved->accounting_uses_left);
        $this->assertSame($row['instrument_state'] ?? null, $saved->instrument_state);
        foreach (['accounting_qty'=>'0','accounting_fact_qty'=>'0','accounting_cost_left'=>'0','actual_qty'=>$row['actual_qty'],'actual_fact_qty'=>$row['actual_fact_qty'],'cost_amount'=>$row['cost_amount'],'price_per_unit'=>$price,'uses_total'=>$total,'uses_left'=>$left] as $key=>$expected) {
            if ($expected === null) $this->assertNull($saved->$key);
            else $this->assertSame(0, bccomp($expected, (string) $saved->$key, 8), $key);
        }
        $this->assertStockUnchanged($before);
    }

    public static function invalidCases(): array
    {
        return [
            'zero qty'=>[false,['actual_qty'=>'0']], 'negative'=>[false,['actual_fact_qty'=>'-1']],
            'float'=>[false,['actual_qty'=>1.5]], 'precision'=>[false,['actual_qty'=>'1.00001']],
            'negative cost'=>[false,['cost_amount'=>'-1']], 'cost precision'=>[false,['cost_amount'=>'1.001']],
            'forged snapshot'=>[false,['accounting_qty'=>'1']], 'forged resource'=>[false,['uses_total'=>'50']],
            'material resource'=>[false,['uses_left'=>'1']], 'invalid date'=>[false,['expiry_date'=>'2026-02-30']],
            'fractional instrument'=>[true,['actual_fact_qty'=>'1.5']], 'invalid state'=>[true,['instrument_state'=>'bad']],
            'too many instruments'=>[true,['actual_fact_qty'=>'10001']], 'new wrong resource'=>[true,['uses_left'=>'20']],
            'known multiple'=>[true,['instrument_state'=>'known','actual_fact_qty'=>'2','uses_left'=>'20']],
            'known excessive resource'=>[true,['instrument_state'=>'known','uses_left'=>'51']],
            'known fractional resource'=>[true,['instrument_state'=>'known','uses_left'=>'1.5']],
            'known exhausted cost'=>[true,['instrument_state'=>'known','uses_left'=>'0']],
            'unknown cost'=>[true,['instrument_state'=>'unknown']],
            'unknown resource'=>[true,['instrument_state'=>'unknown','uses_left'=>'1','cost_amount'=>'0']],
        ];
    }

    #[DataProvider('invalidCases')]
    public function test_rejects_invalid_surplus(bool $instrument, array $changes): void
    {
        [$id, $row] = $this->context($instrument);
        if ($instrument) $row = array_replace($row, ['actual_qty'=>'1','actual_fact_qty'=>'1','instrument_state'=>'new']);
        $this->reject($id, fn () => $this->save($id, [array_replace($row, $changes)]));
    }

    public function test_edits_and_deletes_only_surplus(): void
    {
        [$id, $row] = $this->context();
        $before = $this->stockSnapshot();
        [$item] = $this->save($id, [$row]);
        $this->assertSame([$item], $this->save($id, [array_replace($row, ['id'=>$item,'cost_amount'=>'200'])]));
        $this->assertEquals('200.00', DB::table('inventory_items')->where('id',$item)->value('cost_amount'));
        $this->assertSame(1, DB::table('inventory_items')->where('inventory_id',$id)->count());
        $this->remove($id,$item);
        $this->assertFalse(DB::table('inventory_items')->where('id',$item)->exists());
        $this->assertStockUnchanged($before);
    }

    public function test_partial_requires_selection(): void
    {
        [$id,$row] = $this->context(false,'partial',false);
        $this->reject($id, fn () => $this->save($id,[$row]));
    }

    public function test_full_accepts_material_without_stock(): void
    {
        [$id,$row] = $this->context(false,'full');
        $before = $this->stockSnapshot();
        $this->assertCount(1,$this->save($id,[$row]));
        $this->assertStockUnchanged($before);
    }

    public function test_multiple_rows_are_atomic(): void
    {
        [$id,$row] = $this->context();
        $this->reject($id, fn () => $this->save($id,[$row,array_replace($row,['cost_amount'=>'-1'])]));
    }

    public function test_duplicate_edit_is_atomic(): void
    {
        [$id,$row] = $this->context();
        [$item] = $this->save($id,[$row]);
        $edit = array_replace($row,['id'=>$item,'cost_amount'=>'1']);
        $this->reject($id, fn () => $this->save($id,[$edit,$edit]));
    }

    public function test_foreign_document_row_cannot_be_edited_or_deleted(): void
    {
        [$id,$row,$payload] = $this->context();
        [$item] = $this->save($id,[$row]);
        $other = app(InventoryDraftService::class)->create($this->clinicId,$this->filialId,(int)$payload['store_id'],(int)$this->clinicUser->id,'full');
        $before = $this->snapshot($id);
        $this->reject($other, fn () => $this->save($other,[array_replace($row,['id'=>$item])]));
        $this->reject($other, fn () => $this->remove($other,$item));
        $this->assertSame($before,$this->snapshot($id));
    }

    public function test_posted_document_cannot_change(): void
    {
        [$id,$row] = $this->context();
        [$item] = $this->save($id,[$row]);
        $time = DB::selectOne('SELECT clock_timestamp()::timestamp AS value')->value;
        DB::table('inventories')->where('id',$id)->update([
            'status'=>'posted','posted_by'=>$this->clinicUser->id,
            'posted_at'=>$time,'document_date'=>$time,'updated_at'=>$time,
        ]);
        $this->reject($id, fn () => $this->save($id,[$row]));
        $this->reject($id, fn () => $this->remove($id,$item));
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

    public static function staleSurplusOperations(): array
    {
        return ['add' => ['add'], 'edit' => ['edit'], 'delete' => ['delete']];
    }

    #[DataProvider('staleSurplusOperations')]
    public function test_stale_snapshot_rejects_surplus_operation(string $operation): void
    {
        [$id, $row, $payload] = $this->context();
        [$item] = $this->save($id, [$row]);
        $this->postIncomeForSurplus($payload);
        $before = $this->snapshot($id);
        try {
            match ($operation) {
                'add' => $this->save($id, [$row]),
                'edit' => $this->save($id, [array_replace($row, ['id' => $item, 'cost_amount' => '200'])]),
                'delete' => $this->remove($id, $item),
            };
            $this->fail('Expected stale snapshot validation error.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('snapshot', $e->errors());
        }
        $this->assertSame($before, $this->snapshot($id));
    }

    public static function accountingRowOperations(): array
    {
        return ['edit' => ['edit'], 'delete' => ['delete']];
    }

    #[DataProvider('accountingRowOperations')]
    public function test_accounting_row_cannot_be_changed_as_surplus(string $operation): void
    {
        [, $row, $payload] = $this->context();
        $this->postIncomeForSurplus($payload);
        $id = app(InventoryDraftService::class)->create(
            $this->clinicId, $this->filialId, (int) $payload['store_id'],
            (int) $this->clinicUser->id, 'full'
        );
        $item = (int) DB::table('inventory_items')->where('inventory_id', $id)
            ->where('material_id', $row['material_id'])->whereNotNull('batch_id')->sole()->id;
        $this->reject($id, function () use ($operation, $id, $row, $item): void {
            if ($operation === 'edit') {
                $this->save($id, [array_replace($row, ['id' => $item])]);
            } else {
                $this->remove($id, $item);
            }
        });
    }

    public function test_nonexistent_surplus_cannot_be_deleted(): void
    {
        [$id, $row] = $this->context();
        [$item] = $this->save($id, [$row]);
        $this->remove($id, $item);
        $this->reject($id, fn () => $this->remove($id, $item));
    }
}
