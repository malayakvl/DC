<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use Tests\Support\StoreReportTestCase;

class StoreInstrumentResourceIntegrationTest extends StoreReportTestCase
{
    private function report(
        int $storeId,
        ?string $date = null
    ): array {
        $result = DB::selectOne(
            "
            SELECT core.get_store_instrument_resources_report(
                ?::text,
                ?::bigint,
                ?::date,
                NULL::bigint,
                NULL::text,
                NULL::text,
                false,
                1,
                100
            ) AS report
            ",
            [
                'clinic_' . $this->clinicId,
                $storeId,
                $date,
            ]
        );

        return json_decode(
            $result->report,
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    }

    private function details(
        int $storeId,
        int $materialId,
        ?string $date = null
    ): array {
        $result = DB::selectOne(
            "
            SELECT core.get_store_instrument_resource_details_report(
                ?::text,
                ?::bigint,
                ?::bigint,
                ?::date,
                1,
                100
            ) AS report
            ",
            [
                'clinic_' . $this->clinicId,
                $storeId,
                $materialId,
                $date,
            ]
        );

        return json_decode(
            $result->report,
            true,
            512,
            JSON_THROW_ON_ERROR
        );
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

    private function createInstrumentPayload(
        ?int $storeId = null
    ): array {
        $payload = $this->createInvoicePayload();

        if ($storeId !== null) {
            $payload['store_id'] = $storeId;
        }

        $materialId = $payload['rows'][0]['product_id'];

        DB::table($this->clinicTable('materials'))
            ->where('id', $materialId)
            ->update([
                'is_instrument' => true,
                'expected_uses' => 20,
                'weight' => 3,
            ]);

        $payload['rows'][0] = array_replace(
            $payload['rows'][0],
            [
                'quantity' => 1,
                'fact_qty' => 3,
                'pack_qty' => 3,
                'price' => 100,
            ]
        );

        return $payload;
    }

    private function postInstrumentInvoice(
        ?int $storeId = null
    ): array {
        $payload = $this->createInstrumentPayload($storeId);

        $payload['status'] = 'posted';

        $invoice = $this->saveInvoice($payload);

        $this->assertSame('posted', $invoice->status);

        return $payload;
    }

    private function assertEmptyReport(array $report): void
    {
        $this->assertSame([], $report['data']);

        $fields = [
            'materials_count', 'batches_count', 'active_batches_count',
            'new_batches_count', 'working_batches_count', 'low_resource_batches_count',
            'fully_depreciated_batches_count', 'depleted_batches_count', 'unknown_batches_count',
            'qty_left', 'fact_qty_left', 'uses_total', 'uses_consumed',
            'uses_written_off', 'uses_left', 'cost_total', 'consumed_cost',
            'written_off_cost', 'cost_left',
        ];
        $this->assertCount(count($fields), $report['summary']);

        foreach ($fields as $field) {
            $this->assertArrayHasKey($field, $report['summary']);
            $value = $report['summary'][$field];
            $this->assertNotNull($value, $field);

            $this->assertDecimal('0', $value);
        }

        $this->assertSame(
            0,
            $report['pagination']['total']
        );

        $this->assertSame(
            1,
            $report['pagination']['last_page']
        );
    }

    private function assertResourceInvariants(
        array $row
    ): void {
        // Общий ресурс = использованный + списанный + остаток.

        $resource = bcadd(
            bcadd(
                (string) $row['uses_consumed'],
                (string) $row['uses_written_off'],
                4
            ),
            (string) $row['uses_left'],
            4
        );

        $this->assertDecimal(
            (string) $row['uses_total'],
            $resource
        );

        // Стоимость = использование + потери + остаток.

        $cost = bcadd(
            bcadd(
                (string) $row['consumed_cost'],
                (string) $row['written_off_cost'],
                2
            ),
            (string) $row['cost_left'],
            2
        );

        $this->assertDecimal(
            (string) $row['cost_total'],
            $cost,
            2
        );

        // Все партии распределены по статусам.

        $this->assertEquals(
            $row['batches_count'],
            $row['new_batches_count']
            + $row['working_batches_count']
            + $row['low_resource_batches_count']
            + $row['fully_depreciated_batches_count']
            + $row['depleted_batches_count']
            + $row['unknown_batches_count']
        );

        // Активные партии.

        $this->assertEquals(
            $row['active_batches_count'],
            $row['new_batches_count']
            + $row['working_batches_count']
            + $row['low_resource_batches_count']
        );
    }

    public function test_empty_store_returns_zero_summary(): void
    {
        $this->createReportContext();

        $payload = $this->createInstrumentPayload();

        $report = $this->report(
            (int) $payload['store_id']
        );

        $this->assertEmptyReport($report);
    }

    public function test_draft_invoice_does_not_affect_resource(): void
    {
        $this->createReportContext();

        $payload = $this->createInstrumentPayload();

        $payload['status'] = 'draft';

        $invoice = $this->saveInvoice($payload);

        $this->assertSame('draft', $invoice->status);

        $report = $this->report(
            (int) $payload['store_id']
        );

        $this->assertEmptyReport($report);
    }

    public function test_consumables_are_excluded_from_resource_report(): void
    {
        $this->createReportContext();

        $payload = $this->createPostedInvoice();

        $report = $this->report(
            (int) $payload['store_id']
        );

        $this->assertEmptyReport($report);
    }

    public function test_posted_invoice_creates_instrument_resource(): void
    {
        $this->createReportContext();

        $payload = $this->postInstrumentInvoice();

        $storeId = (int) $payload['store_id'];

        $materialId = (int) $payload['rows'][0]['product_id'];

        $report = $this->report($storeId);

        $this->assertCount(1, $report['data']);

        $row = $report['data'][0];

        $summary = $report['summary'];

        $this->assertEquals($storeId, $row['store_id']);

        $this->assertEquals($materialId, $row['material_id']);

        $this->assertEquals(1, $summary['materials_count']);

        $this->assertEquals(3, $summary['batches_count']);

        $this->assertEquals(3, $summary['active_batches_count']);

        $this->assertEquals(3, $summary['new_batches_count']);

        foreach ([
                     'working_batches_count',
                     'low_resource_batches_count',
                     'fully_depreciated_batches_count',
                     'depleted_batches_count',
                     'unknown_batches_count',
                 ] as $field) {
            $this->assertEquals(0, $summary[$field]);
        }

        $this->assertDecimal('1', $summary['qty_left']);
        $this->assertDecimal('3', $summary['fact_qty_left']);
        $this->assertDecimal('3', $row['fact_qty']);
        $this->assertDecimal('3', $row['fact_qty_left']);

        $this->assertDecimal('60', $summary['uses_total']);

        $this->assertDecimal('60', $summary['uses_left']);

        $this->assertDecimal('0', $summary['uses_consumed']);

        $this->assertDecimal('0', $summary['uses_written_off']);

        $this->assertDecimal('100', $summary['cost_total'], 2);

        $this->assertDecimal('100', $summary['cost_left'], 2);

        $this->assertDecimal('0', $summary['consumed_cost'], 2);

        $this->assertDecimal('0', $summary['written_off_cost'], 2);

        $this->assertDecimal(
            '100',
            $row['resource_left_percent'],
            2
        );

        $this->assertDecimal(
            '100',
            $row['active_resource_left_percent'],
            2
        );

        $this->assertDecimal(
            '100',
            $row['min_active_resource_percent'],
            2
        );

        $this->assertResourceInvariants($row);

        $this->assertResourceInvariants($summary);
    }

    public function test_details_match_aggregated_resource_report(): void
    {
        $this->createReportContext();

        $payload = $this->postInstrumentInvoice();

        $storeId = (int) $payload['store_id'];

        $materialId = (int) $payload['rows'][0]['product_id'];

        $report = $this->report($storeId);

        $details = $this->details(
            $storeId,
            $materialId
        );


        $this->assertCount(1, $report['data']);

        $this->assertCount(3, $details['data']);

        $this->assertEquals(
            3,
            $details['pagination']['total']
        );

        $this->assertEquals(
            3,
            $details['summary']['batches_count']
        );

        $this->assertCount(
            3,
            array_unique(
                array_column($details['data'], 'batch_id')
            )
        );

        $expectedQuantities = [
            '0.3334',
            '0.3333',
            '0.3333',
        ];

        $expectedCosts = [
            '33.34',
            '33.33',
            '33.33',
        ];

        foreach ($details['data'] as $index => $batch) {
            $this->assertEquals(
                $materialId,
                $batch['material_id']
            );

            $this->assertEquals(
                $storeId,
                $batch['store_id']
            );

            $this->assertSame(
                'new',
                $batch['resource_status']
            );

            $this->assertTrue($batch['is_active']);
            $this->assertDecimal('1', $batch['fact_qty']);
            $this->assertDecimal('1', $batch['fact_qty_left']);

            $this->assertDecimal(
                $expectedQuantities[$index],
                $batch['qty']
            );

            $this->assertDecimal(
                $expectedQuantities[$index],
                $batch['qty_left']
            );

            $this->assertDecimal(
                '20',
                $batch['uses_total']
            );

            $this->assertDecimal(
                '20',
                $batch['uses_left']
            );

            $this->assertDecimal(
                '0',
                $batch['uses_consumed']
            );

            $this->assertDecimal(
                '0',
                $batch['uses_written_off']
            );

            $this->assertDecimal(
                '100',
                $batch['resource_left_percent'],
                2
            );

            $this->assertDecimal(
                $expectedCosts[$index],
                $batch['cost_total'],
                2
            );

            $this->assertDecimal(
                $expectedCosts[$index],
                $batch['cost_left'],
                2
            );

            $this->assertDecimal(
                '0',
                $batch['consumed_cost'],
                2
            );

            $this->assertDecimal(
                '0',
                $batch['written_off_cost'],
                2
            );
        }

        foreach ($details['summary'] as $field => $value) {
            $this->assertArrayHasKey(
                $field,
                $report['data'][0]
            );

            $this->assertDecimal(
                (string) $report['data'][0][$field],
                $value
            );
        }

        $this->assertResourceInvariants(
            $details['summary']
        );
    }

    public function test_instrument_resource_status_classification(): void
    {
        $cases = [
            // fact_qty_left, uses_total, uses_left, expected

            ['1', '50', '50', 'new'],
            ['1', '50', '49', 'working'],
            ['1', '50', '25', 'working'],

            // Граница критического ресурса — 20%.
            ['1', '50', '11', 'working'],
            ['1', '50', '10', 'low_resource'],
            ['1', '50', '9', 'low_resource'],
            ['1', '50', '1', 'low_resource'],

            // Физическое количество независимо от упаковочного.
            ['1', '20', '20', 'new'],
            ['1', '20', '10', 'working'],
            ['1', '20', '4', 'low_resource'],

            // Нормативный ресурс исчерпан, инструмент физически присутствует.
            ['1', '50', '0', 'fully_depreciated'],

            // Полное выбытие.
            ['0', '50', '0', 'depleted'],

            // Некорректные состояния.
            ['1', '50', '-1', 'unknown'],
            ['1', '50', '51', 'unknown'],
            ['-1', '50', '25', 'unknown'],
            ['0', '50', '25', 'unknown'],
            ['1', '0', '0', 'unknown'],
            ['1', '-50', '0', 'unknown'],

            // Отсутствующие значения.
            [null, '50', '25', 'unknown'],
            ['1', null, '25', 'unknown'],
            ['1', '50', null, 'unknown'],
        ];

        foreach ($cases as [
                 $factQtyLeft,
                 $usesTotal,
                 $usesLeft,
                 $expected,
        ]) {
            $result = DB::selectOne(
                "
            SELECT core.get_instrument_resource_status(
                ?::numeric,
                ?::numeric,
                ?::numeric
            ) AS resource_status
            ",
                [
                    $factQtyLeft,
                    $usesTotal,
                    $usesLeft,
                ]
            );

            $this->assertSame(
                $expected,
                $result->resource_status,
                sprintf(
                    'fact_qty_left=%s, uses_total=%s, uses_left=%s',
                    var_export($factQtyLeft, true),
                    var_export($usesTotal, true),
                    var_export($usesLeft, true)
                )
            );
        }
    }
}
