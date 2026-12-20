<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use Tests\Support\StoreReportTestCase;

class StoreHistoricalIsolationTest extends StoreReportTestCase
{
    private const DATE_BEFORE = '2026-01-14';
    private const REPORT_DATE = '2026-01-15';
    private const DATE_AFTER = '2026-01-16';

    private const TABLES = [
        'stores',
        'materials',
        'material_categories',
        'units',
        'suppliers',
        'store_balances',
        'store_batches',
        'store_movements',
    ];

    private function createSecondSchema(): string
    {
        $this->assertSame(
            'dentalcare_test',
            DB::selectOne(
                'SELECT current_database() AS name'
            )->name
        );

        $this->assertGreaterThan(
            0,
            DB::transactionLevel()
        );

        $schema = 'clinic_2';

        $this->assertNotSame(
            $this->clinicSchema(),
            $schema
        );

        DB::statement("CREATE SCHEMA {$schema}");

        foreach (self::TABLES as $table) {
            DB::statement("
                CREATE TABLE {$schema}.{$table}
                (LIKE clinic_1.{$table} INCLUDING ALL)
            ");
        }

        return $schema;
    }

    private function batchesReport(
        string $schema,
        int $storeId,
        ?string $asOf = null
    ): array {
        $result = DB::selectOne(
            'SELECT core.get_store_batches_report(
            CAST(? AS text),
            CAST(? AS bigint),
            CAST(? AS date),
            NULL::bigint,
            NULL::text,
            NULL::boolean,
            NULL::bigint,
            NULL::text,
            false,
            1,
            100
        ) AS report',
            [
                $schema,
                $storeId,
                $asOf,
            ]
        );

        return json_decode(
            $result->report,
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    }

    private function assertBatchesIsolation(
        array $fixture,
        ?string $asOf = null
    ): void {
        $cases = [
            [
                $fixture['first_schema'],
                $fixture['first_name'],
                2,
                20,
                200,
            ],
            [
                $fixture['second_schema'],
                $fixture['second_name'],
                5,
                50,
                900,
            ],
        ];

        foreach ($cases as [
                 $schema,
                 $name,
                 $qty,
                 $factQty,
                 $cost,
        ]) {
            $report = $this->batchesReport(
                $schema,
                $fixture['store_id'],
                $asOf
            );

            $this->assertCount(1, $report['data']);

            $batch = $report['data'][0];

            $this->assertEquals(
                $fixture['store_id'],
                $batch['store_id']
            );

            $this->assertEquals(
                $fixture['material_id'],
                $batch['material_id']
            );

            $this->assertEquals(
                $fixture['batch_id'],
                $batch['batch_id']
            );

            $this->assertSame(
                $name,
                $batch['material_name']
            );

            $this->assertEquals($qty, $batch['qty']);
            $this->assertEquals($qty, $batch['qty_left']);

            $this->assertEquals($factQty, $batch['fact_qty']);
            $this->assertEquals($factQty, $batch['fact_qty_left']);

            $this->assertEquals($cost, $batch['cost_total']);
            $this->assertEquals($cost, $batch['cost_left']);

            $this->assertTrue($batch['is_active']);

            $summary = $report['summary'];

            $this->assertEquals(1, $summary['batches_count']);
            $this->assertEquals(1, $summary['materials_count']);
            $this->assertEquals(1, $summary['active_batches_count']);
            $this->assertEquals(0, $summary['zero_batches_count']);

            $this->assertEquals($cost, $summary['initial_cost_total']);
            $this->assertEquals($cost, $summary['cost_total']);

            $this->assertEquals(
                1,
                $report['pagination']['total']
            );
        }
    }

    public function test_current_batches_are_isolated_between_clinics(): void
    {
        $fixture = $this->createIsolationFixture();

        $this->assertBatchesIsolation($fixture);
    }

    public function test_historical_batches_are_isolated_between_clinics(): void
    {
        $fixture = $this->createIsolationFixture();

        $this->assertBatchesIsolation(
            $fixture,
            self::REPORT_DATE
        );

        $this->assertBatchesIsolation(
            $fixture,
            self::DATE_AFTER
        );
    }

    public function test_batches_before_receipt_are_empty_in_both_clinics(): void
    {
        $fixture = $this->createIsolationFixture();

        foreach ([
                     $fixture['first_schema'],
                     $fixture['second_schema'],
                 ] as $schema) {
            $report = $this->batchesReport(
                $schema,
                $fixture['store_id'],
                self::DATE_BEFORE
            );

            $this->assertSame([], $report['data']);

            $this->assertEquals(
                0,
                $report['summary']['batches_count']
            );

            $this->assertEquals(
                0,
                $report['summary']['cost_total']
            );

            $this->assertEquals(
                0,
                $report['pagination']['total']
            );
        }
    }

    public function test_batches_report_uses_explicit_schema(): void
    {
        $fixture = $this->createIsolationFixture();

        $originalSearchPath = DB::selectOne(
            'SHOW search_path'
        )->search_path;

        try {
            foreach ([
                         $fixture['first_schema'],
                         $fixture['second_schema'],
                     ] as $schema) {
                DB::selectOne(
                    "SELECT set_config('search_path', ?, false)",
                    [$schema . ', public, core']
                );

                $before = DB::selectOne(
                    'SHOW search_path'
                )->search_path;

                $this->assertBatchesIsolation($fixture);

                $this->assertBatchesIsolation(
                    $fixture,
                    self::REPORT_DATE
                );

                $after = DB::selectOne(
                    'SHOW search_path'
                )->search_path;

                $this->assertSame($before, $after);
            }
        } finally {
            DB::selectOne(
                "SELECT set_config('search_path', ?, false)",
                [$originalSearchPath]
            );
        }
    }

    private function createIsolationFixture(): array
    {
        $this->createReportContext();

        $payload = $this->createPostedInvoice();

        $firstSchema = $this->clinicSchema();
        $secondSchema = $this->createSecondSchema();

        $storeId = (int) $payload['store_id'];
        $materialId = (int) $payload['rows'][0]['product_id'];

        // Получаем реальную партию проведённого приходника.
        $batch = DB::table("{$firstSchema}.store_batches")
            ->where('store_id', $storeId)
            ->where('material_id', $materialId)
            ->sole();

        $batchId = (int) $batch->id;

        $firstMovements = DB::table(
            "{$firstSchema}.store_movements"
        )
            ->where('store_id', $storeId)
            ->where('material_id', $materialId)
            ->where('batch_id', $batchId);

        $this->assertSame(
            1,
            (clone $firstMovements)->count()
        );

        // Фиксируем дату только внутри тестовой транзакции.
        $firstMovements->update([
            'created_at' => self::REPORT_DATE . ' 10:00:00',
        ]);

        // Копируем справочники.
        foreach ([
                     'material_categories',
                     'units',
                     'suppliers',
                 ] as $table) {
            DB::statement("
        INSERT INTO {$secondSchema}.{$table}
        SELECT *
        FROM {$firstSchema}.{$table}
    ");
        }

        // Одинаковые ID склада и материала.
        foreach ([
                     'stores' => $storeId,
                     'materials' => $materialId,
                 ] as $table => $id) {
            DB::statement("
                INSERT INTO {$secondSchema}.{$table}
                SELECT *
                FROM {$firstSchema}.{$table}
                WHERE id = ?
            ", [$id]);
        }

        // Одинаковые ID партий и движений.
        foreach ([
                     'store_balances',
                     'store_batches',
                     'store_movements',
                 ] as $table) {
            DB::statement("
                INSERT INTO {$secondSchema}.{$table}
                SELECT *
                FROM {$firstSchema}.{$table}
                WHERE store_id = ?
                  AND material_id = ?
            ", [$storeId, $materialId]);
        }

        $firstName = DB::table("{$firstSchema}.materials")
            ->where('id', $materialId)
            ->value('name');

        // Данные второй клиники отличаются.
        DB::table("{$secondSchema}.stores")
            ->where('id', $storeId)
            ->update([
                'clinic_id' => 2,
                'name' => 'Second Clinic Warehouse',
            ]);

        DB::table("{$secondSchema}.materials")
            ->where('id', $materialId)
            ->update([
                'name' => 'Second Clinic Historical Material',
            ]);

        DB::table("{$secondSchema}.store_balances")
            ->where('store_id', $storeId)
            ->where('material_id', $materialId)
            ->update([
                'qty' => 5,
                'fact_qty' => 50,
            ]);

        DB::table("{$secondSchema}.store_batches")
            ->where('id', $batchId)
            ->update([
                'qty' => 5,
                'qty_left' => 5,
                'fact_qty' => 50,
                'fact_qty_left' => 50,
                'price_per_unit' => 18,
                'cost_total' => 900,
                'cost_left' => 900,
            ]);

        DB::table("{$secondSchema}.store_movements")
            ->where('store_id', $storeId)
            ->where('material_id', $materialId)
            ->where('batch_id', $batchId)
            ->update([
                'qty' => 5,
                'fact_qty' => 50,
                'uses_qty' => 0,
                'price_per_unit' => 18,
                'cost_amount' => 900,
                'created_at' => self::REPORT_DATE . ' 11:00:00',
            ]);

        return [
            'first_schema' => $firstSchema,
            'second_schema' => $secondSchema,
            'store_id' => $storeId,
            'material_id' => $materialId,
            'batch_id' => $batchId,
            'first_name' => $firstName,
            'second_name' => 'Second Clinic Historical Material',
        ];
    }

    private function historical(
        string $schema,
        int $storeId,
        string $date = self::REPORT_DATE
    ): array {
        return DB::select(
            '
                SELECT *
                FROM core.get_store_balances_at_date(
                    CAST(? AS text),
                    CAST(? AS bigint),
                    CAST(? AS date)
                )
                ORDER BY material_id
            ',
            [$schema, $storeId, $date]
        );
    }

    private function turnover(
        string $schema,
        int $storeId,
        string $from = self::REPORT_DATE,
        string $to = self::REPORT_DATE
    ): array {
        return DB::select(
            '
                SELECT *
                FROM core.get_store_turnover_core(
                    CAST(? AS text),
                    CAST(? AS bigint),
                    CAST(? AS date),
                    CAST(? AS date)
                )
                ORDER BY material_id, batch_id
            ',
            [$schema, $storeId, $from, $to]
        );
    }

    private function assertDecimal(
        string $expected,
        mixed $actual,
        int $scale = 2
    ): void {
        $this->assertNotNull($actual);

        $this->assertSame(
            0,
            bccomp(
                (string) $actual,
                $expected,
                $scale
            ),
            "Expected {$expected}, got {$actual}"
        );
    }

    private function assertHistoricalRow(
        array $rows,
        array $fixture,
        string $name,
        string $qty,
        string $factQty,
        string $cost
    ): void {
        $this->assertCount(1, $rows);

        $row = $rows[0];

        $this->assertSame(
            $fixture['store_id'],
            (int) $row->store_id
        );

        $this->assertSame(
            $fixture['material_id'],
            (int) $row->material_id
        );

        $this->assertSame(
            $name,
            $row->material_name
        );

        $this->assertDecimal($qty, $row->qty, 4);
        $this->assertDecimal($factQty, $row->fact_qty, 4);
        $this->assertDecimal('0', $row->uses_left, 4);
        $this->assertDecimal($cost, $row->cost_left);

        $this->assertSame(
            1,
            (int) $row->batches_count
        );
    }

    private function assertTurnoverRow(
        array $rows,
        array $fixture,
        string $qty,
        string $factQty,
        string $cost
    ): void {
        $this->assertCount(1, $rows);

        $row = $rows[0];

        $this->assertSame(
            $fixture['store_id'],
            (int) $row->store_id
        );

        $this->assertSame(
            $fixture['material_id'],
            (int) $row->material_id
        );

        $this->assertSame(
            $fixture['batch_id'],
            (int) $row->batch_id
        );

        foreach ([
                     'qty' => [$qty, 4],
                     'fact_qty' => [$factQty, 4],
                     'uses' => ['0', 4],
                     'cost' => [$cost, 2],
                 ] as $metric => [$expected, $scale]) {
            $this->assertDecimal(
                '0',
                $row->{"opening_{$metric}"},
                $scale
            );

            $this->assertDecimal(
                $expected,
                $row->{"income_{$metric}"},
                $scale
            );

            $this->assertDecimal(
                '0',
                $row->{"outcome_{$metric}"},
                $scale
            );

            $this->assertDecimal(
                $expected,
                $row->{"closing_{$metric}"},
                $scale
            );
        }
    }

    private function schemaSnapshot(
        string $schema
    ): array {
        $snapshot = [];

        foreach (self::TABLES as $table) {
            $query = DB::table("{$schema}.{$table}");

            if ($table === 'store_balances') {
                $query->orderBy('store_id')
                    ->orderBy('material_id');
            } else {
                $query->orderBy('id');
            }

            $snapshot[$table] = $query->get()
                ->map(fn ($row) => (array) $row)
                ->all();
        }

        return $snapshot;
    }

    public function test_turnover_isolates_clinic_schemas(): void
    {
        $fixture = $this->createIsolationFixture();

        $first = $this->turnover(
            $fixture['first_schema'],
            $fixture['store_id']
        );

        $second = $this->turnover(
            $fixture['second_schema'],
            $fixture['store_id']
        );

        $this->assertTurnoverRow(
            $first,
            $fixture,
            '2',
            '20',
            '200.00'
        );

        $this->assertTurnoverRow(
            $second,
            $fixture,
            '5',
            '50',
            '900.00'
        );
    }

    public function test_historical_balances_isolate_clinic_schemas(): void
    {
        $fixture = $this->createIsolationFixture();

        $first = $this->historical(
            $fixture['first_schema'],
            $fixture['store_id']
        );

        $second = $this->historical(
            $fixture['second_schema'],
            $fixture['store_id']
        );

        $this->assertHistoricalRow(
            $first,
            $fixture,
            $fixture['first_name'],
            '2',
            '20',
            '200.00'
        );

        $this->assertHistoricalRow(
            $second,
            $fixture,
            $fixture['second_name'],
            '5',
            '50',
            '900.00'
        );
    }

    public function test_reports_do_not_depend_on_search_path(): void
    {
        $fixture = $this->createIsolationFixture();

        $originalSearchPath = DB::selectOne(
            'SHOW search_path'
        )->search_path;

        try {
            foreach ([
                         $fixture['first_schema'],
                         $fixture['second_schema'],
                     ] as $searchSchema) {
                DB::selectOne(
                    "SELECT set_config('search_path', ?, false)",
                    [$searchSchema . ', public, core']
                );

                $expectedSearchPath = DB::selectOne(
                    'SHOW search_path'
                )->search_path;

                $this->assertHistoricalRow(
                    $this->historical(
                        $fixture['first_schema'],
                        $fixture['store_id']
                    ),
                    $fixture,
                    $fixture['first_name'],
                    '2',
                    '20',
                    '200.00'
                );

                $this->assertHistoricalRow(
                    $this->historical(
                        $fixture['second_schema'],
                        $fixture['store_id']
                    ),
                    $fixture,
                    $fixture['second_name'],
                    '5',
                    '50',
                    '900.00'
                );

                $this->assertTurnoverRow(
                    $this->turnover(
                        $fixture['first_schema'],
                        $fixture['store_id']
                    ),
                    $fixture,
                    '2',
                    '20',
                    '200.00'
                );

                $this->assertTurnoverRow(
                    $this->turnover(
                        $fixture['second_schema'],
                        $fixture['store_id']
                    ),
                    $fixture,
                    '5',
                    '50',
                    '900.00'
                );

                // Отчёты не изменяют search_path.
                $this->assertSame(
                    $expectedSearchPath,
                    DB::selectOne(
                        'SHOW search_path'
                    )->search_path
                );
            }
        } finally {
            DB::selectOne(
                "SELECT set_config('search_path', ?, false)",
                [$originalSearchPath]
            );
        }
    }

    public function test_movement_dates_are_isolated_between_clinics(): void
    {
        $fixture = $this->createIsolationFixture();

        $firstBefore = $this->historical(
            $fixture['first_schema'],
            $fixture['store_id']
        );

        $firstTurnoverBefore = $this->turnover(
            $fixture['first_schema'],
            $fixture['store_id']
        );

        // Во второй клинике приход произошёл на день позже.
        DB::table(
            "{$fixture['second_schema']}.store_movements"
        )
            ->where('store_id', $fixture['store_id'])
            ->where('material_id', $fixture['material_id'])
            ->update([
                'created_at' => self::DATE_AFTER . ' 10:00:00',
            ]);

        // Первая клиника не изменилась.
        $this->assertEquals(
            $firstBefore,
            $this->historical(
                $fixture['first_schema'],
                $fixture['store_id']
            )
        );

        $this->assertEquals(
            $firstTurnoverBefore,
            $this->turnover(
                $fixture['first_schema'],
                $fixture['store_id']
            )
        );

        // Во второй клинике на отчётную дату ещё нет прихода.
        $this->assertSame(
            [],
            $this->historical(
                $fixture['second_schema'],
                $fixture['store_id']
            )
        );

        $this->assertSame(
            [],
            $this->turnover(
                $fixture['second_schema'],
                $fixture['store_id']
            )
        );

        // На следующий день приход уже отражён.
        $this->assertHistoricalRow(
            $this->historical(
                $fixture['second_schema'],
                $fixture['store_id'],
                self::DATE_AFTER
            ),
            $fixture,
            $fixture['second_name'],
            '5',
            '50',
            '900.00'
        );

        $this->assertTurnoverRow(
            $this->turnover(
                $fixture['second_schema'],
                $fixture['store_id'],
                self::DATE_AFTER,
                self::DATE_AFTER
            ),
            $fixture,
            '5',
            '50',
            '900.00'
        );
    }

    public function test_new_expense_does_not_affect_another_clinic(): void
    {
        $fixture = $this->createIsolationFixture();

        $firstBefore = $this->historical(
            $fixture['first_schema'],
            $fixture['store_id'],
            self::DATE_AFTER
        );

        $firstTurnoverBefore = $this->turnover(
            $fixture['first_schema'],
            $fixture['store_id'],
            self::REPORT_DATE,
            self::DATE_AFTER
        );

        $secondBefore = $this->historical(
            $fixture['second_schema'],
            $fixture['store_id']
        );

        // Создаём согласованное расходное движение
        // исключительно во второй тестовой схеме.
        DB::table(
            "{$fixture['second_schema']}.store_movements"
        )->insert([
            'store_id' => $fixture['store_id'],
            'material_id' => $fixture['material_id'],
            'batch_id' => $fixture['batch_id'],
            'direction' => -1,
            'qty' => 1,
            'fact_qty' => 10,
            'uses_qty' => 0,
            'cost_amount' => 180,
            'price_per_unit' => 18,
            'document_type' => 'act',
            'document_id' => 999999,
            'created_at' => self::DATE_AFTER . ' 12:00:00',
            'updated_at' => self::DATE_AFTER . ' 12:00:00',
        ]);

        DB::table(
            "{$fixture['second_schema']}.store_balances"
        )
            ->where('store_id', $fixture['store_id'])
            ->where('material_id', $fixture['material_id'])
            ->update([
                'qty' => 4,
                'fact_qty' => 40,
            ]);

        DB::table(
            "{$fixture['second_schema']}.store_batches"
        )
            ->where('id', $fixture['batch_id'])
            ->update([
                'qty_left' => 4,
                'fact_qty_left' => 40,
                'cost_left' => 720,
            ]);

        // Первая клиника не изменилась.
        $this->assertEquals(
            $firstBefore,
            $this->historical(
                $fixture['first_schema'],
                $fixture['store_id'],
                self::DATE_AFTER
            )
        );

        $this->assertEquals(
            $firstTurnoverBefore,
            $this->turnover(
                $fixture['first_schema'],
                $fixture['store_id'],
                self::REPORT_DATE,
                self::DATE_AFTER
            )
        );

        // История второй клиники до расхода неизменна.
        $this->assertEquals(
            $secondBefore,
            $this->historical(
                $fixture['second_schema'],
                $fixture['store_id']
            )
        );

        $this->assertHistoricalRow(
            $this->historical(
                $fixture['second_schema'],
                $fixture['store_id'],
                self::DATE_AFTER
            ),
            $fixture,
            $fixture['second_name'],
            '4',
            '40',
            '720.00'
        );

        $rows = $this->turnover(
            $fixture['second_schema'],
            $fixture['store_id'],
            self::DATE_AFTER,
            self::DATE_AFTER
        );

        $this->assertCount(1, $rows);

        $row = $rows[0];

        foreach ([
                     'qty' => ['5', '1', '4', 4],
                     'fact_qty' => ['50', '10', '40', 4],
                     'uses' => ['0', '0', '0', 4],
                     'cost' => ['900', '180', '720', 2],
                 ] as $metric => [
                 $opening,
                 $outcome,
                 $closing,
                 $scale,
        ]) {
            $this->assertDecimal(
                $opening,
                $row->{"opening_{$metric}"},
                $scale
            );

            $this->assertDecimal(
                '0',
                $row->{"income_{$metric}"},
                $scale
            );

            $this->assertDecimal(
                $outcome,
                $row->{"outcome_{$metric}"},
                $scale
            );

            $this->assertDecimal(
                $closing,
                $row->{"closing_{$metric}"},
                $scale
            );
        }
    }

    public function test_reports_are_read_only_in_both_clinics(): void
    {
        $fixture = $this->createIsolationFixture();

        $firstBefore = $this->schemaSnapshot(
            $fixture['first_schema']
        );

        $secondBefore = $this->schemaSnapshot(
            $fixture['second_schema']
        );

        foreach ([
                     $fixture['first_schema'],
                     $fixture['second_schema'],
                 ] as $schema) {
            foreach ([
                         self::DATE_BEFORE,
                         self::REPORT_DATE,
                         self::DATE_AFTER,
                     ] as $date) {
                $this->historical(
                    $schema,
                    $fixture['store_id'],
                    $date
                );

                $this->turnover(
                    $schema,
                    $fixture['store_id'],
                    $date,
                    $date
                );
            }
        }

        $this->assertSame(
            $firstBefore,
            $this->schemaSnapshot(
                $fixture['first_schema']
            )
        );

        $this->assertSame(
            $secondBefore,
            $this->schemaSnapshot(
                $fixture['second_schema']
            )
        );
    }
}