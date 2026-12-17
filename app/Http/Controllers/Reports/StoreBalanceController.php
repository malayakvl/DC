<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\StoreBalanceRequest;
use App\Services\Reports\StoreAccessService;
use App\Services\Reports\StoreBalanceReport;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class StoreBalanceController extends Controller
{
    public function __construct(
        private readonly StoreAccessService $storeAccess,
        private readonly StoreBalanceReport $balanceReport
    ) {
    }

    public function index(
        StoreBalanceRequest $request
    ): Response {
        $user = $request->user();
        $filters = $request->validated();

        // Только доступные пользователю склады.
        $stores = $this->storeAccess->availableStores($user);

        $filialId = (int) $request->session()->get('filial_id');

        // Приоритет — склад текущего филиала.
        // Если такого нет — первый доступный склад.
        $defaultStore = $stores->first(
            static fn ($store): bool =>
                $store->filial_id !== null
                && (int) $store->filial_id === $filialId
        ) ?? $stores->first();

        // Явно выбранный склад имеет приоритет.
        $storeId = isset($filters['store_id'])
            ? (int) $filters['store_id']
            : $defaultStore?->id;

        $report = [
            'data' => [],
            'summary' => [
                'materials_count' => 0,
                'cost_total' => 0,
                'batches_count' => 0,
                'instruments_count' => 0,
                'zero_balance_count' => 0,
            ],
            'pagination' => [
                'current_page' => 1,
                'per_page' => (int) $filters['per_page'],
                'total' => 0,
                'last_page' => 1,
            ],
        ];

        $categories = [];

        if ($storeId !== null) {
            $storeId = (int) $storeId;

            // Проверка доступа выполняется внутри сервиса.
            $report = $this->balanceReport->generate(
                $user,
                $storeId,
                $filters
            );

            $schema = $this->storeAccess->authorizeStore(
                $user,
                $storeId
            );

            $categories = DB::table(
                "{$schema}.material_categories"
            )
                ->select(['id', 'name', 'parent_id'])
                ->orderBy('name')
                ->orderBy('id')
                ->get();
        }

        return Inertia::render('Report/Store/Balance', [
            'stores' => $stores,
            'categories' => $categories,
            'report' => $report,

            'filters' => [
                'store_id' => $storeId,

                'category_id' => isset($filters['category_id'])
                    ? (int) $filters['category_id']
                    : null,

                'search' => $filters['search'] ?? '',

                'is_instrument' => isset($filters['is_instrument'])
                    ? (bool) $filters['is_instrument']
                    : null,

                'hide_zero' => (bool) $filters['hide_zero'],

                'as_of' => $filters['as_of'] ?? null,

                'page' => (int) $report['pagination']['current_page'],

                'per_page' => (int) $filters['per_page'],
            ],
        ]);
    }
}