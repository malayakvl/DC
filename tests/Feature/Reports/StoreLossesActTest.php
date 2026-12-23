<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Services\Act\ActPostingService;
use Illuminate\Support\Facades\DB;
use Tests\Support\ClinicTestCase;

class StoreLossesActTest extends ClinicTestCase
{
    private const CLINIC_ID = 1;
    private const ACT_ID = 9633;
    private const STORE_ID = 2;
    private const MATERIAL_ID = 16;
    private const BATCH_ID = 196;

    private const DATE_BEFORE = '2026-12-16';
    private const POSTING_DATE = '2026-12-17';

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

    private function rows(bool $broken = false): array
    {
        $rows = [
            [
                'row_id' => 'store-losses-act-test',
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
                        'material_id' => self::MATERIAL_ID,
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
                self::BATCH_ID,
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
            $rows[0]['components'][2]['quantity'] = (string) $uses;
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



            $this->assertSame(
                1,
                DB::transactionLevel()
            );

            $expectedMovements = $broken ? 7 : 6;

            $this->assertSame(
                $expectedMovements,
                $this->actMovements()->count()
            );

            // Дата фиксируется исключительно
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

    private function assertDecimal(
        string $expected,
        mixed $actual,
        int $scale = 4
    ): void {
        $this->assertNotNull($actual);

        $this->assertSame(
            0,
            bccomp((string) $actual, $expected, $scale),
            "Expected {$expected}, actual {$actual}"
        );
    }

    private function reports(string $from = self::POSTING_DATE, string $to = self::POSTING_DATE): array
    {
        $args = [$this->clinicSchema(), self::STORE_ID, $from, $to];
        $core = DB::select('SELECT * FROM core.get_store_losses_core(?::text, ?::bigint, ?::date, ?::date)', $args);
        $report = DB::selectOne('SELECT core.get_store_losses_report(?::text, ?::bigint, ?::date, ?::date) AS report', $args);
        $details = DB::selectOne('SELECT core.get_store_losses_details_report(?::text, ?::bigint, ?::bigint, ?::date, ?::date) AS report', [$this->clinicSchema(), self::STORE_ID, self::MATERIAL_ID, $from, $to]);
        return [$core, json_decode($report->report, true, 512, JSON_THROW_ON_ERROR), json_decode($details->report, true, 512, JSON_THROW_ON_ERROR)];
    }

    private function assertNoLosses(): void
    {
        [$core, $report, $details] = $this->reports();
        $this->assertSame([], $core);
        foreach ([$report, $details] as $result) {
            $this->assertSame([], $result['data']);
            $this->assertSame(0, $result['pagination']['total']);
            foreach ($result['summary'] as $key => $value) {
                if (in_array($key, ['first_loss_at', 'last_loss_at'], true)) {
                    $this->assertNull($value);
                } else {
                    $this->assertDecimal('0', $value);
                }
            }
        }
    }

    public function test_draft_act_creates_no_losses(): void
    {
        $this->prepareContext();
        $this->assertNoLosses();
    }

    private function assertConsumptionWithoutLoss(int $uses, bool $broken = false): void
    {
        $this->prepareContext();
        $this->postAct($broken, $uses);
        $movements = $this->actMovements()->where('batch_id', self::BATCH_ID)->get();
        $this->assertCount($broken ? 2 : 1, $movements);
        $movement = $movements->sole(fn ($item) => bccomp((string) $item->fact_qty, '0', 4) === 0);
        $this->assertDecimal('0', $movement->qty);
        $this->assertSame(-1, (int) $movement->direction);

        if ($broken) {
            $writeOff = $movements->sole(fn ($item) => bccomp((string) $item->fact_qty, '1', 4) === 0);
            $this->assertSame(-1, (int) $writeOff->direction);
            $this->assertDecimal('1', $writeOff->qty);
            $this->assertDecimal('0', $writeOff->uses_qty);
            $this->assertDecimal('0', $writeOff->cost_amount, 2);
            $writeOffFinancial = DB::table($this->clinicTable('act_material_financials'))
                ->where('movement_id', $writeOff->id)->sole();
            $this->assertSame('write_off', $writeOffFinancial->operation);
            foreach (['cost_amount', 'revenue_amount', 'margin_amount'] as $field) {
                $this->assertDecimal('0', $writeOffFinancial->$field, 2);
            }
        }

        $batch = DB::table($this->clinicTable('store_batches'))->where('id', self::BATCH_ID)->sole();
        $this->assertDecimal($broken ? '0' : '1', $batch->qty_left);
        $this->assertDecimal($broken ? '0' : '1', $batch->fact_qty_left);
        $this->assertDecimal((string) (20 - $uses), $batch->uses_left);
        $this->assertDecimal(bcmul('15.70', (string) (20 - $uses), 2), $batch->cost_left, 2);
        $financial = DB::table($this->clinicTable('act_material_financials'))->where('movement_id', $movement->id)->sole();
        $this->assertSame('consume', $financial->operation);
        $this->assertDecimal((string) $uses, $movement->uses_qty);
        $this->assertDecimal(bcmul('15.70', (string) $uses, 2), $movement->cost_amount, 2);
        if (!$broken) {
            $this->assertNoLosses();
            return;
        }

        [$core, $report, $details] = $this->reports();
        $this->assertCount(1, $core);
        $this->assertCount(1, $report['data']);
        $this->assertCount(1, $details['data']);
        $loss = $core[0];
        $this->assertSame('instrument_breakage', $loss->loss_type);
        $this->assertTrue($loss->is_instrument);
        $this->assertSame((int) $writeOff->id, (int) $loss->movement_id);
        foreach (['store_id' => self::STORE_ID, 'material_id' => self::MATERIAL_ID, 'batch_id' => self::BATCH_ID, 'document_id' => self::ACT_ID] as $key => $expected) {
            $this->assertSame($expected, (int) $loss->$key);
        }
        $this->assertSame('act', $loss->document_type);
        foreach (['qty' => '1', 'fact_qty' => '1', 'uses_qty' => '0', 'cost_amount' => '0'] as $key => $expected) {
            $scale = $key === 'cost_amount' ? 2 : 4;
            $this->assertDecimal($expected, $loss->$key, $scale);
            $this->assertDecimal($expected, $details['data'][0][$key], $scale);
        }
        foreach ([$report['summary'], $report['data'][0], $details['summary']] as $summary) {
            foreach (['operations_count', 'documents_count', 'batches_count'] as $key) {
                $this->assertSame(1, $summary[$key]);
            }
            $this->assertDecimal('0', $summary['loss_amount'], 2);
            $this->assertDecimal('0', $summary['uses_qty']);
        }
        $this->assertDecimal('1', $report['summary']['instruments_qty']);
        $this->assertDecimal('0', $report['summary']['instrument_loss_amount'], 2);
        $this->assertDecimal('0', $report['summary']['material_loss_amount'], 2);
        $resource = DB::selectOne('SELECT core.get_store_instrument_resource_details_report(?::text, ?::bigint, ?::bigint, ?::date, 1, 100) AS report', [$this->clinicSchema(), self::STORE_ID, self::MATERIAL_ID, self::POSTING_DATE]);
        $resource = json_decode($resource->report, true, 512, JSON_THROW_ON_ERROR);
        $this->assertDecimal('0', $resource['summary']['written_off_cost'], 2);
        $this->assertDecimal('0', $resource['summary']['uses_written_off']);
        $this->assertDecimal('314.00', $resource['summary']['consumed_cost'], 2);
    }

    public function test_normal_consumption_is_not_loss(): void
    {
        $this->assertConsumptionWithoutLoss(1);
    }

    public function test_natural_exhaustion_is_not_loss(): void
    {
        $this->assertConsumptionWithoutLoss(20);
    }

    public function test_breakage_at_exhaustion_is_not_double_counted(): void
    {
        $this->assertConsumptionWithoutLoss(20, true);
    }

    public function test_breakage_reports_only_remaining_cost_and_resource(): void
    {
        $this->prepareContext();
        $this->postAct(true);
        [$core, $report, $details] = $this->reports();
        $this->assertCount(1, $core);
        $this->assertCount(1, $report['data']);
        $this->assertCount(1, $details['data']);
        $loss = $core[0];
        $this->assertSame('instrument_breakage', $loss->loss_type);
        $this->assertTrue($loss->is_instrument);
        foreach (['store_id' => self::STORE_ID, 'material_id' => self::MATERIAL_ID, 'batch_id' => self::BATCH_ID, 'document_id' => self::ACT_ID] as $key => $expected) {
            $this->assertSame($expected, (int) $loss->$key);
        }
        $this->assertSame('act', $loss->document_type);
        $movement = $this->actMovements()->where('id', $loss->movement_id)->sole();
        $financial = DB::table($this->clinicTable('act_material_financials'))->where('movement_id', $movement->id)->sole();
        $this->assertSame('write_off', $financial->operation);
        $this->assertDecimal('298.30', $financial->cost_amount, 2);
        $this->assertDecimal('0', $financial->revenue_amount, 2);
        $this->assertDecimal('-298.30', $financial->margin_amount, 2);
        foreach (['qty' => '1', 'fact_qty' => '1', 'uses_qty' => '19', 'cost_amount' => '298.30'] as $key => $expected) {
            $scale = $key === 'cost_amount' ? 2 : 4;
            $this->assertDecimal($expected, $loss->$key, $scale);
            $this->assertDecimal($expected, $movement->$key, $scale);
            $this->assertDecimal($expected, $details['data'][0][$key], $scale);
        }
        foreach ([$report['summary'], $report['data'][0], $details['summary']] as $summary) {
            foreach (['operations_count', 'documents_count', 'batches_count'] as $key) {
                $this->assertSame(1, $summary[$key]);
            }
            $this->assertDecimal('298.30', $summary['loss_amount'], 2);
            $this->assertDecimal('19', $summary['uses_qty']);
        }
        $this->assertDecimal('1', $report['summary']['instruments_qty']);
        $this->assertDecimal('298.30', $report['summary']['instrument_loss_amount'], 2);
        $this->assertDecimal('0', $report['summary']['material_loss_amount'], 2);
        $resource = DB::selectOne('SELECT core.get_store_instrument_resource_details_report(?::text, ?::bigint, ?::bigint, ?::date, 1, 100) AS report', [$this->clinicSchema(), self::STORE_ID, self::MATERIAL_ID, self::POSTING_DATE]);
        $resource = json_decode($resource->report, true, 512, JSON_THROW_ON_ERROR);
        $this->assertDecimal('298.30', $resource['summary']['written_off_cost'], 2);
        $this->assertDecimal('19', $resource['summary']['uses_written_off']);
        $this->assertDecimal('15.70', $resource['summary']['consumed_cost'], 2);
    }

    public function test_breakage_is_included_only_in_its_posting_period(): void
    {
        $this->prepareContext();
        $before = $this->reports(self::DATE_BEFORE, self::DATE_BEFORE);
        $this->postAct(true);
        $this->assertSame($before, $this->reports(self::DATE_BEFORE, self::DATE_BEFORE));
        [$core, $report, $details] = $this->reports();
        $this->assertCount(1, $core);
        $this->assertDecimal('298.30', $report['summary']['loss_amount'], 2);
        $this->assertDecimal('298.30', $details['summary']['loss_amount'], 2);
        [$core, $report, $details] = $this->reports('2026-12-18', '2026-12-18');
        $this->assertSame([], $core);
        $this->assertSame([], $report['data']);
        $this->assertSame([], $details['data']);
    }
}
