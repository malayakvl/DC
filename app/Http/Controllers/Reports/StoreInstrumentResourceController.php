<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\StoreInstrumentResourceRequest;
use App\Http\Requests\Reports\StoreInstrumentResourceDetailsRequest;
use App\Services\Reports\StoreAccessService;
use App\Services\Reports\StoreInstrumentResourceReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class StoreInstrumentResourceController extends Controller
{
    public function __construct(
        private readonly StoreAccessService $storeAccess,
        private readonly StoreInstrumentResourceReport $resourceReport
    ) {
    }

    public function index(
        StoreInstrumentResourceRequest $request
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
                'batches_count' => 0,
                'active_batches_count' => 0,

                'new_batches_count' => 0,
                'working_batches_count' => 0,
                'low_resource_batches_count' => 0,
                'fully_depreciated_batches_count' => 0,
                'depleted_batches_count' => 0,
                'unknown_batches_count' => 0,

                'qty_left' => 0,
                'fact_qty_left' => 0,

                'uses_total' => 0,
                'uses_consumed' => 0,
                'uses_written_off' => 0,
                'uses_left' => 0,

                'cost_total' => 0,
                'consumed_cost' => 0,
                'written_off_cost' => 0,
                'cost_left' => 0,
            ],

            'report_date' => $filters['as_of']
                ?? now('Europe/Kyiv')->toDateString(),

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
            $report = $this->resourceReport->generate(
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

        return Inertia::render('Report/Store/InstrumentResource', [
            'stores' => $stores,
            'categories' => $categories,
            'report' => $report,

            'filters' => [
                'store_id' => $storeId,

                'as_of' => $filters['as_of'] ?? null,

                'category_id' => isset($filters['category_id'])
                    ? (int) $filters['category_id']
                    : null,

                'search' => $filters['search'] ?? '',

                'resource_status' => $filters['resource_status']
                    ?? null,

                'hide_zero' => (bool) $filters['hide_zero'],

                'page' => (int) $filters['page'],

                'per_page' => (int) $filters['per_page'],
            ],
        ]);
    }

    public function details(
        StoreInstrumentResourceDetailsRequest $request
    ): JsonResponse {
        $user = $request->user();
        $filters = $request->validated();

        // Сервис повторно проверяет доступ к складу.
        // Контекст основного отчёта не считается
        // подтверждением прав доступа.
        $report = $this->resourceReport->details(
            $user,
            (int) $filters['store_id'],
            (int) $filters['material_id'],
            $filters
        );

        return response()->json($report);
    }
}