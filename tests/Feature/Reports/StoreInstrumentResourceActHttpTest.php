<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Services\Act\ActPostingService;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ClinicTestCase;

class StoreInstrumentResourceActHttpTest extends ClinicTestCase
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
                'row_id' => 'instrument-resource-http-act-test',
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

    private function verifyActReport(bool $broken): void
    {
        $this->prepareContext();
        $beforeSnapshot = $this->snapshot();
        $previous = $this->report(self::DATE_BEFORE);
        $previousDetails = $this->details(16, self::DATE_BEFORE);
        $before = $this->report(self::POSTING_DATE);
        $this->assertBatchResource($this->details(16, self::POSTING_DATE), null);
        $this->assertSame($beforeSnapshot, $this->snapshot());
        $this->postAct($broken);
        $afterSnapshot = $this->snapshot();
        $this->assertSame($previous, $this->report(self::DATE_BEFORE));
        $this->assertSame($previousDetails, $this->details(16, self::DATE_BEFORE));
        $after = $this->report(self::POSTING_DATE);
        $current = $this->report(null);
        $this->assertEquals($after['data'], $current['data']);
        $this->assertEquals($after['summary'], $current['summary']);
        $expected = ['materials_count'=>'30', 'batches_count'=>'33',
            'active_batches_count'=>$broken ? '32' : '33',
            'new_batches_count'=>'31', 'working_batches_count'=>$broken ? '1' : '2',
            'low_resource_batches_count'=>'0', 'depleted_batches_count'=>$broken ? '1' : '0',
            'unknown_batches_count'=>'0', 'qty_left'=>$broken ? '32' : '33',
            'uses_total'=>'1545', 'uses_consumed'=>'2', 'uses_written_off'=>$broken ? '19' : '0',
            'uses_left'=>$broken ? '1524' : '1543', 'cost_total'=>'51439'];
        foreach ($expected as $key=>$value) {
            $this->assertDecimal($value, $after['summary'][$key], 4);
        }
        foreach (['uses_total', 'cost_total', 'batches_count', 'materials_count'] as $key) {
            $this->assertDecimal((string) $before['summary'][$key], $after['summary'][$key], 4);
        }
        $financials = DB::table($this->clinicTable('act_material_financials'))
            ->whereIn('movement_id', $this->actMovements()->pluck('id'))
            ->where('is_instrument', true);
        foreach (['consume'=>'consumed_cost', 'write_off'=>'written_off_cost'] as $operation=>$key) {
            $amount = (clone $financials)->where('operation', $operation)->sum('cost_amount');
            $this->assertDecimal((string) $amount, $after['summary'][$key]);
        }
        $this->assertDecimal($broken ? '298.30' : '0', $after['summary']['written_off_cost']);
        $this->assertDecimal(bcsub(bcsub('51439', (string) $after['summary']['consumed_cost'], 2),
            (string) $after['summary']['written_off_cost'], 2), $after['summary']['cost_left']);
        $details = $this->details(16, self::POSTING_DATE);
        $this->assertBatchResource($details, $broken);
        $this->assertEquals($details['data'], $this->details(16, null)['data']);
        foreach ([16, 29] as $materialId) {
            $row = collect($after['data'])->firstWhere('material_id', $materialId);
            $this->assertNotNull($row);
            $detail = $this->details($materialId, self::POSTING_DATE);
            $this->assertCount($detail['pagination']['total'], $detail['data']);
            foreach ($detail['summary'] as $key=>$value) {
                $this->assertArrayHasKey($key, $row);
                $this->assertDecimal((string) $value, $row[$key], 4);
            }
            foreach ($detail['data'] as $batch) {
                $physical = DB::table($this->clinicTable('store_batches'))->where('id', $batch['batch_id'])->sole();
                foreach (['qty_left', 'uses_total', 'uses_left', 'cost_total', 'cost_left'] as $key) {
                    $this->assertDecimal((string) $physical->$key, $batch[$key], 4);
                }
                $this->assertDecimal((string) $batch['uses_total'], bcadd(bcadd((string) $batch['uses_consumed'],
                    (string) $batch['uses_written_off'], 4), (string) $batch['uses_left'], 4), 4);
                $this->assertDecimal((string) $batch['cost_total'], bcadd(bcadd((string) $batch['consumed_cost'],
                    (string) $batch['written_off_cost'], 2), (string) $batch['cost_left'], 2));
            }
        }
        $this->assertSame($afterSnapshot, $this->snapshot());
    }

    public function test_http_resource_after_normal_act(): void
    {
        $this->verifyActReport(false);
    }

    public function test_http_resource_after_act_with_breakage(): void
    {
        $this->verifyActReport(true);
    }
}
