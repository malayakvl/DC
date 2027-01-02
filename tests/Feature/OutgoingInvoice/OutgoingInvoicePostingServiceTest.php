<?php

declare(strict_types=1);

namespace Tests\Feature\OutgoingInvoice;

use App\Services\OutgoingInvoice\OutgoingInvoiceDraftService;
use App\Services\OutgoingInvoice\OutgoingInvoicePostingService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\ClinicTestCase;

class OutgoingInvoicePostingServiceTest extends ClinicTestCase
{
    private OutgoingInvoiceDraftService $drafts;
    private OutgoingInvoicePostingService $posting;
    private int $store;
    private int $material;
    private int $unit;
    private int $tax;
    private int $currency;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createClinicContext([
            'invoice-outgoing-view',
            'invoice-outgoing-create',
            'invoice-outgoing-edit',
            'invoice-outgoing-delete',
            'invoice-outgoing-post',
        ]);

        DB::statement(
            "SET LOCAL search_path TO {$this->clinicSchema()}, public, core"
        );

        $this->drafts = app(OutgoingInvoiceDraftService::class);
        $this->posting = app(OutgoingInvoicePostingService::class);

        $template = DB::table('materials')->orderBy('id')->first();
        $this->assertNotNull($template);

        $this->unit = (int) DB::table('units')->orderBy('id')->value('id');
        $this->tax = (int) DB::table('taxes')->where('rate', 20)->value('id');
        $this->currency = (int) DB::table('currencies')->where('name', 'UAH')->value('id');

        $this->assertGreaterThan(0, $this->unit);
        $this->assertGreaterThan(0, $this->tax);
        $this->assertGreaterThan(0, $this->currency);

        $this->store = (int) DB::table('stores')->insertGetId([
            'name' => 'Outgoing Posting ' . Str::uuid(),
            'clinic_id' => $this->clinicId,
            'filial_id' => $this->filialId,
            'user_id' => $this->clinicUser->id,
            'is_main' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->material = (int) DB::table('materials')->insertGetId([
            'name' => 'Posting Retail ' . Str::uuid(),
            'category_id' => $template->category_id,
            'producer_id' => $template->producer_id,
            'unit_id' => $this->unit,
            'weightunit_id' => $this->unit,
            'weight' => 1,
            'price' => 100,
            'retail_price' => 150,
            'price_per_unit' => 100,
            'percent' => 50,
            'is_retail' => true,
            'is_instrument' => false,
            'is_kit' => false,
            'expected_uses' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Фікстура наявного запасу: партія та відповідний баланс.
     * Надходження тестуються окремим набором Invoice.
     */
    private function batch(
        string $fact = '10',
        string $cost = '1000',
        ?string $expiry = null,
        string $arrived = '2026-01-01',
        ?string $pack = null
    ): int {
        $pack ??= $fact;

        $id = (int) DB::table('store_batches')->insertGetId([
            'store_id' => $this->store,
            'material_id' => $this->material,
            'arrived_at' => $arrived,
            'expiry_date' => $expiry,
            'qty' => $pack,
            'qty_left' => $pack,
            'fact_qty' => $fact,
            'fact_qty_left' => $fact,
            'price_per_unit' => bcdiv($cost, $fact, 8),
            'cost_total' => $cost,
            'cost_left' => $cost,
            'uses_total' => null,
            'uses_left' => null,
        ]);

        $key = [
            'store_id' => $this->store,
            'material_id' => $this->material,
        ];

        $balance = DB::table('store_balances')->where($key)->first();

        if ($balance) {
            DB::table('store_balances')->where($key)->update([
                'qty' => bcadd((string) $balance->qty, $pack, 4),
                'fact_qty' => bcadd((string) $balance->fact_qty, $fact, 4),
                'updated_at' => now(),
            ]);
        } else {
            DB::table('store_balances')->insert($key + [
                'qty' => $pack,
                'fact_qty' => $fact,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $id;
    }

    private function payload(string $quantity = '2'): array
    {
        return [
            'store_id' => $this->store,
            'currency_id' => $this->currency,
            'patient_id' => null,
            'tax_id' => $this->tax,
            'invoice_date' => '2026-01-10',
            'comment' => 'Posting test',
            'items' => [[
                'material_id' => $this->material,
                'fact_qty' => $quantity,
                'price' => '150.00',
                'discount_amount' => '10.00',
            ]],
        ];
    }

    private function createDraft(?array $data = null): int
    {
        return $this->drafts->create(
            $this->clinicId,
            $this->filialId,
            $this->clinicUser,
            $data ?? $this->payload()
        );
    }

    private function postInvoice(int $id, ?int $filialId = null): void
    {
        $this->posting->post(
            $this->clinicId,
            $filialId ?? $this->filialId,
            $id,
            $this->clinicUser
        );
    }

    private function invoice(int $id): object
    {
        return DB::table('outgoing_invoices')->where('id', $id)->sole();
    }

    private function items(int $id)
    {
        return DB::table('outgoing_invoice_items')
            ->where('invoice_id', $id)->orderBy('id')->get();
    }

    private function movements(int $id)
    {
        return DB::table('store_movements')
            ->where('document_type', 'outgoing_invoice')
            ->where('document_id', $id)->orderBy('id')->get();
    }

    private function snapshot(): array
    {
        $result = [];

        foreach ([
            'store_batches',
            'store_balances',
            'store_movements',
            'outgoing_invoices',
            'outgoing_invoice_items',
            'outgoing_invoice_item_batches',
            'supplier_movements',
            'payments',
        ] as $table) {
            $result[$table] = DB::selectOne(
                "SELECT md5(COALESCE(
                    string_agg(row_to_json(t)::text, ',' ORDER BY row_to_json(t)::text),
                    ''
                )) AS hash FROM {$table} t"
            )->hash;
        }

        return $result;
    }

    private function decimal(string $expected, mixed $actual, int $scale = 4): void
    {
        $this->assertNotNull($actual);
        $this->assertSame(
            0,
            bccomp($expected, (string) $actual, $scale),
            "Expected {$expected}, got {$actual}"
        );
    }

    private function assertBatch(int $id, string $qty, string $fact, string $cost): void
    {
        $batch = DB::table('store_batches')->where('id', $id)->sole();
        $this->decimal($qty, $batch->qty_left);
        $this->decimal($fact, $batch->fact_qty_left);
        $this->decimal($cost, $batch->cost_left, 2);
        $this->assertNull($batch->uses_total);
        $this->assertNull($batch->uses_left);
    }

    private function assertBalance(string $qty, string $fact): void
    {
        $balance = DB::table('store_balances')
            ->where('store_id', $this->store)
            ->where('material_id', $this->material)
            ->sole();

        $this->decimal($qty, $balance->qty);
        $this->decimal($fact, $balance->fact_qty);
    }

    private function assertMovement(
        object $movement,
        int $invoiceId,
        int $itemId,
        int $batchId,
        string $qty,
        string $fact,
        string $cost
    ): void {
        $this->assertSame('outgoing_invoice', $movement->document_type);
        $this->assertSame($invoiceId, (int) $movement->document_id);
        $this->assertSame($itemId, (int) $movement->outgoing_invoice_item_id);
        $this->assertSame($this->store, (int) $movement->store_id);
        $this->assertSame($this->material, (int) $movement->material_id);
        $this->assertSame($batchId, (int) $movement->batch_id);
        $this->assertSame(-1, (int) $movement->direction);
        $this->assertNull($movement->act_item_id);
        $this->assertNull($movement->inventory_item_id);
        $this->assertNull($movement->transfer_item_id);

        $this->decimal($qty, $movement->qty);
        $this->decimal($fact, $movement->fact_qty);
        $this->decimal('0', $movement->uses_qty);
        $this->decimal($cost, $movement->cost_amount, 2);

        $allocation = DB::table('outgoing_invoice_item_batches')
            ->where('invoice_item_id', $itemId)
            ->where('batch_id', $batchId)
            ->sole();

        $this->decimal($qty, $allocation->qty);
        $this->decimal($fact, $allocation->fact_qty);
        $this->decimal($cost, $allocation->cost_amount, 2);
    }

    private function assertRejected(callable $operation, string $field): void
    {
        $before = $this->snapshot();
        $level = DB::transactionLevel();

        try {
            $operation();
            $this->fail('Expected outgoing invoice validation failure.');
        } catch (ValidationException $exception) {
            $this->assertTrue(
                collect(array_keys($exception->errors()))->contains(
                    static fn (string $key): bool =>
                        $key === $field || str_starts_with($key, $field . '.')
                ),
                implode(', ', array_keys($exception->errors()))
            );
        }

        $this->assertSame($level, DB::transactionLevel());
        $this->assertSame($before, $this->snapshot());
    }

    public function test_post_part_of_batch_preserves_financial_terms_and_stock(): void
    {
        $batch = $this->batch();
        $id = $this->createDraft();
        $itemId = (int) $this->items($id)->sole()->id;

        // Каталожна ціна не повинна змінити збережену ціну продажу.
        DB::table('materials')->where('id', $this->material)
            ->update(['price' => 200, 'retail_price' => 300]);

        $before = $this->snapshot();
        $this->postInvoice($id);

        $invoice = $this->invoice($id);
        $item = $this->items($id)->sole();

        $this->assertSame('posted', $invoice->status);
        $this->assertSame((int) $this->clinicUser->id, (int) $invoice->posted_by);
        $this->assertNotNull($invoice->posted_at);
        $this->assertSame($itemId, (int) $item->id);

        foreach ([
            'tax_rate' => '20.00',
            'total_net' => '290.00',
            'total_tax' => '58.00',
            'total_amount' => '348.00',
            'cost_amount' => '200.00',
        ] as $field => $expected) {
            $this->decimal($expected, $invoice->{$field}, 2);
        }

        foreach ([
            'price' => '150.00',
            'discount_amount' => '10.00',
            'net_amount' => '290.00',
            'tax_amount' => '58.00',
            'total' => '348.00',
            'cost_amount' => '200.00',
        ] as $field => $expected) {
            $this->decimal($expected, $item->{$field}, 2);
        }

        $this->decimal('90', bcsub((string) $invoice->total_net, (string) $invoice->cost_amount, 2), 2);
        $this->decimal('2', $item->qty);
        $this->decimal('2', $item->fact_qty);

        $this->assertBatch($batch, '8', '8', '800');
        $this->assertBalance('8', '8');

        $this->assertMovement($this->movements($id)->sole(), $id, $itemId, $batch, '2', '2', '200');

        $this->assertSame(1, DB::table('outgoing_invoice_item_batches')
            ->where('invoice_item_id', $itemId)->count());

        $after = $this->snapshot();
        $this->assertSame($before['supplier_movements'], $after['supplier_movements']);
        $this->assertSame($before['payments'], $after['payments']);
    }

    public function test_partial_package_sale_preserves_package_and_physical_quantities(): void
    {
        // Одна упаковка з десятьма одиницями.
        DB::table('materials')->where('id', $this->material)->update(['weight' => 10]);

        $batch = $this->batch(pack: '1');
        $id = $this->createDraft();
        $this->postInvoice($id);
        $item = $this->items($id)->sole();

        $this->decimal('0.2', $item->qty);
        $this->decimal('2', $item->fact_qty);
        $this->decimal('200', $item->cost_amount, 2);
        $this->assertBatch($batch, '0.8', '8', '800');
        $this->assertBalance('0.8', '8');
        $this->assertMovement($this->movements($id)->sole(), $id, (int) $item->id, $batch, '0.2', '2', '200');
    }

    public function test_fefo_allocates_multiple_batches_and_excludes_expired_and_future_stock(): void
    {
        $later = $this->batch('5', '500', '2026-04-01');
        $early = $this->batch('2', '160', '2026-02-01', '2026-01-05');
        $expired = $this->batch('9', '900', '2026-01-09');
        $future = $this->batch('9', '900', '2026-01-12', '2026-01-11');

        $id = $this->createDraft($this->payload('3'));
        $this->postInvoice($id);
        $item = $this->items($id)->sole();
        $movements = $this->movements($id);

        $this->assertCount(2, $movements);
        $this->assertMovement($movements[0], $id, (int) $item->id, $early, '2', '2', '160');
        $this->assertMovement($movements[1], $id, (int) $item->id, $later, '1', '1', '100');

        $this->decimal('260', $this->invoice($id)->cost_amount, 2);
        $this->decimal('260', $item->cost_amount, 2);
        $this->assertBatch($early, '0', '0', '0');
        $this->assertBatch($later, '4', '4', '400');
        $this->assertBatch($expired, '9', '9', '900');
        $this->assertBatch($future, '9', '9', '900');
        $this->assertBalance('22', '22');
    }

    public function test_fifo_applies_when_expiry_dates_are_equal(): void
    {
        $later = $this->batch('3', '300', null, '2026-01-05');
        $first = $this->batch('3', '240', null, '2026-01-01');

        $id = $this->createDraft();
        $this->postInvoice($id);

        $item = $this->items($id)->sole();
        $this->assertMovement($this->movements($id)->sole(), $id, (int) $item->id, $first, '2', '2', '160');
        $this->assertBatch($first, '1', '1', '80');
        $this->assertBatch($later, '3', '3', '300');
        $this->assertBalance('4', '4');
    }

    public function test_same_batch_can_supply_two_separate_items_without_double_allocation(): void
    {
        $batch = $this->batch('5', '500');
        $data = $this->payload('2');
        $data['items'][] = array_replace($data['items'][0], ['fact_qty' => '3']);
        $id = $this->createDraft($data);

        $this->postInvoice($id);
        $items = $this->items($id);
        $movements = $this->movements($id);

        $this->assertCount(2, $items);
        $this->assertCount(2, $movements);
        $this->assertMovement($movements[0], $id, (int) $items[0]->id, $batch, '2', '2', '200');
        $this->assertMovement($movements[1], $id, (int) $items[1]->id, $batch, '3', '3', '300');
        $this->decimal('500', $this->invoice($id)->cost_amount, 2);
        $this->assertBatch($batch, '0', '0', '0');
        $this->assertBalance('0', '0');
    }

    public function test_zero_cost_stock_can_be_sold(): void
    {
        $batch = $this->batch('2', '0');
        $id = $this->createDraft();

        $this->postInvoice($id);

        $this->assertSame('posted', $this->invoice($id)->status);
        $this->decimal('0', $this->invoice($id)->cost_amount, 2);
        $item = $this->items($id)->sole();
        $this->assertMovement($this->movements($id)->sole(), $id, (int) $item->id, $batch, '2', '2', '0');
        $this->assertBatch($batch, '0', '0', '0');
        $this->assertBalance('0', '0');
    }

    public function test_empty_invoice_cannot_be_posted(): void
    {
        $data = $this->payload();
        $data['items'] = [];
        $id = $this->createDraft($data);
        $this->assertRejected(fn () => $this->postInvoice($id), 'items');
    }

    public function test_shortage_across_multiple_items_does_not_write_anything(): void
    {
        $batch = $this->batch('3', '300');
        $data = $this->payload();
        $data['items'][] = $data['items'][0];
        $id = $this->createDraft($data);

        $this->assertRejected(fn () => $this->postInvoice($id), 'items');
        $this->assertSame('draft', $this->invoice($id)->status);
        $this->assertBatch($batch, '3', '3', '300');
        $this->assertBalance('3', '3');
    }

    public function test_post_recalculates_stock_after_preview(): void
    {
        $batch = $this->batch('3', '300');
        $first = $this->createDraft();
        $second = $this->createDraft();

        $preview = $this->drafts->preview(
            $this->clinicId, $this->filialId, $first, $this->clinicUser
        );
        $this->assertTrue($preview['can_post']);

        $this->postInvoice($second);
        $this->assertRejected(fn () => $this->postInvoice($first), 'items');

        $this->assertSame('draft', $this->invoice($first)->status);
        $this->assertSame('posted', $this->invoice($second)->status);
        $this->assertBatch($batch, '1', '1', '100');
        $this->assertBalance('1', '1');
    }

    public function test_posted_invoice_cannot_be_reposted_updated_deleted_or_previewed(): void
    {
        $this->batch();
        $id = $this->createDraft();

        $this->postInvoice($id);
        $this->assertRejected(fn () => $this->postInvoice($id), 'invoice');

        $this->assertRejected(fn () => $this->drafts->update(
            $this->clinicId, $this->filialId, $id, $this->clinicUser, $this->payload('3')
        ), 'invoice');

        $this->assertRejected(fn () => $this->drafts->delete(
            $this->clinicId, $this->filialId, $id, $this->clinicUser
        ), 'invoice');

        $this->assertRejected(fn () => $this->drafts->preview(
            $this->clinicId, $this->filialId, $id, $this->clinicUser
        ), 'invoice');
    }

    public function test_post_requires_dedicated_permission(): void
    {
        $this->batch();
        $id = $this->createDraft();

        $permissionId = DB::table('permissions')
            ->where('name', 'invoice-outgoing-post')
            ->where('guard_name', 'web')->value('id');

        $this->assertSame(1, DB::table('role_has_permissions')
            ->where('role_id', $this->roleId)
            ->where('permission_id', $permissionId)->delete());

        $this->assertFalse($this->clinicUser->canClinicFilial(
            'invoice-outgoing-post', $this->clinicId, $this->filialId
        ));

        $before = $this->snapshot();
        $level = DB::transactionLevel();

        try {
            $this->postInvoice($id);
            $this->fail('Posting without permission was accepted.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }

        $this->assertSame($level, DB::transactionLevel());
        $this->assertSame($before, $this->snapshot());
    }

    public function test_invoice_is_isolated_by_filial_even_with_permission_in_both(): void
    {
        $this->batch();
        $id = $this->createDraft();

        $other = (int) DB::table('clinic_filials')->insertGetId([
            'name' => 'Other Retail Filial ' . Str::uuid(),
            'clinic_id' => $this->clinicId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('clinic_filial_user')->insert([
            'clinic_id' => $this->clinicId,
            'filial_id' => $other,
            'user_id' => $this->clinicUser->id,
            'role_id' => $this->roleId,
            'in_scheduler' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertTrue($this->clinicUser->canClinicFilial(
            'invoice-outgoing-post', $this->clinicId, $other
        ));

        $this->withSession(['clinic_id' => $this->clinicId, 'filial_id' => $other]);
        $this->assertRejected(fn () => $this->postInvoice($id, $other), 'invoice');
    }

    public function test_wrong_clinic_context_is_rejected(): void
    {
        $this->batch();
        $id = $this->createDraft();
        $before = $this->snapshot();
        $level = DB::transactionLevel();

        try {
            $this->posting->post(
                $this->clinicId + 1, $this->filialId, $id, $this->clinicUser
            );
            $this->fail('Mismatched clinic context was accepted.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('Контекст клініки', $exception->getMessage());
        }

        $this->assertSame($level, DB::transactionLevel());
        $this->assertSame($before, $this->snapshot());
    }

    public function test_store_marked_main_after_draft_cannot_be_used(): void
    {
        $this->batch();
        $id = $this->createDraft();

        DB::table('stores')->where('id', $this->store)->update(['is_main' => true]);

        $this->assertRejected(fn () => $this->postInvoice($id), 'store_id');
    }

    public function test_changed_retail_flag_invalidates_draft_before_stock_writes(): void
    {
        $id = $this->createDraft();
        DB::table('materials')->where('id', $this->material)->update(['is_retail' => false]);
        $this->assertRejected(fn () => $this->postInvoice($id), 'items');
    }

    public function test_draft_with_existing_allocation_cannot_be_posted(): void
    {
        $batch = $this->batch();
        $id = $this->createDraft();
        $item = $this->items($id)->sole();

        DB::table('outgoing_invoice_item_batches')->insert([
            'invoice_item_id' => $item->id,
            'batch_id' => $batch,
            'qty' => '2',
            'fact_qty' => '2',
            'cost_amount' => '200',
            'created_at' => now(),
        ]);

        $this->assertRejected(fn () => $this->postInvoice($id), 'invoice');
    }

    public function test_draft_with_existing_movement_cannot_be_posted(): void
    {
        $batch = $this->batch();
        $id = $this->createDraft();
        $item = $this->items($id)->sole();

        // Навмисно пошкоджений стан, оминаючи складське ядро.
        DB::table('store_movements')->insert([
            'store_id' => $this->store,
            'material_id' => $this->material,
            'batch_id' => $batch,
            'direction' => -1,
            'qty' => '2',
            'fact_qty' => '2',
            'uses_qty' => '0',
            'cost_amount' => '200',
            'price_per_unit' => '100',
            'document_type' => 'outgoing_invoice',
            'document_id' => $id,
            'outgoing_invoice_item_id' => $item->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertRejected(fn () => $this->postInvoice($id), 'invoice');
    }

    public function test_failure_in_second_movement_rolls_back_entire_document(): void
    {
        $first = $this->batch('1', '100', '2026-02-01');
        $second = $this->batch('1', '100', '2026-03-01');
        $id = $this->createDraft();

        $before = $this->snapshot();
        $level = DB::transactionLevel();

        // Тригер спрацьовує лише після того, як перший рух уже існує.
        DB::unprepared(<<<SQL
            CREATE FUNCTION test_fail_outgoing_post_second()
            RETURNS trigger LANGUAGE plpgsql AS \$\$
            BEGIN
                IF NEW.document_type = 'outgoing_invoice'
                   AND NEW.document_id = {$id}
                   AND NEW.batch_id = {$second}
                THEN
                    IF NOT EXISTS (
                        SELECT 1 FROM store_movements
                        WHERE document_type = 'outgoing_invoice'
                          AND document_id = {$id}
                          AND batch_id = {$first}
                    ) THEN
                        RAISE EXCEPTION 'First outgoing movement is missing';
                    END IF;
                    RAISE EXCEPTION 'Forced outgoing posting failure after first movement';
                END IF;
                RETURN NEW;
            END;
            \$\$;

            CREATE TRIGGER test_fail_outgoing_post_second
            BEFORE INSERT ON store_movements
            FOR EACH ROW
            EXECUTE FUNCTION test_fail_outgoing_post_second();
            SQL
        );

        try {
            try {
                $this->postInvoice($id);
                $this->fail('Forced second movement failure was not raised.');
            } catch (QueryException $exception) {
                $this->assertStringContainsString(
                    'Forced outgoing posting failure after first movement',
                    $exception->getMessage()
                );
            }

            $this->assertSame($level, DB::transactionLevel());
            $this->assertSame($before, $this->snapshot());
        } finally {
            DB::unprepared(<<<'SQL'
                DROP TRIGGER IF EXISTS test_fail_outgoing_post_second ON store_movements;
                DROP FUNCTION IF EXISTS test_fail_outgoing_post_second();
                SQL
            );
        }

        $this->assertSame('draft', $this->invoice($id)->status);
        $this->assertNull($this->invoice($id)->posted_at);
        $this->assertCount(0, $this->movements($id));
        $this->assertBatch($first, '1', '1', '100');
        $this->assertBatch($second, '1', '1', '100');
        $this->assertBalance('2', '2');

        // Після усунення технічної помилки чернетку можна провести.
        $this->postInvoice($id);
        $this->assertSame('posted', $this->invoice($id)->status);
        $this->assertCount(2, $this->movements($id));
        $this->assertBalance('0', '0');
    }
}
