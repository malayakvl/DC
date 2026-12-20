<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use Tests\Support\StoreReportTestCase;

class StoreLossesIntegrationTest extends StoreReportTestCase
{
    private const FROM = '2000-01-01';
    private const TO = '2099-12-31';

    private function prepareContext(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('dentalcare_test', DB::connection()->getDatabaseName());
        $this->assertSame(1, DB::transactionLevel());
        $this->createReportContext();
    }

    private function core(int $storeId, ?int $materialId = null): array
    {
        return DB::select(
            'SELECT * FROM core.get_store_losses_core(?::text, ?::bigint, ?::date, ?::date, ?::bigint)',
            [$this->clinicSchema(), $storeId, self::FROM, self::TO, $materialId]
        );
    }

    private function report(int $storeId): array
    {
        $result = DB::selectOne(
            'SELECT core.get_store_losses_report(?::text, ?::bigint, ?::date, ?::date) AS report',
            [$this->clinicSchema(), $storeId, self::FROM, self::TO]
        );

        return json_decode($result->report, true, 512, JSON_THROW_ON_ERROR);
    }

    private function details(int $storeId, int $materialId): array
    {
        $result = DB::selectOne(
            'SELECT core.get_store_losses_details_report(?::text, ?::bigint, ?::bigint, ?::date, ?::date) AS report',
            [$this->clinicSchema(), $storeId, $materialId, self::FROM, self::TO]
        );

        return json_decode($result->report, true, 512, JSON_THROW_ON_ERROR);
    }

    private function assertEmptyLosses(int $storeId, int $materialId): void
    {
        $this->assertSame([], $this->core($storeId));
        $this->assertSame([], $this->core($storeId, $materialId));

        $report = $this->report($storeId);
        $details = $this->details($storeId, $materialId);

        $this->assertEquals([
            'data' => [],
            'summary' => [
                'materials_count' => 0,
                'operations_count' => 0,
                'documents_count' => 0,
                'batches_count' => 0,
                'instruments_qty' => 0,
                'uses_qty' => 0,
                'loss_amount' => 0,
                'instrument_loss_amount' => 0,
                'material_loss_amount' => 0,
            ],
            'date_from' => self::FROM,
            'date_to' => self::TO,
            'pagination' => [
                'current_page' => 1,
                'per_page' => 25,
                'total' => 0,
                'last_page' => 1,
            ],
        ], $report);

        $this->assertEquals([
            'data' => [],
            'summary' => [
                'operations_count' => 0,
                'documents_count' => 0,
                'batches_count' => 0,
                'qty' => 0,
                'fact_qty' => 0,
                'uses_qty' => 0,
                'loss_amount' => 0,
                'first_loss_at' => null,
                'last_loss_at' => null,
            ],
            'store_id' => $storeId,
            'material_id' => $materialId,
            'date_from' => self::FROM,
            'date_to' => self::TO,
            'pagination' => $report['pagination'],
        ], $details);

        foreach ([$report, $details] as $result) {
            $this->assertSame([], $result['data']);
            foreach ($result['summary'] as $field => $value) {
                if (in_array($field, ['first_loss_at', 'last_loss_at'], true)) {
                    $this->assertNull($value, $field);
                } else {
                    $this->assertTrue(is_int($value) || is_float($value), $field);
                    $this->assertSame(0, bccomp((string) $value, '0', 4), $field);
                }
            }
        }
    }

    private function createInstrumentPayload(): array
    {
        $payload = $this->createInvoicePayload();
        DB::table($this->clinicTable('materials'))
            ->where('id', $payload['rows'][0]['product_id'])
            ->update(['is_instrument' => true, 'expected_uses' => 20, 'weight' => 3]);

        $payload['rows'][0] = array_replace($payload['rows'][0], [
            'quantity' => 1,
            'fact_qty' => 3,
            'pack_qty' => 3,
            'price' => 100,
        ]);

        return $payload;
    }

    private function assertPayloadHasNoLosses(array $payload): void
    {
        $this->assertEmptyLosses((int) $payload['store_id'], (int) $payload['rows'][0]['product_id']);
    }

    public function test_empty_store_returns_complete_zero_reports(): void
    {
        $this->prepareContext();
        $this->assertPayloadHasNoLosses($this->createInvoicePayload());
    }

    public function test_draft_instrument_invoice_does_not_create_losses(): void
    {
        $this->prepareContext();
        $payload = $this->createInstrumentPayload();
        $payload['status'] = 'draft';
        $invoice = $this->saveInvoice($payload);
        $this->assertSame('draft', $invoice->status);
        $this->assertPayloadHasNoLosses($payload);
    }

    public function test_posted_consumable_invoice_does_not_create_losses(): void
    {
        $this->prepareContext();
        $payload = $this->createPostedInvoice();
        $this->assertPayloadHasNoLosses($payload);
    }

    public function test_posted_instrument_invoice_does_not_create_losses(): void
    {
        $this->prepareContext();
        $payload = $this->createInstrumentPayload();
        $payload['status'] = 'posted';
        $invoice = $this->saveInvoice($payload);
        $this->assertSame('posted', $invoice->status);

        $batches = DB::table($this->clinicTable('store_batches'))
            ->where('store_id', $payload['store_id'])
            ->where('material_id', $payload['rows'][0]['product_id'])
            ->get();

        $this->assertCount(3, $batches);
        foreach ($batches as $batch) {
            $this->assertSame(0, bccomp((string) $batch->uses_left, '20', 4));
        }
        $this->assertPayloadHasNoLosses($payload);
    }

    public function test_reading_reports_does_not_change_stock_or_financials(): void
    {
        $this->prepareContext();
        $payload = $this->createInstrumentPayload();
        $payload['status'] = 'posted';
        $this->assertSame('posted', $this->saveInvoice($payload)->status);

        $snapshot = function (): array {
            $result = [];
            foreach (['store_batches', 'store_movements', 'store_balances', 'supplier_movements', 'act_material_financials', 'act_service_financials'] as $table) {
                $rows = DB::table($this->clinicTable($table))->get()->map(fn ($row) => json_encode($row, JSON_THROW_ON_ERROR))->all();
                sort($rows, SORT_STRING);
                $result[$table] = $rows;
            }
            return $result;
        };

        $before = $snapshot();
        $this->assertPayloadHasNoLosses($payload);
        $this->assertPayloadHasNoLosses($payload);
        $this->assertSame($before, $snapshot());
        $this->assertSame(1, DB::transactionLevel());
    }
}
