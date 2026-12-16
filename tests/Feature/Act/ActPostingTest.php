<?php

namespace Tests\Feature\Act;

use App\Services\Act\ActPostingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ActPostingTest extends TestCase
{
    private const CLINIC_ID = 1;
    private const ACT_ID = 9633;
    private const STORE_ID = 2;

    private const TABLES = [
        'acts',
        'act_items',
        'store_batches',
        'store_balances',
        'store_movements',
        'act_service_financials',
        'act_material_financials',
    ];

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

        $database = DB::selectOne(
            'SELECT current_database() AS db'
        )->db;

        if ($database !== 'dentalcare_test') {
            throw new \LogicException(
                'Unsafe database connection: ' . $database
            );
        }

        DB::statement(
            'SET search_path TO clinic_1, public, core'
        );
    }

    protected function setUpOld(): void
    {
        parent::setUp();

        // Захист від запуску на робочій базі.
        if (
            !app()->environment('testing')
            || DB::connection()->getDatabaseName() !== 'dentalcare_test'
        ) {
            throw new \LogicException(
                'Integration tests require dentalcare_test database.'
            );
        }

        DB::statement(
            'SET search_path TO clinic_1, public, core'
        );
    }

    public function test_complete_act_posting(): void
    {
        // ARRANGE

        $originalAct = DB::table('acts')
            ->where('id', self::ACT_ID)
            ->first();

        $this->assertNotNull($originalAct);
        $this->assertSame('draft', $originalAct->status);
        $this->assertSame(0, DB::transactionLevel());

        $before = $this->snapshot();

        $posting = app(ActPostingService::class);

        DB::beginTransaction();

        try {
            // ACT

            $result = $posting->post(
                self::CLINIC_ID,
                self::ACT_ID,
                self::STORE_ID,
                $this->rows()
            );

            // ASSERT

            $this->assertTrue($result['posted']);

            $act = DB::table('acts')
                ->where('id', self::ACT_ID)
                ->first();

            $this->assertSame('posted', $act->status);
            $this->assertMoney('432.92', $act->total_amount);

            $this->assertSame(1, DB::transactionLevel());

            // ACT ITEMS

            $items = DB::table('act_items')
                ->where('act_id', self::ACT_ID)
                ->get();

            $this->assertCount(1, $items);

            $item = $items->first();

            $this->assertSame(19, (int) $item->service_id);
            $this->assertMoney('432.92', $item->total);

            $components = json_decode(
                $item->components,
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            $this->assertCount(4, $components);

            // STOCK MOVEMENTS

            $movementsQuery = DB::table('store_movements')
                ->where('document_type', 'act')
                ->where('document_id', self::ACT_ID);

            $movements = $movementsQuery->get();

            $this->assertCount(6, $movements);

            $this->assertMoney(
                '226.53',
                (clone $movementsQuery)->sum('cost_amount')
            );

            $this->assertTrue(
                $movements->every(
                    fn ($movement) =>
                        (int) $movement->direction === -1
                )
            );

            $this->assertTrue(
                $movements->every(
                    fn ($movement) =>
                        (int) $movement->act_item_id === (int) $item->id
                )
            );

            // BATCHES

            $this->assertBatch(194, '0', '0', '0.00', null);
            $this->assertBatch(195, '0.8', '4', '104.00', null);
            $this->assertBatch(196, '1', '1', '298.30', 19);
            $this->assertBatch(197, '0.7', '1.4', '70.00', null);
            $this->assertBatch(198, '0', '0', '0.00', null);
            $this->assertBatch(209, '1', '1', '1706.55', 49);
            $this->assertBatch(210, '1', '1', '1741.37', 50);

            // SERVICE FINANCIALS

            $financials = DB::table('act_service_financials')
                ->where('act_id', self::ACT_ID)
                ->get();

            $this->assertCount(1, $financials);

            $financial = $financials->first();

            $expectedFinancials = [
                'service_amount' => '150.00',
                'materials_cost' => '226.53',
                'materials_amount' => '282.92',
                'materials_margin' => '56.39',
                'gross_revenue' => '432.92',
                'discount_amount' => '0.00',
                'revenue_amount' => '432.92',
                'gross_margin' => '206.39',
            ];

            foreach ($expectedFinancials as $field => $expected) {
                $this->assertMoney(
                    $expected,
                    $financial->$field,
                    $field
                );
            }

            // MATERIAL FINANCIALS

            $detailsQuery = DB::table('act_material_financials')
                ->where(
                    'act_service_financial_id',
                    $financial->id
                );

            $details = $detailsQuery->get();

            $this->assertCount(6, $details);

            $this->assertMoney(
                '226.53',
                (clone $detailsQuery)->sum('cost_amount')
            );

            $this->assertMoney(
                '282.92',
                (clone $detailsQuery)->sum('revenue_amount')
            );

            $this->assertMoney(
                '56.39',
                (clone $detailsQuery)->sum('margin_amount')
            );

            $movementIds = $movements
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->sort()
                ->values()
                ->all();

            $financialMovementIds = $details
                ->pluck('movement_id')
                ->map(fn ($id) => (int) $id)
                ->sort()
                ->values()
                ->all();

            $this->assertSame(
                $movementIds,
                $financialMovementIds
            );

            // DUPLICATE POSTING

            $afterPosting = $this->snapshot();

            $duplicateRejected = false;

            try {
                $posting->post(
                    self::CLINIC_ID,
                    self::ACT_ID,
                    self::STORE_ID,
                    $this->rows()
                );
            } catch (ValidationException $e) {
                $duplicateRejected = in_array(
                    'Провести можна лише чернетку акта.',
                    $e->errors()['act'] ?? [],
                    true
                );
            }

            $this->assertTrue(
                $duplicateRejected,
                'Duplicate posting must be rejected.'
            );

            $this->assertSame(
                $afterPosting,
                $this->snapshot(),
                'Duplicate posting must not change data.'
            );

        } finally {
            // ROLLBACK навіть у разі невдалого assertion.

            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        }

        // VERIFY ROLLBACK

        $afterRollback = $this->snapshot();

        foreach (self::TABLES as $table) {
            $this->assertSame(
                $before[$table],
                $afterRollback[$table],
                "{$table} must be restored."
            );
        }

        $this->assertSame(0, DB::transactionLevel());
    }

    private function rows(): array
    {
        return [
            [
                'row_id' => 'complete-posting-test',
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
    }

    private function assertMoney(
        string $expected,
        mixed $actual,
        string $message = ''
    ): void {
        $this->assertNotNull($actual, $message);

        $this->assertSame(
            0,
            bccomp((string) $actual, $expected, 2),
            $message ?: "Expected {$expected}, got {$actual}"
        );
    }

    private function assertBatch(
        int $id,
        string $qty,
        string $fact,
        string $cost,
        ?int $uses
    ): void {
        $batch = DB::table('store_batches')
            ->where('id', $id)
            ->first();

        $this->assertNotNull($batch);

        $this->assertSame(
            0,
            bccomp((string) $batch->qty_left, $qty, 4),
            "Batch {$id}: qty_left"
        );

        $this->assertSame(
            0,
            bccomp((string) $batch->fact_qty_left, $fact, 4),
            "Batch {$id}: fact_qty_left"
        );

        $this->assertMoney(
            $cost,
            $batch->cost_left,
            "Batch {$id}: cost_left"
        );

        $this->assertSame(
            $uses,
            $batch->uses_left === null
                ? null
                : (int) $batch->uses_left,
            "Batch {$id}: uses_left"
        );
    }

    private function snapshot(): array
    {
        $result = [];

        foreach (self::TABLES as $table) {
            $result[$table] = DB::selectOne(
                "SELECT md5(
                    COALESCE(
                        string_agg(
                            row_to_json(t)::text,
                            ',' ORDER BY row_to_json(t)::text
                        ),
                        ''
                    )
                ) AS hash
                FROM {$table} t"
            )->hash;
        }

        return $result;
    }

    private function brokenRows(): array
    {
        $rows = $this->rows();
        $rows[0]['components'][2]['broken_batch_ids'] = [196];
        return $rows;
    }

    public function test_posting_broken_instrument_records_loss(): void
    {
        $before = $this->snapshot();
        DB::beginTransaction();
        try {
            $result = app(ActPostingService::class)->post(
                self::CLINIC_ID, self::ACT_ID, self::STORE_ID, $this->brokenRows()
            );
            $this->assertTrue($result['posted']);
            $act = DB::table('acts')->where('id', self::ACT_ID)->first();
            $this->assertSame('posted', $act->status);
            $this->assertMoney('432.92', $act->total_amount);
            $this->assertBatch(196, '0', '0', '0.00', 0);
            $this->assertBatch(209, '1', '1', '1706.55', 49);
            $financial = DB::table('act_service_financials')->where('act_id', self::ACT_ID)->sole();
            foreach (['materials_cost' => '226.53', 'materials_amount' => '282.92',
                'gross_margin' => '206.39', 'loss_amount' => '298.30',
                'margin_after_losses' => '-91.91', 'revenue_amount' => '432.92'] as $field => $expected) {
                $this->assertMoney($expected, $financial->$field, $field);
            }
            $details = DB::table('act_material_financials')->where('act_service_financial_id', $financial->id);
            $this->assertSame(6, (clone $details)->where('operation', 'consume')->count());
            $loss = (clone $details)->where('operation', 'write_off')->sole();
            $this->assertSame(196, (int) $loss->batch_id);
            $this->assertSame(16, (int) $loss->material_id);
            $this->assertTrue((bool) $loss->is_instrument);
            foreach (['cost_amount' => '298.30', 'gross_revenue' => '0',
                'markup_percent' => '0', 'discount_amount' => '0', 'margin_amount' => '-298.30',
                'uses_quantity' => '19', 'quantity' => '0'] as $field => $expected) {
                $this->assertMoney($expected, $loss->$field, $field);
            }
            $movements = DB::table('store_movements')->where('document_type', 'act')->where('document_id', self::ACT_ID);
            $this->assertSame(7, (clone $movements)->count());
            $this->assertMoney('524.83', (clone $movements)->sum('cost_amount'));
            $movement = (clone $movements)->where('id', $loss->movement_id)->sole();
            $this->assertSame(-1, (int) $movement->direction);
            $this->assertMoney('19', $movement->uses_qty);
            $this->assertMoney('1', $movement->fact_qty);
            $this->assertMoney('298.30', $movement->cost_amount);
            $this->assertSame(1, DB::transactionLevel());
        } finally {
            while (DB::transactionLevel() > 0) { DB::rollBack(); }
        }
        $this->assertSame($before, $this->snapshot());
    }

    public function test_breakage_posting_rolls_back_on_write_off_financial_failure(): void
    {
        DB::beginTransaction();
        try {
            DB::statement("ALTER TABLE act_material_financials ADD CONSTRAINT test_breakage_failure CHECK (operation <> 'write_off') NOT VALID");
            $before = $this->snapshot();
            try {
                app(ActPostingService::class)->post(self::CLINIC_ID, self::ACT_ID, self::STORE_ID, $this->brokenRows());
                $this->fail('Expected write-off constraint violation.');
            } catch (\Illuminate\Database\QueryException $e) {
                $this->assertSame('23514', (string) $e->getCode());
                $this->assertStringContainsString('test_breakage_failure', $e->getMessage());
            }
            $this->assertSame(1, DB::transactionLevel());
            $this->assertSame($before, $this->snapshot());
        } finally {
            while (DB::transactionLevel() > 0) { DB::rollBack(); }
        }
    }

    public function test_invalid_breakage_selections_are_rejected(): void
    {
        $before = $this->snapshot();
        foreach ([[2, [209]], [2, [196, 196]], [0, [194]]] as [$index, $ids]) {
            $rows = $this->rows();
            $rows[0]['components'][$index]['broken_batch_ids'] = $ids;
            DB::beginTransaction();
            try {
                try {
                    app(ActPostingService::class)->post(self::CLINIC_ID, self::ACT_ID, self::STORE_ID, $rows);
                    $this->fail('Invalid breakage selection accepted.');
                } catch (ValidationException $e) {
                    $this->assertTrue(collect(array_keys($e->errors()))->contains(fn ($key) => str_ends_with($key, '.broken_batch_ids')));
                }
                $this->assertSame($before, $this->snapshot());
                $this->assertSame(1, DB::transactionLevel());
            } finally {
                while (DB::transactionLevel() > 0) { DB::rollBack(); }
            }
        }
    }


    public function test_breakage_reallocates_instrument_for_next_service(): void
    {
        $before = $this->snapshot();
        DB::beginTransaction();
        try {
            // Existing fixture: material 29 has batches 209 and 210.
            $rows = [
                ['row_id' => 'breakage-first', 'pricing_id' => 19, 'quantity' => '1',
                    'components' => [['material_id' => 29, 'quantity' => '1.0000',
                        'mark_up' => '25.0000', 'broken_batch_ids' => [209]]]],
                ['row_id' => 'breakage-next', 'pricing_id' => 21, 'quantity' => '1',
                    'components' => [['material_id' => 29, 'quantity' => '1.0000',
                        'mark_up' => '25.0000']]],
            ];
            $result = app(ActPostingService::class)->post(
                self::CLINIC_ID, self::ACT_ID, self::STORE_ID, $rows
            );
            $this->assertTrue($result['posted']);
            $calculation = $result['calculation'];
            $first = $calculation['rows'][0]['components'][0];
            $next = $calculation['rows'][1]['components'][0];
            $this->assertCount(1, $first['batches']);
            $this->assertCount(1, $first['write_offs']);
            $this->assertCount(1, $next['batches']);
            $this->assertSame(209, (int) $first['batches'][0]['batch_id']);
            $this->assertSame(209, (int) $first['write_offs'][0]['batch_id']);
            $this->assertSame(210, (int) $next['batches'][0]['batch_id']);
            $this->assertEmpty($next['write_offs']);
            $this->assertMoney('1706.55', $calculation['totals']['loss_amount']);
            $this->assertBatch(209, '0', '0', '0.00', 0);
            $this->assertBatch(210, '1', '1', '1706.54', 49);
            $financials = DB::table('act_service_financials')->where('act_id', self::ACT_ID)->get();
            $this->assertCount(2, $financials);
            $firstFinancial = $financials->firstWhere('pricing_id', 19);
            $nextFinancial = $financials->firstWhere('pricing_id', 21);
            $this->assertNotNull($firstFinancial);
            $this->assertNotNull($nextFinancial);
            $this->assertMoney('1706.55', $firstFinancial->loss_amount);
            $this->assertMoney('0', $nextFinancial->loss_amount);
            $details = DB::table('act_material_financials');
            $this->assertSame(2, (clone $details)->where('act_service_financial_id', $firstFinancial->id)->count());
            $nextDetail = (clone $details)->where('act_service_financial_id', $nextFinancial->id)->sole();
            $this->assertSame('consume', $nextDetail->operation);
            $this->assertSame(210, (int) $nextDetail->batch_id);
            $this->assertSame(3, DB::table('store_movements')->where('document_type', 'act')
                ->where('document_id', self::ACT_ID)->count());
            $this->assertSame(1, DB::transactionLevel());
        } finally {
            while (DB::transactionLevel() > 0) { DB::rollBack(); }
        }
        $this->assertSame($before, $this->snapshot());
        $this->assertSame(0, DB::transactionLevel());
    }

}
