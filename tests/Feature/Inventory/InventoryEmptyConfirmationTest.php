<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Services\Inventory\InventoryDraftService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\StoreReportTestCase;

final class InventoryEmptyConfirmationTest extends StoreReportTestCase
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

    public static function inventoryTypes(): array
    {
        return [['full'], ['partial']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('inventoryTypes')]
    public function test_confirmation_and_recount(string $type): void
    {
        [$id, $row] = $this->context(false, $type);
        $material = $type === 'full' ? null : $row['material_id'];
        $before = $this->stockSnapshot();
        $this->assertNull($this->confirmation($id, $material));
        $this->confirm($id, $material);
        $this->assertNotNull($this->confirmation($id, $material));
        $this->recount($id);
        $this->assertNull($this->confirmation($id, $material));
        $this->assertStockUnchanged($before);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('inventoryTypes')]
    public function test_surplus_invalidates_confirmation(string $type): void
    {
        [$id, $row] = $this->context(false, $type);
        $material = $type === 'full' ? null : $row['material_id'];
        $before = $this->stockSnapshot();
        $this->confirm($id, $material);
        [$item] = $this->save($id, [$row]);
        $this->assertNull($this->confirmation($id, $material));
        $this->reject($id, fn () => $this->confirm($id, $material));
        $this->remove($id, $item);
        $this->assertNull($this->confirmation($id, $material));
        $this->confirm($id, $material);
        $this->assertNotNull($this->confirmation($id, $material));
        $this->assertStockUnchanged($before);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('inventoryTypes')]
    public function test_stale_snapshot_and_existing_batches_rejected(string $type): void
    {
        [$id, $row, $payload] = $this->context(false, $type);
        $material = $type === 'full' ? null : $row['material_id'];
        $this->postIncomeForSurplus($payload);
        $this->reject($id, fn () => $this->confirm($id, $material));
        $this->recount($id);
        $this->reject($id, fn () => $this->confirm($id, $material));
        $this->assertNull($this->confirmation($id, $material));
    }

    public function test_wrong_confirmation_scope_rejected(): void
    {
        [$id, $row] = $this->context(false, 'partial', false);
        $this->reject($id, fn () => $this->confirm($id, $row['material_id']));
        $this->reject($id, fn () => $this->confirm($id));
        $full = app(InventoryDraftService::class)->create($this->clinicId, $this->filialId,
            (int) DB::table('inventories')->where('id', $id)->value('store_id'), (int) $this->clinicUser->id, 'full');
        $this->reject($full, fn () => $this->confirm($full, $row['material_id']));
    }

    public function test_posted_confirmation_rejected(): void
    {
        [$id, $row] = $this->context();
        $this->confirm($id, $row['material_id']);
        $time = DB::selectOne('SELECT clock_timestamp()::timestamp AS value')->value;
        DB::table('inventories')->where('id', $id)->update(['status'=>'posted','posted_by'=>$this->clinicUser->id,'posted_at'=>$time,'document_date'=>$time,'updated_at'=>$time]);
        $this->reject($id, fn () => $this->confirm($id, $row['material_id']));
    }

    public function test_wrong_filial_rejected(): void
    {
        [$id, $row] = $this->context();
        $this->reject($id, fn () => app(InventoryDraftService::class)->confirmEmpty($this->clinicId, $this->filialId+1, $id, $row['material_id']));
    }

    public function test_wrong_clinic_context_rejected(): void
    {
        [$id, $row] = $this->context();
        $before = $this->snapshot($id);
        try {
            app(InventoryDraftService::class)->confirmEmpty($this->clinicId+1, $this->filialId, $id, $row['material_id']);
            $this->fail('Expected LogicException.');
        } catch (\LogicException $e) {
            $this->assertSame('Контекст клініки не відповідає інвентаризації.', $e->getMessage());
        }
        $this->assertSame($before, $this->snapshot($id));
    }
}
