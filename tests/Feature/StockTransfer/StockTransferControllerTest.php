<?php

declare(strict_types=1);

namespace Tests\Feature\StockTransfer;

use App\Services\StockTransfer\StockTransferDraftService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\StoreReportTestCase;

class StockTransferControllerTest extends StoreReportTestCase
{
    private const PERMISSIONS = [
        'stock-transfer-view',
        'stock-transfer-create',
        'stock-transfer-edit',
        'stock-transfer-delete',
        'stock-transfer-post',
    ];

    private function fixture(): array
    {
        $this->withoutVite();
        $this->createReportContext(self::PERMISSIONS);

        $payload = $this->createPostedInvoice();

        $this->setTenantSchema();

        $from = (int) $payload['store_id'];
        $to = $this->createStore($this->filialId);
        $material = (int) $payload['rows'][0]['product_id'];

        $batch = DB::table($this->clinicTable('store_batches'))
            ->where('store_id', $from)
            ->where('material_id', $material)
            ->sole();

        return [$from, $to, $material, (int) $batch->id];
    }

    private function setTenantSchema(): void
    {
        $schema = $this->clinicSchema();

        DB::statement("SET LOCAL search_path TO {$schema}, public, core");
    }

    private function createStore(int $filialId): int
    {
        return (int) DB::table($this->clinicTable('stores'))->insertGetId([
            'name' => 'Transfer Store ' . Str::uuid(),
            'clinic_id' => $this->clinicId,
            'filial_id' => $filialId,
            'user_id' => $this->clinicUser->id,
            'is_main' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function draft(int $from, int $to, int $material): int
    {
        $this->setTenantSchema();

        $service = app(StockTransferDraftService::class);

        $id = $service->create(
            $this->clinicId,
            $this->filialId,
            $from,
            $to,
            $this->clinicUser
        );

        $service->update(
            $this->clinicId,
            $this->filialId,
            $id,
            $this->clinicUser,
            $this->payload($from, $to, $material, '5')
        );

        return $id;
    }

    private function payload(
        int $from,
        int $to,
        int $material,
        string $quantity
    ): array {
        return [
            'store_from_id' => $from,
            'store_to_id' => $to,
            'comment' => 'HTTP transfer',
            'items' => [
                [
                    'material_id' => $material,
                    'fact_qty' => $quantity,
                ],
            ],
        ];
    }

    private function url(string $name, array $parameters = []): string
    {
        return route('stock-transfer.' . $name, $parameters);
    }

    private function transferStatus(int $id): ?string
    {
        return DB::table($this->clinicTable('stock_transfers'))
            ->where('id', $id)
            ->value('status');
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
            $result[$table] = DB::table($this->clinicTable($table))
                ->orderBy('id')
                ->get()
                ->map(static fn ($row): array => (array) $row)
                ->all();
        }

        $result['store_balances'] = DB::table($this->clinicTable('store_balances'))
            ->orderBy('store_id')
            ->orderBy('material_id')
            ->get()
            ->map(static fn ($row): array => (array) $row)
            ->all();

        return $result;
    }

    private function decimal(string $expected, mixed $actual, int $scale = 4): void
    {
        $this->assertNotNull($actual);
        $this->assertSame(
            0,
            bccomp($expected, (string) $actual, $scale),
            "Expected: {$expected}; actual: {$actual}"
        );
    }

    private function revoke(int $roleId, string $permission): void
    {
        $permissionId = DB::table($this->clinicTable('permissions'))
            ->where('name', $permission)
            ->where('guard_name', 'web')
            ->value('id');

        $this->assertNotNull($permissionId);

        $this->assertSame(
            1,
            DB::table($this->clinicTable('role_has_permissions'))
                ->where('role_id', $roleId)
                ->where('permission_id', $permissionId)
                ->delete()
        );
    }

    private function secondFilial(bool $assignUser = true): array
    {
        $token = Str::uuid()->toString();

        $filialId = (int) DB::table($this->clinicTable('clinic_filials'))
            ->insertGetId([
                'name' => "Transfer Filial {$token}",
                'clinic_id' => $this->clinicId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

        $roleId = (int) DB::table($this->clinicTable('roles'))
            ->insertGetId([
                'name' => "transfer-role-{$token}",
                'guard_name' => 'web',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

        foreach (self::PERMISSIONS as $permission) {
            $permissionId = DB::table($this->clinicTable('permissions'))
                ->where('name', $permission)
                ->where('guard_name', 'web')
                ->value('id');

            $this->assertNotNull($permissionId);

            DB::table($this->clinicTable('role_has_permissions'))->insert([
                'role_id' => $roleId,
                'permission_id' => $permissionId,
            ]);
        }

        if ($assignUser) {
            DB::table($this->clinicTable('clinic_filial_user'))->insert([
                'clinic_id' => $this->clinicId,
                'filial_id' => $filialId,
                'user_id' => $this->clinicUser->id,
                'role_id' => $roleId,
                'in_scheduler' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return [$filialId, $this->createStore($filialId), $roleId];
    }

    public function test_document_lifecycle_through_http(): void
    {
        [$from, $to, $material, $batch] = $this->fixture();

        $this->get($this->url('create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('StockTransfer/Create', false)
                ->where('formData.id', null)
                ->where('formData.status', 'draft')
                ->has('formRowData', 0)
                ->etc()
            );

        $created = $this->postJson($this->url('update'), [
            'store_from_id' => $from,
            'store_to_id' => $to,
            'comment' => 'HTTP transfer',
        ])->assertCreated();

        $id = (int) $created->json('id');
        $this->assertGreaterThan(0, $id);
        $this->assertSame('draft', $this->transferStatus($id));

        $data = $this->payload($from, $to, $material, '5');
        $data['id'] = $id;
        $data['items'][0]['batches'] = [
            ['batch_id' => $batch, 'fact_qty' => '5'],
        ];

        $this->postJson($this->url('update'), $data)
            ->assertOk()
            ->assertJsonPath('id', $id);

        $this->get($this->url('edit', ['id' => $id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('StockTransfer/Edit', false)
                ->where('formData.status', 'draft')
                ->has('formRowData', 1)
                ->has('formRowData.0.batches', 1)
                ->where('permissions.post', true)
                ->etc()
            );

        $this->postJson($this->url('preview', ['id' => $id]))
            ->assertOk()
            ->assertJsonPath('can_post', true)
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.batches.0.fact_qty', '5.0000');

        $this->postJson($this->url('post', ['id' => $id]))
            ->assertOk()
            ->assertJsonPath('id', $id);

        $this->assertSame('posted', $this->transferStatus($id));

        $this->get($this->url('view', ['id' => $id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('StockTransfer/View', false)
                ->where('formData.status', 'posted')
                ->where('permissions.edit', false)
                ->where('permissions.post', false)
                ->has('formRowData', 1)
                ->has('formRowData.0.batches', 1)
                ->where('formRowData.0.batches.0.fact_qty', '5.0000')
                ->etc()
            );

        $this->decimal(
            '5',
            DB::table($this->clinicTable('store_batches'))
                ->where('source_type', 'stock_transfer')
                ->where('source_id', $id)
                ->where('store_id', $to)
                ->sum('fact_qty_left')
        );

        $this->decimal(
            '15',
            DB::table($this->clinicTable('store_batches'))
                ->where('id', $batch)
                ->value('fact_qty_left')
        );
    }

    public function test_list_filters_and_pagination(): void
    {
        [$from, $to, $material] = $this->fixture();
        $draft = $this->draft($from, $to, $material);
        $posted = $this->draft($from, $to, $material);

        $this->postJson($this->url('post', ['id' => $posted]))
            ->assertOk();

        $this->get($this->url('index', [
            'store_from_id' => $from,
            'status' => 'draft',
        ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('StockTransfer/List', false)
                ->where('total', 1)
                ->has('listData', 1)
                ->where('listData.0.id', fn ($value) => (int) $value === $draft)
                ->where('listData.0.permissions.edit', true)
                ->etc()
            );

        $this->get($this->url('index', [
            'store_to_id' => $to,
            'limit' => 1,
            'offset' => 1,
        ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('total', 2)
                ->has('listData', 1)
                ->where('listData.0.id', fn ($value) => (int) $value === $draft)
                ->etc()
            );
    }

    public function test_draft_can_be_deleted_through_http(): void
    {
        [$from, $to, $material] = $this->fixture();

        $id = $this->draft($from, $to, $material);

        $before = $this->snapshot();

        $this->deleteJson($this->url('destroy', ['id' => $id]))
            ->assertOk()
            ->assertJsonPath('id', $id);

        $this->assertNull($this->transferStatus($id));

        $after = $this->snapshot();

        foreach (['store_batches', 'store_movements', 'store_balances', 'supplier_movements'] as $table) {
            $this->assertSame($before[$table], $after[$table], $table);
        }
    }

    public function test_shortage_preview_and_failed_post_do_not_change_document(): void
    {
        [$from, $to, $material] = $this->fixture();
        $id = $this->draft($from, $to, $material);

        $data = $this->payload($from, $to, $material, '25');
        $data['id'] = $id;

        $this->postJson($this->url('update'), $data)->assertOk();

        $before = $this->snapshot();

        $this->postJson($this->url('preview', ['id' => $id]))
            ->assertOk()
            ->assertJsonPath('can_post', false)
            ->assertJsonStructure(['errors' => ['items']]);

        $this->postJson($this->url('post', ['id' => $id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items');

        $this->assertSame($before, $this->snapshot());
    }

    public function test_create_saves_header_and_items_atomically_with_create_permission_only(): void
    {
        [$from, $to, $material, $batch] = $this->fixture();
        $before = $this->snapshot();

        // Дані, які не можна передавати з клієнта.
        $this->postJson($this->url('update'), [
            ...$this->payload($from, $to, $material, '5'),
            'status' => 'posted',
        ])->assertUnprocessable()->assertJsonValidationErrors('status');

        $this->postJson($this->url('update'), [
            ...$this->payload($from, $to, $material, '5'),
            'filial_id' => $this->filialId,
        ])->assertUnprocessable()->assertJsonValidationErrors('filial_id');

        $this->postJson($this->url('update'), $this->payload($from, $to, $material, '0'))
            ->assertUnprocessable()->assertJsonValidationErrors('items');

        // Другий рядок помилковий: навіть перший рядок і шапка не мають зберегтись.
        $invalid = $this->payload($from, $to, $material, '5');
        $invalid['items'][] = [
            'material_id' => $material,
            'fact_qty' => '4',
            'batches' => [['batch_id' => $batch, 'fact_qty' => '3']],
        ];
        $this->postJson($this->url('update'), $invalid)
            ->assertUnprocessable()->assertJsonValidationErrors('items');

        $this->assertSame($before, $this->snapshot());

        $this->revoke($this->roleId, 'stock-transfer-edit');

        $data = $this->payload($from, $to, $material, '5');
        $data['items'][0]['batches'] = [['batch_id' => $batch, 'fact_qty' => '5']];
        $result = $this->postJson($this->url('update'), $data)->assertCreated();
        $id = (int) $result->json('id');

        $this->assertSame('draft', $this->transferStatus($id));

        $item = DB::table($this->clinicTable('stock_transfer_items'))
            ->where('transfer_id', $id)->sole();
        $this->assertSame($material, (int) $item->material_id);
        $this->decimal('5', $item->fact_qty);
        $this->decimal('0', $item->cost_amount, 2);

        $selection = DB::table($this->clinicTable('stock_transfer_item_batches'))
            ->where('transfer_item_id', $item->id)->sole();
        $this->assertSame($batch, (int) $selection->batch_id);
        $this->decimal('5', $selection->fact_qty);

        $after = $this->snapshot();
        foreach (['store_batches', 'store_movements', 'store_balances', 'supplier_movements'] as $table) {
            $this->assertSame($before[$table], $after[$table]);
        }

        $this->postJson(
            $this->url('update'),
            ['id' => $id, ...$this->payload($from, $to, $material, '6')]
        )->assertForbidden();
    }

    public function test_unsaved_form_can_search_and_select_batches_without_creating_document(): void
    {
        [$from, $to, $material, $batch] = $this->fixture();
        $prefix = 'Transfer unsaved ' . Str::random(10);
        DB::table($this->clinicTable('materials'))->where('id', $material)
            ->update(['name' => $prefix]);

        $this->revoke($this->roleId, 'stock-transfer-edit');
        $before = $this->snapshot();
        $pair = ['store_from_id' => $from, 'store_to_id' => $to];

        $result = $this->postJson($this->url('selection.materials'), [
            ...$pair, 'searchName' => $prefix,
        ])->assertOk()->assertJsonCount(1, 'items');
        $this->assertSame($material, (int) $result->json('items.0.id'));

        $result = $this->getJson($this->url('selection.batches', [
            ...$pair, 'material_id' => $material,
        ]))->assertOk()->assertJsonCount(1, 'items');
        $this->assertSame($batch, (int) $result->json('items.0.batch_id'));

        $this->assertSame($before, $this->snapshot());

        $this->revoke($this->roleId, 'stock-transfer-create');
        $this->postJson($this->url('selection.materials'), [
            ...$pair, 'searchName' => $prefix,
        ])->assertForbidden();
        $this->getJson($this->url('selection.batches', [
            ...$pair, 'material_id' => $material,
        ]))->assertForbidden();
        $this->assertSame($before, $this->snapshot());
    }

    public function test_unsaved_selection_requires_permissions_for_both_stores(): void
    {
        [$from, , $material] = $this->fixture();
        [, $to, $roleId] = $this->secondFilial();
        $this->revoke($roleId, 'stock-transfer-create');

        $before = $this->snapshot();
        $pair = ['store_from_id' => $from, 'store_to_id' => $to];
        $this->postJson($this->url('selection.materials'), [
            ...$pair, 'searchName' => 'test',
        ])->assertForbidden();
        $this->getJson($this->url('selection.batches', [
            ...$pair, 'material_id' => $material,
        ]))->assertForbidden();
        $this->assertSame($before, $this->snapshot());
    }

    public function test_main_warehouse_selection_is_available_only_to_owner(): void
    {
        [$from, $main, $material] = $this->fixture();
        DB::table($this->clinicTable('stores'))->where('id', $main)
            ->update(['filial_id' => null, 'is_main' => true]);

        $pair = ['store_from_id' => $from, 'store_to_id' => $main];
        $before = $this->snapshot();

        $this->postJson($this->url('selection.materials'), [
            ...$pair, 'searchName' => 'test',
        ])->assertForbidden();
        $this->getJson($this->url('selection.batches', [
            ...$pair, 'material_id' => $material,
        ]))->assertForbidden();

        DB::table('core.clinics')->where('id', $this->clinicId)
            ->update(['user_id' => $this->clinicUser->id]);

        $this->getJson($this->url('selection.batches', [
            ...$pair, 'material_id' => $material,
        ]))->assertOk()->assertJsonCount(1, 'items');

        $this->getJson($this->url('selection.batches', [
            'store_from_id' => $main,
            'store_to_id' => $from,
            'material_id' => $material,
        ]))->assertOk()->assertJsonCount(0, 'items');

        $this->assertSame($before, $this->snapshot());
    }

    public function test_existing_draft_can_select_from_changed_source_before_saving_header(): void
    {
        [$from, $to, $material] = $this->fixture();
        $next = $this->createPostedInvoice();
        $newSource = (int) $next['store_id'];
        $newMaterial = (int) $next['rows'][0]['product_id'];
        $prefix = 'Changed source ' . Str::random(10);
        DB::table($this->clinicTable('materials'))->where('id', $newMaterial)
            ->update(['name' => $prefix]);

        $id = $this->draft($from, $to, $material);
        $pair = ['id' => $id, 'store_from_id' => $newSource, 'store_to_id' => $to];
        $this->revoke($this->roleId, 'stock-transfer-create');
        $before = $this->snapshot();

        $result = $this->postJson($this->url('selection.materials'), [
            ...$pair, 'searchName' => $prefix,
        ])->assertOk()->assertJsonCount(1, 'items');
        $this->assertSame($newMaterial, (int) $result->json('items.0.id'));

        $this->getJson($this->url('selection.batches', [
            ...$pair, 'material_id' => $material,
        ]))->assertOk()->assertJsonCount(0, 'items');
        $this->getJson($this->url('selection.batches', [
            ...$pair, 'material_id' => $newMaterial,
        ]))->assertOk()->assertJsonCount(1, 'items');

        $this->assertSame($before, $this->snapshot());

        $this->postJson($this->url('post', ['id' => $id]))->assertOk();
        $after = $this->snapshot();
        $this->postJson($this->url('selection.materials'), [
            ...$pair, 'searchName' => $prefix,
        ])->assertConflict();
        $this->getJson($this->url('selection.batches', [
            ...$pair, 'material_id' => $newMaterial,
        ]))->assertConflict();
        $this->assertSame($after, $this->snapshot());
    }

    public function test_posted_document_cannot_be_changed_through_any_endpoint(): void
    {
        [$from, $to, $material] = $this->fixture();
        $id = $this->draft($from, $to, $material);

        $this->postJson($this->url('post', ['id' => $id]))->assertOk();

        $before = $this->snapshot();

        $this->getJson($this->url('edit', ['id' => $id]))->assertConflict();

        $this->postJson(
            $this->url('update'),
            ['id' => $id, ...$this->payload($from, $to, $material, '10')]
        )->assertConflict();

        $this->postJson($this->url('post', ['id' => $id]))->assertConflict();
        $this->postJson($this->url('preview', ['id' => $id]))->assertConflict();
        $this->deleteJson($this->url('destroy', ['id' => $id]))->assertConflict();
        $this->postJson($this->url('materials.search', ['id' => $id]), [
            'searchName' => 'test',
        ])->assertConflict();
        $this->getJson($this->url('batches', [
            'id' => $id,
            'material_id' => $material,
        ]))->assertConflict();

        $this->assertSame($before, $this->snapshot());
    }

    public static function permissionEndpoints(): array
    {
        return [
            'index' => ['GET', 'index', 'stock-transfer-view'],
            'view' => ['GET', 'view', 'stock-transfer-view'],
            'create page' => ['GET', 'create', 'stock-transfer-create'],
            'create header' => ['POST', 'update', 'stock-transfer-create'],
            'edit page' => ['GET', 'edit', 'stock-transfer-edit'],
            'update' => ['POST', 'update', 'stock-transfer-edit'],
            'preview' => ['POST', 'preview', 'stock-transfer-edit'],
            'search' => ['POST', 'materials.search', 'stock-transfer-edit'],
            'batches' => ['GET', 'batches', 'stock-transfer-edit'],
            'post' => ['POST', 'post', 'stock-transfer-post'],
            'delete' => ['DELETE', 'destroy', 'stock-transfer-delete'],
        ];
    }

    #[DataProvider('permissionEndpoints')]
    public function test_endpoint_requires_its_own_permission(
        string $method,
        string $route,
        string $permission
    ): void {
        [$from, $to, $material] = $this->fixture();
        $id = $this->draft($from, $to, $material);
        $this->revoke($this->roleId, $permission);

        $before = $this->snapshot();

        $parameters = in_array($route, ['index', 'create', 'update'], true)
            ? []
            : ['id' => $id];

        $data = match ($route) {
            'update' => $permission === 'stock-transfer-create'
                ? ['store_from_id' => $from, 'store_to_id' => $to]
                : ['id' => $id, ...$this->payload($from, $to, $material, '6')],
            'materials.search' => ['searchName' => 'test'],
            default => [],
        };

        if ($route === 'batches') {
            $parameters['material_id'] = $material;
        }

        $this->json($method, $this->url($route, $parameters), $data)
            ->assertForbidden();

        $this->assertSame($before, $this->snapshot());
    }

    public function test_cross_filial_visibility_and_permissions(): void
    {
        [$from, , $material] = $this->fixture();
        [$filialId, $to, $roleId] = $this->secondFilial();

        $id = $this->draft($from, $to, $material);

        $this->get($this->url('edit', ['id' => $id]))
            ->assertOk();

        // Без права редагування у філії отримання.
        $this->revoke($roleId, 'stock-transfer-edit');

        $this->getJson($this->url('edit', ['id' => $id]))->assertForbidden();
        $this->postJson($this->url('preview', ['id' => $id]))->assertForbidden();

        // Право проведення незалежне від права редагування.
        $this->postJson($this->url('post', ['id' => $id]))->assertOk();

        $this->get($this->url('view', ['id' => $id]))->assertOk();

        $this->revoke($roleId, 'stock-transfer-view');

        $this->getJson($this->url('view', ['id' => $id]))->assertForbidden();

        $this->get($this->url('index', ['store_from_id' => $from]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('total', 0)
                ->has('listData', 0)
                ->etc()
            );
    }

    public function test_document_is_not_accessible_from_destination_filial(): void
    {
        [$from, , $material] = $this->fixture();
        [$filialId, $to] = $this->secondFilial();
        $id = $this->draft($from, $to, $material);

        $this->withSession(['filial_id' => $filialId]);

        $before = $this->snapshot();

        $this->getJson($this->url('view', ['id' => $id]))->assertNotFound();
        $this->getJson($this->url('edit', ['id' => $id]))->assertNotFound();
        $this->postJson($this->url('post', ['id' => $id]))->assertNotFound();
        $this->deleteJson($this->url('destroy', ['id' => $id]))->assertNotFound();

        $this->assertSame($before, $this->snapshot());
    }

    public function test_unknown_destination_filial_is_not_available(): void
    {
        [$from] = $this->fixture();
        [, $to] = $this->secondFilial(false);

        $this->get($this->url('create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('storeToData', fn ($stores) => collect($stores)
                    ->contains(fn ($store) => (int) data_get($store, 'id') === $to) === false
                )
                ->etc()
            );

        $before = $this->snapshot();

        $this->postJson($this->url('update'), [
            'store_from_id' => $from,
            'store_to_id' => $to,
        ])->assertForbidden();

        $this->assertSame($before, $this->snapshot());
    }

    public function test_search_and_batches_are_restricted_to_source_warehouse(): void
    {
        [$from, $to, $material, $batch] = $this->fixture();

        $other = $this->createPostedInvoice();
        $otherMaterial = (int) $other['rows'][0]['product_id'];

        $this->assertNotSame($material, $otherMaterial);

        $prefix = 'Transfer ' . Str::random(10);

        DB::table($this->clinicTable('materials'))
            ->where('id', $material)
            ->update(['name' => $prefix . ' A']);

        DB::table($this->clinicTable('materials'))
            ->where('id', $otherMaterial)
            ->update(['name' => $prefix . ' B']);

        $id = $this->draft($from, $to, $material);
        $before = $this->snapshot();

        $result = $this->postJson($this->url('materials.search', ['id' => $id]), [
            'searchName' => $prefix,
        ])->assertOk()->assertJsonCount(1, 'items');

        $this->assertSame($material, (int) $result->json('items.0.id'));

        $result = $this->getJson($this->url('batches', [
            'id' => $id,
            'material_id' => $material,
        ]))->assertOk()->assertJsonCount(1, 'items');

        $this->assertSame($batch, (int) $result->json('items.0.batch_id'));

        $this->getJson($this->url('batches', [
            'id' => $id,
            'material_id' => $otherMaterial,
        ]))->assertOk()->assertJsonCount(0, 'items');

        $this->assertSame($before, $this->snapshot());
    }
}
