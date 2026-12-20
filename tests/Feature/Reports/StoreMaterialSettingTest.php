<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use Tests\Support\StoreReportTestCase;
use Illuminate\Support\Str;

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

    private function filtersFixture(): array
    {
        $this->createReportContext(['store-edit']);

        $token = Str::uuid()->toString();

        $categories = DB::table(
            $this->clinicTable('material_categories')
        )
            ->orderBy('id')
            ->limit(2)
            ->pluck('id')
            ->all();

        $this->assertCount(
            2,
            $categories,
            'At least two material categories are required.'
        );

        $materialCategoryId = (int) $categories[0];
        $instrumentCategoryId = (int) $categories[1];

        $this->assertNotSame(
            $materialCategoryId,
            $instrumentCategoryId
        );

        $materials = [];
        $storeId = null;

        $definitions = [
            'automatic' => [
                'name' => 'Alpha Composite',
                'is_instrument' => false,
                'category_id' => $materialCategoryId,
            ],
            'custom' => [
                'name' => 'Beta Cement',
                'is_instrument' => false,
                'category_id' => $materialCategoryId,
            ],
            'excluded' => [
                'name' => 'Gamma Instrument',
                'is_instrument' => true,
                'category_id' => $instrumentCategoryId,
            ],
        ];

        foreach ($definitions as $mode => $definition) {
            $payload = $this->createInvoicePayload();

            $storeId ??= (int) $payload['store_id'];

            $materialId = (int) $payload['rows'][0]['product_id'];

            $attributes = [
                'name' => $definition['name'] . ' ' . $token,
                'is_instrument' => $definition['is_instrument'],
                'category_id' => $definition['category_id'],
            ];

            if ($definition['is_instrument']) {
                $attributes['expected_uses'] = 20;
                $attributes['weight'] = 3;

                $payload['rows'][0]['quantity'] = 1;
                $payload['rows'][0]['fact_qty'] = 3;
                $payload['rows'][0]['pack_qty'] = 3;
                $payload['rows'][0]['price'] = 100;
            }

            DB::table($this->clinicTable('materials'))
                ->where('id', $materialId)
                ->update($attributes);

            $payload['store_id'] = $storeId;
            $payload['status'] = 'posted';

            $invoice = $this->saveInvoice($payload);

            $this->assertSame('posted', $invoice->status);

            $this->assertTrue(
                DB::table($this->clinicTable('store_movements'))
                    ->where('store_id', $storeId)
                    ->where('material_id', $materialId)
                    ->where('direction', 1)
                    ->exists()
            );

            $materials[$mode] = $materialId;

            if ($mode !== 'automatic') {
                $this->saveSettings([
                    'store_id' => $storeId,
                    'material_id' => $materialId,
                    'min_qty' => null,
                    'min_fact_qty' => null,
                    'min_uses_left' => $definition['is_instrument']
                        ? '5.0000'
                        : null,
                    'is_monitored' => $mode !== 'excluded',
                    'analysis_days' => 60,
                    'lead_time_days' => 14,
                    'safety_days' => 5,
                ]);
            }
        }

        return [
            'store_id' => $storeId,
            'automatic_id' => $materials['automatic'],
            'custom_id' => $materials['custom'],
            'excluded_id' => $materials['excluded'],
            'material_category_id' => $materialCategoryId,
            'instrument_category_id' => $instrumentCategoryId,
            'token' => $token,
        ];
    }

    private function settingsSnapshot(): array
    {
        return DB::table(
            $this->clinicTable('store_material_settings')
        )
            ->orderBy('id')
            ->get()
            ->toArray();
    }

    public function test_can_filter_settings_by_category(): void
    {
        $data = $this->filtersFixture();

        $before = $this->inventorySnapshot();
        $beforeSettings = $this->settingsSnapshot();

        $url = route('store.material-settings.index', [
            'storeId' => $data['store_id'],
        ]);

        $response = $this->getJson($url . '?' . http_build_query([
                'category_id' => $data['material_category_id'],
            ]))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('pagination.total', 2)
            ->assertJsonPath('summary.total', 3)
            ->assertJsonPath('summary.automatic', 1)
            ->assertJsonPath('summary.custom', 1)
            ->assertJsonPath('summary.excluded', 1);

        $this->assertEqualsCanonicalizing(
            [
                $data['automatic_id'],
                $data['custom_id'],
            ],
            array_column($response->json('data'), 'material_id')
        );

        foreach ($response->json('data') as $row) {
            $this->assertEquals(
                $data['material_category_id'],
                $row['category_id']
            );
        }

        $this->getJson($url . '?' . http_build_query([
                'category_id' => $data['instrument_category_id'],
            ]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath(
                'data.0.material_id',
                $data['excluded_id']
            )
            ->assertJsonPath(
                'data.0.category_id',
                $data['instrument_category_id']
            )
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('summary.total', 3);

        $this->assertEquals(
            $before,
            $this->inventorySnapshot()
        );

        $this->assertEquals(
            $beforeSettings,
            $this->settingsSnapshot()
        );
    }

    public function test_can_combine_monitoring_settings_filters(): void
    {
        $data = $this->filtersFixture();

        $before = $this->inventorySnapshot();
        $beforeSettings = $this->settingsSnapshot();

        $url = route('store.material-settings.index', [
            'storeId' => $data['store_id'],
        ]);

        $filters = [
            'search' => $data['token'],
            'category_id' => $data['material_category_id'],
            'is_instrument' => 0,
            'monitoring_mode' => 'custom',
        ];

        $this->getJson($url . '?' . http_build_query($filters))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath(
                'data.0.material_id',
                $data['custom_id']
            )
            ->assertJsonPath('data.0.is_instrument', false)
            ->assertJsonPath('data.0.monitoring_mode', 'custom')
            ->assertJsonPath(
                'data.0.category_id',
                $data['material_category_id']
            )
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('summary.total', 3)
            ->assertJsonPath('summary.automatic', 1)
            ->assertJsonPath('summary.custom', 1)
            ->assertJsonPath('summary.excluded', 1);

        // Кожен фільтр повинен застосовуватися через AND.
        $conflicts = [
            ['search' => 'Alpha Composite'],
            ['category_id' => $data['instrument_category_id']],
            ['is_instrument' => 1],
            ['monitoring_mode' => 'excluded'],
        ];

        foreach ($conflicts as $conflict) {
            $this->getJson($url . '?' . http_build_query(
                    array_replace($filters, $conflict)
                ))
                ->assertOk()
                ->assertJsonCount(0, 'data')
                ->assertJsonPath('pagination.total', 0)
                ->assertJsonPath('pagination.last_page', 1)
                ->assertJsonPath('summary.total', 3);
        }

        $this->assertEquals(
            $before,
            $this->inventorySnapshot()
        );

        $this->assertEquals(
            $beforeSettings,
            $this->settingsSnapshot()
        );
    }

    public function test_can_paginate_filtered_monitoring_settings(): void
    {
        $data = $this->filtersFixture();

        $before = $this->inventorySnapshot();
        $beforeSettings = $this->settingsSnapshot();

        $url = route('store.material-settings.index', [
            'storeId' => $data['store_id'],
        ]);

        $filters = [
            'category_id' => $data['material_category_id'],
            'is_instrument' => 0,
            'per_page' => 1,
        ];

        $expected = [
            1 => $data['automatic_id'],
            2 => $data['custom_id'],
        ];

        foreach ($expected as $page => $materialId) {
            $this->getJson($url . '?' . http_build_query(
                    array_replace($filters, ['page' => $page])
                ))
                ->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.material_id', $materialId)
                ->assertJsonPath('pagination.current_page', $page)
                ->assertJsonPath('pagination.per_page', 1)
                ->assertJsonPath('pagination.total', 2)
                ->assertJsonPath('pagination.last_page', 2)
                ->assertJsonPath('summary.total', 3)
                ->assertJsonPath('summary.automatic', 1)
                ->assertJsonPath('summary.custom', 1)
                ->assertJsonPath('summary.excluded', 1);
        }

        $this->getJson($url . '?' . http_build_query(
                array_replace($filters, ['page' => 3])
            ))
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('pagination.current_page', 3)
            ->assertJsonPath('pagination.per_page', 1)
            ->assertJsonPath('pagination.total', 2)
            ->assertJsonPath('pagination.last_page', 2)
            ->assertJsonPath('summary.total', 3);

        $this->assertEquals(
            $before,
            $this->inventorySnapshot()
        );

        $this->assertEquals(
            $beforeSettings,
            $this->settingsSnapshot()
        );
    }


    public function test_reading_monitoring_settings_does_not_modify_data(): void
    {
        $data = $this->filtersFixture();

        $before = $this->inventorySnapshot();
        $beforeSettings = $this->settingsSnapshot();

        $automaticData = [
            'store_id' => $data['store_id'],
            'material_id' => $data['automatic_id'],
        ];

        $this->assertSame(
            0,
            $this->settingsQuery($automaticData)->count()
        );

        $url = route('store.material-settings.index', [
            'storeId' => $data['store_id'],
        ]);

        $requests = [
            [],
            ['monitoring_mode' => 'automatic'],
            ['monitoring_mode' => 'custom'],
            ['monitoring_mode' => 'excluded'],
            ['search' => $data['token']],
            ['category_id' => $data['material_category_id']],
            ['is_instrument' => 0],
            ['is_instrument' => 1],
            ['page' => 2, 'per_page' => 1],
            ['search' => 'Missing-' . Str::uuid()],
        ];

        foreach ($requests as $filters) {
            $requestUrl = $url;

            if ($filters !== []) {
                $requestUrl .= '?' . http_build_query($filters);
            }

            $this->getJson($requestUrl)
                ->assertOk()
                ->assertJsonPath('summary.total', 3)
                ->assertJsonPath('summary.automatic', 1)
                ->assertJsonPath('summary.custom', 1)
                ->assertJsonPath('summary.excluded', 1);

            $this->assertEquals(
                $beforeSettings,
                $this->settingsSnapshot()
            );
        }

        $this->assertSame(
            0,
            $this->settingsQuery($automaticData)->count()
        );

        $this->assertEquals(
            $before,
            $this->inventorySnapshot()
        );

        $this->assertEquals(
            $beforeSettings,
            $this->settingsSnapshot()
        );
    }

    public function test_can_search_monitoring_settings(): void
    {
        $data = $this->filtersFixture();

        $before = $this->inventorySnapshot();

        $url = route('store.material-settings.index', [
            'storeId' => $data['store_id'],
        ]);

        $this->getJson($url . '?' . http_build_query([
                'search' => 'bEtA cEmEnT',
            ]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath(
                'data.0.material_id',
                $data['custom_id']
            )
            ->assertJsonPath('data.0.monitoring_mode', 'custom')
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('summary.total', 3)
            ->assertJsonPath('summary.automatic', 1)
            ->assertJsonPath('summary.custom', 1)
            ->assertJsonPath('summary.excluded', 1);

        $this->getJson($url . '?' . http_build_query([
                'search' => $data['token'],
            ]))
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('pagination.total', 3);

        $this->getJson($url . '?' . http_build_query([
                'search' => 'Missing-' . Str::uuid(),
            ]))
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('pagination.total', 0)
            ->assertJsonPath('pagination.last_page', 1)
            ->assertJsonPath('summary.total', 3);

        $this->assertEquals(
            $before,
            $this->inventorySnapshot()
        );
    }

    public function test_can_filter_settings_by_monitoring_mode(): void
    {
        $data = $this->filtersFixture();

        $before = $this->inventorySnapshot();

        $url = route('store.material-settings.index', [
            'storeId' => $data['store_id'],
        ]);

        $modes = [
            'automatic' => $data['automatic_id'],
            'custom' => $data['custom_id'],
            'excluded' => $data['excluded_id'],
        ];

        foreach ($modes as $mode => $materialId) {
            $this->getJson($url . '?' . http_build_query([
                    'monitoring_mode' => $mode,
                ]))
                ->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.material_id', $materialId)
                ->assertJsonPath('data.0.monitoring_mode', $mode)
                ->assertJsonPath('pagination.total', 1)
                ->assertJsonPath('summary.total', 3)
                ->assertJsonPath('summary.automatic', 1)
                ->assertJsonPath('summary.custom', 1)
                ->assertJsonPath('summary.excluded', 1);
        }

        $this->assertEquals(
            $before,
            $this->inventorySnapshot()
        );
    }

    public function test_can_filter_settings_by_material_type(): void
    {
        $data = $this->filtersFixture();

        $before = $this->inventorySnapshot();

        $url = route('store.material-settings.index', [
            'storeId' => $data['store_id'],
        ]);

        $this->getJson($url . '?' . http_build_query([
                'is_instrument' => 1,
            ]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath(
                'data.0.material_id',
                $data['excluded_id']
            )
            ->assertJsonPath('data.0.is_instrument', true)
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('summary.total', 3);

        $response = $this->getJson($url . '?' . http_build_query([
                'is_instrument' => 0,
            ]))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('pagination.total', 2)
            ->assertJsonPath('summary.total', 3);

        $this->assertEqualsCanonicalizing(
            [
                $data['automatic_id'],
                $data['custom_id'],
            ],
            array_column($response->json('data'), 'material_id')
        );

        foreach ($response->json('data') as $row) {
            $this->assertFalse($row['is_instrument']);
        }

        $this->assertEquals(
            $before,
            $this->inventorySnapshot()
        );
    }

    public function test_can_paginate_monitoring_settings(): void
    {
        $data = $this->filtersFixture();

        $before = $this->inventorySnapshot();

        $url = route('store.material-settings.index', [
            'storeId' => $data['store_id'],
        ]);

        $expected = [
            1 => $data['automatic_id'],
            2 => $data['custom_id'],
            3 => $data['excluded_id'],
        ];

        foreach ($expected as $page => $materialId) {
            $this->getJson($url . '?' . http_build_query([
                    'page' => $page,
                    'per_page' => 1,
                ]))
                ->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.material_id', $materialId)
                ->assertJsonPath('pagination.current_page', $page)
                ->assertJsonPath('pagination.per_page', 1)
                ->assertJsonPath('pagination.total', 3)
                ->assertJsonPath('pagination.last_page', 3)
                ->assertJsonPath('summary.total', 3);
        }

        $this->getJson($url . '?' . http_build_query([
                'page' => 4,
                'per_page' => 1,
            ]))
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('pagination.current_page', 4)
            ->assertJsonPath('pagination.per_page', 1)
            ->assertJsonPath('pagination.total', 3)
            ->assertJsonPath('pagination.last_page', 3)
            ->assertJsonPath('summary.total', 3);

        $this->assertEquals(
            $before,
            $this->inventorySnapshot()
        );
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

        $before = $this->inventorySnapshot();

        $material = DB::table(
            $this->clinicTable('materials')
        )
            ->where('id', $data['material_id'])
            ->sole();

        // Автоматичний моніторинг.
        $this->getJson($url)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', null)
            ->assertJsonPath('data.0.store_id', $data['store_id'])
            ->assertJsonPath('data.0.material_id', $data['material_id'])
            ->assertJsonPath('data.0.material_name', $material->name)
            ->assertJsonPath('data.0.is_instrument', false)
            ->assertJsonPath('data.0.monitoring_mode', 'automatic')
            ->assertJsonPath('data.0.is_monitored', true)
            ->assertJsonPath('data.0.min_qty', null)
            ->assertJsonPath('data.0.min_fact_qty', null)
            ->assertJsonPath('data.0.min_uses_left', null)
            ->assertJsonPath('data.0.analysis_days', 30)
            ->assertJsonPath('data.0.lead_time_days', 7)
            ->assertJsonPath('data.0.safety_days', 3)
            ->assertJsonPath('summary.total', 1)
            ->assertJsonPath('summary.automatic', 1)
            ->assertJsonPath('summary.custom', 0)
            ->assertJsonPath('summary.excluded', 0)
            ->assertJsonPath('pagination.current_page', 1)
            ->assertJsonPath('pagination.per_page', 25)
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('pagination.last_page', 1);

        $this->assertSame(
            0,
            $this->settingsQuery($data)->count()
        );

        // Індивідуальні налаштування.
        $custom = array_replace($data, [
            'analysis_days' => 60,
            'lead_time_days' => 14,
            'safety_days' => 5,
        ]);

        $saved = $this->saveSettings($custom);

        $response = $this->getJson($url)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $saved['id'])
            ->assertJsonPath('data.0.monitoring_mode', 'custom')
            ->assertJsonPath('data.0.is_monitored', true)
            ->assertJsonPath('data.0.analysis_days', 60)
            ->assertJsonPath('data.0.lead_time_days', 14)
            ->assertJsonPath('data.0.safety_days', 5)
            ->assertJsonPath('summary.total', 1)
            ->assertJsonPath('summary.automatic', 0)
            ->assertJsonPath('summary.custom', 1)
            ->assertJsonPath('summary.excluded', 0);

        $this->assertDecimal(
            '1',
            $response->json('data.0.min_qty')
        );

        $this->assertDecimal(
            '5.5',
            $response->json('data.0.min_fact_qty')
        );

        // Виключення з моніторингу.
        $this->saveSettings(array_replace($custom, [
            'is_monitored' => false,
        ]));

        $response = $this->getJson($url)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $saved['id'])
            ->assertJsonPath('data.0.monitoring_mode', 'excluded')
            ->assertJsonPath('data.0.is_monitored', false)
            ->assertJsonPath('data.0.analysis_days', 60)
            ->assertJsonPath('data.0.lead_time_days', 14)
            ->assertJsonPath('data.0.safety_days', 5)
            ->assertJsonPath('summary.total', 1)
            ->assertJsonPath('summary.automatic', 0)
            ->assertJsonPath('summary.custom', 0)
            ->assertJsonPath('summary.excluded', 1);

        $this->assertDecimal(
            '1',
            $response->json('data.0.min_qty')
        );

        $this->assertDecimal(
            '5.5',
            $response->json('data.0.min_fact_qty')
        );

        $this->assertEquals(
            $before,
            $this->inventorySnapshot()
        );
    }

    public function test_can_delete_monitoring_settings(): void
    {
        $data = $this->fixture();

        $this->saveSettings(array_replace($data, [
            'is_monitored' => false,
            'analysis_days' => 90,
            'lead_time_days' => 21,
            'safety_days' => 10,
        ]));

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

        // Після видалення індивідуальних налаштувань
        // матеріал повертається до автоматичного моніторингу.
        $this->getJson(
            route('store.material-settings.index', [
                'storeId' => $data['store_id'],
            ])
        )
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', null)
            ->assertJsonPath('data.0.material_id', $data['material_id'])
            ->assertJsonPath('data.0.monitoring_mode', 'automatic')
            ->assertJsonPath('data.0.is_monitored', true)
            ->assertJsonPath('data.0.min_qty', null)
            ->assertJsonPath('data.0.min_fact_qty', null)
            ->assertJsonPath('data.0.min_uses_left', null)
            ->assertJsonPath('data.0.analysis_days', 30)
            ->assertJsonPath('data.0.lead_time_days', 7)
            ->assertJsonPath('data.0.safety_days', 3)
            ->assertJsonPath('summary.total', 1)
            ->assertJsonPath('summary.automatic', 1)
            ->assertJsonPath('summary.custom', 0)
            ->assertJsonPath('summary.excluded', 0);

        $this->assertSame(
            0,
            $this->settingsQuery($data)->count()
        );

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

    public function test_material_without_receipt_history_is_not_listed(): void
    {
        $this->createReportContext(['store-edit']);

        $payload = $this->createInvoicePayload();

        $storeId = (int) $payload['store_id'];

        $before = $this->inventorySnapshot();

        $this->getJson(
            route('store.material-settings.index', [
                'storeId' => $storeId,
            ])
        )
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('summary.total', 0)
            ->assertJsonPath('summary.automatic', 0)
            ->assertJsonPath('summary.custom', 0)
            ->assertJsonPath('summary.excluded', 0)
            ->assertJsonPath('pagination.current_page', 1)
            ->assertJsonPath('pagination.per_page', 25)
            ->assertJsonPath('pagination.total', 0)
            ->assertJsonPath('pagination.last_page', 1);

        $this->assertEquals(
            $before,
            $this->inventorySnapshot()
        );
    }

    public function test_can_filter_settings_by_material_id(): void
    {
        $data = $this->filtersFixture();
        $before = $this->inventorySnapshot();
        $beforeSettings = $this->settingsSnapshot();
        $url = route('store.material-settings.index', [
            'storeId' => $data['store_id'],
        ]);

        foreach (['automatic', 'custom', 'excluded'] as $mode) {
            $materialId = $data[$mode . '_id'];
            $response = $this->getJson($url . '?' . http_build_query([
                'material_id' => $materialId,
                'per_page' => 1,
            ]))
                ->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.material_id', $materialId)
                ->assertJsonPath('data.0.store_id', $data['store_id'])
                ->assertJsonPath('data.0.monitoring_mode', $mode)
                ->assertJsonPath('pagination.total', 1)
                ->assertJsonPath('pagination.last_page', 1)
                ->assertJsonPath('summary.total', 3)
                ->assertJsonPath('summary.automatic', 1)
                ->assertJsonPath('summary.custom', 1)
                ->assertJsonPath('summary.excluded', 1);

            if ($mode === 'automatic') {
                $response->assertJsonPath('data.0.id', null);
            } else {
                $this->assertNotNull($response->json('data.0.id'));
            }
        }

        $this->assertEquals($before, $this->inventorySnapshot());
        $this->assertEquals($beforeSettings, $this->settingsSnapshot());
    }

    public function test_material_id_filter_combines_with_other_filters(): void
    {
        $data = $this->filtersFixture();
        $before = $this->inventorySnapshot();
        $beforeSettings = $this->settingsSnapshot();
        $url = route('store.material-settings.index', [
            'storeId' => $data['store_id'],
        ]);
        $filters = [
            'material_id' => $data['custom_id'],
            'search' => $data['token'],
            'category_id' => $data['material_category_id'],
            'is_instrument' => 0,
            'monitoring_mode' => 'custom',
        ];

        $this->getJson($url . '?' . http_build_query($filters))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.material_id', $data['custom_id'])
            ->assertJsonPath('pagination.total', 1);

        foreach ([
            ['material_id' => $data['automatic_id']],
            ['search' => 'Alpha Composite'],
            ['category_id' => $data['instrument_category_id']],
            ['is_instrument' => 1],
            ['monitoring_mode' => 'excluded'],
        ] as $conflict) {
            $this->getJson($url . '?' . http_build_query(
                array_replace($filters, $conflict)
            ))
                ->assertOk()
                ->assertJsonCount(0, 'data')
                ->assertJsonPath('pagination.total', 0)
                ->assertJsonPath('summary.total', 3)
                ->assertJsonPath('summary.automatic', 1)
                ->assertJsonPath('summary.custom', 1)
                ->assertJsonPath('summary.excluded', 1);
        }

        $this->assertEquals($before, $this->inventorySnapshot());
        $this->assertEquals($beforeSettings, $this->settingsSnapshot());
    }

    public function test_nonexistent_material_id_returns_empty_result(): void
    {
        $data = $this->filtersFixture();
        $missingId = (int) DB::table(
            $this->clinicTable('materials')
        )->max('id') + 1;
        $before = $this->inventorySnapshot();
        $beforeSettings = $this->settingsSnapshot();
        $url = route('store.material-settings.index', [
            'storeId' => $data['store_id'],
        ]);

        $this->getJson($url . '?' . http_build_query([
            'material_id' => $missingId,
        ]))
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('pagination.total', 0)
            ->assertJsonPath('pagination.last_page', 1)
            ->assertJsonPath('summary.total', 3)
            ->assertJsonPath('summary.automatic', 1)
            ->assertJsonPath('summary.custom', 1)
            ->assertJsonPath('summary.excluded', 1);

        $this->assertEquals($before, $this->inventorySnapshot());
        $this->assertEquals($beforeSettings, $this->settingsSnapshot());
    }

    public function test_material_id_without_receipt_history_returns_empty_result(): void
    {
        $this->createReportContext(['store-edit']);
        $payload = $this->createInvoicePayload();
        $storeId = (int) $payload['store_id'];
        $materialId = (int) $payload['rows'][0]['product_id'];
        $before = $this->inventorySnapshot();
        $beforeSettings = $this->settingsSnapshot();
        $url = route('store.material-settings.index', [
            'storeId' => $storeId,
        ]);

        $this->getJson($url . '?' . http_build_query([
            'material_id' => $materialId,
        ]))
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('pagination.total', 0)
            ->assertJsonPath('summary.total', 0);

        $this->assertEquals($before, $this->inventorySnapshot());
        $this->assertEquals($beforeSettings, $this->settingsSnapshot());
    }

}
