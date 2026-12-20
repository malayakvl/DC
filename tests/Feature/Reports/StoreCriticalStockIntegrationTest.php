<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Services\Act\ActPostingService;
use Illuminate\Support\Facades\DB;
use Tests\Support\ClinicTestCase;

class StoreCriticalStockIntegrationTest extends ClinicTestCase
{
    private const CLINIC_ID = 1;
    private const ACT_ID = 9633;
    private const STORE_ID = 2;
    private const MATERIAL_ID = 16;
    private const BATCH_ID = 196;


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

            $expectedMovements = $broken && $uses < 20 ? 7 : 6;

            $this->assertSame(
                $expectedMovements,
                $this->actMovements()->count()
            );

            // Дата фиксируется исключительно
            // внутри тестовой транзакции.

            $updated = $this->actMovements()->update([
                'created_at' =>
                    DB::raw('CURRENT_DATE + interval \'12 hours\''),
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

    private function monitor(array $settings = []): void
    {
        DB::table($this->clinicTable('store_material_settings'))->updateOrInsert(
            ['store_id' => self::STORE_ID, 'material_id' => self::MATERIAL_ID],
            array_replace([
                'is_monitored' => true,
                'min_qty' => null,
                'min_fact_qty' => null,
                'min_uses_left' => null,
                'analysis_days' => 10,
                'lead_time_days' => 2,
                'safety_days' => 1,
            ], $settings)
        );
    }

    private function row(): object
    {
        $row = DB::selectOne(
            'SELECT * FROM core.get_critical_stock_report(?::text, ?::bigint) WHERE material_id = ?::bigint',
            [$this->clinicSchema(), self::STORE_ID, self::MATERIAL_ID]
        );
        $this->assertNotNull($row);
        return $row;
    }

    private function dateAfter(int $days): string
    {
        return DB::selectOne('SELECT (CURRENT_DATE + ?::integer)::text AS value', [$days])->value;
    }

    private function prepareForecast(): object
    {
        $this->prepareContext();
        $this->monitor();
        // Rebase historical movements outside the analysis window in this transaction.
        DB::table($this->clinicTable('store_movements'))
            ->where('store_id', self::STORE_ID)
            ->where('material_id', self::MATERIAL_ID)
            ->where('document_type', 'act')
            ->update(['created_at' => DB::raw("CURRENT_DATE - interval '366 days'")]);
        $row = $this->row();
        $this->assertDecimal('0', $row->period_consumption);
        $this->assertDecimal('0', $row->period_losses);
        $this->assertGreaterThanOrEqual(20, (float) $row->forecast_stock);
        return $row;
    }

    public function test_draft_act_does_not_create_forecast_consumption(): void
    {
        $before = $this->prepareForecast();
        $this->assertSame('insufficient_data', $before->status);
        $this->assertNull($before->reorder_point);
        $this->assertNull($before->days_remaining);
        $this->assertNull($before->recommended_order_date);
    }

    public function test_normal_consumption_updates_forecast(): void
    {
        $before = $this->prepareForecast();
        $this->postAct();
        $row = $this->row();
        $stock = (float) $before->forecast_stock - 1;
        $this->assertDecimal((string) $stock, $row->forecast_stock);
        $this->assertDecimal('1', $row->period_consumption);
        $this->assertDecimal('0', $row->period_losses);
        $this->assertDecimal('0.1', $row->avg_daily_consumption, 6);
        $this->assertDecimal('0.3', $row->reorder_point);
        $this->assertDecimal((string) ($stock * 10), $row->days_remaining);
        $this->assertSame('sufficient', $row->status);
        $this->assertSame($this->dateAfter((int) floor($stock * 10)), $row->estimated_stockout_date);
        $this->assertSame($this->dateAfter((int) floor($stock * 10 - 3)), $row->recommended_order_date);
    }

    public function test_manual_minimum_is_added_to_reorder_point(): void
    {
        $before = $this->prepareForecast();
        $this->postAct();
        $stock = (float) $before->forecast_stock - 1;
        $min = $stock - 2;
        $this->monitor(['min_uses_left' => $min]);
        $row = $this->row();
        $this->assertDecimal((string) ($min + 0.3), $row->reorder_point);
        $this->assertSame('sufficient', $row->status);
        $this->assertSame($this->dateAfter(17), $row->recommended_order_date);
        $this->monitor(['min_uses_left' => $stock - 0.2]);
        $row = $this->row();
        $this->assertSame('reorder', $row->status);
        $this->assertSame($this->dateAfter(0), $row->recommended_order_date);
        $this->monitor(['min_uses_left' => $stock]);
        $row = $this->row();
        $this->assertSame('critical', $row->status);
        $this->assertSame($this->dateAfter(0), $row->recommended_order_date);
    }

    public function test_breakage_reduces_stock_but_is_not_forecast_consumption(): void
    {
        $before = $this->prepareForecast();
        $this->postAct(true);
        $row = $this->row();
        $this->assertDecimal((string) ((float) $before->forecast_stock - 20), $row->forecast_stock);
        $this->assertDecimal('1', $row->period_consumption);
        $this->assertDecimal('19', $row->period_losses);
        $this->assertDecimal('0.1', $row->avg_daily_consumption, 6);
        $this->assertDecimal('1.9', $row->avg_daily_losses, 6);
        $this->assertDecimal('0.3', $row->reorder_point);
    }

    public function test_natural_exhaustion_with_breakage_flag_is_not_double_counted(): void
    {
        $before = $this->prepareForecast();
        $this->postAct(true, 20);
        $row = $this->row();
        $this->assertDecimal((string) ((float) $before->forecast_stock - 20), $row->forecast_stock);
        $this->assertDecimal('20', $row->period_consumption);
        $this->assertDecimal('0', $row->period_losses);
        $this->assertDecimal('2', $row->avg_daily_consumption, 6);
        $this->assertDecimal('6', $row->reorder_point);
    }

    public function test_analysis_window_includes_first_day_and_excludes_previous_and_future_days(): void
    {
        $this->prepareForecast();
        $this->postAct(true);
        foreach ([0 => true, -9 => true, -10 => false, 1 => false] as $offset => $included) {
            $this->actMovements()->update(['created_at' => $this->dateAfter($offset) . ' 00:00:00']);
            $row = $this->row();
            $this->assertDecimal($included ? '1' : '0', $row->period_consumption);
            $this->assertDecimal($included ? '19' : '0', $row->period_losses);
            if (!$included) {
                $this->assertNull($row->reorder_point);
            }
        }
    }
}
