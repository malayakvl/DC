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

    private function postAct(bool $broken = false, int $uses = 1): void
    {
        $path = DB::selectOne(
            'SHOW search_path'
        )->search_path;

        try {
            DB::selectOne(
                "SELECT set_config('search_path', ?, false)",
                [$this->clinicSchema() . ', public, core']
            );

            $rows = $this->rows($broken);
            $rows[0]['components'][2]['quantity'] = bcadd((string) $uses, '0', 4);

            $result = app(ActPostingService::class)->post(
                self::CLINIC_ID,
                self::ACT_ID,
                self::STORE_ID,
                $rows
            );

            $this->assertTrue($result['posted']);

            $act = DB::table(
                $this->clinicTable('acts')
            )
                ->where('id', self::ACT_ID)
                ->sole();

            $this->assertSame('posted', $act->status);

            if ($uses === 1) {
                $this->assertDecimal('432.92', $act->total_amount);
            }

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

    private function report(?string $date, array $filters = []): array
    {
        $response = $this->get(route('reports.store.instrument-resource', array_replace([
            'store_id' => self::STORE_ID, 'as_of' => $date,
            'hide_zero' => 0, 'per_page' => 100,
        ], $filters)));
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
            'fact_qty' => '1', 'fact_qty_left' => $broken ? '0' : '1',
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
            'low_resource_batches_count'=>'0', 'fully_depreciated_batches_count'=>'0', 'depleted_batches_count'=>$broken ? '1' : '0',
            'unknown_batches_count'=>'0', 'qty_left'=>$broken ? '32' : '33',
            'fact_qty_left'=>$broken ? '32' : '33',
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
                foreach (['qty_left', 'fact_qty', 'fact_qty_left', 'uses_total', 'uses_left', 'cost_total', 'cost_left'] as $key) {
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

    private function verifyFullExhaustion(bool $broken): void
    {
        $this->prepareContext();
        $previous = $this->report(self::DATE_BEFORE);
        $previousDetails = $this->details(16, self::DATE_BEFORE);
        $this->assertBatchResource($previousDetails, null);
        $this->postAct($broken, 20);
        $snapshot = $this->snapshot();

        $status = $broken ? 'depleted' : 'fully_depreciated';
        $physical = $broken ? '0' : '1';
        $details = $this->details(16, self::POSTING_DATE);
        $batch = collect($details['data'])->firstWhere('batch_id', self::BROKEN_BATCH_ID);
        $this->assertNotNull($batch);
        $this->assertSame($status, $batch['resource_status']);
        $this->assertFalse($batch['is_active']);
        foreach ([
            'qty' => '1', 'fact_qty' => '1',
            'qty_left' => $physical, 'fact_qty_left' => $physical,
            'uses_total' => '20', 'uses_consumed' => '20',
            'uses_written_off' => '0', 'uses_left' => '0',
            'resource_left_percent' => '0', 'cost_total' => '314',
            'consumed_cost' => '314', 'written_off_cost' => '0', 'cost_left' => '0',
        ] as $key => $value) {
            $this->assertDecimal($value, $batch[$key], 4);
        }

        $report = $this->report(self::POSTING_DATE);
        $row = collect($report['data'])->firstWhere('material_id', 16);
        $this->assertNotNull($row);
        foreach ($details['summary'] as $key => $value) {
            $this->assertArrayHasKey($key, $row);
            $this->assertDecimal((string) $value, $row[$key], 4);
        }
        foreach ([
            'active_batches_count' => '0',
            'fully_depreciated_batches_count' => $broken ? '0' : '1',
            'depleted_batches_count' => $broken ? '1' : '0',
            'fact_qty_left' => $physical,
        ] as $key => $value) {
            $this->assertDecimal($value, $row[$key], 4);
        }
        $this->assertDecimal('0', $report['summary']['written_off_cost']);
        $this->assertDecimal('21', $report['summary']['uses_consumed'], 4);
        $this->assertDecimal('0', $report['summary']['uses_written_off'], 4);
        $this->assertDecimal('1524', $report['summary']['uses_left'], 4);
        $this->assertDecimal('32', $report['summary']['active_batches_count'], 4);
        $this->assertDecimal($broken ? '32' : '33', $report['summary']['fact_qty_left'], 4);
        $this->assertDecimal($broken ? '0' : '1', $report['summary']['fully_depreciated_batches_count'], 4);
        $this->assertDecimal($broken ? '1' : '0', $report['summary']['depleted_batches_count'], 4);

        $matching = $this->report(self::POSTING_DATE, ['resource_status' => $status]);
        $this->assertSame($row, collect($matching['data'])->firstWhere('material_id', 16));
        $opposite = $this->report(self::POSTING_DATE, [
            'resource_status' => $broken ? 'fully_depreciated' : 'depleted',
        ]);
        $this->assertNull(collect($opposite['data'])->firstWhere('material_id', 16));
        $visible = $this->report(self::POSTING_DATE, ['hide_zero' => 1]);
        $this->assertSame($broken ? null : $row, collect($visible['data'])->firstWhere('material_id', 16));
        $filteredVisible = $this->report(self::POSTING_DATE, [
            'resource_status' => $status, 'hide_zero' => 1,
        ]);
        $this->assertSame($broken ? null : $row, collect($filteredVisible['data'])->firstWhere('material_id', 16));

        $movements = $this->actMovements()->where('batch_id', self::BROKEN_BATCH_ID)->get();
        $this->assertCount($broken ? 2 : 1, $movements);
        $operations = [];
        foreach ($movements as $movement) {
            $financial = DB::table($this->clinicTable('act_material_financials'))
                ->where('movement_id', $movement->id)->sole();
            $this->assertSame(self::STORE_ID, (int) $financial->store_id);
            $this->assertSame(-1, (int) $movement->direction);
            $this->assertArrayNotHasKey($financial->operation, $operations);
            $operations[$financial->operation] = true;
            $consume = $financial->operation === 'consume';
            $this->assertContains($financial->operation, ['consume', 'write_off']);
            foreach (['qty' => $consume ? '0' : '1', 'fact_qty' => $consume ? '0' : '1',
                'uses_qty' => $consume ? '20' : '0', 'cost_amount' => $consume ? '314' : '0'] as $key => $value) {
                $this->assertDecimal($value, $movement->$key, 4);
            }
            $this->assertDecimal($consume ? '20' : '0', $financial->uses_quantity, 4);
            $this->assertDecimal($consume ? '314' : '0', $financial->cost_amount);
        }
        $this->assertArrayHasKey('consume', $operations);
        $this->assertSame($broken, isset($operations['write_off']));

        $this->assertSame($previous, $this->report(self::DATE_BEFORE));
        $this->assertSame($previousDetails, $this->details(16, self::DATE_BEFORE));
        $current = $this->report(null);
        $this->assertSame($report['data'], $current['data']);
        $this->assertSame($report['summary'], $current['summary']);
        $this->assertSame($details['data'], $this->details(16, null)['data']);
        $this->assertSame($snapshot, $this->snapshot());
    }

    public function test_http_resource_after_full_amortization(): void
    {
        $this->verifyFullExhaustion(false);
    }

    public function test_http_resource_after_breakage_at_full_amortization(): void
    {
        $this->verifyFullExhaustion(true);
    }
}
