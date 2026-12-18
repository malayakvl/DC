<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Services\Act\ActPostingService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StoreHistoricalBalanceIntegrationTest extends TestCase
{
    private const CLINIC_ID = 1;
    private const SCHEMA = 'clinic_1';
    private const ACT_ID = 9633;
    private const STORE_ID = 2;

    private const INSTRUMENT_ID = 16;
    private const BROKEN_BATCH_ID = 196;

    private const DATE_BEFORE = '2026-12-16';
    private const POSTING_DATE = '2026-12-17';
    private const DATE_AFTER = '2026-12-18';

    private string $originalSearchPath;

    private function assertBalanceAndBatchesReportsMatch(
        ?string $asOf = null
    ): void {
        $report = $this->batchesReport($asOf);

        $this->assertEquals(
            $report['pagination']['total'],
            count($report['data'])
        );

        $batches = collect($report['data'])
            ->groupBy('material_id');

        if ($asOf === null) {
            $balances = DB::select(
                'SELECT * FROM core.get_store_balances(
                CAST(? AS text),
                CAST(? AS bigint)
            )',
                [
                    self::SCHEMA,
                    self::STORE_ID,
                ]
            );
        } else {
            $balances = DB::select(
                'SELECT * FROM core.get_store_balances_at_date(
                CAST(? AS text),
                CAST(? AS bigint),
                CAST(? AS date)
            )',
                [
                    self::SCHEMA,
                    self::STORE_ID,
                    $asOf,
                ]
            );
        }

        $balances = collect($balances)
            ->keyBy('material_id');

        $materialIds = $balances->keys()
            ->merge($batches->keys())
            ->unique()
            ->values();

        $fields = [
            'qty' => 'qty_left',
            'fact_qty' => 'fact_qty_left',
            'uses_left' => 'uses_left',
            'cost_left' => 'cost_left',
        ];

        foreach ($materialIds as $materialId) {
            $balance = $balances->get($materialId);

            $materialBatches = $batches->get(
                $materialId,
                collect()
            );

            foreach ($fields as $balanceField => $batchField) {
                $this->assertEqualsWithDelta(
                    (float) ($balance->{$balanceField} ?? 0),
                    (float) $materialBatches->sum($batchField),
                    0.000001,
                    "Material {$materialId}: {$balanceField} mismatch"
                );
            }

            $activeBatchesCount = $materialBatches
                ->filter(fn (array $batch) => $batch['is_active'])
                ->count();

            $this->assertEquals(
                (int) ($balance->batches_count ?? 0),
                $activeBatchesCount,
                "Material {$materialId}: batches_count mismatch"
            );

            if ($activeBatchesCount > 0) {
                $this->assertNotNull(
                    $balance,
                    "Material {$materialId}: missing balance"
                );
            }
        }

        $this->assertEqualsWithDelta(
            (float) $balances->sum('cost_left'),
            (float) $report['summary']['cost_total'],
            0.000001,
            'Total warehouse cost mismatch'
        );

        $this->assertEquals(
            $balances->sum('batches_count'),
            $report['summary']['active_batches_count']
        );
    }

    private function batchesReport(?string $asOf = null): array
    {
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
                self::SCHEMA,
                self::STORE_ID,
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

    public function test_batches_report_after_act_posting(): void
    {
        $before = $this->batchesReport();

        $this->assertDecimal(
            '52160.00',
            $before['summary']['cost_total']
        );

        $this->postAct();

        $after = $this->batchesReport();

        $this->assertDecimal(
            '51933.47',
            $after['summary']['cost_total']
        );

        $this->assertDecimal(
            '226.53',
            $before['summary']['cost_total']
            - $after['summary']['cost_total']
        );

        $this->assertEquals(
            $before['summary']['batches_count'],
            $after['summary']['batches_count']
        );

        $this->assertDecimal(
            '52160.00',
            $after['summary']['initial_cost_total']
        );
    }

    public function test_balance_and_batches_reports_match_before_act(): void
    {
        $this->assertBalanceAndBatchesReportsMatch();

        $this->assertBalanceAndBatchesReportsMatch(
            self::DATE_BEFORE
        );
    }

    public function test_balance_and_batches_reports_match_after_act(): void
    {
        $this->postAct();

        $this->assertBalanceAndBatchesReportsMatch();

        foreach ([
                     self::DATE_BEFORE,
                     self::POSTING_DATE,
                     self::DATE_AFTER,
                 ] as $date) {
            $this->assertBalanceAndBatchesReportsMatch($date);
        }
    }

    public function test_balance_and_batches_reports_match_after_breakage(): void
    {
        $this->postAct(true);

        $this->assertBalanceAndBatchesReportsMatch();

        foreach ([
                     self::DATE_BEFORE,
                     self::POSTING_DATE,
                     self::DATE_AFTER,
                 ] as $date) {
            $this->assertBalanceAndBatchesReportsMatch($date);
        }
    }


    public function test_batches_report_reflects_instrument_usage(): void
    {
        $before = collect(
            $this->batchesReport()['data']
        )->keyBy('batch_id');

        $this->postAct();

        $after = collect(
            $this->batchesReport()['data']
        )->keyBy('batch_id');

        $initial = $before->get(self::BROKEN_BATCH_ID);

        $remaining = $after->get(self::BROKEN_BATCH_ID);

        $this->assertNotNull($initial);
        $this->assertNotNull($remaining);

        $this->assertTrue($remaining['is_instrument']);
        $this->assertTrue($remaining['is_active']);

        $this->assertEquals(20, $initial['uses_total']);
        $this->assertEquals(20, $initial['uses_left']);

        $this->assertEquals(20, $remaining['uses_total']);
        $this->assertEquals(19, $remaining['uses_left']);

        $this->assertEquals(
            $initial['qty_left'],
            $remaining['qty_left']
        );

        $this->assertEquals(
            $initial['fact_qty_left'],
            $remaining['fact_qty_left']
        );

        $this->assertDecimal(
            '314.00',
            $remaining['cost_total']
        );

        $this->assertDecimal(
            '298.30',
            $remaining['cost_left']
        );
    }

    public function test_batches_report_reflects_broken_instrument(): void
    {
        $before = $this->batchesReport();

        $this->postAct(true);

        $after = $this->batchesReport();

        $batch = collect($after['data'])
            ->firstWhere('batch_id', self::BROKEN_BATCH_ID);

        $this->assertNotNull($batch);

        $this->assertTrue($batch['is_instrument']);
        $this->assertFalse($batch['is_active']);

        $this->assertEquals(20, $batch['uses_total']);
        $this->assertEquals(0, $batch['uses_left']);

        $this->assertEquals(0, $batch['qty_left']);
        $this->assertEquals(0, $batch['fact_qty_left']);

        $this->assertDecimal('314.00', $batch['cost_total']);
        $this->assertDecimal('0.00', $batch['cost_left']);

        $this->assertDecimal(
            '51635.17',
            $after['summary']['cost_total']
        );

        $this->assertDecimal(
            '524.83',
            $before['summary']['cost_total']
            - $after['summary']['cost_total']
        );

        $this->assertEquals(
            $before['summary']['batches_count'],
            $after['summary']['batches_count']
        );
    }

    private function assertCurrentAndHistoricalBatchesMatch(
        string $date
    ): void {
        $current = collect(
            $this->batchesReport()['data']
        )->keyBy('batch_id')->sortKeys();

        $historical = collect(
            $this->batchesReport($date)['data']
        )->keyBy('batch_id')->sortKeys();

        $this->assertSame(
            $current->keys()->all(),
            $historical->keys()->all()
        );

        $numericFields = [
            'qty',
            'qty_left',
            'fact_qty',
            'fact_qty_left',
            'uses_total',
            'uses_left',
            'price_per_unit',
            'cost_total',
            'cost_left',
        ];

        foreach ($current as $batchId => $batch) {
            $historicalBatch = $historical->get($batchId);

            foreach ($numericFields as $field) {
                $this->assertEquals(
                    $batch[$field],
                    $historicalBatch[$field],
                    "Batch {$batchId}: mismatch in {$field}"
                );
            }

            $this->assertSame(
                $batch['is_active'],
                $historicalBatch['is_active']
            );

            $this->assertEquals(
                $batch['material_id'],
                $historicalBatch['material_id']
            );

            $this->assertEquals(
                $batch['store_id'],
                $historicalBatch['store_id']
            );
        }
    }

    public function test_current_and_historical_batches_match_before_act(): void
    {
        $this->assertCurrentAndHistoricalBatchesMatch(
            self::DATE_BEFORE
        );
    }

    public function test_current_and_historical_batches_match_after_act(): void
    {
        $this->postAct();

        $this->assertCurrentAndHistoricalBatchesMatch(
            self::POSTING_DATE
        );

        $this->assertCurrentAndHistoricalBatchesMatch(
            self::DATE_AFTER
        );
    }

    public function test_current_and_historical_batches_match_after_breakage(): void
    {
        $this->postAct(true);

        $this->assertCurrentAndHistoricalBatchesMatch(
            self::POSTING_DATE
        );

        $this->assertCurrentAndHistoricalBatchesMatch(
            self::DATE_AFTER
        );
    }

    public function test_act_posting_does_not_change_previous_batch_history(): void
    {
        $before = $this->batchesReport(
            self::DATE_BEFORE
        );

        $this->postAct();

        $after = $this->batchesReport(
            self::DATE_BEFORE
        );

        $this->assertSame($before, $after);
    }

    public function test_breakage_does_not_change_previous_batch_history(): void
    {
        $before = $this->batchesReport(
            self::DATE_BEFORE
        );

        $this->postAct(true);

        $after = $this->batchesReport(
            self::DATE_BEFORE
        );

        $this->assertSame($before, $after);
    }

    protected function setUp(): void
    {
        parent::setUp();

        if (
            !app()->environment('testing')
            || DB::connection()->getDatabaseName() !== 'dentalcare_test'
        ) {
            throw new \LogicException(
                'Integration tests require dentalcare_test database.'
            );
        }

        $this->assertSame(
            'dentalcare_test',
            DB::selectOne(
                'SELECT current_database() AS name'
            )->name
        );

        $this->originalSearchPath = DB::selectOne(
            'SHOW search_path'
        )->search_path;

        DB::selectOne(
            "SELECT set_config('search_path', ?, false)",
            [self::SCHEMA . ', public, core']
        );

        $this->assertSame(0, DB::transactionLevel());

        $this->assertSame(
            'draft',
            DB::table('acts')
                ->where('id', self::ACT_ID)
                ->value('status')
        );

        $this->assertSame(
            0,
            $this->actMovements()->count()
        );

        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        try {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            if (isset($this->originalSearchPath)) {
                DB::selectOne(
                    "SELECT set_config('search_path', ?, false)",
                    [$this->originalSearchPath]
                );
            }
        } finally {
            parent::tearDown();
        }
    }

    private function rows(bool $broken = false): array
    {
        $rows = [
            [
                'row_id' => 'historical-report-act-test',
                'pricing_id' => 19,
                'quantity' => '1',
                'components' => [
                    [
                        'material_id' => 2,
                        'quantity' => '1.0000',
                        'mark_up' => '25.0000',
                    ],
                    [
                        'material_id' => 13,
                        'quantity' => '1.0000',
                        'mark_up' => '15.0000',
                    ],
                    [
                        'material_id' => 16,
                        'quantity' => '1.0000',
                        'mark_up' => '40.0000',
                    ],
                    [
                        'material_id' => 29,
                        'quantity' => '1.0000',
                        'mark_up' => '25.0000',
                    ],
                ],
            ],
        ];

        if ($broken) {
            $rows[0]['components'][2]['broken_batch_ids'] = [
                self::BROKEN_BATCH_ID,
            ];
        }

        return $rows;
    }

    private function actMovements()
    {
        return DB::table('store_movements')
            ->where('store_id', self::STORE_ID)
            ->where('document_type', 'act')
            ->where('document_id', self::ACT_ID);
    }

    private function postAct(bool $broken = false): void
    {
        $result = app(ActPostingService::class)->post(
            self::CLINIC_ID,
            self::ACT_ID,
            self::STORE_ID,
            $this->rows($broken)
        );

        $this->assertTrue($result['posted']);

        $act = DB::table('acts')
            ->where('id', self::ACT_ID)
            ->sole();

        $this->assertSame('posted', $act->status);

        $this->assertDecimal(
            '432.92',
            $act->total_amount
        );

        $this->assertSame(1, DB::transactionLevel());

        $expectedMovements = $broken ? 7 : 6;

        $this->assertSame(
            $expectedMovements,
            $this->actMovements()->count()
        );

        // Контролируемая дата исключительно
        // внутри тестовой транзакции.
        $updated = $this->actMovements()->update([
            'created_at' => self::POSTING_DATE . ' 12:00:00',
        ]);

        $this->assertSame(
            $expectedMovements,
            $updated
        );
    }

    private function historical(string $date): array
    {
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
            [
                self::SCHEMA,
                self::STORE_ID,
                $date,
            ]
        );
    }

    private function current(): array
    {
        return DB::select(
            '
                SELECT *
                FROM core.get_store_balances(
                    CAST(? AS text),
                    CAST(? AS bigint)
                )
                ORDER BY material_id
            ',
            [
                self::SCHEMA,
                self::STORE_ID,
            ]
        );
    }

    private function turnover(
        string $from,
        string $to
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
            [
                self::SCHEMA,
                self::STORE_ID,
                $from,
                $to,
            ]
        );
    }

    private function materialRow(
        array $rows,
        int $materialId
    ): object {
        $filtered = collect($rows)->filter(
            fn ($row) =>
                (int) $row->material_id === $materialId
        );

        $this->assertCount(
            1,
            $filtered,
            "Material {$materialId} must appear once."
        );

        return $filtered->first();
    }

    private function batchRow(
        array $rows,
        int $batchId
    ): object {
        $filtered = collect($rows)->filter(
            fn ($row) =>
                (int) $row->batch_id === $batchId
        );

        $this->assertCount(
            1,
            $filtered,
            "Batch {$batchId} must appear once."
        );

        return $filtered->first();
    }

    private function assertDecimal(
        string $expected,
        mixed $actual,
        int $scale = 2,
        string $message = ''
    ): void {
        $this->assertNotNull($actual);

        $this->assertSame(
            0,
            bccomp(
                (string) $actual,
                $expected,
                $scale
            ),
            $message ?: "Expected {$expected}, got {$actual}"
        );
    }

    private function assertDecrease(
        string $expected,
        mixed $before,
        mixed $after,
        int $scale = 2
    ): void {
        $difference = bcsub(
            (string) $before,
            (string) $after,
            $scale
        );

        $this->assertDecimal(
            $expected,
            $difference,
            $scale
        );
    }

    private function sumColumn(
        array $rows,
        string $column,
        int $scale = 2
    ): string {
        $sum = '0';

        foreach ($rows as $row) {
            $sum = bcadd(
                $sum,
                (string) $row->{$column},
                $scale
            );
        }

        return $sum;
    }

    private function normalizeBalances(array $rows): array
    {
        $result = [];

        foreach ($rows as $row) {
            $result[(int) $row->material_id] = [
                'store_id' => (int) $row->store_id,
                'material_id' => (int) $row->material_id,
                'material_name' => $row->material_name,
                'category_id' => $row->category_id === null
                    ? null
                    : (int) $row->category_id,
                'category_name' => $row->category_name,
                'is_instrument' => $row->is_instrument,
                'qty' => bcadd((string) $row->qty, '0', 4),
                'fact_qty' => bcadd((string) $row->fact_qty, '0', 4),
                'unit_name' => $row->unit_name,
                'weight_unit_name' => $row->weight_unit_name,
                'uses_left' => bcadd((string) $row->uses_left, '0', 4),
                'cost_left' => bcadd((string) $row->cost_left, '0', 2),
                'batches_count' => (int) $row->batches_count,
            ];
        }

        ksort($result);

        return $result;
    }

    private function assertBalancesMatch(
        array $expected,
        array $actual
    ): void {
        $this->assertSame(
            $this->normalizeBalances($expected),
            $this->normalizeBalances($actual)
        );
    }

    private function assertTurnoverInvariants(
        array $rows
    ): void {
        $this->assertNotEmpty($rows);

        foreach ($rows as $row) {
            foreach ([
                         'qty' => 4,
                         'fact_qty' => 4,
                         'uses' => 4,
                         'cost' => 2,
                     ] as $metric => $scale) {
                $opening = (string) $row->{"opening_{$metric}"};
                $income = (string) $row->{"income_{$metric}"};
                $outcome = (string) $row->{"outcome_{$metric}"};
                $closing = (string) $row->{"closing_{$metric}"};

                $expected = bcsub(
                    bcadd($opening, $income, $scale),
                    $outcome,
                    $scale
                );

                $this->assertDecimal(
                    $expected,
                    $closing,
                    $scale,
                    "Invalid {$metric} invariant for batch {$row->batch_id}"
                );

                foreach ([
                             $opening,
                             $income,
                             $outcome,
                             $closing,
                         ] as $value) {
                    $this->assertGreaterThanOrEqual(
                        0,
                        bccomp($value, '0', $scale)
                    );
                }
            }
        }
    }

    public function test_posted_act_reduces_historical_cost(): void
    {
        $before = $this->historical(self::POSTING_DATE);

        $this->assertNotEmpty($before);

        $this->postAct();

        $after = $this->historical(self::POSTING_DATE);

        $this->assertDecrease(
            '226.53',
            $this->sumColumn($before, 'cost_left'),
            $this->sumColumn($after, 'cost_left')
        );

        $this->assertCount(
            count($before),
            $after
        );

        $this->assertBalancesMatch(
            $this->current(),
            $after
        );
    }

    public function test_act_does_not_change_previous_day(): void
    {
        $before = $this->historical(self::DATE_BEFORE);

        $this->assertNotEmpty($before);

        $this->postAct();

        $after = $this->historical(self::DATE_BEFORE);

        $this->assertBalancesMatch(
            $before,
            $after
        );

        $this->assertDecrease(
            '226.53',
            $this->sumColumn($before, 'cost_left'),
            $this->sumColumn(
                $this->historical(self::POSTING_DATE),
                'cost_left'
            )
        );
    }

    public function test_consumable_expense_is_reflected_in_history(): void
    {
        $before = $this->materialRow(
            $this->historical(self::POSTING_DATE),
            2
        );

        $this->postAct();

        $after = $this->materialRow(
            $this->historical(self::POSTING_DATE),
            2
        );

        $movements = $this->actMovements()
            ->where('material_id', 2)
            ->where('direction', -1);

        $this->assertGreaterThan(
            0,
            (clone $movements)->count()
        );

        $this->assertDecrease(
            (string) (clone $movements)->sum('qty'),
            $before->qty,
            $after->qty,
            4
        );

        $this->assertDecrease(
            (string) (clone $movements)->sum('fact_qty'),
            $before->fact_qty,
            $after->fact_qty,
            4
        );

        $this->assertDecrease(
            (string) (clone $movements)->sum('cost_amount'),
            $before->cost_left,
            $after->cost_left
        );

        $this->assertDecimal(
            '0',
            $after->uses_left,
            4
        );
    }

    public function test_instrument_usage_preserves_physical_quantity(): void
    {
        $before = $this->materialRow(
            $this->historical(self::POSTING_DATE),
            self::INSTRUMENT_ID
        );

        $this->postAct();

        $after = $this->materialRow(
            $this->historical(self::POSTING_DATE),
            self::INSTRUMENT_ID
        );

        $this->assertTrue($after->is_instrument);

        $this->assertDecimal(
            (string) $before->qty,
            $after->qty,
            4
        );

        $this->assertDecimal(
            (string) $before->fact_qty,
            $after->fact_qty,
            4
        );

        $this->assertDecrease(
            '1',
            $before->uses_left,
            $after->uses_left,
            4
        );

        $this->assertDecrease(
            '15.70',
            $before->cost_left,
            $after->cost_left
        );

        $this->assertSame(
            (int) $before->batches_count,
            (int) $after->batches_count
        );
    }

    public function test_breakage_reduces_historical_resource_and_cost(): void
    {
        $before = $this->materialRow(
            $this->historical(self::POSTING_DATE),
            self::INSTRUMENT_ID
        );

        $this->postAct(true);

        $after = $this->materialRow(
            $this->historical(self::POSTING_DATE),
            self::INSTRUMENT_ID
        );

        $this->assertDecrease(
            '1',
            $before->qty,
            $after->qty,
            4
        );

        $this->assertDecrease(
            '1',
            $before->fact_qty,
            $after->fact_qty,
            4
        );

        $this->assertDecrease(
            '20',
            $before->uses_left,
            $after->uses_left,
            4
        );

        // 15.70 — использование.
        // 298.30 — остаточная стоимость при поломке.
        $this->assertDecrease(
            '314.00',
            $before->cost_left,
            $after->cost_left
        );

        $this->assertSame(
            (int) $before->batches_count - 1,
            (int) $after->batches_count
        );

        $batch = $this->batchRow(
            $this->turnover(
                self::POSTING_DATE,
                self::POSTING_DATE
            ),
            self::BROKEN_BATCH_ID
        );

        $this->assertDecimal('1', $batch->outcome_qty, 4);
        $this->assertDecimal('1', $batch->outcome_fact_qty, 4);
        $this->assertDecimal('20', $batch->outcome_uses, 4);
        $this->assertDecimal('314.00', $batch->outcome_cost);

        $this->assertDecimal('0', $batch->closing_qty, 4);
        $this->assertDecimal('0', $batch->closing_fact_qty, 4);
        $this->assertDecimal('0', $batch->closing_uses, 4);
        $this->assertDecimal('0.00', $batch->closing_cost);
    }

    public function test_turnover_reflects_normal_act_expense(): void
    {
        $before = $this->historical(self::DATE_BEFORE);

        $this->postAct();

        $rows = $this->turnover(
            self::POSTING_DATE,
            self::POSTING_DATE
        );

        $this->assertDecimal(
            $this->sumColumn($before, 'cost_left'),
            $this->sumColumn($rows, 'opening_cost')
        );

        $this->assertDecimal(
            '0.00',
            $this->sumColumn($rows, 'income_cost')
        );

        $this->assertDecimal(
            '226.53',
            $this->sumColumn($rows, 'outcome_cost')
        );

        $this->assertDecimal(
            $this->sumColumn(
                $this->historical(self::POSTING_DATE),
                'cost_left'
            ),
            $this->sumColumn($rows, 'closing_cost')
        );

        $this->assertTurnoverInvariants($rows);
    }

    public function test_breakage_is_not_counted_twice_in_history(): void
    {
        $before = $this->historical(self::DATE_BEFORE);

        $this->postAct(true);

        $after = $this->historical(self::POSTING_DATE);

        $this->assertDecrease(
            '524.83',
            $this->sumColumn($before, 'cost_left'),
            $this->sumColumn($after, 'cost_left')
        );

        $rows = $this->turnover(
            self::POSTING_DATE,
            self::POSTING_DATE
        );

        $this->assertDecimal(
            '0.00',
            $this->sumColumn($rows, 'income_cost')
        );

        $this->assertDecimal(
            '524.83',
            $this->sumColumn($rows, 'outcome_cost')
        );

        $financial = DB::table('act_service_financials')
            ->where('act_id', self::ACT_ID)
            ->sole();

        $this->assertDecimal(
            '226.53',
            $financial->materials_cost
        );

        $this->assertDecimal(
            '298.30',
            $financial->loss_amount
        );

        $this->assertDecimal(
            '-91.91',
            $financial->margin_after_losses
        );

        $this->assertTurnoverInvariants($rows);

        $this->assertBalancesMatch(
            $this->current(),
            $after
        );
    }

    public function test_breakage_does_not_change_previous_day(): void
    {
        $before = $this->historical(self::DATE_BEFORE);

        $this->postAct(true);

        $after = $this->historical(self::DATE_BEFORE);

        $this->assertBalancesMatch(
            $before,
            $after
        );

        $instrument = $this->materialRow(
            $after,
            self::INSTRUMENT_ID
        );

        $this->assertDecimal(
            '20',
            $instrument->uses_left,
            4
        );

        $this->assertDecimal(
            '314.00',
            $instrument->cost_left
        );
    }

    public function test_next_day_preserves_balance_after_breakage(): void
    {
        $this->postAct(true);

        $postingDay = $this->historical(
            self::POSTING_DATE
        );

        $nextDay = $this->historical(
            self::DATE_AFTER
        );

        $this->assertBalancesMatch(
            $postingDay,
            $nextDay
        );

        $rows = $this->turnover(
            self::DATE_AFTER,
            self::DATE_AFTER
        );

        $this->assertDecimal(
            '0.00',
            $this->sumColumn($rows, 'income_cost')
        );

        $this->assertDecimal(
            '0.00',
            $this->sumColumn($rows, 'outcome_cost')
        );

        $this->assertDecimal(
            $this->sumColumn($rows, 'opening_cost'),
            $this->sumColumn($rows, 'closing_cost')
        );

        $this->assertTurnoverInvariants($rows);
    }

    public function test_rollback_restores_all_report_states(): void
    {
        $historicalBefore = $this->historical(
            self::POSTING_DATE
        );

        $previousDayBefore = $this->historical(
            self::DATE_BEFORE
        );

        $currentBefore = $this->current();

        $turnoverBefore = $this->turnover(
            self::POSTING_DATE,
            self::POSTING_DATE
        );

        $this->postAct(true);

        $historicalAfter = $this->historical(
            self::POSTING_DATE
        );

        $this->assertDecrease(
            '524.83',
            $this->sumColumn(
                $historicalBefore,
                'cost_left'
            ),
            $this->sumColumn(
                $historicalAfter,
                'cost_left'
            )
        );

        DB::rollBack();

        $this->assertSame(
            0,
            DB::transactionLevel()
        );

        $this->assertBalancesMatch(
            $historicalBefore,
            $this->historical(self::POSTING_DATE)
        );

        $this->assertBalancesMatch(
            $previousDayBefore,
            $this->historical(self::DATE_BEFORE)
        );

        $this->assertBalancesMatch(
            $currentBefore,
            $this->current()
        );

        $this->assertEquals(
            $turnoverBefore,
            $this->turnover(
                self::POSTING_DATE,
                self::POSTING_DATE
            )
        );

        $this->assertSame(
            'draft',
            DB::table('acts')
                ->where('id', self::ACT_ID)
                ->value('status')
        );

        $this->assertSame(
            0,
            $this->actMovements()->count()
        );
    }
}