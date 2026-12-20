<?php


declare(strict_types=1);

namespace App\Services\Reports;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class StoreCriticalStockReport
{
    public function __construct(
        private readonly StoreAccessService $storeAccess
    )
    {
    }

    public function generate(
        User  $user,
        int   $storeId,
        array $filters = []
    ): array
    {
        // Проверяем доступ к складу и получаем tenant-схему.
        $schema = $this->storeAccess->authorizeStore(
            $user,
            $storeId
        );

        $page = max(1, (int)($filters['page'] ?? 1));

        $perPage = max(
            1,
            min(100, (int)($filters['per_page'] ?? 25))
        );

        $offset = ($page - 1) * $perPage;

        $search = trim((string)($filters['search'] ?? ''));

        $status = $filters['status'] ?? null;

        $categoryId = $filters['category_id'] ?? null;

        $isInstrument = $filters['is_instrument'] ?? null;

        $result = DB::selectOne(
            "
            WITH report AS MATERIALIZED (
                SELECT
                    r.*,
                    m.category_id
                FROM core.get_critical_stock_report(
                    CAST(? AS text),
                    CAST(? AS bigint)
                ) AS r
                JOIN {$schema}.materials AS m
                    ON m.id = r.material_id
            ),

            filtered AS MATERIALIZED (
                SELECT *
                FROM report
                WHERE
                    (
                        CAST(? AS text) IS NULL
                        OR material_name ILIKE CAST(? AS text)
                    )
                    AND (
                        CAST(? AS text) IS NULL
                        OR status = CAST(? AS text)
                    )
                    AND (
                        CAST(? AS bigint) IS NULL
                        OR category_id = CAST(? AS bigint)
                    )
                    AND (
                        CAST(? AS boolean) IS NULL
                        OR is_instrument = CAST(? AS boolean)
                    )
            ),

            paginated AS (
                SELECT *
                FROM filtered
                ORDER BY
                    CASE status
                        WHEN 'out_of_stock' THEN 1
                        WHEN 'critical' THEN 2
                        WHEN 'reorder' THEN 3
                        WHEN 'insufficient_data' THEN 4
                        WHEN 'sufficient' THEN 5
                        ELSE 6
                    END,
                    material_name,
                    material_id
                LIMIT CAST(? AS integer)
                OFFSET CAST(? AS bigint)
            )

            SELECT jsonb_build_object(
                'data',
                COALESCE(
                    (
                        SELECT jsonb_agg(
                            to_jsonb(p)
                            ORDER BY
                                CASE p.status
                                    WHEN 'out_of_stock' THEN 1
                                    WHEN 'critical' THEN 2
                                    WHEN 'reorder' THEN 3
                                    WHEN 'insufficient_data' THEN 4
                                    WHEN 'sufficient' THEN 5
                                    ELSE 6
                                END,
                                p.material_name,
                                p.material_id
                        )
                        FROM paginated AS p
                    ),
                    '[]'::jsonb
                ),

                'total',
                (
                    SELECT COUNT(*)
                    FROM filtered
                ),

                'summary',
                (
                    SELECT jsonb_build_object(
                        'total',
                        COUNT(*),

                        'out_of_stock',
                        COUNT(*) FILTER (
                            WHERE status = 'out_of_stock'
                        ),

                        'critical',
                        COUNT(*) FILTER (
                            WHERE status = 'critical'
                        ),

                        'reorder',
                        COUNT(*) FILTER (
                            WHERE status = 'reorder'
                        ),

                        'insufficient_data',
                        COUNT(*) FILTER (
                            WHERE status = 'insufficient_data'
                        ),

                        'sufficient',
                        COUNT(*) FILTER (
                            WHERE status = 'sufficient'
                        )
                    )
                    FROM report
                )
            ) AS report
            ",
            [
                $schema,
                $storeId,

                $search === '' ? null : $search,
                $search === '' ? null : "%{$search}%",

                $status,
                $status,

                $categoryId,
                $categoryId,

                $isInstrument === null
                    ? null
                    : (int)$isInstrument,

                $isInstrument === null
                    ? null
                    : (int)$isInstrument,

                $perPage,
                $offset,
            ]
        );

        $report = json_decode(
            $result->report,
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $total = (int)$report['total'];

        return [
            'data' => $report['data'],

            'summary' => $report['summary'],

            'pagination' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => max(
                    1,
                    (int)ceil($total / $perPage)
                ),
            ],
        ];
    }
}
