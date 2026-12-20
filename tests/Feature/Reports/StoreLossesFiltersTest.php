<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Services\Act\ActPostingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;
use Tests\Support\ClinicTestCase;

class StoreLossesFiltersTest extends ClinicTestCase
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
                'row_id' => 'store-losses-filters-test',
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

    private function report(array $filters = [], bool $details = false): array
    {
        $f = array_replace([
            'schema' => $this->clinicSchema(), 'store' => self::STORE_ID,
            'material' => self::MATERIAL_ID, 'from' => self::POSTING_DATE,
            'to' => self::POSTING_DATE, 'category' => null, 'search' => null,
            'type' => null, 'instrument' => null, 'page' => 1, 'per' => 25,
        ], $filters);
        $instrument = $f['instrument'] === null ? null : ($f['instrument'] ? 'true' : 'false');
        if ($details) {
            $sql = 'SELECT core.get_store_losses_details_report(?::text,?::bigint,?::bigint,?::date,?::date,?::text,?::boolean,?::integer,?::integer) AS report';
            $args = [$f['schema'],$f['store'],$f['material'],$f['from'],$f['to'],$f['type'],$instrument,$f['page'],$f['per']];
        } else {
            $sql = 'SELECT core.get_store_losses_report(?::text,?::bigint,?::date,?::date,?::bigint,?::text,?::text,?::boolean,?::integer,?::integer) AS report';
            $args = [$f['schema'],$f['store'],$f['from'],$f['to'],$f['category'],$f['search'],$f['type'],$instrument,$f['page'],$f['per']];
        }
        return json_decode(DB::selectOne($sql,$args)->report,true,512,JSON_THROW_ON_ERROR);
    }

    private function baseline(bool $details = false): array
    {
        $r = $this->report([], $details);
        $this->assertCount(1, $r['data']);
        $this->assertSame(1, $r['pagination']['total']);
        $this->assertDecimal('298.30', $r['summary']['loss_amount'], 2);
        $this->assertDecimal('19', $r['summary']['uses_qty']);
        return $r;
    }

    private function assertEmptyLossesReport(array $r): void
    {
        $this->assertSame([], $r['data']);
        $this->assertSame(0, $r['pagination']['total']);
        $this->assertSame(1, $r['pagination']['last_page']);
        foreach ($r['summary'] as $key => $value) {
            if (in_array($key, ['first_loss_at','last_loss_at'], true)) {
                $this->assertNull($value);
            } else {
                $this->assertDecimal('0', $value);
            }
        }
    }

    public function test_category_and_literal_search(): void
    {
        $this->prepareContext();
        $this->postAct(true);
        $base = $this->baseline();
        $row = $base['data'][0];
        $this->assertNotNull($row['category_id']);
        foreach ([['category'=>$row['category_id']], ['search'=>'  '.mb_strtoupper($row['material_name']).'  '], ['search'=>'   '], ['category'=>$row['category_id'],'search'=>$row['material_name'],'type'=>'instrument_breakage','instrument'=>true]] as $filters) {
            $this->assertSame($base, $this->report($filters));
        }
        foreach ([['category'=>PHP_INT_MAX], ['search'=>'__nonexistent_loss_material__'], ['search'=>'%'], ['search'=>'_'], ['category'=>PHP_INT_MAX,'search'=>$row['material_name']]] as $filters) {
            $this->assertEmptyLossesReport($this->report($filters));
        }
    }

    public function test_loss_type_and_instrument_filters(): void
    {
        $this->prepareContext();
        $this->postAct(true);
        foreach ([false,true] as $details) {
            $base = $this->baseline($details);
            foreach ([['type'=>'instrument_breakage'], ['instrument'=>true], ['type'=>'instrument_breakage','instrument'=>true]] as $filters) {
                $this->assertSame($base,$this->report($filters,$details));
            }
            foreach (['expired','damaged','lost','inventory_shortage','other'] as $type) {
                $this->assertEmptyLossesReport($this->report(['type'=>$type],$details));
            }
            $this->assertEmptyLossesReport($this->report(['instrument'=>false],$details));
            $this->assertEmptyLossesReport($this->report(['type'=>'instrument_breakage','instrument'=>false],$details));
        }
    }

    public function test_period_and_material_filters(): void
    {
        $this->prepareContext();
        $this->postAct(true);
        foreach ([false,true] as $details) {
            $base = $this->baseline($details);
            $wide = $this->report(['from'=>'2026-12-16','to'=>'2026-12-18'],$details);
            $this->assertSame($base['data'],$wide['data']);
            $this->assertSame($base['summary'],$wide['summary']);
            $this->assertEmptyLossesReport($this->report(['from'=>self::DATE_BEFORE,'to'=>self::DATE_BEFORE],$details));
            $this->assertEmptyLossesReport($this->report(['from'=>'2026-12-18','to'=>'2026-12-18'],$details));
        }
        $this->assertEmptyLossesReport($this->report(['material'=>PHP_INT_MAX],true));
        $this->assertSame([],DB::select('SELECT * FROM core.get_store_losses_core(?::text,?::bigint,?::date,?::date,?::bigint)',[$this->clinicSchema(),self::STORE_ID,self::POSTING_DATE,self::POSTING_DATE,PHP_INT_MAX]));
    }

    public function test_pagination_does_not_change_summary(): void
    {
        $this->prepareContext();
        $this->postAct(true);
        foreach ([false,true] as $details) {
            $base = $this->baseline($details);
            $first = $this->report(['per'=>1],$details);
            $second = $this->report(['per'=>1,'page'=>2],$details);
            $this->assertSame($base['data'],$first['data']);
            $this->assertSame([], $second['data']);
            foreach ([$first,$second] as $r) {
                $this->assertSame($base['summary'],$r['summary']);
                $this->assertSame(1,$r['pagination']['total']);
                $this->assertSame(1,$r['pagination']['last_page']);
                $this->assertSame(1,$r['pagination']['per_page']);
            }
            $this->assertSame(1,$first['pagination']['current_page']);
            $this->assertSame(2,$second['pagination']['current_page']);
        }
    }

    private function assertInvalid(callable $query): void
    {
        $level = DB::transactionLevel();
        DB::beginTransaction();
        try {
            $query();
            $this->fail('Expected SQLSTATE 22023');
        } catch (QueryException $e) {
            $this->assertSame('22023',(string)$e->getCode());
        } finally {
            DB::rollBack($level);
        }
        $this->assertSame($level,DB::transactionLevel());
    }

    public function test_invalid_report_arguments(): void
    {
        $this->prepareContext();
        $common = [ ['schema'=>null], ['schema'=>'public'], ['schema'=>'clinic_0'], ['schema'=>'clinic_9223372036854775807'], ['schema'=>'clinic_1; SELECT 1'], ['store'=>null], ['store'=>0], ['store'=>-1], ['from'=>null], ['to'=>null], ['from'=>'2026-12-18'], ['from'=>'-infinity'], ['to'=>'infinity'], ['type'=>'consume'], ['type'=>''], ['page'=>null], ['page'=>0], ['page'=>-1], ['per'=>null], ['per'=>0], ['per'=>101] ];
        foreach ([false,true] as $details) {
            foreach ($common as $filters) {
                $this->assertInvalid(fn()=> $this->report($filters,$details));
            }
        }
        foreach ([0,-1] as $category) {
            $this->assertInvalid(fn()=> $this->report(['category'=>$category]));
        }
        foreach ([null,0,-1] as $material) {
            $this->assertInvalid(fn()=> $this->report(['material'=>$material],true));
        }
        $this->assertEmptyLossesReport($this->report());
    }

    public function test_invalid_core_arguments(): void
    {
        $this->prepareContext();
        $base = [$this->clinicSchema(),self::STORE_ID,self::POSTING_DATE,self::POSTING_DATE,null];
        foreach ([[0,null],[0,'public'],[0,'clinic_0'],[0,'clinic_9223372036854775807'],[1,null],[1,0],[1,-1],[2,null],[3,null],[2,'2026-12-18'],[2,'-infinity'],[3,'infinity'],[4,0],[4,-1]] as [$index,$value]) {
            $args = $base;
            $args[$index] = $value;
            $this->assertInvalid(fn()=> DB::select('SELECT * FROM core.get_store_losses_core(?::text,?::bigint,?::date,?::date,?::bigint)',$args));
        }
        $this->assertSame([],DB::select('SELECT * FROM core.get_store_losses_core(?::text,?::bigint,?::date,?::date,?::bigint)',$base));
    }
}
