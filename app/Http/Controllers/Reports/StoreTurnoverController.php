<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\StoreTurnoverRequest;
use App\Http\Requests\Reports\StoreTurnoverDetailsRequest;
use App\Services\Reports\StoreAccessService;
use App\Services\Reports\StoreTurnoverReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class StoreTurnoverController extends Controller
{
    public function __construct(
        private readonly StoreAccessService $storeAccess,
        private readonly StoreTurnoverReport $turnoverReport
    ) {
    }

    public function index(
        StoreTurnoverRequest $request
    ): Response {
        $user = $request->user();
        $filters = $request->validated();

        // Только доступные пользователю склады.
        $stores = $this->storeAccess->availableStores($user);

        $filialId = (int) $request->session()->get('filial_id');

        // Приоритет: выбранный склад, склад филиала,
        // затем первый доступный склад.
        $storeId = isset($filters['store_id'])
            ? (int) $filters['store_id']
            : (
                $stores->firstWhere('filial_id', $filialId)?->id
                ?? $stores->first()?->id
            );

        $report = [
            'data' => [],

            'summary' => [
                'materials_count' => 0,
                'instruments_count' => 0,
                'consumables_count' => 0,

                'materials_with_movements_count' => 0,
                'materials_without_movements_count' => 0,

                'opening_balance_count' => 0,
                'closing_balance_count' => 0,

                'opening_cost' => 0,
                'income_cost' => 0,
                'outcome_cost' => 0,
                'closing_cost' => 0,
            ],

            'period' => [
                'date_from' => $filters['date_from'],
                'date_to' => $filters['date_to'],
            ],

            'pagination' => [
                'current_page' => (int) $filters['page'],
                'per_page' => (int) $filters['per_page'],
                'total' => 0,
                'last_page' => 1,
            ],
        ];

        $categories = [];

        if ($storeId !== null) {
            $storeId = (int) $storeId;

            // Сервис самостоятельно проверяет доступ.
            $report = $this->turnoverReport->generate(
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

        return Inertia::render('Report/Store/Turnover', [
            'stores' => $stores,
            'categories' => $categories,
            'report' => $report,

            'filters' => [
                'store_id' => $storeId,

                'date_from' => $filters['date_from'],
                'date_to' => $filters['date_to'],

                'category_id' => isset($filters['category_id'])
                    ? (int) $filters['category_id']
                    : null,

                'search' => $filters['search'] ?? '',

                'is_instrument' => isset($filters['is_instrument'])
                    ? (bool) $filters['is_instrument']
                    : null,

                'hide_inactive' => (bool) $filters['hide_inactive'],

                'page' => (int) $filters['page'],

                'per_page' => (int) $filters['per_page'],
            ],
        ]);
    }

    public function details(
        StoreTurnoverDetailsRequest $request
    ): JsonResponse {
        $user = $request->user();
        $filters = $request->validated();

        // Сервис повторно проверяет доступ к складу.
        // Контекст основного отчёта не считается
        // подтверждением прав доступа.
        $report = $this->turnoverReport->details(
            $user,
            (int) $filters['store_id'],
            (int) $filters['material_id'],
            $filters
        );

        return response()->json($report);
    }
}