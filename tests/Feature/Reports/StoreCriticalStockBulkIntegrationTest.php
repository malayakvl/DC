<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\StoreReportTestCase;

class StoreCriticalStockBulkIntegrationTest extends StoreReportTestCase
{
    private function fixture(): array
    {
        $this->createReportContext(['store-edit']);

        $payload = $this->createInvoicePayload();

        $storeId = (int) $payload['store_id'];

        $automaticId = (int) $payload['rows'][0]['product_id'];

        $template = DB::table(
            $this->clinicTable('materials')
        )
            ->where('id', $automaticId)
            ->sole();

        $materials = [
            'automatic' => $automaticId,
        ];

        foreach (['custom', 'excluded'] as $mode) {
            $instrument = $mode === 'excluded';

            $materialId = DB::table(
                $this->clinicTable('materials')
            )->insertGetId([
                'name' => "Bulk Report {$mode} " . Str::uuid(),
                'category_id' => $template->category_id,
                'producer_id' => $template->producer_id,
                'unit_id' => $template->unit_id,
                'weight' => $instrument ? 3 : 10,
                'weightunit_id' => $template->weightunit_id,
                'price' => 0,
                'retail_price' => 0,
                'price_per_unit' => 0,
                'percent' => 0,
                'is_instrument' => $instrument,
                'expected_uses' => $instrument ? 20 : null,
                'is_kit' => false,
            ]);

            $materials[$mode] = (int) $materialId;

            $row = $payload['rows'][0];

            $row['product_id'] = $materialId;

            if ($instrument) {
                $row['quantity'] = 1;
                $row['fact_qty'] = 3;
                $row['pack_qty'] = 3;
                $row['price'] = 100;
            }

            $payload['rows'][] = $row;
        }

        $payload['status'] = 'posted';

        $invoice = $this->saveInvoice($payload);

        $this->assertSame('posted', $invoice->status);

        foreach ($materials as $materialId) {
            $this->assertTrue(
                DB::table(
                    $this->clinicTable('store_movements')
                )
                    ->where('store_id', $storeId)
                    ->where('material_id', $materialId)
                    ->where('direction', 1)
                    ->exists()
            );
        }

        $this->postJson(
            route('store.material-settings.save'),
            [
                'store_id' => $storeId,
                'material_id' => $materials['custom'],
                'min_qty' => '1.0000',
                'min_fact_qty' => '25.0000',
                'min_uses_left' => null,
                'is_monitored' => true,
                'analysis_days' => 60,
                'lead_time_days' => 14,
                'safety_days' => 5,
            ]
        )->assertOk();

        $this->postJson(
            route('store.material-settings.save'),
            [
                'store_id' => $storeId,
                'material_id' => $materials['excluded'],
                'min_qty' => null,
                'min_fact_qty' => null,
                'min_uses_left' => '65.0000',
                'is_monitored' => false,
                'analysis_days' => 90,
                'lead_time_days' => 21,
                'safety_days' => 10,
            ]
        )->assertOk();

        return [
            'store_id' => $storeId,
            'automatic_id' => $materials['automatic'],
            'custom_id' => $materials['custom'],
            'excluded_id' => $materials['excluded'],
            'material_ids' => array_values($materials),
        ];
    }

    private function report(int $storeId): array
    {
        $rows = DB::select(
            'SELECT *
             FROM core.get_critical_stock_report(
                 ?::text,
                 ?::bigint
             )
             ORDER BY material_id',
            [
                $this->clinicSchema(),
                $storeId,
            ]
        );

        $result = [];

        foreach ($rows as $row) {
            $materialId = (int) $row->material_id;

            $this->assertArrayNotHasKey(
                $materialId,
                $result,
                'Duplicate material in critical stock report.'
            );

            $result[$materialId] = (array) $row;
        }

        return $result;
    }

    private function settingsQuery(
        int $storeId,
        int $materialId
    ) {
        return DB::table(
            $this->clinicTable('store_material_settings')
        )
            ->where('store_id', $storeId)
            ->where('material_id', $materialId);
    }

    private function inventorySnapshot(): array
    {
        $snapshot = $this->stockSnapshot();

        foreach ([
                     'act_material_financials',
                     'act_service_financials',
                     'invoices',
                     'invoice_items',
                     'acts',
                 ] as $table) {
            $snapshot[$table] = DB::table(
                $this->clinicTable($table)
            )
                ->orderBy('id')
                ->get()
                ->map(fn ($row) => (array) $row)
                ->all();
        }

        return $snapshot;
    }

    private function assertDecimal(
        string $expected,
        mixed $actual
    ): void {
        $this->assertNotNull($actual);

        $this->assertSame(
            0,
            bccomp($expected, (string) $actual, 4)
        );
    }

    private function bulk(
        int $storeId,
        array $materialIds,
        bool $isMonitored,
        int $created,
        int $updated,
        int $unchanged
    ): void {
        $this->postJson(
            route('store.material-settings.bulk'),
            [
                'store_id' => $storeId,
                'material_ids' => $materialIds,
                'is_monitored' => $isMonitored,
            ]
        )
            ->assertOk()
            ->assertJsonPath(
                'data.requested',
                count($materialIds)
            )
            ->assertJsonPath('data.created', $created)
            ->assertJsonPath('data.updated', $updated)
            ->assertJsonPath('data.unchanged', $unchanged);
    }

    public function test_bulk_monitoring_changes_critical_stock_report(): void
    {
        $fixture = $this->fixture();

        $storeId = $fixture['store_id'];

        $automaticId = $fixture['automatic_id'];
        $customId = $fixture['custom_id'];
        $excludedId = $fixture['excluded_id'];

        $automaticQuery = $this->settingsQuery(
            $storeId,
            $automaticId
        );

        $customQuery = $this->settingsQuery(
            $storeId,
            $customId
        );

        $excludedQuery = $this->settingsQuery(
            $storeId,
            $excludedId
        );

        $this->assertSame(
            0,
            (clone $automaticQuery)->count()
        );

        $customBefore = (array) (clone $customQuery)->sole();

        $excludedBefore = (array) (clone $excludedQuery)->sole();

        $beforeInventory = $this->inventorySnapshot();

        // 1. Початковий SQL-звіт.
        $before = $this->report($storeId);

        $this->assertCount(2, $before);

        $this->assertArrayHasKey($automaticId, $before);
        $this->assertArrayHasKey($customId, $before);
        $this->assertArrayNotHasKey($excludedId, $before);

        $automatic = $before[$automaticId];
        $custom = $before[$customId];

        $this->assertDecimal(
            '20',
            $automatic['forecast_stock']
        );

        $this->assertNull($automatic['min_qty']);
        $this->assertNull($automatic['min_fact_qty']);
        $this->assertNull($automatic['min_uses_left']);

        $this->assertEquals(30, $automatic['analysis_days']);
        $this->assertEquals(7, $automatic['lead_time_days']);
        $this->assertEquals(3, $automatic['safety_days']);

        $this->assertSame(
            'insufficient_data',
            $automatic['status']
        );

        $this->assertDecimal(
            '20',
            $custom['forecast_stock']
        );

        $this->assertDecimal(
            '25',
            $custom['min_fact_qty']
        );

        $this->assertEquals(60, $custom['analysis_days']);
        $this->assertEquals(14, $custom['lead_time_days']);
        $this->assertEquals(5, $custom['safety_days']);

        $this->assertSame(
            'critical',
            $custom['status']
        );

        // 2. Масове виключення всіх матеріалів.
        $this->bulk(
            $storeId,
            $fixture['material_ids'],
            false,
            1,
            1,
            1
        );

        // Усі матеріали зникають із SQL-звіту.
        $this->assertSame(
            [],
            $this->report($storeId)
        );

        $this->assertSame(
            $excludedBefore,
            (array) (clone $excludedQuery)->sole()
        );

        $this->assertSame(
            $beforeInventory,
            $this->inventorySnapshot()
        );

        // 3. Повторне виключення нічого не змінює.
        $this->bulk(
            $storeId,
            $fixture['material_ids'],
            false,
            0,
            0,
            3
        );

        $this->assertSame(
            [],
            $this->report($storeId)
        );

        // 4. Відновлюємо моніторинг усіх матеріалів.
        $this->bulk(
            $storeId,
            $fixture['material_ids'],
            true,
            0,
            3,
            0
        );

        $restored = $this->report($storeId);

        $this->assertCount(3, $restored);

        // Усі SQL-показники раніше активних
        // матеріалів повністю відновлені.
        $this->assertSame(
            $automatic,
            $restored[$automaticId]
        );

        $this->assertSame(
            $custom,
            $restored[$customId]
        );

        // Раніше виключений інструмент
        // повертається з власними параметрами.
        // Раніше виключений інструмент
// повертається з власними параметрами.

// Раніше виключений інструмент
// повертається з власними параметрами.
        $instrument = $restored[$excludedId];

        $this->assertTrue(
            (bool) $instrument['is_instrument']
        );

// Одна упаковка містить три інструменти.
// Ресурс кожного інструмента — 20 використань.
        $this->assertDecimal('1', $instrument['qty']);
        $this->assertDecimal('3', $instrument['fact_qty']);

        $this->assertDecimal(
            '60',
            $instrument['uses_left']
        );

        $this->assertDecimal(
            '60',
            $instrument['available_uses_left']
        );

        $this->assertDecimal(
            '60',
            $instrument['forecast_stock']
        );

        $this->assertDecimal(
            '65',
            $instrument['min_uses_left']
        );

        $this->assertEquals(90, $instrument['analysis_days']);
        $this->assertEquals(21, $instrument['lead_time_days']);
        $this->assertEquals(10, $instrument['safety_days']);

        $this->assertSame(
            'critical',
            $instrument['status']
        );


        // 5. Індивідуальні налаштування збережені.
        foreach ([
                     [$customQuery, $customBefore],
                     [$excludedQuery, $excludedBefore],
                 ] as [$query, $original]) {
            $current = (array) (clone $query)->sole();

            $original['is_monitored'] = true;
            $original['updated_at'] = $current['updated_at'];

            $this->assertSame($original, $current);
        }

        // Автоматичний матеріал після відновлення
        // має явні налаштування зі стандартними значеннями.
        $automaticSetting = (clone $automaticQuery)->sole();

        $this->assertTrue(
            (bool) $automaticSetting->is_monitored
        );

        $this->assertNull($automaticSetting->min_qty);
        $this->assertNull($automaticSetting->min_fact_qty);
        $this->assertNull($automaticSetting->min_uses_left);

        $this->assertEquals(30, $automaticSetting->analysis_days);
        $this->assertEquals(7, $automaticSetting->lead_time_days);
        $this->assertEquals(3, $automaticSetting->safety_days);

        // 6. Повторне відновлення є ідемпотентним.
        $this->bulk(
            $storeId,
            $fixture['material_ids'],
            true,
            0,
            0,
            3
        );

        $this->assertSame(
            $restored,
            $this->report($storeId)
        );

        // 7. Скидання до автоматичного моніторингу.
        $this->deleteJson(
            route('store.material-settings.destroy', [
                'storeId' => $storeId,
                'materialId' => $automaticId,
            ])
        )->assertOk();

        $this->assertSame(
            0,
            (clone $automaticQuery)->count()
        );

        // Режим змінився, але SQL-показники — ні.
        $this->assertSame(
            $restored,
            $this->report($storeId)
        );

        // Жодних змін складського або фінансового обліку.
        $this->assertSame(
            $beforeInventory,
            $this->inventorySnapshot()
        );
    }
}
