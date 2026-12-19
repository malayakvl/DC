<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Services\Act\ActPostingService;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ClinicTestCase;

class StoreLossesPaginationHttpTest extends ClinicTestCase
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

    private function postAct(array $rows): void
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
                $rows
            );

            $this->assertTrue($result['posted']);

            $act = DB::table(
                $this->clinicTable('acts')
            )
                ->where('id', self::ACT_ID)
                ->sole();

            $this->assertSame('posted', $act->status);

            $this->assertSame(1, DB::transactionLevel());
            $expectedMovements = $this->actMovements()->count();
            $this->assertGreaterThan(0, $expectedMovements);
            $updated = $this->actMovements()->update([
                'created_at' => self::POSTING_DATE . ' 12:00:00',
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

    private function fixture(): array
    {
        $this->prepareContext();
        $date = DB::table($this->clinicTable('acts'))->where('id', self::ACT_ID)->value('act_date');
        $ids = DB::table($this->clinicTable('store_batches'))
            ->where('store_id', self::STORE_ID)->where('material_id', 29)
            ->where('fact_qty_left', '>', 0)->where('uses_left', '>', 1)
            ->whereDate('arrived_at', '<=', $date)
            ->where(fn ($q) => $q->whereNull('expiry_date')->orWhereDate('expiry_date', '>=', $date))
            ->orderByRaw('expiry_date ASC NULLS LAST')->orderBy('arrived_at')->orderBy('id')
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->assertCount(2, $ids);
        $rows = $this->rows(true);
        $rows[0]['components'][3]['broken_batch_ids'] = [$ids[0]];
        $second = $rows[0];
        $second['row_id'] = 'losses-pagination-second';
        $second['components'] = [$rows[0]['components'][3]];
        $second['components'][0]['broken_batch_ids'] = [$ids[1]];
        $rows[] = $second;
        $this->postAct($rows);
        $losses = DB::table($this->clinicTable('act_material_financials'))
            ->whereIn('movement_id', $this->actMovements()->pluck('id'))
            ->where('operation', 'write_off')->get();
        $this->assertCount(3, $losses);
        $this->assertCount(2, $losses->where('material_id', 29));
        return $losses->all();
    }

    private function fetchPage(int $page = 1, int $per = 25, ?int $material = null): array
    {
        $params = ['store_id' => self::STORE_ID, 'date_from' => self::POSTING_DATE,
            'date_to' => self::POSTING_DATE, 'loss_type' => 'instrument_breakage',
            'is_instrument' => 1, 'page' => $page, 'per_page' => $per];
        if ($material !== null) {
            return $this->getJson(route('reports.store.losses.details', $params + ['material_id' => $material]))
                ->assertOk()->assertJsonPath('material_id', $material)
                ->assertJsonPath('store_id', self::STORE_ID)->json();
        }
        $response = $this->get(route('reports.store.losses', $params))->assertOk()
            ->assertInertia(fn (Assert $view) => $view->component('Report/Store/Losses', false)
                ->where('filters.page', $page)->where('filters.per_page', $per)
                ->where('filters.store_id', self::STORE_ID)->where('filters.is_instrument', true)
                ->where('filters.loss_type', 'instrument_breakage')->etc());
        return $response->viewData('page')['props']['report'];
    }

    private function assertPages(array $full, ?int $material = null): void
    {
        $count = count($full['data']);
        $this->assertEquals($count, $full['pagination']['total']);
        $actual = [];
        for ($page = 1; $page <= $count + 1; $page++) {
            $part = $this->fetchPage($page, 1, $material);
            $this->assertSame($full['summary'], $part['summary']);
            $this->assertSame($page <= $count ? [$full['data'][$page - 1]] : [], $part['data']);
            foreach (['current_page' => $page, 'per_page' => 1, 'total' => $count, 'last_page' => $count] as $key => $value) {
                $this->assertEquals($value, $part['pagination'][$key]);
            }
            $actual = array_merge($actual, $part['data']);
        }
        $this->assertSame($full['data'], $actual);
    }

    public function test_multiple_material_pages_preserve_full_summary(): void
    {
        $losses = $this->fixture();
        $before = $this->snapshot();
        $full = $this->fetchPage();
        $this->assertCount(2, $full['data']);
        $this->assertEqualsCanonicalizing([16, 29], array_column($full['data'], 'material_id'));
        $this->assertGreaterThanOrEqual($full['data'][1]['loss_amount'], $full['data'][0]['loss_amount']);
        foreach (['materials_count' => 2, 'operations_count' => 3, 'documents_count' => 1,
            'batches_count' => 3, 'instruments_qty' => 3, 'material_loss_amount' => 0] as $key => $value) {
            $this->assertDecimal((string) $value, $full['summary'][$key], 4);
        }
        $total = '0.00';
        foreach ($losses as $loss) { $total = bcadd($total, (string) $loss->cost_amount, 2); }
        $this->assertDecimal($total, $full['summary']['loss_amount']);
        $this->assertDecimal($total, $full['summary']['instrument_loss_amount']);
        foreach ($full['data'] as $row) {
            $detail = $this->fetchPage(material: (int) $row['material_id']);
            foreach (['operations_count', 'documents_count', 'batches_count', 'qty', 'fact_qty', 'uses_qty', 'loss_amount'] as $key) {
                $this->assertDecimal((string) $row[$key], $detail['summary'][$key], 4);
            }
        }
        $this->assertPages($full);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_multiple_operation_pages_preserve_order_and_summary(): void
    {
        $losses = collect($this->fixture())->where('material_id', 29);
        $before = $this->snapshot();
        $full = $this->fetchPage(material: 29);
        $this->assertCount(2, $full['data']);
        $ids = $losses->pluck('movement_id')->map(fn ($id) => (int) $id)->sortDesc()->values()->all();
        $this->assertEquals($ids, array_column($full['data'], 'movement_id'));
        $this->assertCount(2, array_unique(array_column($full['data'], 'batch_id')));
        foreach (['operations_count' => 2, 'documents_count' => 1, 'batches_count' => 2, 'fact_qty' => 2, 'uses_qty' => 98] as $key => $value) {
            $this->assertDecimal((string) $value, $full['summary'][$key], 4);
        }
        $total = '0.00';
        foreach ($losses as $loss) { $total = bcadd($total, (string) $loss->cost_amount, 2); }
        $this->assertDecimal($total, $full['summary']['loss_amount']);
        $this->assertPages($full, 29);
        $this->assertSame($before, $this->snapshot());
    }
}
