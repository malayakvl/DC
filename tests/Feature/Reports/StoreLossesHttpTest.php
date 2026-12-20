<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Services\Act\ActPostingService;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Illuminate\Testing\TestResponse;
use Tests\Support\StoreReportTestCase;
use Inertia\Testing\AssertableInertia as Assert;

class StoreLossesHttpTest extends StoreReportTestCase
{
    private const REPORT = 'reports.store.losses';
    private const DETAILS = 'reports.store.losses.details';

    private const CLINIC_ID = 1;
    private const ACT_ID = 9633;
    private const STORE_ID = 2;
    private const MATERIAL_ID = 16;
    private const BATCH_ID = 196;
    private const POSTING_DATE = '2026-12-17';

    private const PERIOD = ['date_from' => '2026-01-01', 'date_to' => '2026-01-16'];

    private function fixture(): array
    {
        $this->prepareContext();
        $this->postAct(true);
        $material = DB::table($this->clinicTable('materials'))->where('id', self::MATERIAL_ID)->sole();
        return ['store_id' => self::STORE_ID, 'material_id' => self::MATERIAL_ID,
            'name' => $material->name, 'category_id' => (int) $material->category_id];
    }

    private function report(array $f, array $filters = []): TestResponse
    {
        return $this->get(route(self::REPORT, array_replace([
            'store_id' => $f['store_id'], 'date_from' => self::POSTING_DATE,
            'date_to' => self::POSTING_DATE,
        ], $filters)))->assertOk();
    }

    private function summary(bool $empty = false): array
    {
        $values = ['materials_count' => 1, 'operations_count' => 1,
            'documents_count' => 1, 'batches_count' => 1, 'instruments_qty' => 1,
            'uses_qty' => 19, 'loss_amount' => '298.30',
            'instrument_loss_amount' => '298.30', 'material_loss_amount' => 0];
        return $empty ? array_fill_keys(array_keys($values), 0) : $values;
    }

    private function assertSummary(Assert $page, bool $empty = false): void
    {
        $page->has('report.summary', 9);
        foreach ($this->summary($empty) as $key => $value) {
            $page->where('report.summary.'.$key, fn ($actual) => is_numeric($actual) && bccomp((string) $actual, (string) $value, 4) === 0);
        }
    }

    private function assertLoss(TestResponse $response, array $f): void
    {
        $response->assertInertia(function (Assert $page) use ($f) {
            $page->component('Report/Store/Losses', false)
                ->where('filters.store_id', $f['store_id'])
                ->has('report.data', 1)->where('report.data.0.store_id', $f['store_id'])
                ->where('report.data.0.material_id', $f['material_id'])
                ->where('report.data.0.material_name', $f['name'])
                ->where('report.data.0.category_id', $f['category_id'])
                ->where('report.data.0.is_instrument', true)
                ->where('report.pagination.total', 1)->where('report.pagination.last_page', 1);
            $this->assertSummary($page);
            foreach (['operations_count' => 1, 'documents_count' => 1, 'batches_count' => 1,
                'fact_qty' => 1, 'uses_qty' => 19, 'loss_amount' => '298.30'] as $key => $value) {
                $page->where('report.data.0.'.$key, fn ($actual) => is_numeric($actual) && bccomp((string) $actual, (string) $value, 4) === 0);
            }
            $page->etc();
        });
    }

    private function assertEmptyReport(TestResponse $response): void
    {
        $response->assertInertia(function (Assert $page) {
            $page->component('Report/Store/Losses', false)->has('report.data', 0)
                ->where('report.pagination.total', 0)->where('report.pagination.last_page', 1);
            $this->assertSummary($page, true);
            $page->etc();
        });
    }

    public function test_report_contains_real_loss(): void
    {
        $f = $this->fixture();
        $response = $this->report($f);
        $this->assertLoss($response, $f);
        $response->assertInertia(fn (Assert $page) => $page
            ->where('report.date_from', self::POSTING_DATE)->where('report.date_to', self::POSTING_DATE)->etc());
    }

    public function test_default_period_and_filters(): void
    {
        $this->createReportContext();
        $payload = $this->createPostedInvoice();
        $today = now('Europe/Kyiv');
        $response = $this->get(route(self::REPORT, ['store_id' => (int) $payload['store_id']]))->assertOk();
        $this->assertEmptyReport($response);
        $response->assertInertia(fn (Assert $page) => $page
            ->where('filters.date_from', $today->copy()->startOfMonth()->toDateString())
            ->where('filters.date_to', $today->toDateString())
            ->where('report.date_from', $today->copy()->startOfMonth()->toDateString())
            ->where('report.date_to', $today->toDateString())
            ->where('filters.category_id', null)->where('filters.search', '')
            ->where('filters.loss_type', null)->where('filters.is_instrument', null)
            ->where('filters.page', 1)->where('filters.per_page', 25)->etc());
    }

    public function test_before_loss_is_empty(): void
    {
        $f = $this->fixture();
        $this->assertEmptyReport($this->report($f, ['date_from' => '2026-12-16', 'date_to' => '2026-12-16']));
    }

    public function test_today_is_allowed(): void
    {
        $f = $this->fixture();
        $this->assertLoss($this->report($f, ['date_to' => now('Europe/Kyiv')->toDateString()]), $f);
    }

    public function test_filter_dictionaries(): void
    {
        $f = $this->fixture();
        $this->report($f)->assertInertia(fn (Assert $page) => $page
            ->where('stores', fn ($rows) => collect($rows)->contains(fn ($r) => (int) $r['id'] === $f['store_id']))
            ->where('categories', fn ($rows) => collect($rows)->contains(fn ($r) => (int) $r['id'] === $f['category_id']))->etc());
    }

    public function test_category_and_trimmed_search_filters(): void
    {
        $f = $this->fixture();
        $search = mb_strtoupper($f['name']);
        $response = $this->report($f, ['category_id' => $f['category_id'], 'search' => '  '.$search.'  ']);
        $this->assertLoss($response, $f);
        $response->assertInertia(fn (Assert $page) => $page->where('filters.category_id', $f['category_id'])
            ->where('filters.search', $search)->etc());
    }

    public function test_unknown_category_is_empty(): void
    {
        $f = $this->fixture();
        $this->assertEmptyReport($this->report($f, ['category_id' => PHP_INT_MAX]));
    }

    public function test_search_is_literal(): void
    {
        $f = $this->fixture();
        $before = $this->stockSnapshot();
        foreach (['%', '_', "' OR 1=1 --"] as $search) {
            $this->assertEmptyReport($this->report($f, ['search' => $search]));
        }
        $this->assertStockUnchanged($before);
        $this->assertLoss($this->report($f), $f);
    }

    public static function lossTypes(): array
    {
        return [['instrument_breakage', true], ['expired', false], ['damaged', false],
            ['lost', false], ['inventory_shortage', false], ['other', false]];
    }

    #[DataProvider('lossTypes')]
    public function test_loss_type_filter(string $type, bool $matches): void
    {
        $f = $this->fixture();
        $response = $this->report($f, ['loss_type' => $type, 'is_instrument' => 1]);
        $response->assertInertia(fn (Assert $page) => $page->where('filters.loss_type', $type)
            ->where('filters.is_instrument', true)->etc());
        if ($matches) { $this->assertLoss($response, $f); }
        else { $this->assertEmptyReport($response); }
    }

    public function test_pagination_preserves_filters_and_full_summary(): void
    {
        $f = $this->fixture();
        $filters = ['category_id' => $f['category_id'], 'search' => $f['name'],
            'loss_type' => 'instrument_breakage', 'is_instrument' => 1, 'per_page' => 1];
        $this->assertLoss($this->report($f, $filters + ['page' => 1]), $f);
        $this->report($f, $filters + ['page' => 2])->assertInertia(function (Assert $page) use ($f, $filters) {
            foreach ($filters as $key => $value) { $page->where('filters.'.$key, $key === 'is_instrument' ? true : $value); }
            $page->where('filters.store_id', $f['store_id'])->where('filters.date_from', self::POSTING_DATE)
                ->where('filters.date_to', self::POSTING_DATE)->where('filters.page', 2)
                ->has('report.data', 0)->where('report.pagination.current_page', 2)
                ->where('report.pagination.per_page', 1)->where('report.pagination.total', 1)->where('report.pagination.last_page', 1);
            $this->assertSummary($page);
            $page->etc();
        });
    }

    public function test_report_is_read_only(): void
    {
        $f = $this->fixture();
        $before = $this->stockSnapshot();
        $financials = DB::table($this->clinicTable('act_material_financials'))->orderBy('id')->get()->toArray();
        foreach (['2026-12-16', self::POSTING_DATE, '2026-12-18'] as $date) {
            $this->report($f, ['date_from' => $date, 'date_to' => $date]);
            $this->assertStockUnchanged($before);
            $this->assertEquals($financials, DB::table($this->clinicTable('act_material_financials'))->orderBy('id')->get()->toArray());
        }
    }

    public function test_normal_consumption_is_not_loss(): void
    {
        $this->prepareContext();
        $this->postAct();
        $this->assertEmptyReport($this->report(['store_id' => self::STORE_ID]));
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
}
