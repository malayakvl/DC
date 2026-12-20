<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Services\Act\ActPostingService;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StoreTurnoverIntegrationTest extends TestCase
{
    private const CLINIC_ID = 1;
    private const SCHEMA = 'clinic_1';
    private const ACT_ID = 9633;
    private const STORE_ID = 2;

    private const INSTRUMENT_ID = 16;
    private const BROKEN_BATCH_ID = 196;

    private const DATE_START = '2026-12-01';
    private const DATE_BEFORE = '2026-12-16';
    private const POSTING_DATE = '2026-12-17';
    private const DATE_AFTER = '2026-12-18';

    private const METRICS = [
        'qty' => 'qty',
        'fact_qty' => 'fact_qty',
        'uses' => 'uses_left',
        'cost' => 'cost_left',
    ];

    private const BATCH_METRICS = [
        'qty' => 'qty_left',
        'fact_qty' => 'fact_qty_left',
        'uses' => 'uses_left',
        'cost' => 'cost_left',
    ];

    private string $originalSearchPath;

    protected function setUp(): void
    {
        parent::setUp();

        if (
            !app()->environment('testing')
            || DB::connection()->getDatabaseName()
            !== 'dentalcare_test'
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
            if (isset($this->originalSearchPath)) {
                while (DB::transactionLevel() > 0) {
                    DB::rollBack();
                }

                DB::selectOne(
                    "SELECT set_config('search_path', ?, false)",
                    [$this->originalSearchPath]
                );
            }
        } finally {
            parent::tearDown();
        }
    }

    // --------------------------------------------------
    // Real act posting
    // --------------------------------------------------

    private function rows(bool $broken = false): array
    {
        $rows = [
            [
                'row_id' => 'turnover-integration-act-test',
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

        // Controlled date inside the test transaction only.
        $updated = $this->actMovements()->update([
            'created_at' => self::POSTING_DATE . ' 12:00:00',
        ]);

        $this->assertSame(
            $expectedMovements,
            $updated
        );
    }

    // --------------------------------------------------
    // Report helpers
    // --------------------------------------------------

    private function turnover(
        string $from = self::POSTING_DATE,
        string $to = self::POSTING_DATE,
        bool $hideInactive = false,
        int $page = 1,
        int $perPage = 100
    ): array {
        $result = DB::selectOne(
            '
                SELECT core.get_store_turnover_report(
                    CAST(? AS text),
                    CAST(? AS bigint),
                    CAST(? AS date),
                    CAST(? AS date),
                    NULL::bigint,
                    NULL::text,
                    NULL::boolean,
                    CAST(? AS boolean),
                    CAST(? AS integer),
                    CAST(? AS integer)
                ) AS report
            ',
            [
                self::SCHEMA,
                self::STORE_ID,
                $from,
                $to,
                $hideInactive ? 1 : 0,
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
        int $materialId,
        string $from = self::POSTING_DATE,
        string $to = self::POSTING_DATE,
        int $page = 1,
        int $perPage = 100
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
                self::SCHEMA,
                self::STORE_ID,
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

    private function balances(?string $date = null): array
    {
        if ($date === null) {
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

    private function batches(?string $date = null): array
    {
        $result = DB::selectOne(
            '
                SELECT core.get_store_batches_report(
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
                ) AS report
            ',
            [
                self::SCHEMA,
                self::STORE_ID,
                $date,
            ]
        );

        return json_decode(
            $result->report,
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    }

    private function materialRow(
        array $report,
        int $materialId
    ): array {
        $rows = collect($report['data'])
            ->filter(
                fn (array $row) =>
                    (int) $row['material_id'] === $materialId
            )
            ->values();

        $this->assertCount(
            1,
            $rows,
            "Material {$materialId} must appear once."
        );

        return $rows->first();
    }

    // --------------------------------------------------
    // Decimal assertions
    // --------------------------------------------------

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

    private function metricScale(string $metric): int
    {
        return $metric === 'cost' ? 2 : 4;
    }

    private function assertCostSummary(
        array $report,
        string $opening,
        string $income,
        string $outcome,
        string $closing
    ): void {
        $summary = $report['summary'];

        $this->assertDecimal(
            $opening,
            $summary['opening_cost']
        );

        $this->assertDecimal(
            $income,
            $summary['income_cost']
        );

        $this->assertDecimal(
            $outcome,
            $summary['outcome_cost']
        );

        $this->assertDecimal(
            $closing,
            $summary['closing_cost']
        );
    }

    private function assertTurnoverInvariants(
        array $report
    ): void {
        $this->assertNotEmpty($report['data']);

        $this->assertEquals(
            $report['pagination']['total'],
            count($report['data'])
        );

        foreach ($report['data'] as $row) {
            foreach (self::METRICS as $metric => $field) {
                $scale = $this->metricScale($metric);

                $opening = (string) $row["opening_{$metric}"];
                $income = (string) $row["income_{$metric}"];
                $outcome = (string) $row["outcome_{$metric}"];
                $closing = (string) $row["closing_{$metric}"];

                $expected = bcsub(
                    bcadd($opening, $income, $scale),
                    $outcome,
                    $scale
                );

                $this->assertDecimal(
                    $expected,
                    $closing,
                    $scale,
                    "Material {$row['material_id']}: "
                    . "invalid {$metric} invariant"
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

    // --------------------------------------------------
    // Cross-report reconciliation
    // --------------------------------------------------

    private function assertReportsMatch(
        string $from,
        string $to,
        bool $compareCurrent = false
    ): void {
        $report = $this->turnover($from, $to);

        $this->assertTurnoverInvariants($report);

        $turnover = collect($report['data'])
            ->keyBy('material_id');

        $balances = collect(
            $this->balances($to)
        )->keyBy('material_id');

        $batchReport = $this->batches($to);

        $this->assertEquals(
            $batchReport['pagination']['total'],
            count($batchReport['data'])
        );

        $batches = collect($batchReport['data'])
            ->groupBy('material_id');

        $current = $compareCurrent
            ? collect($this->balances())->keyBy('material_id')
            : collect();

        $materialIds = $turnover->keys()
            ->merge($balances->keys())
            ->merge($batches->keys())
            ->merge($current->keys())
            ->unique()
            ->values();

        foreach ($materialIds as $materialId) {
            $row = $turnover->get($materialId);

            $balance = $balances->get($materialId);

            $materialBatches = $batches->get(
                $materialId,
                collect()
            );

            foreach (
                self::METRICS as $metric => $balanceField
            ) {
                $scale = $this->metricScale($metric);

                $closing = (string) (
                    $row["closing_{$metric}"] ?? 0
                );

                $this->assertDecimal(
                    $closing,
                    $balance->{$balanceField} ?? 0,
                    $scale,
                    "Material {$materialId}: "
                    . "historical balance mismatch {$metric}"
                );

                $batchField = self::BATCH_METRICS[$metric];

                $batchSum = '0';

                foreach ($materialBatches as $batch) {
                    $batchSum = bcadd(
                        $batchSum,
                        (string) ($batch[$batchField] ?? 0),
                        $scale
                    );
                }

                $this->assertDecimal(
                    $closing,
                    $batchSum,
                    $scale,
                    "Material {$materialId}: "
                    . "batch balance mismatch {$metric}"
                );

                if ($compareCurrent) {
                    $currentBalance = $current->get(
                        $materialId
                    );

                    $this->assertDecimal(
                        $closing,
                        $currentBalance->{$balanceField} ?? 0,
                        $scale,
                        "Material {$materialId}: "
                        . "current balance mismatch {$metric}"
                    );
                }
            }
        }

        $this->assertDecimal(
            (string) $report['summary']['closing_cost'],
            $batchReport['summary']['cost_total']
        );

        $balanceCost = '0';

        foreach ($balances as $balance) {
            $balanceCost = bcadd(
                $balanceCost,
                (string) $balance->cost_left,
                2
            );
        }

        $this->assertDecimal(
            (string) $report['summary']['closing_cost'],
            $balanceCost
        );
    }

    private function assertOpeningMatchesPreviousDay(
        array $report
    ): void {
        $previous = collect(
            $this->balances(self::DATE_BEFORE)
        )->keyBy('material_id');

        $turnover = collect($report['data'])
            ->keyBy('material_id');

        $materialIds = $previous->keys()
            ->merge($turnover->keys())
            ->unique();

        foreach ($materialIds as $materialId) {
            $balance = $previous->get($materialId);
            $row = $turnover->get($materialId);

            foreach (self::METRICS as $metric => $field) {
                $this->assertDecimal(
                    (string) ($balance->{$field} ?? 0),
                    $row["opening_{$metric}"] ?? 0,
                    $this->metricScale($metric),
                    "Material {$materialId}: "
                    . "opening balance mismatch {$metric}"
                );
            }
        }
    }

    // --------------------------------------------------
    // Posting scenarios
    // --------------------------------------------------

    public static function postingScenarios(): iterable
    {
        yield 'normal act' => [
            false,
            '226.53',
            '51933.47',
            6,
        ];

        yield 'act with breakage' => [
            true,
            '524.83',
            '51635.17',
            7,
        ];
    }

    public function test_draft_act_does_not_affect_turnover(): void
    {
        $report = $this->turnover();

        $this->assertCostSummary(
            $report,
            '52160.00',
            '0.00',
            '0.00',
            '52160.00'
        );

        $this->assertEquals(
            0,
            $report['summary']['materials_with_movements_count']
        );

        $this->assertEquals(
            33,
            $report['summary']['materials_count']
        );

        $this->assertTurnoverInvariants($report);

        $this->assertOpeningMatchesPreviousDay($report);

        $this->assertReportsMatch(
            self::POSTING_DATE,
            self::POSTING_DATE,
            true
        );
    }

    #[DataProvider('postingScenarios')]
    public function test_posted_act_changes_turnover_summary(
        bool $broken,
        string $expense,
        string $closing,
        int $movementsCount
    ): void {
        $this->postAct($broken);

        $report = $this->turnover();

        $this->assertCostSummary(
            $report,
            '52160.00',
            '0.00',
            $expense,
            $closing
        );

        $this->assertSame(
            $movementsCount,
            $this->actMovements()->count()
        );

        $this->assertEquals(
            33,
            $report['summary']['materials_count']
        );

        $this->assertEquals(
            4,
            $report['summary']['materials_with_movements_count']
        );

        $this->assertEquals(
            29,
            $report['summary']['materials_without_movements_count']
        );

        $this->assertTurnoverInvariants($report);

        $this->assertOpeningMatchesPreviousDay($report);
    }

    #[DataProvider('postingScenarios')]
    public function test_full_period_includes_income_and_act_expense(
        bool $broken,
        string $expense,
        string $closing,
        int $movementsCount
    ): void {
        $this->postAct($broken);

        $report = $this->turnover(
            self::DATE_START,
            self::POSTING_DATE
        );

        $this->assertCostSummary(
            $report,
            '0.00',
            '52160.00',
            $expense,
            $closing
        );

        $this->assertTurnoverInvariants($report);
    }

    #[DataProvider('postingScenarios')]
    public function test_three_reports_match_after_real_posting(
        bool $broken,
        string $expense,
        string $closing,
        int $movementsCount
    ): void {
        $this->postAct($broken);

        $this->assertReportsMatch(
            self::DATE_START,
            self::DATE_BEFORE
        );

        $this->assertReportsMatch(
            self::POSTING_DATE,
            self::POSTING_DATE,
            true
        );

        $this->assertReportsMatch(
            self::DATE_START,
            self::POSTING_DATE,
            true
        );

        $this->assertReportsMatch(
            self::DATE_AFTER,
            self::DATE_AFTER,
            true
        );
    }

    // --------------------------------------------------
    // Real consumable expense
    // --------------------------------------------------

    public function test_consumable_turnover_matches_act_movements(): void
    {
        $this->postAct();

        $row = $this->materialRow(
            $this->turnover(),
            2
        );

        $this->assertFalse($row['is_instrument']);

        $movements = $this->actMovements()
            ->where('material_id', 2)
            ->where('direction', -1);

        $this->assertGreaterThan(
            0,
            (clone $movements)->count()
        );

        $fields = [
            'qty' => 'qty',
            'fact_qty' => 'fact_qty',
            'uses' => 'uses_qty',
            'cost' => 'cost_amount',
        ];

        foreach ($fields as $metric => $column) {
            $this->assertDecimal(
                (string) (clone $movements)->sum($column),
                $row["outcome_{$metric}"],
                $this->metricScale($metric)
            );
        }

        $this->assertDecimal(
            '0',
            $row['outcome_uses'],
            4
        );

        $this->assertTrue($row['has_movements']);
    }

    // --------------------------------------------------
    // Instrument usage and breakage
    // --------------------------------------------------

    public function test_instrument_usage_preserves_quantity(): void
    {
        $this->postAct();

        $row = $this->materialRow(
            $this->turnover(),
            self::INSTRUMENT_ID
        );

        $this->assertTrue($row['is_instrument']);
        $this->assertTrue($row['has_movements']);

        $this->assertDecimal(
            '0',
            $row['outcome_qty'],
            4
        );

        $this->assertDecimal(
            '0',
            $row['outcome_fact_qty'],
            4
        );

        $this->assertDecimal(
            '1',
            $row['outcome_uses'],
            4
        );

        $this->assertDecimal(
            '15.70',
            $row['outcome_cost']
        );

        $this->assertDecimal(
            '19',
            $row['closing_uses'],
            4
        );

        $this->assertDecimal(
            '298.30',
            $row['closing_cost']
        );

        $this->assertDecimal(
            (string) $row['opening_qty'],
            $row['closing_qty'],
            4
        );

        $this->assertDecimal(
            (string) $row['opening_fact_qty'],
            $row['closing_fact_qty'],
            4
        );
    }

    public function test_breakage_consumes_remaining_resource_and_cost(): void
    {
        $this->postAct(true);

        $row = $this->materialRow(
            $this->turnover(),
            self::INSTRUMENT_ID
        );

        $this->assertTrue($row['is_instrument']);
        $this->assertTrue($row['has_movements']);

        $this->assertDecimal(
            '1',
            $row['outcome_qty'],
            4
        );

        $this->assertDecimal(
            '1',
            $row['outcome_fact_qty'],
            4
        );

        $this->assertDecimal(
            '20',
            $row['outcome_uses'],
            4
        );

        $this->assertDecimal(
            '314.00',
            $row['outcome_cost']
        );

        foreach (self::METRICS as $metric => $field) {
            $this->assertDecimal(
                '0',
                $row["closing_{$metric}"],
                $this->metricScale($metric)
            );
        }

        $this->assertFalse(
            $row['has_closing_balance']
        );
    }

    public function test_fully_consumed_instrument_remains_visible(): void
    {
        $this->postAct(true);

        $report = $this->turnover(
            self::POSTING_DATE,
            self::POSTING_DATE,
            true
        );

        $row = $this->materialRow(
            $report,
            self::INSTRUMENT_ID
        );

        $this->assertTrue($row['has_movements']);
        $this->assertTrue($row['has_opening_balance']);
        $this->assertFalse($row['has_closing_balance']);

        $this->assertDecimal(
            '314.00',
            $row['outcome_cost']
        );

        $this->assertDecimal(
            '0.00',
            $row['closing_cost']
        );
    }

    public function test_consumed_instrument_is_hidden_next_day(): void
    {
        $this->postAct(true);

        $visible = $this->turnover(
            self::DATE_AFTER,
            self::DATE_AFTER,
            false
        );

        $row = $this->materialRow(
            $visible,
            self::INSTRUMENT_ID
        );

        $this->assertFalse($row['has_movements']);
        $this->assertFalse($row['has_opening_balance']);
        $this->assertFalse($row['has_closing_balance']);

        $hidden = $this->turnover(
            self::DATE_AFTER,
            self::DATE_AFTER,
            true
        );

        $this->assertFalse(
            collect($hidden['data'])->contains(
                fn (array $item) =>
                    (int) $item['material_id']
                    === self::INSTRUMENT_ID
            )
        );

        $this->assertDecimal(
            (string) $visible['summary']['closing_cost'],
            $hidden['summary']['closing_cost']
        );
    }

    // --------------------------------------------------
    // Real movement details
    // --------------------------------------------------

    #[DataProvider('postingScenarios')]
    public function test_details_match_all_real_act_movements(
        bool $broken,
        string $expense,
        string $closing,
        int $movementsCount
    ): void {
        $this->postAct($broken);

        $report = $this->turnover();

        $actualIds = [];
        $totalExpense = '0';

        $movementMaterials = $this->actMovements()
            ->distinct()
            ->pluck('material_id');

        foreach ($movementMaterials as $materialId) {
            $materialId = (int) $materialId;

            $details = $this->details($materialId);

            $expected = $this->actMovements()
                ->where('material_id', $materialId)
                ->orderBy('created_at')
                ->orderBy('id')
                ->get()
                ->values();

            $this->assertCount(
                $expected->count(),
                $details['data']
            );

            $this->assertEquals(
                $expected->count(),
                $details['summary']['movements_count']
            );

            $this->assertEquals(
                $expected->count(),
                $details['summary']['outcome_movements_count']
            );

            $this->assertEquals(
                0,
                $details['summary']['income_movements_count']
            );

            $this->assertDecimal(
                '0.00',
                $details['summary']['income_cost']
            );

            $turnoverRow = $this->materialRow(
                $report,
                $materialId
            );

            $running = [];

            foreach (self::METRICS as $metric => $field) {
                $running[$metric] = (string)
                $turnoverRow["opening_{$metric}"];
            }

            $movementFields = [
                'qty' => 'qty',
                'fact_qty' => 'fact_qty',
                'uses' => 'uses_qty',
                'cost' => 'cost_amount',
            ];

            foreach ($details['data'] as $index => $row) {
                $movement = $expected[$index];

                $actualIds[] = (int) $row['movement_id'];

                $this->assertEquals(
                    $movement->id,
                    $row['movement_id']
                );

                $this->assertEquals(
                    $movement->batch_id,
                    $row['batch_id']
                );

                $this->assertEquals(
                    $movement->act_item_id,
                    $row['act_item_id']
                );

                $this->assertEquals(
                    self::ACT_ID,
                    $row['document_id']
                );

                $this->assertEquals(
                    self::STORE_ID,
                    $row['store_id']
                );

                $this->assertEquals(
                    $materialId,
                    $row['material_id']
                );

                $this->assertSame(
                    'act',
                    $row['document_type']
                );

                $this->assertEquals(-1, $row['direction']);

                $this->assertDecimal(
                    (string) $movement->price_per_unit,
                    $row['price_per_unit'],
                    8
                );

                foreach (
                    $movementFields as $metric => $column
                ) {
                    $scale = $this->metricScale($metric);

                    $this->assertDecimal(
                        (string) $movement->{$column},
                        $row[$column],
                        $scale
                    );

                    $running[$metric] = bcsub(
                        $running[$metric],
                        (string) $movement->{$column},
                        $scale
                    );

                    $this->assertDecimal(
                        $running[$metric],
                        $row["running_{$metric}"],
                        $scale,
                        "Movement {$row['movement_id']}: "
                        . "running {$metric} mismatch"
                    );
                }

                $totalExpense = bcadd(
                    $totalExpense,
                    (string) $row['cost_amount'],
                    2
                );
            }

            foreach (self::METRICS as $metric => $field) {
                $this->assertDecimal(
                    (string) $turnoverRow["closing_{$metric}"],
                    $running[$metric],
                    $this->metricScale($metric)
                );
            }

            $this->assertDecimal(
                (string) $turnoverRow['outcome_cost'],
                $details['summary']['outcome_cost']
            );
        }

        $expectedIds = $this->actMovements()
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        sort($actualIds);

        $this->assertSame($expectedIds, $actualIds);

        $this->assertCount(
            $movementsCount,
            array_unique($actualIds)
        );

        $this->assertDecimal(
            $expense,
            $totalExpense
        );

        $this->assertDecimal(
            $expense,
            $report['summary']['outcome_cost']
        );
    }

    public function test_breakage_details_preserve_both_operations(): void
    {
        $this->postAct(true);

        $report = $this->details(
            self::INSTRUMENT_ID
        );

        $rows = collect($report['data'])
            ->where('batch_id', self::BROKEN_BATCH_ID)
            ->values();

        $this->assertCount(2, $rows);

        $usage = $rows[0];
        $breakage = $rows[1];

        $this->assertDecimal(
            '1',
            $usage['uses_qty'],
            4
        );

        $this->assertDecimal(
            '15.70',
            $usage['cost_amount']
        );

        $this->assertDecimal(
            '19',
            $usage['running_uses'],
            4
        );

        $this->assertDecimal(
            '298.30',
            $usage['running_cost']
        );

        $this->assertDecimal(
            '19',
            $breakage['uses_qty'],
            4
        );

        $this->assertDecimal(
            '298.30',
            $breakage['cost_amount']
        );

        foreach (self::METRICS as $metric => $field) {
            $this->assertDecimal(
                '0',
                $breakage["running_{$metric}"],
                $this->metricScale($metric)
            );
        }

        $this->assertDecimal(
            '314.00',
            $report['summary']['outcome_cost']
        );
    }

    public function test_real_details_pagination_preserves_running_balance(): void
    {
        $this->postAct(true);

        $full = $this->details(
            self::INSTRUMENT_ID
        );

        $first = $this->details(
            self::INSTRUMENT_ID,
            self::POSTING_DATE,
            self::POSTING_DATE,
            1,
            1
        );

        $second = $this->details(
            self::INSTRUMENT_ID,
            self::POSTING_DATE,
            self::POSTING_DATE,
            2,
            1
        );

        $this->assertCount(2, $full['data']);
        $this->assertCount(1, $first['data']);
        $this->assertCount(1, $second['data']);

        $this->assertSame(
            $full['data'],
            array_merge(
                $first['data'],
                $second['data']
            )
        );

        $this->assertSame(
            $full['summary'],
            $first['summary']
        );

        $this->assertSame(
            $full['summary'],
            $second['summary']
        );

        $this->assertDecimal(
            '298.30',
            $first['data'][0]['running_cost']
        );

        $this->assertDecimal(
            '0.00',
            $second['data'][0]['running_cost']
        );
    }

    // --------------------------------------------------
    // Historical consistency
    // --------------------------------------------------

    #[DataProvider('postingScenarios')]
    public function test_posting_does_not_change_previous_turnover(
        bool $broken,
        string $expense,
        string $closing,
        int $movementsCount
    ): void {
        $before = $this->turnover(
            self::DATE_START,
            self::DATE_BEFORE
        );

        $detailsBefore = $this->details(
            self::INSTRUMENT_ID,
            self::DATE_START,
            self::DATE_BEFORE
        );

        $this->postAct($broken);

        $after = $this->turnover(
            self::DATE_START,
            self::DATE_BEFORE
        );

        $detailsAfter = $this->details(
            self::INSTRUMENT_ID,
            self::DATE_START,
            self::DATE_BEFORE
        );

        $this->assertSame($before, $after);

        $this->assertSame(
            $detailsBefore,
            $detailsAfter
        );
    }

    #[DataProvider('postingScenarios')]
    public function test_next_day_opening_matches_previous_closing(
        bool $broken,
        string $expense,
        string $closing,
        int $movementsCount
    ): void {
        $this->postAct($broken);

        $postingDay = $this->turnover();

        $nextDay = $this->turnover(
            self::DATE_AFTER,
            self::DATE_AFTER
        );

        $this->assertCostSummary(
            $nextDay,
            $closing,
            '0.00',
            '0.00',
            $closing
        );

        $nextRows = collect($nextDay['data'])
            ->keyBy('material_id');

        foreach ($postingDay['data'] as $row) {
            $next = $nextRows->get(
                $row['material_id']
            );

            $this->assertNotNull($next);

            $this->assertFalse($next['has_movements']);

            foreach (self::METRICS as $metric => $field) {
                $scale = $this->metricScale($metric);

                $this->assertDecimal(
                    (string) $row["closing_{$metric}"],
                    $next["opening_{$metric}"],
                    $scale
                );

                $this->assertDecimal(
                    (string) $row["closing_{$metric}"],
                    $next["closing_{$metric}"],
                    $scale
                );

                $this->assertDecimal(
                    '0',
                    $next["income_{$metric}"],
                    $scale
                );

                $this->assertDecimal(
                    '0',
                    $next["outcome_{$metric}"],
                    $scale
                );
            }
        }

        $this->assertEquals(
            0,
            $nextDay['summary']['materials_with_movements_count']
        );
    }

    // --------------------------------------------------
    // Financial consistency
    // --------------------------------------------------

    public function test_breakage_is_not_counted_twice(): void
    {
        $this->postAct(true);

        $report = $this->turnover();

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

        $expectedExpense = bcadd(
            (string) $financial->materials_cost,
            (string) $financial->loss_amount,
            2
        );

        $this->assertDecimal(
            '524.83',
            $expectedExpense
        );

        $this->assertDecimal(
            $expectedExpense,
            $report['summary']['outcome_cost']
        );

        $this->assertDecimal(
            '-91.91',
            $financial->margin_after_losses
        );
    }

    // --------------------------------------------------
    // Read-only behavior
    // --------------------------------------------------

    private function stockSnapshot(): array
    {
        return [
            'balances' => DB::table('store_balances')
                ->where('store_id', self::STORE_ID)
                ->orderBy('material_id')
                ->get()
                ->toArray(),

            'batches' => DB::table('store_batches')
                ->where('store_id', self::STORE_ID)
                ->orderBy('id')
                ->get()
                ->toArray(),

            'movements' => DB::table('store_movements')
                ->where('store_id', self::STORE_ID)
                ->orderBy('id')
                ->get()
                ->toArray(),

            'act' => DB::table('acts')
                ->where('id', self::ACT_ID)
                ->sole(),
        ];
    }

    public function test_reports_do_not_modify_posted_stock(): void
    {
        $this->postAct(true);

        $before = $this->stockSnapshot();

        foreach ([
                     [self::DATE_START, self::DATE_BEFORE],
                     [self::POSTING_DATE, self::POSTING_DATE],
                     [self::DATE_START, self::POSTING_DATE],
                     [self::DATE_AFTER, self::DATE_AFTER],
                 ] as [$from, $to]) {
            $this->turnover($from, $to);

            $this->turnover(
                $from,
                $to,
                true,
                2,
                5
            );

            foreach ([2, 13, 16, 29] as $materialId) {
                $this->details(
                    $materialId,
                    $from,
                    $to
                );
            }
        }

        $this->assertEquals(
            $before,
            $this->stockSnapshot()
        );
    }

    // --------------------------------------------------
    // Rollback consistency
    // --------------------------------------------------

    #[DataProvider('postingScenarios')]
    public function test_rollback_restores_all_reports(
        bool $broken,
        string $expense,
        string $closing,
        int $movementsCount
    ): void {
        $before = [
            'turnover' => $this->turnover(),

            'details' => $this->details(
                self::INSTRUMENT_ID
            ),

            'balances' => $this->balances(),

            'historical' => $this->balances(
                self::POSTING_DATE
            ),

            'batches' => $this->batches(),

            'stock' => $this->stockSnapshot(),
        ];

        $this->postAct($broken);

        $this->assertDecimal(
            $closing,
            $this->turnover()['summary']['closing_cost']
        );

        DB::rollBack();

        $this->assertSame(
            0,
            DB::transactionLevel()
        );

        $this->assertSame(
            $before['turnover'],
            $this->turnover()
        );

        $this->assertSame(
            $before['details'],
            $this->details(self::INSTRUMENT_ID)
        );

        $this->assertEquals(
            $before['balances'],
            $this->balances()
        );

        $this->assertEquals(
            $before['historical'],
            $this->balances(self::POSTING_DATE)
        );

        $this->assertSame(
            $before['batches'],
            $this->batches()
        );

        $this->assertEquals(
            $before['stock'],
            $this->stockSnapshot()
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