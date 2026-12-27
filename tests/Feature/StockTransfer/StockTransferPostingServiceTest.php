<?php

declare(strict_types=1);

namespace Tests\Feature\StockTransfer;

use App\Services\StockTransfer\StockTransferDraftService;
use App\Services\StockTransfer\StockTransferPostingService;
use App\Services\Inventory\InventoryDraftService;
use App\Services\Inventory\InventoryPostingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\Database\QueryException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\StoreReportTestCase;

class StockTransferPostingServiceTest extends StoreReportTestCase
{
    private function prepareTransfer(): array
    {
        $this->createReportContext([
            'stock-transfer-view',
            'stock-transfer-create',
            'stock-transfer-edit',
            'stock-transfer-delete',
            'stock-transfer-post',
            'inventory-view',
            'inventory-create',
            'inventory-edit',
            'inventory-post',
        ]);

        $payload = $this->createPostedInvoice();

        $schema = $this->clinicSchema();

        DB::statement(
            "SET LOCAL search_path TO {$schema}, public, core"
        );

        $from = (int) $payload['store_id'];

        $to = $this->createStore($this->filialId);

        $materialId = (int) $payload['rows'][0]['product_id'];

        $batch = DB::table('store_batches')
            ->where('store_id', $from)
            ->where('material_id', $materialId)
            ->sole();

        return [
            $from,
            $to,
            $materialId,
            (int) $batch->id,
        ];
    }

    private function createStore(int $filialId): int
    {
        return (int) DB::table('stores')->insertGetId([
            'name' => 'Transfer Store ' . Str::uuid(),
            'clinic_id' => $this->clinicId,
            'filial_id' => $filialId,
            'user_id' => $this->clinicUser->id,
            'is_main' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createDraft(
        int $from,
        int $to,
        array $items = []
    ): int {
        $service = app(StockTransferDraftService::class);

        $id = $service->create(
            $this->clinicId,
            $this->filialId,
            $from,
            $to,
            $this->clinicUser
        );

        if ($items !== []) {
            $service->update(
                $this->clinicId,
                $this->filialId,
                $id,
                $this->clinicUser,
                [
                    'store_from_id' => $from,
                    'store_to_id' => $to,
                    'comment' => 'Test posting',
                    'items' => $items,
                ]
            );
        }

        return $id;
    }

    private function postTransfer(int $id): void
    {
        $level = DB::transactionLevel();

        app(StockTransferPostingService::class)->post(
            $this->clinicId,
            $this->filialId,
            $id,
            $this->clinicUser
        );

        $this->assertSame($level, DB::transactionLevel());
    }

    private function decimal(
        string $expected,
        mixed $actual,
        int $scale = 4
    ): void {
        $this->assertNotNull($actual);

        $this->assertSame(
            0,
            bccomp($expected, (string) $actual, $scale),
            "Expected: {$expected}; actual: {$actual}"
        );
    }

    private function rows(string $table): array
    {
        return DB::table($this->clinicTable($table))
            ->orderBy('id')
            ->get()
            ->map(static fn ($row): array => (array) $row)
            ->all();
    }

    private function snapshot(): array
    {
        $result = [];

        foreach ([
                     'stock_transfers',
                     'stock_transfer_items',
                     'stock_transfer_item_batches',
                     'store_batches',
                     'store_movements',
                     'supplier_movements',
                 ] as $table) {
            $result[$table] = $this->rows($table);
        }

        $result['store_balances'] = DB::table(
            $this->clinicTable('store_balances')
        )
            ->orderBy('store_id')
            ->orderBy('material_id')
            ->get()
            ->map(static fn ($row): array => (array) $row)
            ->all();

        return $result;
    }

    private function header(int $id): object
    {
        return DB::table('stock_transfers')
            ->where('id', $id)
            ->sole();
    }

    private function batch(int $id): object
    {
        return DB::table('store_batches')
            ->where('id', $id)
            ->sole();
    }

    private function movements(int $id)
    {
        return DB::table('store_movements')
            ->where('document_type', 'stock_transfer')
            ->where('document_id', $id)
            ->get();
    }

    private function items(int $id)
    {
        return DB::table('stock_transfer_items')
            ->where('transfer_id', $id)
            ->orderBy('id')
            ->get();
    }

    private function assertPosted(
        int $id,
        object $before
    ): void {
        $after = $this->header($id);

        $this->assertSame('posted', $after->status);

        $this->assertSame(
            (int) $this->clinicUser->id,
            (int) $after->posted_by
        );

        $this->assertNotNull($after->posted_at);

        foreach ([
                     'transfer_number',
                     'transfer_date',
                     'filial_id',
                     'store_from_id',
                     'store_to_id',
                     'created_by',
                     'comment',
                 ] as $field) {
            $this->assertSame(
                $before->{$field},
                $after->{$field},
                $field
            );
        }
    }

    private function assertRejected(
        int $id,
        string $errorKey
    ): void {
        $before = $this->snapshot();
        $level = DB::transactionLevel();

        try {
            $this->postTransfer($id);

            $this->fail('Invalid transfer was posted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                $errorKey,
                $exception->errors()
            );
        }

        $this->assertSame($level, DB::transactionLevel());
        $this->assertSame($before, $this->snapshot());
    }

    private function assertMovementPair(
        int $transferId,
        int $itemId,
        int $from,
        int $to,
        object $source,
        object $child,
        string $qty,
        string $factQty,
        string $uses,
        string $cost
    ): void {
        $movements = $this->movements($transferId)
            ->where('transfer_item_id', $itemId);

        $out = $movements
            ->where('direction', -1)
            ->where('batch_id', $source->id)
            ->sole();

        $in = $movements
            ->where('direction', 1)
            ->where('batch_id', $child->id)
            ->sole();

        $this->assertSame($from, (int) $out->store_id);
        $this->assertSame($to, (int) $in->store_id);

        foreach ([$out, $in] as $movement) {
            $this->assertSame(
                (int) $source->material_id,
                (int) $movement->material_id
            );

            $this->assertSame(
                $itemId,
                (int) $movement->transfer_item_id
            );

            $this->decimal($qty, $movement->qty);
            $this->decimal($factQty, $movement->fact_qty);
            $this->decimal($uses, $movement->uses_qty);
            $this->decimal($cost, $movement->cost_amount, 2);

            $this->assertNull($movement->act_item_id);
            $this->assertNull($movement->inventory_item_id);
        }

        $this->assertSame(
            (int) $source->id,
            (int) $child->parent_batch_id
        );

        $this->assertSame($to, (int) $child->store_id);

        foreach ([
                     'arrived_at',
                     'expiry_date',
                     'supplier_id',
                     'producer_id',
                     'material_id',
                     'instrument_history_unknown',
                 ] as $field) {
            $this->assertSame(
                $source->{$field},
                $child->{$field},
                $field
            );
        }

        $this->decimal($qty, $child->qty_left);
        $this->decimal($factQty, $child->fact_qty_left);
        $this->decimal($cost, $child->cost_total, 2);
        $this->decimal($cost, $child->cost_left, 2);
    }

    // MATERIALS

    public static function materialQuantities(): array
    {
        return [
            'partial transfer' => ['5', '0.5', '50'],
            'full transfer' => ['20', '2', '200'],
            'fractional transfer' => ['2.5', '0.25', '25'],
        ];
    }

    #[DataProvider('materialQuantities')]
    public function test_material_transfer(
        string $factQty,
        string $qty,
        string $cost
    ): void {
        [$from, $to, $materialId, $batchId] =
            $this->prepareTransfer();

        $id = $this->createDraft($from, $to, [
            [
                'material_id' => $materialId,
                'fact_qty' => $factQty,
            ],
        ]);

        $header = $this->header($id);
        $sourceBefore = $this->batch($batchId);
        $suppliers = $this->rows('supplier_movements');

        $this->postTransfer($id);
        $this->assertPosted($id, $header);

        $item = $this->items($id)->sole();

        $this->decimal($qty, $item->qty);
        $this->decimal($factQty, $item->fact_qty);
        $this->decimal($cost, $item->cost_amount, 2);

        $source = $this->batch($batchId);

        $this->decimal(
            bcsub('2', $qty, 4),
            $source->qty_left
        );

        $this->decimal(
            bcsub('20', $factQty, 4),
            $source->fact_qty_left
        );

        $this->decimal(
            bcsub('200', $cost, 2),
            $source->cost_left,
            2
        );

        foreach (['qty', 'fact_qty', 'cost_total'] as $field) {
            $this->assertSame(
                $sourceBefore->{$field},
                $source->{$field}
            );
        }

        $child = DB::table('store_batches')
            ->where('source_type', 'stock_transfer')
            ->where('source_id', $id)
            ->where('source_item_id', $item->id)
            ->sole();

        $this->assertCount(2, $this->movements($id));

        $this->assertMovementPair(
            $id,
            (int) $item->id,
            $from,
            $to,
            $sourceBefore,
            $child,
            $qty,
            $factQty,
            '0',
            $cost
        );

        $sourceBalance = DB::table('store_balances')
            ->where('store_id', $from)
            ->where('material_id', $materialId);

        $destinationBalance = DB::table('store_balances')
            ->where('store_id', $to)
            ->where('material_id', $materialId)
            ->sole();

        $this->decimal(
            bcsub('2', $qty, 4),
            $sourceBalance->sum('qty')
        );

        $this->decimal(
            bcsub('20', $factQty, 4),
            $sourceBalance->sum('fact_qty')
        );

        $this->decimal($qty, $destinationBalance->qty);
        $this->decimal($factQty, $destinationBalance->fact_qty);

        $this->assertSame(
            $suppliers,
            $this->rows('supplier_movements')
        );
    }

    public function test_manual_batch_selection_is_respected(): void
    {
        [$from, $to, $materialId, $firstBatchId] =
            $this->prepareTransfer();

        $payload = $this->createInvoicePayload();

        $payload['store_id'] = $from;
        $payload['rows'][0]['product_id'] = $materialId;
        $payload['status'] = 'posted';

        $invoice = $this->saveInvoice($payload);

        $this->assertSame('posted', $invoice->status);

        $schema = $this->clinicSchema();

        DB::statement(
            "SET LOCAL search_path TO {$schema}, public, core"
        );

        $secondBatch = DB::table('store_batches')
            ->where('store_id', $from)
            ->where('material_id', $materialId)
            ->where('id', '!=', $firstBatchId)
            ->sole();

        $firstBefore = (array) $this->batch($firstBatchId);

        $id = $this->createDraft($from, $to, [
            [
                'material_id' => $materialId,
                'fact_qty' => '5',
                'batches' => [
                    [
                        'batch_id' => (int) $secondBatch->id,
                        'fact_qty' => '5',
                    ],
                ],
            ],
        ]);

        $this->postTransfer($id);

        $this->assertSame(
            $firstBefore,
            (array) $this->batch($firstBatchId)
        );

        $child = DB::table('store_batches')
            ->where('source_type', 'stock_transfer')
            ->where('source_id', $id)
            ->sole();

        $this->assertSame(
            (int) $secondBatch->id,
            (int) $child->parent_batch_id
        );

        $this->decimal('5', $child->fact_qty_left);

        $this->assertCount(2, $this->movements($id));
    }

    public function test_transfer_across_multiple_batches(): void
    {
        [$from, $to, $materialId, $firstBatchId] =
            $this->prepareTransfer();

        $payload = $this->createInvoicePayload();

        $payload['store_id'] = $from;
        $payload['rows'][0]['product_id'] = $materialId;
        $payload['status'] = 'posted';

        $invoice = $this->saveInvoice($payload);

        $this->assertSame('posted', $invoice->status);

        $schema = $this->clinicSchema();

        DB::statement(
            "SET LOCAL search_path TO {$schema}, public, core"
        );

        $id = $this->createDraft($from, $to, [
            [
                'material_id' => $materialId,
                'fact_qty' => '25',
            ],
        ]);

        $this->postTransfer($id);

        $item = $this->items($id)->sole();

        $this->decimal('2.5', $item->qty);
        $this->decimal('25', $item->fact_qty);
        $this->decimal('250', $item->cost_amount, 2);

        $children = DB::table('store_batches')
            ->where('source_type', 'stock_transfer')
            ->where('source_id', $id)
            ->get();

        $this->assertCount(2, $children);

        $this->assertCount(
            2,
            $children->pluck('parent_batch_id')->unique()
        );

        $this->decimal(
            '25',
            $children->sum('fact_qty_left')
        );

        $this->decimal(
            '250',
            $children->sum('cost_left'),
            2
        );

        $this->assertCount(4, $this->movements($id));

        $this->decimal(
            '15',
            DB::table('store_batches')
                ->where('store_id', $from)
                ->where('material_id', $materialId)
                ->sum('fact_qty_left')
        );
    }

    // INSTRUMENTS

    private function prepareInstrument(int $storeId): int
    {
        $payload = $this->createInvoicePayload();

        $materialId = (int) $payload['rows'][0]['product_id'];

        $schema = $this->clinicSchema();

        DB::statement(
            "SET LOCAL search_path TO {$schema}, public, core"
        );

        DB::table('materials')
            ->where('id', $materialId)
            ->update([
                'is_instrument' => true,
                'expected_uses' => 50,
            ]);

        $service = app(InventoryDraftService::class);

        $inventoryId = $service->create(
            $this->clinicId,
            $this->filialId,
            $storeId,
            (int) $this->clinicUser->id,
            'partial'
        );

        $service->addMaterials(
            $this->clinicId,
            $this->filialId,
            $inventoryId,
            [$materialId]
        );

        $service->saveSurplus(
            $this->clinicId,
            $this->filialId,
            $inventoryId,
            [
                [
                    'material_id' => $materialId,
                    'actual_qty' => '1',
                    'actual_fact_qty' => '1',
                    'cost_amount' => '1000',
                    'instrument_state' => 'new',
                ],
            ]
        );

        app(InventoryPostingService::class)->post(
            $this->clinicId,
            $this->filialId,
            $inventoryId,
            (int) $this->clinicUser->id
        );

        return $materialId;
    }

    public function test_instrument_transfer_preserves_resource(): void
    {
        [$from, $to] = $this->prepareTransfer();

        $materialId = $this->prepareInstrument($from);

        $sourceBefore = DB::table('store_batches')
            ->where('store_id', $from)
            ->where('material_id', $materialId)
            ->sole();

        $this->decimal('50', $sourceBefore->uses_left);
        $this->decimal('1000', $sourceBefore->cost_left, 2);

        $id = $this->createDraft($from, $to, [
            [
                'material_id' => $materialId,
                'fact_qty' => '1',
            ],
        ]);

        $header = $this->header($id);

        $this->postTransfer($id);
        $this->assertPosted($id, $header);

        $item = $this->items($id)->sole();

        $this->decimal('1', $item->qty);
        $this->decimal('1', $item->fact_qty);
        $this->decimal('1000', $item->cost_amount, 2);

        $source = $this->batch((int) $sourceBefore->id);

        $this->decimal('0', $source->fact_qty_left);
        $this->decimal('0', $source->uses_left);
        $this->decimal('0', $source->cost_left, 2);

        $child = DB::table('store_batches')
            ->where('source_type', 'stock_transfer')
            ->where('source_id', $id)
            ->sole();

        $this->decimal('50', $child->uses_total);
        $this->decimal('50', $child->uses_left);

        $this->assertMovementPair(
            $id,
            (int) $item->id,
            $from,
            $to,
            $sourceBefore,
            $child,
            '1',
            '1',
            '50',
            '1000'
        );

        $this->assertCount(2, $this->movements($id));
    }

    // VALIDATION

    public function test_empty_transfer_cannot_be_posted(): void
    {
        [$from, $to] = $this->prepareTransfer();

        $id = $this->createDraft($from, $to);

        $this->assertRejected($id, 'items');
    }

    public function test_transfer_with_shortage_cannot_be_posted(): void
    {
        [$from, $to, $materialId] = $this->prepareTransfer();

        $id = $this->createDraft($from, $to, [
            [
                'material_id' => $materialId,
                'fact_qty' => '25',
            ],
        ]);

        $this->assertRejected($id, 'items');
    }

    public function test_posting_recalculates_stale_preview(): void
    {
        [$from, $to, $materialId] = $this->prepareTransfer();

        $id = $this->createDraft($from, $to, [
            [
                'material_id' => $materialId,
                'fact_qty' => '15',
            ],
        ]);

        $preview = app(StockTransferDraftService::class)
            ->preview(
                $this->clinicId,
                $this->filialId,
                $id,
                $this->clinicUser
            );

        $this->assertTrue($preview['can_post']);

        $anotherId = $this->createDraft($from, $to, [
            [
                'material_id' => $materialId,
                'fact_qty' => '10',
            ],
        ]);

        $this->postTransfer($anotherId);

        $this->assertRejected($id, 'items');
    }

    // IMMUTABILITY

    public static function postedOperations(): array
    {
        return [
            'repost' => ['post'],
            'update' => ['update'],
            'delete' => ['delete'],
            'preview' => ['preview'],
        ];
    }

    #[DataProvider('postedOperations')]
    public function test_posted_transfer_is_immutable(
        string $operation
    ): void {
        [$from, $to, $materialId] = $this->prepareTransfer();

        $items = [
            [
                'material_id' => $materialId,
                'fact_qty' => '5',
            ],
        ];

        $id = $this->createDraft($from, $to, $items);

        $this->postTransfer($id);

        $before = $this->snapshot();

        $service = app(StockTransferDraftService::class);

        try {
            match ($operation) {
                'post' => $this->postTransfer($id),

                'update' => $service->update(
                    $this->clinicId,
                    $this->filialId,
                    $id,
                    $this->clinicUser,
                    [
                        'store_from_id' => $from,
                        'store_to_id' => $to,
                        'comment' => 'Forbidden change',
                        'items' => $items,
                    ]
                ),

                'delete' => $service->delete(
                    $this->clinicId,
                    $this->filialId,
                    $id,
                    $this->clinicUser
                ),

                'preview' => $service->preview(
                    $this->clinicId,
                    $this->filialId,
                    $id,
                    $this->clinicUser
                ),
            };

            $this->fail("Posted operation allowed: {$operation}");
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'transfer',
                $exception->errors()
            );
        }

        $this->assertSame($before, $this->snapshot());
        $this->assertSame('posted', $this->header($id)->status);
    }

    // PERMISSIONS

    private function prepareSecondFilial(): array
    {
        $token = Str::uuid()->toString();

        $filialId = (int) DB::table('clinic_filials')
            ->insertGetId([
                'name' => "Transfer Filial {$token}",
                'clinic_id' => $this->clinicId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

        $roleId = (int) DB::table('roles')
            ->insertGetId([
                'name' => "Transfer Role {$token}",
                'guard_name' => 'web',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

        foreach ([
                     'stock-transfer-create',
                     'stock-transfer-edit',
                     'stock-transfer-view',
                     'stock-transfer-delete',
                     'stock-transfer-post',
                 ] as $permission) {
            $permissionId = DB::table('permissions')
                ->where('name', $permission)
                ->where('guard_name', 'web')
                ->value('id');

            $this->assertNotNull($permissionId);

            DB::table('role_has_permissions')->insert([
                'role_id' => $roleId,
                'permission_id' => $permissionId,
            ]);
        }

        DB::table('clinic_filial_user')->insert([
            'clinic_id' => $this->clinicId,
            'filial_id' => $filialId,
            'user_id' => $this->clinicUser->id,
            'role_id' => $roleId,
            'in_scheduler' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [
            $filialId,
            $this->createStore($filialId),
            $roleId,
        ];
    }

    public function test_cross_filial_transfer_can_be_posted(): void
    {
        [$from, , $materialId] = $this->prepareTransfer();

        [$destinationFilial, $to] =
            $this->prepareSecondFilial();

        $id = $this->createDraft($from, $to, [
            [
                'material_id' => $materialId,
                'fact_qty' => '5',
            ],
        ]);

        $header = $this->header($id);

        $this->postTransfer($id);
        $this->assertPosted($id, $header);

        $this->assertSame(
            $this->filialId,
            (int) $this->header($id)->filial_id
        );

        $this->assertNotSame(
            $this->filialId,
            $destinationFilial
        );

        $this->assertCount(2, $this->movements($id));

        $this->decimal(
            '5',
            DB::table('store_batches')
                ->where('store_id', $to)
                ->where('material_id', $materialId)
                ->sum('fact_qty_left')
        );
    }

    public static function permissionSides(): array
    {
        return [
            'source permission revoked' => ['source'],
            'destination permission revoked' => ['destination'],
        ];
    }

    #[DataProvider('permissionSides')]
    public function test_posting_requires_permission_in_both_filials(
        string $side
    ): void {
        [$from, , $materialId] = $this->prepareTransfer();

        [$destinationFilial, $to, $destinationRole] =
            $this->prepareSecondFilial();

        $id = $this->createDraft($from, $to, [
            [
                'material_id' => $materialId,
                'fact_qty' => '5',
            ],
        ]);

        $roleId = $side === 'source'
            ? $this->roleId
            : $destinationRole;

        $filialId = $side === 'source'
            ? $this->filialId
            : $destinationFilial;

        $permissionId = DB::table('permissions')
            ->where('name', 'stock-transfer-post')
            ->where('guard_name', 'web')
            ->value('id');

        $this->assertNotNull($permissionId);

        $deleted = DB::table('role_has_permissions')
            ->where('role_id', $roleId)
            ->where('permission_id', $permissionId)
            ->delete();

        $this->assertSame(1, $deleted);

        $this->assertFalse(
            $this->clinicUser->canClinicFilial(
                'stock-transfer-post',
                $this->clinicId,
                $filialId
            )
        );

        $before = $this->snapshot();

        try {
            $this->postTransfer($id);

            $this->fail('Posting without permission succeeded.');
        } catch (HttpException $exception) {
            $this->assertSame(
                403,
                $exception->getStatusCode()
            );
        }

        $this->assertSame($before, $this->snapshot());
    }

    public function test_document_cannot_be_posted_from_destination_filial(): void
    {
        [$from, , $materialId] = $this->prepareTransfer();

        [$foreignFilial, $to] = $this->prepareSecondFilial();

        $id = $this->createDraft($from, $to, [
            [
                'material_id' => $materialId,
                'fact_qty' => '5',
            ],
        ]);

        $before = $this->snapshot();

        try {
            app(StockTransferPostingService::class)->post(
                $this->clinicId,
                $foreignFilial,
                $id,
                $this->clinicUser
            );

            $this->fail('Foreign filial posted the document.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'transfer',
                $exception->errors()
            );
        }

        $this->assertSame($before, $this->snapshot());
    }

    // ATOMICITY

    public function test_posting_rolls_back_when_second_item_fails(): void
    {
        [$from, $to, $firstMaterial] = $this->prepareTransfer();

        $payload = $this->createPostedInvoice($from);

        $secondMaterial = (int) $payload['rows'][0]['product_id'];

        $this->assertNotSame(
            $firstMaterial,
            $secondMaterial
        );

        $schema = $this->clinicSchema();

        DB::statement(
            "SET LOCAL search_path TO {$schema}, public, core"
        );

        $id = $this->createDraft($from, $to, [
            [
                'material_id' => $firstMaterial,
                'fact_qty' => '5',
            ],
            [
                'material_id' => $secondMaterial,
                'fact_qty' => '7',
            ],
        ]);

        $items = $this->items($id)->values();

        $this->assertCount(2, $items);

        $firstItemId = (int) $items[0]->id;
        $secondItemId = (int) $items[1]->id;

        $before = $this->snapshot();
        $level = DB::transactionLevel();

        $functionSql = sprintf(
            <<<'SQL'
            CREATE FUNCTION %s.test_transfer_fail_second()
            RETURNS trigger
            LANGUAGE plpgsql
            AS $body$
            BEGIN
                IF NEW.document_type = 'stock_transfer'
                   AND NEW.document_id = %d
                   AND NEW.transfer_item_id = %d
                   AND NEW.direction = 1
                THEN
                    IF NOT EXISTS (
                        SELECT 1
                        FROM %s.store_movements
                        WHERE document_type = 'stock_transfer'
                          AND document_id = %d
                          AND transfer_item_id = %d
                          AND direction = 1
                    ) THEN
                        RAISE EXCEPTION
                            'TEST_FIRST_ITEM_NOT_PROCESSED';
                    END IF;

                    RAISE EXCEPTION
                        'TEST_FORCED_SECOND_ITEM_FAILURE';
                END IF;

                RETURN NEW;
            END;
            $body$
            SQL,
            $schema,
            $id,
            $secondItemId,
            $schema,
            $id,
            $firstItemId
        );

        DB::unprepared($functionSql);

        DB::unprepared("
            CREATE TRIGGER test_transfer_fail_second
            BEFORE INSERT ON {$schema}.store_movements
            FOR EACH ROW
            EXECUTE FUNCTION {$schema}.test_transfer_fail_second()
        ");

        try {
            $this->postTransfer($id);

            $this->fail('Transfer unexpectedly succeeded.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString(
                'TEST_FORCED_SECOND_ITEM_FAILURE',
                $exception->getMessage()
            );
        } finally {
            DB::unprepared("
                DROP TRIGGER test_transfer_fail_second
                ON {$schema}.store_movements
            ");

            DB::unprepared("
                DROP FUNCTION {$schema}.test_transfer_fail_second()
            ");
        }

        $this->assertSame($level, DB::transactionLevel());
        $this->assertSame($before, $this->snapshot());

        $this->assertSame('draft', $this->header($id)->status);
        $this->assertCount(0, $this->movements($id));

        // Повторна спроба після усунення технічної помилки.

        $this->postTransfer($id);

        $this->assertSame('posted', $this->header($id)->status);
        $this->assertCount(4, $this->movements($id));

        $this->decimal(
            '120',
            $this->items($id)->sum('cost_amount'),
            2
        );
    }
}