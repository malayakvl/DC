<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Services\StoreMaterialSettingService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\StoreReportTestCase;

class StoreMaterialSettingBulkBoundaryTest extends StoreReportTestCase
{
    private function fixture(int $count): array
    {
        $this->createReportContext(['store-edit']);
        $payload = $this->createInvoicePayload();
        $row = $payload['rows'][0];
        $storeId = (int) $payload['store_id'];
        $ids = [(int) $row['product_id']];
        $template = DB::table($this->clinicTable('materials'))
            ->where('id', $ids[0])->sole();
        $token = Str::uuid()->toString();

        for ($i = 1; $i < $count; $i++) {
            $id = (int) DB::table($this->clinicTable('materials'))->insertGetId([
                'name' => "Bulk {$token} {$i}",
                'category_id' => $template->category_id,
                'producer_id' => $template->producer_id,
                'unit_id' => $template->unit_id,
                'weight' => 10,
                'weightunit_id' => $template->weightunit_id,
                'price' => 0,
                'retail_price' => 0,
                'price_per_unit' => 0,
                'percent' => 0,
                'is_instrument' => false,
                'is_kit' => false,
            ]);
            $ids[] = $id;
            $payload['rows'][] = array_replace($row, ['product_id' => $id]);
        }

        $payload['status'] = 'posted';
        $invoice = $this->saveInvoice($payload);
        $this->assertSame('posted', $invoice->status);
        $received = DB::table($this->clinicTable('store_movements'))
            ->where('store_id', $storeId)->where('direction', 1)
            ->distinct()->pluck('material_id')->map(fn ($id) => (int) $id)->all();
        $this->assertEqualsCanonicalizing($ids, $received);
        $this->assertSame(0, $this->settings($storeId)->count());
        return [$storeId, $ids];
    }

    private function settings(int $storeId)
    {
        return DB::table($this->clinicTable('store_material_settings'))
            ->where('store_id', $storeId);
    }

    private function snapshot(): array
    {
        return [
            'settings' => DB::table($this->clinicTable('store_material_settings'))->orderBy('id')->get()->all(),
            'inventory' => $this->inventory(),
        ];
    }

    private function inventory(): array
    {
        return array_merge($this->stockSnapshot(), [
            'act_material_financials' => DB::table($this->clinicTable('act_material_financials'))->orderBy('id')->get()->all(),
            'act_service_financials' => DB::table($this->clinicTable('act_service_financials'))->orderBy('id')->get()->all(),
        ]);
    }

    private function seedSetting(int $storeId, int $id, bool $monitored): void
    {
        $this->postJson(route('store.material-settings.save'), [
            'store_id' => $storeId, 'material_id' => $id,
            'min_qty' => '1.0000', 'min_fact_qty' => '5.5000', 'min_uses_left' => null,
            'is_monitored' => $monitored, 'analysis_days' => 60,
            'lead_time_days' => 14, 'safety_days' => 5,
        ])->assertOk();
    }

    private function payload(int $storeId, array $ids, bool $monitored): array
    {
        return ['store_id' => $storeId, 'material_ids' => $ids, 'is_monitored' => $monitored];
    }

    private function bulk(int $storeId, array $ids, bool $monitored, int $created, int $updated, int $unchanged): void
    {
        $this->postJson(route('store.material-settings.bulk'), $this->payload($storeId, $ids, $monitored))
            ->assertOk()->assertJsonPath('data.requested', count($ids))
            ->assertJsonPath('data.created', $created)->assertJsonPath('data.updated', $updated)
            ->assertJsonPath('data.unchanged', $unchanged);
    }

    private function assertModes(int $storeId, int $automatic, int $custom, int $excluded): void
    {
        $this->getJson(route('store.material-settings.index', ['storeId' => $storeId]))
            ->assertOk()->assertJsonPath('summary.total', $automatic + $custom + $excluded)
            ->assertJsonPath('summary.automatic', $automatic)->assertJsonPath('summary.custom', $custom)
            ->assertJsonPath('summary.excluded', $excluded);
    }

    public function test_bulk_accepts_500_materials_and_is_idempotent(): void
    {
        [$storeId, $ids] = $this->fixture(500);
        $inventory = $this->inventory();
        $this->assertModes($storeId, 500, 0, 0);
        $this->bulk($storeId, array_reverse($ids), false, 500, 0, 0);
        $rows = $this->settings($storeId)->orderBy('id')->get();
        $this->assertCount(500, $rows);
        $this->assertEqualsCanonicalizing($ids, $rows->pluck('material_id')->map(fn ($id) => (int) $id)->all());
        foreach ($rows as $row) {
            $this->assertFalse($row->is_monitored);
            $this->assertNull($row->min_qty);
            $this->assertNull($row->min_fact_qty);
            $this->assertNull($row->min_uses_left);
            $this->assertEquals(30, $row->analysis_days);
            $this->assertEquals(7, $row->lead_time_days);
            $this->assertEquals(3, $row->safety_days);
            $this->assertNotNull($row->created_at);
            $this->assertNotNull($row->updated_at);
        }
        $this->assertModes($storeId, 0, 0, 500);
        $before = $this->snapshot();
        $this->travel(2)->seconds();
        $this->bulk($storeId, $ids, false, 0, 0, 500);
        $this->assertEquals($before, $this->snapshot());
        $this->bulk($storeId, $ids, true, 0, 500, 0);
        $restored = $this->settings($storeId)->orderBy('id')->get();
        $this->assertCount(500, $restored);
        foreach ($restored as $i => $row) {
            $expected = clone $rows[$i];
            $this->assertTrue($row->is_monitored);
            $this->assertGreaterThan($expected->updated_at, $row->updated_at);
            $expected->is_monitored = true;
            $expected->updated_at = $row->updated_at;
            $this->assertEquals($expected, $row);
        }
        $this->assertModes($storeId, 0, 500, 0);
        $before = $this->snapshot();
        $this->travel(2)->seconds();
        $this->bulk($storeId, $ids, true, 0, 0, 500);
        $this->assertEquals($before, $this->snapshot());
        $this->assertEquals($inventory, $this->inventory());
    }

    public function test_mixed_batch_of_500_preserves_custom_settings(): void
    {
        [$storeId, $ids] = $this->fixture(500);
        $custom = $ids[0];
        $excluded = $ids[1];
        $this->seedSetting($storeId, $custom, true);
        $this->seedSetting($storeId, $excluded, false);
        $before = $this->settings($storeId)->get()->keyBy('material_id');
        $inventory = $this->inventory();
        $this->assertModes($storeId, 498, 1, 1);
        $this->travel(2)->seconds();
        $this->bulk($storeId, $ids, false, 498, 1, 1);
        $after = $this->settings($storeId)->get()->keyBy('material_id');
        $this->assertCount(500, $after);
        $this->assertEquals($before[$excluded], $after[$excluded]);
        $expected = clone $before[$custom];
        $this->assertGreaterThan($expected->updated_at, $after[$custom]->updated_at);
        $expected->is_monitored = false;
        $expected->updated_at = $after[$custom]->updated_at;
        $this->assertEquals($expected, $after[$custom]);
        $this->assertModes($storeId, 0, 0, 500);
        $this->travel(2)->seconds();
        $this->bulk($storeId, $ids, true, 0, 500, 0);
        $restored = $this->settings($storeId)->get()->keyBy('material_id');
        $this->assertCount(500, $restored);
        foreach ($after as $id => $row) {
            $expected = clone $row;
            $this->assertGreaterThan($row->updated_at, $restored[$id]->updated_at);
            $expected->is_monitored = true;
            $expected->updated_at = $restored[$id]->updated_at;
            $this->assertEquals($expected, $restored[$id]);
        }
        $this->assertModes($storeId, 0, 500, 0);
        $this->assertEquals($inventory, $this->inventory());
    }

    public function test_bulk_rolls_back_insert_when_update_fails(): void
    {
        [$storeId, $ids] = $this->fixture(2);
        [$automatic, $custom] = $ids;
        $this->seedSetting($storeId, $custom, true);
        $before = $this->snapshot();
        $schema = $this->clinicSchema();
        $this->assertMatchesRegularExpression('/^clinic_[1-9][0-9]*$/', $schema);
        $this->assertSame('dentalcare_test', DB::selectOne('SELECT current_database() AS name')->name);
        $level = DB::transactionLevel();
        $this->assertSame(1, $level);
        $suffix = str_replace('-', '', Str::uuid()->toString());
        $function = "bulk_fail_{$suffix}";
        $trigger = "bulk_trigger_{$suffix}";
        DB::unprepared(<<<SQL
            CREATE FUNCTION {$schema}.{$function}() RETURNS trigger
            LANGUAGE plpgsql AS \$body\$
            BEGIN
                IF OLD.store_id = {$storeId} AND OLD.material_id = {$custom}
                   AND OLD.is_monitored AND NOT NEW.is_monitored THEN
                    IF NOT EXISTS (
                        SELECT 1 FROM {$schema}.store_material_settings
                        WHERE store_id = {$storeId} AND material_id = {$automatic}
                          AND NOT is_monitored
                    ) THEN
                        RAISE EXCEPTION 'BULK_INSERT_NOT_OBSERVED';
                    END IF;
                    RAISE EXCEPTION 'BULK_FAILURE_AFTER_INSERT';
                END IF;
                RETURN NEW;
            END;
            \$body\$;
            SQL);
        DB::statement("CREATE TRIGGER {$trigger} BEFORE UPDATE ON {$schema}.store_material_settings FOR EACH ROW EXECUTE FUNCTION {$schema}.{$function}()");
        $originalPath = DB::selectOne('SHOW search_path')->search_path;
        try {
            DB::selectOne(
                "SELECT set_config('search_path', ?, false)",
                ["{$schema}, public, core"]
            );
            $this->assertTrue($this->clinicUser->canClinic('store-edit'));
            try {
                app(StoreMaterialSettingService::class)->bulk($this->clinicUser, $this->payload($storeId, $ids, false));
                $this->fail('Expected PostgreSQL update failure.');
            } catch (QueryException $e) {
                $this->assertStringContainsString('BULK_FAILURE_AFTER_INSERT', $e->getMessage());
                $this->assertSame('P0001', $e->errorInfo[0]);
            }
            $this->assertSame($level, DB::transactionLevel());
            $this->assertEquals($before, $this->snapshot());
            $this->assertSame(0, $this->settings($storeId)->where('material_id', $automatic)->count());
        } finally {
            try {
                DB::selectOne(
                    "SELECT set_config('search_path', ?, false)",
                    [$originalPath]
                );
            } finally {
                DB::statement("DROP TRIGGER {$trigger} ON {$schema}.store_material_settings");
                DB::statement("DROP FUNCTION {$schema}.{$function}()");
            }
        }
        $this->assertSame($originalPath, DB::selectOne('SHOW search_path')->search_path);
        $this->bulk($storeId, $ids, false, 1, 1, 0);
        $this->assertModes($storeId, 0, 0, 2);
        $this->assertEquals($before['inventory'], $this->inventory());
    }
}
