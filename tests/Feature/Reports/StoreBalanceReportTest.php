<?php

namespace Tests\Feature\Reports;

use Tests\Support\StoreReportTestCase;

class StoreBalanceReportTest extends StoreReportTestCase
{
    public function test_posted_invoice_is_reflected_in_report(): void
    {
        $this->createReportContext();

        $payload = $this->createPostedInvoice();

        $report = $this->generateBalanceReport(
            $payload['store_id']
        );

        $this->assertCount(1, $report['data']);

        $row = $report['data'][0];

        $this->assertEquals(
            $payload['rows'][0]['product_id'],
            $row['material_id']
        );

        $this->assertEquals(
            $payload['store_id'],
            $row['store_id']
        );

        $this->assertEquals(2, $row['qty']);
        $this->assertEquals(20, $row['fact_qty']);
        $this->assertEquals(200, $row['cost_left']);
        $this->assertEquals(1, $row['batches_count']);
        $this->assertFalse($row['is_instrument']);

        $this->assertEquals(
            1,
            $report['summary']['materials_count']
        );

        $this->assertEquals(
            200,
            $report['summary']['cost_total']
        );

        $this->assertEquals(
            1,
            $report['summary']['batches_count']
        );

        $this->assertEquals(
            0,
            $report['summary']['instruments_count']
        );

        $this->assertEquals(
            1,
            $report['pagination']['total']
        );
    }

    public function test_pagination_preserves_report_summary(): void
    {
        $this->createReportContext();

        $first = $this->createPostedInvoice();

        $storeId = $first['store_id'];

        $this->createPostedInvoice($storeId);
        $this->createPostedInvoice($storeId);

        $pageOne = $this->generateBalanceReport($storeId, [
            'page' => 1,
            'per_page' => 2,
        ]);

        $pageTwo = $this->generateBalanceReport($storeId, [
            'page' => 2,
            'per_page' => 2,
        ]);

        $this->assertCount(2, $pageOne['data']);
        $this->assertCount(1, $pageTwo['data']);

        foreach ([$pageOne, $pageTwo] as $report) {
            $this->assertEquals(
                3,
                $report['summary']['materials_count']
            );

            $this->assertEquals(
                600,
                $report['summary']['cost_total']
            );

            $this->assertEquals(
                3,
                $report['summary']['batches_count']
            );

            $this->assertEquals(
                3,
                $report['pagination']['total']
            );

            $this->assertEquals(
                2,
                $report['pagination']['last_page']
            );

            $this->assertEquals(
                2,
                $report['pagination']['per_page']
            );
        }

        $this->assertEquals(
            1,
            $pageOne['pagination']['current_page']
        );

        $this->assertEquals(
            2,
            $pageTwo['pagination']['current_page']
        );

        $firstPageIds = array_column(
            $pageOne['data'],
            'material_id'
        );

        $secondPageIds = array_column(
            $pageTwo['data'],
            'material_id'
        );

        $this->assertEmpty(
            array_intersect($firstPageIds, $secondPageIds),
            'Materials are duplicated across pages.'
        );

        $this->assertSame(
            $pageOne['summary'],
            $pageTwo['summary']
        );
    }

    public function test_report_filters_materials_by_search(): void
    {
        $this->createReportContext();

        $first = $this->createPostedInvoice();

        $storeId = $first['store_id'];

        $this->createPostedInvoice($storeId);
        $this->createPostedInvoice($storeId);

        $materialId = $first['rows'][0]['product_id'];

        \Illuminate\Support\Facades\DB::table(
            $this->clinicTable('materials')
        )
            ->where('id', $materialId)
            ->update([
                'name' => 'Essentia Universal',
            ]);

        $report = $this->generateBalanceReport($storeId, [
            'search' => '  eSsEnTiA  ',
        ]);

        $this->assertCount(1, $report['data']);

        $row = $report['data'][0];

        $this->assertEquals(
            $materialId,
            $row['material_id']
        );

        $this->assertSame(
            'Essentia Universal',
            $row['material_name']
        );

        $this->assertEquals(200, $row['cost_left']);

        $this->assertEquals(
            1,
            $report['summary']['materials_count']
        );

        $this->assertEquals(
            200,
            $report['summary']['cost_total']
        );

        $this->assertEquals(
            1,
            $report['summary']['batches_count']
        );

        $this->assertEquals(
            1,
            $report['pagination']['total']
        );

        $emptyReport = $this->generateBalanceReport($storeId, [
            'search' => 'Nonexistent Material XYZ',
        ]);

        $this->assertSame([], $emptyReport['data']);

        $this->assertEquals(
            0,
            $emptyReport['summary']['materials_count']
        );

        $this->assertEquals(
            0,
            $emptyReport['summary']['cost_total']
        );

        $this->assertEquals(
            0,
            $emptyReport['summary']['batches_count']
        );

        $this->assertEquals(
            0,
            $emptyReport['pagination']['total']
        );

        $this->assertEquals(
            1,
            $emptyReport['pagination']['last_page']
        );
    }

    public function test_report_filters_materials_by_category(): void
    {
        $this->createReportContext();

        $first = $this->createPostedInvoice();

        $storeId = $first['store_id'];

        $second = $this->createPostedInvoice($storeId);
        $third = $this->createPostedInvoice($storeId);

        $categoryId = \Illuminate\Support\Facades\DB::table(
            $this->clinicTable('material_categories')
        )->insertGetId([
            'name' => 'Test Report Category',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $materialIds = [
            $first['rows'][0]['product_id'],
            $second['rows'][0]['product_id'],
        ];

        \Illuminate\Support\Facades\DB::table(
            $this->clinicTable('materials')
        )
            ->whereIn('id', $materialIds)
            ->update([
                'category_id' => $categoryId,
            ]);

        $report = $this->generateBalanceReport($storeId, [
            'category_id' => $categoryId,
        ]);

        $this->assertCount(2, $report['data']);

        $this->assertEqualsCanonicalizing(
            $materialIds,
            array_column($report['data'], 'material_id')
        );

        foreach ($report['data'] as $row) {
            $this->assertEquals(
                $categoryId,
                $row['category_id']
            );

            $this->assertSame(
                'Test Report Category',
                $row['category_name']
            );

            $this->assertEquals(200, $row['cost_left']);
        }

        $this->assertNotContains(
            $third['rows'][0]['product_id'],
            array_column($report['data'], 'material_id')
        );

        $this->assertEquals(
            2,
            $report['summary']['materials_count']
        );

        $this->assertEquals(
            400,
            $report['summary']['cost_total']
        );

        $this->assertEquals(
            2,
            $report['summary']['batches_count']
        );

        $this->assertEquals(
            2,
            $report['pagination']['total']
        );

        $this->assertEquals(
            1,
            $report['pagination']['last_page']
        );
    }


    public function test_report_filters_instruments_and_consumables(): void
    {
        $this->createReportContext();

        // Приход обычного расходного материала.
        $consumable = $this->createPostedInvoice();

        $storeId = $consumable['store_id'];
        $consumableId = $consumable['rows'][0]['product_id'];

        // Подготавливаем приход инструментов на тот же склад.
        $instrument = $this->createInvoicePayload();

        $instrument['store_id'] = $storeId;

        $instrumentId = $instrument['rows'][0]['product_id'];

        \Illuminate\Support\Facades\DB::table(
            $this->clinicTable('materials')
        )
            ->where('id', $instrumentId)
            ->update([
                'is_instrument' => true,
                'expected_uses' => 20,
                'weight' => 3,
            ]);

        $instrument['rows'][0] = array_replace(
            $instrument['rows'][0],
            [
                'quantity' => 1,
                'fact_qty' => 3,
                'pack_qty' => 3,
                'price' => 100,
            ]
        );

        $instrument['status'] = 'posted';

        $invoice = $this->saveInvoice($instrument);

        $this->assertSame('posted', $invoice->status);

        // 1. Вся номенклатура.
        $allReport = $this->generateBalanceReport($storeId, [
            'is_instrument' => null,
        ]);

        $this->assertCount(2, $allReport['data']);

        $this->assertEqualsCanonicalizing(
            [$consumableId, $instrumentId],
            array_column($allReport['data'], 'material_id')
        );

        $this->assertEquals(
            2,
            $allReport['summary']['materials_count']
        );

        $this->assertEquals(
            300,
            $allReport['summary']['cost_total']
        );

        $this->assertEquals(
            4,
            $allReport['summary']['batches_count']
        );

        $this->assertEquals(
            1,
            $allReport['summary']['instruments_count']
        );

        $this->assertEquals(
            2,
            $allReport['pagination']['total']
        );

        // 2. Только инструменты.
        $instrumentReport = $this->generateBalanceReport($storeId, [
            'is_instrument' => true,
        ]);

        $this->assertCount(1, $instrumentReport['data']);

        $row = $instrumentReport['data'][0];

        $this->assertEquals($instrumentId, $row['material_id']);
        $this->assertTrue($row['is_instrument']);

        $this->assertEquals(1, $row['qty']);
        $this->assertEquals(3, $row['fact_qty']);
        $this->assertEquals(60, $row['uses_left']);
        $this->assertEquals(100, $row['cost_left']);
        $this->assertEquals(3, $row['batches_count']);

        $this->assertEquals(
            1,
            $instrumentReport['summary']['materials_count']
        );

        $this->assertEquals(
            100,
            $instrumentReport['summary']['cost_total']
        );

        $this->assertEquals(
            3,
            $instrumentReport['summary']['batches_count']
        );

        $this->assertEquals(
            1,
            $instrumentReport['summary']['instruments_count']
        );

        $this->assertEquals(
            1,
            $instrumentReport['pagination']['total']
        );

        // 3. Только расходные материалы.
        $consumableReport = $this->generateBalanceReport($storeId, [
            'is_instrument' => false,
        ]);

        $this->assertCount(1, $consumableReport['data']);

        $row = $consumableReport['data'][0];

        $this->assertEquals($consumableId, $row['material_id']);
        $this->assertFalse($row['is_instrument']);

        $this->assertEquals(2, $row['qty']);
        $this->assertEquals(20, $row['fact_qty']);
        $this->assertEquals(0, $row['uses_left']);
        $this->assertEquals(200, $row['cost_left']);
        $this->assertEquals(1, $row['batches_count']);

        $this->assertEquals(
            1,
            $consumableReport['summary']['materials_count']
        );

        $this->assertEquals(
            200,
            $consumableReport['summary']['cost_total']
        );

        $this->assertEquals(
            1,
            $consumableReport['summary']['batches_count']
        );

        $this->assertEquals(
            0,
            $consumableReport['summary']['instruments_count']
        );

        $this->assertEquals(
            1,
            $consumableReport['pagination']['total']
        );
    }


    public function test_report_can_hide_and_show_zero_balances(): void
    {
        $this->createReportContext();

        $posted = $this->createPostedInvoice();

        $storeId = $posted['store_id'];
        $activeMaterialId = $posted['rows'][0]['product_id'];

        // Создаём материал с нулевым остатком.
        $empty = $this->createInvoicePayload();

        $emptyMaterialId = $empty['rows'][0]['product_id'];

        \Illuminate\Support\Facades\DB::table(
            $this->clinicTable('store_balances')
        )->insert([
            'store_id' => $storeId,
            'material_id' => $emptyMaterialId,
            'qty' => 0,
            'fact_qty' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 1. Скрываем нулевые остатки.
        $hiddenReport = $this->generateBalanceReport($storeId, [
            'hide_zero' => true,
        ]);

        $this->assertCount(1, $hiddenReport['data']);

        $this->assertEquals(
            $activeMaterialId,
            $hiddenReport['data'][0]['material_id']
        );

        $this->assertEquals(
            1,
            $hiddenReport['summary']['materials_count']
        );

        $this->assertEquals(
            0,
            $hiddenReport['summary']['zero_balance_count']
        );

        $this->assertEquals(
            200,
            $hiddenReport['summary']['cost_total']
        );

        $this->assertEquals(
            1,
            $hiddenReport['pagination']['total']
        );

        // 2. Показываем нулевые остатки.
        $visibleReport = $this->generateBalanceReport($storeId, [
            'hide_zero' => false,
        ]);

        $this->assertCount(2, $visibleReport['data']);

        $this->assertEqualsCanonicalizing(
            [$activeMaterialId, $emptyMaterialId],
            array_column($visibleReport['data'], 'material_id')
        );

        $zeroRow = collect($visibleReport['data'])
            ->firstWhere('material_id', $emptyMaterialId);

        $this->assertNotNull($zeroRow);

        $this->assertEquals(0, $zeroRow['qty']);
        $this->assertEquals(0, $zeroRow['fact_qty']);
        $this->assertEquals(0, $zeroRow['uses_left']);
        $this->assertEquals(0, $zeroRow['cost_left']);
        $this->assertEquals(0, $zeroRow['batches_count']);

        $this->assertEquals(
            2,
            $visibleReport['summary']['materials_count']
        );

        $this->assertEquals(
            1,
            $visibleReport['summary']['zero_balance_count']
        );

        $this->assertEquals(
            200,
            $visibleReport['summary']['cost_total']
        );

        $this->assertEquals(
            1,
            $visibleReport['summary']['batches_count']
        );

        $this->assertEquals(
            2,
            $visibleReport['pagination']['total']
        );
    }

    public function test_report_handles_page_beyond_last_page(): void
    {
        $this->createReportContext();

        $payload = $this->createPostedInvoice();

        $report = $this->generateBalanceReport(
            $payload['store_id'],
            [
                'page' => 999,
                'per_page' => 25,
            ]
        );

        $this->assertSame([], $report['data']);

        $this->assertEquals(
            1,
            $report['summary']['materials_count']
        );

        $this->assertEquals(
            200,
            $report['summary']['cost_total']
        );

        $this->assertEquals(
            1,
            $report['summary']['batches_count']
        );

        $this->assertEquals(
            999,
            $report['pagination']['current_page']
        );

        $this->assertEquals(
            25,
            $report['pagination']['per_page']
        );

        $this->assertEquals(
            1,
            $report['pagination']['total']
        );

        $this->assertEquals(
            1,
            $report['pagination']['last_page']
        );
    }

    public function test_draft_invoice_does_not_affect_report(): void
    {
        $this->createReportContext();

        $payload = $this->createInvoicePayload();

        $invoice = $this->saveInvoice($payload);

        $this->assertSame('draft', $invoice->status);

        $report = $this->generateBalanceReport(
            $payload['store_id']
        );

        $this->assertSame([], $report['data']);

        $this->assertEquals(
            0,
            $report['summary']['materials_count']
        );

        $this->assertEquals(
            0,
            $report['summary']['cost_total']
        );

        $this->assertEquals(
            0,
            $report['summary']['batches_count']
        );

        $this->assertEquals(
            0,
            $report['pagination']['total']
        );

        $this->assertEquals(
            1,
            $report['pagination']['last_page']
        );
    }

    public function test_generating_report_does_not_change_stock(): void
    {
        $this->createReportContext();

        $payload = $this->createPostedInvoice();

        $before = $this->stockSnapshot();

        $this->generateBalanceReport(
            $payload['store_id']
        );

        $this->assertSame(
            $before,
            $this->stockSnapshot(),
            'Generating report changed warehouse data.'
        );
    }
}