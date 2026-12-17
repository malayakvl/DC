<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Services\Act\ActPostingService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StoreBalanceActIntegrationTest extends TestCase
{
    private const CLINIC_ID = 1;
    private const SCHEMA = 'clinic_1';
    private const ACT_ID = 9633;
    private const STORE_ID = 2;

    private const INSTRUMENT_ID = 16;
    private const BROKEN_BATCH_ID = 196;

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
                'row_id' => 'store-report-act-test',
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
    }

    private function report(): array
    {
        $result = DB::selectOne("
            SELECT core.get_store_balances_report(
                CAST(? AS text),
                CAST(? AS bigint),
                NULL::bigint,
                NULL::text,
                NULL::boolean,
                false,
                1,
                100
            ) AS report
        ", [
            self::SCHEMA,
            self::STORE_ID,
        ]);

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
            );

        $this->assertCount(
            1,
            $rows,
            "Material {$materialId} must appear once."
        );

        return $rows->first();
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
            bccomp((string) $actual, $expected, $scale),
            $message ?: "Expected {$expected}, got {$actual}"
        );
    }

    private function assertDecrease(
        string $expected,
        mixed $before,
        mixed $after,
        int $scale = 2,
        string $message = ''
    ): void {
        $difference = bcsub(
            (string) $before,
            (string) $after,
            $scale
        );

        $this->assertDecimal(
            $expected,
            $difference,
            $scale,
            $message
        );
    }

    public function test_posted_act_reduces_report_cost(): void
    {
        $before = $this->report();

        $this->postAct();

        $after = $this->report();

        $this->assertDecrease(
            '226.53',
            $before['summary']['cost_total'],
            $after['summary']['cost_total'],
            2,
            'Posted act must reduce warehouse cost by 226.53.'
        );

        $this->assertSame(
            $before['summary']['materials_count'],
            $after['summary']['materials_count']
        );

        $movements = DB::table('store_movements')
            ->where('document_type', 'act')
            ->where('document_id', self::ACT_ID);

        $this->assertSame(
            6,
            (clone $movements)->count()
        );

        $this->assertDecimal(
            '226.53',
            (clone $movements)->sum('cost_amount')
        );
    }

    public function test_posted_act_reduces_instrument_resource(): void
    {
        $before = $this->materialRow(
            $this->report(),
            self::INSTRUMENT_ID
        );

        $this->postAct();

        $after = $this->materialRow(
            $this->report(),
            self::INSTRUMENT_ID
        );

        $this->assertTrue($after['is_instrument']);

        // Физическое количество не изменилось.
        $this->assertDecimal(
            (string) $before['qty'],
            $after['qty'],
            4
        );

        $this->assertDecimal(
            (string) $before['fact_qty'],
            $after['fact_qty'],
            4
        );

        // Потрачено одно использование.
        $this->assertDecrease(
            '1',
            $before['uses_left'],
            $after['uses_left'],
            4
        );

        $this->assertSame(
            $before['batches_count'],
            $after['batches_count']
        );

        $batch = DB::table('store_batches')
            ->where('id', self::BROKEN_BATCH_ID)
            ->sole();

        $this->assertDecimal('19', $batch->uses_left, 4);
        $this->assertDecimal('298.30', $batch->cost_left);

        $this->assertDecimal('1', $batch->qty_left, 4);
        $this->assertDecimal('1', $batch->fact_qty_left, 4);
    }

    public function test_broken_instrument_is_reflected_in_report(): void
    {
        $before = $this->materialRow(
            $this->report(),
            self::INSTRUMENT_ID
        );

        $this->postAct(true);

        $after = $this->materialRow(
            $this->report(),
            self::INSTRUMENT_ID
        );

        // Один инструмент физически списан.
        $this->assertDecrease(
            '1',
            $before['qty'],
            $after['qty'],
            4
        );

        $this->assertDecrease(
            '1',
            $before['fact_qty'],
            $after['fact_qty'],
            4
        );

        // Одно использование + 19 списанных.
        $this->assertDecrease(
            '20',
            $before['uses_left'],
            $after['uses_left'],
            4
        );

        $this->assertSame(
            (int) $before['batches_count'] - 1,
            (int) $after['batches_count']
        );

        $batch = DB::table('store_batches')
            ->where('id', self::BROKEN_BATCH_ID)
            ->sole();

        $this->assertDecimal('0', $batch->qty_left, 4);
        $this->assertDecimal('0', $batch->fact_qty_left, 4);
        $this->assertDecimal('0', $batch->uses_left, 4);
        $this->assertDecimal('0.00', $batch->cost_left);

        $loss = DB::table('act_material_financials')
            ->where('batch_id', self::BROKEN_BATCH_ID)
            ->where('operation', 'write_off')
            ->whereIn(
                'act_service_financial_id',
                DB::table('act_service_financials')
                    ->where('act_id', self::ACT_ID)
                    ->select('id')
            )
            ->sole();

        $this->assertDecimal(
            '298.30',
            $loss->cost_amount
        );

        $this->assertDecimal(
            '19',
            $loss->uses_quantity,
            4
        );
    }

    public function test_breakage_loss_is_not_counted_twice(): void
    {
        $before = $this->report();

        $this->postAct(true);

        $after = $this->report();

        // 226.53 расход + 298.30 поломка.
        $this->assertDecrease(
            '524.83',
            $before['summary']['cost_total'],
            $after['summary']['cost_total'],
            2,
            'Breakage loss must be deducted exactly once.'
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

        $movements = DB::table('store_movements')
            ->where('document_type', 'act')
            ->where('document_id', self::ACT_ID);

        $this->assertSame(
            7,
            (clone $movements)->count()
        );

        $this->assertDecimal(
            '524.83',
            (clone $movements)->sum('cost_amount')
        );
    }

    public function test_report_is_restored_after_transaction_rollback(): void
    {
        $before = $this->report();

        $this->postAct(true);

        $afterPosting = $this->report();

        $this->assertDecrease(
            '524.83',
            $before['summary']['cost_total'],
            $afterPosting['summary']['cost_total']
        );

        $this->assertNotSame($before, $afterPosting);

        DB::rollBack();

        $this->assertSame(0, DB::transactionLevel());

        $afterRollback = $this->report();

        // Весь отчёт восстановлен, не только сумма.
        $this->assertSame(
            $before,
            $afterRollback
        );

        $this->assertSame(
            'draft',
            DB::table('acts')
                ->where('id', self::ACT_ID)
                ->value('status')
        );

        $this->assertSame(
            0,
            DB::table('store_movements')
                ->where('document_type', 'act')
                ->where('document_id', self::ACT_ID)
                ->count()
        );
    }
}