<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Services\Act\ActPostingService;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Illuminate\Testing\TestResponse;
use Tests\Support\StoreReportTestCase;
use Inertia\Testing\AssertableInertia as Assert;

class StoreLossesDetailsHttpTest extends StoreReportTestCase
{
    private const REPORT = 'reports.store.losses';
    private const DETAILS = 'reports.store.losses.details';

    private const CLINIC_ID = 1;
    private const ACT_ID = 9633;
    private const STORE_ID = 2;
    private const MATERIAL_ID = 16;
    private const BATCH_ID = 196;
    private const POSTING_DATE = '2026-12-17';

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

    private function details(array $f, array $filters = []): array
    {
        return $this->getJson(route(self::DETAILS, array_replace([
            'store_id' => $f['store_id'], 'material_id' => $f['material_id'],
            'date_from' => self::POSTING_DATE, 'date_to' => self::POSTING_DATE,
        ], $filters)))->assertOk()->assertHeader('Content-Type', 'application/json')
            ->assertJsonStructure(['data', 'summary', 'store_id', 'material_id', 'date_from', 'date_to',
                'pagination' => ['current_page', 'per_page', 'total', 'last_page']])->json();
    }

    private function decimal(mixed $expected, mixed $actual): void
    {
        $this->assertTrue(is_numeric($actual));
        $this->assertSame(0, bccomp((string) $expected, (string) $actual, 4));
    }

    private function assertEmptyDetails(array $r): void
    {
        $this->assertSame([], $r['data']);
        $this->assertCount(9, $r['summary']);
        foreach (['operations_count', 'documents_count', 'batches_count', 'qty', 'fact_qty', 'uses_qty', 'loss_amount'] as $key) {
            $this->decimal(0, $r['summary'][$key]);
        }
        $this->assertNull($r['summary']['first_loss_at']);
        $this->assertNull($r['summary']['last_loss_at']);
        $this->assertSame(0, $r['pagination']['total']);
        $this->assertSame(1, $r['pagination']['last_page']);
    }

    public function test_details_returns_operation_contract_and_values(): void
    {
        $f = $this->fixture();
        $r = $this->details($f);
        $this->assertCount(1, $r['data']);
        $this->assertSame($f['store_id'], $r['store_id']);
        $this->assertSame($f['material_id'], $r['material_id']);
        $this->assertSame(self::POSTING_DATE, $r['date_from']);
        $this->assertSame(self::POSTING_DATE, $r['date_to']);
        $row = $r['data'][0];
        foreach (['movement_id','store_id','material_id','material_name','category_id','category_name','batch_id','is_instrument','loss_type','qty','fact_qty','uses_qty','unit_name','unit_short_name','weight_unit_name','weight_unit_short_name','cost_amount','document_type','document_id','act_item_id','created_at'] as $key) {
            $this->assertArrayHasKey($key, $row);
        }
        $movement = $this->actMovements()->where('id', $row['movement_id'])->sole();
        $financial = DB::table($this->clinicTable('act_material_financials'))->where('movement_id', $movement->id)->sole();
        $this->assertSame('write_off', $financial->operation);
        $this->assertSame('instrument_breakage', $row['loss_type']);
        $this->assertTrue($row['is_instrument']);
        $this->assertSame('act', $row['document_type']);
        $this->assertEquals(self::ACT_ID, $row['document_id']);
        $this->assertEquals(self::BATCH_ID, $row['batch_id']);
        $this->assertEquals($f['material_id'], $row['material_id']);
        $this->assertEquals($f['store_id'], $row['store_id']);
        $this->assertEquals($f['category_id'], $row['category_id']);
        $this->assertSame($f['name'], $row['material_name']);
        $this->assertEquals($movement->act_item_id, $row['act_item_id']);
        foreach (['qty','fact_qty','uses_qty','cost_amount'] as $key) {
            $this->decimal($movement->$key, $row[$key]);
        }
        $this->decimal('298.30', $row['cost_amount']);
        $this->decimal(19, $row['uses_qty']);
        $this->decimal(1, $row['fact_qty']);
        $this->assertCount(9, $r['summary']);
        foreach (['operations_count'=>1,'documents_count'=>1,'batches_count'=>1,'qty'=>$movement->qty,'fact_qty'=>1,'uses_qty'=>19,'loss_amount'=>'298.30'] as $key=>$value) {
            $this->decimal($value, $r['summary'][$key]);
        }
        $this->assertSame($row['created_at'], $r['summary']['first_loss_at']);
        $this->assertSame($row['created_at'], $r['summary']['last_loss_at']);
    }

    public function test_period_boundaries(): void
    {
        $f = $this->fixture();
        $full = $this->details($f);
        $wide = $this->details($f, ['date_from'=>'2026-12-16','date_to'=>now('Europe/Kyiv')->toDateString()]);
        $this->assertSame($full['data'], $wide['data']);
        $this->assertSame($full['summary'], $wide['summary']);
        $this->assertEmptyDetails($this->details($f, ['date_from'=>'2026-12-16','date_to'=>'2026-12-16']));
    }

    public function test_unknown_material_is_empty(): void
    {
        $r = $this->details($this->fixture(), ['material_id'=>PHP_INT_MAX]);
        $this->assertSame(PHP_INT_MAX, $r['material_id']);
        $this->assertEmptyDetails($r);
    }

    public function test_other_material_is_empty(): void
    {
        $this->assertEmptyDetails($this->details($this->fixture(), ['material_id'=>29]));
    }

    public function test_pagination_preserves_summary(): void
    {
        $f = $this->fixture();
        $full = $this->details($f);
        foreach ([1,2,999] as $page) {
            $r = $this->details($f, ['page'=>$page,'per_page'=>1]);
            $this->assertSame($full['summary'], $r['summary']);
            $this->assertSame($page === 1 ? $full['data'] : [], $r['data']);
            foreach (['current_page'=>$page,'per_page'=>1,'total'=>1,'last_page'=>1] as $key=>$value) {
                $this->assertSame($value, $r['pagination'][$key]);
            }
        }
    }

    public function test_details_matches_main_report_with_filters(): void
    {
        $f = $this->fixture();
        foreach ([[], ['loss_type'=>'instrument_breakage'], ['is_instrument'=>1], ['is_instrument'=>0], ['loss_type'=>'expired']] as $filters) {
            $d = $this->details($f, $filters);
            $r = $this->report($f, $filters)->viewData('page')['props']['report'];
            $this->assertSame($r['date_from'], $d['date_from']);
            $this->assertSame($r['date_to'], $d['date_to']);
            $this->assertSame($r['data'] === [], $d['data'] === []);
            foreach (['operations_count','documents_count','batches_count','uses_qty','loss_amount'] as $key) {
                $this->decimal($r['summary'][$key], $d['summary'][$key]);
            }
            if ($r['data'] !== []) {
                foreach ($d['summary'] as $key=>$value) {
                    $this->assertArrayHasKey($key, $r['data'][0]);
                    $this->assertEquals($value, $r['data'][0][$key]);
                }
            }
        }
    }

    public function test_normal_consumption_is_not_loss(): void
    {
        $this->prepareContext();
        $this->postAct();
        $this->assertEmptyDetails($this->details(['store_id'=>self::STORE_ID,'material_id'=>self::MATERIAL_ID]));
    }

    public function test_details_is_read_only(): void
    {
        $f = $this->fixture();
        $before = $this->stockSnapshot();
        $financials = DB::table($this->clinicTable('act_material_financials'))->orderBy('id')->get()->toArray();
        foreach ([[], ['page'=>2,'per_page'=>1], ['is_instrument'=>0], ['loss_type'=>'expired']] as $filters) {
            $this->details($f, $filters);
            $this->assertStockUnchanged($before);
            $this->assertEquals($financials, DB::table($this->clinicTable('act_material_financials'))->orderBy('id')->get()->toArray());
        }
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
