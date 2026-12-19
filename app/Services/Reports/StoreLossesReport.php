<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class StoreLossesReport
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

        $isInstrument = $filters['is_instrument'] ?? null;

        $result = DB::selectOne(
            '
            SELECT core.get_store_losses_report(
                CAST(? AS text),
                CAST(? AS bigint),
                CAST(? AS date),
                CAST(? AS date),
                CAST(? AS bigint),
                CAST(? AS text),
                CAST(? AS text),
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

                $filters['loss_type'] ?? null,

                $isInstrument === null ? null : (int) $isInstrument,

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

        $isInstrument = $filters['is_instrument'] ?? null;

        $result = DB::selectOne(
            '
            SELECT core.get_store_losses_details_report(
                CAST(? AS text),
                CAST(? AS bigint),
                CAST(? AS bigint),
                CAST(? AS date),
                CAST(? AS date),
                CAST(? AS text),
                CAST(? AS boolean),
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

                $filters['loss_type'] ?? null,

                $isInstrument === null ? null : (int) $isInstrument,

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
