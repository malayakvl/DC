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

    public function test_unmonitored_material_is_excluded(): void
    {
        $this->prepareContext();
        $payload = $this->createPostedInvoice();
        $this->assertSame([], $this->report($payload));
    }

    public function test_disabled_monitoring_is_excluded(): void
    {
        $this->prepareContext();
        $payload = $this->createPostedInvoice();
        $this->monitor($payload, ['is_monitored' => false]);
        $this->assertSame([], $this->report($payload));
    }

    public function test_material_without_stock_history_is_out_of_stock(): void
    {
        $this->prepareContext();
        $payload = $this->createInvoicePayload();
        $this->monitor($payload);
        $row = $this->row($payload);
        foreach (['qty', 'fact_qty', 'uses_left', 'available_qty', 'available_fact_qty', 'available_uses_left', 'forecast_stock', 'period_consumption', 'period_losses', 'avg_daily_consumption', 'avg_daily_losses', 'days_remaining'] as $field) {
            $this->decimal('0', $row->$field);
        }
        $this->assertNull($row->reorder_point);
        $this->assertSame('out_of_stock', $row->status);
        $this->assertSame($this->today(), $row->estimated_stockout_date);
        $this->assertSame($this->today(), $row->recommended_order_date);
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
}
