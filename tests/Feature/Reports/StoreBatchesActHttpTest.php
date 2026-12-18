<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Services\Act\ActPostingService;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ClinicTestCase;

class StoreBatchesActHttpTest extends ClinicTestCase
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
                'row_id' => 'batches-report-act-test',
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

    private function report(
        ?string $date = null,
        bool $hideZero = false
    ): array {
        $filters = [
            'store_id' => self::STORE_ID,
            'per_page' => 100,
            'hide_zero' => (int) $hideZero,
        ];

        if ($date !== null) {
            $filters['as_of'] = $date;
        }

        $response = $this->get(
            route('reports.store.batches', $filters)
        );

        $response
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('Report/Store/Batches', false)
                    ->where(
                        'filters.store_id',
                        self::STORE_ID
                    )
                    ->where('filters.as_of', $date)
                    ->where('filters.hide_zero', $hideZero)
                    ->where(
                        'report.report_date',
                        $date ?? now('Europe/Kyiv')->toDateString()
                    )
                    ->has('report.data')
                    ->has('report.summary')
                    ->etc()
            );

        $report = $response->viewData('page')['props']['report'];

        $this->assertSame(
            1,
            $report['pagination']['last_page']
        );

        $this->assertCount(
            $report['pagination']['total'],
            $report['data']
        );

        return $report;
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

    private function batchRow(
        array $report,
        int $batchId
    ): array {
        $rows = collect($report['data'])
            ->filter(
                fn (array $row) =>
                    (int) $row['batch_id'] === $batchId
            );

        $this->assertCount(
            1,
            $rows,
            "Batch {$batchId} must appear once."
        );

        return $rows->first();
    }

    private function assertReportsMatch(
        array $expected,
        array $actual
    ): void {
        $expectedRows = collect($expected['data'])
            ->keyBy('batch_id')
            ->sortKeys();

        $actualRows = collect($actual['data'])
            ->keyBy('batch_id')
            ->sortKeys();

        $this->assertSame(
            $expectedRows->keys()->all(),
            $actualRows->keys()->all()
        );

        foreach ($expectedRows as $batchId => $row) {
            $actualRow = $actualRows->get($batchId);

            // Эти поля зависят от даты отчёта,
            // а не от складских операций.
            unset(
                $row['expiry_status'],
                $row['days_until_expiry'],
                $actualRow['expiry_status'],
                $actualRow['days_until_expiry']
            );

            $this->assertEquals(
                $row,
                $actualRow,
                "Batch {$batchId}: report mismatch"
            );
        }

        $expectedSummary = $expected['summary'];
        $actualSummary = $actual['summary'];

        foreach ([
                     'expired_batches_count',
                     'expiring_batches_count',
                     'expired_cost_total',
                     'expiring_cost_total',
                 ] as $field) {
            unset(
                $expectedSummary[$field],
                $actualSummary[$field]
            );
        }

        $this->assertEquals(
            $expectedSummary,
            $actualSummary
        );

        $this->assertSame(
            $expected['pagination'],
            $actual['pagination']
        );
    }

    private function verifyActReport(bool $broken): void
    {
        $this->prepareContext();

        $beforeSnapshot = $this->snapshot();

        $previous = $this->report(self::DATE_BEFORE);
        $before = $this->report(self::POSTING_DATE);
        $currentBefore = $this->report();

        $this->assertReportsMatch(
            $before,
            $currentBefore
        );

        $this->assertDecimal(
            '52160.00',
            $before['summary']['cost_total']
        );

        $this->assertSame(
            38,
            $before['summary']['batches_count']
        );

        $initialBatch = $this->batchRow(
            $before,
            self::BROKEN_BATCH_ID
        );

        $this->assertTrue(
            $initialBatch['is_instrument']
        );

        $this->assertTrue(
            $initialBatch['is_active']
        );

        $this->assertDecimal(
            '20',
            $initialBatch['uses_left'],
            4
        );

        $this->assertDecimal(
            '314.00',
            $initialBatch['cost_left']
        );

        $this->assertSame(
            $beforeSnapshot,
            $this->snapshot()
        );

        $this->postAct($broken);

        $afterSnapshot = $this->snapshot();

        // Проведение не изменяет предыдущий день.
        $this->assertSame(
            $previous,
            $this->report(self::DATE_BEFORE)
        );

        $after = $this->report(self::POSTING_DATE);
        $current = $this->report();

        $this->assertReportsMatch(
            $after,
            $current
        );

        $this->assertDecimal(
            $broken ? '51635.17' : '51933.47',
            $after['summary']['cost_total']
        );

        $this->assertDecimal(
            $broken ? '524.83' : '226.53',
            bcsub(
                (string) $before['summary']['cost_total'],
                (string) $after['summary']['cost_total'],
                2
            )
        );

        $this->assertDecimal(
            '52160.00',
            $after['summary']['initial_cost_total']
        );

        $this->assertSame(
            $before['summary']['batches_count'],
            $after['summary']['batches_count']
        );

        $batch = $this->batchRow(
            $after,
            self::BROKEN_BATCH_ID
        );

        $this->assertTrue($batch['is_instrument']);

        $this->assertSame(
            !$broken,
            $batch['is_active']
        );

        $this->assertDecimal(
            '20',
            $batch['uses_total'],
            4
        );

        $this->assertDecimal(
            $broken ? '0' : '19',
            $batch['uses_left'],
            4
        );

        $this->assertDecimal(
            $broken ? '0' : '1',
            $batch['qty_left'],
            4
        );

        $this->assertDecimal(
            $broken ? '0' : '1',
            $batch['fact_qty_left'],
            4
        );

        $this->assertDecimal(
            '314.00',
            $batch['cost_total']
        );

        $this->assertDecimal(
            $broken ? '0.00' : '298.30',
            $batch['cost_left']
        );

        // Проверяем скрытие исчерпанных партий
        // в текущем и историческом отчётах.
        foreach ([null, self::POSTING_DATE] as $date) {
            $all = $this->report($date, false);
            $active = $this->report($date, true);

            $this->assertSame(
                $all['summary']['active_batches_count'],
                $active['summary']['batches_count']
            );

            $this->assertSame(
                0,
                $active['summary']['zero_batches_count']
            );

            $this->assertDecimal(
                (string) $all['summary']['cost_total'],
                $active['summary']['cost_total']
            );

            $this->assertSame(
                !$broken,
                collect($active['data'])->contains(
                    fn (array $row) =>
                        (int) $row['batch_id']
                        === self::BROKEN_BATCH_ID
                )
            );

            $this->assertTrue(
                collect($all['data'])->contains(
                    fn (array $row) =>
                        (int) $row['batch_id']
                        === self::BROKEN_BATCH_ID
                )
            );
        }

        // Формирование отчётов не изменяет склад.
        $this->assertSame(
            $afterSnapshot,
            $this->snapshot()
        );
    }

    public function test_http_batches_after_normal_act(): void
    {
        $this->verifyActReport(false);
    }

    public function test_http_batches_after_act_with_breakage(): void
    {
        $this->verifyActReport(true);
    }
}