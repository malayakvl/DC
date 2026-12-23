<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\StoreReportTestCase;

class StoreMaterialSettingValidationTest extends StoreReportTestCase
{
    private function fixture(bool $instrument = false): array
    {
        $this->createReportContext(['store-edit']);

        $invoice = $this->createInvoicePayload();

        $materialId = (int) $invoice['rows'][0]['product_id'];

        if ($instrument) {
            DB::table($this->clinicTable('materials'))
                ->where('id', $materialId)
                ->update([
                    'is_instrument' => true,
                    'expected_uses' => 20,
                    'weight' => 3,
                ]);

            $invoice['rows'][0] = array_replace(
                $invoice['rows'][0],
                [
                    'quantity' => 1,
                    'fact_qty' => 3,
                    'pack_qty' => 3,
                    'price' => 100,
                ]
            );
        }

        $invoice['status'] = 'posted';

        $this->assertSame(
            'posted',
            $this->saveInvoice($invoice)->status
        );

        return [
            'store_id' => (int) $invoice['store_id'],
            'material_id' => $materialId,
            'min_qty' => '1.0000',
            'min_fact_qty' => '5.5000',
            'min_uses_left' => $instrument ? '10.0000' : null,
            'is_monitored' => true,
            'analysis_days' => 30,
            'lead_time_days' => 7,
            'safety_days' => 3,
        ];
    }

    private function settingsQuery(array $data)
    {
        return DB::table(
            $this->clinicTable('store_material_settings')
        )
            ->where('store_id', $data['store_id'])
            ->where('material_id', $data['material_id']);
    }

    private function snapshot(): array
    {
        return [
            'settings' => DB::table(
                $this->clinicTable('store_material_settings')
            )
                ->orderBy('id')
                ->get()
                ->toArray(),

            'stock' => $this->stockSnapshot(),

            'act_material_financials' => DB::table(
                $this->clinicTable('act_material_financials')
            )
                ->orderBy('id')
                ->get()
                ->toArray(),

            'act_service_financials' => DB::table(
                $this->clinicTable('act_service_financials')
            )
                ->orderBy('id')
                ->get()
                ->toArray(),
        ];
    }

    private function saveSettings(array $data): void
    {
        $this->postJson(
            route('store.material-settings.save'),
            $data
        )->assertOk();
    }

    private function assertRejected(
        array $data,
        string $field
    ): void {
        $before = $this->snapshot();

        $this->postJson(
            route('store.material-settings.save'),
            $data
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field]);

        $this->assertEquals(
            $before,
            $this->snapshot(),
            'Rejected request changed database state.'
        );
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

    public static function invalidValues(): array
    {
        return [
            // Идентификаторы
            'zero store' => ['store_id', 0],
            'negative store' => ['store_id', -1],
            'fractional store' => ['store_id', 1.5],
            'text store' => ['store_id', 'abc'],

            'zero material' => ['material_id', 0],
            'negative material' => ['material_id', -1],
            'fractional material' => ['material_id', 1.5],
            'text material' => ['material_id', 'abc'],

            // Физическое количество
            'negative min qty' => ['min_qty', '-0.0001'],
            'excess min qty' => ['min_qty', '100000000'],
            'min qty precision' => ['min_qty', '1.00001'],
            'text min qty' => ['min_qty', 'abc'],
            'array min qty' => ['min_qty', [1, 2]],

            // Фактическое количество
            'negative min fact qty' => ['min_fact_qty', '-0.0001'],
            'excess min fact qty' => ['min_fact_qty', '100000000'],
            'min fact qty precision' => ['min_fact_qty', '1.00001'],
            'text min fact qty' => ['min_fact_qty', 'abc'],
            'array min fact qty' => ['min_fact_qty', [1, 2]],

            // Ресурс инструмента
            'negative min uses' => ['min_uses_left', '-0.0001'],
            'excess min uses' => ['min_uses_left', '100000000'],
            'min uses precision' => ['min_uses_left', '1.00001'],
            'text min uses' => ['min_uses_left', 'abc'],
            'array min uses' => ['min_uses_left', [1, 2]],

            // Период анализа
            'zero analysis' => ['analysis_days', 0],
            'negative analysis' => ['analysis_days', -1],
            'excess analysis' => ['analysis_days', 366],
            'fractional analysis' => ['analysis_days', 1.5],
            'text analysis' => ['analysis_days', 'abc'],
            'null analysis' => ['analysis_days', null],

            // Срок поставки
            'negative lead' => ['lead_time_days', -1],
            'excess lead' => ['lead_time_days', 366],
            'fractional lead' => ['lead_time_days', 1.5],
            'text lead' => ['lead_time_days', 'abc'],
            'null lead' => ['lead_time_days', null],

            // Страховой период
            'negative safety' => ['safety_days', -1],
            'excess safety' => ['safety_days', 366],
            'fractional safety' => ['safety_days', 1.5],
            'text safety' => ['safety_days', 'abc'],
            'null safety' => ['safety_days', null],

            // Мониторинг
            'invalid monitored integer' => ['is_monitored', 2],
            'invalid monitored text' => ['is_monitored', 'yes'],
            'invalid monitored array' => ['is_monitored', [true]],
            'null monitored' => ['is_monitored', null],

            // Подмена контекста
            'injected clinic' => ['clinic_id', 2],
            'injected filial' => ['filial_id', 999999],
            'injected schema' => ['schema', 'clinic_2'],
            'injected settings id' => ['id', 999999],
        ];
    }

    #[DataProvider('invalidValues')]
    public function test_invalid_values_are_rejected(
        string $field,
        mixed $value
    ): void {
        $data = $this->fixture(true);

        $this->saveSettings($data);

        $this->assertRejected(
            array_replace($data, [
                $field => $value,
            ]),
            $field
        );
    }

    public static function requiredFields(): array
    {
        return [
            'store' => ['store_id'],
            'material' => ['material_id'],
            'min qty' => ['min_qty'],
            'min fact qty' => ['min_fact_qty'],
            'min uses' => ['min_uses_left'],
            'monitored' => ['is_monitored'],
            'analysis' => ['analysis_days'],
            'lead' => ['lead_time_days'],
            'safety' => ['safety_days'],
        ];
    }

    #[DataProvider('requiredFields')]
    public function test_missing_fields_are_rejected(
        string $field
    ): void {
        $data = $this->fixture();

        $this->saveSettings($data);

        unset($data[$field]);

        $this->assertRejected($data, $field);
    }

    public function test_nonexistent_material_is_rejected(): void
    {
        $data = $this->fixture();

        $this->saveSettings($data);

        $missingId = (int) DB::table(
                $this->clinicTable('materials')
            )->max('id') + 1;

        $this->assertRejected(
            array_replace($data, [
                'material_id' => $missingId,
            ]),
            'material_id'
        );
    }

    public function test_resource_threshold_is_rejected_for_material(): void
    {
        $data = $this->fixture();

        $this->saveSettings($data);

        foreach (['0', '0.0001', '10.0000'] as $value) {
            $this->assertRejected(
                array_replace($data, [
                    'min_uses_left' => $value,
                ]),
                'min_uses_left'
            );
        }
    }

    public function test_invalid_create_does_not_create_settings(): void
    {
        $data = $this->fixture();

        $this->assertSame(
            0,
            $this->settingsQuery($data)->count()
        );

        $this->assertRejected(
            array_replace($data, [
                'min_fact_qty' => '-1',
            ]),
            'min_fact_qty'
        );

        $this->assertSame(
            0,
            $this->settingsQuery($data)->count()
        );
    }

    public function test_all_nullable_thresholds_are_accepted(): void
    {
        $data = $this->fixture();

        $before = $this->stockSnapshot();

        $this->saveSettings(array_replace($data, [
            'min_qty' => null,
            'min_fact_qty' => null,
            'min_uses_left' => null,
        ]));

        $row = $this->settingsQuery($data)->sole();

        $this->assertNull($row->min_qty);
        $this->assertNull($row->min_fact_qty);
        $this->assertNull($row->min_uses_left);

        $this->assertTrue((bool) $row->is_monitored);

        $this->assertEquals(
            $before,
            $this->stockSnapshot()
        );
    }

    public function test_zero_thresholds_are_accepted(): void
    {
        $data = $this->fixture(true);

        $before = $this->stockSnapshot();

        $this->saveSettings(array_replace($data, [
            'min_qty' => '0.0000',
            'min_fact_qty' => '0.0000',
            'min_uses_left' => '0.0000',
        ]));

        $row = $this->settingsQuery($data)->sole();

        $this->assertDecimal('0', $row->min_qty);
        $this->assertDecimal('0', $row->min_fact_qty);
        $this->assertDecimal('0', $row->min_uses_left);

        $this->assertEquals(
            $before,
            $this->stockSnapshot()
        );
    }

    public function test_minimum_period_values_are_accepted(): void
    {
        $data = $this->fixture();

        $this->saveSettings(array_replace($data, [
            'analysis_days' => 1,
            'lead_time_days' => 0,
            'safety_days' => 0,
        ]));

        $row = $this->settingsQuery($data)->sole();

        $this->assertEquals(1, $row->analysis_days);
        $this->assertEquals(0, $row->lead_time_days);
        $this->assertEquals(0, $row->safety_days);
    }

    public function test_maximum_period_values_are_accepted(): void
    {
        $data = $this->fixture();

        $this->saveSettings(array_replace($data, [
            'analysis_days' => 365,
            'lead_time_days' => 365,
            'safety_days' => 365,
        ]));

        $row = $this->settingsQuery($data)->sole();

        $this->assertEquals(365, $row->analysis_days);
        $this->assertEquals(365, $row->lead_time_days);
        $this->assertEquals(365, $row->safety_days);
    }

    public function test_maximum_numeric_values_are_accepted(): void
    {
        $data = $this->fixture(true);

        $before = $this->stockSnapshot();

        $this->saveSettings(array_replace($data, [
            'min_qty' => '99999999.9999',
            'min_fact_qty' => '99999999.9999',
            'min_uses_left' => '99999999.9999',
        ]));

        $row = $this->settingsQuery($data)->sole();

        $this->assertDecimal(
            '99999999.9999',
            $row->min_qty
        );

        $this->assertDecimal(
            '99999999.9999',
            $row->min_fact_qty
        );

        $this->assertDecimal(
            '99999999.9999',
            $row->min_uses_left
        );

        $this->assertEquals(
            $before,
            $this->stockSnapshot()
        );
    }

    public function test_four_decimal_places_are_preserved(): void
    {
        $data = $this->fixture(true);

        $this->saveSettings(array_replace($data, [
            'min_qty' => '0.0001',
            'min_fact_qty' => '12.3456',
            'min_uses_left' => '19.9999',
        ]));

        $row = $this->settingsQuery($data)->sole();

        $this->assertDecimal('0.0001', $row->min_qty);
        $this->assertDecimal('12.3456', $row->min_fact_qty);
        $this->assertDecimal('19.9999', $row->min_uses_left);
    }

    public function test_instrument_resource_threshold_is_accepted(): void
    {
        $data = $this->fixture(true);

        $before = $this->stockSnapshot();

        $this->saveSettings(array_replace($data, [
            'min_qty' => null,
            'min_fact_qty' => null,
            'min_uses_left' => '25.5000',
        ]));

        $row = $this->settingsQuery($data)->sole();

        $this->assertNull($row->min_qty);
        $this->assertNull($row->min_fact_qty);

        $this->assertDecimal(
            '25.5',
            $row->min_uses_left
        );

        $this->assertEquals(
            $before,
            $this->stockSnapshot()
        );
    }

    public function test_material_without_receipt_history_is_rejected(): void
    {
        $this->createReportContext(['store-edit']);

        $invoice = $this->createInvoicePayload();

        $data = [
            'store_id' => (int) $invoice['store_id'],
            'material_id' => (int) $invoice['rows'][0]['product_id'],
            'min_qty' => '1.0000',
            'min_fact_qty' => '5.5000',
            'min_uses_left' => null,
            'is_monitored' => true,
            'analysis_days' => 30,
            'lead_time_days' => 7,
            'safety_days' => 3,
        ];

        $this->assertFalse(
            DB::table($this->clinicTable('store_movements'))
                ->where('store_id', $data['store_id'])
                ->where('material_id', $data['material_id'])
                ->where('direction', 1)
                ->exists()
        );

        $this->assertSame(
            0,
            $this->settingsQuery($data)->count()
        );

        $this->assertRejected($data, 'material_id');

        $this->assertSame(
            0,
            $this->settingsQuery($data)->count()
        );
    }

    public function test_draft_invoice_does_not_allow_monitoring_settings(): void
    {
        $this->createReportContext(['store-edit']);

        $payload = $this->createInvoicePayload();

        $payload['status'] = 'draft';

        $invoice = $this->saveInvoice($payload);

        $this->assertSame('draft', $invoice->status);

        $data = [
            'store_id' => (int) $payload['store_id'],
            'material_id' => (int) $payload['rows'][0]['product_id'],
            'min_qty' => '1.0000',
            'min_fact_qty' => '5.5000',
            'min_uses_left' => null,
            'is_monitored' => true,
            'analysis_days' => 30,
            'lead_time_days' => 7,
            'safety_days' => 3,
        ];

        $this->assertFalse(
            DB::table($this->clinicTable('store_movements'))
                ->where('store_id', $data['store_id'])
                ->where('material_id', $data['material_id'])
                ->where('direction', 1)
                ->exists()
        );

        $this->assertSame(
            0,
            $this->settingsQuery($data)->count()
        );

        $this->assertRejected($data, 'material_id');

        $this->assertSame(
            0,
            $this->settingsQuery($data)->count()
        );
    }


    public function test_receipt_on_another_store_does_not_allow_monitoring_settings(): void
    {
        $data = $this->fixture();

        $originalStoreId = $data['store_id'];

        // Створюємо інший склад у тому самому філіалі.
        $anotherPayload = $this->createInvoicePayload();

        $anotherStoreId = (int) $anotherPayload['store_id'];

        $this->assertNotSame(
            $originalStoreId,
            $anotherStoreId
        );

        // Матеріал надходив на перший склад.
        $this->assertTrue(
            DB::table($this->clinicTable('store_movements'))
                ->where('store_id', $originalStoreId)
                ->where('material_id', $data['material_id'])
                ->where('direction', 1)
                ->exists()
        );

        // Але не надходив на другий склад.
        $this->assertFalse(
            DB::table($this->clinicTable('store_movements'))
                ->where('store_id', $anotherStoreId)
                ->where('material_id', $data['material_id'])
                ->where('direction', 1)
                ->exists()
        );

        // Налаштування першого складу дозволені.
        $this->saveSettings($data);

        $originalSettings = $this->settingsQuery($data)->sole();

        $anotherData = array_replace($data, [
            'store_id' => $anotherStoreId,
        ]);

        $this->assertSame(
            0,
            $this->settingsQuery($anotherData)->count()
        );

        $this->assertRejected($anotherData, 'material_id');

        $this->assertSame(
            0,
            $this->settingsQuery($anotherData)->count()
        );

        $this->assertEquals(
            $originalSettings,
            $this->settingsQuery($data)->sole()
        );
    }
}
