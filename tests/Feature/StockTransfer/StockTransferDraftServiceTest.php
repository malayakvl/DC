<?php
use App\Services\StockTransfer\StockTransferDraftService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\StoreReportTestCase;
use Illuminate\Support\Str;
use App\Services\Inventory\InventoryDraftService;
use App\Services\Inventory\InventoryPostingService;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Illuminate\Database\QueryException;
class StockTransferDraftServiceTest extends StoreReportTestCase
{
    private function prepareTransfer(): array
    {
        $this->createReportContext([
            'stock-transfer-create',
            'stock-transfer-view',
            'stock-transfer-edit',
            'stock-transfer-delete',
            'stock-transfer-post',
        ]);

        $payload = $this->createPostedInvoice();

        $schema = 'clinic_' . (int) $this->clinicId;

        DB::statement(
            "SET LOCAL search_path TO {$schema}, public, core"
        );

        $from = (int) $payload['store_id'];

        $to = DB::table('stores')->insertGetId([
            'name' => 'Transfer destination',
            'clinic_id' => $this->clinicId,
            'filial_id' => $this->filialId,
            'user_id' => $this->clinicUser->id,
            'is_main' => false,
        ]);

        $materialId = (int) $payload['rows'][0]['product_id'];

        $batch = DB::table('store_batches')
            ->where('store_id', $from)
            ->where('material_id', $materialId)
            ->sole();

        return [
            $from,
            (int) $to,
            $materialId,
            (int) $batch->id,
        ];
    }

    private function createDraft(
        int $from,
        int $to
    ): int {
        return app(StockTransferDraftService::class)
            ->create(
                $this->clinicId,
                $this->filialId,
                $from,
                $to,
                $this->clinicUser
            );
    }

    public function test_create_draft_does_not_affect_stock(): void
    {
        [$from, $to] = $this->prepareTransfer();

        $before = $this->stockSnapshot();

        $transferId = $this->createDraft($from, $to);

        $transfer = DB::table('stock_transfers')
            ->where('id', $transferId)
            ->sole();

        $this->assertSame('draft', $transfer->status);

        $this->assertSame(
            $from,
            (int) $transfer->store_from_id
        );

        $this->assertSame(
            $to,
            (int) $transfer->store_to_id
        );

        $this->assertSame(
            $this->filialId,
            (int) $transfer->filial_id
        );

        $this->assertSame(
            (int) $this->clinicUser->id,
            (int) $transfer->created_by
        );

        $this->assertNull($transfer->posted_at);
        $this->assertNull($transfer->posted_by);

        $this->assertMatchesRegularExpression(
            '/^\d{6}-\d{7,}$/',
            $transfer->transfer_number
        );

        $this->assertSame(
            0,
            DB::table('stock_transfer_items')
                ->where('transfer_id', $transferId)
                ->count()
        );

        $this->assertStockUnchanged($before);
    }

    public function test_update_draft_does_not_affect_stock(): void
    {
        [$from, $to, $materialId] =
            $this->prepareTransfer();

        $transferId = $this->createDraft($from, $to);

        $before = $this->stockSnapshot();

        app(StockTransferDraftService::class)->update(
            $this->clinicId,
            $this->filialId,
            $transferId,
            $this->clinicUser,
            [
                'store_from_id' => $from,
                'store_to_id' => $to,
                'comment' => 'Test transfer',
                'items' => [
                    [
                        'material_id' => $materialId,
                        'fact_qty' => '5.5000',
                    ],
                ],
            ]
        );

        $item = DB::table('stock_transfer_items')
            ->where('transfer_id', $transferId)
            ->sole();

        $this->assertSame(
            $materialId,
            (int) $item->material_id
        );

        $this->assertSame(
            '5.5000',
            (string) $item->fact_qty
        );

        $this->assertSame(
            '0.0000',
            (string) $item->qty
        );

        $this->assertSame(
            '0.00',
            (string) $item->cost_amount
        );

        $this->assertSame(
            0,
            DB::table('stock_transfer_item_batches')
                ->where('transfer_item_id', $item->id)
                ->count()
        );

        $this->assertSame(
            'Test transfer',
            DB::table('stock_transfers')
                ->where('id', $transferId)
                ->value('comment')
        );

        $this->assertStockUnchanged($before);
    }

    public function test_draft_can_be_saved_with_shortage(): void
    {
        [$from, $to, $materialId] =
            $this->prepareTransfer();

        $transferId = $this->createDraft($from, $to);

        $before = $this->stockSnapshot();

        $service = app(StockTransferDraftService::class);

        // На складі 20 одиниць, запитуємо 25.
        $service->update(
            $this->clinicId,
            $this->filialId,
            $transferId,
            $this->clinicUser,
            [
                'store_from_id' => $from,
                'store_to_id' => $to,
                'items' => [
                    [
                        'material_id' => $materialId,
                        'fact_qty' => '25',
                    ],
                ],
            ]
        );

        $item = DB::table('stock_transfer_items')
            ->where('transfer_id', $transferId)
            ->sole();

        $this->assertSame(
            '25.0000',
            (string) $item->fact_qty
        );

        $preview = $service->preview(
            $this->clinicId,
            $this->filialId,
            $transferId,
            $this->clinicUser
        );

        $this->assertFalse($preview['can_post']);

        $this->assertArrayHasKey(
            'items',
            $preview['errors']
        );

        $this->assertStringContainsString(
            'Недостатньо залишку',
            $preview['errors']['items'][0]
        );

        $this->assertSame(
            'draft',
            DB::table('stock_transfers')
                ->where('id', $transferId)
                ->value('status')
        );

        $this->assertStockUnchanged($before);
    }

    public function test_manual_selection_is_saved_and_previewed(): void
    {
        [$from, $to, $materialId, $batchId] =
            $this->prepareTransfer();

        $transferId = $this->createDraft($from, $to);

        $before = $this->stockSnapshot();

        $service = app(StockTransferDraftService::class);

        $service->update(
            $this->clinicId,
            $this->filialId,
            $transferId,
            $this->clinicUser,
            [
                'store_from_id' => $from,
                'store_to_id' => $to,
                'items' => [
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
                ],
            ]
        );

        $item = DB::table('stock_transfer_items')
            ->where('transfer_id', $transferId)
            ->sole();

        $selection = DB::table('stock_transfer_item_batches')
            ->where('transfer_item_id', $item->id)
            ->sole();

        $this->assertSame(
            $batchId,
            (int) $selection->batch_id
        );

        $this->assertSame(
            '7.0000',
            (string) $selection->fact_qty
        );

        $preview = $service->preview(
            $this->clinicId,
            $this->filialId,
            $transferId,
            $this->clinicUser
        );

        $this->assertTrue($preview['can_post']);

        $this->assertSame([], $preview['errors']);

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
        ], $preview['items']);

        $this->assertStockUnchanged($before);
    }

    public function test_manual_selection_is_removed_when_switching_to_auto(): void
    {
        [$from, $to, $materialId, $batchId] =
            $this->prepareTransfer();

        $transferId = $this->createDraft($from, $to);

        $before = $this->stockSnapshot();

        $service = app(StockTransferDraftService::class);

        $data = [
            'store_from_id' => $from,
            'store_to_id' => $to,
            'items' => [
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
            ],
        ];

        $service->update(
            $this->clinicId,
            $this->filialId,
            $transferId,
            $this->clinicUser,
            $data
        );

        $oldItem = DB::table('stock_transfer_items')
            ->where('transfer_id', $transferId)
            ->sole();

        $this->assertSame(
            1,
            DB::table('stock_transfer_item_batches')
                ->where('transfer_item_id', $oldItem->id)
                ->count()
        );

        // Перемикаємося на автоматичний підбір.
        $data['items'][0]['fact_qty'] = '12';
        $data['items'][0]['batches'] = [];

        $service->update(
            $this->clinicId,
            $this->filialId,
            $transferId,
            $this->clinicUser,
            $data
        );

        $newItem = DB::table('stock_transfer_items')
            ->where('transfer_id', $transferId)
            ->sole();

        $this->assertNotSame(
            (int) $oldItem->id,
            (int) $newItem->id
        );

        $this->assertSame(
            '12.0000',
            (string) $newItem->fact_qty
        );

        $this->assertFalse(
            DB::table('stock_transfer_items')
                ->where('id', $oldItem->id)
                ->exists()
        );

        $this->assertSame(
            0,
            DB::table('stock_transfer_item_batches')
                ->whereIn('transfer_item_id', [
                    $oldItem->id,
                    $newItem->id,
                ])
                ->count()
        );

        $preview = $service->preview(
            $this->clinicId,
            $this->filialId,
            $transferId,
            $this->clinicUser
        );

        $this->assertTrue($preview['can_post']);

        $this->assertSame([
            [
                'batch_id' => $batchId,
                'fact_qty' => '12.0000',
            ],
        ], $preview['items'][0]['batches']);

        $this->assertStockUnchanged($before);
    }

    public function test_delete_draft_removes_items_and_selections(): void
    {
        [$from, $to, $materialId, $batchId] =
            $this->prepareTransfer();

        $transferId = $this->createDraft($from, $to);

        $before = $this->stockSnapshot();

        $service = app(StockTransferDraftService::class);

        $service->update(
            $this->clinicId,
            $this->filialId,
            $transferId,
            $this->clinicUser,
            [
                'store_from_id' => $from,
                'store_to_id' => $to,
                'items' => [
                    [
                        'material_id' => $materialId,
                        'fact_qty' => '5',
                        'batches' => [
                            [
                                'batch_id' => $batchId,
                                'fact_qty' => '5',
                            ],
                        ],
                    ],
                ],
            ]
        );

        $item = DB::table('stock_transfer_items')
            ->where('transfer_id', $transferId)
            ->sole();

        $this->assertSame(
            1,
            DB::table('stock_transfer_item_batches')
                ->where('transfer_item_id', $item->id)
                ->count()
        );

        $service->delete(
            $this->clinicId,
            $this->filialId,
            $transferId,
            $this->clinicUser
        );

        $this->assertFalse(
            DB::table('stock_transfers')
                ->where('id', $transferId)
                ->exists()
        );

        $this->assertSame(
            0,
            DB::table('stock_transfer_items')
                ->where('transfer_id', $transferId)
                ->count()
        );

        $this->assertSame(
            0,
            DB::table('stock_transfer_item_batches')
                ->where('transfer_item_id', $item->id)
                ->count()
        );

        $this->assertStockUnchanged($before);
    }

    public static function postedTransferOperations(): array
    {
        return [
            'update posted' => ['update'],
            'delete posted' => ['delete'],
            'preview posted' => ['preview'],
        ];
    }

    #[DataProvider('postedTransferOperations')]
    public function test_posted_transfer_is_immutable(
        string $operation
    ): void {
        [$from, $to, $materialId] =
            $this->prepareTransfer();

        $transferId = $this->createDraft($from, $to);

        $service = app(StockTransferDraftService::class);

        $data = [
            'store_from_id' => $from,
            'store_to_id' => $to,
            'items' => [
                [
                    'material_id' => $materialId,
                    'fact_qty' => '5',
                ],
            ],
        ];

        $service->update(
            $this->clinicId,
            $this->filialId,
            $transferId,
            $this->clinicUser,
            $data
        );

        // Імітуємо проведений документ.
        DB::table('stock_transfers')
            ->where('id', $transferId)
            ->update([
                'status' => 'posted',
                'posted_at' => now(),
                'posted_by' => $this->clinicUser->id,
            ]);

        $before = $this->stockSnapshot();

        $headerBefore = (array) DB::table('stock_transfers')
            ->where('id', $transferId)
            ->sole();

        $itemsBefore = DB::table('stock_transfer_items')
            ->where('transfer_id', $transferId)
            ->orderBy('id')
            ->get()
            ->map(static fn ($row) => (array) $row)
            ->all();

        $data['items'][0]['fact_qty'] = '10';

        try {
            match ($operation) {
                'update' => $service->update(
                    $this->clinicId,
                    $this->filialId,
                    $transferId,
                    $this->clinicUser,
                    $data
                ),

                'delete' => $service->delete(
                    $this->clinicId,
                    $this->filialId,
                    $transferId,
                    $this->clinicUser
                ),

                'preview' => $service->preview(
                    $this->clinicId,
                    $this->filialId,
                    $transferId,
                    $this->clinicUser
                ),
            };

            $this->fail(
                'Posted transfer operation was allowed.'
            );
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'transfer',
                $exception->errors()
            );
        }

        $this->assertSame(
            $headerBefore,
            (array) DB::table('stock_transfers')
                ->where('id', $transferId)
                ->sole()
        );

        $this->assertSame(
            $itemsBefore,
            DB::table('stock_transfer_items')
                ->where('transfer_id', $transferId)
                ->orderBy('id')
                ->get()
                ->map(static fn ($row) => (array) $row)
                ->all()
        );

        $this->assertStockUnchanged($before);
    }

    public function test_invalid_update_preserves_previous_draft(): void
    {
        [$from, $to, $materialId, $batchId] =
            $this->prepareTransfer();

        $transferId = $this->createDraft($from, $to);

        $service = app(StockTransferDraftService::class);

        $data = [
            'store_from_id' => $from,
            'store_to_id' => $to,
            'comment' => 'Original comment',
            'items' => [
                [
                    'material_id' => $materialId,
                    'fact_qty' => '5',
                    'batches' => [
                        [
                            'batch_id' => $batchId,
                            'fact_qty' => '5',
                        ],
                    ],
                ],
            ],
        ];

        $service->update(
            $this->clinicId,
            $this->filialId,
            $transferId,
            $this->clinicUser,
            $data
        );

        $before = $this->stockSnapshot();

        $headerBefore = (array) DB::table('stock_transfers')
            ->where('id', $transferId)
            ->sole();

        $itemBefore = (array) DB::table('stock_transfer_items')
            ->where('transfer_id', $transferId)
            ->sole();

        $selectionBefore = (array) DB::table(
            'stock_transfer_item_batches'
        )
            ->where('transfer_item_id', $itemBefore['id'])
            ->sole();

        // Некоректна сума вибраних партій.
        $data['comment'] = 'Changed comment';
        $data['items'][0]['fact_qty'] = '10';

        try {
            $service->update(
                $this->clinicId,
                $this->filialId,
                $transferId,
                $this->clinicUser,
                $data
            );

            $this->fail(
                'Invalid draft update was accepted.'
            );
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'items',
                $exception->errors()
            );

            $this->assertStringContainsString(
                'Кількість вибраних партій не відповідає',
                $exception->errors()['items'][0]
            );
        }

        $this->assertSame(
            $headerBefore,
            (array) DB::table('stock_transfers')
                ->where('id', $transferId)
                ->sole()
        );

        $this->assertSame(
            $itemBefore,
            (array) DB::table('stock_transfer_items')
                ->where('transfer_id', $transferId)
                ->sole()
        );

        $this->assertSame(
            $selectionBefore,
            (array) DB::table('stock_transfer_item_batches')
                ->where('transfer_item_id', $itemBefore['id'])
                ->sole()
        );

        $this->assertStockUnchanged($before);
    }

    private function prepareSecondFilial(
        array $permissions
    ): array {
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
                'name' => "transfer-role-{$token}",
                'guard_name' => 'web',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

        foreach (array_unique($permissions) as $permission) {
            $permissionId = DB::table('permissions')
                ->where('name', $permission)
                ->where('guard_name', 'web')
                ->value('id');

            $this->assertNotNull(
                $permissionId,
                "Permission not found: {$permission}"
            );

            DB::table('role_has_permissions')->insert([
                'permission_id' => $permissionId,
                'role_id' => $roleId,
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

        $storeId = (int) DB::table('stores')
            ->insertGetId([
                'name' => "Transfer Store {$token}",
                'clinic_id' => $this->clinicId,
                'filial_id' => $filialId,
                'user_id' => $this->clinicUser->id,
                'is_main' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

        return [
            $filialId,
            $storeId,
            $roleId,
        ];
    }

    private function revokeTransferPermission(
        int $roleId,
        string $permission
    ): void {
        $permissionId = DB::table('permissions')
            ->where('name', $permission)
            ->where('guard_name', 'web')
            ->value('id');

        $this->assertNotNull($permissionId);

        $deleted = DB::table('role_has_permissions')
            ->where('role_id', $roleId)
            ->where('permission_id', $permissionId)
            ->delete();

        $this->assertSame(1, $deleted);
    }

    private function transferSnapshot(): array
    {
        $snapshot = [];

        foreach ([
                     'stock_transfers',
                     'stock_transfer_items',
                     'stock_transfer_item_batches',
                 ] as $table) {
            $snapshot[$table] = DB::table($table)
                ->orderBy('id')
                ->get()
                ->map(static fn ($row): array => (array) $row)
                ->all();
        }

        return $snapshot;
    }

    public static function crossFilialCreatePermissions(): array
    {
        return [
            'both allowed' => [true, true],
            'source only' => [true, false],
            'destination only' => [false, true],
            'both denied' => [false, false],
        ];
    }

    #[DataProvider('crossFilialCreatePermissions')]
    public function test_cross_filial_create_permissions(
        bool $sourceAllowed,
        bool $destinationAllowed
    ): void {
        [$from] = $this->prepareTransfer();

        [$destinationFilialId, $to, $destinationRoleId] =
            $this->prepareSecondFilial(
                $destinationAllowed
                    ? ['stock-transfer-create']
                    : []
            );

        $this->assertNotSame(
            $this->filialId,
            $destinationFilialId
        );

        $this->assertNotSame(
            $this->roleId,
            $destinationRoleId
        );

        if (!$sourceAllowed) {
            $this->revokeTransferPermission(
                $this->roleId,
                'stock-transfer-create'
            );
        }

        // Перевіряємо фактичні дозволи перед тестом.
        $this->assertSame(
            $sourceAllowed,
            $this->clinicUser->canClinicFilial(
                'stock-transfer-create',
                $this->clinicId,
                $this->filialId
            )
        );

        $this->assertSame(
            $destinationAllowed,
            $this->clinicUser->canClinicFilial(
                'stock-transfer-create',
                $this->clinicId,
                $destinationFilialId
            )
        );

        $stockBefore = $this->stockSnapshot();
        $documentsBefore = $this->transferSnapshot();

        if ($sourceAllowed && $destinationAllowed) {
            $transferId = $this->createDraft(
                $from,
                $to
            );

            $transfer = DB::table('stock_transfers')
                ->where('id', $transferId)
                ->sole();

            $this->assertSame(
                'draft',
                $transfer->status
            );

            $this->assertSame(
                $this->filialId,
                (int) $transfer->filial_id
            );

            $this->assertSame(
                $from,
                (int) $transfer->store_from_id
            );

            $this->assertSame(
                $to,
                (int) $transfer->store_to_id
            );

            $this->assertSame(
                count($documentsBefore['stock_transfers']) + 1,
                DB::table('stock_transfers')->count()
            );

            $this->assertSame(
                0,
                DB::table('stock_transfer_items')
                    ->where('transfer_id', $transferId)
                    ->count()
            );
        } else {
            try {
                $this->createDraft($from, $to);

                $this->fail(
                    'Unauthorized cross-filial transfer was created.'
                );
            } catch (HttpException $exception) {
                $this->assertSame(
                    403,
                    $exception->getStatusCode()
                );
            }

            $this->assertSame(
                $documentsBefore,
                $this->transferSnapshot()
            );
        }

        $this->assertStockUnchanged($stockBefore);
    }


    public static function crossFilialOperationPermissions(): array
    {
        $cases = [];

        foreach ([
                     'update' => 'stock-transfer-edit',
                     'preview' => 'stock-transfer-edit',
                     'delete' => 'stock-transfer-delete',
                 ] as $operation => $permission) {
            foreach ([
                         'both allowed' => [true, true],
                         'source only' => [true, false],
                         'destination only' => [false, true],
                         'both denied' => [false, false],
                     ] as $label => [$source, $destination]) {
                $cases["{$operation}: {$label}"] = [
                    $operation,
                    $permission,
                    $source,
                    $destination,
                ];
            }
        }

        return $cases;
    }

    #[DataProvider('crossFilialOperationPermissions')]
    public function test_cross_filial_operation_permissions(
        string $operation,
        string $permission,
        bool $sourceAllowed,
        bool $destinationAllowed
    ): void {
        [$from, , $materialId, $batchId] =
            $this->prepareTransfer();

        [$destinationFilialId, $to, $destinationRoleId] =
            $this->prepareSecondFilial([
                'stock-transfer-create',
                'stock-transfer-view',
                'stock-transfer-edit',
                'stock-transfer-delete',
                'stock-transfer-post',
            ]);

        $transferId = $this->createDraft($from, $to);

        $service = app(StockTransferDraftService::class);

        $data = [
            'store_from_id' => $from,
            'store_to_id' => $to,
            'comment' => 'Original comment',
            'items' => [
                [
                    'material_id' => $materialId,
                    'fact_qty' => '5',
                    'batches' => [
                        [
                            'batch_id' => $batchId,
                            'fact_qty' => '5',
                        ],
                    ],
                ],
            ],
        ];

        // Спочатку створюємо коректну чернетку.
        $service->update(
            $this->clinicId,
            $this->filialId,
            $transferId,
            $this->clinicUser,
            $data
        );

        // Потім змінюємо лише потрібний дозвіл.
        if (!$sourceAllowed) {
            $this->revokeTransferPermission(
                $this->roleId,
                $permission
            );
        }

        if (!$destinationAllowed) {
            $this->revokeTransferPermission(
                $destinationRoleId,
                $permission
            );
        }

        $this->assertSame(
            $sourceAllowed,
            $this->clinicUser->canClinicFilial(
                $permission,
                $this->clinicId,
                $this->filialId
            )
        );

        $this->assertSame(
            $destinationAllowed,
            $this->clinicUser->canClinicFilial(
                $permission,
                $this->clinicId,
                $destinationFilialId
            )
        );

        $stockBefore = $this->stockSnapshot();
        $documentsBefore = $this->transferSnapshot();

        $data['comment'] = 'Updated comment';
        $data['items'][0]['fact_qty'] = '8';
        $data['items'][0]['batches'][0]['fact_qty'] = '8';

        $execute = function () use (
            $operation,
            $service,
            $transferId,
            $data
        ): mixed {
            return match ($operation) {
                'update' => $service->update(
                    $this->clinicId,
                    $this->filialId,
                    $transferId,
                    $this->clinicUser,
                    $data
                ),

                'preview' => $service->preview(
                    $this->clinicId,
                    $this->filialId,
                    $transferId,
                    $this->clinicUser
                ),

                'delete' => $service->delete(
                    $this->clinicId,
                    $this->filialId,
                    $transferId,
                    $this->clinicUser
                ),
            };
        };

        if ($sourceAllowed && $destinationAllowed) {
            $result = $execute();

            switch ($operation) {
                case 'update':
                    $transfer = DB::table('stock_transfers')
                        ->where('id', $transferId)
                        ->sole();

                    $item = DB::table('stock_transfer_items')
                        ->where('transfer_id', $transferId)
                        ->sole();

                    $selection = DB::table(
                        'stock_transfer_item_batches'
                    )
                        ->where('transfer_item_id', $item->id)
                        ->sole();

                    $this->assertSame(
                        'Updated comment',
                        $transfer->comment
                    );

                    $this->assertSame(
                        '8.0000',
                        (string) $item->fact_qty
                    );

                    $this->assertSame(
                        '8.0000',
                        (string) $selection->fact_qty
                    );

                    $this->assertSame(
                        $batchId,
                        (int) $selection->batch_id
                    );

                    break;

                case 'preview':
                    $this->assertTrue(
                        $result['can_post']
                    );

                    $this->assertSame([
                        [
                            'batch_id' => $batchId,
                            'fact_qty' => '5.0000',
                        ],
                    ], $result['items'][0]['batches']);

                    $this->assertSame(
                        $documentsBefore,
                        $this->transferSnapshot()
                    );

                    break;

                case 'delete':
                    $this->assertFalse(
                        DB::table('stock_transfers')
                            ->where('id', $transferId)
                            ->exists()
                    );

                    $this->assertSame(
                        0,
                        DB::table('stock_transfer_items')
                            ->where('transfer_id', $transferId)
                            ->count()
                    );

                    break;
            }
        } else {
            try {
                $execute();

                $this->fail(
                    "Unauthorized operation {$operation} was allowed."
                );
            } catch (HttpException $exception) {
                $this->assertSame(
                    403,
                    $exception->getStatusCode()
                );
            }

            $this->assertSame(
                $documentsBefore,
                $this->transferSnapshot()
            );
        }

        $this->assertStockUnchanged($stockBefore);
    }

    public function test_update_cannot_change_destination_to_forbidden_store(): void
    {
        [$from, $to, $materialId] =
            $this->prepareTransfer();

        [$foreignFilialId, $foreignStoreId] =
            $this->prepareSecondFilial([
                'stock-transfer-view',
                'stock-transfer-create',
            ]);

        $transferId = $this->createDraft($from, $to);

        $service = app(StockTransferDraftService::class);

        $data = [
            'store_from_id' => $from,
            'store_to_id' => $to,
            'comment' => 'Original comment',
            'items' => [
                [
                    'material_id' => $materialId,
                    'fact_qty' => '5',
                ],
            ],
        ];

        $service->update(
            $this->clinicId,
            $this->filialId,
            $transferId,
            $this->clinicUser,
            $data
        );

        $this->assertFalse(
            $this->clinicUser->canClinicFilial(
                'stock-transfer-edit',
                $this->clinicId,
                $foreignFilialId
            )
        );

        $stockBefore = $this->stockSnapshot();
        $documentsBefore = $this->transferSnapshot();

        $data['store_to_id'] = $foreignStoreId;
        $data['comment'] = 'Unauthorized change';

        try {
            $service->update(
                $this->clinicId,
                $this->filialId,
                $transferId,
                $this->clinicUser,
                $data
            );

            $this->fail(
                'Forbidden destination was accepted.'
            );
        } catch (HttpException $exception) {
            $this->assertSame(
                403,
                $exception->getStatusCode()
            );
        }

        $this->assertSame(
            $documentsBefore,
            $this->transferSnapshot()
        );

        $this->assertStockUnchanged($stockBefore);
    }

    public function test_create_requires_destination_filial_membership(): void
    {
        [$from] = $this->prepareTransfer();

        [$foreignFilialId, $to] =
            $this->prepareSecondFilial([
                'stock-transfer-create',
            ]);

        $deleted = DB::table('clinic_filial_user')
            ->where('clinic_id', $this->clinicId)
            ->where('filial_id', $foreignFilialId)
            ->where('user_id', $this->clinicUser->id)
            ->delete();

        $this->assertSame(1, $deleted);

        $this->assertFalse(
            $this->clinicUser->canClinicFilial(
                'stock-transfer-create',
                $this->clinicId,
                $foreignFilialId
            )
        );

        $stockBefore = $this->stockSnapshot();
        $documentsBefore = $this->transferSnapshot();

        try {
            $this->createDraft($from, $to);

            $this->fail(
                'Transfer without filial membership was created.'
            );
        } catch (HttpException $exception) {
            $this->assertSame(
                403,
                $exception->getStatusCode()
            );
        }

        $this->assertSame(
            $documentsBefore,
            $this->transferSnapshot()
        );

        $this->assertStockUnchanged($stockBefore);
    }

    public function test_create_rejects_same_store(): void
    {
        [$from] = $this->prepareTransfer();

        $stockBefore = $this->stockSnapshot();
        $documentsBefore = $this->transferSnapshot();

        try {
            $this->createDraft($from, $from);

            $this->fail(
                'Transfer to the same store was created.'
            );
        } catch (ValidationException $exception) {
            $this->assertNotEmpty(
                $exception->errors()
            );
        }

        $this->assertSame(
            $documentsBefore,
            $this->transferSnapshot()
        );

        $this->assertStockUnchanged($stockBefore);
    }

    public function test_create_rejects_source_from_another_filial(): void
    {
        [$from] = $this->prepareTransfer();

        [$foreignFilialId, $foreignStoreId] =
            $this->prepareSecondFilial([
                'stock-transfer-create',
            ]);

        $this->assertTrue(
            $this->clinicUser->canClinicFilial(
                'stock-transfer-create',
                $this->clinicId,
                $foreignFilialId
            )
        );

        $stockBefore = $this->stockSnapshot();
        $documentsBefore = $this->transferSnapshot();

        try {
            $this->createDraft(
                $foreignStoreId,
                $from
            );

            $this->fail(
                'Transfer from another filial was created.'
            );
        } catch (ValidationException $exception) {
            $this->assertNotEmpty(
                $exception->errors()
            );
        }

        $this->assertSame(
            $documentsBefore,
            $this->transferSnapshot()
        );

        $this->assertStockUnchanged($stockBefore);
    }

    public function test_update_rejects_source_from_another_filial(): void
    {
        [$from, $to, $materialId] =
            $this->prepareTransfer();

        [$foreignFilialId, $foreignStoreId] =
            $this->prepareSecondFilial([
                'stock-transfer-create',
                'stock-transfer-edit',
            ]);

        $transferId = $this->createDraft($from, $to);

        $service = app(StockTransferDraftService::class);

        $data = [
            'store_from_id' => $from,
            'store_to_id' => $to,
            'comment' => 'Original comment',
            'items' => [
                [
                    'material_id' => $materialId,
                    'fact_qty' => '5',
                ],
            ],
        ];

        $service->update(
            $this->clinicId,
            $this->filialId,
            $transferId,
            $this->clinicUser,
            $data
        );

        $this->assertTrue(
            $this->clinicUser->canClinicFilial(
                'stock-transfer-edit',
                $this->clinicId,
                $foreignFilialId
            )
        );

        $stockBefore = $this->stockSnapshot();
        $documentsBefore = $this->transferSnapshot();

        $data['store_from_id'] = $foreignStoreId;
        $data['comment'] = 'Unauthorized source change';

        try {
            $service->update(
                $this->clinicId,
                $this->filialId,
                $transferId,
                $this->clinicUser,
                $data
            );

            $this->fail(
                'Source store from another filial was accepted.'
            );
        } catch (ValidationException $exception) {
            $this->assertNotEmpty(
                $exception->errors()
            );
        }

        $this->assertSame(
            $documentsBefore,
            $this->transferSnapshot()
        );

        $this->assertStockUnchanged($stockBefore);
    }

    public static function foreignFilialOperations(): array
    {
        return [
            'update' => ['update'],
            'preview' => ['preview'],
            'delete' => ['delete'],
        ];
    }

    #[DataProvider('foreignFilialOperations')]
    public function test_draft_is_isolated_by_source_filial(
        string $operation
    ): void {
        [$from, , $materialId] =
            $this->prepareTransfer();

        [$foreignFilialId, $to] =
            $this->prepareSecondFilial([
                'stock-transfer-create',
                'stock-transfer-edit',
                'stock-transfer-delete',
                'stock-transfer-view',
            ]);

        $transferId = $this->createDraft($from, $to);

        $service = app(StockTransferDraftService::class);

        $data = [
            'store_from_id' => $from,
            'store_to_id' => $to,
            'items' => [
                [
                    'material_id' => $materialId,
                    'fact_qty' => '5',
                ],
            ],
        ];

        $service->update(
            $this->clinicId,
            $this->filialId,
            $transferId,
            $this->clinicUser,
            $data
        );

        // Перемикаємо поточний філіал.
        $this->withSession([
            'clinic_id' => $this->clinicId,
            'filial_id' => $foreignFilialId,
        ]);

        $stockBefore = $this->stockSnapshot();
        $documentsBefore = $this->transferSnapshot();

        try {
            match ($operation) {
                'update' => $service->update(
                    $this->clinicId,
                    $foreignFilialId,
                    $transferId,
                    $this->clinicUser,
                    $data
                ),

                'preview' => $service->preview(
                    $this->clinicId,
                    $foreignFilialId,
                    $transferId,
                    $this->clinicUser
                ),

                'delete' => $service->delete(
                    $this->clinicId,
                    $foreignFilialId,
                    $transferId,
                    $this->clinicUser
                ),
            };

            $this->fail(
                "Foreign filial operation {$operation} was allowed."
            );
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'transfer',
                $exception->errors()
            );
        }

        $this->assertSame(
            $documentsBefore,
            $this->transferSnapshot()
        );

        $this->assertStockUnchanged($stockBefore);
    }

    public static function invalidDraftItems(): array
    {
        return [
            'zero quantity' => ['zero'],
            'negative quantity' => ['negative'],
            'excess precision' => ['precision'],
            'quantity overflow' => ['overflow'],
            'non numeric quantity' => ['text'],
            'unknown material' => ['material'],
            'unknown batch' => ['batch'],
            'duplicate batch' => ['duplicate'],
            'zero batch quantity' => ['batch_zero'],
            'negative batch quantity' => ['batch_negative'],
            'invalid item structure' => ['item_structure'],
            'invalid batch structure' => ['batch_structure'],
        ];
    }

    #[DataProvider('invalidDraftItems')]
    public function test_invalid_items_do_not_change_draft(
        string $scenario
    ): void {
        [$from, $to, $materialId, $batchId] =
            $this->prepareTransfer();

        $transferId = $this->createDraft($from, $to);

        $service = app(StockTransferDraftService::class);

        $data = [
            'store_from_id' => $from,
            'store_to_id' => $to,
            'comment' => 'Original comment',
            'items' => [
                [
                    'material_id' => $materialId,
                    'fact_qty' => '5',
                    'batches' => [
                        [
                            'batch_id' => $batchId,
                            'fact_qty' => '5',
                        ],
                    ],
                ],
            ],
        ];

        $service->update(
            $this->clinicId,
            $this->filialId,
            $transferId,
            $this->clinicUser,
            $data
        );

        $stockBefore = $this->stockSnapshot();
        $documentsBefore = $this->transferSnapshot();

        $data['comment'] = 'Invalid update';

        // Для перевірки кількості матеріалу
        // вимикаємо ручний вибір партій.
        if (in_array($scenario, [
            'zero',
            'negative',
            'precision',
            'overflow',
            'text',
            'material',
        ], true)) {
            $data['items'][0]['batches'] = [];
        }

        switch ($scenario) {
            case 'zero':
                $data['items'][0]['fact_qty'] = '0';
                break;

            case 'negative':
                $data['items'][0]['fact_qty'] = '-1';
                break;

            case 'precision':
                $data['items'][0]['fact_qty'] = '1.00001';
                break;

            case 'overflow':
                $data['items'][0]['fact_qty'] = '100000000';
                break;

            case 'text':
                $data['items'][0]['fact_qty'] = 'abc';
                break;

            case 'material':
                $data['items'][0]['material_id'] =
                    (int) DB::table('materials')->max('id') + 1;
                break;

            case 'batch':
                $data['items'][0]['batches'][0]['batch_id'] =
                    (int) DB::table('store_batches')->max('id') + 1;
                break;

            case 'duplicate':
                $data['items'][0]['batches'] = [
                    [
                        'batch_id' => $batchId,
                        'fact_qty' => '2',
                    ],
                    [
                        'batch_id' => $batchId,
                        'fact_qty' => '3',
                    ],
                ];
                break;

            case 'batch_zero':
                $data['items'][0]['batches'][0]['fact_qty'] = '0';
                break;

            case 'batch_negative':
                $data['items'][0]['batches'][0]['fact_qty'] = '-5';
                break;

            case 'item_structure':
                $data['items'][0] = 'invalid';
                break;

            case 'batch_structure':
                $data['items'][0]['batches'][0] = 'invalid';
                break;
        }

        try {
            $service->update(
                $this->clinicId,
                $this->filialId,
                $transferId,
                $this->clinicUser,
                $data
            );

            $this->fail(
                "Invalid scenario {$scenario} was accepted."
            );
        } catch (ValidationException $exception) {
            $this->assertNotEmpty(
                $exception->errors()
            );

            $this->assertTrue(
                collect(array_keys($exception->errors()))
                    ->contains(
                        static fn (string $key): bool =>
                            $key === 'items'
                            || str_starts_with($key, 'items.')
                    )
            );
        }

        $this->assertSame(
            $documentsBefore,
            $this->transferSnapshot()
        );

        $this->assertStockUnchanged($stockBefore);
    }

    public function test_update_rolls_back_after_database_failure(): void
    {
        [$from, $to, $materialId, $batchId] =
            $this->prepareTransfer();

        $transferId = $this->createDraft($from, $to);

        $service = app(StockTransferDraftService::class);

        $data = [
            'store_from_id' => $from,
            'store_to_id' => $to,
            'comment' => 'Original comment',
            'items' => [
                [
                    'material_id' => $materialId,
                    'fact_qty' => '5',
                    'batches' => [
                        [
                            'batch_id' => $batchId,
                            'fact_qty' => '5',
                        ],
                    ],
                ],
            ],
        ];

        $service->update(
            $this->clinicId,
            $this->filialId,
            $transferId,
            $this->clinicUser,
            $data
        );

        $stockBefore = $this->stockSnapshot();
        $documentsBefore = $this->transferSnapshot();

        // Примусова помилка під час запису нової партії.
        DB::unprepared(<<<'SQL'
        CREATE FUNCTION test_fail_transfer_selection()
        RETURNS trigger
        LANGUAGE plpgsql
        AS $$
        BEGIN
            RAISE EXCEPTION 'Forced transfer selection failure';
        END;
        $$;

        CREATE TRIGGER test_fail_transfer_selection
        BEFORE INSERT ON stock_transfer_item_batches
        FOR EACH ROW
        EXECUTE FUNCTION test_fail_transfer_selection();
        SQL
        );

        $data['comment'] = 'Changed comment';
        $data['items'][0]['fact_qty'] = '8';
        $data['items'][0]['batches'][0]['fact_qty'] = '8';

        $transactionLevel = DB::transactionLevel();

        try {
            try {
                $service->update(
                    $this->clinicId,
                    $this->filialId,
                    $transferId,
                    $this->clinicUser,
                    $data
                );

                $this->fail(
                    'Forced database failure was not raised.'
                );
            } catch (QueryException $exception) {
                $this->assertStringContainsString(
                    'Forced transfer selection failure',
                    $exception->getMessage()
                );
            }

            $this->assertSame(
                $transactionLevel,
                DB::transactionLevel()
            );

            $this->assertSame(
                $documentsBefore,
                $this->transferSnapshot()
            );

            $this->assertStockUnchanged($stockBefore);
        } finally {
            DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS test_fail_transfer_selection
                ON stock_transfer_item_batches;

            DROP FUNCTION IF EXISTS test_fail_transfer_selection();
            SQL
            );
        }

        // Повторне збереження після усунення помилки.
        $service->update(
            $this->clinicId,
            $this->filialId,
            $transferId,
            $this->clinicUser,
            $data
        );

        $transfer = DB::table('stock_transfers')
            ->where('id', $transferId)
            ->sole();

        $item = DB::table('stock_transfer_items')
            ->where('transfer_id', $transferId)
            ->sole();

        $selection = DB::table('stock_transfer_item_batches')
            ->where('transfer_item_id', $item->id)
            ->sole();

        $this->assertSame(
            'Changed comment',
            $transfer->comment
        );

        $this->assertSame(
            '8.0000',
            (string) $item->fact_qty
        );

        $this->assertSame(
            '8.0000',
            (string) $selection->fact_qty
        );

        $this->assertSame(
            $batchId,
            (int) $selection->batch_id
        );

        $this->assertStockUnchanged($stockBefore);
    }

    public static function foreignBatchScenarios(): array
    {
        return [
            'another material' => ['material'],
            'another store' => ['store'],
        ];
    }

    #[DataProvider('foreignBatchScenarios')]
    public function test_draft_rejects_foreign_batch(
        string $scenario
    ): void {
        [$from, $to, $materialId, $batchId] =
            $this->prepareTransfer();

        // Створюємо реальну партію іншого матеріалу.
        $foreignInvoice = $this->createPostedInvoice(
            $scenario === 'store' ? $to : $from
        );

        DB::statement(
            "SET LOCAL search_path TO {$this->clinicSchema()}, public, core"
        );

        $foreignMaterialId =
            (int) $foreignInvoice['rows'][0]['product_id'];

        $foreignBatch = DB::table('store_batches')
            ->where('material_id', $foreignMaterialId)
            ->where('store_id', $scenario === 'store' ? $to : $from)
            ->sole();

        $this->assertNotSame(
            $materialId,
            $foreignMaterialId
        );

        if ($scenario === 'store') {
            // Ізолюємо перевірку складу:
            // партія існує, матеріал правильний,
            // але склад відправлення інший.
            $materialId = $foreignMaterialId;
        }

        $transferId = $this->createDraft($from, $to);

        $stockBefore = $this->stockSnapshot();
        $documentsBefore = $this->transferSnapshot();

        $service = app(StockTransferDraftService::class);

        try {
            $service->update(
                $this->clinicId,
                $this->filialId,
                $transferId,
                $this->clinicUser,
                [
                    'store_from_id' => $from,
                    'store_to_id' => $to,
                    'items' => [
                        [
                            'material_id' => $materialId,
                            'fact_qty' => '5',
                            'batches' => [
                                [
                                    'batch_id' => (int) $foreignBatch->id,
                                    'fact_qty' => '5',
                                ],
                            ],
                        ],
                    ],
                ]
            );

            $this->fail(
                "Foreign batch scenario {$scenario} was accepted."
            );
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'items',
                $exception->errors()
            );

            $this->assertStringContainsString(
                'Вибрана партія не належить матеріалу або складу відправлення',
                $exception->errors()['items'][0]
            );
        }

        $this->assertSame(
            $documentsBefore,
            $this->transferSnapshot()
        );

        $this->assertStockUnchanged($stockBefore);
    }

    public static function fractionalInstrumentScenarios(): array
    {
        return [
            'fractional material quantity' => ['material'],
            'fractional batch quantity' => ['batch'],
        ];
    }

    #[DataProvider('fractionalInstrumentScenarios')]
    public function test_draft_rejects_fractional_instrument(
        string $scenario
    ): void {
        [$from, $to] = $this->prepareTransfer();

        $payload = $this->createInvoicePayload();

        DB::statement(
            "SET LOCAL search_path TO {$this->clinicSchema()}, public, core"
        );

        $materialId = (int) $payload['rows'][0]['product_id'];

        DB::table('materials')
            ->where('id', $materialId)
            ->update([
                'is_instrument' => true,
                'expected_uses' => 50,
            ]);

        $inventoryService = app(InventoryDraftService::class);

        $inventoryId = $inventoryService->create(
            $this->clinicId,
            $this->filialId,
            $from,
            $this->clinicUser->id,
            'partial'
        );

        $inventoryService->addMaterials(
            $this->clinicId,
            $this->filialId,
            $inventoryId,
            [$materialId]
        );

        $inventoryService->saveSurplus(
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
            $this->clinicUser->id
        );

        $batch = DB::table('store_batches')
            ->where('store_id', $from)
            ->where('material_id', $materialId)
            ->sole();

        $this->assertSame(
            '1.0000',
            (string) $batch->fact_qty_left
        );

        $this->assertSame(
            '50.0000',
            (string) $batch->uses_left
        );

        $transferId = $this->createDraft($from, $to);

        $item = [
            'material_id' => $materialId,
            'fact_qty' => $scenario === 'material'
                ? '0.5'
                : '1',
            'batches' => [],
        ];

        if ($scenario === 'batch') {
            $item['batches'] = [
                [
                    'batch_id' => (int) $batch->id,
                    'fact_qty' => '0.5',
                ],
            ];
        }

        $stockBefore = $this->stockSnapshot();
        $documentsBefore = $this->transferSnapshot();

        try {
            app(StockTransferDraftService::class)->update(
                $this->clinicId,
                $this->filialId,
                $transferId,
                $this->clinicUser,
                [
                    'store_from_id' => $from,
                    'store_to_id' => $to,
                    'items' => [$item],
                ]
            );

            $this->fail(
                "Fractional instrument {$scenario} was accepted."
            );
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'items',
                $exception->errors()
            );

            $this->assertStringContainsString(
                'Інструмент можна переміщувати лише цілою одиницею',
                $exception->errors()['items'][0]
            );
        }

        $this->assertSame(
            $documentsBefore,
            $this->transferSnapshot()
        );

        $this->assertStockUnchanged($stockBefore);
    }

    public function test_empty_draft_cannot_be_posted_in_preview(): void
    {
        [$from, $to] = $this->prepareTransfer();

        $transferId = $this->createDraft($from, $to);

        $stockBefore = $this->stockSnapshot();
        $documentsBefore = $this->transferSnapshot();

        $result = app(StockTransferDraftService::class)->preview(
            $this->clinicId,
            $this->filialId,
            $transferId,
            $this->clinicUser
        );

        $this->assertFalse($result['can_post']);

        $this->assertSame([], $result['items']);

        $this->assertArrayHasKey(
            'items',
            $result['errors']
        );

        $this->assertSame(
            $documentsBefore,
            $this->transferSnapshot()
        );

        $this->assertStockUnchanged($stockBefore);
    }

    private function createSecondClinic(): int
    {
        $token = Str::uuid()->toString();

        return (int) DB::table('core.clinics')
            ->insertGetId([
                'name' => "Second Clinic {$token}",
                'address' => 'Test address',
                'uraddress' => 'Test legal address',
                'inn' => '9876543210',
                'edrpou' => '98765432',
                'phone' => '+380990000002',
                'is_filial' => false,
                'user_id' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
    }

    public static function wrongClinicContextOperations(): array
    {
        return [
            'create' => ['create'],
            'update' => ['update'],
            'preview' => ['preview'],
            'delete' => ['delete'],
        ];
    }

    #[DataProvider('wrongClinicContextOperations')]
    public function test_service_rejects_wrong_clinic_context(
        string $operation
    ): void {
        [$from, $to, $materialId] =
            $this->prepareTransfer();

        $transferId = $this->createDraft($from, $to);

        $service = app(StockTransferDraftService::class);

        $data = [
            'store_from_id' => $from,
            'store_to_id' => $to,
            'comment' => 'Original comment',
            'items' => [
                [
                    'material_id' => $materialId,
                    'fact_qty' => '5',
                ],
            ],
        ];

        $service->update(
            $this->clinicId,
            $this->filialId,
            $transferId,
            $this->clinicUser,
            $data
        );

        $secondClinicId = $this->createSecondClinic();

        $this->assertNotSame(
            $this->clinicId,
            $secondClinicId
        );

        $this->assertSame(
            $this->clinicSchema(),
            DB::selectOne(
                'SELECT current_schema() AS name'
            )->name
        );

        $stockBefore = $this->stockSnapshot();
        $documentsBefore = $this->transferSnapshot();

        $data['comment'] = 'Wrong clinic update';

        $rejected = false;

        try {
            match ($operation) {
                'create' => $service->create(
                    $secondClinicId,
                    $this->filialId,
                    $from,
                    $to,
                    $this->clinicUser
                ),

                'update' => $service->update(
                    $secondClinicId,
                    $this->filialId,
                    $transferId,
                    $this->clinicUser,
                    $data
                ),

                'preview' => $service->preview(
                    $secondClinicId,
                    $this->filialId,
                    $transferId,
                    $this->clinicUser
                ),

                'delete' => $service->delete(
                    $secondClinicId,
                    $this->filialId,
                    $transferId,
                    $this->clinicUser
                ),
            };
        } catch (\LogicException $exception) {
            $rejected = true;
        }

        $this->assertTrue(
            $rejected,
            "Wrong clinic context was accepted: {$operation}"
        );

        $this->assertSame(
            $this->clinicSchema(),
            DB::selectOne(
                'SELECT current_schema() AS name'
            )->name
        );

        $this->assertSame(
            $documentsBefore,
            $this->transferSnapshot()
        );

        $this->assertStockUnchanged($stockBefore);
    }

    private function createSecondClinicSchema(
        int $clinicId
    ): string {
        $this->assertSame(
            'dentalcare_test',
            DB::connection()->getDatabaseName()
        );

        $this->assertGreaterThan(
            0,
            DB::transactionLevel()
        );

        $this->assertGreaterThan(0, $clinicId);
        $this->assertNotSame($this->clinicId, $clinicId);

        $schema = "clinic_{$clinicId}";

        DB::statement("CREATE SCHEMA {$schema}");

        foreach ([
                     'stores',
                     'materials',
                     'clinic_filials',
                     'clinic_filial_user',
                     'roles',
                     'permissions',
                     'role_has_permissions',
                     'stock_transfers',
                     'stock_transfer_items',
                     'stock_transfer_item_batches',
                     'store_batches',
                     'store_balances',
                     'store_movements',
                     'supplier_movements',
                 ] as $table) {
            DB::statement("
            CREATE TABLE {$schema}.{$table}
            (LIKE {$this->clinicSchema()}.{$table} INCLUDING ALL)
        ");
        }

        return $schema;
    }

    #[DataProvider('wrongClinicContextOperations')]
    public function test_user_cannot_operate_in_another_clinic(
        string $operation
    ): void {
        [$from, $to] = $this->prepareTransfer();

        $transferId = $this->createDraft($from, $to);

        $secondClinicId = $this->createSecondClinic();

        $schema = $this->createSecondClinicSchema(
            $secondClinicId
        );

        $ownSchema = $this->clinicSchema();

        // Однакові ID філіалу в різних схемах.
        DB::statement("
        INSERT INTO {$schema}.clinic_filials
        SELECT *
        FROM {$ownSchema}.clinic_filials
        WHERE id = ?
    ", [$this->filialId]);

        DB::table("{$schema}.clinic_filials")
            ->where('id', $this->filialId)
            ->update([
                'clinic_id' => $secondClinicId,
            ]);

        // Однакові ID складів.
        DB::statement("
        INSERT INTO {$schema}.stores
        SELECT *
        FROM {$ownSchema}.stores
        WHERE id IN (?, ?)
    ", [$from, $to]);

        DB::table("{$schema}.stores")
            ->update([
                'clinic_id' => $secondClinicId,
            ]);

        // Однаковий ID документа переміщення.
        DB::statement("
        INSERT INTO {$schema}.stock_transfers
        SELECT *
        FROM {$ownSchema}.stock_transfers
        WHERE id = ?
    ", [$transferId]);

        $this->assertFalse(
            DB::table('core.clinic_user')
                ->where('clinic_id', $secondClinicId)
                ->where('user_id', $this->clinicUser->id)
                ->exists()
        );

        $ownStockBefore = $this->stockSnapshot();
        $ownDocumentsBefore = $this->transferSnapshot();

        $service = app(StockTransferDraftService::class);

        // Перемикаємося на реальну чужу схему.
        DB::statement(
            "SET LOCAL search_path TO {$schema}, public, core"
        );

        try {
            $this->assertSame(
                $schema,
                DB::selectOne(
                    'SELECT current_schema() AS name'
                )->name
            );

            $this->assertSame(
                2,
                DB::table('stores')
                    ->where('clinic_id', $secondClinicId)
                    ->whereIn('id', [$from, $to])
                    ->count()
            );

            $this->assertTrue(
                DB::table('stock_transfers')
                    ->where('id', $transferId)
                    ->exists()
            );

            $foreignStockBefore = $this->stockSnapshot();
            $foreignDocumentsBefore = $this->transferSnapshot();

            $data = [
                'store_from_id' => $from,
                'store_to_id' => $to,
                'comment' => 'Unauthorized clinic update',
                'items' => [],
            ];

            try {
                match ($operation) {
                    'create' => $service->create(
                        $secondClinicId,
                        $this->filialId,
                        $from,
                        $to,
                        $this->clinicUser
                    ),

                    'update' => $service->update(
                        $secondClinicId,
                        $this->filialId,
                        $transferId,
                        $this->clinicUser,
                        $data
                    ),

                    'preview' => $service->preview(
                        $secondClinicId,
                        $this->filialId,
                        $transferId,
                        $this->clinicUser
                    ),

                    'delete' => $service->delete(
                        $secondClinicId,
                        $this->filialId,
                        $transferId,
                        $this->clinicUser
                    ),
                };

                $this->fail(
                    "Foreign clinic operation {$operation} was allowed."
                );
            } catch (HttpException $exception) {
                $this->assertSame(
                    403,
                    $exception->getStatusCode()
                );
            }

            $this->assertSame(
                $foreignDocumentsBefore,
                $this->transferSnapshot()
            );

            $this->assertStockUnchanged(
                $foreignStockBefore
            );
        } finally {
            DB::statement(
                "SET LOCAL search_path TO {$ownSchema}, public, core"
            );
        }

        $this->assertSame(
            $ownDocumentsBefore,
            $this->transferSnapshot()
        );

        $this->assertStockUnchanged($ownStockBefore);
    }

    public static function foreignClinicStoreScenarios(): array
    {
        return [
            'create with foreign source' => ['create', 'source'],
            'create with foreign destination' => ['create', 'destination'],
            'update with foreign source' => ['update', 'source'],
            'update with foreign destination' => ['update', 'destination'],
        ];
    }

    #[DataProvider('foreignClinicStoreScenarios')]
    public function test_rejects_store_belonging_to_another_clinic(
        string $operation,
        string $side
    ): void {
        [$from, $to, $materialId] =
            $this->prepareTransfer();

        $transferId = $this->createDraft($from, $to);

        $service = app(StockTransferDraftService::class);

        $data = [
            'store_from_id' => $from,
            'store_to_id' => $to,
            'comment' => 'Original comment',
            'items' => [
                [
                    'material_id' => $materialId,
                    'fact_qty' => '5',
                ],
            ],
        ];

        $service->update(
            $this->clinicId,
            $this->filialId,
            $transferId,
            $this->clinicUser,
            $data
        );

        $secondClinicId = $this->createSecondClinic();

        $foreignStoreId = $side === 'source'
            ? $from
            : $to;

        // Імітуємо некоректну належність складу клініці.
        $updated = DB::table('stores')
            ->where('id', $foreignStoreId)
            ->update([
                'clinic_id' => $secondClinicId,
            ]);

        $this->assertSame(1, $updated);

        $this->assertSame(
            $secondClinicId,
            (int) DB::table('stores')
                ->where('id', $foreignStoreId)
                ->value('clinic_id')
        );

        $stockBefore = $this->stockSnapshot();
        $documentsBefore = $this->transferSnapshot();

        $data['comment'] = 'Unauthorized clinic change';

        try {
            match ($operation) {
                'create' => $this->createDraft(
                    $from,
                    $to
                ),

                'update' => $service->update(
                    $this->clinicId,
                    $this->filialId,
                    $transferId,
                    $this->clinicUser,
                    $data
                ),
            };

            $this->fail(
                "Foreign clinic store accepted: {$operation}/{$side}"
            );
        } catch (ValidationException $exception) {
            $this->assertNotEmpty(
                $exception->errors()
            );
        }

        $this->assertSame(
            $documentsBefore,
            $this->transferSnapshot()
        );

        $this->assertStockUnchanged($stockBefore);
    }
}