<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\StoreBatchesRequest;
use App\Services\Reports\StoreAccessService;
use App\Services\Reports\StoreBatchesReport;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class StoreBatchesController extends Controller
{
    public function __construct(
        private readonly StoreAccessService $storeAccess,
        private readonly StoreBatchesReport $batchesReport
    ) {
    }

    public function index(
        StoreBatchesRequest $request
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
                'batches_count' => 0,
                'materials_count' => 0,
                'active_batches_count' => 0,
                'zero_batches_count' => 0,
                'instrument_batches_count' => 0,
                'expired_batches_count' => 0,
                'expiring_batches_count' => 0,
                'no_expiry_batches_count' => 0,
                'initial_cost_total' => 0,
                'cost_total' => 0,
                'expired_cost_total' => 0,
                'expiring_cost_total' => 0,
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
        $suppliers = [];

        if ($storeId !== null) {
            $storeId = (int) $storeId;

            // Сервис самостоятельно проверяет доступ.
            $report = $this->batchesReport->generate(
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

            $suppliers = DB::table(
                "{$schema}.suppliers"
            )
                ->select(['id', 'name'])
                ->orderBy('name')
                ->orderBy('id')
                ->get();
        }

        return Inertia::render('Report/Store/Batches', [
            'stores' => $stores,
            'categories' => $categories,
            'suppliers' => $suppliers,
            'report' => $report,

            'filters' => [
                'store_id' => $storeId,

                'as_of' => $filters['as_of'] ?? null,

                'category_id' => isset($filters['category_id'])
                    ? (int) $filters['category_id']
                    : null,

                'search' => $filters['search'] ?? '',

                'is_instrument' => isset($filters['is_instrument'])
                    ? (bool) $filters['is_instrument']
                    : null,

                'supplier_id' => isset($filters['supplier_id'])
                    ? (int) $filters['supplier_id']
                    : null,

                'expiry_status' => $filters['expiry_status']
                    ?? null,

                'hide_zero' => (bool) $filters['hide_zero'],

                'page' => (int) $filters['page'],

                'per_page' => (int) $filters['per_page'],
            ],
        ]);
    }
}