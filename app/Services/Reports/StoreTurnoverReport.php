<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class StoreTurnoverReport
{
    public function __construct(
        private readonly StoreAccessService $storeAccess
    ) {
    }

    public function generate(
        User $user,
        int $storeId,
        array $filters
    ): array {
        // Проверяем доступ к складу и получаем tenant-схему.
        $schema = $this->storeAccess->authorizeStore(
            $user,
            $storeId
        );

        $result = DB::selectOne(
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
                $schema,
                $storeId,

                $filters['date_from'],
                $filters['date_to'],

                $filters['category_id'] ?? null,

                $filters['search'] ?? null,

                isset($filters['is_instrument'])
                    ? (int) $filters['is_instrument']
                    : null,

                (int) ($filters['hide_inactive'] ?? true),

                (int) ($filters['page'] ?? 1),

                (int) ($filters['per_page'] ?? 25),
            ]
        );

        return json_decode(
            $result->report,
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    }

    public function details(
        User $user,
        int $storeId,
        int $materialId,
        array $filters
    ): array {
        // Детализация — самостоятельный запрос.
        // Доступ к складу проверяем повторно.
        $schema = $this->storeAccess->authorizeStore(
            $user,
            $storeId
        );

        $result = DB::selectOne(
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
                $schema,
                $storeId,
                $materialId,

                $filters['date_from'],
                $filters['date_to'],

                (int) ($filters['page'] ?? 1),

                (int) ($filters['per_page'] ?? 25),
            ]
        );

        return json_decode(
            $result->report,
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    }
}