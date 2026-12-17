<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class StoreBalanceReport
{
    public function __construct(
        private readonly StoreAccessService $storeAccess
    ) {
    }

    public function generate(
        User $user,
        int $storeId,
        array $filters = []
    ): array {
        // Проверяем доступ к складу и получаем tenant-схему.
        $schema = $this->storeAccess->authorizeStore(
            $user,
            $storeId
        );

        $result = DB::selectOne(
            '
            SELECT core.get_store_balances_report(
                CAST(? AS text),
                CAST(? AS bigint),
                CAST(? AS bigint),
                CAST(? AS text),
                CAST(? AS boolean),
                CAST(? AS boolean),
                CAST(? AS integer),
                CAST(? AS integer),
                CAST(? AS date)
            ) AS report
            ',
            [
                $schema,
                $storeId,
                $filters['category_id'] ?? null,
                $filters['search'] ?? null,

                isset($filters['is_instrument'])
                    ? (int) $filters['is_instrument']
                    : null,

                (int) ($filters['hide_zero'] ?? true),

                (int) ($filters['page'] ?? 1),
                (int) ($filters['per_page'] ?? 25),

                $filters['as_of'] ?? null,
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