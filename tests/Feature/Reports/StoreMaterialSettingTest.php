<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use Tests\Support\StoreReportTestCase;

class StoreMaterialSettingTest extends StoreReportTestCase
{
    private function fixture(): array
    {
        $this->createReportContext(['store-edit']);

        $invoice = $this->createPostedInvoice();

        return [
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
    }

    private function settingsQuery(array $data)
    {
        return DB::table(
            $this->clinicTable('store_material_settings')
        )
            ->where('store_id', $data['store_id'])
            ->where('material_id', $data['material_id']);
    }

    private function saveSettings(array $data): array
    {
        return $this->postJson(
            route('store.material-settings.save'),
            $data
        )
            ->assertOk()
            ->assertJsonStructure([
                'message',
                'data' => [
                    'id',
                    'store_id',
                    'material_id',
                    'min_qty',
                    'min_fact_qty',
                    'min_uses_left',
                    'is_monitored',
                    'analysis_days',
                    'lead_time_days',
                    'safety_days',
                    'created_at',
                    'updated_at',
                ],
            ])
            ->json('data');
    }

    private function inventorySnapshot(): array
    {
        return [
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

    public function test_can_create_monitoring_settings(): void
    {
        $data = $this->fixture();
        $before = $this->inventorySnapshot();

        $this->assertSame(
            0,
            $this->settingsQuery($data)->count()
        );

        $result = $this->saveSettings($data);

        $this->assertSame(
            1,
            $this->settingsQuery($data)->count()
        );

        $row = $this->settingsQuery($data)->sole();

        $this->assertEquals($row->id, $result['id']);
        $this->assertEquals($data['store_id'], $row->store_id);
        $this->assertEquals($data['material_id'], $row->material_id);

        $this->assertDecimal('1', $row->min_qty);
        $this->assertDecimal('5.5', $row->min_fact_qty);

        $this->assertNull($row->min_uses_left);
        $this->assertTrue((bool) $row->is_monitored);

        $this->assertEquals(30, $row->analysis_days);
        $this->assertEquals(7, $row->lead_time_days);
        $this->assertEquals(3, $row->safety_days);

        $this->assertNotNull($row->created_at);
        $this->assertNotNull($row->updated_at);

        $this->assertEquals(
            $before,
            $this->inventorySnapshot()
        );
    }

    public function test_repeated_save_updates_existing_settings(): void
    {
        $data = $this->fixture();

        $this->saveSettings($data);

        $original = $this->settingsQuery($data)->sole();
        $before = $this->inventorySnapshot();

        $this->travel(2)->seconds();

        $updated = array_replace($data, [
            'min_qty' => '3.0000',
            'min_fact_qty' => '12.7500',
            'analysis_days' => 60,
            'lead_time_days' => 14,
            'safety_days' => 5,
        ]);

        $result = $this->saveSettings($updated);

        $this->assertSame(
            1,
            $this->settingsQuery($data)->count()
        );

        $row = $this->settingsQuery($data)->sole();

        $this->assertEquals($original->id, $row->id);
        $this->assertEquals($original->id, $result['id']);

        $this->assertSame(
            $original->created_at,
            $row->created_at
        );

        $this->assertGreaterThan(
            strtotime($original->updated_at),
            strtotime($row->updated_at)
        );

        $this->assertDecimal('3', $row->min_qty);
        $this->assertDecimal('12.75', $row->min_fact_qty);

        $this->assertEquals(60, $row->analysis_days);
        $this->assertEquals(14, $row->lead_time_days);
        $this->assertEquals(5, $row->safety_days);

        $this->assertEquals(
            $before,
            $this->inventorySnapshot()
        );
    }

    public function test_can_clear_manual_thresholds(): void
    {
        $data = $this->fixture();

        $this->saveSettings($data);

        $before = $this->inventorySnapshot();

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
            $this->inventorySnapshot()
        );
    }

    public function test_can_disable_and_enable_monitoring(): void
    {
        $data = $this->fixture();

        $this->saveSettings($data);

        $original = $this->settingsQuery($data)->sole();
        $before = $this->inventorySnapshot();

        $this->saveSettings(array_replace($data, [
            'is_monitored' => false,
        ]));

        $disabled = $this->settingsQuery($data)->sole();

        $this->assertFalse((bool) $disabled->is_monitored);
        $this->assertEquals($original->id, $disabled->id);

        $this->assertDecimal('1', $disabled->min_qty);
        $this->assertDecimal('5.5', $disabled->min_fact_qty);

        $this->saveSettings($data);

        $enabled = $this->settingsQuery($data)->sole();

        $this->assertTrue((bool) $enabled->is_monitored);
        $this->assertEquals($original->id, $enabled->id);

        $this->assertSame(
            1,
            $this->settingsQuery($data)->count()
        );

        $this->assertEquals(
            $before,
            $this->inventorySnapshot()
        );
    }

    public function test_can_get_settings_including_disabled(): void
    {
        $data = $this->fixture();

        $url = route('store.material-settings.index', [
            'storeId' => $data['store_id'],
        ]);

        $this->getJson($url)
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->saveSettings(array_replace($data, [
            'is_monitored' => false,
        ]));

        $before = $this->inventorySnapshot();

        $material = DB::table(
            $this->clinicTable('materials')
        )
            ->where('id', $data['material_id'])
            ->sole();

        $this->getJson($url)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath(
                'data.0.material_name',
                $material->name
            )
            ->assertJsonPath(
                'data.0.is_monitored',
                false
            )
            ->assertJsonPath(
                'data.0.is_instrument',
                false
            );

        $this->assertEquals(
            $before,
            $this->inventorySnapshot()
        );
    }

    public function test_can_delete_monitoring_settings(): void
    {
        $data = $this->fixture();

        $this->saveSettings($data);

        $before = $this->inventorySnapshot();

        $url = route('store.material-settings.destroy', [
            'storeId' => $data['store_id'],
            'materialId' => $data['material_id'],
        ]);

        $this->deleteJson($url)
            ->assertOk()
            ->assertJsonStructure(['message']);

        $this->assertSame(
            0,
            $this->settingsQuery($data)->count()
        );

        $this->assertTrue(
            DB::table($this->clinicTable('materials'))
                ->where('id', $data['material_id'])
                ->exists()
        );

        $this->assertTrue(
            DB::table($this->clinicTable('stores'))
                ->where('id', $data['store_id'])
                ->exists()
        );

        $this->getJson(
            route('store.material-settings.index', [
                'storeId' => $data['store_id'],
            ])
        )
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->assertEquals(
            $before,
            $this->inventorySnapshot()
        );
    }

    public function test_deleting_missing_settings_returns_404(): void
    {
        $data = $this->fixture();

        $before = $this->inventorySnapshot();

        $this->deleteJson(
            route('store.material-settings.destroy', [
                'storeId' => $data['store_id'],
                'materialId' => $data['material_id'],
            ])
        )->assertNotFound();

        $this->assertSame(
            0,
            $this->settingsQuery($data)->count()
        );

        $this->assertEquals(
            $before,
            $this->inventorySnapshot()
        );
    }
}
