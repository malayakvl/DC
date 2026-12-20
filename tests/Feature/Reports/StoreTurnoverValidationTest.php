<?php

namespace Tests\Feature\Reports;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\StoreReportTestCase;

class StoreTurnoverValidationTest extends StoreReportTestCase
{
    private const DATE_FROM = '2026-01-15';
    private const DATE_TO = '2026-01-16';

    private const TURNOVER = 'turnover';
    private const REPORT = 'report';
    private const DETAILS = 'details';
    private const DETAILS_REPORT = 'details_report';

    protected function setUp(): void
    {
        parent::setUp();

        $this->createReportContext();
    }

    private function callFunction(
        string $function,
        array $overrides = []
    ): array {
        $params = array_replace(
            [
                'schema' => 'clinic_1',
                'store_id' => 1,
                'material_id' => 1,
                'date_from' => self::DATE_FROM,
                'date_to' => self::DATE_TO,
                'category_id' => null,
                'search' => null,
                'is_instrument' => null,
                'hide_inactive' => 1,
                'page' => 1,
                'per_page' => 25,
            ],
            $overrides
        );

        return match ($function) {
            self::TURNOVER => DB::select(
                '
                    SELECT *
                    FROM core.get_store_turnover(
                        CAST(? AS text),
                        CAST(? AS bigint),
                        CAST(? AS date),
                        CAST(? AS date)
                    )
                ',
                [
                    $params['schema'],
                    $params['store_id'],
                    $params['date_from'],
                    $params['date_to'],
                ]
            ),

            self::REPORT => DB::select(
                '
                    SELECT core.get_store_turnover_report(
                        CAST(? AS text),
                        CAST(? AS bigint),
                        CAST(? AS date),
                        CAST(? AS date),
                        CAST(? AS bigint),
                        CAST(? AS text),
                        CAST(? AS boolean),
                        CAST(? AS boolean),
                        CAST(? AS integer),
                        CAST(? AS integer)
                    ) AS report
                ',
                [
                    $params['schema'],
                    $params['store_id'],
                    $params['date_from'],
                    $params['date_to'],
                    $params['category_id'],
                    $params['search'],
                    $params['is_instrument'],
                    $params['hide_inactive'],
                    $params['page'],
                    $params['per_page'],
                ]
            ),

            self::DETAILS => DB::select(
                '
                    SELECT *
                    FROM core.get_store_turnover_details(
                        CAST(? AS text),
                        CAST(? AS bigint),
                        CAST(? AS bigint),
                        CAST(? AS date),
                        CAST(? AS date)
                    )
                ',
                [
                    $params['schema'],
                    $params['store_id'],
                    $params['material_id'],
                    $params['date_from'],
                    $params['date_to'],
                ]
            ),

            self::DETAILS_REPORT => DB::select(
                '
                    SELECT core.get_store_turnover_details_report(
                        CAST(? AS text),
                        CAST(? AS bigint),
                        CAST(? AS bigint),
                        CAST(? AS date),
                        CAST(? AS date),
                        CAST(? AS integer),
                        CAST(? AS integer)
                    ) AS report
                ',
                [
                    $params['schema'],
                    $params['store_id'],
                    $params['material_id'],
                    $params['date_from'],
                    $params['date_to'],
                    $params['page'],
                    $params['per_page'],
                ]
            ),

            default => throw new \InvalidArgumentException(
                'Unknown test function: ' . $function
            ),
        };
    }

    private function assertFunctionRejected(
        string $function,
        array $params,
        string $expectedMessage
    ): void {
        $connection = DB::connection();

        $initialLevel = $connection->transactionLevel();

        // PostgreSQL aborts the current transaction
        // after an SQL exception.
        // A nested transaction creates a savepoint.
        $connection->beginTransaction();

        $exception = null;

        try {
            $this->callFunction(
                $function,
                $params
            );
        } catch (QueryException $e) {
            $exception = $e;
        } finally {
            $connection->rollBack($initialLevel);
        }

        $this->assertInstanceOf(
            QueryException::class,
            $exception,
            'SQL function accepted invalid parameters.'
        );

        $this->assertSame(
            'P0001',
            $exception->errorInfo[0] ?? null
        );

        $this->assertStringContainsString(
            $expectedMessage,
            $exception->getMessage()
        );

        $this->assertSame(
            $initialLevel,
            $connection->transactionLevel()
        );

        // Confirm that the outer transaction remains usable.
        $result = DB::selectOne(
            'SELECT 1 AS transaction_is_alive'
        );

        $this->assertEquals(
            1,
            $result->transaction_is_alive
        );
    }

    private function decodeReport(
        array $result
    ): array {
        $this->assertCount(1, $result);

        return json_decode(
            $result[0]->report,
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    }

    // --------------------------------------------------
    // Common validation for all four functions
    // --------------------------------------------------

    public static function commonInvalidParameters(): iterable
    {
        $functions = [
            self::TURNOVER,
            self::REPORT,
            self::DETAILS,
            self::DETAILS_REPORT,
        ];

        $cases = [
            'null schema' => [
                ['schema' => null],
                'Invalid clinic schema',
            ],

            'empty schema' => [
                ['schema' => ''],
                'Invalid clinic schema',
            ],

            'public schema' => [
                ['schema' => 'public'],
                'Invalid clinic schema',
            ],

            'core schema' => [
                ['schema' => 'core'],
                'Invalid clinic schema',
            ],

            'zero clinic schema' => [
                ['schema' => 'clinic_0'],
                'Invalid clinic schema',
            ],

            'negative clinic schema' => [
                ['schema' => 'clinic_-1'],
                'Invalid clinic schema',
            ],

            'leading zero clinic schema' => [
                ['schema' => 'clinic_01'],
                'Invalid clinic schema',
            ],

            'uppercase schema' => [
                ['schema' => 'CLINIC_1'],
                'Invalid clinic schema',
            ],

            'schema with whitespace' => [
                ['schema' => ' clinic_1 '],
                'Invalid clinic schema',
            ],

            'schema injection' => [
                ['schema' => 'clinic_1; SELECT 1; --'],
                'Invalid clinic schema',
            ],

            'schema with quote' => [
                ['schema' => 'clinic_1"'],
                'Invalid clinic schema',
            ],

            'nonexistent clinic schema' => [
                ['schema' => 'clinic_999999999999999999'],
                'Clinic schema does not exist',
            ],

            'null store ID' => [
                ['store_id' => null],
                'Invalid store ID',
            ],

            'zero store ID' => [
                ['store_id' => 0],
                'Invalid store ID',
            ],

            'negative store ID' => [
                ['store_id' => -1],
                'Invalid store ID',
            ],

            'null date from' => [
                ['date_from' => null],
                'Invalid report period',
            ],

            'null date to' => [
                ['date_to' => null],
                'Invalid report period',
            ],

            'reversed period' => [
                [
                    'date_from' => '2026-01-17',
                    'date_to' => '2026-01-15',
                ],
                'Invalid report period',
            ],

            'negative infinity date from' => [
                ['date_from' => '-infinity'],
                'Invalid report period',
            ],

            'positive infinity date from' => [
                ['date_from' => 'infinity'],
                'Invalid report period',
            ],

            'positive infinity date to' => [
                ['date_to' => 'infinity'],
                'Invalid report period',
            ],

            'negative infinity date to' => [
                ['date_to' => '-infinity'],
                'Invalid report period',
            ],
        ];

        foreach ($functions as $function) {
            foreach ($cases as $name => [
                     $params,
                     $message,
            ]) {
                yield $function . ': ' . $name => [
                    $function,
                    $params,
                    $message,
                ];
            }
        }
    }

    #[DataProvider('commonInvalidParameters')]
    public function test_common_invalid_parameters_are_rejected(
        string $function,
        array $params,
        string $expectedMessage
    ): void {
        $this->assertFunctionRejected(
            $function,
            $params,
            $expectedMessage
        );
    }

    // --------------------------------------------------
    // Material ID validation
    // --------------------------------------------------

    public static function invalidMaterialIds(): iterable
    {
        foreach ([
                     self::DETAILS,
                     self::DETAILS_REPORT,
                 ] as $function) {
            foreach ([
                         'null' => null,
                         'zero' => 0,
                         'negative' => -1,
                     ] as $name => $value) {
                yield $function . ': material ID ' . $name => [
                    $function,
                    $value,
                ];
            }
        }
    }

    #[DataProvider('invalidMaterialIds')]
    public function test_invalid_material_id_is_rejected(
        string $function,
        ?int $materialId
    ): void {
        $this->assertFunctionRejected(
            $function,
            ['material_id' => $materialId],
            'Invalid material ID'
        );
    }

    // --------------------------------------------------
    // Category ID validation
    // --------------------------------------------------

    public static function invalidCategoryIds(): iterable
    {
        yield 'zero category ID' => [0];

        yield 'negative category ID' => [-1];
    }

    #[DataProvider('invalidCategoryIds')]
    public function test_invalid_category_id_is_rejected(
        int $categoryId
    ): void {
        $this->assertFunctionRejected(
            self::REPORT,
            ['category_id' => $categoryId],
            'Invalid category ID'
        );
    }

    // --------------------------------------------------
    // Pagination validation
    // --------------------------------------------------

    public static function invalidPagination(): iterable
    {
        $cases = [
            'null page' => [
                'page' => null,
            ],

            'zero page' => [
                'page' => 0,
            ],

            'negative page' => [
                'page' => -1,
            ],

            'null per page' => [
                'per_page' => null,
            ],

            'zero per page' => [
                'per_page' => 0,
            ],

            'negative per page' => [
                'per_page' => -1,
            ],

            'per page above maximum' => [
                'per_page' => 101,
            ],
        ];

        foreach ([
                     self::REPORT,
                     self::DETAILS_REPORT,
                 ] as $function) {
            foreach ($cases as $name => $params) {
                yield $function . ': ' . $name => [
                    $function,
                    $params,
                ];
            }
        }
    }

    #[DataProvider('invalidPagination')]
    public function test_invalid_pagination_is_rejected(
        string $function,
        array $params
    ): void {
        $this->assertFunctionRejected(
            $function,
            $params,
            'Invalid pagination parameters'
        );
    }

    // --------------------------------------------------
    // Valid boundary values
    // --------------------------------------------------

    public static function validPagination(): iterable
    {
        foreach ([
                     self::REPORT,
                     self::DETAILS_REPORT,
                 ] as $function) {
            foreach ([
                         [1, 1],
                         [1, 100],
                         [2147483647, 100],
                     ] as [$page, $perPage]) {
                yield $function
                    . ': page ' . $page
                    . ', per page ' . $perPage => [
                    $function,
                    $page,
                    $perPage,
                ];
            }
        }
    }

    #[DataProvider('validPagination')]
    public function test_valid_pagination_boundaries(
        string $function,
        int $page,
        int $perPage
    ): void {
        $report = $this->decodeReport(
            $this->callFunction(
                $function,
                [
                    'store_id' => PHP_INT_MAX,
                    'page' => $page,
                    'per_page' => $perPage,
                ]
            )
        );

        $this->assertSame([], $report['data']);

        $this->assertEquals(
            $page,
            $report['pagination']['current_page']
        );

        $this->assertEquals(
            $perPage,
            $report['pagination']['per_page']
        );

        $this->assertEquals(
            0,
            $report['pagination']['total']
        );

        $this->assertEquals(
            1,
            $report['pagination']['last_page']
        );
    }

    public static function allFunctions(): iterable
    {
        yield 'turnover' => [self::TURNOVER];

        yield 'report' => [self::REPORT];

        yield 'details' => [self::DETAILS];

        yield 'details report' => [self::DETAILS_REPORT];
    }

    #[DataProvider('allFunctions')]
    public function test_single_day_period_is_valid(
        string $function
    ): void {
        $result = $this->callFunction(
            $function,
            [
                'store_id' => PHP_INT_MAX,
                'date_from' => self::DATE_FROM,
                'date_to' => self::DATE_FROM,
            ]
        );

        if (in_array(
            $function,
            [self::REPORT, self::DETAILS_REPORT],
            true
        )) {
            $report = $this->decodeReport($result);

            $this->assertSame([], $report['data']);

            $this->assertSame(
                self::DATE_FROM,
                $report['period']['date_from']
            );

            $this->assertSame(
                self::DATE_FROM,
                $report['period']['date_to']
            );
        } else {
            $this->assertSame([], $result);
        }
    }

    #[DataProvider('allFunctions')]
    public function test_unknown_positive_store_returns_empty_result(
        string $function
    ): void {
        $result = $this->callFunction(
            $function,
            [
                'store_id' => PHP_INT_MAX,
            ]
        );

        if (in_array(
            $function,
            [self::REPORT, self::DETAILS_REPORT],
            true
        )) {
            $report = $this->decodeReport($result);

            $this->assertSame([], $report['data']);

            $this->assertEquals(
                0,
                $report['pagination']['total']
            );
        } else {
            $this->assertSame([], $result);
        }
    }

    // --------------------------------------------------
    // Optional filters
    // --------------------------------------------------

    public function test_null_category_filter_is_valid(): void
    {
        $payload = $this->createPostedInvoice();

        $storeId = (int) $payload['store_id'];

        DB::table('clinic_1.store_movements')
            ->where('store_id', $storeId)
            ->update([
                'created_at' => self::DATE_FROM . ' 12:00:00',
            ]);

        $report = $this->decodeReport(
            $this->callFunction(
                self::REPORT,
                [
                    'store_id' => $storeId,
                    'category_id' => null,
                ]
            )
        );

        $this->assertCount(1, $report['data']);

        $this->assertEquals(
            200,
            $report['summary']['closing_cost']
        );
    }

    public function test_unknown_positive_category_returns_empty_report(): void
    {
        $report = $this->decodeReport(
            $this->callFunction(
                self::REPORT,
                [
                    'category_id' => PHP_INT_MAX,
                ]
            )
        );

        $this->assertSame([], $report['data']);

        $this->assertEquals(
            0,
            $report['summary']['materials_count']
        );
    }

    public function test_null_hide_inactive_uses_default_behavior(): void
    {
        $payload = $this->createPostedInvoice();

        $storeId = (int) $payload['store_id'];

        DB::table('clinic_1.store_movements')
            ->where('store_id', $storeId)
            ->update([
                'created_at' => self::DATE_FROM . ' 12:00:00',
            ]);

        $income = DB::table('clinic_1.store_movements')
            ->where('store_id', $storeId)
            ->where('direction', 1)
            ->first();

        $this->assertNotNull($income);

        $outcome = (array) $income;

        unset($outcome['id']);

        $outcome['direction'] = -1;
        $outcome['document_type'] = 'act';
        $outcome['created_at'] = self::DATE_TO . ' 12:00:00';
        $outcome['updated_at'] = self::DATE_TO . ' 12:00:00';

        DB::table('clinic_1.store_movements')
            ->insert($outcome);

        $params = [
            'store_id' => $storeId,
            'date_from' => '2026-01-17',
            'date_to' => '2026-01-17',
        ];

        $default = $this->decodeReport(
            $this->callFunction(
                self::REPORT,
                array_replace(
                    $params,
                    ['hide_inactive' => 1]
                )
            )
        );

        $null = $this->decodeReport(
            $this->callFunction(
                self::REPORT,
                array_replace(
                    $params,
                    ['hide_inactive' => null]
                )
            )
        );

        $visible = $this->decodeReport(
            $this->callFunction(
                self::REPORT,
                array_replace(
                    $params,
                    ['hide_inactive' => 0]
                )
            )
        );

        $this->assertSame([], $default['data']);

        $this->assertSame($default, $null);

        $this->assertCount(1, $visible['data']);

        $this->assertEquals(
            0,
            $visible['data'][0]['closing_cost']
        );
    }

    // --------------------------------------------------
    // Search safety
    // --------------------------------------------------

    public static function unsafeSearchStrings(): iterable
    {
        yield 'SQL boolean expression' => [
            "' OR 1=1 --",
        ];

        yield 'SQL statement separator' => [
            "'; SELECT 1; --",
        ];

        yield 'SQL wildcard expression' => [
            '%nonexistent_turnover_material_xyz%',
        ];

        yield 'SQL comment expression' => [
            '/* nonexistent_turnover_material_xyz */',
        ];
    }

    #[DataProvider('unsafeSearchStrings')]
    public function test_search_is_treated_as_literal_text(
        string $search
    ): void {
        $payload = $this->createPostedInvoice();

        $storeId = (int) $payload['store_id'];

        DB::table('clinic_1.store_movements')
            ->where('store_id', $storeId)
            ->update([
                'created_at' => self::DATE_FROM . ' 12:00:00',
            ]);

        $before = $this->decodeReport(
            $this->callFunction(
                self::REPORT,
                ['store_id' => $storeId]
            )
        );

        $this->assertCount(1, $before['data']);

        $snapshot = $this->stockSnapshot();

        $filtered = $this->decodeReport(
            $this->callFunction(
                self::REPORT,
                [
                    'store_id' => $storeId,
                    'search' => $search,
                ]
            )
        );

        $this->assertSame([], $filtered['data']);

        $this->assertEquals(
            0,
            $filtered['summary']['materials_count']
        );

        $after = $this->decodeReport(
            $this->callFunction(
                self::REPORT,
                ['store_id' => $storeId]
            )
        );

        $this->assertSame($before, $after);

        $this->assertSame(
            $snapshot,
            $this->stockSnapshot()
        );
    }

    // --------------------------------------------------
    // Connection and transaction integrity
    // --------------------------------------------------

    public function test_rejected_schema_does_not_change_search_path(): void
    {
        $before = DB::selectOne(
            "SELECT current_setting('search_path') AS path"
        )->path;

        $this->assertFunctionRejected(
            self::REPORT,
            [
                'schema' => 'clinic_1; SELECT 1; --',
            ],
            'Invalid clinic schema'
        );

        $after = DB::selectOne(
            "SELECT current_setting('search_path') AS path"
        )->path;

        $this->assertSame($before, $after);
    }

    public function test_valid_report_can_be_generated_after_rejection(): void
    {
        $payload = $this->createPostedInvoice();

        $storeId = (int) $payload['store_id'];

        DB::table('clinic_1.store_movements')
            ->where('store_id', $storeId)
            ->update([
                'created_at' => self::DATE_FROM . ' 12:00:00',
            ]);

        $before = $this->decodeReport(
            $this->callFunction(
                self::REPORT,
                ['store_id' => $storeId]
            )
        );

        $this->assertFunctionRejected(
            self::REPORT,
            [
                'store_id' => $storeId,
                'page' => 0,
            ],
            'Invalid pagination parameters'
        );

        $this->assertFunctionRejected(
            self::DETAILS,
            [
                'store_id' => $storeId,
                'material_id' => -1,
            ],
            'Invalid material ID'
        );

        $after = $this->decodeReport(
            $this->callFunction(
                self::REPORT,
                ['store_id' => $storeId]
            )
        );

        $this->assertSame($before, $after);

        $this->assertEquals(
            200,
            $after['summary']['closing_cost']
        );
    }
}