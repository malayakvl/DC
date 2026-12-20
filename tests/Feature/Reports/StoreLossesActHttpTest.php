<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Services\Act\ActPostingService;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ClinicTestCase;

class StoreLossesActHttpTest extends ClinicTestCase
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
                'row_id' => 'losses-http-act-test',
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
                     'act_material_financials',
                     'act_service_financials',
                     'acts',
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

    private function report(?string $date): array
    {
        $response = $this->get(route('reports.store.instrument-resource', [
            'store_id' => self::STORE_ID, 'as_of' => $date,
            'hide_zero' => 0, 'per_page' => 100,
        ]));
        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Report/Store/InstrumentResource', false)
            ->where('filters.store_id', self::STORE_ID)
            ->where('filters.as_of', $date)
            ->where('report.report_date', $date ?? now('Europe/Kyiv')->toDateString())
            ->has('report.data')->has('report.summary')->etc());
        $report = $response->viewData('page')['props']['report'];
        $this->assertEquals(1, $report['pagination']['last_page']);
        $this->assertCount($report['pagination']['total'], $report['data']);
        return $report;
    }

    private function details(int $materialId, ?string $date): array
    {
        return $this->getJson(route('reports.store.instrument-resource.details', [
            'store_id' => self::STORE_ID, 'material_id' => $materialId,
            'as_of' => $date, 'per_page' => 100,
        ]))->assertOk()->assertJsonPath('store_id', self::STORE_ID)
            ->assertJsonPath('material_id', $materialId)
            ->assertJsonPath('report_date', $date ?? now('Europe/Kyiv')->toDateString())
            ->assertJsonPath('pagination.last_page', 1)->json();
    }

    private function assertBatchResource(array $details, ?bool $broken): void
    {
        $batch = collect($details['data'])->firstWhere('batch_id', self::BROKEN_BATCH_ID);
        $this->assertNotNull($batch);
        $this->assertSame($broken === null ? 'new' : ($broken ? 'depleted' : 'working'), $batch['resource_status']);
        $this->assertSame($broken !== true, $batch['is_active']);
        $expected = [
            'qty' => '1', 'qty_left' => $broken ? '0' : '1',
            'uses_total' => '20', 'uses_consumed' => $broken === null ? '0' : '1',
            'uses_written_off' => $broken ? '19' : '0',
            'uses_left' => $broken === null ? '20' : ($broken ? '0' : '19'),
            'resource_left_percent' => $broken === null ? '100' : ($broken ? '0' : '95'),
            'cost_total' => '314', 'consumed_cost' => $broken === null ? '0' : '15.70',
            'written_off_cost' => $broken ? '298.30' : '0',
            'cost_left' => $broken === null ? '314' : ($broken ? '0' : '298.30'),
        ];
        foreach ($expected as $key => $value) {
            $this->assertDecimal($value, $batch[$key], 4);
        }
    }

    private function losses(string $from, string $to): array
    {
        $response = $this->get(route('reports.store.losses', [
            'store_id' => self::STORE_ID, 'date_from' => $from,
            'date_to' => $to, 'per_page' => 100,
        ]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Report/Store/Losses', false)
            ->where('report.date_from', $from)->where('report.date_to', $to)
            ->has('report.data')->has('report.summary')->etc());
        return $response->viewData('page')['props']['report'];
    }

    private function lossDetails(string $date): array
    {
        return $this->getJson(route('reports.store.losses.details', [
            'store_id' => self::STORE_ID, 'material_id' => 16,
            'date_from' => $date, 'date_to' => $date,
        ]))->assertOk()->assertJsonPath('store_id', self::STORE_ID)
            ->assertJsonPath('material_id', 16)->json();
    }

    private function turnover(): array
    {
        $response = $this->get(route('reports.store.turnover', [
            'store_id' => self::STORE_ID, 'date_from' => self::POSTING_DATE,
            'date_to' => self::POSTING_DATE, 'hide_inactive' => 1, 'per_page' => 100,
        ]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Report/Store/Turnover', false)->has('report.data')->etc());
        return $response->viewData('page')['props']['report'];
    }

    private function verifyActReport(bool $broken): void
    {
        $this->prepareContext();
        $snapshot = $this->snapshot();
        $previous = $this->losses(self::DATE_BEFORE, self::DATE_BEFORE);
        $before = $this->losses(self::POSTING_DATE, self::POSTING_DATE);
        $this->assertSame([], $before['data']);
        $this->assertSame([], $this->lossDetails(self::POSTING_DATE)['data']);
        $this->assertBatchResource($this->details(16, self::POSTING_DATE), null);
        $this->assertSame($snapshot, $this->snapshot());
        $this->postAct($broken);
        $snapshot = $this->snapshot();
        $this->assertSame($previous, $this->losses(self::DATE_BEFORE, self::DATE_BEFORE));
        $loss = $this->losses(self::POSTING_DATE, self::POSTING_DATE);
        $detail = $this->lossDetails(self::POSTING_DATE);
        $resource = $this->report(self::POSTING_DATE);
        $turnover = $this->turnover();
        $this->assertBatchResource($this->details(16, self::POSTING_DATE), $broken);
        $n = $broken ? '1' : '0';
        $cost = $broken ? '298.30' : '0';
        $uses = $broken ? '19' : '0';
        $this->assertCount((int) $n, $loss['data']);
        $this->assertCount((int) $n, $detail['data']);
        foreach (['materials_count'=>$n, 'operations_count'=>$n, 'documents_count'=>$n,
            'batches_count'=>$n, 'instruments_qty'=>$n, 'uses_qty'=>$uses,
            'loss_amount'=>$cost, 'instrument_loss_amount'=>$cost, 'material_loss_amount'=>'0'] as $key=>$value) {
            $this->assertDecimal($value, $loss['summary'][$key], 4);
        }
        foreach (['operations_count'=>$n, 'documents_count'=>$n, 'batches_count'=>$n,
            'fact_qty'=>$n, 'uses_qty'=>$uses, 'loss_amount'=>$cost] as $key=>$value) {
            $this->assertDecimal($value, $detail['summary'][$key], 4);
        }
        $this->assertDecimal($cost, $resource['summary']['written_off_cost']);
        $this->assertDecimal($uses, $resource['summary']['uses_written_off'], 4);
        $this->assertDecimal($broken ? '524.83' : '226.53', $turnover['summary']['outcome_cost']);
        $turnRow = collect($turnover['data'])->firstWhere('material_id', 16);
        $this->assertNotNull($turnRow);
        $this->assertDecimal(bcadd('15.70', $cost, 2), $turnRow['outcome_cost']);
        $this->assertDecimal(bcadd('1', $uses, 4), $turnRow['outcome_uses'], 4);
        $financials = DB::table($this->clinicTable('act_material_financials'))
            ->whereIn('movement_id', $this->actMovements()->pluck('id'))
            ->where('operation', 'write_off');
        $this->assertSame((int) $n, (clone $financials)->count());
        $this->assertDecimal($cost, (clone $financials)->sum('cost_amount'));
        if ($broken) {
            $row = $detail['data'][0];
            $financial = $financials->sole();
            $this->assertEquals($financial->movement_id, $row['movement_id']);
            $this->assertEquals(self::BROKEN_BATCH_ID, $row['batch_id']);
            $this->assertEquals(self::ACT_ID, $row['document_id']);
            $this->assertEquals(16, $row['material_id']);
            $this->assertSame('instrument_breakage', $row['loss_type']);
            $this->assertDecimal($cost, $row['cost_amount']);
            $this->assertDecimal($uses, $row['uses_qty'], 4);
            $this->assertDecimal($cost, $loss['data'][0]['loss_amount']);
        }
        $this->assertSame($snapshot, $this->snapshot());
    }

    public function test_normal_act_is_not_a_loss(): void
    {
        $this->verifyActReport(false);
    }

    public function test_breakage_agrees_across_three_reports(): void
    {
        $this->verifyActReport(true);
    }
}
