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