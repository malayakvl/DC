<?php

declare(strict_types=1);

namespace Tests\Feature\OutgoingInvoice;

use App\Services\OutgoingInvoice\OutgoingInvoiceDraftService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\ClinicTestCase;

class OutgoingInvoiceDraftServiceTest extends ClinicTestCase
{
    private const PERMISSIONS = [
        'invoice-outgoing-view',
        'invoice-outgoing-create',
        'invoice-outgoing-edit',
        'invoice-outgoing-delete',
        'invoice-outgoing-post',
        'invoice-outgoing-all',
    ];

    private OutgoingInvoiceDraftService $service;

    private int $store;
    private int $material;
    private int $unit;
    private int $tax;
    private int $currency;

    private object $template;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createClinicContext(self::PERMISSIONS);

        DB::statement(
            "SET LOCAL search_path TO {$this->clinicSchema()}, public, core"
        );

        $this->service = app(
            OutgoingInvoiceDraftService::class
        );

        $this->template = DB::table('materials')
            ->orderBy('id')
            ->first();

        $this->assertNotNull($this->template);

        $this->unit = (int) DB::table('units')
            ->orderBy('id')
            ->value('id');

        $this->tax = (int) DB::table('taxes')
            ->where('rate', 20)
            ->value('id');

        $this->currency = (int) DB::table('currencies')
            ->where('name', 'UAH')
            ->value('id');

        $this->assertGreaterThan(0, $this->unit);
        $this->assertGreaterThan(0, $this->tax);
        $this->assertGreaterThan(0, $this->currency);

        $this->store = $this->createStore(
            $this->filialId
        );

        $this->material = $this->createMaterial();
    }

    private function createStore(
        ?int $filialId,
        bool $main = false
    ): int {
        return (int) DB::table('stores')->insertGetId([
            'name' => 'Retail Store ' . Str::uuid(),
            'clinic_id' => $this->clinicId,
            'filial_id' => $filialId,
            'user_id' => $this->clinicUser->id,
            'is_main' => $main,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createMaterial(
        string $type = 'retail'
    ): int {
        return (int) DB::table('materials')->insertGetId([
            'name' => 'Retail Test ' . Str::uuid(),
            'category_id' => $this->template->category_id,
            'producer_id' => $this->template->producer_id,

            'unit_id' => $this->unit,
            'weightunit_id' => $this->unit,
            'weight' => 1,

            'price' => 100,
            'retail_price' => 150,
            'price_per_unit' => 100,
            'percent' => 50,

            'is_retail' => $type === 'retail',
            'is_instrument' => $type === 'instrument',
            'is_kit' => $type === 'kit',

            'expected_uses' =>
                $type === 'instrument' ? 50 : null,

            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createBatch(): int
    {
        return (int) DB::table('store_batches')
            ->insertGetId([
                'store_id' => $this->store,
                'material_id' => $this->material,

                'arrived_at' => '2026-01-01',
                'expiry_date' => null,

                'qty' => '10.0000',
                'qty_left' => '10.0000',

                'fact_qty' => '10.0000',
                'fact_qty_left' => '10.0000',

                'price_per_unit' => '100.00000000',

                'cost_total' => '1000.00',
                'cost_left' => '1000.00',

                'uses_total' => null,
                'uses_left' => null,
            ]);
    }

    private function payload(): array
    {
        return [
            'store_id' => $this->store,
            'currency_id' => $this->currency,
            'patient_id' => null,
            'tax_id' => $this->tax,
            'invoice_date' => '2026-01-10',
            'comment' => 'Original comment',

            'items' => [[
                'material_id' => $this->material,
                'fact_qty' => '2',
                'price' => '150.00',
                'discount_amount' => '10.00',
            ]],
        ];
    }

    private function createDraft(
        ?array $data = null
    ): int {
        return $this->service->create(
            $this->clinicId,
            $this->filialId,
            $this->clinicUser,
            $data ?? $this->payload()
        );
    }

    private function updateDraft(
        int $id,
        array $data
    ): int {
        return $this->service->update(
            $this->clinicId,
            $this->filialId,
            $id,
            $this->clinicUser,
            $data
        );
    }

    private function invoice(int $id): object
    {
        return DB::table('outgoing_invoices')
            ->where('id', $id)
            ->sole();
    }

    private function item(int $id): object
    {
        return DB::table('outgoing_invoice_items')
            ->where('invoice_id', $id)
            ->sole();
    }

    private function stockSnapshot(): array
    {
        return $this->snapshot([
            'store_batches',
            'store_balances',
            'store_movements',
            'outgoing_invoice_item_batches',
        ]);
    }

    private function fullSnapshot(): array
    {
        return $this->snapshot([
            'store_batches',
            'store_balances',
            'store_movements',
            'outgoing_invoices',
            'outgoing_invoice_items',
            'outgoing_invoice_item_batches',
        ]);
    }

    private function snapshot(array $tables): array
    {
        $result = [];

        foreach ($tables as $table) {
            $result[$table] = DB::selectOne(
                "SELECT md5(
                    COALESCE(
                        string_agg(
                            row_to_json(t)::text,
                            ',' ORDER BY row_to_json(t)::text
                        ),
                        ''
                    )
                ) AS hash
                FROM {$table} t"
            )->hash;
        }

        return $result;
    }

    private function executeOperation(
        string $operation,
        int $id,
        ?int $filialId = null
    ): mixed {
        $filialId ??= $this->filialId;

        return match ($operation) {
            'update' => $this->service->update(
                $this->clinicId,
                $filialId,
                $id,
                $this->clinicUser,
                $this->payload()
            ),

            'delete' => $this->service->delete(
                $this->clinicId,
                $filialId,
                $id,
                $this->clinicUser
            ),

            'preview' => $this->service->preview(
                $this->clinicId,
                $filialId,
                $id,
                $this->clinicUser
            ),
        };
    }

    private function assertValidationRejected(
        callable $operation,
        string $field
    ): void {
        $before = $this->fullSnapshot();

        try {
            $operation();

            $this->fail(
                "Invalid operation was accepted: {$field}"
            );
        } catch (ValidationException $exception) {
            $keys = array_keys($exception->errors());

            $this->assertTrue(
                collect($keys)->contains(
                    static fn (string $key): bool =>
                        $key === $field
                        || str_starts_with($key, $field . '.')
                ),
                'Unexpected validation fields: '
                . implode(', ', $keys)
            );
        }

        $this->assertSame(
            $before,
            $this->fullSnapshot()
        );
    }

    private function assertForbiddenOperation(
        callable $operation
    ): void {
        $before = $this->fullSnapshot();

        try {
            $operation();

            $this->fail(
                'Unauthorized operation was accepted.'
            );
        } catch (HttpException $exception) {
            $this->assertSame(
                403,
                $exception->getStatusCode()
            );
        }

        $this->assertSame(
            $before,
            $this->fullSnapshot()
        );
    }

    private function revokePermission(
        string $permission
    ): void {
        $permissionId = DB::table('permissions')
            ->where('name', $permission)
            ->where('guard_name', 'web')
            ->value('id');

        $this->assertNotNull($permissionId);

        $deleted = DB::table('role_has_permissions')
            ->where('role_id', $this->roleId)
            ->where('permission_id', $permissionId)
            ->delete();

        $this->assertSame(1, $deleted);

        $this->assertFalse(
            $this->clinicUser->canClinicFilial(
                $permission,
                $this->clinicId,
                $this->filialId
            )
        );
    }

    private function createSecondFilial(): array
    {
        $filialId = (int) DB::table('clinic_filials')
            ->insertGetId([
                'name' => 'Retail Filial ' . Str::uuid(),
                'clinic_id' => $this->clinicId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

        // Користувач має ті самі права в обох філіалах.
        DB::table('clinic_filial_user')->insert([
            'clinic_id' => $this->clinicId,
            'filial_id' => $filialId,
            'user_id' => $this->clinicUser->id,
            'role_id' => $this->roleId,
            'in_scheduler' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [
            $filialId,
            $this->createStore($filialId),
        ];
    }

    public function test_create_empty_draft(): void
    {
        $data = $this->payload();
        $data['items'] = [];

        unset($data['currency_id']);

        $before = $this->stockSnapshot();

        $id = $this->createDraft($data);
        $invoice = $this->invoice($id);

        $this->assertSame('draft', $invoice->status);

        $this->assertSame(
            $this->filialId,
            (int) $invoice->filial_id
        );

        $this->assertSame(
            $this->store,
            (int) $invoice->store_id
        );

        $this->assertSame(
            $this->currency,
            (int) $invoice->currency_id
        );

        $this->assertSame(
            (int) $this->clinicUser->id,
            (int) $invoice->created_by
        );

        $this->assertNull($invoice->patient_id);
        $this->assertNull($invoice->posted_by);
        $this->assertNull($invoice->posted_at);

        $this->assertSame(
            '0.00',
            (string) $invoice->total_net
        );

        $this->assertSame(
            '0.00',
            (string) $invoice->total_tax
        );

        $this->assertSame(
            '0.00',
            (string) $invoice->total_amount
        );

        $this->assertSame(
            '0.00',
            (string) $invoice->cost_amount
        );

        $this->assertMatchesRegularExpression(
            '/^100126-\d{7,}$/',
            $invoice->invoice_number
        );

        $this->assertSame(
            0,
            DB::table('outgoing_invoice_items')
                ->where('invoice_id', $id)
                ->count()
        );

        $this->assertSame(
            $before,
            $this->stockSnapshot()
        );
    }

    public function test_create_draft_calculates_totals(): void
    {
        $before = $this->stockSnapshot();

        $id = $this->createDraft();

        $invoice = $this->invoice($id);
        $item = $this->item($id);

        // 2 × 150 - 10 = 290.
        // ПДВ 20% = 58.
        // До сплати = 348.

        $this->assertSame(
            '290.00',
            (string) $invoice->total_net
        );

        $this->assertSame(
            '58.00',
            (string) $invoice->total_tax
        );

        $this->assertSame(
            '348.00',
            (string) $invoice->total_amount
        );

        $this->assertSame(
            '20.00',
            (string) $invoice->tax_rate
        );

        $this->assertSame(
            $this->material,
            (int) $item->material_id
        );

        $this->assertSame(
            $this->unit,
            (int) $item->unit_id
        );

        $this->assertSame(
            '2.0000',
            (string) $item->fact_qty
        );

        $this->assertSame(
            '0.0000',
            (string) $item->qty
        );

        $this->assertSame(
            '150.00',
            (string) $item->price
        );

        $this->assertSame(
            '10.00',
            (string) $item->discount_amount
        );

        $this->assertSame(
            '290.00',
            (string) $item->net_amount
        );

        $this->assertSame(
            '58.00',
            (string) $item->tax_amount
        );

        $this->assertSame(
            '348.00',
            (string) $item->total
        );

        $this->assertSame(
            '0.00',
            (string) $item->cost_amount
        );

        $this->assertSame(
            $before,
            $this->stockSnapshot()
        );
    }

    public function test_client_cannot_override_system_fields(): void
    {
        $data = $this->payload();

        $data = array_merge($data, [
            'id' => 999999999,
            'filial_id' => 999999999,
            'invoice_number' => 'FORGED',
            'status' => 'posted',
            'tax_rate' => '0',
            'created_by' => 999999999,
            'posted_by' => 999999999,
            'posted_at' => '2026-01-10',
            'total_net' => '1.00',
            'total_tax' => '0.00',
            'total_amount' => '1.00',
            'cost_amount' => '999.00',
        ]);

        $data['items'][0] = array_merge(
            $data['items'][0],
            [
                'unit_id' => 999999999,
                'qty' => '999',
                'net_amount' => '1.00',
                'tax_amount' => '0.00',
                'total' => '1.00',
                'cost_amount' => '999.00',
                'batches' => [[
                    'batch_id' => 999999999,
                    'fact_qty' => '2',
                ]],
            ]
        );

        $before = $this->stockSnapshot();

        $id = $this->createDraft($data);

        $invoice = $this->invoice($id);
        $item = $this->item($id);

        $this->assertNotSame(999999999, $id);

        $this->assertNotSame(
            'FORGED',
            $invoice->invoice_number
        );

        $this->assertSame('draft', $invoice->status);

        $this->assertSame(
            $this->filialId,
            (int) $invoice->filial_id
        );

        $this->assertSame(
            (int) $this->clinicUser->id,
            (int) $invoice->created_by
        );

        $this->assertNull($invoice->posted_at);
        $this->assertNull($invoice->posted_by);

        $this->assertSame(
            '20.00',
            (string) $invoice->tax_rate
        );

        $this->assertSame(
            '290.00',
            (string) $invoice->total_net
        );

        $this->assertSame(
            '58.00',
            (string) $invoice->total_tax
        );

        $this->assertSame(
            '348.00',
            (string) $invoice->total_amount
        );

        $this->assertSame(
            '0.00',
            (string) $invoice->cost_amount
        );

        $this->assertSame(
            $this->unit,
            (int) $item->unit_id
        );

        $this->assertSame(
            '0.0000',
            (string) $item->qty
        );

        $this->assertSame(
            '290.00',
            (string) $item->net_amount
        );

        $this->assertSame(
            '58.00',
            (string) $item->tax_amount
        );

        $this->assertSame(
            '348.00',
            (string) $item->total
        );

        $this->assertSame(
            '0.00',
            (string) $item->cost_amount
        );

        $this->assertSame(
            $before,
            $this->stockSnapshot()
        );
    }

    public function test_draft_can_be_saved_without_stock(): void
    {
        $before = $this->stockSnapshot();

        $id = $this->createDraft();

        $this->assertSame(
            'draft',
            $this->invoice($id)->status
        );

        $this->assertSame(
            '2.0000',
            (string) $this->item($id)->fact_qty
        );

        $documentsBefore = $this->fullSnapshot();

        $preview = $this->executeOperation(
            'preview',
            $id
        );

        $this->assertFalse($preview['can_post']);
        $this->assertTrue($preview['has_shortage']);

        $this->assertSame(
            '2.0000',
            $preview['items'][0]['shortage_qty']
        );

        $this->assertNull($preview['cost_amount']);

        $this->assertSame(
            $documentsBefore,
            $this->fullSnapshot()
        );

        $this->assertSame(
            $before,
            $this->stockSnapshot()
        );
    }

    public function test_preview_calculates_cost_without_writing(): void
    {
        $batchId = $this->createBatch();

        $id = $this->createDraft();

        $before = $this->fullSnapshot();

        $preview = $this->executeOperation(
            'preview',
            $id
        );

        $this->assertTrue($preview['can_post']);
        $this->assertFalse($preview['has_shortage']);

        $this->assertSame(
            '200.00',
            $preview['cost_amount']
        );

        $this->assertSame(
            '90.00',
            $preview['gross_profit']
        );

        $this->assertSame(
            '348.00',
            $preview['total_amount']
        );

        $this->assertCount(
            1,
            $preview['items'][0]['batches']
        );

        $this->assertSame(
            $batchId,
            (int) $preview['items'][0]['batches'][0]['batch_id']
        );

        $this->assertSame(
            '2.0000',
            $preview['items'][0]['batches'][0]['fact_qty']
        );

        $this->assertSame(
            $before,
            $this->fullSnapshot()
        );
    }

    public function test_empty_draft_cannot_be_posted_in_preview(): void
    {
        $data = $this->payload();
        $data['items'] = [];

        $id = $this->createDraft($data);

        $before = $this->fullSnapshot();

        $preview = $this->executeOperation(
            'preview',
            $id
        );

        $this->assertFalse($preview['can_post']);
        $this->assertFalse($preview['has_shortage']);
        $this->assertSame([], $preview['items']);

        $this->assertSame(
            $before,
            $this->fullSnapshot()
        );
    }

    public function test_update_replaces_items_and_recalculates(): void
    {
        $id = $this->createDraft();

        $oldInvoice = $this->invoice($id);
        $oldItem = $this->item($id);

        $before = $this->stockSnapshot();

        $data = $this->payload();

        $data['comment'] = 'Updated comment';
        $data['items'][0]['fact_qty'] = '3';
        $data['items'][0]['discount_amount'] = '0';

        $result = $this->updateDraft($id, $data);

        $this->assertSame($id, $result);

        $invoice = $this->invoice($id);
        $item = $this->item($id);

        $this->assertSame(
            $oldInvoice->invoice_number,
            $invoice->invoice_number
        );

        $this->assertSame(
            $oldInvoice->created_at,
            $invoice->created_at
        );

        $this->assertSame(
            'Updated comment',
            $invoice->comment
        );

        $this->assertSame(
            '450.00',
            (string) $invoice->total_net
        );

        $this->assertSame(
            '90.00',
            (string) $invoice->total_tax
        );

        $this->assertSame(
            '540.00',
            (string) $invoice->total_amount
        );

        $this->assertSame(
            '3.0000',
            (string) $item->fact_qty
        );

        $this->assertNotSame(
            (int) $oldItem->id,
            (int) $item->id
        );

        $this->assertFalse(
            DB::table('outgoing_invoice_items')
                ->where('id', $oldItem->id)
                ->exists()
        );

        $this->assertSame(
            $before,
            $this->stockSnapshot()
        );
    }

    public function test_update_can_change_store_inside_filial(): void
    {
        $id = $this->createDraft();

        $newStore = $this->createStore(
            $this->filialId
        );

        $before = $this->stockSnapshot();

        $data = $this->payload();
        $data['store_id'] = $newStore;

        $this->updateDraft($id, $data);

        $this->assertSame(
            $newStore,
            (int) $this->invoice($id)->store_id
        );

        $this->assertSame(
            $before,
            $this->stockSnapshot()
        );
    }

    public function test_delete_removes_draft_and_items(): void
    {
        $id = $this->createDraft();

        $before = $this->stockSnapshot();

        $this->executeOperation('delete', $id);

        $this->assertFalse(
            DB::table('outgoing_invoices')
                ->where('id', $id)
                ->exists()
        );

        $this->assertSame(
            0,
            DB::table('outgoing_invoice_items')
                ->where('invoice_id', $id)
                ->count()
        );

        $this->assertSame(
            $before,
            $this->stockSnapshot()
        );
    }

    public static function draftOperations(): array
    {
        return [
            'update' => ['update'],
            'delete' => ['delete'],
            'preview' => ['preview'],
        ];
    }

    #[DataProvider('draftOperations')]
    public function test_posted_invoice_is_immutable(
        string $operation
    ): void {
        $id = $this->createDraft();

        // Імітуємо проведений документ.
        DB::table('outgoing_invoices')
            ->where('id', $id)
            ->update([
                'status' => 'posted',
                'posted_at' => now(),
                'posted_by' => $this->clinicUser->id,
            ]);

        $this->assertValidationRejected(
            fn () => $this->executeOperation(
                $operation,
                $id
            ),
            'invoice'
        );
    }

    public static function invalidMaterials(): array
    {
        return [
            'ordinary material' => ['material'],
            'instrument' => ['instrument'],
            'kit' => ['kit'],
            'unknown material' => ['unknown'],
        ];
    }

    #[DataProvider('invalidMaterials')]
    public function test_create_rejects_non_retail_material(
        string $type
    ): void {
        $materialId = $type === 'unknown'
            ? (int) DB::table('materials')->max('id') + 1
            : $this->createMaterial($type);

        $data = $this->payload();
        $data['items'][0]['material_id'] = $materialId;

        $this->assertValidationRejected(
            fn () => $this->createDraft($data),
            'items'
        );
    }

    public static function invalidItems(): array
    {
        return [
            'zero quantity' => ['fact_qty', '0'],
            'negative quantity' => ['fact_qty', '-1'],
            'fractional quantity' => ['fact_qty', '1.5'],
            'quantity overflow' => ['fact_qty', '100000000'],
            'invalid quantity' => ['fact_qty', 'abc'],
            'negative price' => ['price', '-1'],
            'invalid price' => ['price', 'abc'],
            'excess price precision' => ['price', '10.001'],
            'negative discount' => ['discount_amount', '-1'],
            'excess discount' => ['discount_amount', '301'],
        ];
    }

    #[DataProvider('invalidItems')]
    public function test_invalid_update_preserves_draft(
        string $field,
        mixed $value
    ): void {
        $id = $this->createDraft();

        $data = $this->payload();
        $data['comment'] = 'Invalid update';
        $data['items'][0][$field] = $value;

        $this->assertValidationRejected(
            fn () => $this->updateDraft($id, $data),
            'items'
        );
    }

    public static function invalidHeaders(): array
    {
        return [
            'invalid date' => [
                'invoice_date', '2026-02-30',
            ],
            'invalid date format' => [
                'invoice_date', '10.01.2026',
            ],
            'missing date' => [
                'invoice_date', null,
            ],
            'invalid store' => [
                'store_id', 0,
            ],
            'missing tax' => [
                'tax_id', null,
            ],
            'invalid tax' => [
                'tax_id', 0,
            ],
            'invalid patient' => [
                'patient_id', -1,
            ],
            'invalid currency' => [
                'currency_id', 0,
            ],
            'invalid comment' => [
                'comment', ['invalid'],
            ],
            'invalid items' => [
                'items', 'invalid',
            ],
            'associative items' => [
                'items', ['invalid' => []],
            ],
        ];
    }

    #[DataProvider('invalidHeaders')]
    public function test_create_rejects_invalid_header(
        string $field,
        mixed $value
    ): void {
        $data = $this->payload();
        $data[$field] = $value;

        $this->assertValidationRejected(
            fn () => $this->createDraft($data),
            $field
        );
    }

    public function test_create_rejects_unknown_patient(): void
    {
        $data = $this->payload();

        $data['patient_id'] =
            (int) DB::table('patients')->max('id') + 1;

        $this->assertValidationRejected(
            fn () => $this->createDraft($data),
            'patient_id'
        );
    }

    public function test_create_rejects_unknown_tax(): void
    {
        $data = $this->payload();

        $data['tax_id'] =
            (int) DB::table('taxes')->max('id') + 1;

        $this->assertValidationRejected(
            fn () => $this->createDraft($data),
            'tax_id'
        );
    }

    public function test_create_rejects_foreign_currency(): void
    {
        $currencyId = (int) DB::table('currencies')
            ->where('name', 'USD')
            ->value('id');

        $this->assertGreaterThan(0, $currencyId);

        $data = $this->payload();
        $data['currency_id'] = $currencyId;

        $this->assertValidationRejected(
            fn () => $this->createDraft($data),
            'currency_id'
        );
    }

    public function test_create_requires_create_permission(): void
    {
        $this->revokePermission(
            'invoice-outgoing-create'
        );

        $this->assertForbiddenOperation(
            fn () => $this->createDraft()
        );
    }

    public static function operationPermissions(): array
    {
        return [
            'update' => [
                'update', 'invoice-outgoing-edit',
            ],
            'preview' => [
                'preview', 'invoice-outgoing-edit',
            ],
            'delete' => [
                'delete', 'invoice-outgoing-delete',
            ],
        ];
    }

    #[DataProvider('operationPermissions')]
    public function test_operation_requires_permission(
        string $operation,
        string $permission
    ): void {
        $id = $this->createDraft();

        $this->revokePermission($permission);

        $this->assertForbiddenOperation(
            fn () => $this->executeOperation(
                $operation,
                $id
            )
        );
    }

    public function test_create_rejects_another_filial_store(): void
    {
        [$filialId, $storeId] =
            $this->createSecondFilial();

        $this->assertTrue(
            $this->clinicUser->canClinicFilial(
                'invoice-outgoing-create',
                $this->clinicId,
                $filialId
            )
        );

        $data = $this->payload();
        $data['store_id'] = $storeId;

        $this->assertValidationRejected(
            fn () => $this->createDraft($data),
            'store_id'
        );
    }

    public function test_update_rejects_another_filial_store(): void
    {
        $id = $this->createDraft();

        [$filialId, $storeId] =
            $this->createSecondFilial();

        $this->assertTrue(
            $this->clinicUser->canClinicFilial(
                'invoice-outgoing-edit',
                $this->clinicId,
                $filialId
            )
        );

        $data = $this->payload();
        $data['store_id'] = $storeId;

        $this->assertValidationRejected(
            fn () => $this->updateDraft($id, $data),
            'store_id'
        );
    }

    #[DataProvider('draftOperations')]
    public function test_document_is_isolated_by_filial(
        string $operation
    ): void {
        $id = $this->createDraft();

        [$filialId] = $this->createSecondFilial();

        $this->withSession([
            'clinic_id' => $this->clinicId,
            'filial_id' => $filialId,
        ]);

        $this->assertValidationRejected(
            fn () => $this->executeOperation(
                $operation,
                $id,
                $filialId
            ),
            'invoice'
        );
    }

    public static function mainWarehouseCases(): array
    {
        return [
            'employee' => [false],
            'owner' => [true],
        ];
    }

    #[DataProvider('mainWarehouseCases')]
    public function test_main_warehouse_is_forbidden(
        bool $owner
    ): void {
        if ($owner) {
            DB::table('core.clinics')
                ->where('id', $this->clinicId)
                ->update([
                    'user_id' => $this->clinicUser->id,
                ]);
        }

        $main = $this->createStore(null, true);

        $data = $this->payload();
        $data['store_id'] = $main;

        $this->assertValidationRejected(
            fn () => $this->createDraft($data),
            'store_id'
        );
    }

    public function test_main_flag_is_rejected_even_with_filial(): void
    {
        $main = $this->createStore(
            $this->filialId,
            true
        );

        $data = $this->payload();
        $data['store_id'] = $main;

        $this->assertValidationRejected(
            fn () => $this->createDraft($data),
            'store_id'
        );
    }

    public function test_update_cannot_switch_to_main_warehouse(): void
    {
        $id = $this->createDraft();

        $main = $this->createStore(null, true);

        $data = $this->payload();
        $data['store_id'] = $main;

        $this->assertValidationRejected(
            fn () => $this->updateDraft($id, $data),
            'store_id'
        );
    }

    #[DataProvider('draftOperations')]
    public function test_draft_with_allocations_is_protected(
        string $operation
    ): void {
        $batchId = $this->createBatch();

        $id = $this->createDraft();
        $item = $this->item($id);

        // Імітуємо пошкоджену чернетку.
        DB::table('outgoing_invoice_item_batches')
            ->insert([
                'invoice_item_id' => $item->id,
                'batch_id' => $batchId,
                'qty' => '2.0000',
                'fact_qty' => '2.0000',
                'cost_amount' => '200.00',
                'created_at' => now(),
            ]);

        $this->assertValidationRejected(
            fn () => $this->executeOperation(
                $operation,
                $id
            ),
            'invoice'
        );
    }

    public function test_update_rolls_back_after_database_failure(): void
    {
        $id = $this->createDraft();

        $before = $this->fullSnapshot();

        $transactionLevel = DB::transactionLevel();

        DB::unprepared(<<<'SQL'
            CREATE FUNCTION test_fail_outgoing_item()
            RETURNS trigger
            LANGUAGE plpgsql
            AS $$
            BEGIN
                RAISE EXCEPTION 'Forced outgoing item failure';
            END;
            $$;

            CREATE TRIGGER test_fail_outgoing_item
            BEFORE INSERT ON outgoing_invoice_items
            FOR EACH ROW
            EXECUTE FUNCTION test_fail_outgoing_item();
            SQL
        );

        $data = $this->payload();

        $data['comment'] = 'Changed comment';
        $data['items'][0]['fact_qty'] = '5';
        $data['items'][0]['discount_amount'] = '0';

        try {
            try {
                $this->updateDraft($id, $data);

                $this->fail(
                    'Forced database failure was not raised.'
                );
            } catch (QueryException $exception) {
                $this->assertStringContainsString(
                    'Forced outgoing item failure',
                    $exception->getMessage()
                );
            }

            $this->assertSame(
                $transactionLevel,
                DB::transactionLevel()
            );

            $this->assertSame(
                $before,
                $this->fullSnapshot()
            );
        } finally {
            DB::unprepared(<<<'SQL'
                DROP TRIGGER IF EXISTS test_fail_outgoing_item
                    ON outgoing_invoice_items;

                DROP FUNCTION IF EXISTS test_fail_outgoing_item();
                SQL
            );
        }

        // Після усунення помилки збереження працює.
        $this->updateDraft($id, $data);

        $this->assertSame(
            'Changed comment',
            $this->invoice($id)->comment
        );

        $this->assertSame(
            '5.0000',
            (string) $this->item($id)->fact_qty
        );

        $this->assertSame(
            '900.00',
            (string) $this->invoice($id)->total_amount
        );
    }

    public function test_existing_patient_can_be_attached_and_removed(): void
    {
        $patientId = DB::table('patients')->orderBy('id')->value('id');
        $this->assertNotNull($patientId, 'A seeded patient is required.');

        $before = $this->stockSnapshot();
        $data = $this->payload();
        $data['patient_id'] = (int) $patientId;
        $id = $this->createDraft($data);

        $this->assertSame((int) $patientId, (int) $this->invoice($id)->patient_id);

        $data['patient_id'] = null;
        $this->updateDraft($id, $data);
        $this->assertNull($this->invoice($id)->patient_id);

        $data['patient_id'] = (int) $patientId;
        $this->updateDraft($id, $data);
        $this->assertSame((int) $patientId, (int) $this->invoice($id)->patient_id);
        $this->assertSame($before, $this->stockSnapshot());
    }

    #[DataProvider('draftOperations')]
    public function test_draft_with_movement_without_allocations_is_protected(
        string $operation
    ): void {
        $batchId = $this->createBatch();
        $id = $this->createDraft();
        $item = $this->item($id);

        // Імітуємо пошкоджений стан напряму, оминаючи складське ядро.
        DB::table('store_movements')->insert([
            'store_id' => $this->store,
            'material_id' => $this->material,
            'batch_id' => $batchId,
            'direction' => -1,
            'qty' => '2.0000',
            'fact_qty' => '2.0000',
            'uses_qty' => '0.0000',
            'cost_amount' => '200.00',
            'price_per_unit' => '100.00000000',
            'document_type' => 'outgoing_invoice',
            'document_id' => $id,
            'outgoing_invoice_item_id' => $item->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertFalse(DB::table('outgoing_invoice_item_batches')
            ->where('invoice_item_id', $item->id)->exists());

        $this->assertValidationRejected(
            fn () => $this->executeOperation($operation, $id),
            'invoice'
        );
    }

    public function test_create_rolls_back_after_database_failure(): void
    {
        $before = $this->fullSnapshot();
        $transactionLevel = DB::transactionLevel();

        DB::unprepared(<<<'SQL'
            CREATE FUNCTION test_fail_outgoing_create_item()
            RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF NEW.fact_qty = 3 THEN
                    RAISE EXCEPTION 'Forced outgoing create failure';
                END IF;
                RETURN NEW;
            END;
            $$;

            CREATE TRIGGER test_fail_outgoing_create_item
            BEFORE INSERT ON outgoing_invoice_items
            FOR EACH ROW
            EXECUTE FUNCTION test_fail_outgoing_create_item();
            SQL
        );

        $data = $this->payload();
        $data['items'][] = array_merge($data['items'][0], [
            'fact_qty' => '3',
            'discount_amount' => '0',
        ]);

        try {
            try {
                $this->createDraft($data);
                $this->fail('Forced database failure was not raised.');
            } catch (QueryException $exception) {
                $this->assertStringContainsString(
                    'Forced outgoing create failure',
                    $exception->getMessage()
                );
            }

            $this->assertSame($transactionLevel, DB::transactionLevel());
            $this->assertSame($before, $this->fullSnapshot());
        } finally {
            DB::unprepared(<<<'SQL'
                DROP TRIGGER IF EXISTS test_fail_outgoing_create_item
                    ON outgoing_invoice_items;
                DROP FUNCTION IF EXISTS test_fail_outgoing_create_item();
                SQL
            );
        }

        $stockBefore = $this->stockSnapshot();
        $id = $this->createDraft($data);
        $this->assertSame('draft', $this->invoice($id)->status);
        $this->assertSame('888.00', (string) $this->invoice($id)->total_amount);
        $this->assertSame(2, DB::table('outgoing_invoice_items')
            ->where('invoice_id', $id)->count());
        $this->assertSame($stockBefore, $this->stockSnapshot());
    }
}
