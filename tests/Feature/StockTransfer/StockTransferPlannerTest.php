<?php

declare(strict_types=1);

namespace Tests\Feature\StockTransfer;

use App\Services\StockTransfer\StockTransferPlanner;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\StoreReportTestCase;
use Illuminate\Support\Str;
use App\Services\Inventory\InventoryDraftService;
use App\Services\Inventory\InventoryPostingService;
use PHPUnit\Framework\Attributes\DataProvider;

class StockTransferPlannerTest extends StoreReportTestCase
{
    private function prepareMaterial(): array
    {
        $this->createReportContext();

        $payload = $this->createPostedInvoice();

        DB::statement(
            'SET LOCAL search_path TO clinic_'
            . (int) $this->clinicId
            . ', public, core'
        );

        $storeId = (int) $payload['store_id'];
        $materialId = (int) $payload['rows'][0]['product_id'];

        $batch = DB::table('store_batches')
            ->where('store_id', $storeId)
            ->where('material_id', $materialId)
            ->sole();

        return [
            $storeId,
            $materialId,
            (int) $batch->id,
        ];
    }

    public function test_automatic_allocation(): void
    {
        [$storeId, $materialId, $batchId] =
            $this->prepareMaterial();

        $before = $this->stockSnapshot();

        $result = app(StockTransferPlanner::class)
            ->plan($storeId, [
                [
                    'material_id' => $materialId,
                    'fact_qty' => '5.5000',
                ],
            ]);

        $this->assertSame([
            [
                'material_id' => $materialId,
                'fact_qty' => '5.5000',
                'batches' => [
                    [
                        'batch_id' => $batchId,
                        'fact_qty' => '5.5000',
                    ],
                ],
            ],
        ], $result);

        $this->assertStockUnchanged($before);
    }

    public function test_manual_allocation(): void
    {
        [$storeId, $materialId, $batchId] =
            $this->prepareMaterial();

        $before = $this->stockSnapshot();

        $result = app(StockTransferPlanner::class)
            ->plan($storeId, [
                [
                    'material_id' => $materialId,
                    'fact_qty' => '7',
                    'batches' => [
                        [
                            'batch_id' => $batchId,
                            'fact_qty' => '7',
                        ],
                    ],
                ],
            ]);

        $this->assertSame([
            [
                'material_id' => $materialId,
                'fact_qty' => '7.0000',
                'batches' => [
                    [
                        'batch_id' => $batchId,
                        'fact_qty' => '7.0000',
                    ],
                ],
            ],
        ], $result);

        $this->assertStockUnchanged($before);
    }

    public function test_insufficient_stock_is_rejected(): void
    {
        [$storeId, $materialId] =
            $this->prepareMaterial();

        $before = $this->stockSnapshot();

        try {
            app(StockTransferPlanner::class)
                ->plan($storeId, [
                    [
                        'material_id' => $materialId,
                        'fact_qty' => '21',
                    ],
                ]);

            $this->fail(
                'Planner accepted insufficient stock.'
            );
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'items',
                $exception->errors()
            );

            $this->assertStringContainsString(
                'Недостатньо залишку',
                $exception->errors()['items'][0]
            );
        }

        $this->assertStockUnchanged($before);
    }

    public function test_multiple_rows_share_batch_balance(): void
    {
        [$storeId, $materialId, $batchId] =
            $this->prepareMaterial();

        $before = $this->stockSnapshot();

        $result = app(StockTransferPlanner::class)
            ->plan($storeId, [
                [
                    'material_id' => $materialId,
                    'fact_qty' => '12',
                ],
                [
                    'material_id' => $materialId,
                    'fact_qty' => '8',
                ],
            ]);

        $this->assertCount(2, $result);

        $this->assertSame([
            [
                'batch_id' => $batchId,
                'fact_qty' => '12.0000',
            ],
        ], $result[0]['batches']);

        $this->assertSame([
            [
                'batch_id' => $batchId,
                'fact_qty' => '8.0000',
            ],
        ], $result[1]['batches']);

        $this->assertStockUnchanged($before);
    }

    public function test_multiple_rows_cannot_exceed_batch_balance(): void
    {
        [$storeId, $materialId] =
            $this->prepareMaterial();

        $before = $this->stockSnapshot();

        try {
            app(StockTransferPlanner::class)
                ->plan($storeId, [
                    [
                        'material_id' => $materialId,
                        'fact_qty' => '12',
                    ],
                    [
                        'material_id' => $materialId,
                        'fact_qty' => '9',
                    ],
                ]);

            $this->fail(
                'Planner allowed cumulative stock overflow.'
            );
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'items',
                $exception->errors()
            );

            $this->assertStringContainsString(
                'Недостатньо залишку',
                $exception->errors()['items'][0]
            );
        }

        $this->assertStockUnchanged($before);
    }

    private function prepareTwoBatches(): array
    {
        $this->createReportContext();

        $payload = $this->createPostedInvoice();

        $payload['invoice_number'] =
            'TEST-' . Str::uuid();

        $this->saveInvoice($payload);

        DB::statement(
            'SET LOCAL search_path TO clinic_'
            . (int) $this->clinicId
            . ', public, core'
        );

        $storeId = (int) $payload['store_id'];
        $materialId = (int) $payload['rows'][0]['product_id'];

        $batches = DB::table('store_batches')
            ->where('store_id', $storeId)
            ->where('material_id', $materialId)
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $batches);

        return [
            $storeId,
            $materialId,
            (int) $batches[0]->id,
            (int) $batches[1]->id,
        ];
    }

    public function test_automatic_allocation_across_batches(): void
    {
        [$storeId, $materialId, $firstId, $secondId] =
            $this->prepareTwoBatches();

        $before = $this->stockSnapshot();

        $result = app(StockTransferPlanner::class)
            ->plan($storeId, [
                [
                    'material_id' => $materialId,
                    'fact_qty' => '25',
                ],
            ]);

        $this->assertSame([
            [
                'batch_id' => $firstId,
                'fact_qty' => '20.0000',
            ],
            [
                'batch_id' => $secondId,
                'fact_qty' => '5.0000',
            ],
        ], $result[0]['batches']);

        $this->assertStockUnchanged($before);
    }

    public function test_manual_allocation_has_priority(): void
    {
        [$storeId, $materialId, $firstId, $secondId] =
            $this->prepareTwoBatches();

        $before = $this->stockSnapshot();

        $result = app(StockTransferPlanner::class)
            ->plan($storeId, [
                [
                    'material_id' => $materialId,
                    'fact_qty' => '20',
                ],
                [
                    'material_id' => $materialId,
                    'fact_qty' => '15',
                    'batches' => [
                        [
                            'batch_id' => $firstId,
                            'fact_qty' => '15',
                        ],
                    ],
                ],
            ]);

        $this->assertSame([
            [
                'batch_id' => $firstId,
                'fact_qty' => '5.0000',
            ],
            [
                'batch_id' => $secondId,
                'fact_qty' => '15.0000',
            ],
        ], $result[0]['batches']);

        $this->assertSame([
            [
                'batch_id' => $firstId,
                'fact_qty' => '15.0000',
            ],
        ], $result[1]['batches']);

        $this->assertStockUnchanged($before);
    }

    private function prepareInstrument(): array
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

        $storeId = (int) $payload['store_id'];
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
            $storeId,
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

        $batch = DB::table('store_batches')
            ->where('store_id', $storeId)
            ->where('material_id', $materialId)
            ->sole();

        $this->assertSame(
            0,
            bccomp('1', (string) $batch->fact_qty_left, 4)
        );

        $this->assertSame(
            0,
            bccomp('50', (string) $batch->uses_left, 4)
        );

        $this->assertSame(
            0,
            bccomp('1000', (string) $batch->cost_left, 2)
        );

        return [
            $storeId,
            $materialId,
            (int) $batch->id,
        ];
    }

    public function test_whole_instrument_can_be_allocated(): void
    {
        [$storeId, $materialId, $batchId] =
            $this->prepareInstrument();

        $before = $this->stockSnapshot();

        $result = app(StockTransferPlanner::class)
            ->plan($storeId, [
                [
                    'material_id' => $materialId,
                    'fact_qty' => '1',
                ],
            ]);

        $this->assertSame([
            [
                'material_id' => $materialId,
                'fact_qty' => '1.0000',
                'batches' => [
                    [
                        'batch_id' => $batchId,
                        'fact_qty' => '1.0000',
                    ],
                ],
            ],
        ], $result);

        $this->assertStockUnchanged($before);
    }

    public static function fractionalInstrumentCases(): array
    {
        return [
            'automatic half' => ['0.5', false],
            'automatic fractional' => ['0.9999', false],
            'manual half' => ['0.5', true],
            'manual fractional' => ['0.9999', true],
        ];
    }

    #[DataProvider('fractionalInstrumentCases')]
    public function test_fractional_instrument_is_rejected(
        string $quantity,
        bool $manual
    ): void {
        [$storeId, $materialId, $batchId] =
            $this->prepareInstrument();

        $before = $this->stockSnapshot();

        $item = [
            'material_id' => $materialId,
            'fact_qty' => $quantity,
        ];

        if ($manual) {
            $item['batches'] = [
                [
                    'batch_id' => $batchId,
                    'fact_qty' => $quantity,
                ],
            ];
        }

        try {
            app(StockTransferPlanner::class)
                ->plan($storeId, [$item]);

            $this->fail(
                'Planner accepted a fractional instrument.'
            );
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'items',
                $exception->errors()
            );

            $this->assertStringContainsString(
                'лише цілою одиницею',
                $exception->errors()['items'][0]
            );
        }

        $this->assertStockUnchanged($before);
    }

    public function test_fefo_has_priority_over_fifo(): void
    {
        [$storeId, $materialId, $firstId, $secondId] =
            $this->prepareTwoBatches();

        DB::table('store_batches')
            ->where('id', $firstId)
            ->update([
                'expiry_date' => now()->addDays(90)->toDateString(),
            ]);

        DB::table('store_batches')
            ->where('id', $secondId)
            ->update([
                'expiry_date' => now()->addDays(30)->toDateString(),
            ]);

        $before = $this->stockSnapshot();

        $result = app(StockTransferPlanner::class)
            ->plan($storeId, [
                [
                    'material_id' => $materialId,
                    'fact_qty' => '25',
                ],
            ]);

        $this->assertSame([
            [
                'batch_id' => $secondId,
                'fact_qty' => '20.0000',
            ],
            [
                'batch_id' => $firstId,
                'fact_qty' => '5.0000',
            ],
        ], $result[0]['batches']);

        $this->assertStockUnchanged($before);
    }

    public function test_expired_batch_can_be_allocated(): void
    {
        [$storeId, $materialId, $batchId] =
            $this->prepareMaterial();

        DB::table('store_batches')
            ->where('id', $batchId)
            ->update([
                'expiry_date' => now()->subDays(30)->toDateString(),
            ]);

        $before = $this->stockSnapshot();

        $result = app(StockTransferPlanner::class)
            ->plan($storeId, [
                [
                    'material_id' => $materialId,
                    'fact_qty' => '5',
                ],
            ]);

        $this->assertSame([
            [
                'batch_id' => $batchId,
                'fact_qty' => '5.0000',
            ],
        ], $result[0]['batches']);

        $this->assertStockUnchanged($before);
    }

    public function test_batches_without_expiry_are_allocated_last(): void
    {
        [$storeId, $materialId, $firstId, $secondId] =
            $this->prepareTwoBatches();

        DB::table('store_batches')
            ->where('id', $firstId)
            ->update([
                'expiry_date' => null,
            ]);

        DB::table('store_batches')
            ->where('id', $secondId)
            ->update([
                'expiry_date' => now()->addDays(30)->toDateString(),
            ]);

        $before = $this->stockSnapshot();

        $result = app(StockTransferPlanner::class)
            ->plan($storeId, [
                [
                    'material_id' => $materialId,
                    'fact_qty' => '25',
                ],
            ]);

        $this->assertSame([
            [
                'batch_id' => $secondId,
                'fact_qty' => '20.0000',
            ],
            [
                'batch_id' => $firstId,
                'fact_qty' => '5.0000',
            ],
        ], $result[0]['batches']);

        $this->assertStockUnchanged($before);
    }
}