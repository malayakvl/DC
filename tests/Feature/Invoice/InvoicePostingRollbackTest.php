<?php

namespace Tests\Feature\Invoice;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\InvoiceTestCase;

class InvoicePostingRollbackTest extends InvoiceTestCase
{
    private function documentSnapshot(): array
    {
        $snapshot = [];
        foreach (['invoices', 'invoice_items'] as $table) {
            $snapshot[$table] = DB::table($this->clinicTable($table))
                ->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        }
        return $snapshot;
    }

    private function installFailureTrigger(int $supplierId): void
    {
        // All DDL is inside DatabaseTransactions on dentalcare_test.
        $this->assertSame('dentalcare_test', DB::selectOne('SELECT current_database() AS name')->name);
        $this->assertGreaterThan(0, DB::connection()->transactionLevel());
        $schema = $this->clinicSchema();
        $this->assertMatchesRegularExpression('/^clinic_[1-9][0-9]*$/', $schema);
        $name = 'test_post_fail_' . bin2hex(random_bytes(8));
        DB::unprepared(<<<SQL
            CREATE FUNCTION {$schema}.{$name}() RETURNS trigger
            LANGUAGE plpgsql AS \$test\$
            BEGIN
                IF NOT EXISTS (
                    SELECT 1 FROM {$schema}.store_batches b
                    JOIN {$schema}.store_movements m ON m.batch_id = b.id
                    JOIN {$schema}.store_balances s ON s.store_id = b.store_id
                        AND s.material_id = b.material_id
                    WHERE b.invoice_id = NEW.document_id
                      AND m.document_type = 'income'
                      AND m.document_id = NEW.document_id
                      AND b.fact_qty_left > 0 AND s.fact_qty > 0
                ) THEN
                    RAISE EXCEPTION 'TEST_STOCK_NOT_READY';
                END IF;
                RAISE EXCEPTION 'TEST_SUPPLIER_FAILURE_AFTER_STOCK';
            END;
            \$test\$;
            CREATE TRIGGER {$name}
            BEFORE INSERT ON {$schema}.supplier_movements
            FOR EACH ROW WHEN (NEW.supplier_id = {$supplierId} AND NEW.document_type = 'income')
            EXECUTE FUNCTION {$schema}.{$name}();
            SQL);
    }

    private function assertPostingRollsBack(array $payload): void
    {
        $documents = $this->documentSnapshot();
        $stock = $this->stockSnapshot();
        $this->installFailureTrigger((int) $payload['supplier_id']);
        $payload['status'] = 'posted';
        $this->withoutExceptionHandling();
        try {
            $this->postJson(route('invoice.incoming.updated'), $payload);
            $this->fail('Posting unexpectedly succeeded.');
        } catch (QueryException $exception) {
            $this->assertSame('P0001', (string) $exception->getCode());
            $this->assertStringContainsString('TEST_SUPPLIER_FAILURE_AFTER_STOCK', $exception->getMessage());
        }
        $this->assertSame($documents, $this->documentSnapshot());
        $this->assertStockUnchanged($stock);
    }

    public function test_new_invoice_rolls_back_after_stock_creation(): void
    {
        $this->createClinicContext(['invoice-incoming-create']);
        $payload = $this->createInvoicePayload();
        $this->assertPostingRollsBack($payload);
        $this->assertDatabaseMissing($this->clinicTable('invoices'), [
            'invoice_number' => $payload['invoice_number'],
        ]);
    }

    public function test_existing_draft_is_restored_after_posting_failure(): void
    {
        $this->createClinicContext(['invoice-incoming-create', 'invoice-incoming-edit']);
        $payload = $this->createInvoicePayload();
        $draft = $this->saveInvoice($payload);
        $payload['id'] = $draft->id;
        $payload['rows'][0]['quantity'] = 3;
        $payload['rows'][0]['fact_qty'] = 30;
        $payload['rows'][0]['price'] = 450;
        $payload['rows'][0]['total'] = 450;
        $payload['total_amount'] = 450;
        $this->assertPostingRollsBack($payload);
        $this->assertDatabaseHas($this->clinicTable('invoices'), [
            'id' => $draft->id, 'status' => 'draft', 'total_amount' => 200,
        ]);
    }
}
