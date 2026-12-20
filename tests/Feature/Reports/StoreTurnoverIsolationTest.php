<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use Tests\Support\StoreReportTestCase;

class StoreTurnoverIsolationTest extends StoreReportTestCase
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

    private function createIsolationFixture(): array
    {
        $this->createReportContext();

        $payload = $this->createPostedInvoice();

        $firstSchema = $this->clinicSchema();
        $secondSchema = $this->createSecondSchema();

        $storeId = (int) $payload['store_id'];
        $materialId = (int) $payload['rows'][0]['product_id'];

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

        $firstMovements->update([
            'created_at' => self::REPORT_DATE . ' 10:00:00',
        ]);

        $movement = (clone $firstMovements)->sole();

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
            'movement_id' => (int) $movement->id,
            'document_id' => (int) $movement->document_id,
            'first_name' => $firstName,
            'second_name' => 'Second Clinic Historical Material',
        ];
    }

    // --------------------------------------------------
    // SQL report helpers
    // --------------------------------------------------

    private function turnover(
        string $schema,
        int $storeId,
        string $from = self::REPORT_DATE,
        string $to = self::REPORT_DATE
    ): array {
        return DB::select(
            '
                SELECT *
                FROM core.get_store_turnover(
                    CAST(? AS text),
                    CAST(? AS bigint),
                    CAST(? AS date),
                    CAST(? AS date)
                )
            ',
            [$schema, $storeId, $from, $to]
        );
    }

    private function turnoverReport(
        string $schema,
        int $storeId,
        string $from = self::REPORT_DATE,
        string $to = self::REPORT_DATE,
        ?string $search = null,
        int $page = 1,
        int $perPage = 25
    ): array {
        $result = DB::selectOne(
            '
                SELECT core.get_store_turnover_report(
                    CAST(? AS text),
                    CAST(? AS bigint),
                    CAST(? AS date),
                    CAST(? AS date),
                    NULL::bigint,
                    CAST(? AS text),
                    NULL::boolean,
                    true,
                    CAST(? AS integer),
                    CAST(? AS integer)
                ) AS report
            ',
            [
                $schema,
                $storeId,
                $from,
                $to,
                $search,
                $page,
                $perPage,
            ]
        );

        return json_decode(
            $result->report,
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    }

    private function details(
        string $schema,
        int $storeId,
        int $materialId,
        string $from = self::REPORT_DATE,
        string $to = self::REPORT_DATE
    ): array {
        return DB::select(
            '
                SELECT *
                FROM core.get_store_turnover_details(
                    CAST(? AS text),
                    CAST(? AS bigint),
                    CAST(? AS bigint),
                    CAST(? AS date),
                    CAST(? AS date)
                )
            ',
            [
                $schema,
                $storeId,
                $materialId,
                $from,
                $to,
            ]
        );
    }

    private function detailsReport(
        string $schema,
        int $storeId,
        int $materialId,
        string $from = self::REPORT_DATE,
        string $to = self::REPORT_DATE,
        int $page = 1,
        int $perPage = 25
    ): array {
        $result = DB::selectOne(
            '
                SELECT core.get_store_turnover_details_report(
                    CAST(? AS text),
                    CAST(? AS bigint),
                    CAST(? AS bigint),
                    CAST(? AS date),
                    CAST(? AS date),
                    CAST(? AS integer),
                    CAST(? AS integer)
                ) AS report
            ',
            [
                $schema,
                $storeId,
                $materialId,
                $from,
                $to,
                $page,
                $perPage,
            ]
        );

        return json_decode(
            $result->report,
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    }

    // --------------------------------------------------
    // Fixtures and assertions
    // --------------------------------------------------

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

    private function addSecondClinicExpense(
        array $fixture
    ): int {
        $schema = $fixture['second_schema'];

        $movementId = DB::table(
            "{$schema}.store_movements"
        )->insertGetId([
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

        DB::table("{$schema}.store_balances")
            ->where('store_id', $fixture['store_id'])
            ->where('material_id', $fixture['material_id'])
            ->update([
                'qty' => 4,
                'fact_qty' => 40,
            ]);

        DB::table("{$schema}.store_batches")
            ->where('id', $fixture['batch_id'])
            ->update([
                'qty_left' => 4,
                'fact_qty_left' => 40,
                'cost_left' => 720,
            ]);

        return (int) $movementId;
    }

    private function clinicCases(array $fixture): array
    {
        return [
            [
                $fixture['first_schema'],
                $fixture['first_name'],
                '2',
                '20',
                '200',
            ],
            [
                $fixture['second_schema'],
                $fixture['second_name'],
                '5',
                '50',
                '900',
            ],
        ];
    }

    private function assertIncomeTurnoverRow(
        array $row,
        array $fixture,
        string $name,
        string $qty,
        string $factQty,
        string $cost
    ): void {
        $this->assertEquals(
            $fixture['store_id'],
            $row['store_id']
        );

        $this->assertEquals(
            $fixture['material_id'],
            $row['material_id']
        );

        $this->assertSame(
            $name,
            $row['material_name']
        );

        foreach ([
                     'qty' => [$qty, 4],
                     'fact_qty' => [$factQty, 4],
                     'uses' => ['0', 4],
                     'cost' => [$cost, 2],
                 ] as $metric => [$expected, $scale]) {
            $this->assertDecimal(
                '0',
                $row["opening_{$metric}"],
                $scale
            );

            $this->assertDecimal(
                $expected,
                $row["income_{$metric}"],
                $scale
            );

            $this->assertDecimal(
                '0',
                $row["outcome_{$metric}"],
                $scale
            );

            $this->assertDecimal(
                $expected,
                $row["closing_{$metric}"],
                $scale
            );
        }
    }

    private function assertIncomeDetailsRow(
        array $row,
        array $fixture,
        string $qty,
        string $factQty,
        string $cost
    ): void {
        foreach ([
                     'store_id',
                     'material_id',
                     'batch_id',
                     'movement_id',
                     'document_id',
                 ] as $field) {
            $this->assertEquals(
                $fixture[$field],
                $row[$field]
            );
        }

        $this->assertSame(
            'income',
            $row['document_type']
        );

        $this->assertEquals(1, $row['direction']);

        foreach ([
                     'qty' => [$qty, 4],
                     'fact_qty' => [$factQty, 4],
                     'uses_qty' => ['0', 4],
                     'cost_amount' => [$cost, 2],
                     'running_qty' => [$qty, 4],
                     'running_fact_qty' => [$factQty, 4],
                     'running_uses' => ['0', 4],
                     'running_cost' => [$cost, 2],
                 ] as $field => [$expected, $scale]) {
            $this->assertDecimal(
                $expected,
                $row[$field],
                $scale
            );
        }
    }

    private function assertAllReportsIsolated(
        array $fixture
    ): void {
        foreach (
            $this->clinicCases($fixture)
            as [$schema, $name, $qty, $factQty, $cost]
        ) {
            $rows = $this->turnover(
                $schema,
                $fixture['store_id']
            );

            $this->assertCount(1, $rows);

            $this->assertIncomeTurnoverRow(
                (array) $rows[0],
                $fixture,
                $name,
                $qty,
                $factQty,
                $cost
            );

            $report = $this->turnoverReport(
                $schema,
                $fixture['store_id']
            );

            $this->assertCount(1, $report['data']);

            $this->assertIncomeTurnoverRow(
                $report['data'][0],
                $fixture,
                $name,
                $qty,
                $factQty,
                $cost
            );

            $this->assertDecimal(
                $cost,
                $report['summary']['closing_cost']
            );

            $this->assertDecimal(
                $cost,
                $report['summary']['income_cost']
            );

            $this->assertDecimal(
                '0',
                $report['summary']['outcome_cost']
            );

            $this->assertEquals(
                1,
                $report['summary']['materials_count']
            );

            $this->assertEquals(
                1,
                $report['pagination']['total']
            );

            $details = $this->details(
                $schema,
                $fixture['store_id'],
                $fixture['material_id']
            );

            $this->assertCount(1, $details);

            $this->assertIncomeDetailsRow(
                (array) $details[0],
                $fixture,
                $qty,
                $factQty,
                $cost
            );

            $detailsReport = $this->detailsReport(
                $schema,
                $fixture['store_id'],
                $fixture['material_id']
            );

            $this->assertCount(
                1,
                $detailsReport['data']
            );

            $this->assertIncomeDetailsRow(
                $detailsReport['data'][0],
                $fixture,
                $qty,
                $factQty,
                $cost
            );

            $this->assertDecimal(
                $cost,
                $detailsReport['summary']['income_cost']
            );

            $this->assertDecimal(
                '0',
                $detailsReport['summary']['outcome_cost']
            );

            $this->assertEquals(
                1,
                $detailsReport['summary']['movements_count']
            );

            $this->assertEquals(
                1,
                $detailsReport['pagination']['total']
            );
        }
    }

    // --------------------------------------------------
    // Tenant isolation
    // --------------------------------------------------

    public function test_all_four_functions_isolate_clinic_schemas(): void
    {
        $fixture = $this->createIsolationFixture();

        $this->assertAllReportsIsolated($fixture);
    }

    public function test_reports_use_explicit_schema_not_search_path(): void
    {
        $fixture = $this->createIsolationFixture();

        $original = DB::selectOne(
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

                $this->assertAllReportsIsolated($fixture);

                $this->assertSame(
                    $before,
                    DB::selectOne(
                        'SHOW search_path'
                    )->search_path
                );
            }
        } finally {
            DB::selectOne(
                "SELECT set_config('search_path', ?, false)",
                [$original]
            );
        }
    }

    public function test_reports_before_receipt_are_empty_in_both_clinics(): void
    {
        $fixture = $this->createIsolationFixture();

        foreach ([
                     $fixture['first_schema'],
                     $fixture['second_schema'],
                 ] as $schema) {
            $this->assertSame(
                [],
                $this->turnover(
                    $schema,
                    $fixture['store_id'],
                    self::DATE_BEFORE,
                    self::DATE_BEFORE
                )
            );

            $this->assertSame(
                [],
                $this->details(
                    $schema,
                    $fixture['store_id'],
                    $fixture['material_id'],
                    self::DATE_BEFORE,
                    self::DATE_BEFORE
                )
            );

            $report = $this->turnoverReport(
                $schema,
                $fixture['store_id'],
                self::DATE_BEFORE,
                self::DATE_BEFORE
            );

            $this->assertSame([], $report['data']);

            $this->assertDecimal(
                '0',
                $report['summary']['closing_cost']
            );

            $this->assertEquals(
                0,
                $report['pagination']['total']
            );

            $details = $this->detailsReport(
                $schema,
                $fixture['store_id'],
                $fixture['material_id'],
                self::DATE_BEFORE,
                self::DATE_BEFORE
            );

            $this->assertSame([], $details['data']);

            $this->assertEquals(
                0,
                $details['summary']['movements_count']
            );

            $this->assertEquals(
                0,
                $details['pagination']['total']
            );
        }
    }

    public function test_opening_balances_are_isolated_between_clinics(): void
    {
        $fixture = $this->createIsolationFixture();

        foreach (
            $this->clinicCases($fixture)
            as [$schema, $name, $qty, $factQty, $cost]
        ) {
            $report = $this->turnoverReport(
                $schema,
                $fixture['store_id'],
                self::DATE_AFTER,
                self::DATE_AFTER
            );

            $this->assertCount(1, $report['data']);

            $row = $report['data'][0];

            $this->assertSame(
                $name,
                $row['material_name']
            );

            foreach ([
                         'qty' => [$qty, 4],
                         'fact_qty' => [$factQty, 4],
                         'uses' => ['0', 4],
                         'cost' => [$cost, 2],
                     ] as $metric => [$expected, $scale]) {
                $this->assertDecimal(
                    $expected,
                    $row["opening_{$metric}"],
                    $scale
                );

                $this->assertDecimal(
                    $expected,
                    $row["closing_{$metric}"],
                    $scale
                );

                $this->assertDecimal(
                    '0',
                    $row["income_{$metric}"],
                    $scale
                );

                $this->assertDecimal(
                    '0',
                    $row["outcome_{$metric}"],
                    $scale
                );
            }

            $this->assertFalse($row['has_movements']);
            $this->assertTrue($row['has_opening_balance']);
            $this->assertTrue($row['has_closing_balance']);

            $details = $this->detailsReport(
                $schema,
                $fixture['store_id'],
                $fixture['material_id'],
                self::DATE_AFTER,
                self::DATE_AFTER
            );

            $this->assertSame([], $details['data']);
        }
    }

    public function test_material_search_is_isolated_between_clinics(): void
    {
        $fixture = $this->createIsolationFixture();

        $first = $this->turnoverReport(
            $fixture['first_schema'],
            $fixture['store_id'],
            search: $fixture['second_name']
        );

        $second = $this->turnoverReport(
            $fixture['second_schema'],
            $fixture['store_id'],
            search: $fixture['second_name']
        );

        $this->assertSame([], $first['data']);

        $this->assertEquals(
            0,
            $first['summary']['materials_count']
        );

        $this->assertCount(1, $second['data']);

        $this->assertSame(
            $fixture['second_name'],
            $second['data'][0]['material_name']
        );

        $this->assertDecimal(
            '900',
            $second['summary']['closing_cost']
        );
    }

    // --------------------------------------------------
    // Movement date isolation
    // --------------------------------------------------

    public function test_movement_dates_do_not_leak_between_clinics(): void
    {
        $fixture = $this->createIsolationFixture();

        $firstBefore = $this->turnoverReport(
            $fixture['first_schema'],
            $fixture['store_id']
        );

        $firstDetailsBefore = $this->detailsReport(
            $fixture['first_schema'],
            $fixture['store_id'],
            $fixture['material_id']
        );

        DB::table(
            "{$fixture['second_schema']}.store_movements"
        )
            ->where('id', $fixture['movement_id'])
            ->update([
                'created_at' => self::DATE_AFTER . ' 10:00:00',
            ]);

        $this->assertSame(
            $firstBefore,
            $this->turnoverReport(
                $fixture['first_schema'],
                $fixture['store_id']
            )
        );

        $this->assertSame(
            $firstDetailsBefore,
            $this->detailsReport(
                $fixture['first_schema'],
                $fixture['store_id'],
                $fixture['material_id']
            )
        );

        $second = $this->turnoverReport(
            $fixture['second_schema'],
            $fixture['store_id']
        );

        $this->assertSame([], $second['data']);

        $secondDetails = $this->detailsReport(
            $fixture['second_schema'],
            $fixture['store_id'],
            $fixture['material_id']
        );

        $this->assertSame([], $secondDetails['data']);

        $next = $this->turnoverReport(
            $fixture['second_schema'],
            $fixture['store_id'],
            self::DATE_AFTER,
            self::DATE_AFTER
        );

        $this->assertCount(1, $next['data']);

        $this->assertIncomeTurnoverRow(
            $next['data'][0],
            $fixture,
            $fixture['second_name'],
            '5',
            '50',
            '900'
        );

        $nextDetails = $this->detailsReport(
            $fixture['second_schema'],
            $fixture['store_id'],
            $fixture['material_id'],
            self::DATE_AFTER,
            self::DATE_AFTER
        );

        $this->assertCount(1, $nextDetails['data']);

        $this->assertIncomeDetailsRow(
            $nextDetails['data'][0],
            $fixture,
            '5',
            '50',
            '900'
        );
    }

    // --------------------------------------------------
    // Expense isolation
    // --------------------------------------------------

    public function test_expense_in_second_clinic_does_not_change_first_clinic(): void
    {
        $fixture = $this->createIsolationFixture();

        $firstBefore = $this->turnoverReport(
            $fixture['first_schema'],
            $fixture['store_id'],
            self::REPORT_DATE,
            self::DATE_AFTER
        );

        $firstDetailsBefore = $this->detailsReport(
            $fixture['first_schema'],
            $fixture['store_id'],
            $fixture['material_id'],
            self::REPORT_DATE,
            self::DATE_AFTER
        );

        $firstStockBefore = $this->schemaSnapshot(
            $fixture['first_schema']
        );

        $this->addSecondClinicExpense($fixture);

        $this->assertSame(
            $firstBefore,
            $this->turnoverReport(
                $fixture['first_schema'],
                $fixture['store_id'],
                self::REPORT_DATE,
                self::DATE_AFTER
            )
        );

        $this->assertSame(
            $firstDetailsBefore,
            $this->detailsReport(
                $fixture['first_schema'],
                $fixture['store_id'],
                $fixture['material_id'],
                self::REPORT_DATE,
                self::DATE_AFTER
            )
        );

        $this->assertSame(
            $firstStockBefore,
            $this->schemaSnapshot(
                $fixture['first_schema']
            )
        );

        $second = $this->turnoverReport(
            $fixture['second_schema'],
            $fixture['store_id'],
            self::DATE_AFTER,
            self::DATE_AFTER
        );

        $this->assertCount(1, $second['data']);

        $row = $second['data'][0];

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
                $row["opening_{$metric}"],
                $scale
            );

            $this->assertDecimal(
                '0',
                $row["income_{$metric}"],
                $scale
            );

            $this->assertDecimal(
                $outcome,
                $row["outcome_{$metric}"],
                $scale
            );

            $this->assertDecimal(
                $closing,
                $row["closing_{$metric}"],
                $scale
            );
        }

        $this->assertDecimal(
            '180',
            $second['summary']['outcome_cost']
        );

        $this->assertDecimal(
            '720',
            $second['summary']['closing_cost']
        );
    }

    public function test_running_balances_use_only_selected_clinic_opening(): void
    {
        $fixture = $this->createIsolationFixture();

        $expenseId = $this->addSecondClinicExpense(
            $fixture
        );

        $first = $this->detailsReport(
            $fixture['first_schema'],
            $fixture['store_id'],
            $fixture['material_id'],
            self::DATE_AFTER,
            self::DATE_AFTER
        );

        $this->assertSame([], $first['data']);

        $second = $this->detailsReport(
            $fixture['second_schema'],
            $fixture['store_id'],
            $fixture['material_id'],
            self::DATE_AFTER,
            self::DATE_AFTER
        );

        $this->assertCount(1, $second['data']);

        $row = $second['data'][0];

        $this->assertEquals(
            $expenseId,
            $row['movement_id']
        );

        $this->assertEquals(
            $fixture['batch_id'],
            $row['batch_id']
        );

        $this->assertEquals(
            999999,
            $row['document_id']
        );

        $this->assertSame(
            'act',
            $row['document_type']
        );

        $this->assertEquals(-1, $row['direction']);

        $this->assertDecimal(
            '4',
            $row['running_qty'],
            4
        );

        $this->assertDecimal(
            '40',
            $row['running_fact_qty'],
            4
        );

        $this->assertDecimal(
            '0',
            $row['running_uses'],
            4
        );

        $this->assertDecimal(
            '720',
            $row['running_cost']
        );

        $this->assertDecimal(
            '180',
            $second['summary']['outcome_cost']
        );
    }

    public function test_expense_does_not_change_previous_period(): void
    {
        $fixture = $this->createIsolationFixture();

        $before = $this->turnoverReport(
            $fixture['second_schema'],
            $fixture['store_id']
        );

        $detailsBefore = $this->detailsReport(
            $fixture['second_schema'],
            $fixture['store_id'],
            $fixture['material_id']
        );

        $this->addSecondClinicExpense($fixture);

        $this->assertSame(
            $before,
            $this->turnoverReport(
                $fixture['second_schema'],
                $fixture['store_id']
            )
        );

        $this->assertSame(
            $detailsBefore,
            $this->detailsReport(
                $fixture['second_schema'],
                $fixture['store_id'],
                $fixture['material_id']
            )
        );
    }

    // --------------------------------------------------
    // Pagination isolation
    // --------------------------------------------------

    public function test_details_pagination_is_isolated_between_clinics(): void
    {
        $fixture = $this->createIsolationFixture();

        $expenseId = $this->addSecondClinicExpense(
            $fixture
        );

        $first = $this->detailsReport(
            $fixture['first_schema'],
            $fixture['store_id'],
            $fixture['material_id'],
            self::REPORT_DATE,
            self::DATE_AFTER,
            2,
            1
        );

        $this->assertSame([], $first['data']);

        $this->assertEquals(
            1,
            $first['pagination']['total']
        );

        $this->assertEquals(
            1,
            $first['pagination']['last_page']
        );

        $this->assertDecimal(
            '200',
            $first['summary']['income_cost']
        );

        $this->assertDecimal(
            '0',
            $first['summary']['outcome_cost']
        );

        $secondFirstPage = $this->detailsReport(
            $fixture['second_schema'],
            $fixture['store_id'],
            $fixture['material_id'],
            self::REPORT_DATE,
            self::DATE_AFTER,
            1,
            1
        );

        $secondSecondPage = $this->detailsReport(
            $fixture['second_schema'],
            $fixture['store_id'],
            $fixture['material_id'],
            self::REPORT_DATE,
            self::DATE_AFTER,
            2,
            1
        );

        $this->assertCount(
            1,
            $secondFirstPage['data']
        );

        $this->assertCount(
            1,
            $secondSecondPage['data']
        );

        $this->assertEquals(
            $fixture['movement_id'],
            $secondFirstPage['data'][0]['movement_id']
        );

        $this->assertEquals(
            $expenseId,
            $secondSecondPage['data'][0]['movement_id']
        );

        $this->assertEquals(
            2,
            $secondSecondPage['pagination']['total']
        );

        $this->assertEquals(
            2,
            $secondSecondPage['pagination']['last_page']
        );

        $this->assertDecimal(
            '900',
            $secondFirstPage['data'][0]['running_cost']
        );

        $this->assertDecimal(
            '720',
            $secondSecondPage['data'][0]['running_cost']
        );

        $this->assertSame(
            $secondFirstPage['summary'],
            $secondSecondPage['summary']
        );

        $this->assertDecimal(
            '900',
            $secondSecondPage['summary']['income_cost']
        );

        $this->assertDecimal(
            '180',
            $secondSecondPage['summary']['outcome_cost']
        );
    }

    public function test_turnover_summary_is_isolated_outside_page_range(): void
    {
        $fixture = $this->createIsolationFixture();

        foreach (
            $this->clinicCases($fixture)
            as [$schema, $name, $qty, $factQty, $cost]
        ) {
            $report = $this->turnoverReport(
                $schema,
                $fixture['store_id'],
                page: 2,
                perPage: 1
            );

            $this->assertSame([], $report['data']);

            $this->assertEquals(
                1,
                $report['pagination']['total']
            );

            $this->assertEquals(
                1,
                $report['pagination']['last_page']
            );

            $this->assertEquals(
                2,
                $report['pagination']['current_page']
            );

            $this->assertDecimal(
                $cost,
                $report['summary']['income_cost']
            );

            $this->assertDecimal(
                $cost,
                $report['summary']['closing_cost']
            );
        }
    }

    // --------------------------------------------------
    // Warehouse isolation
    // --------------------------------------------------

    public function test_same_material_in_another_store_does_not_affect_reports(): void
    {
        $fixture = $this->createIsolationFixture();

        $schema = $fixture['second_schema'];

        $before = $this->turnoverReport(
            $schema,
            $fixture['store_id']
        );

        $detailsBefore = $this->detailsReport(
            $schema,
            $fixture['store_id'],
            $fixture['material_id']
        );

        $store = (array) DB::table("{$schema}.stores")
            ->where('id', $fixture['store_id'])
            ->sole();

        $otherStoreId = $fixture['store_id'] + 1;

        $store['id'] = $otherStoreId;
        $store['name'] = 'Another Test Warehouse';
        $store['is_main'] = false;

        DB::table("{$schema}.stores")->insert($store);

        $batch = (array) DB::table(
            "{$schema}.store_batches"
        )
            ->where('id', $fixture['batch_id'])
            ->sole();

        $otherBatchId = $fixture['batch_id'] + 1;

        $batch['id'] = $otherBatchId;
        $batch['store_id'] = $otherStoreId;
        $batch['qty'] = 3;
        $batch['qty_left'] = 3;
        $batch['fact_qty'] = 30;
        $batch['fact_qty_left'] = 30;
        $batch['price_per_unit'] = 10;
        $batch['cost_total'] = 300;
        $batch['cost_left'] = 300;

        DB::table(
            "{$schema}.store_batches"
        )->insert($batch);

        DB::table(
            "{$schema}.store_balances"
        )->insert([
            'store_id' => $otherStoreId,
            'material_id' => $fixture['material_id'],
            'qty' => 3,
            'fact_qty' => 30,
        ]);

        DB::table(
            "{$schema}.store_movements"
        )->insert([
            'store_id' => $otherStoreId,
            'material_id' => $fixture['material_id'],
            'batch_id' => $otherBatchId,
            'direction' => 1,
            'qty' => 3,
            'fact_qty' => 30,
            'uses_qty' => 0,
            'price_per_unit' => 10,
            'cost_amount' => 300,
            'document_type' => 'income',
            'document_id' => 999998,
            'created_at' => self::REPORT_DATE . ' 13:00:00',
            'updated_at' => self::REPORT_DATE . ' 13:00:00',
        ]);

        $this->assertSame(
            $before,
            $this->turnoverReport(
                $schema,
                $fixture['store_id']
            )
        );

        $this->assertSame(
            $detailsBefore,
            $this->detailsReport(
                $schema,
                $fixture['store_id'],
                $fixture['material_id']
            )
        );

        $other = $this->turnoverReport(
            $schema,
            $otherStoreId
        );

        $this->assertCount(1, $other['data']);

        $this->assertDecimal(
            '300',
            $other['summary']['closing_cost']
        );

        $this->assertDecimal(
            '3',
            $other['data'][0]['closing_qty'],
            4
        );

        $otherDetails = $this->detailsReport(
            $schema,
            $otherStoreId,
            $fixture['material_id']
        );

        $this->assertCount(1, $otherDetails['data']);

        $this->assertEquals(
            $otherStoreId,
            $otherDetails['data'][0]['store_id']
        );

        $this->assertEquals(
            $otherBatchId,
            $otherDetails['data'][0]['batch_id']
        );

        $this->assertDecimal(
            '300',
            $otherDetails['data'][0]['running_cost']
        );

        $this->assertDecimal(
            '30',
            $otherDetails['data'][0]['running_fact_qty'],
            4
        );
    }

    // --------------------------------------------------
    // Read-only behavior
    // --------------------------------------------------

    public function test_all_four_functions_are_read_only_in_both_clinics(): void
    {
        $fixture = $this->createIsolationFixture();

        $this->addSecondClinicExpense($fixture);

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
                $this->turnover(
                    $schema,
                    $fixture['store_id'],
                    $date,
                    $date
                );

                $this->turnoverReport(
                    $schema,
                    $fixture['store_id'],
                    $date,
                    $date
                );

                $this->details(
                    $schema,
                    $fixture['store_id'],
                    $fixture['material_id'],
                    $date,
                    $date
                );

                $this->detailsReport(
                    $schema,
                    $fixture['store_id'],
                    $fixture['material_id'],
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