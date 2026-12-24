<?php

declare(strict_types=1);

namespace Tests\Concurrency;

use Illuminate\Support\Facades\DB;
use Tests\Support\ConcurrencyProcessRunner;
use Tests\Support\StorePostingConcurrencyTestCase;

final class StorePostingConcurrencyTest
    extends StorePostingConcurrencyTestCase
{
    private const WORKER =
        'tests/Support/StorePostingConcurrencyWorker.php';

    public function test_act_and_invoice_use_same_store_lock(): void
    {
        $fixture = $this->createPostingFixture();

        $storeId = $fixture['store_id'];
        $materialId = $fixture['material_id'];
        $schema = "clinic_{$fixture['clinic_id']}";

        $balanceQuery = DB::table(
            $this->clinicTable('store_balances')
        )
            ->where('store_id', $storeId)
            ->where('material_id', $materialId);

        $before = (clone $balanceQuery)->sole();

        $this->assertSame(
            '20.0000',
            (string) $before->fact_qty
        );

        $runner = new ConcurrencyProcessRunner();

        $success = false;

        try {
            $this->assertSame(0, DB::transactionLevel());

            DB::beginTransaction();

            DB::selectOne(
                'SELECT core.lock_store(
                    CAST(? AS text),
                    CAST(? AS bigint)
                )',
                [$schema, $storeId]
            );

            $context = [
                'clinic' => $fixture['clinic_id'],
                'filial' => $fixture['filial_id'],
                'user' => $fixture['user_id'],
                'store' => $storeId,
            ];

            $actWorker = $runner->start(
                self::WORKER,
                array_merge($context, [
                    'kind' => 'act',
                    'document_id' => $fixture['act_id'],
                    'rows' => $fixture['rows'],
                ])
            );

            $invoiceWorker = $runner->start(
                self::WORKER,
                array_merge($context, [
                    'kind' => 'income',
                    'document_id' => $fixture['invoice_id'],
                    'payload' => $fixture['invoice_payload'],
                ])
            );

            $runner->waitUntilBlocked([
                $actWorker,
                $invoiceWorker,
            ]);

            DB::select('SELECT pg_stat_clear_snapshot()');

            // Обидва документи повинні очікувати
            // саме на advisory lock нашого складу.

            $blocked = DB::selectOne(
                "SELECT COUNT(*) AS n
                 FROM pg_stat_activity a
                 JOIN pg_locks waiting
                   ON waiting.pid = a.pid
                  AND waiting.locktype = 'advisory'
                  AND NOT waiting.granted
                 JOIN pg_locks held
                   ON held.locktype = waiting.locktype
                  AND held.database = waiting.database
                  AND held.classid = waiting.classid
                  AND held.objid = waiting.objid
                  AND held.objsubid = waiting.objsubid
                  AND held.granted
                  AND held.pid = pg_backend_pid()
                 WHERE a.datname = current_database()
                   AND a.application_name IN (?, ?)
                   AND a.wait_event_type = 'Lock'
                   AND a.wait_event = 'advisory'",
                [$actWorker, $invoiceWorker]
            )->n;

            $this->assertSame(
                2,
                (int) $blocked,
                'Both documents must wait on the same store lock.'
            );

            // Поки склад заблокований,
            // залишки не повинні змінюватися.

            $this->assertSame(
                (array) $before,
                (array) (clone $balanceQuery)->sole()
            );

            $this->assertSame(
                'draft',
                DB::table($this->clinicTable('acts'))
                    ->where('id', $fixture['act_id'])
                    ->value('status')
            );

            $this->assertSame(
                'draft',
                DB::table($this->clinicTable('invoices'))
                    ->where('id', $fixture['invoice_id'])
                    ->value('status')
            );

            // Знімаємо блокування.

            DB::commit();

            $results = $runner->collect();

            $this->assertCount(2, $results);

            $actResult = $results[$actWorker];
            $invoiceResult = $results[$invoiceWorker];

            $this->assertNotSame(
                $actResult['pid'],
                $invoiceResult['pid']
            );

            $this->assertSame(
                'posted',
                $actResult['status']
            );

            $this->assertSame(
                'posted',
                $invoiceResult['status']
            );

            // Перевіряємо фактичний стан документів.

            $act = DB::table(
                $this->clinicTable('acts')
            )->where('id', $fixture['act_id'])->sole();

            $invoice = DB::table(
                $this->clinicTable('invoices')
            )->where('id', $fixture['invoice_id'])->sole();

            $this->assertSame('posted', $act->status);
            $this->assertSame('posted', $invoice->status);

            // 20 + 20 - 1 = 39.

            $after = (clone $balanceQuery)->sole();

            $this->assertSame(
                '39.0000',
                (string) $after->fact_qty
            );

            $batches = DB::table(
                $this->clinicTable('store_batches')
            )
                ->where('store_id', $storeId)
                ->where('material_id', $materialId)
                ->get();

            $this->assertCount(2, $batches);

            $this->assertEquals(
                39,
                $batches->sum('fact_qty_left')
            );

            $this->assertEquals(
                390,
                $batches->sum('cost_left')
            );

            // Перевіряємо складські рухи акта.

            $actMovements = DB::table(
                $this->clinicTable('store_movements')
            )
                ->where('document_type', 'act')
                ->where('document_id', $fixture['act_id'])
                ->get();

            $this->assertCount(1, $actMovements);

            $movement = $actMovements->first();

            $this->assertSame(
                -1,
                (int) $movement->direction
            );

            $this->assertSame(
                $storeId,
                (int) $movement->store_id
            );

            $this->assertSame(
                $materialId,
                (int) $movement->material_id
            );

            $this->assertEquals(1, $movement->fact_qty);
            $this->assertEquals(10, $movement->cost_amount);

            // Перевіряємо складські рухи приходу.

            $incomeMovements = DB::table(
                $this->clinicTable('store_movements')
            )
                ->where('document_type', 'income')
                ->where('document_id', $fixture['invoice_id'])
                ->get();

            $this->assertCount(1, $incomeMovements);

            $income = $incomeMovements->first();

            $this->assertSame(
                1,
                (int) $income->direction
            );

            $this->assertSame(
                $storeId,
                (int) $income->store_id
            );

            $this->assertSame(
                $materialId,
                (int) $income->material_id
            );

            $this->assertEquals(20, $income->fact_qty);
            $this->assertEquals(200, $income->cost_amount);

            // Фінансовий результат акта.

            $financial = DB::table(
                $this->clinicTable('act_service_financials')
            )
                ->where('act_id', $fixture['act_id'])
                ->sole();

            $this->assertEquals(
                150,
                $financial->service_amount
            );

            $this->assertEquals(
                10,
                $financial->materials_cost
            );

            $this->assertEquals(
                10,
                $financial->materials_amount
            );

            $this->assertEquals(
                160,
                $financial->revenue_amount
            );

            $this->assertEquals(
                150,
                $financial->gross_margin
            );

            $this->assertEquals(
                160,
                $act->total_amount
            );

            $detail = DB::table(
                $this->clinicTable('act_material_financials')
            )
                ->where(
                    'act_service_financial_id',
                    $financial->id
                )
                ->sole();

            $this->assertSame(
                (int) $movement->id,
                (int) $detail->movement_id
            );

            $this->assertSame(
                $storeId,
                (int) $detail->store_id
            );

            $this->assertEquals(
                10,
                $detail->cost_amount
            );

            $success = true;

        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            $runner->close($success);
        }
    }
}