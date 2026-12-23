<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\StoreReportTestCase;

class StoreMaterialSettingBulkValidationTest extends StoreReportTestCase
{
    private function fixture(): array
    {
        $this->createReportContext(['store-edit']);

        $payload = $this->createPostedInvoice();

        $storeId = (int) $payload['store_id'];
        $materialId = (int) $payload['rows'][0]['product_id'];

        $this->assertTrue(
            DB::table($this->clinicTable('store_movements'))
                ->where('store_id', $storeId)
                ->where('material_id', $materialId)
                ->where('direction', 1)
                ->exists()
        );

        return [
            'store_id' => $storeId,
            'material_ids' => [$materialId],
            'is_monitored' => false,
        ];
    }

    private function snapshot(): array
    {
        return [
            'settings' => DB::table(
                $this->clinicTable('store_material_settings')
            )
                ->orderBy('id')
                ->get()
                ->all(),

            'stock' => $this->stockSnapshot(),

            'material_financials' => DB::table(
                $this->clinicTable('act_material_financials')
            )
                ->orderBy('id')
                ->get()
                ->all(),

            'service_financials' => DB::table(
                $this->clinicTable('act_service_financials')
            )
                ->orderBy('id')
                ->get()
                ->all(),
        ];
    }

    private function assertRejected(
        array $data,
        string $field
    ): void {
        $before = $this->snapshot();

        $this->postJson(
            route('store.material-settings.bulk'),
            $data
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field]);

        $this->assertEquals(
            $before,
            $this->snapshot()
        );
    }

    public static function invalidPayloadProvider(): array
    {
        return [
            // store_id
            'store is null' => [
                'store_id', null, 'store_id',
            ],

            'store is zero' => [
                'store_id', 0, 'store_id',
            ],

            'store is negative' => [
                'store_id', -1, 'store_id',
            ],

            'store is fractional' => [
                'store_id', 1.5, 'store_id',
            ],

            'store is text' => [
                'store_id', 'abc', 'store_id',
            ],

            'store is array' => [
                'store_id', [1], 'store_id',
            ],

            // material_ids
            'materials are null' => [
                'material_ids', null, 'material_ids',
            ],

            'materials are empty' => [
                'material_ids', [], 'material_ids',
            ],

            'materials are text' => [
                'material_ids', 'abc', 'material_ids',
            ],

            'materials are integer' => [
                'material_ids', 1, 'material_ids',
            ],

            'materials are associative array' => [
                'material_ids',
                ['material' => 1],
                'material_ids',
            ],

            'materials have non-sequential keys' => [
                'material_ids',
                [0 => 1, 2 => 2],
                'material_ids',
            ],

            'materials exceed maximum size' => [
                'material_ids',
                range(1, 501),
                'material_ids',
            ],

            // material_ids.*
            'material is null' => [
                'material_ids', [null], 'material_ids.0',
            ],

            'material is zero' => [
                'material_ids', [0], 'material_ids.0',
            ],

            'material is negative' => [
                'material_ids', [-1], 'material_ids.0',
            ],

            'material is fractional' => [
                'material_ids', [1.5], 'material_ids.0',
            ],

            'material is text' => [
                'material_ids', ['abc'], 'material_ids.0',
            ],

            'material is nested array' => [
                'material_ids', [[1]], 'material_ids.0',
            ],

            'duplicate material IDs' => [
                'material_ids', [1, 1], 'material_ids.0',
            ],

            'duplicate mixed-type material IDs' => [
                'material_ids', [1, '1'], 'material_ids.0',
            ],

            // is_monitored
            'monitoring is null' => [
                'is_monitored', null, 'is_monitored',
            ],

            'monitoring is two' => [
                'is_monitored', 2, 'is_monitored',
            ],

            'monitoring is negative' => [
                'is_monitored', -1, 'is_monitored',
            ],

            'monitoring is fractional' => [
                'is_monitored', 0.5, 'is_monitored',
            ],

            'monitoring is yes' => [
                'is_monitored', 'yes', 'is_monitored',
            ],

            'monitoring is no' => [
                'is_monitored', 'no', 'is_monitored',
            ],

            'monitoring is true string' => [
                'is_monitored', 'true', 'is_monitored',
            ],

            'monitoring is false string' => [
                'is_monitored', 'false', 'is_monitored',
            ],

            'monitoring is array' => [
                'is_monitored', [true], 'is_monitored',
            ],

            // Заборонені поля контексту.
            'injected clinic ID' => [
                'clinic_id', 2, 'clinic_id',
            ],

            'injected filial ID' => [
                'filial_id', 999999, 'filial_id',
            ],

            'injected schema' => [
                'schema', 'clinic_2', 'schema',
            ],

            'injected setting ID' => [
                'id', 999999, 'id',
            ],
        ];
    }

    #[DataProvider('invalidPayloadProvider')]
    public function test_invalid_payload_is_rejected(
        string $field,
        mixed $value,
        string $errorField
    ): void {
        $data = $this->fixture();

        $data[$field] = $value;

        $this->assertRejected(
            $data,
            $errorField
        );
    }

    public static function requiredFieldsProvider(): array
    {
        return [
            'missing store' => ['store_id'],
            'missing materials' => ['material_ids'],
            'missing monitoring state' => ['is_monitored'],
        ];
    }

    #[DataProvider('requiredFieldsProvider')]
    public function test_required_field_cannot_be_omitted(
        string $field
    ): void {
        $data = $this->fixture();

        unset($data[$field]);

        $this->assertRejected(
            $data,
            $field
        );
    }

    public function test_nonexistent_material_is_rejected(): void
    {
        $data = $this->fixture();

        $missingId = (int) DB::table(
                $this->clinicTable('materials')
            )->max('id') + 1;

        $this->assertFalse(
            DB::table($this->clinicTable('materials'))
                ->where('id', $missingId)
                ->exists()
        );

        $data['material_ids'][] = $missingId;

        // Перевіряємо виключення та відновлення.
        foreach ([false, true] as $isMonitored) {
            $data['is_monitored'] = $isMonitored;

            $this->assertRejected(
                $data,
                'material_ids'
            );
        }
    }

    public static function validBooleanProvider(): array
    {
        return [
            'boolean false' => [false, false],
            'integer zero' => [0, false],
            'string zero' => ['0', false],

            'boolean true' => [true, true],
            'integer one' => [1, true],
            'string one' => ['1', true],
        ];
    }

    #[DataProvider('validBooleanProvider')]
    public function test_valid_monitoring_boolean_is_accepted(
        mixed $value,
        bool $expected
    ): void {
        $data = $this->fixture();

        $query = DB::table(
            $this->clinicTable('store_material_settings')
        )
            ->where('store_id', $data['store_id'])
            ->where('material_id', $data['material_ids'][0]);

        $this->assertSame(
            0,
            (clone $query)->count()
        );

        $before = $this->snapshot();

        $data['is_monitored'] = $value;

        $this->postJson(
            route('store.material-settings.bulk'),
            $data
        )
            ->assertOk()
            ->assertJsonPath('data.requested', 1)
            ->assertJsonPath(
                'data.created',
                $expected ? 0 : 1
            )
            ->assertJsonPath('data.updated', 0)
            ->assertJsonPath(
                'data.unchanged',
                $expected ? 1 : 0
            );

        if ($expected) {
            // Автоматичний моніторинг вже активний.
            $this->assertSame(
                0,
                (clone $query)->count()
            );
        } else {
            $setting = (clone $query)->sole();

            $this->assertFalse(
                (bool) $setting->is_monitored
            );

            $this->assertNull($setting->min_qty);
            $this->assertNull($setting->min_fact_qty);
            $this->assertNull($setting->min_uses_left);

            $this->assertEquals(
                30,
                $setting->analysis_days
            );

            $this->assertEquals(
                7,
                $setting->lead_time_days
            );

            $this->assertEquals(
                3,
                $setting->safety_days
            );
        }

        $after = $this->snapshot();

        // Дозволено змінювати лише налаштування.
        unset($before['settings'], $after['settings']);

        $this->assertEquals($before, $after);
    }

    public function test_integer_string_ids_are_accepted(): void
    {
        $data = $this->fixture();

        $storeId = $data['store_id'];
        $materialId = $data['material_ids'][0];

        $data['store_id'] = (string) $storeId;
        $data['material_ids'] = [(string) $materialId];

        $before = $this->snapshot();

        $this->postJson(
            route('store.material-settings.bulk'),
            $data
        )
            ->assertOk()
            ->assertJsonPath('data.requested', 1)
            ->assertJsonPath('data.created', 1)
            ->assertJsonPath('data.updated', 0)
            ->assertJsonPath('data.unchanged', 0);

        $setting = DB::table(
            $this->clinicTable('store_material_settings')
        )
            ->where('store_id', $storeId)
            ->where('material_id', $materialId)
            ->sole();

        $this->assertFalse(
            (bool) $setting->is_monitored
        );

        $after = $this->snapshot();

        unset($before['settings'], $after['settings']);

        $this->assertEquals($before, $after);
    }
}