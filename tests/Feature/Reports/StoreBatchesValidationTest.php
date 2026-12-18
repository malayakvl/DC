<?php

namespace Tests\Feature\Reports;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\StoreReportTestCase;

class StoreBatchesValidationTest extends StoreReportTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createReportContext();
    }

    public static function invalidParametersProvider(): array
    {
        return [
            'null schema' => [
                ['schema' => null],
                'Invalid clinic schema',
            ],

            'core schema' => [
                ['schema' => 'core'],
                'Invalid clinic schema',
            ],

            'public schema' => [
                ['schema' => 'public'],
                'Invalid clinic schema',
            ],

            'invalid schema format' => [
                ['schema' => 'clinic_0'],
                'Invalid clinic schema',
            ],

            'sql injection in schema' => [
                ['schema' => 'clinic_1; DROP SCHEMA core CASCADE;'],
                'Invalid clinic schema',
            ],

            'nonexistent clinic schema' => [
                ['schema' => 'clinic_999999999999'],
                'Clinic schema does not exist',
            ],

            'null store' => [
                ['store_id' => null],
                'Invalid store ID',
            ],

            'zero store' => [
                ['store_id' => 0],
                'Invalid store ID',
            ],

            'negative store' => [
                ['store_id' => -1],
                'Invalid store ID',
            ],

            'infinite report date' => [
                ['as_of' => 'infinity'],
                'Invalid report date',
            ],

            'negative infinite report date' => [
                ['as_of' => '-infinity'],
                'Invalid report date',
            ],

            'zero category' => [
                ['category_id' => 0],
                'Invalid category ID',
            ],

            'negative category' => [
                ['category_id' => -1],
                'Invalid category ID',
            ],

            'zero supplier' => [
                ['supplier_id' => 0],
                'Invalid supplier ID',
            ],

            'negative supplier' => [
                ['supplier_id' => -1],
                'Invalid supplier ID',
            ],

            'invalid expiry status' => [
                ['expiry_status' => 'unknown'],
                'Invalid expiry status',
            ],

            'empty expiry status' => [
                ['expiry_status' => ''],
                'Invalid expiry status',
            ],

            'null page' => [
                ['page' => null],
                'Invalid pagination parameters',
            ],

            'zero page' => [
                ['page' => 0],
                'Invalid pagination parameters',
            ],

            'negative page' => [
                ['page' => -1],
                'Invalid pagination parameters',
            ],

            'null per page' => [
                ['per_page' => null],
                'Invalid pagination parameters',
            ],

            'zero per page' => [
                ['per_page' => 0],
                'Invalid pagination parameters',
            ],

            'negative per page' => [
                ['per_page' => -1],
                'Invalid pagination parameters',
            ],

            'per page exceeds limit' => [
                ['per_page' => 101],
                'Invalid pagination parameters',
            ],
        ];
    }

    #[DataProvider('invalidParametersProvider')]
    public function test_report_rejects_invalid_parameters(
        array $overrides,
        string $expectedMessage
    ): void {
        $payload = $this->createInvoicePayload();

        $params = array_replace([
            'schema' => 'clinic_1',
            'store_id' => $payload['store_id'],
            'as_of' => null,
            'category_id' => null,
            'search' => null,
            'is_instrument' => null,
            'supplier_id' => null,
            'expiry_status' => null,
            'hide_zero' => true,
            'page' => 1,
            'per_page' => 25,
        ], $overrides);

        $this->expectException(QueryException::class);

        $this->expectExceptionMessage($expectedMessage);

        DB::selectOne(
            'SELECT core.get_store_batches_report(
                CAST(? AS text),
                CAST(? AS bigint),
                CAST(? AS date),
                CAST(? AS bigint),
                CAST(? AS text),
                CAST(? AS boolean),
                CAST(? AS bigint),
                CAST(? AS text),
                CAST(? AS boolean),
                CAST(? AS integer),
                CAST(? AS integer)
            ) AS report',
            array_values($params)
        );
    }

    public static function invalidBaseParametersProvider(): array
    {
        return [
            'null schema' => [
                null, 1, null,
                'Invalid clinic schema',
            ],

            'core schema' => [
                'core', 1, null,
                'Invalid clinic schema',
            ],

            'public schema' => [
                'public', 1, null,
                'Invalid clinic schema',
            ],

            'invalid schema format' => [
                'clinic_0', 1, null,
                'Invalid clinic schema',
            ],

            'sql injection in schema' => [
                'clinic_1; DROP SCHEMA core CASCADE;', 1, null,
                'Invalid clinic schema',
            ],

            'nonexistent schema' => [
                'clinic_999999999999', 1, null,
                'Clinic schema does not exist',
            ],

            'null store' => [
                'clinic_1', null, null,
                'Invalid store ID',
            ],

            'zero store' => [
                'clinic_1', 0, null,
                'Invalid store ID',
            ],

            'negative store' => [
                'clinic_1', -1, null,
                'Invalid store ID',
            ],

            'infinite date' => [
                'clinic_1', 1, 'infinity',
                'Invalid report date',
            ],

            'negative infinite date' => [
                'clinic_1', 1, '-infinity',
                'Invalid report date',
            ],
        ];
    }

    #[DataProvider('invalidBaseParametersProvider')]
    public function test_base_function_rejects_invalid_parameters(
        ?string $schema,
        ?int $storeId,
        ?string $asOf,
        string $expectedMessage
    ): void {
        $this->expectException(QueryException::class);

        $this->expectExceptionMessage($expectedMessage);

        DB::select(
            'SELECT * FROM core.get_store_batches(
            CAST(? AS text),
            CAST(? AS bigint),
            CAST(? AS date)
        )',
            [
                $schema,
                $storeId,
                $asOf,
            ]
        );
    }
}