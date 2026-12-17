<?php

namespace Tests\Feature\Reports;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\StoreReportTestCase;

class StoreHistoricalBalanceTest extends StoreReportTestCase
{
    private const SCHEMA = 'clinic_1';

    private function historicalBalances(
        int $storeId,
        string $date
    ): array {
        return DB::select(
            '
                SELECT *
                FROM core.get_store_balances_at_date(
                    CAST(? AS text),
                    CAST(? AS bigint),
                    CAST(? AS date)
                )
            ',
            [self::SCHEMA, $storeId, $date]
        );
    }

    private function currentBalances(int $storeId): array
    {
        return DB::select(
            '
                SELECT *
                FROM core.get_store_balances(
                    CAST(? AS text),
                    CAST(? AS bigint)
                )
            ',
            [self::SCHEMA, $storeId]
        );
    }

    private function postInvoiceAt(
        string $timestamp,
        ?int $storeId = null
    ): array {
        $payload = $this->createInvoicePayload();

        if ($storeId !== null) {
            $payload['store_id'] = $storeId;
        }

        $payload['status'] = 'posted';

        $invoice = $this->saveInvoice($payload);

        $this->assertSame('posted', $invoice->status);

        $updated = DB::table(
            self::SCHEMA . '.store_movements'
        )
            ->where('store_id', $payload['store_id'])
            ->where('document_type', 'income')
            ->where('document_id', $invoice->id)
            ->update([
                'created_at' => $timestamp,
            ]);

        $this->assertGreaterThan(0, $updated);

        return $payload;
    }

    private function assertBalanceTotals(
        array $rows,
        int $materials,
        float $qty,
        float $factQty,
        float $uses,
        float $cost,
        int $batches
    ): void {
        $this->assertCount($materials, $rows);

        $expected = [
            'qty' => $qty,
            'fact_qty' => $factQty,
            'uses_left' => $uses,
            'cost_left' => $cost,
            'batches_count' => $batches,
        ];

        foreach ($expected as $column => $value) {
            $actual = array_sum(
                array_map(
                    static fn ($row) => (float) $row->{$column},
                    $rows
                )
            );

            $this->assertEqualsWithDelta(
                $value,
                $actual,
                0.000001,
                "Incorrect historical balance: {$column}"
            );
        }
    }

    private function normalizeBalances(array $rows): array
    {
        $result = [];

        foreach ($rows as $row) {
            $result[(int) $row->material_id] = [
                'store_id' => (int) $row->store_id,
                'material_id' => (int) $row->material_id,
                'material_name' => $row->material_name,
                'category_id' => $row->category_id === null
                    ? null
                    : (int) $row->category_id,
                'category_name' => $row->category_name,
                'is_instrument' => $row->is_instrument,
                'qty' => (float) $row->qty,
                'fact_qty' => (float) $row->fact_qty,
                'unit_name' => $row->unit_name,
                'weight_unit_name' => $row->weight_unit_name,
                'uses_left' => (float) $row->uses_left,
                'cost_left' => (float) $row->cost_left,
                'batches_count' => (int) $row->batches_count,
            ];
        }

        ksort($result);

        return $result;
    }

    public function test_balance_before_first_income_is_empty(): void
    {
        $this->createReportContext();

        $payload = $this->postInvoiceAt(
            '2026-01-15 12:00:00'
        );

        $rows = $this->historicalBalances(
            (int) $payload['store_id'],
            '2026-01-14'
        );

        $this->assertSame([], $rows);
    }

    public function test_balance_on_first_income_date(): void
    {
        $this->createReportContext();

        $payload = $this->postInvoiceAt(
            '2026-01-15 12:00:00'
        );

        $rows = $this->historicalBalances(
            (int) $payload['store_id'],
            '2026-01-15'
        );

        $this->assertBalanceTotals(
            $rows,
            1,
            2,
            20,
            0,
            200,
            1
        );
    }

    public function test_balances_accumulate_across_dates(): void
    {
        $this->createReportContext();

        $first = $this->postInvoiceAt(
            '2026-01-15 12:00:00'
        );

        $storeId = (int) $first['store_id'];

        $this->postInvoiceAt(
            '2026-01-16 12:00:00',
            $storeId
        );

        $this->postInvoiceAt(
            '2026-01-17 12:00:00',
            $storeId
        );

        $this->assertBalanceTotals(
            $this->historicalBalances($storeId, '2026-01-15'),
            1, 2, 20, 0, 200, 1
        );

        $this->assertBalanceTotals(
            $this->historicalBalances($storeId, '2026-01-16'),
            2, 4, 40, 0, 400, 2
        );

        $this->assertBalanceTotals(
            $this->historicalBalances($storeId, '2026-01-17'),
            3, 6, 60, 0, 600, 3
        );
    }

    public function test_date_without_movements_preserves_balance(): void
    {
        $this->createReportContext();

        $payload = $this->postInvoiceAt(
            '2026-01-15 12:00:00'
        );

        $storeId = (int) $payload['store_id'];

        $first = $this->historicalBalances(
            $storeId,
            '2026-01-15'
        );

        $later = $this->historicalBalances(
            $storeId,
            '2026-01-20'
        );

        $this->assertCount(1, $first);

        $this->assertSame(
            $this->normalizeBalances($first),
            $this->normalizeBalances($later)
        );
    }

    public function test_new_income_does_not_change_past_balance(): void
    {
        $this->createReportContext();

        $payload = $this->postInvoiceAt(
            '2026-01-15 12:00:00'
        );

        $storeId = (int) $payload['store_id'];

        $before = $this->historicalBalances(
            $storeId,
            '2026-01-15'
        );

        $this->assertBalanceTotals(
            $before,
            1, 2, 20, 0, 200, 1
        );

        $this->postInvoiceAt(
            '2026-01-16 12:00:00',
            $storeId
        );

        $after = $this->historicalBalances(
            $storeId,
            '2026-01-15'
        );

        $this->assertSame(
            $this->normalizeBalances($before),
            $this->normalizeBalances($after)
        );

        $this->assertBalanceTotals(
            $this->historicalBalances($storeId, '2026-01-16'),
            2, 4, 40, 0, 400, 2
        );
    }

    public function test_historical_and_current_balances_match(): void
    {
        $this->createReportContext();

        $payload = $this->postInvoiceAt(
            '2026-01-15 12:00:00'
        );

        $storeId = (int) $payload['store_id'];

        $this->postInvoiceAt(
            '2026-01-16 12:00:00',
            $storeId
        );

        $current = $this->currentBalances($storeId);

        $historical = $this->historicalBalances(
            $storeId,
            '2026-01-16'
        );

        $this->assertCount(2, $current);
        $this->assertCount(2, $historical);

        $this->assertSame(
            $this->normalizeBalances($current),
            $this->normalizeBalances($historical)
        );
    }

    public function test_exact_end_of_day_boundary(): void
    {
        $this->createReportContext();

        $first = $this->postInvoiceAt(
            '2026-01-15 00:00:00'
        );

        $storeId = (int) $first['store_id'];

        $this->postInvoiceAt(
            '2026-01-15 23:59:59.999999',
            $storeId
        );

        $this->postInvoiceAt(
            '2026-01-16 00:00:00',
            $storeId
        );

        $this->assertBalanceTotals(
            $this->historicalBalances($storeId, '2026-01-15'),
            2, 4, 40, 0, 400, 2
        );

        $this->assertBalanceTotals(
            $this->historicalBalances($storeId, '2026-01-16'),
            3, 6, 60, 0, 600, 3
        );
    }

    public function test_empty_warehouse_returns_no_balances(): void
    {
        $this->createReportContext();

        $payload = $this->createInvoicePayload();

        $rows = $this->historicalBalances(
            (int) $payload['store_id'],
            '2026-01-15'
        );

        $this->assertSame([], $rows);
    }

    public function test_draft_invoice_does_not_affect_history(): void
    {
        $this->createReportContext();

        $payload = $this->createInvoicePayload();

        $payload['status'] = 'draft';

        $invoice = $this->saveInvoice($payload);

        $this->assertSame('draft', $invoice->status);

        $rows = $this->historicalBalances(
            (int) $payload['store_id'],
            '2099-12-31'
        );

        $this->assertSame([], $rows);
    }

    public function test_historical_balances_are_isolated_by_warehouse(): void
    {
        $this->createReportContext();

        $first = $this->postInvoiceAt(
            '2026-01-15 10:00:00'
        );

        $second = $this->postInvoiceAt(
            '2026-01-15 11:00:00'
        );

        $firstStore = (int) $first['store_id'];
        $secondStore = (int) $second['store_id'];

        $this->assertNotSame($firstStore, $secondStore);

        foreach ([$firstStore, $secondStore] as $storeId) {
            $rows = $this->historicalBalances(
                $storeId,
                '2026-01-15'
            );

            $this->assertBalanceTotals(
                $rows,
                1, 2, 20, 0, 200, 1
            );

            foreach ($rows as $row) {
                $this->assertSame(
                    $storeId,
                    (int) $row->store_id
                );
            }
        }
    }

    public function test_historical_report_does_not_modify_stock(): void
    {
        $this->createReportContext();

        $payload = $this->postInvoiceAt(
            '2026-01-15 12:00:00'
        );

        $storeId = (int) $payload['store_id'];

        $before = $this->stockSnapshot();

        $first = $this->historicalBalances(
            $storeId,
            '2026-01-15'
        );

        $second = $this->historicalBalances(
            $storeId,
            '2026-01-15'
        );

        $this->historicalBalances(
            $storeId,
            '2026-01-14'
        );

        $this->historicalBalances(
            $storeId,
            '2026-01-20'
        );

        $this->assertCount(1, $first);

        $this->assertSame(
            $this->normalizeBalances($first),
            $this->normalizeBalances($second)
        );

        $this->assertStockUnchanged($before);
    }

    #[DataProvider('invalidParameters')]
    public function test_invalid_parameters_are_rejected(
        ?string $schema,
        ?int $storeId,
        ?string $date,
        string $expectedError
    ): void {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage($expectedError);

        DB::select(
            '
                SELECT *
                FROM core.get_store_balances_at_date(
                    CAST(? AS text),
                    CAST(? AS bigint),
                    CAST(? AS date)
                )
            ',
            [$schema, $storeId, $date]
        );
    }

    public static function invalidParameters(): array
    {
        return [
            'null schema' => [
                null,
                2,
                '2026-01-15',
                'Invalid clinic schema',
            ],

            'invalid schema' => [
                'public',
                2,
                '2026-01-15',
                'Invalid clinic schema',
            ],

            'missing schema' => [
                'clinic_999999999',
                2,
                '2026-01-15',
                'Clinic schema does not exist',
            ],

            'zero store' => [
                'clinic_1',
                0,
                '2026-01-15',
                'Invalid store ID',
            ],

            'negative store' => [
                'clinic_1',
                -1,
                '2026-01-15',
                'Invalid store ID',
            ],

            'null store' => [
                'clinic_1',
                null,
                '2026-01-15',
                'Invalid store ID',
            ],

            'null date' => [
                'clinic_1',
                2,
                null,
                'Invalid report date',
            ],

            'infinite date' => [
                'clinic_1',
                2,
                'infinity',
                'Invalid report date',
            ],

            'negative infinite date' => [
                'clinic_1',
                2,
                '-infinity',
                'Invalid report date',
            ],
        ];
    }
}