<?php

namespace Tests\Feature\Reports;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\StoreReportTestCase;

class StoreTurnoverCoreTest extends StoreReportTestCase
{
    private const SCHEMA = 'clinic_1';

    private const DATE = '2026-01-15';

    private function turnover(
        int $storeId,
        string $from,
        string $to
    ): array {
        return DB::select(
            '
                SELECT *
                FROM core.get_store_turnover_core(
                    CAST(? AS text),
                    CAST(? AS bigint),
                    CAST(? AS date),
                    CAST(? AS date)
                )
            ',
            [self::SCHEMA, $storeId, $from, $to]
        );
    }

    private function postInvoiceAt(
        string $timestamp,
        ?int $storeId = null
    ): array {
        $payload = $this->createPostedInvoice($storeId);

        $storeId = (int) $payload['store_id'];

        $movementId = DB::table(
            self::SCHEMA . '.store_movements'
        )
            ->where('store_id', $storeId)
            ->where('document_type', 'income')
            ->max('document_id');

        $this->assertNotNull($movementId);

        $updated = DB::table(
            self::SCHEMA . '.store_movements'
        )
            ->where('store_id', $storeId)
            ->where('document_type', 'income')
            ->where('document_id', $movementId)
            ->update([
                'created_at' => $timestamp,
            ]);

        $this->assertGreaterThan(0, $updated);

        return $payload;
    }

    private function assertMetric(
        array $rows,
        string $metric,
        float $opening,
        float $income,
        float $outcome,
        float $closing
    ): void {
        $expected = [
            'opening' => $opening,
            'income' => $income,
            'outcome' => $outcome,
            'closing' => $closing,
        ];

        foreach ($expected as $type => $value) {
            $column = "{$type}_{$metric}";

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
                "Incorrect turnover metric: {$column}"
            );
        }
    }

    private function assertInvariants(array $rows): void
    {
        foreach ($rows as $row) {
            foreach (['qty', 'fact_qty', 'uses', 'cost'] as $metric) {
                $opening = (float) $row->{"opening_{$metric}"};
                $income = (float) $row->{"income_{$metric}"};
                $outcome = (float) $row->{"outcome_{$metric}"};
                $closing = (float) $row->{"closing_{$metric}"};

                $this->assertEqualsWithDelta(
                    $opening + $income - $outcome,
                    $closing,
                    0.000001,
                    "Invalid {$metric} invariant, batch {$row->batch_id}"
                );

                $this->assertGreaterThanOrEqual(0, $opening);
                $this->assertGreaterThanOrEqual(0, $income);
                $this->assertGreaterThanOrEqual(0, $outcome);
                $this->assertGreaterThanOrEqual(0, $closing);
            }
        }
    }

    public function test_period_before_first_income_is_empty(): void
    {
        $this->createReportContext();

        $payload = $this->postInvoiceAt(
            '2026-01-15 12:00:00'
        );

        $rows = $this->turnover(
            (int) $payload['store_id'],
            '2026-01-01',
            '2026-01-14'
        );

        $this->assertSame([], $rows);
    }

    public function test_first_income_day(): void
    {
        $this->createReportContext();

        $payload = $this->postInvoiceAt(
            '2026-01-15 12:00:00'
        );

        $rows = $this->turnover(
            (int) $payload['store_id'],
            self::DATE,
            self::DATE
        );

        $this->assertCount(1, $rows);

        $this->assertMetric($rows, 'qty', 0, 2, 0, 2);
        $this->assertMetric($rows, 'fact_qty', 0, 20, 0, 20);
        $this->assertMetric($rows, 'uses', 0, 0, 0, 0);
        $this->assertMetric($rows, 'cost', 0, 200, 0, 200);

        $this->assertInvariants($rows);
    }

    public function test_period_without_movements_preserves_opening_balance(): void
    {
        $this->createReportContext();

        $payload = $this->postInvoiceAt(
            '2026-01-15 12:00:00'
        );

        $rows = $this->turnover(
            (int) $payload['store_id'],
            '2026-01-16',
            '2026-01-20'
        );

        $this->assertCount(1, $rows);

        $this->assertMetric($rows, 'qty', 2, 0, 0, 2);
        $this->assertMetric($rows, 'fact_qty', 20, 0, 0, 20);
        $this->assertMetric($rows, 'uses', 0, 0, 0, 0);
        $this->assertMetric($rows, 'cost', 200, 0, 0, 200);

        $this->assertInvariants($rows);
    }

    public function test_multiple_incomes_across_periods(): void
    {
        $this->createReportContext();

        $first = $this->postInvoiceAt(
            '2026-01-14 12:00:00'
        );

        $storeId = (int) $first['store_id'];

        $this->postInvoiceAt(
            '2026-01-15 12:00:00',
            $storeId
        );

        $this->postInvoiceAt(
            '2026-01-16 12:00:00',
            $storeId
        );

        $rows = $this->turnover(
            $storeId,
            '2026-01-15',
            '2026-01-16'
        );

        $this->assertCount(3, $rows);

        $this->assertMetric($rows, 'qty', 2, 4, 0, 6);
        $this->assertMetric($rows, 'fact_qty', 20, 40, 0, 60);
        $this->assertMetric($rows, 'uses', 0, 0, 0, 0);
        $this->assertMetric($rows, 'cost', 200, 400, 0, 600);

        $this->assertInvariants($rows);
    }

    public function test_exact_day_boundaries(): void
    {
        $this->createReportContext();

        // Последняя микросекунда предыдущих суток.
        $first = $this->postInvoiceAt(
            '2026-01-14 23:59:59.999999'
        );

        $storeId = (int) $first['store_id'];

        // Начало отчётного дня.
        $this->postInvoiceAt(
            '2026-01-15 00:00:00',
            $storeId
        );

        // Последняя микросекунда отчётного дня.
        $this->postInvoiceAt(
            '2026-01-15 23:59:59.999999',
            $storeId
        );

        // Начало следующих суток.
        $this->postInvoiceAt(
            '2026-01-16 00:00:00',
            $storeId
        );

        $rows = $this->turnover(
            $storeId,
            self::DATE,
            self::DATE
        );

        $this->assertCount(3, $rows);

        $this->assertMetric($rows, 'qty', 2, 4, 0, 6);
        $this->assertMetric($rows, 'fact_qty', 20, 40, 0, 60);
        $this->assertMetric($rows, 'uses', 0, 0, 0, 0);
        $this->assertMetric($rows, 'cost', 200, 400, 0, 600);

        $this->assertInvariants($rows);

        $nextDay = $this->turnover(
            $storeId,
            '2026-01-16',
            '2026-01-16'
        );

        $this->assertCount(4, $nextDay);

        $this->assertMetric($nextDay, 'qty', 6, 2, 0, 8);
        $this->assertMetric($nextDay, 'fact_qty', 60, 20, 0, 80);
        $this->assertMetric($nextDay, 'uses', 0, 0, 0, 0);
        $this->assertMetric($nextDay, 'cost', 600, 200, 0, 800);

        $this->assertInvariants($nextDay);
    }

    public function test_empty_warehouse_returns_no_rows(): void
    {
        $this->createReportContext();

        $payload = $this->createInvoicePayload();

        $rows = $this->turnover(
            (int) $payload['store_id'],
            '2026-01-01',
            '2026-01-31'
        );

        $this->assertSame([], $rows);
    }

    public function test_draft_invoice_does_not_affect_turnover(): void
    {
        $this->createReportContext();

        $payload = $this->createInvoicePayload();

        $payload['status'] = 'draft';

        $invoice = $this->saveInvoice($payload);

        $this->assertSame('draft', $invoice->status);

        $rows = $this->turnover(
            (int) $payload['store_id'],
            '2000-01-01',
            '2099-12-31'
        );

        $this->assertSame([], $rows);
    }

    public function test_turnover_is_isolated_by_warehouse(): void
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
            $rows = $this->turnover(
                $storeId,
                self::DATE,
                self::DATE
            );

            $this->assertCount(1, $rows);

            foreach ($rows as $row) {
                $this->assertSame(
                    $storeId,
                    (int) $row->store_id
                );
            }

            $this->assertMetric($rows, 'qty', 0, 2, 0, 2);
            $this->assertMetric($rows, 'fact_qty', 0, 20, 0, 20);
            $this->assertMetric($rows, 'uses', 0, 0, 0, 0);
            $this->assertMetric($rows, 'cost', 0, 200, 0, 200);

            $this->assertInvariants($rows);
        }
    }

    public function test_turnover_does_not_modify_stock(): void
    {
        $this->createReportContext();

        $payload = $this->postInvoiceAt(
            '2026-01-15 12:00:00'
        );

        $before = $this->stockSnapshot();

        $first = $this->turnover(
            (int) $payload['store_id'],
            self::DATE,
            self::DATE
        );

        $second = $this->turnover(
            (int) $payload['store_id'],
            self::DATE,
            self::DATE
        );

        $this->assertEquals($first, $second);

        $this->assertStockUnchanged($before);
    }

    #[DataProvider('invalidParameters')]
    public function test_invalid_parameters_are_rejected(
        ?string $schema,
        ?int $storeId,
        ?string $from,
        ?string $to,
        string $expectedError
    ): void {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage($expectedError);

        DB::select(
            '
                SELECT *
                FROM core.get_store_turnover_core(
                    CAST(? AS text),
                    CAST(? AS bigint),
                    CAST(? AS date),
                    CAST(? AS date)
                )
            ',
            [$schema, $storeId, $from, $to]
        );
    }

    public static function invalidParameters(): array
    {
        return [
            'null schema' => [
                null, 2,
                '2026-01-01', '2026-01-31',
                'Invalid clinic schema',
            ],

            'invalid schema' => [
                'public', 2,
                '2026-01-01', '2026-01-31',
                'Invalid clinic schema',
            ],

            'missing schema' => [
                'clinic_999999999', 2,
                '2026-01-01', '2026-01-31',
                'Clinic schema does not exist',
            ],

            'zero store' => [
                'clinic_1', 0,
                '2026-01-01', '2026-01-31',
                'Invalid store ID',
            ],

            'negative store' => [
                'clinic_1', -1,
                '2026-01-01', '2026-01-31',
                'Invalid store ID',
            ],

            'null store' => [
                'clinic_1', null,
                '2026-01-01', '2026-01-31',
                'Invalid store ID',
            ],

            'reversed period' => [
                'clinic_1', 2,
                '2026-01-31', '2026-01-01',
                'Invalid report period',
            ],

            'null start date' => [
                'clinic_1', 2,
                null, '2026-01-31',
                'Invalid report period',
            ],

            'null end date' => [
                'clinic_1', 2,
                '2026-01-01', null,
                'Invalid report period',
            ],

            'infinite end date' => [
                'clinic_1', 2,
                '2026-01-01', 'infinity',
                'Invalid report period',
            ],

            'infinite start date' => [
                'clinic_1', 2,
                '-infinity', '2026-01-31',
                'Invalid report period',
            ],
        ];
    }
}