<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Services\Act\ActPostingService;
use Illuminate\Support\Facades\DB;
use Tests\Support\ClinicTestCase;

class StoreInstrumentResourceActTest extends ClinicTestCase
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
                'row_id' => 'instrument-resource-act-test',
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
                $act->total_amount,
                2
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

    private function report(
        ?string $date = null,
        array $filters = []
    ): array {
        $filters = array_replace([
            'category_id' => null,
            'search' => null,
            'resource_status' => null,
            'hide_zero' => false,
            'page' => 1,
            'per_page' => 100,
        ], $filters);

        $result = DB::selectOne(
            "
        SELECT core.get_store_instrument_resources_report(
            ?::text,
            ?::bigint,
            ?::date,
            ?::bigint,
            ?::text,
            ?::text,
            ?::boolean,
            ?::integer,
            ?::integer
        ) AS report
        ",
            [
                $this->clinicSchema(),
                self::STORE_ID,
                $date,
                $filters['category_id'],
                $filters['search'],
                $filters['resource_status'],
                $filters['hide_zero'] ? 'true' : 'false',
                $filters['page'],
                $filters['per_page'],
            ]
        );

        return json_decode(
            $result->report,
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    }

    private function findReportedMaterial(
        array $report,
        int $materialId = self::MATERIAL_ID
    ): ?array {
        return collect($report['data'])
            ->first(
                fn (array $row) =>
                    (int) $row['material_id'] === $materialId
            );
    }

    public function test_working_filter_returns_used_instrument(): void
    {
        $this->prepareContext();

        $this->postAct();

        $report = $this->report(null, [
            'resource_status' => 'working',
        ]);

        $material = $this->findReportedMaterial($report);

        $this->assertNotNull($material);

        $this->assertGreaterThan(
            0,
            $material['working_batches_count']
        );

        $this->assertDecimal(
            '19',
            $material['uses_left']
        );

        $this->assertDecimal(
            '298.30',
            $material['cost_left'],
            2
        );

        foreach ($report['data'] as $row) {
            $this->assertGreaterThan(
                0,
                $row['working_batches_count']
            );
        }

        $this->assertResourceInvariants(
            $report['summary']
        );
    }

    public function test_low_resource_filter_returns_critical_instrument(): void
    {
        $this->prepareContext();

        $this->postActWithInstrumentUses(16);

        $report = $this->report(null, [
            'resource_status' => 'low_resource',
        ]);

        $material = $this->findReportedMaterial($report);

        $this->assertNotNull($material);

        $this->assertEquals(
            1,
            $material['low_resource_batches_count']
        );

        $this->assertDecimal(
            '4',
            $material['uses_left']
        );

        $this->assertDecimal(
            '20',
            $material['min_active_resource_percent'],
            2
        );

        $this->assertDecimal(
            '62.80',
            $material['cost_left'],
            2
        );

        foreach ($report['data'] as $row) {
            $this->assertGreaterThan(
                0,
                $row['low_resource_batches_count']
            );
        }

        $this->assertResourceInvariants(
            $report['summary']
        );
    }

    public function test_fully_depreciated_filter_returns_exhausted_instrument(): void
    {
        $this->prepareContext();

        $this->postActWithInstrumentUses(20);

        $report = $this->report(null, [
            'resource_status' => 'fully_depreciated',
            'hide_zero' => false,
        ]);

        $material = $this->findReportedMaterial($report);

        $this->assertNotNull($material);

        $this->assertEquals(
            1,
            $material['fully_depreciated_batches_count']
        );

        $this->assertEquals(
            0,
            $material['active_batches_count']
        );

        $this->assertDecimal(
            '1',
            $material['qty_left']
        );

        $this->assertDecimal(
            '0',
            $material['uses_left']
        );

        $this->assertDecimal(
            '0',
            $material['cost_left'],
            2
        );

        $this->assertDecimal(
            '314',
            $material['consumed_cost'],
            2
        );

        $this->assertDecimal(
            '0',
            $material['written_off_cost'],
            2
        );

        $this->assertNull(
            $material['active_resource_left_percent']
        );

        $this->assertNull(
            $material['min_active_resource_percent']
        );

        $this->assertDecimal('1', $material['fact_qty_left']);
        $this->assertEquals(0, $material['depleted_batches_count']);
        $this->assertNull($this->findReportedMaterial($this->report(null, [
            'resource_status' => 'depleted',
        ])));
        $this->assertResourceInvariants($material);

        $this->assertResourceInvariants(
            $report['summary']
        );
    }

    public function test_hide_zero_excludes_physically_written_off_material(): void
    {
        $this->prepareContext();

        $this->postActWithInstrumentUses(20, true);

        $all = $this->report(null, [
            'hide_zero' => false,
        ]);

        $visible = $this->report(null, [
            'hide_zero' => true,
        ]);

        $this->assertNotNull(
            $this->findReportedMaterial($all)
        );

        $this->assertNull(
            $this->findReportedMaterial($visible)
        );

        $this->assertEquals(
            $all['summary']['materials_count'] - 1,
            $visible['summary']['materials_count']
        );

        $this->assertEquals(
            $all['summary']['batches_count'] - 1,
            $visible['summary']['batches_count']
        );

        foreach ([
                     'qty_left',
                     'fact_qty_left',
                     'uses_left',
                     'cost_left',
                 ] as $field) {
            $this->assertDecimal(
                (string) $all['summary'][$field],
                $visible['summary'][$field]
            );
        }

        $this->assertResourceInvariants(
            $visible['summary']
        );
    }

    public function test_hide_zero_preserves_fully_depreciated_material(): void
    {
        $this->prepareContext();
        $this->postActWithInstrumentUses(20);

        $all = $this->report(null, ['hide_zero' => false]);
        $visible = $this->report(null, ['hide_zero' => true]);
        $material = $this->findReportedMaterial($visible);
        $this->assertNotNull($material);
        $this->assertSame($this->findReportedMaterial($all), $material);
        $this->assertDecimal('1', $material['fact_qty_left']);
        $this->assertDecimal('0', $material['uses_left']);
        $this->assertDecimal('0', $material['cost_left'], 2);
        $this->assertEquals(1, $material['fully_depreciated_batches_count']);
        $this->assertResourceInvariants($visible['summary']);
    }

    public function test_resource_status_filter_respects_report_date(): void
    {
        $this->prepareContext();

        $this->postActWithInstrumentUses(16);

        $previous = $this->report(
            self::DATE_BEFORE,
            ['resource_status' => 'new']
        );

        $current = $this->report(
            self::POSTING_DATE,
            ['resource_status' => 'new']
        );

        $criticalBefore = $this->report(
            self::DATE_BEFORE,
            ['resource_status' => 'low_resource']
        );

        $criticalAfter = $this->report(
            self::POSTING_DATE,
            ['resource_status' => 'low_resource']
        );

        $this->assertNotNull(
            $this->findReportedMaterial($previous)
        );

        $this->assertNull(
            $this->findReportedMaterial($current)
        );

        $this->assertNull(
            $this->findReportedMaterial($criticalBefore)
        );

        $this->assertNotNull(
            $this->findReportedMaterial($criticalAfter)
        );
    }

    public function test_status_filters_preserve_all_material_batches(): void
    {
        $this->prepareContext();

        $this->postAct();

        $materialId = 29;

        $all = $this->report();

        $new = $this->report(null, [
            'resource_status' => 'new',
        ]);

        $working = $this->report(null, [
            'resource_status' => 'working',
        ]);

        $allMaterial = $this->findReportedMaterial(
            $all,
            $materialId
        );

        $newMaterial = $this->findReportedMaterial(
            $new,
            $materialId
        );

        $workingMaterial = $this->findReportedMaterial(
            $working,
            $materialId
        );

        $this->assertNotNull($allMaterial);

        $this->assertNotNull($newMaterial);

        $this->assertNotNull($workingMaterial);

        // Матеріал має дві партії з різними статусами.

        $this->assertEquals(
            2,
            $allMaterial['batches_count']
        );

        $this->assertEquals(
            2,
            $allMaterial['active_batches_count']
        );

        $this->assertEquals(
            1,
            $allMaterial['new_batches_count']
        );

        $this->assertEquals(
            1,
            $allMaterial['working_batches_count']
        );

        $this->assertEquals(
            0,
            $allMaterial['low_resource_batches_count']
        );

        $this->assertEquals(
            0,
            $allMaterial['depleted_batches_count']
        );

        $this->assertEquals(
            0,
            $allMaterial['unknown_batches_count']
        );

        // Фільтр не змінює агреговані показники матеріалу.

        $this->assertSame(
            $allMaterial,
            $newMaterial
        );

        $this->assertSame(
            $allMaterial,
            $workingMaterial
        );

        $this->assertDecimal(
            '100',
            $allMaterial['uses_total']
        );

        $this->assertDecimal(
            '1',
            $allMaterial['uses_consumed']
        );

        $this->assertDecimal(
            '99',
            $allMaterial['uses_left']
        );

        $this->assertDecimal(
            '0',
            $allMaterial['uses_written_off']
        );

        $this->assertDecimal(
            '99',
            $allMaterial['resource_left_percent'],
            2
        );

        $this->assertDecimal(
            '98',
            $allMaterial['min_active_resource_percent'],
            2
        );

        $this->assertResourceInvariants($allMaterial);

        $this->assertResourceInvariants(
            $new['summary']
        );

        $this->assertResourceInvariants(
            $working['summary']
        );
    }



    private function details(
        ?string $date = null
    ): array {
        $result = DB::selectOne(
            "
            SELECT core.get_store_instrument_resource_details_report(
                ?::text,
                ?::bigint,
                ?::bigint,
                ?::date,
                1,
                100
            ) AS report
            ",
            [
                $this->clinicSchema(),
                self::STORE_ID,
                self::MATERIAL_ID,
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

    private function batch(
        ?string $date = null
    ): array {
        $details = $this->details($date);

        $rows = collect($details['data'])
            ->filter(
                fn (array $row) =>
                    (int) $row['batch_id'] === self::BATCH_ID
            );

        $this->assertCount(1, $rows);

        return $rows->first();
    }

    private function assertResourceInvariants(
        array $row
    ): void {
        if (array_key_exists('batches_count', $row)) {
            $this->assertEquals($row['batches_count'],
                $row['new_batches_count'] + $row['working_batches_count']
                + $row['low_resource_batches_count'] + $row['fully_depreciated_batches_count']
                + $row['depleted_batches_count'] + $row['unknown_batches_count']);
            $this->assertEquals($row['active_batches_count'],
                $row['new_batches_count'] + $row['working_batches_count'] + $row['low_resource_batches_count']);
        }

        $resource = bcadd(
            bcadd(
                (string) $row['uses_consumed'],
                (string) $row['uses_written_off'],
                4
            ),
            (string) $row['uses_left'],
            4
        );

        $this->assertDecimal(
            (string) $row['uses_total'],
            $resource
        );

        $cost = bcadd(
            bcadd(
                (string) $row['consumed_cost'],
                (string) $row['written_off_cost'],
                2
            ),
            (string) $row['cost_left'],
            2
        );

        $this->assertDecimal(
            (string) $row['cost_total'],
            $cost,
            2
        );
    }

    private function assertInitialBatch(
        array $batch
    ): void {
        $this->assertSame(
            'new',
            $batch['resource_status']
        );

        $this->assertTrue($batch['is_active']);

        $this->assertDecimal('1', $batch['qty_left']);
        $this->assertDecimal('1', $batch['fact_qty_left']);

        $this->assertDecimal('20', $batch['uses_total']);

        $this->assertDecimal('20', $batch['uses_left']);

        $this->assertDecimal('0', $batch['uses_consumed']);

        $this->assertDecimal('0', $batch['uses_written_off']);

        $this->assertDecimal('314', $batch['cost_total'], 2);

        $this->assertDecimal('314', $batch['cost_left'], 2);

        $this->assertDecimal('0', $batch['consumed_cost'], 2);

        $this->assertDecimal('0', $batch['written_off_cost'], 2);

        $this->assertDecimal(
            '100',
            $batch['resource_left_percent'],
            2
        );

        $this->assertResourceInvariants($batch);
    }

    private function assertDetailsMatchReport(
        ?string $date = null
    ): void {
        $report = $this->report($date);

        $details = $this->details($date);

        $rows = collect($report['data'])
            ->filter(
                fn (array $row) =>
                    (int) $row['material_id'] === self::MATERIAL_ID
            );

        $this->assertCount(1, $rows);

        $material = $rows->first();

        foreach ($details['summary'] as $field => $value) {
            $this->assertArrayHasKey($field, $material);

            $this->assertDecimal(
                (string) $material[$field],
                $value
            );
        }

        $this->assertResourceInvariants($material);

        $this->assertResourceInvariants(
            $details['summary']
        );

        $this->assertResourceInvariants(
            $report['summary']
        );
    }

    public function test_normal_act_consumes_instrument_resource(): void
    {
        $this->prepareContext();

        $before = $this->batch();

        $this->assertInitialBatch($before);

        $this->postAct();

        $after = $this->batch();

        $this->assertSame(
            'working',
            $after['resource_status']
        );

        $this->assertTrue($after['is_active']);

        $this->assertDecimal('1', $after['qty_left']);
        $this->assertDecimal('1', $after['fact_qty_left']);

        $this->assertDecimal('20', $after['uses_total']);

        $this->assertDecimal('1', $after['uses_consumed']);

        $this->assertDecimal('0', $after['uses_written_off']);

        $this->assertDecimal('19', $after['uses_left']);

        $this->assertDecimal('314', $after['cost_total'], 2);

        $this->assertDecimal('15.70', $after['consumed_cost'], 2);

        $this->assertDecimal('0', $after['written_off_cost'], 2);

        $this->assertDecimal('298.30', $after['cost_left'], 2);

        $this->assertDecimal(
            '95',
            $after['resource_left_percent'],
            2
        );

        $this->assertResourceInvariants($after);

        $this->assertDetailsMatchReport();
    }

    public function test_broken_instrument_separates_consumption_and_loss(): void
    {
        $this->prepareContext();

        $before = $this->batch();

        $this->assertInitialBatch($before);

        $this->postAct(true);

        $after = $this->batch();

        $this->assertSame(
            'depleted',
            $after['resource_status']
        );

        $this->assertFalse($after['is_active']);

        $this->assertDecimal('0', $after['qty_left']);
        $this->assertDecimal('0', $after['fact_qty_left']);

        $this->assertDecimal('20', $after['uses_total']);

        $this->assertDecimal('1', $after['uses_consumed']);

        $this->assertDecimal('19', $after['uses_written_off']);

        $this->assertDecimal('0', $after['uses_left']);

        $this->assertDecimal('314', $after['cost_total'], 2);

        $this->assertDecimal('15.70', $after['consumed_cost'], 2);

        $this->assertDecimal('298.30', $after['written_off_cost'], 2);

        $this->assertDecimal('0', $after['cost_left'], 2);

        $this->assertDecimal(
            '0',
            $after['resource_left_percent'],
            2
        );

        $this->assertResourceInvariants($after);

        $this->assertDetailsMatchReport();
    }

    public function test_normal_act_preserves_previous_day_resource(): void
    {
        $this->prepareContext();

        $previous = $this->batch(self::DATE_BEFORE);

        $this->assertInitialBatch($previous);

        $this->postAct();

        $this->assertSame(
            $previous,
            $this->batch(self::DATE_BEFORE)
        );

        $this->assertSame(
            $this->batch(),
            $this->batch(self::POSTING_DATE)
        );

        $this->assertDetailsMatchReport(
            self::DATE_BEFORE
        );

        $this->assertDetailsMatchReport(
            self::POSTING_DATE
        );
    }

    public function test_breakage_preserves_previous_day_resource(): void
    {
        $this->prepareContext();

        $previous = $this->batch(self::DATE_BEFORE);

        $this->assertInitialBatch($previous);

        $this->postAct(true);

        $this->assertSame(
            $previous,
            $this->batch(self::DATE_BEFORE)
        );

        $this->assertSame(
            $this->batch(),
            $this->batch(self::POSTING_DATE)
        );

        $this->assertDetailsMatchReport(
            self::DATE_BEFORE
        );

        $this->assertDetailsMatchReport(
            self::POSTING_DATE
        );
    }

    private function postActWithInstrumentUses(
        int $uses,
        bool $broken = false
    ): void {
        $rows = $this->rows($broken);

        $rows[0]['components'][2]['quantity'] = bcadd(
            (string) $uses,
            '0',
            4
        );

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
                $rows
            );

            $this->assertTrue($result['posted']);

            $this->assertSame(
                'posted',
                DB::table($this->clinicTable('acts'))
                    ->where('id', self::ACT_ID)
                    ->value('status')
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

            $updated = $this->actMovements()->update([
                'created_at' =>
                    self::POSTING_DATE . ' 12:00:00',
            ]);

            $this->assertSame($expectedMovements, $updated);
        } finally {
            DB::selectOne(
                "SELECT set_config('search_path', ?, false)",
                [$path]
            );
        }
    }

    private function assertInstrumentConsumption(
        int $uses,
        string $expectedStatus,
        bool $broken = false
    ): void {
        $this->prepareContext();

        $before = $this->batch();

        $this->assertInitialBatch($before);

        $historicalBefore = $this->batch(
            self::DATE_BEFORE
        );

        $this->postActWithInstrumentUses(
            $uses,
            $broken
        );

        $after = $this->batch();

        $remainingUses = 20 - $uses;

        $isExhausted = $remainingUses === 0;
        $this->assertTrue(!$broken || $isExhausted, 'This helper covers breakage only at full exhaustion.');

        $consumedCost = bcmul(
            '15.70',
            (string) $uses,
            2
        );

        $remainingCost = bcsub(
            '314.00',
            $consumedCost,
            2
        );

        $remainingPercent = bcmul(
            (string) $remainingUses,
            '5',
            2
        );

        $this->assertSame(
            $expectedStatus,
            $after['resource_status']
        );

        $this->assertSame(
            !$isExhausted,
            $after['is_active']
        );

        $this->assertDecimal(
            $broken ? '0' : '1',
            $after['qty_left']
        );
        $this->assertDecimal($broken ? '0' : '1', $after['fact_qty_left']);

        $this->assertDecimal(
            '20',
            $after['uses_total']
        );

        $this->assertDecimal(
            (string) $uses,
            $after['uses_consumed']
        );

        $this->assertDecimal(
            '0',
            $after['uses_written_off']
        );

        $this->assertDecimal(
            (string) $remainingUses,
            $after['uses_left']
        );

        $this->assertDecimal(
            '314.00',
            $after['cost_total'],
            2
        );

        $this->assertDecimal(
            $consumedCost,
            $after['consumed_cost'],
            2
        );

        $this->assertDecimal(
            '0.00',
            $after['written_off_cost'],
            2
        );

        $this->assertDecimal(
            $remainingCost,
            $after['cost_left'],
            2
        );

        $this->assertDecimal(
            $remainingPercent,
            $after['resource_left_percent'],
            2
        );

        // Перевіряємо фактичний складський рух.

        $movements = $this->actMovements()
            ->where('batch_id', self::BATCH_ID)
            ->orderBy('id')->get();
        $this->assertCount($broken ? 2 : 1, $movements);
        $movement = $movements[0];

        $this->assertSame(
            -1,
            (int) $movement->direction
        );

        $this->assertDecimal(
            '0',
            $movement->qty
        );

        $this->assertDecimal(
            '0',
            $movement->fact_qty
        );

        $this->assertDecimal(
            (string) $uses,
            $movement->uses_qty
        );

        $this->assertDecimal(
            $consumedCost,
            $movement->cost_amount,
            2
        );

        // Перевіряємо фінансову класифікацію.

        $financial = DB::table(
            $this->clinicTable('act_material_financials')
        )
            ->where('movement_id', $movement->id)
            ->sole();

        $this->assertSame(
            'consume',
            $financial->operation
        );

        $this->assertDecimal(
            (string) $uses,
            $financial->uses_quantity
        );

        $this->assertDecimal(
            $consumedCost,
            $financial->cost_amount,
            2
        );

        $this->assertEquals(self::STORE_ID, $financial->store_id);
        $this->assertDecimal('0', $financial->quantity);

        if ($broken) {
            $writeOff = $movements[1];
            $this->assertSame(-1, (int) $writeOff->direction);
            $this->assertEquals(self::MATERIAL_ID, $writeOff->material_id);
            $this->assertDecimal('1', $writeOff->qty);
            $this->assertDecimal('1', $writeOff->fact_qty);
            $this->assertDecimal('0', $writeOff->uses_qty);
            $this->assertDecimal('0', $writeOff->cost_amount, 2);

            $loss = DB::table($this->clinicTable('act_material_financials'))
                ->where('movement_id', $writeOff->id)->sole();
            $this->assertSame('write_off', $loss->operation);
            $this->assertEquals(self::STORE_ID, $loss->store_id);
            $this->assertEquals(self::BATCH_ID, $loss->batch_id);
            foreach (['quantity', 'uses_quantity', 'cost_amount', 'gross_revenue', 'discount_amount'] as $field) {
                $this->assertDecimal('0', $loss->{$field});
            }
        }

        // Перевіряємо фізичні залишки партії.

        $stockBatch = DB::table(
            $this->clinicTable('store_batches')
        )
            ->where('id', self::BATCH_ID)
            ->sole();

        $this->assertDecimal(
            $broken ? '0' : '1',
            $stockBatch->qty_left
        );

        $this->assertDecimal(
            $broken ? '0' : '1',
            $stockBatch->fact_qty_left
        );

        $this->assertDecimal(
            (string) $remainingUses,
            $stockBatch->uses_left
        );

        $this->assertDecimal(
            $remainingCost,
            $stockBatch->cost_left,
            2
        );

        // Перевіряємо інваріанти та історію.

        $this->assertResourceInvariants($after);

        $this->assertDetailsMatchReport();

        $this->assertSame(
            $historicalBefore,
            $this->batch(self::DATE_BEFORE)
        );

        $this->assertSame(
            $after,
            $this->batch(self::POSTING_DATE)
        );

        $this->assertDetailsMatchReport(
            self::POSTING_DATE
        );
    }

    public function test_instrument_remains_working_above_threshold(): void
    {
        $this->assertInstrumentConsumption(
            15,
            'working'
        );
    }

    public function test_instrument_has_low_resource_at_twenty_percent(): void
    {
        $this->assertInstrumentConsumption(
            16,
            'low_resource'
        );
    }

    public function test_natural_exhaustion_does_not_create_loss(): void
    {
        $this->assertInstrumentConsumption(
            20,
            'fully_depreciated'
        );
    }

    public function test_breakage_at_full_exhaustion_does_not_double_write_off(): void
    {
        $this->assertInstrumentConsumption(
            20,
            'depleted',
            true
        );
    }
}
