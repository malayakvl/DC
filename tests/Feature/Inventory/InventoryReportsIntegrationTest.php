<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Services\Inventory\InventoryDraftService;
use App\Services\Inventory\InventoryPostingService;
use Illuminate\Support\Facades\DB;
use Tests\Support\StoreReportTestCase;

final class InventoryReportsIntegrationTest extends StoreReportTestCase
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

    private function postInventory(int $id): void
    {
        app(InventoryPostingService::class)->post($this->clinicId, $this->filialId, $id, (int) $this->clinicUser->id);
    }


    private function rows(string $function, string $arguments, array $params): array
    {
        return DB::select("SELECT * FROM core.{$function}({$arguments})", $params);
    }

    private function day(): string
    {
        return DB::selectOne('SELECT CURRENT_DATE::text AS day')->day;
    }

    private function reports(array $payload, int $material, ?string $day = null): array
    {
        $schema = 'clinic_' . $this->clinicId;
        $store = (int) $payload['store_id'];
        $date = $day ?? $this->day();
        $base = [$schema, $store];
        $balance = $day === null
            ? $this->rows('get_store_balances', '?::text,?::bigint', $base)
            : $this->rows('get_store_balances_at_date', '?::text,?::bigint,?::date', [...$base,$day]);
        return [
            'balance' => collect($balance)->where('material_id',$material)->values()->all(),
            'batches' => $this->rows('get_store_batches','?::text,?::bigint,?::date,?::bigint',[...$base,$day,$material]),
            'turnover' => $this->rows('get_store_turnover_core','?::text,?::bigint,?::date,?::date,?::bigint',[...$base,$date,$date,$material]),
            'details' => $this->rows('get_store_turnover_details','?::text,?::bigint,?::bigint,?::date,?::date',[...$base,$material,$date,$date]),
            'losses' => $this->rows('get_store_losses_core','?::text,?::bigint,?::date,?::date,?::bigint',[...$base,$date,$date,$material]),
            'resource' => collect($this->rows('get_store_instrument_resources','?::text,?::bigint,?::date',[...$base,$day]))->where('material_id',$material)->values()->all(),
            'critical' => collect($this->rows('get_critical_stock_report','?::text,?::bigint',$base))->where('material_id',$material)->values()->all(),
        ];
    }

    private function decimal(string $expected, mixed $actual): void
    {
        $this->assertNotNull($actual);
        $this->assertSame(0,bccomp($expected,(string)$actual,4));
    }

    private function countNext(array $payload, string $actual): int
    {
        $draft = app(InventoryDraftService::class);
        $id = $draft->create($this->clinicId,$this->filialId,(int)$payload['store_id'],(int)$this->clinicUser->id,'full');
        $item = DB::table('inventory_items')->where('inventory_id',$id)->sole();
        $draft->saveCounts($this->clinicId,$this->filialId,$id,[['id'=>(int)$item->id,'actual_fact_qty'=>$actual]]);
        return $id;
    }

    public function test_material_inventory_reports(): void
    {
        [$id,$row,$payload] = $this->context();
        $material = $row['material_id'];
        $before = $this->reports($payload,$material);
        $this->save($id,[$row]);
        $this->assertEquals($before,$this->reports($payload,$material));
        $this->postInventory($id);
        $r = $this->reports($payload,$material);
        $this->decimal('20',$r['balance'][0]->fact_qty);
        $this->decimal('400',$r['balance'][0]->cost_left);
        $this->assertSame('inventory',$r['batches'][0]->source_type);
        $this->assertNull($r['batches'][0]->supplier_id);
        $this->decimal('20',$r['turnover'][0]->income_fact_qty);
        $this->decimal('400',$r['turnover'][0]->income_cost);
        $this->assertSame([],$r['losses']);
        $this->decimal('0',$r['critical'][0]->period_consumption);
        $this->decimal('0',$r['critical'][0]->period_losses);
        $next = $this->countNext($payload,'10');
        $this->assertEquals($r,$this->reports($payload,$material));
        $this->postInventory($next);
        $r = $this->reports($payload,$material);
        $this->decimal('10',$r['balance'][0]->fact_qty);
        $this->decimal('200',$r['balance'][0]->cost_left);
        $this->decimal('10',$r['turnover'][0]->outcome_fact_qty);
        $this->decimal('200',$r['turnover'][0]->outcome_cost);
        $this->decimal('10',$r['turnover'][0]->closing_fact_qty);
        $this->assertCount(2,$r['details']);
        $this->assertCount(1,$r['losses']);
        $this->assertSame('inventory_shortage',$r['losses'][0]->loss_type);
        $this->assertEquals($next,$r['losses'][0]->document_id);
        $this->decimal('200',$r['losses'][0]->cost_amount);
        $this->decimal('10',$r['critical'][0]->period_losses);
        $this->decimal('0',$r['critical'][0]->period_consumption);
        $this->decimal('10',$r['critical'][0]->forecast_stock);
        $same = $this->countNext($payload,'10');
        $this->postInventory($same);
        $this->assertEquals($r,$this->reports($payload,$material));
        $historical = $this->reports($payload,$material,$this->day());
        $this->decimal('10',$historical['balance'][0]->fact_qty);
        $this->decimal('200',$historical['balance'][0]->cost_left);
        $previous = DB::selectOne('SELECT (CURRENT_DATE - 1)::text AS day')->day;
        $old = $this->reports($payload,$material,$previous);
        foreach (['balance','batches','turnover','details','losses','resource'] as $key) {
            $this->assertSame([],$old[$key],$key);
        }
    }

    public static function instrumentCases(): array
    {
        return [
            ['new',null,'100','50','new'],
            ['known','20','400','20','working'],
            ['known','0','0','0','fully_depreciated'],
            ['unknown',null,'0','0','unknown'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('instrumentCases')]
    public function test_instrument_inventory_reports(string $state,?string $remaining,string $cost,string $resource,string $status): void
    {
        [$id,$row,$payload] = $this->context(true);
        $material = $row['material_id'];
        $row = array_replace($row,['actual_qty'=>'1','actual_fact_qty'=>'1','cost_amount'=>$cost,'instrument_state'=>$state]);
        if ($remaining !== null) $row['uses_left'] = $remaining;
        $this->save($id,[$row]);
        $this->postInventory($id);
        $r = $this->reports($payload,$material);
        $this->decimal('1',$r['balance'][0]->fact_qty);
        $this->decimal($resource,$r['resource'][0]->uses_left);
        $this->decimal($cost,$r['resource'][0]->cost_left);
        $this->decimal('1',$r['resource'][0]->{$status.'_batches_count'});
        $this->decimal($resource,$r['resource'][0]->uses_total);
        $this->decimal('0',$r['resource'][0]->uses_consumed);
        $this->decimal('0',$r['resource'][0]->uses_written_off);
        $this->assertSame([],$r['losses']);
        $next = $this->countNext($payload,'0');
        $this->postInventory($next);
        $r = $this->reports($payload,$material);
        $this->decimal('0',$r['resource'][0]->fact_qty_left);
        $this->decimal('0',$r['resource'][0]->uses_left);
        $this->decimal('0',$r['resource'][0]->cost_left);
        $this->decimal('1',$r['resource'][0]->depleted_batches_count);
        $this->decimal($resource,$r['resource'][0]->uses_written_off);
        $this->decimal($cost,$r['resource'][0]->written_off_cost);
        $this->decimal('0',$r['resource'][0]->uses_consumed);
        $this->assertCount(1,$r['losses']);
        $this->assertSame('inventory_shortage',$r['losses'][0]->loss_type);
        $this->decimal('1',$r['losses'][0]->fact_qty);
        $this->decimal($resource,$r['losses'][0]->uses_qty);
        $this->decimal($cost,$r['losses'][0]->cost_amount);
        $this->decimal($resource,$r['critical'][0]->period_losses);
        $this->decimal('0',$r['critical'][0]->period_consumption);
    }
}
