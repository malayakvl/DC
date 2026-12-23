<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use Tests\Support\StoreReportTestCase;

class StoreCriticalStockReportTest extends StoreReportTestCase
{
    private function prepareContext(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('dentalcare_test', DB::connection()->getDatabaseName());
        $this->assertSame(1, DB::transactionLevel());
        $this->createReportContext();
    }

    private function report(array $payload): array
    {
        return DB::select(
            'SELECT * FROM core.get_critical_stock_report(?::text, ?::bigint)',
            [$this->clinicSchema(), $payload['store_id']]
        );
    }

    private function monitor(array $payload, array $settings = []): void
    {
        DB::table($this->clinicTable('store_material_settings'))->insert(array_replace([
            'store_id' => $payload['store_id'],
            'material_id' => $payload['rows'][0]['product_id'],
            'is_monitored' => true,
            'analysis_days' => 30,
            'lead_time_days' => 7,
            'safety_days' => 3,
        ], $settings));
    }

    private function row(array $payload): object
    {
        $rows = $this->report($payload);
        $this->assertCount(1, $rows);
        $this->assertEquals($payload['rows'][0]['product_id'], $rows[0]->material_id);
        return $rows[0];
    }

    private function decimal(string $expected, mixed $actual): void
    {
        $this->assertNotNull($actual);
        $this->assertSame(0, bccomp((string) $actual, $expected, 6), "Expected {$expected}, actual {$actual}");
    }

    private function today(): string
    {
        return DB::selectOne('SELECT CURRENT_DATE::text AS value')->value;
    }

    private function batches(array $payload): \Illuminate\Database\Query\Builder
    {
        return DB::table($this->clinicTable('store_batches'))
            ->where('store_id', $payload['store_id'])
            ->where('material_id', $payload['rows'][0]['product_id']);
    }

    private function postInstrument(): array
    {
        $payload = $this->createInvoicePayload();
        DB::table($this->clinicTable('materials'))
            ->where('id', $payload['rows'][0]['product_id'])
            ->update(['is_instrument' => true, 'expected_uses' => 20, 'weight' => 3]);
        $payload['rows'][0] = array_replace($payload['rows'][0], [
            'quantity' => 1, 'fact_qty' => 3, 'pack_qty' => 3, 'price' => 100,
        ]);
        $payload['status'] = 'posted';
        $this->assertSame('posted', $this->saveInvoice($payload)->status);
        return $payload;
    }

    public function test_received_material_is_monitored_automatically(): void
    {
        $this->prepareContext();

        $payload = $this->createPostedInvoice();

        $row = $this->row($payload);

        $this->decimal('2', $row->qty);
        $this->decimal('20', $row->fact_qty);
        $this->decimal('20', $row->available_fact_qty);

        $this->assertEquals(30, $row->analysis_days);
        $this->assertEquals(7, $row->lead_time_days);
        $this->assertEquals(3, $row->safety_days);

        $this->assertNull($row->min_qty);
        $this->assertNull($row->min_fact_qty);
        $this->assertNull($row->min_uses_left);

        $this->assertSame('insufficient_data', $row->status);

        $this->assertFalse(
            DB::table($this->clinicTable('store_material_settings'))
                ->where('store_id', $payload['store_id'])
                ->where('material_id', $payload['rows'][0]['product_id'])
                ->exists()
        );
    }

    public function test_disabled_monitoring_is_excluded(): void
    {
        $this->prepareContext();
        $payload = $this->createPostedInvoice();
        $this->monitor($payload, ['is_monitored' => false]);
        $this->assertSame([], $this->report($payload));
    }

    public function test_material_without_stock_history_is_excluded(): void
    {
        $this->prepareContext();

        $payload = $this->createInvoicePayload();

        $this->assertSame([], $this->report($payload));

        $this->monitor($payload);

        $this->assertSame([], $this->report($payload));
    }

    public function test_draft_invoice_does_not_activate_monitoring(): void
    {
        $this->prepareContext();

        $payload = $this->createInvoicePayload();

        $payload['status'] = 'draft';

        $invoice = $this->saveInvoice($payload);

        $this->assertSame('draft', $invoice->status);

        $this->assertSame([], $this->report($payload));
    }

    public function test_individual_settings_override_defaults(): void
    {
        $this->prepareContext();

        $payload = $this->createPostedInvoice();

        $this->monitor($payload, [
            'min_qty' => 1,
            'min_fact_qty' => 25,
            'analysis_days' => 90,
            'lead_time_days' => 21,
            'safety_days' => 10,
        ]);

        $row = $this->row($payload);

        $this->decimal('1', $row->min_qty);
        $this->decimal('25', $row->min_fact_qty);

        $this->assertEquals(90, $row->analysis_days);
        $this->assertEquals(21, $row->lead_time_days);
        $this->assertEquals(10, $row->safety_days);

        $this->assertSame('critical', $row->status);
        $this->assertSame(
            $this->today(),
            $row->recommended_order_date
        );
    }

    public function test_removing_settings_restores_automatic_monitoring(): void
    {
        $this->prepareContext();

        $payload = $this->createPostedInvoice();

        $this->monitor($payload, [
            'is_monitored' => false,
            'min_fact_qty' => 100,
            'analysis_days' => 90,
            'lead_time_days' => 21,
            'safety_days' => 10,
        ]);

        $this->assertSame([], $this->report($payload));

        $deleted = DB::table(
            $this->clinicTable('store_material_settings')
        )
            ->where('store_id', $payload['store_id'])
            ->where('material_id', $payload['rows'][0]['product_id'])
            ->delete();

        $this->assertSame(1, $deleted);

        $row = $this->row($payload);

        $this->assertEquals(30, $row->analysis_days);
        $this->assertEquals(7, $row->lead_time_days);
        $this->assertEquals(3, $row->safety_days);

        $this->assertNull($row->min_qty);
        $this->assertNull($row->min_fact_qty);
        $this->assertNull($row->min_uses_left);

        $this->assertSame('insufficient_data', $row->status);
    }

    public function test_stock_without_consumption_has_no_forecast(): void
    {
        $this->prepareContext();
        $payload = $this->createPostedInvoice();
        $this->monitor($payload);
        $row = $this->row($payload);
        $this->decimal('2', $row->qty);
        $this->decimal('20', $row->fact_qty);
        $this->decimal('20', $row->available_fact_qty);
        $this->decimal('20', $row->forecast_stock);
        $this->decimal('0', $row->period_consumption);
        $this->assertSame('insufficient_data', $row->status);
        foreach (['reorder_point', 'days_remaining', 'estimated_stockout_date', 'recommended_order_date'] as $field) {
            $this->assertNull($row->$field);
        }
    }

    public function test_manual_thresholds_take_priority_without_consumption(): void
    {
        $this->prepareContext();
        foreach ([['min_fact_qty' => 21], ['min_fact_qty' => 20], ['min_qty' => 2]] as $settings) {
            $payload = $this->createPostedInvoice();
            $this->monitor($payload, $settings);
            $row = $this->row($payload);
            $this->assertSame('critical', $row->status);
            $this->assertSame($this->today(), $row->recommended_order_date);
            $this->assertNull($row->days_remaining);
            $this->assertNull($row->estimated_stockout_date);
        }
    }

    public function test_stock_above_manual_threshold_without_consumption_is_insufficient_data(): void
    {
        $this->prepareContext();
        $payload = $this->createPostedInvoice();
        $this->monitor($payload, ['min_fact_qty' => 19, 'min_qty' => 1]);
        $row = $this->row($payload);
        $this->assertSame('insufficient_data', $row->status);
        $this->assertNull($row->recommended_order_date);
    }

    public function test_instrument_forecast_uses_resource_not_quantity(): void
    {
        $this->prepareContext();
        $payload = $this->postInstrument();
        $this->monitor($payload, ['min_uses_left' => 60]);
        $row = $this->row($payload);
        $this->assertTrue((bool) $row->is_instrument);
        $this->decimal('1', $row->qty);
        $this->decimal('3', $row->fact_qty);
        $this->decimal('60', $row->uses_left);
        $this->decimal('60', $row->available_uses_left);
        $this->decimal('60', $row->forecast_stock);
        $this->assertSame('critical', $row->status);
        $this->assertSame($this->today(), $row->recommended_order_date);
    }

    public function test_expired_stock_is_not_available(): void
    {
        $this->prepareContext();
        $payload = $this->createPostedInvoice();
        $this->monitor($payload);
        $this->assertGreaterThan(0, $this->batches($payload)->update(['expiry_date' => DB::raw('CURRENT_DATE - 1')]));
        $row = $this->row($payload);
        $this->decimal('20', $row->fact_qty);
        $this->decimal('0', $row->available_qty);
        $this->decimal('0', $row->available_fact_qty);
        $this->decimal('0', $row->forecast_stock);
        $this->assertSame('out_of_stock', $row->status);
        $this->assertSame($this->today(), $row->recommended_order_date);
    }

    public function test_partially_expired_instrument_resource_is_excluded(): void
    {
        $this->prepareContext();
        $payload = $this->postInstrument();
        $this->monitor($payload, ['min_uses_left' => 40]);
        $this->assertSame(3, $this->batches($payload)->count());
        $batchId = $this->batches($payload)->orderBy('id')->value('id');
        $this->assertSame(1, $this->batches($payload)->where('id', $batchId)->update(['expiry_date' => DB::raw('CURRENT_DATE - 1')]));
        $row = $this->row($payload);
        $this->decimal('60', $row->uses_left);
        $this->decimal('40', $row->available_uses_left);
        $this->decimal('2', $row->available_fact_qty);
        $this->decimal('40', $row->forecast_stock);
        $this->assertSame('critical', $row->status);
    }

    public function test_expiry_today_is_still_available(): void
    {
        $this->prepareContext();
        $payload = $this->createPostedInvoice();
        $this->monitor($payload);
        $this->assertGreaterThan(0, $this->batches($payload)->update(['expiry_date' => DB::raw('CURRENT_DATE')]));
        $row = $this->row($payload);
        $this->decimal('20', $row->available_fact_qty);
        $this->assertSame('insufficient_data', $row->status);
    }

    public function test_reading_report_does_not_change_data(): void
    {
        $this->prepareContext();
        $payload = $this->postInstrument();
        $this->monitor($payload);
        $snapshot = function (): array {
            $result = $this->stockSnapshot();
            foreach (['store_material_settings', 'act_material_financials', 'act_service_financials'] as $table) {
                $rows = DB::table($this->clinicTable($table))->get()->map(fn ($row) => json_encode($row, JSON_THROW_ON_ERROR))->all();
                sort($rows, SORT_STRING);
                $result[$table] = $rows;
            }
            return $result;
        };
        $before = $snapshot();
        $first = $this->row($payload);
        $this->assertEquals($first, $this->row($payload));
        $this->assertSame($before, $snapshot());
        $this->assertSame(1, DB::transactionLevel());
    }

    public function test_repeated_receipts_do_not_duplicate_monitored_material(): void
    {
        $this->prepareContext();

        $payload = $this->createPostedInvoice();

        $before = $this->row($payload);

        $this->decimal('2', $before->qty);
        $this->decimal('20', $before->fact_qty);

        // Повторное поступление того же материала
        // на тот же склад.
        $payload['invoice_number'] = 'TEST-' .
            \Illuminate\Support\Str::uuid()->toString();

        $invoice = $this->saveInvoice($payload);

        $this->assertSame('posted', $invoice->status);

        // Должна остаться ровно одна строка материала.
        $row = $this->row($payload);

        $this->decimal('4', $row->qty);
        $this->decimal('40', $row->fact_qty);
        $this->decimal('40', $row->available_fact_qty);

        $this->assertSame('insufficient_data', $row->status);

        $this->assertFalse(
            DB::table($this->clinicTable('store_material_settings'))
                ->where('store_id', $payload['store_id'])
                ->where('material_id', $payload['rows'][0]['product_id'])
                ->exists()
        );
    }

    public function test_automatic_monitoring_is_isolated_by_store(): void
    {
        $this->prepareContext();

        // Поступление материала на первый склад.
        $first = $this->createPostedInvoice();

        // Создаём второй склад без поступлений.
        $second = $this->createInvoicePayload();

        $this->assertNotEquals(
            $first['store_id'],
            $second['store_id']
        );

        // На первом складе материал контролируется.
        $row = $this->row($first);

        $this->decimal('20', $row->fact_qty);

        // На втором складе мониторинг отсутствует.
        $this->assertSame([], $this->report($second));

        // Поступление того же материала на второй склад.
        $second['rows'][0] = $first['rows'][0];
        $second['status'] = 'posted';

        $invoice = $this->saveInvoice($second);

        $this->assertSame('posted', $invoice->status);

        // Теперь материал контролируется на обоих складах.
        $firstRow = $this->row($first);
        $secondRow = $this->row($second);

        $this->assertEquals(
            $firstRow->material_id,
            $secondRow->material_id
        );

        $this->decimal('20', $firstRow->fact_qty);
        $this->decimal('20', $secondRow->fact_qty);

        // Отключаем мониторинг только на втором складе.
        $this->monitor($second, [
            'is_monitored' => false,
        ]);

        $this->assertSame([], $this->report($second));

        // Первый склад продолжает контролировать материал.
        $row = $this->row($first);

        $this->decimal('20', $row->fact_qty);
    }
}
