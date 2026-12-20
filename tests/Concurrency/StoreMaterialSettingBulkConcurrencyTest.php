<?php

declare(strict_types=1);

namespace Tests\Concurrency;

use Illuminate\Support\Facades\DB;
use Tests\Support\ConcurrencyProcessRunner;
use Tests\Support\StoreMaterialSettingConcurrencyTestCase;

final class StoreMaterialSettingBulkConcurrencyTest
    extends StoreMaterialSettingConcurrencyTestCase
{
    private const WORKER =
        'tests/Support/StoreMaterialSettingConcurrencyWorker.php';

    private function race(
        array $firstPayload,
        array $secondPayload
    ): array {
        $this->assertSame(0, DB::transactionLevel());

        $runner = new ConcurrencyProcessRunner();

        $success = false;

        try {
            DB::beginTransaction();

            DB::statement("SET LOCAL lock_timeout = '5s'");

            DB::statement(
                'LOCK TABLE '
                . $this->clinicTable('store_material_settings')
                . ' IN SHARE MODE'
            );

            $context = [
                'user' => $this->fixture['user_id'],
                'clinic' => $this->fixture['clinic_id'],
                'filial' => $this->fixture['filial_id'],
            ];

            $first = $runner->start(
                self::WORKER,
                array_merge($context, [
                    'payload' => $firstPayload,
                ])
            );

            $second = $runner->start(
                self::WORKER,
                array_merge($context, [
                    'payload' => $secondPayload,
                ])
            );

            $runner->waitUntilBlocked([
                $first,
                $second,
            ]);

            // Обидва процеси повинні чекати саме
            // на блокування нашої транзакції.
            DB::select('SELECT pg_stat_clear_snapshot()');

            $blocked = DB::selectOne(
                'SELECT COUNT(*) AS n
                 FROM pg_stat_activity
                 WHERE datname = current_database()
                   AND application_name IN (?, ?)
                   AND pg_backend_pid() = ANY(
                       pg_blocking_pids(pid)
                   )',
                [$first, $second]
            )->n;

            $this->assertSame(
                2,
                (int) $blocked,
                'Both workers must wait on the parent transaction.'
            );

            DB::commit();

            $results = $runner->collect();

            $this->assertCount(2, $results);

            $a = $results[$first];
            $b = $results[$second];

            $this->assertSame($first, $a['name']);
            $this->assertSame($second, $b['name']);

            $this->assertNotSame(
                $a['pid'],
                $b['pid']
            );

            foreach ([$a, $b] as $result) {
                $this->assertSame(
                    200,
                    $result['status'],
                    json_encode(
                        $result,
                        JSON_UNESCAPED_UNICODE
                    )
                );

                $this->assertArrayHasKey(
                    'data',
                    $result['body']
                );

                foreach ([
                             'requested',
                             'created',
                             'updated',
                             'unchanged',
                         ] as $key) {
                    $this->assertArrayHasKey(
                        $key,
                        $result['body']['data']
                    );

                    $this->assertIsInt(
                        $result['body']['data'][$key]
                    );
                }

                $data = $result['body']['data'];

                $this->assertSame(
                    $data['requested'],
                    $data['created']
                    + $data['updated']
                    + $data['unchanged']
                );
            }

            $success = true;

            return [
                $a['body']['data'],
                $b['body']['data'],
            ];
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            $runner->close($success);
        }
    }

    public function test_concurrent_exclusion_creates_only_one_setting(): void
    {
        $fixture = $this->createFixture();

        $materialId = $fixture['automatic_id'];

        $query = $this->settingsQuery($materialId);

        $this->assertSame(
            0,
            (clone $query)->count()
        );

        $customBefore = (array) $this->settingsQuery(
            $fixture['custom_id']
        )->sole();

        $excludedBefore = (array) $this->settingsQuery(
            $fixture['excluded_id']
        )->sole();

        $beforeInventory = $this->inventorySnapshot();

        $payload = [
            'store_id' => $fixture['store_id'],
            'material_ids' => [$materialId],
            'is_monitored' => false,
        ];

        [$first, $second] = $this->race(
            $payload,
            $payload
        );

        // Обидва запити обробили один матеріал.
        $this->assertSame(1, $first['requested']);
        $this->assertSame(1, $second['requested']);

        // Лише один запит створив запис.
        $this->assertSame(
            1,
            $first['created'] + $second['created']
        );

        $this->assertSame(
            0,
            $first['updated'] + $second['updated']
        );

        // Другий запит нічого не змінив.
        $this->assertSame(
            1,
            $first['unchanged'] + $second['unchanged']
        );

        // Дублікатів немає.
        $this->assertSame(
            1,
            (clone $query)->count()
        );

        $setting = (clone $query)->sole();

        $this->assertFalse(
            (bool) $setting->is_monitored
        );

        $this->assertNull($setting->min_qty);
        $this->assertNull($setting->min_fact_qty);
        $this->assertNull($setting->min_uses_left);

        $this->assertSame(
            30,
            (int) $setting->analysis_days
        );

        $this->assertSame(
            7,
            (int) $setting->lead_time_days
        );

        $this->assertSame(
            3,
            (int) $setting->safety_days
        );

        $this->assertNotNull($setting->created_at);
        $this->assertNotNull($setting->updated_at);

        // Інші налаштування не змінилися.
        $this->assertSame(
            $customBefore,
            (array) $this->settingsQuery(
                $fixture['custom_id']
            )->sole()
        );

        $this->assertSame(
            $excludedBefore,
            (array) $this->settingsQuery(
                $fixture['excluded_id']
            )->sole()
        );

        // Складські та фінансові дані незмінні.
        $this->assertSame(
            $beforeInventory,
            $this->inventorySnapshot()
        );

        // API повертає актуальні режими моніторингу.
        $this->getJson(
            route('store.material-settings.index', [
                'storeId' => $fixture['store_id'],
            ])
        )
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('summary.total', 3)
            ->assertJsonPath('summary.automatic', 0)
            ->assertJsonPath('summary.custom', 1)
            ->assertJsonPath('summary.excluded', 2);
    }


    public function test_concurrent_restore_updates_setting_only_once(): void
    {
        $fixture = $this->createFixture();

        $materialId = $fixture['excluded_id'];

        $query = $this->settingsQuery($materialId);

        $before = (array) (clone $query)->sole();

        $this->assertFalse((bool) $before['is_monitored']);

        $automaticQuery = $this->settingsQuery(
            $fixture['automatic_id']
        );

        $this->assertSame(0, (clone $automaticQuery)->count());

        $customBefore = (array) $this->settingsQuery(
            $fixture['custom_id']
        )->sole();

        $beforeInventory = $this->inventorySnapshot();

        $payload = [
            'store_id' => $fixture['store_id'],
            'material_ids' => [$materialId],
            'is_monitored' => true,
        ];

        [$first, $second] = $this->race(
            $payload,
            $payload
        );

        // Обидва запити обробили один матеріал.
        $this->assertSame(1, $first['requested']);
        $this->assertSame(1, $second['requested']);

        // Нові налаштування не створюються.
        $this->assertSame(0, $first['created']);
        $this->assertSame(0, $second['created']);

        // Лише один запит змінює стан моніторингу.
        $this->assertSame(
            1,
            $first['updated'] + $second['updated']
        );

        // Другий запит нічого не змінює.
        $this->assertSame(
            1,
            $first['unchanged'] + $second['unchanged']
        );

        $this->assertSame(
            1,
            (clone $query)->count()
        );

        $after = (array) (clone $query)->sole();

        $this->assertTrue((bool) $after['is_monitored']);
        $this->assertNotNull($after['updated_at']);

        // Змінюються лише стан моніторингу та updated_at.
        $expected = $before;

        $expected['is_monitored'] = true;
        $expected['updated_at'] = $after['updated_at'];

        $this->assertSame($expected, $after);

        // Автоматичний матеріал залишається автоматичним.
        $this->assertSame(
            0,
            (clone $automaticQuery)->count()
        );

        // Індивідуальні налаштування іншого матеріалу незмінні.
        $this->assertSame(
            $customBefore,
            (array) $this->settingsQuery(
                $fixture['custom_id']
            )->sole()
        );

        // Складські та фінансові дані незмінні.
        $this->assertSame(
            $beforeInventory,
            $this->inventorySnapshot()
        );

        // API повертає актуальні режими моніторингу.
        $this->getJson(
            route('store.material-settings.index', [
                'storeId' => $fixture['store_id'],
            ])
        )
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('summary.total', 3)
            ->assertJsonPath('summary.automatic', 1)
            ->assertJsonPath('summary.custom', 2)
            ->assertJsonPath('summary.excluded', 0);
    }


    public function test_concurrent_exclusion_and_restore(): void
    {
        $fixture = $this->createFixture();

        $materialId = $fixture['custom_id'];

        $query = $this->settingsQuery($materialId);

        $before = (array) (clone $query)->sole();

        $this->assertTrue((bool) $before['is_monitored']);

        $automaticQuery = $this->settingsQuery(
            $fixture['automatic_id']
        );

        $this->assertSame(0, (clone $automaticQuery)->count());

        $excludedBefore = (array) $this->settingsQuery(
            $fixture['excluded_id']
        )->sole();

        $beforeInventory = $this->inventorySnapshot();

        $excludePayload = [
            'store_id' => $fixture['store_id'],
            'material_ids' => [$materialId],
            'is_monitored' => false,
        ];

        $restorePayload = [
            'store_id' => $fixture['store_id'],
            'material_ids' => [$materialId],
            'is_monitored' => true,
        ];

        [$exclude, $restore] = $this->race(
            $excludePayload,
            $restorePayload
        );

        $this->assertSame(1, $exclude['requested']);
        $this->assertSame(1, $restore['requested']);

        // Нові записи не створюються.
        $this->assertSame(0, $exclude['created']);
        $this->assertSame(0, $restore['created']);

        // Виключення обов'язково змінює активний стан.
        $this->assertSame(1, $exclude['updated']);
        $this->assertSame(0, $exclude['unchanged']);

        $this->assertSame(1, (clone $query)->count());

        $after = (array) (clone $query)->sole();

        $isMonitored = (bool) $after['is_monitored'];

        if ($isMonitored) {
            // Спочатку виключення, потім відновлення.
            $this->assertSame(1, $restore['updated']);
            $this->assertSame(0, $restore['unchanged']);
        } else {
            // Спочатку відновлення активного матеріалу,
            // потім виключення.
            $this->assertSame(0, $restore['updated']);
            $this->assertSame(1, $restore['unchanged']);
        }

        // Індивідуальні параметри залишаються незмінними.
        $expected = $before;

        $expected['is_monitored'] = $isMonitored;
        $expected['updated_at'] = $after['updated_at'];

        $this->assertNotNull($after['updated_at']);
        $this->assertSame($expected, $after);

        // Інші матеріали не змінюються.
        $this->assertSame(
            0,
            (clone $automaticQuery)->count()
        );

        $this->assertSame(
            $excludedBefore,
            (array) $this->settingsQuery(
                $fixture['excluded_id']
            )->sole()
        );

        // Складські та фінансові дані незмінні.
        $this->assertSame(
            $beforeInventory,
            $this->inventorySnapshot()
        );

        $response = $this->getJson(
            route('store.material-settings.index', [
                'storeId' => $fixture['store_id'],
            ])
        )
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('summary.total', 3)
            ->assertJsonPath('summary.automatic', 1)
            ->assertJsonPath(
                'summary.custom',
                $isMonitored ? 1 : 0
            )
            ->assertJsonPath(
                'summary.excluded',
                $isMonitored ? 1 : 2
            );

        $row = collect($response->json('data'))
            ->firstWhere('material_id', $materialId);

        $this->assertNotNull($row);

        $this->assertSame(
            $isMonitored,
            $row['is_monitored']
        );

        $this->assertSame(
            $isMonitored ? 'custom' : 'excluded',
            $row['monitoring_mode']
        );
    }


    public function test_concurrent_exclusion_with_overlapping_materials(): void
    {
        $fixture = $this->createFixture();

        $automaticQuery = $this->settingsQuery(
            $fixture['automatic_id']
        );

        $customQuery = $this->settingsQuery(
            $fixture['custom_id']
        );

        $excludedQuery = $this->settingsQuery(
            $fixture['excluded_id']
        );

        $this->assertSame(
            0,
            (clone $automaticQuery)->count()
        );

        $customBefore = (array) (clone $customQuery)->sole();
        $excludedBefore = (array) (clone $excludedQuery)->sole();

        $this->assertTrue((bool) $customBefore['is_monitored']);
        $this->assertFalse((bool) $excludedBefore['is_monitored']);

        $beforeInventory = $this->inventorySnapshot();

        $firstPayload = [
            'store_id' => $fixture['store_id'],
            'material_ids' => [
                $fixture['automatic_id'],
                $fixture['custom_id'],
            ],
            'is_monitored' => false,
        ];

        $secondPayload = [
            'store_id' => $fixture['store_id'],
            'material_ids' => [
                $fixture['custom_id'],
                $fixture['excluded_id'],
            ],
            'is_monitored' => false,
        ];

        [$first, $second] = $this->race(
            $firstPayload,
            $secondPayload
        );

        // Кожен запит обробив два матеріали.
        $this->assertSame(2, $first['requested']);
        $this->assertSame(2, $second['requested']);

        // Автоматичний матеріал є лише в першому запиті.
        $this->assertSame(1, $first['created']);
        $this->assertSame(0, $second['created']);

        // Спільний матеріал оновлюється лише один раз.
        $this->assertSame(
            1,
            $first['updated'] + $second['updated']
        );

        $this->assertSame(
            2,
            $first['unchanged'] + $second['unchanged']
        );

        // Перевіряємо відсутність дублікатів.
        foreach ([
                     $automaticQuery,
                     $customQuery,
                     $excludedQuery,
                 ] as $query) {
            $this->assertSame(
                1,
                (clone $query)->count()
            );
        }

        // Автоматичний матеріал отримав стандартні
        // налаштування виключеного моніторингу.
        $automatic = (clone $automaticQuery)->sole();

        $this->assertFalse((bool) $automatic->is_monitored);

        $this->assertNull($automatic->min_qty);
        $this->assertNull($automatic->min_fact_qty);
        $this->assertNull($automatic->min_uses_left);

        $this->assertSame(30, (int) $automatic->analysis_days);
        $this->assertSame(7, (int) $automatic->lead_time_days);
        $this->assertSame(3, (int) $automatic->safety_days);

        $this->assertNotNull($automatic->created_at);
        $this->assertNotNull($automatic->updated_at);

        // Індивідуальні налаштування збережені.
        $customAfter = (array) (clone $customQuery)->sole();

        $this->assertFalse((bool) $customAfter['is_monitored']);
        $this->assertNotNull($customAfter['updated_at']);

        $expected = $customBefore;

        $expected['is_monitored'] = false;
        $expected['updated_at'] = $customAfter['updated_at'];

        $this->assertSame($expected, $customAfter);

        // Раніше виключений матеріал не змінюється.
        $this->assertSame(
            $excludedBefore,
            (array) (clone $excludedQuery)->sole()
        );

        // Складські та фінансові дані незмінні.
        $this->assertSame(
            $beforeInventory,
            $this->inventorySnapshot()
        );

        // API повертає три виключені матеріали.
        $response = $this->getJson(
            route('store.material-settings.index', [
                'storeId' => $fixture['store_id'],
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
            $fixture['material_ids'],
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
    }


    public function test_concurrent_exclusion_with_reversed_material_order(): void
    {
        $fixture = $this->createFixture();

        $automaticQuery = $this->settingsQuery(
            $fixture['automatic_id']
        );

        $customQuery = $this->settingsQuery(
            $fixture['custom_id']
        );

        $excludedQuery = $this->settingsQuery(
            $fixture['excluded_id']
        );

        $this->assertSame(
            0,
            (clone $automaticQuery)->count()
        );

        $customBefore = (array) (clone $customQuery)->sole();
        $excludedBefore = (array) (clone $excludedQuery)->sole();

        $this->assertTrue((bool) $customBefore['is_monitored']);
        $this->assertFalse((bool) $excludedBefore['is_monitored']);

        $beforeInventory = $this->inventorySnapshot();

        $materialIds = $fixture['material_ids'];

        sort($materialIds, SORT_NUMERIC);

        $reversedIds = array_reverse($materialIds);

        $this->assertNotSame(
            $materialIds,
            $reversedIds
        );

        $firstPayload = [
            'store_id' => $fixture['store_id'],
            'material_ids' => $materialIds,
            'is_monitored' => false,
        ];

        $secondPayload = [
            'store_id' => $fixture['store_id'],
            'material_ids' => $reversedIds,
            'is_monitored' => false,
        ];

        [$first, $second] = $this->race(
            $firstPayload,
            $secondPayload
        );

        // Обидва запити успішно обробили три матеріали.
        $this->assertSame(3, $first['requested']);
        $this->assertSame(3, $second['requested']);

        // Один автоматичний матеріал створює один запис.
        $this->assertSame(
            1,
            $first['created'] + $second['created']
        );

        // Індивідуальний матеріал оновлюється один раз.
        $this->assertSame(
            1,
            $first['updated'] + $second['updated']
        );

        // Решта операцій не змінює налаштування.
        $this->assertSame(
            4,
            $first['unchanged'] + $second['unchanged']
        );

        foreach ([
                     $automaticQuery,
                     $customQuery,
                     $excludedQuery,
                 ] as $query) {
            $this->assertSame(
                1,
                (clone $query)->count()
            );
        }

        // Автоматичний матеріал отримав стандартні
        // налаштування виключеного моніторингу.
        $automatic = (clone $automaticQuery)->sole();

        $this->assertFalse((bool) $automatic->is_monitored);

        $this->assertNull($automatic->min_qty);
        $this->assertNull($automatic->min_fact_qty);
        $this->assertNull($automatic->min_uses_left);

        $this->assertSame(30, (int) $automatic->analysis_days);
        $this->assertSame(7, (int) $automatic->lead_time_days);
        $this->assertSame(3, (int) $automatic->safety_days);

        $this->assertNotNull($automatic->created_at);
        $this->assertNotNull($automatic->updated_at);

        // Індивідуальні параметри не втрачені.
        $customAfter = (array) (clone $customQuery)->sole();

        $this->assertFalse((bool) $customAfter['is_monitored']);
        $this->assertNotNull($customAfter['updated_at']);

        $expected = $customBefore;

        $expected['is_monitored'] = false;
        $expected['updated_at'] = $customAfter['updated_at'];

        $this->assertSame($expected, $customAfter);

        // Раніше виключений матеріал не змінюється.
        $this->assertSame(
            $excludedBefore,
            (array) (clone $excludedQuery)->sole()
        );

        // Складські та фінансові дані незмінні.
        $this->assertSame(
            $beforeInventory,
            $this->inventorySnapshot()
        );

        $response = $this->getJson(
            route('store.material-settings.index', [
                'storeId' => $fixture['store_id'],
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
            $materialIds,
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
    }


}
