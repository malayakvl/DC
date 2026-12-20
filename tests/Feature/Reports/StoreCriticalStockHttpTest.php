<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use Tests\Support\StoreReportTestCase;

class StoreCriticalStockHttpTest extends StoreReportTestCase
{
    private function createMonitoredMaterial(): array
    {
        $payload = $this->createPostedInvoice();

        $storeId = (int) $payload['store_id'];
        $materialId = (int) $payload['rows'][0]['product_id'];

        DB::table($this->clinicTable('store_material_settings'))
            ->insert([
                'store_id' => $storeId,
                'material_id' => $materialId,
                'min_qty' => '1.0000',
                'min_fact_qty' => '25.0000',
                'min_uses_left' => null,
                'is_monitored' => true,
                'analysis_days' => 30,
                'lead_time_days' => 7,
                'safety_days' => 3,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

        return [
            'store_id' => $storeId,
            'material_id' => $materialId,
        ];
    }

    private function reportUrl(
        int $storeId,
        array $filters = []
    ): string {
        return route('reports.critical-stock', [
            ...$filters,
            'store_id' => $storeId,
        ]);
    }

    public function test_report_returns_expected_structure(): void
    {
        $this->createReportContext();

        $fixture = $this->createMonitoredMaterial();

        $this->getJson($this->reportUrl($fixture['store_id']))
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'material_id',
                        'material_name',
                        'category_id',
                        'is_instrument',
                        'unit_name',
                        'weight_unit_name',
                        'qty',
                        'fact_qty',
                        'uses_left',
                        'available_qty',
                        'available_fact_qty',
                        'available_uses_left',
                        'min_qty',
                        'min_fact_qty',
                        'min_uses_left',
                        'analysis_days',
                        'lead_time_days',
                        'safety_days',
                        'period_consumption',
                        'period_losses',
                        'avg_daily_consumption',
                        'avg_daily_losses',
                        'forecast_stock',
                        'reorder_point',
                        'days_remaining',
                        'estimated_stockout_date',
                        'recommended_order_date',
                        'status',
                    ],
                ],
                'summary' => [
                    'total',
                    'out_of_stock',
                    'critical',
                    'reorder',
                    'insufficient_data',
                    'sufficient',
                ],
                'pagination' => [
                    'current_page',
                    'per_page',
                    'total',
                    'last_page',
                ],
            ])
            ->assertJsonCount(1, 'data')
            ->assertJsonPath(
                'data.0.material_id',
                $fixture['material_id']
            )
            ->assertJsonPath('data.0.status', 'critical')
            ->assertJsonPath('summary.total', 1)
            ->assertJsonPath('summary.critical', 1);
    }

    public function test_report_returns_automatically_monitored_material(): void
    {
        $this->createReportContext();

        $payload = $this->createPostedInvoice();

        $storeId = (int) $payload['store_id'];
        $materialId = (int) $payload['rows'][0]['product_id'];

        $this->getJson($this->reportUrl($storeId))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.material_id', $materialId)
            ->assertJsonPath('data.0.status', 'insufficient_data')
            ->assertJsonPath('data.0.analysis_days', 30)
            ->assertJsonPath('data.0.lead_time_days', 7)
            ->assertJsonPath('data.0.safety_days', 3)
            ->assertJsonPath('data.0.min_qty', null)
            ->assertJsonPath('data.0.min_fact_qty', null)
            ->assertJsonPath('data.0.min_uses_left', null)
            ->assertJsonPath('summary.total', 1)
            ->assertJsonPath('summary.out_of_stock', 0)
            ->assertJsonPath('summary.critical', 0)
            ->assertJsonPath('summary.reorder', 0)
            ->assertJsonPath('summary.insufficient_data', 1)
            ->assertJsonPath('summary.sufficient', 0)
            ->assertJsonPath('pagination.current_page', 1)
            ->assertJsonPath('pagination.per_page', 25)
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('pagination.last_page', 1);

        $this->assertFalse(
            DB::table($this->clinicTable('store_material_settings'))
                ->where('store_id', $storeId)
                ->where('material_id', $materialId)
                ->exists()
        );
    }

    public function test_disabled_monitoring_is_excluded(): void
    {
        $this->createReportContext();

        $fixture = $this->createMonitoredMaterial();

        DB::table($this->clinicTable('store_material_settings'))
            ->where('store_id', $fixture['store_id'])
            ->where('material_id', $fixture['material_id'])
            ->update([
                'is_monitored' => false,
            ]);

        $this->getJson($this->reportUrl($fixture['store_id']))
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('summary.total', 0)
            ->assertJsonPath('pagination.total', 0);
    }

    public function test_report_pagination_and_priority_sorting(): void
    {
        $this->createReportContext();

        $fixture = $this->createMonitoredMaterial();

        $storeId = $fixture['store_id'];
        $criticalMaterialId = $fixture['material_id'];

        $secondPayload = $this->createInvoicePayload();

        $outOfStockMaterialId =
            (int) $secondPayload['rows'][0]['product_id'];

        // Проводим поступление второго материала
        // на тот же склад.
        $secondPayload['store_id'] = $storeId;
        $secondPayload['status'] = 'posted';

        $invoice = $this->saveInvoice($secondPayload);

        $this->assertSame('posted', $invoice->status);

        // Исключаем просроченные партии
        // из доступного остатка.
        $updated = DB::table($this->clinicTable('store_batches'))
            ->where('store_id', $storeId)
            ->where('material_id', $outOfStockMaterialId)
            ->update([
                'expiry_date' => DB::raw('CURRENT_DATE - 1'),
            ]);

        $this->assertGreaterThan(0, $updated);

        // Первая страница: out_of_stock.
        $this->getJson($this->reportUrl($storeId, [
            'page' => 1,
            'per_page' => 1,
        ]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath(
                'data.0.material_id',
                $outOfStockMaterialId
            )
            ->assertJsonPath('data.0.status', 'out_of_stock')
            ->assertJsonPath('summary.total', 2)
            ->assertJsonPath('summary.out_of_stock', 1)
            ->assertJsonPath('summary.critical', 1)
            ->assertJsonPath('pagination.current_page', 1)
            ->assertJsonPath('pagination.per_page', 1)
            ->assertJsonPath('pagination.total', 2)
            ->assertJsonPath('pagination.last_page', 2);

        // Вторая страница: critical.
        $this->getJson($this->reportUrl($storeId, [
            'page' => 2,
            'per_page' => 1,
        ]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath(
                'data.0.material_id',
                $criticalMaterialId
            )
            ->assertJsonPath('data.0.status', 'critical')
            ->assertJsonPath('summary.total', 2)
            ->assertJsonPath('pagination.current_page', 2)
            ->assertJsonPath('pagination.total', 2)
            ->assertJsonPath('pagination.last_page', 2);

        // Страница за пределами результата.
        $this->getJson($this->reportUrl($storeId, [
            'page' => 3,
            'per_page' => 1,
        ]))
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('summary.total', 2)
            ->assertJsonPath('pagination.current_page', 3)
            ->assertJsonPath('pagination.total', 2)
            ->assertJsonPath('pagination.last_page', 2);
    }

    public function test_report_does_not_include_other_store_materials(): void
    {
        $this->createReportContext();

        $first = $this->createMonitoredMaterial();
        $second = $this->createMonitoredMaterial();

        $this->assertNotSame(
            $first['store_id'],
            $second['store_id']
        );

        $this->getJson($this->reportUrl($first['store_id']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath(
                'data.0.material_id',
                $first['material_id']
            )
            ->assertJsonPath('summary.total', 1);

        $this->getJson($this->reportUrl($second['store_id']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath(
                'data.0.material_id',
                $second['material_id']
            )
            ->assertJsonPath('summary.total', 1);
    }

    private function inventorySnapshot(): array
    {
        return [
            'stock' => $this->stockSnapshot(),

            'settings' => DB::table(
                $this->clinicTable('store_material_settings')
            )
                ->orderBy('id')
                ->get()
                ->toArray(),

            'material_financials' => DB::table(
                $this->clinicTable('act_material_financials')
            )
                ->orderBy('id')
                ->get()
                ->toArray(),

            'service_financials' => DB::table(
                $this->clinicTable('act_service_financials')
            )
                ->orderBy('id')
                ->get()
                ->toArray(),
        ];
    }

    public function test_report_does_not_modify_inventory_or_financial_data(): void
    {
        $this->createReportContext();

        $fixture = $this->createMonitoredMaterial();

        $before = $this->inventorySnapshot();

        $this->getJson($this->reportUrl($fixture['store_id']))
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $after = $this->inventorySnapshot();

        $this->assertEquals($before, $after);
    }

    public function test_report_returns_empty_result_without_receipt_history(): void
    {
        $this->createReportContext();

        $payload = $this->createInvoicePayload();

        $this->getJson($this->reportUrl(
            (int) $payload['store_id']
        ))
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('summary.total', 0)
            ->assertJsonPath('summary.out_of_stock', 0)
            ->assertJsonPath('summary.critical', 0)
            ->assertJsonPath('summary.reorder', 0)
            ->assertJsonPath('summary.insufficient_data', 0)
            ->assertJsonPath('summary.sufficient', 0)
            ->assertJsonPath('pagination.current_page', 1)
            ->assertJsonPath('pagination.per_page', 25)
            ->assertJsonPath('pagination.total', 0)
            ->assertJsonPath('pagination.last_page', 1);
    }
}
