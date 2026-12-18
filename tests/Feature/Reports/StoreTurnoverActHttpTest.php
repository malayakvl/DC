<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Services\Act\ActPostingService;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ClinicTestCase;

class StoreTurnoverActHttpTest extends ClinicTestCase
{
    private const CLINIC_ID = 1;
    private const ACT_ID = 9633;
    private const STORE_ID = 2;
    private const BROKEN_BATCH_ID = 196;

    private const DATE_BEFORE = '2026-12-16';
    private const POSTING_DATE = '2026-12-17';

    private function rows(bool $broken = false): array
    {
        $rows = [
            [
                'row_id' => 'turnover-report-act-test',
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
        return DB::table(
            $this->clinicTable('store_movements')
        )
            ->where('store_id', self::STORE_ID)
            ->where('document_type', 'act')
            ->where('document_id', self::ACT_ID);
    }

    private function assertDecimal(
        string $expected,
        mixed $actual,
        int $scale = 2
    ): void {
        $this->assertNotNull($actual);

        $this->assertSame(
            0,
            bccomp((string) $actual, $expected, $scale),
            "Expected {$expected}, got {$actual}"
        );
    }

    private function prepareContext(): void
    {
        $this->assertTrue(
            app()->environment('testing')
        );

        $this->assertSame(
            'dentalcare_test',
            DB::connection()->getDatabaseName()
        );

        $this->assertSame(
            1,
            DB::transactionLevel()
        );

        $this->createClinicContext([
            'report-view',
            'store-view',
        ]);

        DB::table('core.clinics')
            ->where('id', self::CLINIC_ID)
            ->update([
                'user_id' => $this->clinicUser->id,
            ]);

        $this->assertSame(
            'draft',
            DB::table($this->clinicTable('acts'))
                ->where('id', self::ACT_ID)
                ->value('status')
        );

        $this->assertSame(
            0,
            $this->actMovements()->count()
        );
    }

    private function postAct(bool $broken = false): void
    {
        $path = DB::selectOne(
            'SHOW search_path'
        )->search_path;

        try {
            DB::selectOne(
                "SELECT set_config('search_path', ?, false)",
                [$this->clinicSchema() . ', public, core']
            );

            $result = app(ActPostingService::class)->post(
                self::CLINIC_ID,
                self::ACT_ID,
                self::STORE_ID,
                $this->rows($broken)
            );

            $this->assertTrue($result['posted']);

            $act = DB::table(
                $this->clinicTable('acts')
            )
                ->where('id', self::ACT_ID)
                ->sole();

            $this->assertSame('posted', $act->status);

            $this->assertDecimal(
                '432.92',
                $act->total_amount
            );

            $this->assertSame(
                1,
                DB::transactionLevel()
            );

            $expectedMovements = $broken ? 7 : 6;

            $this->assertSame(
                $expectedMovements,
                $this->actMovements()->count()
            );

            // Контролируемая дата исключительно
            // внутри тестовой транзакции.
            $updated = $this->actMovements()->update([
                'created_at' =>
                    self::POSTING_DATE . ' 12:00:00',
            ]);

            $this->assertSame(
                $expectedMovements,
                $updated
            );
        } finally {
            DB::selectOne(
                "SELECT set_config('search_path', ?, false)",
                [$path]
            );
        }
    }

    private function snapshot(): array
    {
        $result = [];

        foreach ([
                     'store_balances',
                     'store_batches',
                     'store_movements',
                 ] as $table) {
            $query = DB::table(
                $this->clinicTable($table)
            );

            if ($table === 'store_balances') {
                $query
                    ->orderBy('store_id')
                    ->orderBy('material_id');
            } else {
                $query->orderBy('id');
            }

            $result[$table] = $query
                ->get()
                ->map(fn ($row) => (array) $row)
                ->all();
        }

        return $result;
    }

    private function report(string $date): array
    {
        $response = $this->get(route('reports.store.turnover', [
            'store_id' => self::STORE_ID,
            'date_from' => $date,
            'date_to' => $date,
            'hide_inactive' => 1,
            'per_page' => 100,
        ]));

        $response->assertOk()->assertInertia(
            fn (Assert $page) => $page
                ->component('Report/Store/Turnover')
                ->where('filters.store_id', self::STORE_ID)
                ->where('report.period.date_from', $date)
                ->where('report.period.date_to', $date)
                ->has('report.data')
                ->has('report.summary')
                ->etc()
        );

        $report = $response->viewData('page')['props']['report'];
        $this->assertSame(1, $report['pagination']['last_page']);
        $this->assertCount($report['pagination']['total'], $report['data']);

        return $report;
    }

    private function details(int $materialId): array
    {
        $response = $this->getJson(route('reports.store.turnover.details', [
            'store_id' => self::STORE_ID,
            'material_id' => $materialId,
            'date_from' => self::POSTING_DATE,
            'date_to' => self::POSTING_DATE,
            'per_page' => 100,
        ]));

        $response->assertOk()
            ->assertJsonPath('store_id', self::STORE_ID)
            ->assertJsonPath('material_id', $materialId)
            ->assertJsonPath('period.date_from', self::POSTING_DATE)
            ->assertJsonPath('period.date_to', self::POSTING_DATE)
            ->assertJsonPath('pagination.last_page', 1);

        $report = $response->json();
        $this->assertCount($report['pagination']['total'], $report['data']);
        return $report;
    }

    private function verifyActReport(bool $broken): void
    {
        $this->prepareContext();
        $beforeSnapshot = $this->snapshot();
        $previous = $this->report(self::DATE_BEFORE);
        $before = $this->report(self::POSTING_DATE);
        $this->assertDecimal('52160.00', $before['summary']['opening_cost']);
        $this->assertDecimal('52160.00', $before['summary']['closing_cost']);
        $this->assertDecimal('0', $before['summary']['outcome_cost']);
        $this->assertSame($beforeSnapshot, $this->snapshot());

        $this->postAct($broken);
        $afterSnapshot = $this->snapshot();
        $this->assertSame($previous, $this->report(self::DATE_BEFORE));
        $after = $this->report(self::POSTING_DATE);
        $this->assertDecimal('52160.00', $after['summary']['opening_cost']);
        $this->assertDecimal('0', $after['summary']['income_cost']);
        $this->assertDecimal($broken ? '524.83' : '226.53', $after['summary']['outcome_cost']);
        $this->assertDecimal($broken ? '51635.17' : '51933.47', $after['summary']['closing_cost']);

        $expectedMovements = $this->actMovements()->orderBy('id')->get()->keyBy('id');
        $seen = [];
        $rows = collect($after['data'])->keyBy('material_id');
        foreach ($expectedMovements->pluck('material_id')->unique() as $materialId) {
            $materialId = (int) $materialId;
            $row = $rows->get($materialId);
            $this->assertNotNull($row);
            $this->assertTrue($row['has_movements']);
            $details = $this->details($materialId);
            $this->assertNotEmpty($details['data']);
            $this->assertDecimal((string) $row['outcome_cost'], $details['summary']['outcome_cost']);
            $this->assertDecimal((string) $row['income_cost'], $details['summary']['income_cost']);

            $metrics = ['qty' => 'qty', 'fact_qty' => 'fact_qty', 'uses' => 'uses_qty', 'cost' => 'cost_amount'];
            $running = $income = $outcome = [];
            foreach ($metrics as $metric => $field) {
                $running[$metric] = (string) $row['opening_' . $metric];
                $income[$metric] = $outcome[$metric] = '0';
            }

            foreach ($details['data'] as $movement) {
                $id = (int) $movement['movement_id'];
                $expected = $expectedMovements->get($id);
                $this->assertNotNull($expected);
                $this->assertNotContains($id, $seen);
                $seen[] = $id;
                $this->assertSame('act', $movement['document_type']);
                $this->assertSame(self::ACT_ID, (int) $movement['document_id']);
                $this->assertSame(self::STORE_ID, (int) $movement['store_id']);
                $this->assertSame($materialId, (int) $movement['material_id']);
                $this->assertSame((int) $expected->batch_id, (int) $movement['batch_id']);
                $this->assertSame(-1, (int) $movement['direction']);
                foreach ($metrics as $metric => $field) {
                    $scale = $metric === 'cost' ? 2 : 4;
                    $this->assertDecimal((string) $expected->{$field}, $movement[$field], $scale);
                    $outcome[$metric] = bcadd($outcome[$metric], (string) $movement[$field], $scale);
                    $running[$metric] = bcsub($running[$metric], (string) $movement[$field], $scale);
                    $this->assertDecimal($running[$metric], $movement['running_' . $metric], $scale);
                }
            }
            foreach ($metrics as $metric => $field) {
                $scale = $metric === 'cost' ? 2 : 4;
                $this->assertDecimal($income[$metric], $row['income_' . $metric], $scale);
                $this->assertDecimal($outcome[$metric], $row['outcome_' . $metric], $scale);
                $this->assertDecimal($running[$metric], $row['closing_' . $metric], $scale);
            }
        }
        $this->assertEqualsCanonicalizing($expectedMovements->keys()->map(fn ($id) => (int) $id)->all(), $seen);

        // Batch-specific checks: material-level totals may include other batches.
        $batch = DB::table($this->clinicTable('store_batches'))->where('id', self::BROKEN_BATCH_ID)->sole();
        $this->assertDecimal($broken ? '0' : '19', $batch->uses_left, 4);
        $this->assertDecimal($broken ? '0' : '1', $batch->qty_left, 4);
        $this->assertDecimal($broken ? '0' : '1', $batch->fact_qty_left, 4);
        $this->assertDecimal($broken ? '0' : '298.30', $batch->cost_left);
        $this->assertSame($afterSnapshot, $this->snapshot());
    }

    public function test_http_turnover_after_normal_act(): void
    {
        $this->verifyActReport(false);
    }

    public function test_http_turnover_after_act_with_breakage(): void
    {
        $this->verifyActReport(true);
    }
}
