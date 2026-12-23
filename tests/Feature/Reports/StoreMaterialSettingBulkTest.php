<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use Tests\Support\StoreReportTestCase;

class StoreMaterialSettingBulkTest extends StoreReportTestCase
{
    private function fixture(): array
    {
        $this->createReportContext(['store-edit']);

        $storeId = null;
        $materials = [];

        $definitions = [
            'automatic' => [
                'is_instrument' => false,
                'settings' => null,
            ],

            'custom' => [
                'is_instrument' => false,
                'settings' => [
                    'min_qty' => '1.0000',
                    'min_fact_qty' => '5.5000',
                    'min_uses_left' => null,
                    'is_monitored' => true,
                    'analysis_days' => 60,
                    'lead_time_days' => 14,
                    'safety_days' => 5,
                ],
            ],

            'excluded' => [
                'is_instrument' => true,
                'settings' => [
                    'min_qty' => null,
                    'min_fact_qty' => null,
                    'min_uses_left' => '5.0000',
                    'is_monitored' => false,
                    'analysis_days' => 90,
                    'lead_time_days' => 21,
                    'safety_days' => 10,
                ],
            ],
        ];

        foreach ($definitions as $mode => $definition) {
            $payload = $this->createInvoicePayload();

            $storeId ??= (int) $payload['store_id'];

            $materialId = (int) $payload['rows'][0]['product_id'];

            if ($definition['is_instrument']) {
                DB::table($this->clinicTable('materials'))
                    ->where('id', $materialId)
                    ->update([
                        'is_instrument' => true,
                        'expected_uses' => 20,
                        'weight' => 3,
                    ]);

                $payload['rows'][0]['quantity'] = 1;
                $payload['rows'][0]['fact_qty'] = 3;
                $payload['rows'][0]['pack_qty'] = 3;
                $payload['rows'][0]['price'] = 100;
            }

            $payload['store_id'] = $storeId;
            $payload['status'] = 'posted';

            $invoice = $this->saveInvoice($payload);

            $this->assertSame(
                'posted',
                $invoice->status
            );

            $this->assertTrue(
                DB::table($this->clinicTable('store_movements'))
                    ->where('store_id', $storeId)
                    ->where('material_id', $materialId)
                    ->where('direction', 1)
                    ->exists()
            );

            $materials[$mode] = $materialId;

            if ($definition['settings'] !== null) {
                $this->saveSettings(array_merge(
                    [
                        'store_id' => $storeId,
                        'material_id' => $materialId,
                    ],
                    $definition['settings']
                ));
            }
        }

        return [
            'store_id' => $storeId,
            'automatic_id' => $materials['automatic'],
            'custom_id' => $materials['custom'],
            'excluded_id' => $materials['excluded'],
        ];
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

    private function saveSettings(array $data): array
    {
        return $this->postJson(
            route('store.material-settings.save'),
            $data
        )
            ->assertOk()
            ->json('data');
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

    public function test_can_bulk_exclude_materials_from_monitoring(): void
    {
        $data = $this->fixture();

        $storeId = $data['store_id'];

        $automaticQuery = $this->settingsQuery(
            $storeId,
            $data['automatic_id']
        );

        $customQuery = $this->settingsQuery(
            $storeId,
            $data['custom_id']
        );

        $excludedQuery = $this->settingsQuery(
            $storeId,
            $data['excluded_id']
        );

        // Перевіряємо початковий стан.
        $this->assertSame(
            0,
            (clone $automaticQuery)->count()
        );

        $customBefore = (clone $customQuery)->sole();
        $excludedBefore = (clone $excludedQuery)->sole();

        $this->assertTrue(
            (bool) $customBefore->is_monitored
        );

        $this->assertFalse(
            (bool) $excludedBefore->is_monitored
        );

        $beforeInventory = $this->inventorySnapshot();

        // Зберігаємо налаштування всіх інших матеріалів.
        $otherSettingsBefore = DB::table(
            $this->clinicTable('store_material_settings')
        )
            ->where(function ($query) use ($data, $storeId) {
                $query
                    ->where('store_id', '<>', $storeId)
                    ->orWhereNotIn('material_id', [
                        $data['automatic_id'],
                        $data['custom_id'],
                        $data['excluded_id'],
                    ]);
            })
            ->orderBy('id')
            ->get()
            ->toArray();

        $this->travel(2)->seconds();

        // Масове виключення трьох матеріалів.
        $this->postJson(
            '/store/material-settings/bulk',
            [
                'store_id' => $storeId,
                'material_ids' => [
                    $data['automatic_id'],
                    $data['custom_id'],
                    $data['excluded_id'],
                ],
                'is_monitored' => false,
            ]
        )
            ->assertOk()
            ->assertJsonStructure([
                'message',
            ]);

        // 1. Автоматичний матеріал отримує налаштування
        // зі стандартними значеннями.
        $this->assertSame(
            1,
            (clone $automaticQuery)->count()
        );

        $automatic = (clone $automaticQuery)->sole();

        $this->assertFalse(
            (bool) $automatic->is_monitored
        );

        $this->assertNull($automatic->min_qty);
        $this->assertNull($automatic->min_fact_qty);
        $this->assertNull($automatic->min_uses_left);

        $this->assertEquals(30, $automatic->analysis_days);
        $this->assertEquals(7, $automatic->lead_time_days);
        $this->assertEquals(3, $automatic->safety_days);

        $this->assertNotNull($automatic->created_at);
        $this->assertNotNull($automatic->updated_at);

        // 2. Індивідуальні налаштування зберігаються.
        $this->assertSame(
            1,
            (clone $customQuery)->count()
        );

        $custom = (clone $customQuery)->sole();

        $this->assertFalse(
            (bool) $custom->is_monitored
        );

        $this->assertEquals(
            $customBefore->id,
            $custom->id
        );

        $this->assertSame(
            $customBefore->created_at,
            $custom->created_at
        );

        $this->assertGreaterThan(
            strtotime($customBefore->updated_at),
            strtotime($custom->updated_at)
        );

        $this->assertDecimal('1', $custom->min_qty);
        $this->assertDecimal('5.5', $custom->min_fact_qty);

        $this->assertNull($custom->min_uses_left);

        $this->assertEquals(60, $custom->analysis_days);
        $this->assertEquals(14, $custom->lead_time_days);
        $this->assertEquals(5, $custom->safety_days);

        // 3. Вже виключений матеріал не змінюється.
        $this->assertSame(
            1,
            (clone $excludedQuery)->count()
        );

        $excluded = (clone $excludedQuery)->sole();

        $this->assertEquals(
            $excludedBefore,
            $excluded
        );

        $this->assertFalse(
            (bool) $excluded->is_monitored
        );

        $this->assertDecimal(
            '5',
            $excluded->min_uses_left
        );

        $this->assertEquals(90, $excluded->analysis_days);
        $this->assertEquals(21, $excluded->lead_time_days);
        $this->assertEquals(10, $excluded->safety_days);

        // 4. GET повертає актуальний стан моніторингу.
        $response = $this->getJson(
            route('store.material-settings.index', [
                'storeId' => $storeId,
            ])
        )
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('summary.total', 3)
            ->assertJsonPath('summary.automatic', 0)
            ->assertJsonPath('summary.custom', 0)
            ->assertJsonPath('summary.excluded', 3)
            ->assertJsonPath('pagination.total', 3);

        $this->assertEqualsCanonicalizing(
            [
                $data['automatic_id'],
                $data['custom_id'],
                $data['excluded_id'],
            ],
            array_column(
                $response->json('data'),
                'material_id'
            )
        );

        foreach ($response->json('data') as $row) {
            $this->assertFalse($row['is_monitored']);

            $this->assertSame(
                'excluded',
                $row['monitoring_mode']
            );
        }

        // 5. Інші налаштування не змінюються.
        $otherSettingsAfter = DB::table(
            $this->clinicTable('store_material_settings')
        )
            ->where(function ($query) use ($data, $storeId) {
                $query
                    ->where('store_id', '<>', $storeId)
                    ->orWhereNotIn('material_id', [
                        $data['automatic_id'],
                        $data['custom_id'],
                        $data['excluded_id'],
                    ]);
            })
            ->orderBy('id')
            ->get()
            ->toArray();

        $this->assertEquals(
            $otherSettingsBefore,
            $otherSettingsAfter
        );

        // 6. Складські та фінансові дані не змінюються.
        $this->assertEquals(
            $beforeInventory,
            $this->inventorySnapshot()
        );
    }

    public function test_repeated_bulk_exclusion_is_idempotent(): void
    {
        $data = $this->fixture();

        $payload = [
            'store_id' => $data['store_id'],
            'material_ids' => [
                $data['automatic_id'],
                $data['custom_id'],
                $data['excluded_id'],
            ],
            'is_monitored' => false,
        ];

        $url = route('store.material-settings.bulk');

        $beforeInventory = $this->inventorySnapshot();

        // Перше масове виключення.
        $this->postJson($url, $payload)
            ->assertOk()
            ->assertJsonStructure(['message'])
            ->assertJsonPath('data.requested', 3)
            ->assertJsonPath('data.created', 1)
            ->assertJsonPath('data.updated', 1)
            ->assertJsonPath('data.unchanged', 1);

        $afterFirstRequest = $this->settingsSnapshot();

        // Змінюємо час, щоб виявити навіть зайве
        // оновлення updated_at.
        $this->travel(2)->seconds();

        // Повторний ідентичний запит.
        $this->postJson($url, $payload)
            ->assertOk()
            ->assertJsonPath('data.requested', 3)
            ->assertJsonPath('data.created', 0)
            ->assertJsonPath('data.updated', 0)
            ->assertJsonPath('data.unchanged', 3);

        // Жоден запис налаштувань не змінився.
        $this->assertEquals(
            $afterFirstRequest,
            $this->settingsSnapshot()
        );

        // Складські та фінансові дані незмінні.
        $this->assertEquals(
            $beforeInventory,
            $this->inventorySnapshot()
        );
    }

    public function test_can_bulk_restore_materials_monitoring(): void
    {
        $data = $this->fixture();

        $storeId = $data['store_id'];

        $automaticQuery = $this->settingsQuery(
            $storeId,
            $data['automatic_id']
        );

        $customQuery = $this->settingsQuery(
            $storeId,
            $data['custom_id']
        );

        $excludedQuery = $this->settingsQuery(
            $storeId,
            $data['excluded_id']
        );

        $this->assertSame(
            0,
            (clone $automaticQuery)->count()
        );

        $customBefore = (clone $customQuery)->sole();
        $excludedBefore = (clone $excludedQuery)->sole();

        $this->assertTrue((bool) $customBefore->is_monitored);
        $this->assertFalse((bool) $excludedBefore->is_monitored);

        $beforeInventory = $this->inventorySnapshot();

        $this->travel(2)->seconds();

        $payload = [
            'store_id' => $storeId,
            'material_ids' => [
                $data['automatic_id'],
                $data['custom_id'],
                $data['excluded_id'],
            ],
            'is_monitored' => true,
        ];

        $url = route('store.material-settings.bulk');

        $this->postJson($url, $payload)
            ->assertOk()
            ->assertJsonStructure(['message'])
            ->assertJsonPath('data.requested', 3)
            ->assertJsonPath('data.created', 0)
            ->assertJsonPath('data.updated', 1)
            ->assertJsonPath('data.unchanged', 2);

        // 1. Автоматичний моніторинг не створює запис.
        $this->assertSame(
            0,
            (clone $automaticQuery)->count()
        );

        // 2. Активні індивідуальні налаштування незмінні.
        $this->assertEquals(
            $customBefore,
            (clone $customQuery)->sole()
        );

        // 3. Виключений матеріал повертається до моніторингу.
        $this->assertSame(
            1,
            (clone $excludedQuery)->count()
        );

        $restored = (clone $excludedQuery)->sole();

        $this->assertTrue((bool) $restored->is_monitored);

        $this->assertEquals(
            $excludedBefore->id,
            $restored->id
        );

        $this->assertSame(
            $excludedBefore->created_at,
            $restored->created_at
        );

        $this->assertGreaterThan(
            strtotime($excludedBefore->updated_at),
            strtotime($restored->updated_at)
        );

        // Усі індивідуальні параметри збережені.
        $this->assertNull($restored->min_qty);
        $this->assertNull($restored->min_fact_qty);

        $this->assertDecimal(
            '5',
            $restored->min_uses_left
        );

        $this->assertEquals(90, $restored->analysis_days);
        $this->assertEquals(21, $restored->lead_time_days);
        $this->assertEquals(10, $restored->safety_days);

        // 4. GET повертає актуальні режими моніторингу.
        $response = $this->getJson(
            route('store.material-settings.index', [
                'storeId' => $storeId,
            ])
        )
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('summary.total', 3)
            ->assertJsonPath('summary.automatic', 1)
            ->assertJsonPath('summary.custom', 2)
            ->assertJsonPath('summary.excluded', 0)
            ->assertJsonPath('pagination.total', 3);

        $rows = collect($response->json('data'))
            ->keyBy('material_id');

        $this->assertSame(
            'automatic',
            $rows[$data['automatic_id']]['monitoring_mode']
        );

        $this->assertSame(
            'custom',
            $rows[$data['custom_id']]['monitoring_mode']
        );

        $this->assertSame(
            'custom',
            $rows[$data['excluded_id']]['monitoring_mode']
        );

        foreach ($rows as $row) {
            $this->assertTrue($row['is_monitored']);
        }

        // 5. Повторне відновлення є ідемпотентним.
        $afterRestore = $this->settingsSnapshot();

        $this->travel(2)->seconds();

        $this->postJson($url, $payload)
            ->assertOk()
            ->assertJsonPath('data.requested', 3)
            ->assertJsonPath('data.created', 0)
            ->assertJsonPath('data.updated', 0)
            ->assertJsonPath('data.unchanged', 3);

        $this->assertEquals(
            $afterRestore,
            $this->settingsSnapshot()
        );

        // 6. Складські та фінансові дані незмінні.
        $this->assertEquals(
            $beforeInventory,
            $this->inventorySnapshot()
        );
    }

    public function test_bulk_operation_is_atomic_when_material_has_no_receipt_history(): void
    {
        $data = $this->fixture();

        $storeId = $data['store_id'];

        // Створюємо матеріал без проведеного надходження.
        $payload = $this->createInvoicePayload();

        $invalidMaterialId = (int) $payload['rows'][0]['product_id'];

        $this->assertFalse(
            DB::table($this->clinicTable('store_movements'))
                ->where('store_id', $storeId)
                ->where('material_id', $invalidMaterialId)
                ->where('direction', 1)
                ->exists()
        );

        $beforeSettings = $this->settingsSnapshot();
        $beforeInventory = $this->inventorySnapshot();

        $url = route('store.material-settings.bulk');

        $this->travel(2)->seconds();

        // Перевіряємо обидва напрямки масової операції.
        foreach ([false, true] as $isMonitored) {
            $this->postJson($url, [
                'store_id' => $storeId,
                'material_ids' => [
                    $data['automatic_id'],
                    $data['custom_id'],
                    $data['excluded_id'],
                    $invalidMaterialId,
                ],
                'is_monitored' => $isMonitored,
            ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors([
                    'material_ids',
                ]);

            // Жодні налаштування не повинні змінитися.
            $this->assertEquals(
                $beforeSettings,
                $this->settingsSnapshot()
            );

            // Складські та фінансові дані незмінні.
            $this->assertEquals(
                $beforeInventory,
                $this->inventorySnapshot()
            );

            // Автоматичний матеріал залишається автоматичним.
            $this->assertSame(
                0,
                $this->settingsQuery(
                    $storeId,
                    $data['automatic_id']
                )->count()
            );

            // Для недопустимого матеріалу запис не створено.
            $this->assertSame(
                0,
                $this->settingsQuery(
                    $storeId,
                    $invalidMaterialId
                )->count()
            );
        }
    }

    public function test_automatic_monitoring_full_lifecycle(): void
    {
        $data = $this->fixture();

        $storeId = $data['store_id'];
        $materialId = $data['automatic_id'];

        $query = $this->settingsQuery(
            $storeId,
            $materialId
        );

        $bulkUrl = route('store.material-settings.bulk');

        $indexUrl = route('store.material-settings.index', [
            'storeId' => $storeId,
        ]);

        $payload = [
            'store_id' => $storeId,
            'material_ids' => [$materialId],
            'is_monitored' => false,
        ];

        $beforeInventory = $this->inventorySnapshot();
        $beforeSettings = $this->settingsSnapshot();

        // 1. Початковий стан — автоматичний моніторинг.
        $this->assertSame(0, (clone $query)->count());

        $this->getJson($indexUrl)
            ->assertOk()
            ->assertJsonPath('summary.automatic', 1)
            ->assertJsonPath('summary.custom', 1)
            ->assertJsonPath('summary.excluded', 1);

        // 2. Виключаємо автоматичний матеріал.
        $this->postJson($bulkUrl, $payload)
            ->assertOk()
            ->assertJsonPath('data.requested', 1)
            ->assertJsonPath('data.created', 1)
            ->assertJsonPath('data.updated', 0)
            ->assertJsonPath('data.unchanged', 0);

        $excluded = (clone $query)->sole();

        $this->assertFalse((bool) $excluded->is_monitored);

        $this->assertNull($excluded->min_qty);
        $this->assertNull($excluded->min_fact_qty);
        $this->assertNull($excluded->min_uses_left);

        $this->assertEquals(30, $excluded->analysis_days);
        $this->assertEquals(7, $excluded->lead_time_days);
        $this->assertEquals(3, $excluded->safety_days);

        $this->getJson($indexUrl)
            ->assertOk()
            ->assertJsonPath('summary.automatic', 0)
            ->assertJsonPath('summary.custom', 1)
            ->assertJsonPath('summary.excluded', 2);

        $this->travel(2)->seconds();

        // 3. Відновлюємо моніторинг.
        $payload['is_monitored'] = true;

        $this->postJson($bulkUrl, $payload)
            ->assertOk()
            ->assertJsonPath('data.requested', 1)
            ->assertJsonPath('data.created', 0)
            ->assertJsonPath('data.updated', 1)
            ->assertJsonPath('data.unchanged', 0);

        $restored = (clone $query)->sole();

        $this->assertTrue((bool) $restored->is_monitored);

        $this->assertEquals($excluded->id, $restored->id);

        $this->assertSame(
            $excluded->created_at,
            $restored->created_at
        );

        $this->assertGreaterThan(
            strtotime($excluded->updated_at),
            strtotime($restored->updated_at)
        );

        $this->assertNull($restored->min_qty);
        $this->assertNull($restored->min_fact_qty);
        $this->assertNull($restored->min_uses_left);

        $this->assertEquals(30, $restored->analysis_days);
        $this->assertEquals(7, $restored->lead_time_days);
        $this->assertEquals(3, $restored->safety_days);

        $response = $this->getJson($indexUrl)
            ->assertOk()
            ->assertJsonPath('summary.automatic', 0)
            ->assertJsonPath('summary.custom', 2)
            ->assertJsonPath('summary.excluded', 1);

        $row = collect($response->json('data'))
            ->firstWhere('material_id', $materialId);

        $this->assertNotNull($row);
        $this->assertSame('custom', $row['monitoring_mode']);
        $this->assertTrue($row['is_monitored']);

        // 4. Скидаємо налаштування до автоматичних.
        $this->deleteJson(
            route('store.material-settings.destroy', [
                'storeId' => $storeId,
                'materialId' => $materialId,
            ])
        )->assertOk();

        $this->assertSame(0, (clone $query)->count());

        $response = $this->getJson($indexUrl)
            ->assertOk()
            ->assertJsonPath('summary.automatic', 1)
            ->assertJsonPath('summary.custom', 1)
            ->assertJsonPath('summary.excluded', 1);

        $row = collect($response->json('data'))
            ->firstWhere('material_id', $materialId);

        $this->assertNotNull($row);
        $this->assertNull($row['id']);
        $this->assertSame('automatic', $row['monitoring_mode']);
        $this->assertTrue($row['is_monitored']);

        $this->assertEquals(30, $row['analysis_days']);
        $this->assertEquals(7, $row['lead_time_days']);
        $this->assertEquals(3, $row['safety_days']);

        // 5. Повернулися до початкового стану.
        $this->assertEquals(
            $beforeSettings,
            $this->settingsSnapshot()
        );

        $this->assertEquals(
            $beforeInventory,
            $this->inventorySnapshot()
        );
    }


    public function test_bulk_operation_does_not_affect_unselected_materials(): void
    {
        $data = $this->fixture();

        $storeId = $data['store_id'];

        $automaticQuery = $this->settingsQuery(
            $storeId,
            $data['automatic_id']
        );

        $customQuery = $this->settingsQuery(
            $storeId,
            $data['custom_id']
        );

        $excludedQuery = $this->settingsQuery(
            $storeId,
            $data['excluded_id']
        );

        $customBefore = (clone $customQuery)->sole();
        $excludedBefore = (clone $excludedQuery)->sole();

        $beforeInventory = $this->inventorySnapshot();

        $this->assertSame(
            0,
            (clone $automaticQuery)->count()
        );

        $url = route('store.material-settings.bulk');

        $this->travel(2)->seconds();

        // Виключаємо лише один вибраний матеріал.
        $this->postJson($url, [
            'store_id' => $storeId,
            'material_ids' => [$data['automatic_id']],
            'is_monitored' => false,
        ])
            ->assertOk()
            ->assertJsonPath('data.requested', 1)
            ->assertJsonPath('data.created', 1)
            ->assertJsonPath('data.updated', 0)
            ->assertJsonPath('data.unchanged', 0);

        $this->assertFalse(
            (bool) (clone $automaticQuery)->sole()->is_monitored
        );

        // Невибрані матеріали залишаються незмінними.
        $this->assertEquals(
            $customBefore,
            (clone $customQuery)->sole()
        );

        $this->assertEquals(
            $excludedBefore,
            (clone $excludedQuery)->sole()
        );

        $this->travel(2)->seconds();

        // Відновлюємо лише вибраний матеріал.
        $this->postJson($url, [
            'store_id' => $storeId,
            'material_ids' => [$data['automatic_id']],
            'is_monitored' => true,
        ])
            ->assertOk()
            ->assertJsonPath('data.requested', 1)
            ->assertJsonPath('data.created', 0)
            ->assertJsonPath('data.updated', 1)
            ->assertJsonPath('data.unchanged', 0);

        $this->assertTrue(
            (bool) (clone $automaticQuery)->sole()->is_monitored
        );

        // Повторно перевіряємо невибрані матеріали.
        $this->assertEquals(
            $customBefore,
            (clone $customQuery)->sole()
        );

        $this->assertEquals(
            $excludedBefore,
            (clone $excludedQuery)->sole()
        );

        $this->assertEquals(
            $beforeInventory,
            $this->inventorySnapshot()
        );
    }

    public function test_bulk_operation_does_not_affect_another_store(): void
    {
        $data = $this->fixture();

        $firstStoreId = $data['store_id'];
        $materialId = $data['automatic_id'];

        // Створюємо другий склад та реальне надходження
        // того самого матеріалу.
        $payload = $this->createInvoicePayload();

        $secondStoreId = (int) $payload['store_id'];

        $this->assertNotSame(
            $firstStoreId,
            $secondStoreId
        );

        $payload['rows'][0]['product_id'] = $materialId;
        $payload['status'] = 'posted';

        $invoice = $this->saveInvoice($payload);

        $this->assertSame('posted', $invoice->status);

        // Підтверджуємо історію надходжень на обох складах.
        foreach ([$firstStoreId, $secondStoreId] as $storeId) {
            $this->assertTrue(
                DB::table($this->clinicTable('store_movements'))
                    ->where('store_id', $storeId)
                    ->where('material_id', $materialId)
                    ->where('direction', 1)
                    ->exists()
            );
        }

        // Індивідуальні налаштування другого складу.
        $this->saveSettings([
            'store_id' => $secondStoreId,
            'material_id' => $materialId,
            'min_qty' => '2.0000',
            'min_fact_qty' => '15.5000',
            'min_uses_left' => null,
            'is_monitored' => true,
            'analysis_days' => 90,
            'lead_time_days' => 21,
            'safety_days' => 10,
        ]);

        $firstQuery = $this->settingsQuery(
            $firstStoreId,
            $materialId
        );

        $secondQuery = $this->settingsQuery(
            $secondStoreId,
            $materialId
        );

        $this->assertSame(
            0,
            (clone $firstQuery)->count()
        );

        $secondBefore = (clone $secondQuery)->sole();

        $this->assertTrue(
            (bool) $secondBefore->is_monitored
        );

        $beforeInventory = $this->inventorySnapshot();

        $url = route('store.material-settings.bulk');

        $this->travel(2)->seconds();

        // 1. Виключаємо матеріал лише на першому складі.
        $this->postJson($url, [
            'store_id' => $firstStoreId,
            'material_ids' => [$materialId],
            'is_monitored' => false,
        ])
            ->assertOk()
            ->assertJsonPath('data.requested', 1)
            ->assertJsonPath('data.created', 1)
            ->assertJsonPath('data.updated', 0)
            ->assertJsonPath('data.unchanged', 0);

        $this->assertFalse(
            (bool) (clone $firstQuery)->sole()->is_monitored
        );

        $this->assertEquals(
            $secondBefore,
            (clone $secondQuery)->sole()
        );

        $this->travel(2)->seconds();

        // 2. Відновлюємо моніторинг на першому складі.
        $this->postJson($url, [
            'store_id' => $firstStoreId,
            'material_ids' => [$materialId],
            'is_monitored' => true,
        ])
            ->assertOk()
            ->assertJsonPath('data.requested', 1)
            ->assertJsonPath('data.created', 0)
            ->assertJsonPath('data.updated', 1)
            ->assertJsonPath('data.unchanged', 0);

        $firstRestored = (clone $firstQuery)->sole();

        $this->assertTrue(
            (bool) $firstRestored->is_monitored
        );

        $this->assertEquals(
            $secondBefore,
            (clone $secondQuery)->sole()
        );

        $this->travel(2)->seconds();

        // 3. Виключаємо матеріал на другому складі.
        $this->postJson($url, [
            'store_id' => $secondStoreId,
            'material_ids' => [$materialId],
            'is_monitored' => false,
        ])
            ->assertOk()
            ->assertJsonPath('data.requested', 1)
            ->assertJsonPath('data.created', 0)
            ->assertJsonPath('data.updated', 1)
            ->assertJsonPath('data.unchanged', 0);

        $secondExcluded = (clone $secondQuery)->sole();

        $this->assertFalse(
            (bool) $secondExcluded->is_monitored
        );

        $this->assertEquals(
            $secondBefore->id,
            $secondExcluded->id
        );

        $this->assertSame(
            $secondBefore->created_at,
            $secondExcluded->created_at
        );

        $this->assertDecimal(
            '2',
            $secondExcluded->min_qty
        );

        $this->assertDecimal(
            '15.5',
            $secondExcluded->min_fact_qty
        );

        $this->assertNull($secondExcluded->min_uses_left);

        $this->assertEquals(90, $secondExcluded->analysis_days);
        $this->assertEquals(21, $secondExcluded->lead_time_days);
        $this->assertEquals(10, $secondExcluded->safety_days);

        // Перший склад не змінився.
        $this->assertEquals(
            $firstRestored,
            (clone $firstQuery)->sole()
        );

        // Складські та фінансові дані незмінні.
        $this->assertEquals(
            $beforeInventory,
            $this->inventorySnapshot()
        );
    }

    public function test_bulk_rejects_material_received_only_on_another_store(): void
    {
        $data = $this->fixture();

        $firstStoreId = $data['store_id'];

        // Реальне надходження матеріалу на інший склад.
        $payload = $this->createInvoicePayload();

        $secondStoreId = (int) $payload['store_id'];
        $materialId = (int) $payload['rows'][0]['product_id'];

        $this->assertNotSame(
            $firstStoreId,
            $secondStoreId
        );

        $payload['status'] = 'posted';

        $invoice = $this->saveInvoice($payload);

        $this->assertSame('posted', $invoice->status);

        $movements = DB::table(
            $this->clinicTable('store_movements')
        )
            ->where('material_id', $materialId)
            ->where('direction', 1);

        // Матеріал надходив на другий склад.
        $this->assertTrue(
            (clone $movements)
                ->where('store_id', $secondStoreId)
                ->exists()
        );

        // Але ніколи не надходив на перший.
        $this->assertFalse(
            (clone $movements)
                ->where('store_id', $firstStoreId)
                ->exists()
        );

        // Створюємо налаштування на другому складі.
        $this->saveSettings([
            'store_id' => $secondStoreId,
            'material_id' => $materialId,
            'min_qty' => '2.0000',
            'min_fact_qty' => '15.5000',
            'min_uses_left' => null,
            'is_monitored' => true,
            'analysis_days' => 90,
            'lead_time_days' => 21,
            'safety_days' => 10,
        ]);

        $beforeSettings = $this->settingsSnapshot();
        $beforeInventory = $this->inventorySnapshot();

        $url = route('store.material-settings.bulk');

        $this->travel(2)->seconds();

        // Обидві масові операції повинні бути відхилені.
        foreach ([false, true] as $isMonitored) {
            $this->postJson($url, [
                'store_id' => $firstStoreId,
                'material_ids' => [
                    $data['automatic_id'],
                    $data['custom_id'],
                    $data['excluded_id'],
                    $materialId,
                ],
                'is_monitored' => $isMonitored,
            ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors([
                    'material_ids',
                ]);

            // Жодних часткових змін.
            $this->assertEquals(
                $beforeSettings,
                $this->settingsSnapshot()
            );

            $this->assertEquals(
                $beforeInventory,
                $this->inventorySnapshot()
            );

            // Налаштування для чужої складської пари
            // не повинні створюватися.
            $this->assertSame(
                0,
                $this->settingsQuery(
                    $firstStoreId,
                    $materialId
                )->count()
            );
        }
    }
}