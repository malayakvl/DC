<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Services\Act\ActPostingService;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ClinicTestCase;

class StoreHistoricalActHttpTest extends ClinicTestCase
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
                'row_id' => 'historical-report-act-test',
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
        return DB::table($this->clinicTable('store_movements'))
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

        $act = DB::table($this->clinicTable('acts'))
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

        // Контролируемая дата исключительно
        // внутри тестовой транзакции.
        $updated = $this->actMovements()->update([
            'created_at' => self::POSTING_DATE . ' 12:00:00',
        ]);

        $this->assertSame(
            $expectedMovements,
            $updated
        );
    }

    private function assertDecimal(string $expected, mixed $actual): void
    {
        $this->assertNotNull($actual);
        $this->assertSame(0, bccomp((string) $actual, $expected, 2));
    }

    private function report(?string $date): array
    {
        $filters = ['store_id' => self::STORE_ID, 'per_page' => 100, 'hide_zero' => 0];
        if ($date !== null) {
            $filters['as_of'] = $date;
        }
        $response = $this->get(route('reports.store.balances', $filters));
        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Report/Store/Balance')
            ->where('filters.store_id', self::STORE_ID)
            ->where('filters.as_of', $date)
            ->has('report.data')
            ->has('report.summary')
            ->etc());
        $report = $response->viewData('page')['props']['report'];
        $this->assertSame(1, $report['pagination']['last_page']);
        $this->assertCount($report['pagination']['total'], $report['data']);
        return $report;
    }

    private function snapshot(): array
    {
        $result = [];
        foreach (['store_balances', 'store_batches', 'store_movements'] as $table) {
            $query = DB::table($this->clinicTable($table));
            if ($table === 'store_balances') {
                $query->orderBy('store_id')->orderBy('material_id');
            } else {
                $query->orderBy('id');
            }
            $result[$table] = $query->get()->map(fn ($row) => (array) $row)->all();
        }
        return $result;
    }

    private function verifyActReport(bool $broken): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('dentalcare_test', DB::connection()->getDatabaseName());
        $this->assertSame(1, DB::transactionLevel());
        $this->createClinicContext(['report-view', 'store-view']);
        DB::table('core.clinics')->where('id', self::CLINIC_ID)
            ->update(['user_id' => $this->clinicUser->id]);
        $this->assertSame('draft', DB::table($this->clinicTable('acts'))
            ->where('id', self::ACT_ID)->value('status'));
        $this->assertSame(0, $this->actMovements()->count());

        $beforeSnapshot = $this->snapshot();
        $previous = $this->report(self::DATE_BEFORE);
        $before = $this->report(self::POSTING_DATE);
        $this->assertNotEmpty($before['data']);
        $this->assertSame($beforeSnapshot, $this->snapshot());

        $path = DB::selectOne('SHOW search_path')->search_path;
        try {
            DB::selectOne("SELECT set_config('search_path', ?, false)",
                [$this->clinicSchema() . ', public, core']);
            $this->postAct($broken);
        } finally {
            DB::selectOne("SELECT set_config('search_path', ?, false)", [$path]);
        }

        $afterSnapshot = $this->snapshot();
        $this->assertSame($previous, $this->report(self::DATE_BEFORE));
        $after = $this->report(self::POSTING_DATE);
        $this->assertDecimal($broken ? '524.83' : '226.53', bcsub(
            (string) $before['summary']['cost_total'],
            (string) $after['summary']['cost_total'], 2));
        $current = $this->report(null);

        $this->assertSame(
            json_encode($after, JSON_THROW_ON_ERROR),
            json_encode($current, JSON_THROW_ON_ERROR)
        );
        $this->assertSame($afterSnapshot, $this->snapshot());
    }

    public function test_http_history_after_normal_act(): void
    {
        $this->verifyActReport(false);
    }

    public function test_http_history_after_act_with_breakage(): void
    {
        $this->verifyActReport(true);
    }
}
