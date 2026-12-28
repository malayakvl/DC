<?php

declare(strict_types=1);

namespace Tests\Feature\StockTransfer;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\StoreReportTestCase;
use App\Services\Inventory\InventoryDraftService;
use App\Services\Inventory\InventoryPostingService;
use PHPUnit\Framework\Attributes\DataProvider;
use App\Services\Inventory\BatchAllocationService;
final class TransferStoreBatchTest extends StoreReportTestCase
{
    public static function expiryTransferCases(): array
    {
        return [
            'valid expiry date' => [30, true],
            'expired batch' => [-30, false],
            'without expiry date' => [null, true],
        ];
    }

    public static function invalidTransferQuantityCases(): array
    {
        return [
            'zero quantity' => ['0'],
            'negative quantity' => ['-1'],
            'quantity exceeds stock' => ['21'],
            'invalid decimal precision' => ['1.00001'],
            'not a number' => ['NaN'],
            'infinite quantity' => ['Infinity'],
        ];
    }

    private function decimal(
        string $expected,
        mixed $actual,
        int $scale = 4,
        string $message = ''
    ): void {
        $this->assertNotNull($actual);

        $this->assertSame(
            0,
            bccomp($expected, (string) $actual, $scale),
            "{$message} Expected: {$expected}, actual: {$actual}"
        );
    }

    private function createDestinationStore(): int
    {
        return (int) DB::table(
            $this->clinicTable('stores')
        )->insertGetId([
            'name' => 'Transfer Store ' . Str::uuid(),
            'clinic_id' => $this->clinicId,
            'filial_id' => $this->filialId,
            'user_id' => $this->clinicUser->id,
            'is_main' => false,
        ]);
    }

    private function createTransfer(
        int $from,
        int $to,
        int $materialId,
        string $factQty
    ): array {
        $transferId = (int) DB::table(
            $this->clinicTable('stock_transfers')
        )->insertGetId([
            'filial_id' => $this->filialId,
            'store_from_id' => $from,
            'store_to_id' => $to,
            'transfer_number' => 'TEST-' . Str::uuid(),
            'transfer_date' => now(),
            'status' => 'draft',
            'created_by' => $this->clinicUser->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $itemId = (int) DB::table(
            $this->clinicTable('stock_transfer_items')
        )->insertGetId([
            'transfer_id' => $transferId,
            'material_id' => $materialId,
            'qty' => '0',
            'fact_qty' => $factQty,
            'cost_amount' => '0',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$transferId, $itemId];
    }

    private function transferBatch(
        int $transferId,
        int $itemId,
        int $batchId,
        string $factQty
    ): int {
        return (int) DB::selectOne(
            'SELECT core.transfer_store_batch(
                CAST(? AS text),
                CAST(? AS bigint),
                CAST(? AS bigint),
                CAST(? AS bigint),
                CAST(? AS numeric)
            ) AS batch_id',
            [
                'clinic_' . (int) $this->clinicId,
                $transferId,
                $itemId,
                $batchId,
                $factQty,
            ]
        )->batch_id;
    }

    public function test_partial_material_transfer_preserves_stock_and_cost(): void
    {
        $this->createReportContext();

        $payload = $this->createPostedInvoice();

        $schema = 'clinic_' . (int) $this->clinicId;

        DB::statement(
            "SET LOCAL search_path TO {$schema}, public, core"
        );

        $from = (int) $payload['store_id'];
        $to = $this->createDestinationStore();

        $materialId = (int) $payload['rows'][0]['product_id'];

        $batches = DB::table(
            $this->clinicTable('store_batches')
        );

        $source = (clone $batches)
            ->where('store_id', $from)
            ->where('material_id', $materialId)
            ->sole();

        // 1. Verify initial stock.

        $this->decimal('2', $source->qty_left);
        $this->decimal('20', $source->fact_qty_left);
        $this->decimal('200', $source->cost_left, 2);

        $this->assertNull($source->uses_total);
        $this->assertNull($source->uses_left);

        // 2. Create transfer document.

        [$transferId, $itemId] = $this->createTransfer(
            $from,
            $to,
            $materialId,
            '5'
        );

        $before = $this->stockSnapshot();

        // 3. Transfer five actual units.

        $childId = $this->transferBatch(
            $transferId,
            $itemId,
            (int) $source->id,
            '5'
        );

        $this->assertGreaterThan(0, $childId);

        $this->assertNotEquals(
            $source->id,
            $childId
        );

        // 4. Verify source batch.

        $sourceAfter = (clone $batches)
            ->where('id', $source->id)
            ->sole();

        $this->decimal('2', $sourceAfter->qty);
        $this->decimal('20', $sourceAfter->fact_qty);
        $this->decimal('200', $sourceAfter->cost_total, 2);

        $this->decimal('1.5', $sourceAfter->qty_left);
        $this->decimal('15', $sourceAfter->fact_qty_left);
        $this->decimal('150', $sourceAfter->cost_left, 2);

        // 5. Verify destination batch.

        $child = (clone $batches)
            ->where('id', $childId)
            ->sole();

        $this->assertEquals($to, $child->store_id);
        $this->assertEquals($materialId, $child->material_id);
        $this->assertEquals($source->id, $child->parent_batch_id);

        $this->assertSame(
            'stock_transfer',
            $child->source_type
        );

        $this->assertEquals($transferId, $child->source_id);
        $this->assertEquals($itemId, $child->source_item_id);

        $this->decimal('0.5', $child->qty);
        $this->decimal('0.5', $child->qty_left);

        $this->decimal('5', $child->fact_qty);
        $this->decimal('5', $child->fact_qty_left);

        $this->decimal('50', $child->cost_total, 2);
        $this->decimal('50', $child->cost_left, 2);
        $this->decimal('10', $child->price_per_unit, 8);

        $this->assertNull($child->uses_total);
        $this->assertNull($child->uses_left);

        // 6. Verify batch provenance.

        foreach ([
                     'supplier_id',
                     'producer_id',
                     'invoice_id',
                     'expiry_date',
                     'arrived_at',
                     'instrument_history_unknown',
                 ] as $field) {
            $this->assertSame(
                $source->$field,
                $child->$field,
                "Batch provenance changed: {$field}"
            );
        }

        // 7. Verify exactly two stock movements.

        $movements = DB::table(
            $this->clinicTable('store_movements')
        )
            ->where('document_type', 'stock_transfer')
            ->where('document_id', $transferId)
            ->orderBy('direction')
            ->get();

        $this->assertCount(2, $movements);

        $out = $movements[0];
        $in = $movements[1];

        $this->assertEquals(-1, $out->direction);
        $this->assertEquals(1, $in->direction);

        $this->assertEquals($from, $out->store_id);
        $this->assertEquals($to, $in->store_id);

        $this->assertEquals($source->id, $out->batch_id);
        $this->assertEquals($childId, $in->batch_id);

        foreach ([$out, $in] as $movement) {
            $this->assertEquals(
                $materialId,
                $movement->material_id
            );

            $this->assertEquals(
                $itemId,
                $movement->transfer_item_id
            );

            $this->assertNull($movement->act_item_id);
            $this->assertNull($movement->inventory_item_id);

            $this->decimal('0.5', $movement->qty);
            $this->decimal('5', $movement->fact_qty);
            $this->decimal('0', $movement->uses_qty);
            $this->decimal('50', $movement->cost_amount, 2);
        }

        // 8. Verify aggregate store balances.

        $balances = DB::table(
            $this->clinicTable('store_balances')
        )->where('material_id', $materialId);

        $fromBalance = (clone $balances)
            ->where('store_id', $from)
            ->sole();

        $toBalance = (clone $balances)
            ->where('store_id', $to)
            ->sole();

        $this->decimal('1.5', $fromBalance->qty);
        $this->decimal('15', $fromBalance->fact_qty);

        $this->decimal('0.5', $toBalance->qty);
        $this->decimal('5', $toBalance->fact_qty);

        // 9. Verify clinic-wide stock conservation.

        $totals = (clone $batches)
            ->where('material_id', $materialId)
            ->selectRaw('
                SUM(qty_left) AS qty,
                SUM(fact_qty_left) AS fact_qty,
                SUM(cost_left) AS cost
            ')
            ->first();

        $this->decimal('2', $totals->qty);
        $this->decimal('20', $totals->fact_qty);
        $this->decimal('200', $totals->cost, 2);

        // 10. Verify unrelated stock remains unchanged.

        $after = $this->stockSnapshot();

        $this->assertSame(
            $before['supplier_movements'],
            $after['supplier_movements']
        );

        $this->assertCount(
            count($before['store_batches']) + 1,
            $after['store_batches']
        );

        $this->assertCount(
            count($before['store_movements']) + 2,
            $after['store_movements']
        );

        $this->assertCount(
            count($before['store_balances']) + 1,
            $after['store_balances']
        );

        $this->assertSame(
            array_values(array_filter(
                $before['store_batches'],
                fn ($row) => (int) $row['id'] !== (int) $source->id
            )),
            array_values(array_filter(
                $after['store_batches'],
                fn ($row) => !in_array(
                    (int) $row['id'],
                    [(int) $source->id, $childId],
                    true
                )
            ))
        );

        $this->assertSame(
            $before['store_movements'],
            array_values(array_filter(
                $after['store_movements'],
                fn ($row) => !(
                    $row['document_type'] === 'stock_transfer'
                    && (int) $row['document_id'] === $transferId
                )
            ))
        );

        $unrelatedBalance = fn ($row) => !(
            (int) $row['material_id'] === $materialId
            && in_array(
                (int) $row['store_id'],
                [$from, $to],
                true
            )
        );

        $this->assertSame(
            array_values(array_filter(
                $before['store_balances'],
                $unrelatedBalance
            )),
            array_values(array_filter(
                $after['store_balances'],
                $unrelatedBalance
            ))
        );

        // 11. SQL primitive must not post the document.

        $this->assertSame(
            'draft',
            DB::table($this->clinicTable('stock_transfers'))
                ->where('id', $transferId)
                ->value('status')
        );
    }

    public function test_full_material_transfer_preserves_stock_and_cost(): void
    {
        $this->createReportContext();

        $payload = $this->createPostedInvoice();

        $schema = 'clinic_' . (int) $this->clinicId;

        DB::statement(
            "SET LOCAL search_path TO {$schema}, public, core"
        );

        $from = (int) $payload['store_id'];
        $to = $this->createDestinationStore();

        $materialId = (int) $payload['rows'][0]['product_id'];

        $batches = DB::table(
            $this->clinicTable('store_batches')
        );

        $source = (clone $batches)
            ->where('store_id', $from)
            ->where('material_id', $materialId)
            ->sole();

        // 1. Verify initial stock.

        $this->decimal('2', $source->qty_left);
        $this->decimal('20', $source->fact_qty_left);
        $this->decimal('200', $source->cost_left, 2);

        // 2. Create transfer for the entire batch.

        [$transferId, $itemId] = $this->createTransfer(
            $from,
            $to,
            $materialId,
            '20'
        );

        $before = $this->stockSnapshot();

        $childId = $this->transferBatch(
            $transferId,
            $itemId,
            (int) $source->id,
            '20'
        );

        $this->assertNotEquals($source->id, $childId);

        // 3. Source batch must remain in history.

        $sourceAfter = (clone $batches)
            ->where('id', $source->id)
            ->sole();

        $this->decimal('2', $sourceAfter->qty);
        $this->decimal('20', $sourceAfter->fact_qty);
        $this->decimal('200', $sourceAfter->cost_total, 2);

        // All remaining quantities and cost must be zero.

        $this->decimal('0', $sourceAfter->qty_left);
        $this->decimal('0', $sourceAfter->fact_qty_left);
        $this->decimal('0', $sourceAfter->cost_left, 2);

        // 4. Destination receives the entire batch.

        $child = (clone $batches)
            ->where('id', $childId)
            ->sole();

        $this->assertEquals($to, $child->store_id);
        $this->assertEquals($materialId, $child->material_id);
        $this->assertEquals($source->id, $child->parent_batch_id);

        $this->assertSame('stock_transfer', $child->source_type);
        $this->assertEquals($transferId, $child->source_id);
        $this->assertEquals($itemId, $child->source_item_id);

        $this->decimal('2', $child->qty);
        $this->decimal('2', $child->qty_left);

        $this->decimal('20', $child->fact_qty);
        $this->decimal('20', $child->fact_qty_left);

        $this->decimal('200', $child->cost_total, 2);
        $this->decimal('200', $child->cost_left, 2);
        $this->decimal('10', $child->price_per_unit, 8);

        $this->assertNull($child->uses_total);
        $this->assertNull($child->uses_left);

        foreach ([
                     'supplier_id',
                     'producer_id',
                     'invoice_id',
                     'expiry_date',
                     'arrived_at',
                     'instrument_history_unknown',
                 ] as $field) {
            $this->assertSame(
                $source->$field,
                $child->$field,
                "Batch provenance changed: {$field}"
            );
        }

        // 5. Verify mirrored movements.

        $movements = DB::table(
            $this->clinicTable('store_movements')
        )
            ->where('document_type', 'stock_transfer')
            ->where('document_id', $transferId)
            ->orderBy('direction')
            ->get();

        $this->assertCount(2, $movements);

        $out = $movements[0];
        $in = $movements[1];

        $this->assertEquals(-1, $out->direction);
        $this->assertEquals(1, $in->direction);

        $this->assertEquals($from, $out->store_id);
        $this->assertEquals($to, $in->store_id);

        $this->assertEquals($source->id, $out->batch_id);
        $this->assertEquals($childId, $in->batch_id);

        foreach ([$out, $in] as $movement) {
            $this->assertEquals($materialId, $movement->material_id);
            $this->assertEquals($itemId, $movement->transfer_item_id);

            $this->assertNull($movement->act_item_id);
            $this->assertNull($movement->inventory_item_id);

            $this->decimal('2', $movement->qty);
            $this->decimal('20', $movement->fact_qty);
            $this->decimal('0', $movement->uses_qty);
            $this->decimal('200', $movement->cost_amount, 2);
        }

        // 6. Verify aggregate balances.

        $balances = DB::table(
            $this->clinicTable('store_balances')
        )->where('material_id', $materialId);

        $fromBalance = (clone $balances)
            ->where('store_id', $from)
            ->sole();

        $toBalance = (clone $balances)
            ->where('store_id', $to)
            ->sole();

        $this->decimal('0', $fromBalance->qty);
        $this->decimal('0', $fromBalance->fact_qty);

        $this->decimal('2', $toBalance->qty);
        $this->decimal('20', $toBalance->fact_qty);

        // 7. Verify clinic-wide stock conservation.

        $totals = (clone $batches)
            ->where('material_id', $materialId)
            ->selectRaw('
            SUM(qty_left) AS qty,
            SUM(fact_qty_left) AS fact_qty,
            SUM(cost_left) AS cost
        ')
            ->first();

        $this->decimal('2', $totals->qty);
        $this->decimal('20', $totals->fact_qty);
        $this->decimal('200', $totals->cost, 2);

        // 8. Verify absence of extra stock operations.

        $after = $this->stockSnapshot();

        $this->assertSame(
            $before['supplier_movements'],
            $after['supplier_movements']
        );

        $this->assertCount(
            count($before['store_batches']) + 1,
            $after['store_batches']
        );

        $this->assertCount(
            count($before['store_movements']) + 2,
            $after['store_movements']
        );

        $this->assertCount(
            count($before['store_balances']) + 1,
            $after['store_balances']
        );

        // 9. SQL primitive must not post the document.

        $this->assertSame(
            'draft',
            DB::table($this->clinicTable('stock_transfers'))
                ->where('id', $transferId)
                ->value('status')
        );
    }

    public function test_fractional_transfers_preserve_rounding_and_total_cost(): void
    {
        $this->createReportContext();

        $payload = $this->createPostedInvoice();

        $schema = 'clinic_' . (int) $this->clinicId;

        DB::statement(
            "SET LOCAL search_path TO {$schema}, public, core"
        );

        $from = (int) $payload['store_id'];
        $to = $this->createDestinationStore();

        $materialId = (int) $payload['rows'][0]['product_id'];

        $batches = DB::table(
            $this->clinicTable('store_batches')
        );

        $source = (clone $batches)
            ->where('store_id', $from)
            ->where('material_id', $materialId)
            ->sole();

        $this->decimal('2', $source->qty_left);
        $this->decimal('20', $source->fact_qty_left);
        $this->decimal('200', $source->cost_left, 2);

        $before = $this->stockSnapshot();

        $cases = [
            [
                'fact_qty' => '6.6667',
                'qty' => '0.6667',
                'cost' => '66.67',
                'remaining_fact' => '13.3333',
                'remaining_qty' => '1.3333',
                'remaining_cost' => '133.33',
            ],
            [
                'fact_qty' => '6.6667',
                'qty' => '0.6666',
                'cost' => '66.66',
                'remaining_fact' => '6.6666',
                'remaining_qty' => '0.6667',
                'remaining_cost' => '66.67',
            ],
            [
                'fact_qty' => '6.6666',
                'qty' => '0.6667',
                'cost' => '66.67',
                'remaining_fact' => '0',
                'remaining_qty' => '0',
                'remaining_cost' => '0',
            ],
        ];

        $childIds = [];

        foreach ($cases as $index => $case) {
            [$transferId, $itemId] = $this->createTransfer(
                $from,
                $to,
                $materialId,
                $case['fact_qty']
            );

            $childId = $this->transferBatch(
                $transferId,
                $itemId,
                (int) $source->id,
                $case['fact_qty']
            );

            $childIds[] = $childId;

            $sourceAfter = (clone $batches)
                ->where('id', $source->id)
                ->sole();

            $child = (clone $batches)
                ->where('id', $childId)
                ->sole();

            $message = 'Transfer #' . ($index + 1);

            // Verify source remainder.

            $this->decimal(
                $case['remaining_fact'],
                $sourceAfter->fact_qty_left,
                4,
                $message
            );

            $this->decimal(
                $case['remaining_qty'],
                $sourceAfter->qty_left,
                4,
                $message
            );

            $this->decimal(
                $case['remaining_cost'],
                $sourceAfter->cost_left,
                2,
                $message
            );

            // Verify destination batch.

            $this->decimal($case['qty'], $child->qty);
            $this->decimal($case['qty'], $child->qty_left);

            $this->decimal(
                $case['fact_qty'],
                $child->fact_qty
            );

            $this->decimal(
                $case['fact_qty'],
                $child->fact_qty_left
            );

            $this->decimal(
                $case['cost'],
                $child->cost_total,
                2
            );

            $this->decimal(
                $case['cost'],
                $child->cost_left,
                2
            );

            $this->assertEquals(
                $source->id,
                $child->parent_batch_id
            );

            $this->assertEquals($to, $child->store_id);
            $this->assertEquals($materialId, $child->material_id);

            // Verify mirrored movements.

            $movements = DB::table(
                $this->clinicTable('store_movements')
            )
                ->where('document_type', 'stock_transfer')
                ->where('document_id', $transferId)
                ->orderBy('direction')
                ->get();

            $this->assertCount(2, $movements);

            $this->assertEquals(-1, $movements[0]->direction);
            $this->assertEquals(1, $movements[1]->direction);

            $this->assertEquals($from, $movements[0]->store_id);
            $this->assertEquals($to, $movements[1]->store_id);

            $this->assertEquals(
                $source->id,
                $movements[0]->batch_id
            );

            $this->assertEquals(
                $childId,
                $movements[1]->batch_id
            );

            foreach ($movements as $movement) {
                $this->assertEquals(
                    $itemId,
                    $movement->transfer_item_id
                );

                $this->decimal(
                    $case['qty'],
                    $movement->qty
                );

                $this->decimal(
                    $case['fact_qty'],
                    $movement->fact_qty
                );

                $this->decimal(
                    $case['cost'],
                    $movement->cost_amount,
                    2
                );

                $this->decimal('0', $movement->uses_qty);
            }

            // Verify conservation after every transfer.

            $totals = (clone $batches)
                ->where('material_id', $materialId)
                ->selectRaw('
                SUM(qty_left) AS qty,
                SUM(fact_qty_left) AS fact_qty,
                SUM(cost_left) AS cost
            ')
                ->first();

            $this->decimal('2', $totals->qty);
            $this->decimal('20', $totals->fact_qty);
            $this->decimal('200', $totals->cost, 2);
        }

        // All three destination batches must be distinct.

        $this->assertCount(3, array_unique($childIds));

        // Verify final source balance.

        $balances = DB::table(
            $this->clinicTable('store_balances')
        )->where('material_id', $materialId);

        $fromBalance = (clone $balances)
            ->where('store_id', $from)
            ->sole();

        $toBalance = (clone $balances)
            ->where('store_id', $to)
            ->sole();

        $this->decimal('0', $fromBalance->qty);
        $this->decimal('0', $fromBalance->fact_qty);

        $this->decimal('2', $toBalance->qty);
        $this->decimal('20', $toBalance->fact_qty);

        // Verify final destination batch totals.

        $destinationTotals = (clone $batches)
            ->where('store_id', $to)
            ->where('material_id', $materialId)
            ->selectRaw('
            SUM(qty_left) AS qty,
            SUM(fact_qty_left) AS fact_qty,
            SUM(cost_left) AS cost
        ')
            ->first();

        $this->decimal('2', $destinationTotals->qty);
        $this->decimal('20', $destinationTotals->fact_qty);
        $this->decimal('200', $destinationTotals->cost, 2);

        // Verify no additional financial operations.

        $after = $this->stockSnapshot();

        $this->assertSame(
            $before['supplier_movements'],
            $after['supplier_movements']
        );

        $this->assertCount(
            count($before['store_batches']) + 3,
            $after['store_batches']
        );

        $this->assertCount(
            count($before['store_movements']) + 6,
            $after['store_movements']
        );

        $this->assertCount(
            count($before['store_balances']) + 1,
            $after['store_balances']
        );
    }

    public static function instrumentTransferCases(): array
    {
        return [
            'new instrument' => [
                'new', '1000', null, null,
                '50', '50', '1000', false,
            ],

            'partially consumed instrument' => [
                'new', '1000', null, '20',
                '50', '30', '600', false,
            ],

            'fully amortized instrument' => [
                'new', '1000', null, '50',
                '50', '0', '0', false,
            ],

            'known remaining resource' => [
                'known', '400', '20', null,
                '20', '20', '400', false,
            ],

            'unknown instrument history' => [
                'unknown', '0', null, null,
                '50', '0', '0', true,
            ],
        ];
    }

    #[DataProvider('instrumentTransferCases')]
    public function test_instrument_transfer_preserves_resource_and_cost(
        string $state,
        string $initialCost,
        ?string $initialRemaining,
        ?string $consumeUses,
        string $expectedTotalUses,
        string $expectedRemainingUses,
        string $expectedRemainingCost,
        bool $unknown
    ): void {
        $this->createReportContext([
            'inventory-create',
            'inventory-view',
            'inventory-edit',
            'inventory-post',
        ]);

        $payload = $this->createInvoicePayload();

        $schema = 'clinic_' . (int) $this->clinicId;

        DB::statement(
            "SET LOCAL search_path TO {$schema}, public, core"
        );

        $from = (int) $payload['store_id'];
        $to = $this->createDestinationStore();

        $materialId = (int) $payload['rows'][0]['product_id'];

        // 1. Prepare instrument catalog entry.

        DB::table($this->clinicTable('materials'))
            ->where('id', $materialId)
            ->update([
                'is_instrument' => true,
                'expected_uses' => 50,
            ]);

        // 2. Create instrument through real inventory posting.

        $draftService = app(InventoryDraftService::class);

        $inventoryId = $draftService->create(
            $this->clinicId,
            $this->filialId,
            $from,
            (int) $this->clinicUser->id,
            'partial'
        );

        $draftService->addMaterials(
            $this->clinicId,
            $this->filialId,
            $inventoryId,
            [$materialId]
        );

        $row = [
            'material_id' => $materialId,
            'actual_qty' => '1',
            'actual_fact_qty' => '1',
            'cost_amount' => $initialCost,
            'instrument_state' => $state,
        ];

        if ($initialRemaining !== null) {
            $row['uses_left'] = $initialRemaining;
        }

        $draftService->saveSurplus(
            $this->clinicId,
            $this->filialId,
            $inventoryId,
            [$row]
        );

        app(InventoryPostingService::class)->post(
            $this->clinicId,
            $this->filialId,
            $inventoryId,
            (int) $this->clinicUser->id
        );

        $this->assertSame(
            'posted',
            DB::table($this->clinicTable('inventories'))
                ->where('id', $inventoryId)
                ->value('status')
        );

        // 3. Consume instrument resource through a real act.

        if ($consumeUses !== null) {
            $this->postInventoryAct(
                $from,
                $materialId,
                $consumeUses
            );
        }

        $batches = DB::table(
            $this->clinicTable('store_batches')
        );

        $source = (clone $batches)
            ->where('store_id', $from)
            ->where('material_id', $materialId)
            ->sole();

        // 4. Verify initial instrument state.

        $this->decimal('1', $source->qty_left);
        $this->decimal('1', $source->fact_qty_left);

        $this->decimal(
            $expectedTotalUses,
            $source->uses_total
        );

        $this->decimal(
            $expectedRemainingUses,
            $source->uses_left
        );

        $this->decimal(
            $initialCost,
            $source->cost_total,
            2
        );

        $this->decimal(
            $expectedRemainingCost,
            $source->cost_left,
            2
        );

        $this->assertSame(
            $unknown,
            (bool) $source->instrument_history_unknown
        );

        // 5. Transfer one physical instrument.

        [$transferId, $itemId] = $this->createTransfer(
            $from,
            $to,
            $materialId,
            '1'
        );

        $before = $this->stockSnapshot();

        $childId = $this->transferBatch(
            $transferId,
            $itemId,
            (int) $source->id,
            '1'
        );

        $this->assertNotEquals($source->id, $childId);

        // 6. Source batch must remain in history.

        $sourceAfter = (clone $batches)
            ->where('id', $source->id)
            ->sole();

        $this->decimal('0', $sourceAfter->qty_left);
        $this->decimal('0', $sourceAfter->fact_qty_left);
        $this->decimal('0', $sourceAfter->uses_left);
        $this->decimal('0', $sourceAfter->cost_left, 2);

        // Original accounting parameters remain immutable.

        foreach ([
                     'qty',
                     'fact_qty',
                     'uses_total',
                     'cost_total',
                     'price_per_unit',
                     'instrument_history_unknown',
                 ] as $field) {
            $this->assertSame(
                $source->$field,
                $sourceAfter->$field,
                "Source batch changed: {$field}"
            );
        }

        // 7. Destination receives the same instrument state.

        $child = (clone $batches)
            ->where('id', $childId)
            ->sole();

        $this->assertEquals($to, $child->store_id);
        $this->assertEquals($materialId, $child->material_id);
        $this->assertEquals($source->id, $child->parent_batch_id);

        $this->assertSame('stock_transfer', $child->source_type);
        $this->assertEquals($transferId, $child->source_id);
        $this->assertEquals($itemId, $child->source_item_id);

        $this->decimal('1', $child->qty);
        $this->decimal('1', $child->qty_left);

        $this->decimal('1', $child->fact_qty);
        $this->decimal('1', $child->fact_qty_left);

        $this->decimal(
            $expectedTotalUses,
            $child->uses_total
        );

        $this->decimal(
            $expectedRemainingUses,
            $child->uses_left
        );

        $this->decimal(
            $initialCost,
            $child->cost_total,
            2
        );

        $this->decimal(
            $expectedRemainingCost,
            $child->cost_left,
            2
        );

        $this->decimal(
            (string) $source->price_per_unit,
            $child->price_per_unit,
            8
        );

        $this->assertSame(
            $unknown,
            (bool) $child->instrument_history_unknown
        );

        // 8. Verify batch provenance.

        foreach ([
                     'supplier_id',
                     'producer_id',
                     'invoice_id',
                     'expiry_date',
                     'arrived_at',
                 ] as $field) {
            $this->assertSame(
                $source->$field,
                $child->$field,
                "Batch provenance changed: {$field}"
            );
        }

        // 9. Verify exactly two mirrored movements.

        $movements = DB::table(
            $this->clinicTable('store_movements')
        )
            ->where('document_type', 'stock_transfer')
            ->where('document_id', $transferId)
            ->orderBy('direction')
            ->get();

        $this->assertCount(2, $movements);

        $out = $movements[0];
        $in = $movements[1];

        $this->assertEquals(-1, $out->direction);
        $this->assertEquals(1, $in->direction);

        $this->assertEquals($from, $out->store_id);
        $this->assertEquals($to, $in->store_id);

        $this->assertEquals($source->id, $out->batch_id);
        $this->assertEquals($childId, $in->batch_id);

        foreach ($movements as $movement) {
            $this->assertEquals(
                $materialId,
                $movement->material_id
            );

            $this->assertEquals(
                $itemId,
                $movement->transfer_item_id
            );

            $this->assertNull($movement->act_item_id);
            $this->assertNull($movement->inventory_item_id);

            $this->decimal('1', $movement->qty);
            $this->decimal('1', $movement->fact_qty);

            $this->decimal(
                $expectedRemainingUses,
                $movement->uses_qty
            );

            $this->decimal(
                $expectedRemainingCost,
                $movement->cost_amount,
                2
            );
        }

        // 10. Verify physical store balances.

        $balances = DB::table(
            $this->clinicTable('store_balances')
        )->where('material_id', $materialId);

        $fromBalance = (clone $balances)
            ->where('store_id', $from)
            ->sole();

        $toBalance = (clone $balances)
            ->where('store_id', $to)
            ->sole();

        $this->decimal('0', $fromBalance->qty);
        $this->decimal('0', $fromBalance->fact_qty);

        $this->decimal('1', $toBalance->qty);
        $this->decimal('1', $toBalance->fact_qty);

        // 11. Verify clinic-wide conservation.

        $totals = (clone $batches)
            ->where('material_id', $materialId)
            ->selectRaw('
            SUM(qty_left) AS qty,
            SUM(fact_qty_left) AS fact_qty,
            SUM(uses_left) AS uses,
            SUM(cost_left) AS cost
        ')
            ->first();

        $this->decimal('1', $totals->qty);
        $this->decimal('1', $totals->fact_qty);

        $this->decimal(
            $expectedRemainingUses,
            $totals->uses
        );

        $this->decimal(
            $expectedRemainingCost,
            $totals->cost,
            2
        );

        // 12. Verify absence of extra stock operations.

        $after = $this->stockSnapshot();

        $this->assertSame(
            $before['supplier_movements'],
            $after['supplier_movements']
        );

        $this->assertCount(
            count($before['store_batches']) + 1,
            $after['store_batches']
        );

        $this->assertCount(
            count($before['store_movements']) + 2,
            $after['store_movements']
        );

        $this->assertCount(
            count($before['store_balances']) + 1,
            $after['store_balances']
        );

        $this->assertSame(
            'draft',
            DB::table($this->clinicTable('stock_transfers'))
                ->where('id', $transferId)
                ->value('status')
        );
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

    public function test_instrument_amortization_continues_after_transfer(): void
    {
        $this->createReportContext([
            'inventory-create',
            'inventory-view',
            'inventory-edit',
            'inventory-post',
        ]);

        $payload = $this->createInvoicePayload();

        $schema = 'clinic_' . (int) $this->clinicId;

        DB::statement(
            "SET LOCAL search_path TO {$schema}, public, core"
        );

        $from = (int) $payload['store_id'];
        $to = $this->createDestinationStore();

        $materialId = (int) $payload['rows'][0]['product_id'];

        // 1. Prepare instrument.

        DB::table($this->clinicTable('materials'))
            ->where('id', $materialId)
            ->update([
                'is_instrument' => true,
                'expected_uses' => 50,
            ]);

        $draftService = app(InventoryDraftService::class);

        $inventoryId = $draftService->create(
            $this->clinicId,
            $this->filialId,
            $from,
            (int) $this->clinicUser->id,
            'partial'
        );

        $draftService->addMaterials(
            $this->clinicId,
            $this->filialId,
            $inventoryId,
            [$materialId]
        );

        $draftService->saveSurplus(
            $this->clinicId,
            $this->filialId,
            $inventoryId,
            [[
                'material_id' => $materialId,
                'actual_qty' => '1',
                'actual_fact_qty' => '1',
                'cost_amount' => '1000',
                'instrument_state' => 'new',
            ]]
        );

        app(InventoryPostingService::class)->post(
            $this->clinicId,
            $this->filialId,
            $inventoryId,
            (int) $this->clinicUser->id
        );

        $batches = DB::table(
            $this->clinicTable('store_batches')
        );

        $source = (clone $batches)
            ->where('store_id', $from)
            ->where('material_id', $materialId)
            ->sole();

        $this->decimal('50', $source->uses_total);
        $this->decimal('50', $source->uses_left);
        $this->decimal('1000', $source->cost_total, 2);
        $this->decimal('1000', $source->cost_left, 2);

        // 2. Consume 20 uses at the source store.

        $this->postInventoryAct(
            $from,
            $materialId,
            '20'
        );

        $source = (clone $batches)
            ->where('id', $source->id)
            ->sole();

        $this->decimal('30', $source->uses_left);
        $this->decimal('600', $source->cost_left, 2);
        $this->decimal('1', $source->fact_qty_left);

        // 3. Transfer partially consumed instrument.

        [$transferId, $itemId] = $this->createTransfer(
            $from,
            $to,
            $materialId,
            '1'
        );

        $childId = $this->transferBatch(
            $transferId,
            $itemId,
            (int) $source->id,
            '1'
        );

        $sourceAfter = (clone $batches)
            ->where('id', $source->id)
            ->sole();

        $child = (clone $batches)
            ->where('id', $childId)
            ->sole();

        $this->decimal('0', $sourceAfter->qty_left);
        $this->decimal('0', $sourceAfter->fact_qty_left);
        $this->decimal('0', $sourceAfter->uses_left);
        $this->decimal('0', $sourceAfter->cost_left, 2);

        $this->decimal('50', $child->uses_total);
        $this->decimal('30', $child->uses_left);
        $this->decimal('1000', $child->cost_total, 2);
        $this->decimal('600', $child->cost_left, 2);

        $this->assertEquals(
            $source->id,
            $child->parent_batch_id
        );

        // 4. Consume another 10 uses at destination.

        $actId = $this->postInventoryAct(
            $to,
            $materialId,
            '10'
        );

        $child = (clone $batches)
            ->where('id', $childId)
            ->sole();

        $this->decimal('50', $child->uses_total);
        $this->decimal('20', $child->uses_left);
        $this->decimal('1000', $child->cost_total, 2);
        $this->decimal('400', $child->cost_left, 2);

        $this->decimal('1', $child->qty_left);
        $this->decimal('1', $child->fact_qty_left);

        $movement = DB::table(
            $this->clinicTable('store_movements')
        )
            ->where('document_type', 'act')
            ->where('document_id', $actId)
            ->where('batch_id', $childId)
            ->sole();

        $this->assertEquals(-1, $movement->direction);
        $this->assertEquals($to, $movement->store_id);

        $this->decimal('0', $movement->qty);
        $this->decimal('0', $movement->fact_qty);
        $this->decimal('10', $movement->uses_qty);
        $this->decimal('200', $movement->cost_amount, 2);

        // 5. Fully amortize instrument at destination.

        $lastActId = $this->postInventoryAct(
            $to,
            $materialId,
            '20'
        );

        $child = (clone $batches)
            ->where('id', $childId)
            ->sole();

        $this->decimal('50', $child->uses_total);
        $this->decimal('0', $child->uses_left);
        $this->decimal('1000', $child->cost_total, 2);
        $this->decimal('0', $child->cost_left, 2);

        // Physical instrument must remain available.

        $this->decimal('1', $child->qty_left);
        $this->decimal('1', $child->fact_qty_left);

        $lastMovement = DB::table(
            $this->clinicTable('store_movements')
        )
            ->where('document_type', 'act')
            ->where('document_id', $lastActId)
            ->where('batch_id', $childId)
            ->sole();

        $this->assertEquals(-1, $lastMovement->direction);
        $this->assertEquals($to, $lastMovement->store_id);

        $this->decimal('20', $lastMovement->uses_qty);
        $this->decimal('400', $lastMovement->cost_amount, 2);

        $this->decimal('0', $lastMovement->qty);
        $this->decimal('0', $lastMovement->fact_qty);

        // 6. Continue using fully amortized instrument.

        $beforeZeroCostUse = $this->stockSnapshot();

        $this->postInventoryAct(
            $to,
            $materialId,
            '3'
        );

        // Zero-cost uses must not modify warehouse stock.

        $this->assertStockUnchanged($beforeZeroCostUse);

        $child = (clone $batches)
            ->where('id', $childId)
            ->sole();

        $this->decimal('0', $child->uses_left);
        $this->decimal('0', $child->cost_left, 2);
        $this->decimal('1', $child->qty_left);
        $this->decimal('1', $child->fact_qty_left);

        // 7. Source batch must remain unchanged.

        $sourceFinal = (clone $batches)
            ->where('id', $source->id)
            ->sole();

        $this->assertSame(
            (array) $sourceAfter,
            (array) $sourceFinal
        );

        // 8. Verify total actual consumption.

        $consumption = DB::table(
            $this->clinicTable('store_movements')
        )
            ->where('material_id', $materialId)
            ->where('document_type', 'act')
            ->where('direction', -1)
            ->selectRaw('
            SUM(uses_qty) AS uses,
            SUM(cost_amount) AS cost,
            SUM(fact_qty) AS fact_qty
        ')
            ->first();

        $this->decimal('50', $consumption->uses);
        $this->decimal('1000', $consumption->cost, 2);
        $this->decimal('0', $consumption->fact_qty);

        // 9. Verify final physical balances.

        $balances = DB::table(
            $this->clinicTable('store_balances')
        )->where('material_id', $materialId);

        $fromBalance = (clone $balances)
            ->where('store_id', $from)
            ->sole();

        $toBalance = (clone $balances)
            ->where('store_id', $to)
            ->sole();

        $this->decimal('0', $fromBalance->qty);
        $this->decimal('0', $fromBalance->fact_qty);

        $this->decimal('1', $toBalance->qty);
        $this->decimal('1', $toBalance->fact_qty);

        // 10. Verify clinic-wide remaining stock.

        $totals = (clone $batches)
            ->where('material_id', $materialId)
            ->selectRaw('
            SUM(qty_left) AS qty,
            SUM(fact_qty_left) AS fact_qty,
            SUM(uses_left) AS uses,
            SUM(cost_left) AS cost
        ')
            ->first();

        $this->decimal('1', $totals->qty);
        $this->decimal('1', $totals->fact_qty);
        $this->decimal('0', $totals->uses);
        $this->decimal('0', $totals->cost, 2);
    }

    public function test_repeated_instrument_transfers_preserve_batch_lineage(): void
    {
        $this->createReportContext([
            'inventory-create',
            'inventory-view',
            'inventory-edit',
            'inventory-post',
        ]);

        $payload = $this->createInvoicePayload();

        $schema = 'clinic_' . (int) $this->clinicId;

        DB::statement(
            "SET LOCAL search_path TO {$schema}, public, core"
        );

        $storeA = (int) $payload['store_id'];
        $storeB = $this->createDestinationStore();
        $storeC = $this->createDestinationStore();

        $materialId = (int) $payload['rows'][0]['product_id'];

        // 1. Prepare instrument.

        DB::table($this->clinicTable('materials'))
            ->where('id', $materialId)
            ->update([
                'is_instrument' => true,
                'expected_uses' => 50,
            ]);

        $draftService = app(InventoryDraftService::class);

        $inventoryId = $draftService->create(
            $this->clinicId,
            $this->filialId,
            $storeA,
            (int) $this->clinicUser->id,
            'partial'
        );

        $draftService->addMaterials(
            $this->clinicId,
            $this->filialId,
            $inventoryId,
            [$materialId]
        );

        $draftService->saveSurplus(
            $this->clinicId,
            $this->filialId,
            $inventoryId,
            [[
                'material_id' => $materialId,
                'actual_qty' => '1',
                'actual_fact_qty' => '1',
                'cost_amount' => '1000',
                'instrument_state' => 'new',
            ]]
        );

        app(InventoryPostingService::class)->post(
            $this->clinicId,
            $this->filialId,
            $inventoryId,
            (int) $this->clinicUser->id
        );

        // 2. Consume 20 uses before the first transfer.

        $this->postInventoryAct(
            $storeA,
            $materialId,
            '20'
        );

        $batches = DB::table(
            $this->clinicTable('store_batches')
        );

        $original = (clone $batches)
            ->where('store_id', $storeA)
            ->where('material_id', $materialId)
            ->sole();

        $this->decimal('1', $original->qty_left);
        $this->decimal('1', $original->fact_qty_left);
        $this->decimal('50', $original->uses_total);
        $this->decimal('30', $original->uses_left);
        $this->decimal('1000', $original->cost_total, 2);
        $this->decimal('600', $original->cost_left, 2);

        $before = $this->stockSnapshot();

        // 3. Transfer A -> B -> C -> A.

        $route = [
            [$storeA, $storeB],
            [$storeB, $storeC],
            [$storeC, $storeA],
        ];

        $currentBatchId = (int) $original->id;

        $batchIds = [$currentBatchId];
        $transferIds = [];
        $closedBatches = [];

        foreach ($route as $index => [$from, $to]) {
            $message = 'Transfer #' . ($index + 1);

            [$transferId, $itemId] = $this->createTransfer(
                $from,
                $to,
                $materialId,
                '1'
            );

            $transferIds[] = $transferId;

            $childId = $this->transferBatch(
                $transferId,
                $itemId,
                $currentBatchId,
                '1'
            );

            // Every transfer must create a new batch.

            $this->assertNotContains(
                $childId,
                $batchIds,
                $message
            );

            $batchIds[] = $childId;

            $parent = (clone $batches)
                ->where('id', $currentBatchId)
                ->sole();

            $child = (clone $batches)
                ->where('id', $childId)
                ->sole();

            // 4. Parent batch must be exhausted.

            $this->decimal('0', $parent->qty_left);
            $this->decimal('0', $parent->fact_qty_left);
            $this->decimal('0', $parent->uses_left);
            $this->decimal('0', $parent->cost_left, 2);

            $closedBatches[$currentBatchId] = (array) $parent;

            // 5. Child preserves the original accounting basis.

            $this->assertEquals($to, $child->store_id);
            $this->assertEquals($materialId, $child->material_id);

            $this->assertEquals(
                $currentBatchId,
                $child->parent_batch_id
            );

            $this->assertSame(
                'stock_transfer',
                $child->source_type
            );

            $this->assertEquals($transferId, $child->source_id);
            $this->assertEquals($itemId, $child->source_item_id);

            $this->decimal('1', $child->qty);
            $this->decimal('1', $child->qty_left);
            $this->decimal('1', $child->fact_qty);
            $this->decimal('1', $child->fact_qty_left);

            $this->decimal('50', $child->uses_total);
            $this->decimal('30', $child->uses_left);
            $this->decimal('1000', $child->cost_total, 2);
            $this->decimal('600', $child->cost_left, 2);

            foreach ([
                         'supplier_id',
                         'producer_id',
                         'invoice_id',
                         'expiry_date',
                         'arrived_at',
                         'price_per_unit',
                         'instrument_history_unknown',
                     ] as $field) {
                $this->assertSame(
                    $original->$field,
                    $child->$field,
                    "{$message}: provenance changed: {$field}"
                );
            }

            // 6. Verify mirrored movements.

            $movements = DB::table(
                $this->clinicTable('store_movements')
            )
                ->where('document_type', 'stock_transfer')
                ->where('document_id', $transferId)
                ->orderBy('direction')
                ->get();

            $this->assertCount(2, $movements);

            $out = $movements[0];
            $in = $movements[1];

            $this->assertEquals(-1, $out->direction);
            $this->assertEquals(1, $in->direction);

            $this->assertEquals($from, $out->store_id);
            $this->assertEquals($to, $in->store_id);

            $this->assertEquals(
                $currentBatchId,
                $out->batch_id
            );

            $this->assertEquals($childId, $in->batch_id);

            foreach ($movements as $movement) {
                $this->assertEquals(
                    $itemId,
                    $movement->transfer_item_id
                );

                $this->assertEquals(
                    $materialId,
                    $movement->material_id
                );

                $this->assertNull($movement->act_item_id);
                $this->assertNull($movement->inventory_item_id);

                $this->decimal('1', $movement->qty);
                $this->decimal('1', $movement->fact_qty);
                $this->decimal('30', $movement->uses_qty);
                $this->decimal('600', $movement->cost_amount, 2);
            }

            // 7. Exactly one physically available batch.

            $active = (clone $batches)
                ->where('material_id', $materialId)
                ->where('fact_qty_left', '>', 0)
                ->sole();

            $this->assertEquals($childId, $active->id);
            $this->assertEquals($to, $active->store_id);

            // 8. Clinic-wide conservation after every transfer.

            $totals = (clone $batches)
                ->where('material_id', $materialId)
                ->selectRaw('
                SUM(qty_left) AS qty,
                SUM(fact_qty_left) AS fact_qty,
                SUM(uses_left) AS uses,
                SUM(cost_left) AS cost
            ')
                ->first();

            $this->decimal('1', $totals->qty);
            $this->decimal('1', $totals->fact_qty);
            $this->decimal('30', $totals->uses);
            $this->decimal('600', $totals->cost, 2);

            // 9. Verify balances at all three stores.

            foreach ([$storeA, $storeB, $storeC] as $storeId) {
                $balance = DB::table(
                    $this->clinicTable('store_balances')
                )
                    ->where('store_id', $storeId)
                    ->where('material_id', $materialId)
                    ->first();

                $expected = $storeId === $to ? '1' : '0';

                $this->decimal(
                    $expected,
                    $balance->qty ?? '0'
                );

                $this->decimal(
                    $expected,
                    $balance->fact_qty ?? '0'
                );
            }

            // 10. Historical batches must remain unchanged.

            foreach ($closedBatches as $batchId => $snapshot) {
                $historical = (clone $batches)
                    ->where('id', $batchId)
                    ->sole();

                $this->assertSame(
                    $snapshot,
                    (array) $historical,
                    "Historical batch {$batchId} changed."
                );
            }

            $currentBatchId = $childId;
        }

        // 11. Instrument returns to the original store.

        $final = (clone $batches)
            ->where('id', $currentBatchId)
            ->sole();

        $this->assertEquals($storeA, $final->store_id);

        $this->assertNotEquals(
            $original->id,
            $final->id
        );

        $this->assertCount(4, array_unique($batchIds));

        // 12. Verify the complete parent chain.

        $cursor = $final;

        foreach (array_reverse($batchIds) as $batchId) {
            $this->assertEquals($batchId, $cursor->id);

            if ($batchId === (int) $original->id) {
                $this->assertNull($cursor->parent_batch_id);
                break;
            }

            $cursor = (clone $batches)
                ->where('id', $cursor->parent_batch_id)
                ->sole();
        }

        // 13. Verify no additional financial operations.

        $after = $this->stockSnapshot();

        $this->assertSame(
            $before['supplier_movements'],
            $after['supplier_movements']
        );

        $this->assertCount(
            count($before['store_batches']) + 3,
            $after['store_batches']
        );

        $this->assertCount(
            count($before['store_movements']) + 6,
            $after['store_movements']
        );

        $this->assertCount(
            count($before['store_balances']) + 2,
            $after['store_balances']
        );

        // 14. Transfers must not count as actual consumption.

        $consumption = DB::table(
            $this->clinicTable('store_movements')
        )
            ->where('material_id', $materialId)
            ->where('document_type', 'act')
            ->where('direction', -1)
            ->selectRaw('
            SUM(uses_qty) AS uses,
            SUM(cost_amount) AS cost
        ')
            ->first();

        $this->decimal('20', $consumption->uses);
        $this->decimal('400', $consumption->cost, 2);

        // SQL primitive must not post transfer documents.

        $this->assertEquals(
            3,
            DB::table($this->clinicTable('stock_transfers'))
                ->whereIn('id', $transferIds)
                ->where('status', 'draft')
                ->count()
        );
    }

    #[DataProvider('expiryTransferCases')]
    public function test_transfer_preserves_batch_expiry_date(
        ?int $expiryOffset,
        bool $availableForConsumption
    ): void {
        $this->createReportContext();

        $payload = $this->createPostedInvoice();

        $schema = 'clinic_' . (int) $this->clinicId;

        DB::statement(
            "SET LOCAL search_path TO {$schema}, public, core"
        );

        $from = (int) $payload['store_id'];
        $to = $this->createDestinationStore();

        $materialId = (int) $payload['rows'][0]['product_id'];

        $batches = DB::table(
            $this->clinicTable('store_batches')
        );

        $source = (clone $batches)
            ->where('store_id', $from)
            ->where('material_id', $materialId)
            ->sole();

        // 1. Prepare batch expiry date.

        $expiryDate = $expiryOffset === null
            ? null
            : now()->addDays($expiryOffset)->toDateString();

        (clone $batches)
            ->where('id', $source->id)
            ->update([
                'expiry_date' => $expiryDate,
            ]);

        $source = (clone $batches)
            ->where('id', $source->id)
            ->sole();

        $this->assertSame(
            $expiryDate,
            $source->expiry_date
        );

        $this->decimal('2', $source->qty_left);
        $this->decimal('20', $source->fact_qty_left);
        $this->decimal('200', $source->cost_left, 2);

        // 2. Transfer entire batch.

        [$transferId, $itemId] = $this->createTransfer(
            $from,
            $to,
            $materialId,
            '20'
        );

        $before = $this->stockSnapshot();

        $childId = $this->transferBatch(
            $transferId,
            $itemId,
            (int) $source->id,
            '20'
        );

        $sourceAfter = (clone $batches)
            ->where('id', $source->id)
            ->sole();

        $child = (clone $batches)
            ->where('id', $childId)
            ->sole();

        // 3. Verify source batch.

        $this->decimal('0', $sourceAfter->qty_left);
        $this->decimal('0', $sourceAfter->fact_qty_left);
        $this->decimal('0', $sourceAfter->cost_left, 2);

        $this->assertSame(
            $expiryDate,
            $sourceAfter->expiry_date
        );

        // 4. Verify destination batch.

        $this->assertEquals($to, $child->store_id);
        $this->assertEquals($materialId, $child->material_id);

        $this->assertEquals(
            $source->id,
            $child->parent_batch_id
        );

        $this->assertSame(
            'stock_transfer',
            $child->source_type
        );

        $this->assertSame(
            $expiryDate,
            $child->expiry_date
        );

        $this->assertSame(
            $source->arrived_at,
            $child->arrived_at
        );

        $this->decimal('2', $child->qty_left);
        $this->decimal('20', $child->fact_qty_left);
        $this->decimal('200', $child->cost_left, 2);

        // 5. Verify expiry date in both movements.

        $movements = DB::table(
            $this->clinicTable('store_movements')
        )
            ->where('document_type', 'stock_transfer')
            ->where('document_id', $transferId)
            ->orderBy('direction')
            ->get();

        $this->assertCount(2, $movements);

        $this->assertEquals(-1, $movements[0]->direction);
        $this->assertEquals(1, $movements[1]->direction);

        $this->assertEquals($from, $movements[0]->store_id);
        $this->assertEquals($to, $movements[1]->store_id);

        $this->assertEquals(
            $source->id,
            $movements[0]->batch_id
        );

        $this->assertEquals(
            $childId,
            $movements[1]->batch_id
        );

        foreach ($movements as $movement) {
            $this->assertSame(
                $expiryDate,
                $movement->expiry_date
            );

            $this->assertEquals(
                $itemId,
                $movement->transfer_item_id
            );

            $this->decimal('2', $movement->qty);
            $this->decimal('20', $movement->fact_qty);
            $this->decimal('200', $movement->cost_amount, 2);
        }

        // 6. Verify physical balances.

        $balances = DB::table(
            $this->clinicTable('store_balances')
        )->where('material_id', $materialId);

        $fromBalance = (clone $balances)
            ->where('store_id', $from)
            ->sole();

        $toBalance = (clone $balances)
            ->where('store_id', $to)
            ->sole();

        $this->decimal('0', $fromBalance->qty);
        $this->decimal('0', $fromBalance->fact_qty);

        $this->decimal('2', $toBalance->qty);
        $this->decimal('20', $toBalance->fact_qty);

        // 7. Verify actual allocation availability.

        $beforeAllocation = $this->stockSnapshot();

        $availableBatches = app(
            BatchAllocationService::class
        )->loadBatches(
            $to,
            [$materialId],
            now()->toDateString()
        );

        $availableIds = array_column(
            $availableBatches[$materialId] ?? [],
            'id'
        );

        $this->assertSame(
            $availableForConsumption ? [$childId] : [],
            $availableIds
        );

        $this->assertStockUnchanged($beforeAllocation);

        // 8. Verify clinic-wide conservation.

        $totals = (clone $batches)
            ->where('material_id', $materialId)
            ->selectRaw('
            SUM(qty_left) AS qty,
            SUM(fact_qty_left) AS fact_qty,
            SUM(cost_left) AS cost
        ')
            ->first();

        $this->decimal('2', $totals->qty);
        $this->decimal('20', $totals->fact_qty);
        $this->decimal('200', $totals->cost, 2);

        // 9. Verify absence of additional operations.

        $after = $this->stockSnapshot();

        $this->assertSame(
            $before['supplier_movements'],
            $after['supplier_movements']
        );

        $this->assertCount(
            count($before['store_batches']) + 1,
            $after['store_batches']
        );

        $this->assertCount(
            count($before['store_movements']) + 2,
            $after['store_movements']
        );

        $this->assertCount(
            count($before['store_balances']) + 1,
            $after['store_balances']
        );
    }

    #[DataProvider('invalidTransferQuantityCases')]
    public function test_transfer_rejects_invalid_quantity_without_stock_changes(
        string $factQty
    ): void {
        $this->createReportContext();

        $payload = $this->createPostedInvoice();

        $schema = 'clinic_' . (int) $this->clinicId;

        DB::statement(
            "SET LOCAL search_path TO {$schema}, public, core"
        );

        $from = (int) $payload['store_id'];
        $to = $this->createDestinationStore();

        $materialId = (int) $payload['rows'][0]['product_id'];

        $source = DB::table(
            $this->clinicTable('store_batches')
        )
            ->where('store_id', $from)
            ->where('material_id', $materialId)
            ->sole();

        // Verify initial stock.

        $this->decimal('2', $source->qty_left);
        $this->decimal('20', $source->fact_qty_left);
        $this->decimal('200', $source->cost_left, 2);

        // Create a valid transfer document.

        [$transferId, $itemId] = $this->createTransfer(
            $from,
            $to,
            $materialId,
            '20'
        );

        $before = $this->stockSnapshot();

        $documentBefore = DB::table(
            $this->clinicTable('stock_transfers')
        )
            ->where('id', $transferId)
            ->sole();

        $itemBefore = DB::table(
            $this->clinicTable('stock_transfer_items')
        )
            ->where('id', $itemId)
            ->sole();

        // Attempt an invalid transfer inside a savepoint.

        $exception = null;

        try {
            DB::transaction(function () use (
                $transferId,
                $itemId,
                $source,
                $factQty
            ) {
                $this->transferBatch(
                    $transferId,
                    $itemId,
                    (int) $source->id,
                    $factQty
                );
            });
        } catch (\Illuminate\Database\QueryException $e) {
            $exception = $e;
        }

        // PostgreSQL must reject the operation.

        $this->assertNotNull(
            $exception,
            "Invalid quantity {$factQty} was accepted."
        );

        $this->assertSame(
            'P0001',
            (string) $exception->getCode(),
            $exception->getMessage()
        );

        // All stock tables must remain unchanged.

        $this->assertStockUnchanged($before);

        // Transfer document must remain unchanged.

        $documentAfter = DB::table(
            $this->clinicTable('stock_transfers')
        )
            ->where('id', $transferId)
            ->sole();

        $this->assertSame(
            (array) $documentBefore,
            (array) $documentAfter
        );

        // Transfer item must remain unchanged.

        $itemAfter = DB::table(
            $this->clinicTable('stock_transfer_items')
        )
            ->where('id', $itemId)
            ->sole();

        $this->assertSame(
            (array) $itemBefore,
            (array) $itemAfter
        );

        // No destination batch may be created.

        $this->assertFalse(
            DB::table($this->clinicTable('store_batches'))
                ->where('store_id', $to)
                ->where('material_id', $materialId)
                ->exists()
        );

        // No transfer movements may be created.

        $this->assertSame(
            0,
            DB::table($this->clinicTable('store_movements'))
                ->where('document_type', 'stock_transfer')
                ->where('document_id', $transferId)
                ->count()
        );
    }

    public static function invalidTransferReferenceCases(): array
    {
        return [
            'wrong source store' => ['wrong_store'],
            'wrong material' => ['wrong_material'],
            'nonexistent batch' => ['missing_batch'],
            'nonexistent document' => ['missing_document'],
            'item belongs to another document' => ['wrong_item'],
            'quantity exceeds document item' => ['item_overflow'],
        ];
    }

    #[DataProvider('invalidTransferReferenceCases')]
    public function test_transfer_rejects_invalid_references_without_stock_changes(
        string $scenario
    ): void {
        $this->createReportContext();

        $payload = $this->createPostedInvoice();

        $schema = 'clinic_' . (int) $this->clinicId;

        DB::statement(
            "SET LOCAL search_path TO {$schema}, public, core"
        );

        $from = (int) $payload['store_id'];
        $to = $this->createDestinationStore();

        $materialId = (int) $payload['rows'][0]['product_id'];

        $source = DB::table(
            $this->clinicTable('store_batches')
        )
            ->where('store_id', $from)
            ->where('material_id', $materialId)
            ->sole();

        $this->decimal('2', $source->qty_left);
        $this->decimal('20', $source->fact_qty_left);
        $this->decimal('200', $source->cost_left, 2);

        $documentFrom = $from;
        $documentMaterialId = $materialId;
        $requestedQty = '20';
        $transferQty = '5';

        // 1. Prepare invalid relationship.

        switch ($scenario) {
            case 'wrong_store':
                $documentFrom = $this->createDestinationStore();
                break;

            case 'wrong_material':
                $otherPayload = $this->createInvoicePayload();

                $documentMaterialId = (int)
                $otherPayload['rows'][0]['product_id'];

                $this->assertNotSame(
                    $materialId,
                    $documentMaterialId
                );
                break;

            case 'item_overflow':
                $requestedQty = '4';
                $transferQty = '5';
                break;
        }

        // 2. Create transfer document.

        [$transferId, $itemId] = $this->createTransfer(
            $documentFrom,
            $to,
            $documentMaterialId,
            $requestedQty
        );

        $callTransferId = $transferId;
        $callItemId = $itemId;
        $callBatchId = (int) $source->id;

        switch ($scenario) {
            case 'missing_batch':
                $callBatchId = (int) DB::table(
                        $this->clinicTable('store_batches')
                    )->max('id') + 1;
                break;

            case 'missing_document':
                $callTransferId = (int) DB::table(
                        $this->clinicTable('stock_transfers')
                    )->max('id') + 1;
                break;

            case 'wrong_item':
                [, $foreignItemId] = $this->createTransfer(
                    $from,
                    $to,
                    $materialId,
                    '20'
                );

                $callItemId = $foreignItemId;

                $this->assertNotSame(
                    $itemId,
                    $callItemId
                );
                break;
        }

        // 3. Capture complete state before invalid operation.

        $before = $this->stockSnapshot();

        $documentsBefore = DB::table(
            $this->clinicTable('stock_transfers')
        )
            ->orderBy('id')
            ->get()
            ->map(fn ($row) => (array) $row)
            ->all();

        $itemsBefore = DB::table(
            $this->clinicTable('stock_transfer_items')
        )
            ->orderBy('id')
            ->get()
            ->map(fn ($row) => (array) $row)
            ->all();

        // 4. Attempt invalid transfer inside a savepoint.

        $exception = null;

        try {
            DB::transaction(function () use (
                $callTransferId,
                $callItemId,
                $callBatchId,
                $transferQty
            ) {
                $this->transferBatch(
                    $callTransferId,
                    $callItemId,
                    $callBatchId,
                    $transferQty
                );
            });
        } catch (\Illuminate\Database\QueryException $e) {
            $exception = $e;
        }

        // 5. Verify explicit rejection.

        $this->assertNotNull(
            $exception,
            "Invalid scenario was accepted: {$scenario}"
        );

        $this->assertSame(
            'P0001',
            (string) $exception->getCode(),
            $exception->getMessage()
        );

        // 6. All warehouse tables must remain unchanged.

        $this->assertStockUnchanged($before);

        // 7. All transfer documents must remain unchanged.

        $documentsAfter = DB::table(
            $this->clinicTable('stock_transfers')
        )
            ->orderBy('id')
            ->get()
            ->map(fn ($row) => (array) $row)
            ->all();

        $this->assertSame(
            $documentsBefore,
            $documentsAfter
        );

        // 8. All transfer items must remain unchanged.

        $itemsAfter = DB::table(
            $this->clinicTable('stock_transfer_items')
        )
            ->orderBy('id')
            ->get()
            ->map(fn ($row) => (array) $row)
            ->all();

        $this->assertSame(
            $itemsBefore,
            $itemsAfter
        );

        // 9. No destination batch may be created.

        $this->assertFalse(
            DB::table($this->clinicTable('store_batches'))
                ->where('store_id', $to)
                ->exists()
        );

        // 10. No transfer movements may be created.

        $this->assertSame(
            0,
            DB::table($this->clinicTable('store_movements'))
                ->where('document_type', 'stock_transfer')
                ->where('document_id', $transferId)
                ->count()
        );
    }

    private function assertTransferRejected(
        int $transferId,
        int $itemId,
        int $batchId,
        string $factQty
    ): void {
        $before = $this->stockSnapshot();

        $snapshotDocuments = fn () => DB::table(
            $this->clinicTable('stock_transfers')
        )
            ->orderBy('id')
            ->get()
            ->map(fn ($row) => (array) $row)
            ->all();

        $snapshotItems = fn () => DB::table(
            $this->clinicTable('stock_transfer_items')
        )
            ->orderBy('id')
            ->get()
            ->map(fn ($row) => (array) $row)
            ->all();

        $documentsBefore = $snapshotDocuments();
        $itemsBefore = $snapshotItems();

        $exception = null;

        try {
            DB::transaction(function () use (
                $transferId,
                $itemId,
                $batchId,
                $factQty
            ) {
                $this->transferBatch(
                    $transferId,
                    $itemId,
                    $batchId,
                    $factQty
                );
            });
        } catch (\Illuminate\Database\QueryException $e) {
            $exception = $e;
        }

        $this->assertNotNull(
            $exception,
            'Invalid transfer was accepted.'
        );

        $this->assertSame(
            'P0001',
            (string) $exception->getCode(),
            $exception->getMessage()
        );

        $this->assertStockUnchanged($before);

        $this->assertSame(
            $documentsBefore,
            $snapshotDocuments()
        );

        $this->assertSame(
            $itemsBefore,
            $snapshotItems()
        );
    }

    public function test_transfer_rejects_duplicate_batch_in_same_item(): void
    {
        $this->createReportContext();

        $payload = $this->createPostedInvoice();

        $schema = 'clinic_' . (int) $this->clinicId;

        DB::statement(
            "SET LOCAL search_path TO {$schema}, public, core"
        );

        $from = (int) $payload['store_id'];
        $to = $this->createDestinationStore();

        $materialId = (int) $payload['rows'][0]['product_id'];

        $batches = DB::table(
            $this->clinicTable('store_batches')
        );

        $source = (clone $batches)
            ->where('store_id', $from)
            ->where('material_id', $materialId)
            ->sole();

        [$transferId, $itemId] = $this->createTransfer(
            $from,
            $to,
            $materialId,
            '20'
        );

        // First transfer is valid.

        $childId = $this->transferBatch(
            $transferId,
            $itemId,
            (int) $source->id,
            '5'
        );

        $sourceAfter = (clone $batches)
            ->where('id', $source->id)
            ->sole();

        $child = (clone $batches)
            ->where('id', $childId)
            ->sole();

        $this->decimal('15', $sourceAfter->fact_qty_left);
        $this->decimal('150', $sourceAfter->cost_left, 2);

        $this->decimal('5', $child->fact_qty_left);
        $this->decimal('50', $child->cost_left, 2);

        // Enough stock and document quantity remain,
        // but the same batch cannot be allocated twice.

        $this->assertTransferRejected(
            $transferId,
            $itemId,
            (int) $source->id,
            '5'
        );
    }

    public function test_transfer_rejects_cumulative_item_overflow(): void
    {
        $this->createReportContext();

        $payload = $this->createPostedInvoice();

        $schema = 'clinic_' . (int) $this->clinicId;

        DB::statement(
            "SET LOCAL search_path TO {$schema}, public, core"
        );

        $from = (int) $payload['store_id'];
        $to = $this->createDestinationStore();

        $materialId = (int) $payload['rows'][0]['product_id'];

        // Create a second real incoming invoice
        // for the same material and store.

        $secondPayload = $payload;

        $secondPayload['invoice_number'] =
            'TEST-' . Str::uuid();

        $secondPayload['status'] = 'posted';

        $invoice = $this->saveInvoice($secondPayload);

        $this->assertSame('posted', $invoice->status);

        DB::statement(
            "SET LOCAL search_path TO {$schema}, public, core"
        );

        $batches = DB::table(
            $this->clinicTable('store_batches')
        )
            ->where('store_id', $from)
            ->where('material_id', $materialId)
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $batches);

        $first = $batches[0];
        $second = $batches[1];

        $this->decimal('20', $first->fact_qty_left);
        $this->decimal('20', $second->fact_qty_left);

        [$transferId, $itemId] = $this->createTransfer(
            $from,
            $to,
            $materialId,
            '10'
        );

        // Transfer six units from the first batch.

        $this->transferBatch(
            $transferId,
            $itemId,
            (int) $first->id,
            '6'
        );

        // Five more units would exceed the requested ten.

        $this->assertTransferRejected(
            $transferId,
            $itemId,
            (int) $second->id,
            '5'
        );

        // Exactly four remaining units must be accepted.

        $this->transferBatch(
            $transferId,
            $itemId,
            (int) $second->id,
            '4'
        );

        $movements = DB::table(
            $this->clinicTable('store_movements')
        )
            ->where('document_type', 'stock_transfer')
            ->where('document_id', $transferId)
            ->where('transfer_item_id', $itemId)
            ->get();

        $this->assertCount(4, $movements);

        $out = $movements->where('direction', -1);
        $in = $movements->where('direction', 1);

        $this->decimal('10', $out->sum('fact_qty'));
        $this->decimal('10', $in->sum('fact_qty'));

        $this->decimal('100', $out->sum('cost_amount'), 2);
        $this->decimal('100', $in->sum('cost_amount'), 2);
    }

    public function test_transfer_rejects_posted_document(): void
    {
        $this->createReportContext();

        $payload = $this->createPostedInvoice();

        $schema = 'clinic_' . (int) $this->clinicId;

        DB::statement(
            "SET LOCAL search_path TO {$schema}, public, core"
        );

        $from = (int) $payload['store_id'];
        $to = $this->createDestinationStore();

        $materialId = (int) $payload['rows'][0]['product_id'];

        $source = DB::table(
            $this->clinicTable('store_batches')
        )
            ->where('store_id', $from)
            ->where('material_id', $materialId)
            ->sole();

        [$transferId, $itemId] = $this->createTransfer(
            $from,
            $to,
            $materialId,
            '5'
        );

        $this->transferBatch(
            $transferId,
            $itemId,
            (int) $source->id,
            '5'
        );

        // Simulate successful document posting.

        DB::table($this->clinicTable('stock_transfer_items'))
            ->where('id', $itemId)
            ->update([
                'qty' => '0.5',
                'cost_amount' => '50',
                'updated_at' => now(),
            ]);

        DB::table($this->clinicTable('stock_transfers'))
            ->where('id', $transferId)
            ->update([
                'status' => 'posted',
                'posted_at' => now(),
                'posted_by' => $this->clinicUser->id,
                'updated_at' => now(),
            ]);

        $this->assertSame(
            'posted',
            DB::table($this->clinicTable('stock_transfers'))
                ->where('id', $transferId)
                ->value('status')
        );

        $this->assertTransferRejected(
            $transferId,
            $itemId,
            (int) $source->id,
            '1'
        );
    }

    public function test_transfer_rejects_fractional_instrument(): void
    {
        $this->createReportContext([
            'inventory-create',
            'inventory-view',
            'inventory-edit',
            'inventory-post',
        ]);

        $payload = $this->createInvoicePayload();

        $schema = 'clinic_' . (int) $this->clinicId;

        DB::statement(
            "SET LOCAL search_path TO {$schema}, public, core"
        );

        $from = (int) $payload['store_id'];
        $to = $this->createDestinationStore();

        $materialId = (int) $payload['rows'][0]['product_id'];

        DB::table($this->clinicTable('materials'))
            ->where('id', $materialId)
            ->update([
                'is_instrument' => true,
                'expected_uses' => 50,
            ]);

        $draftService = app(InventoryDraftService::class);

        $inventoryId = $draftService->create(
            $this->clinicId,
            $this->filialId,
            $from,
            (int) $this->clinicUser->id,
            'partial'
        );

        $draftService->addMaterials(
            $this->clinicId,
            $this->filialId,
            $inventoryId,
            [$materialId]
        );

        $draftService->saveSurplus(
            $this->clinicId,
            $this->filialId,
            $inventoryId,
            [[
                'material_id' => $materialId,
                'actual_qty' => '1',
                'actual_fact_qty' => '1',
                'cost_amount' => '1000',
                'instrument_state' => 'new',
            ]]
        );

        app(InventoryPostingService::class)->post(
            $this->clinicId,
            $this->filialId,
            $inventoryId,
            (int) $this->clinicUser->id
        );

        $source = DB::table(
            $this->clinicTable('store_batches')
        )
            ->where('store_id', $from)
            ->where('material_id', $materialId)
            ->sole();

        $this->decimal('1', $source->fact_qty_left);
        $this->decimal('50', $source->uses_left);
        $this->decimal('1000', $source->cost_left, 2);

        [$transferId, $itemId] = $this->createTransfer(
            $from,
            $to,
            $materialId,
            '1'
        );

        // Reject half of a physical instrument.

        $this->assertTransferRejected(
            $transferId,
            $itemId,
            (int) $source->id,
            '0.5'
        );

        // Reject another fractional quantity.

        $this->assertTransferRejected(
            $transferId,
            $itemId,
            (int) $source->id,
            '0.9999'
        );

        // The complete instrument must still be transferable.

        $childId = $this->transferBatch(
            $transferId,
            $itemId,
            (int) $source->id,
            '1'
        );

        $child = DB::table(
            $this->clinicTable('store_batches')
        )
            ->where('id', $childId)
            ->sole();

        $this->decimal('1', $child->fact_qty_left);
        $this->decimal('50', $child->uses_left);
        $this->decimal('1000', $child->cost_left, 2);
    }

    public function test_transfer_is_atomic_when_destination_movement_fails(): void
    {
        $this->createReportContext();

        $payload = $this->createPostedInvoice();

        $schema = 'clinic_' . (int) $this->clinicId;

        DB::statement(
            "SET LOCAL search_path TO {$schema}, public, core"
        );

        $from = (int) $payload['store_id'];
        $to = $this->createDestinationStore();

        $materialId = (int) $payload['rows'][0]['product_id'];

        $source = DB::table(
            $this->clinicTable('store_batches')
        )
            ->where('store_id', $from)
            ->where('material_id', $materialId)
            ->sole();

        [$transferId, $itemId] = $this->createTransfer(
            $from,
            $to,
            $materialId,
            '5'
        );

        $before = $this->stockSnapshot();

        $documentBefore = DB::table(
            $this->clinicTable('stock_transfers')
        )
            ->where('id', $transferId)
            ->sole();

        $itemBefore = DB::table(
            $this->clinicTable('stock_transfer_items')
        )
            ->where('id', $itemId)
            ->sole();

        // 1. Create a test-only failure trigger.

        DB::unprepared(<<<'SQL'
        CREATE FUNCTION pg_temp.fail_transfer_destination()
        RETURNS trigger
        LANGUAGE plpgsql
        AS $$
        BEGIN
            IF NEW.document_type = 'stock_transfer'
               AND NEW.direction = 1
            THEN
                RAISE EXCEPTION
                    'TEST_FORCED_DESTINATION_FAILURE';
            END IF;

            RETURN NEW;
        END;
        $$;
        SQL);

        DB::unprepared("
        CREATE TRIGGER test_fail_transfer_destination
        BEFORE INSERT ON {$schema}.store_movements
        FOR EACH ROW
        EXECUTE FUNCTION pg_temp.fail_transfer_destination()
    ");

        $exception = null;

        try {
            // 2. Attempt transfer inside a savepoint.

            DB::transaction(function () use (
                $transferId,
                $itemId,
                $source
            ) {
                $this->transferBatch(
                    $transferId,
                    $itemId,
                    (int) $source->id,
                    '5'
                );
            });
        } catch (\Illuminate\Database\QueryException $e) {
            $exception = $e;
        } finally {
            // 3. Remove test-only database objects.

            DB::unprepared("
            DROP TRIGGER IF EXISTS
                test_fail_transfer_destination
            ON {$schema}.store_movements
        ");

            DB::unprepared("
            DROP FUNCTION IF EXISTS
                pg_temp.fail_transfer_destination()
        ");
        }

        // 4. Verify that the intended failure occurred.

        $this->assertNotNull($exception);

        $this->assertSame(
            'P0001',
            (string) $exception->getCode()
        );

        $this->assertStringContainsString(
            'TEST_FORCED_DESTINATION_FAILURE',
            $exception->getMessage()
        );

        // 5. Verify complete stock rollback.

        $this->assertStockUnchanged($before);

        $this->assertSame(
            (array) $documentBefore,
            (array) DB::table(
                $this->clinicTable('stock_transfers')
            )
                ->where('id', $transferId)
                ->sole()
        );

        $this->assertSame(
            (array) $itemBefore,
            (array) DB::table(
                $this->clinicTable('stock_transfer_items')
            )
                ->where('id', $itemId)
                ->sole()
        );

        // 6. Verify that the original batch is intact.

        $sourceAfter = DB::table(
            $this->clinicTable('store_batches')
        )
            ->where('id', $source->id)
            ->sole();

        $this->assertSame(
            (array) $source,
            (array) $sourceAfter
        );

        // 7. Retry after removing the failure trigger.

        $childId = $this->transferBatch(
            $transferId,
            $itemId,
            (int) $source->id,
            '5'
        );

        $child = DB::table(
            $this->clinicTable('store_batches')
        )
            ->where('id', $childId)
            ->sole();

        $this->assertEquals($to, $child->store_id);
        $this->assertEquals($source->id, $child->parent_batch_id);

        $this->decimal('0.5', $child->qty_left);
        $this->decimal('5', $child->fact_qty_left);
        $this->decimal('50', $child->cost_left, 2);

        $sourceFinal = DB::table(
            $this->clinicTable('store_batches')
        )
            ->where('id', $source->id)
            ->sole();

        $this->decimal('1.5', $sourceFinal->qty_left);
        $this->decimal('15', $sourceFinal->fact_qty_left);
        $this->decimal('150', $sourceFinal->cost_left, 2);

        $movements = DB::table(
            $this->clinicTable('store_movements')
        )
            ->where('document_type', 'stock_transfer')
            ->where('document_id', $transferId)
            ->orderBy('direction')
            ->get();

        $this->assertCount(2, $movements);

        $this->assertEquals(-1, $movements[0]->direction);
        $this->assertEquals(1, $movements[1]->direction);

        foreach ($movements as $movement) {
            $this->decimal('5', $movement->fact_qty);
            $this->decimal('50', $movement->cost_amount, 2);
        }
    }
}
