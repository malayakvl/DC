<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\StoreCriticalStockPageRequest;
use App\Services\Reports\StoreAccessService;
use App\Services\Reports\StoreCriticalStockReport;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class StoreCriticalStockController extends Controller
{
    public function __construct(
        private readonly StoreAccessService $storeAccess,
        private readonly StoreCriticalStockReport $criticalStockReport
    ) {
    }

    public function index(
        StoreCriticalStockPageRequest $request
    ): Response {
        $user = $request->user();
        $filters = $request->validated();

        $stores = $this->storeAccess->availableStores($user);

        $filialId = (int) $request->session()->get('filial_id');

        $storeId = isset($filters['store_id'])
            ? (int) $filters['store_id']
            : (
                $stores->firstWhere('filial_id', $filialId)?->id
                ?? $stores->first()?->id
            );

        $page = (int) ($filters['page'] ?? 1);
        $perPage = (int) ($filters['per_page'] ?? 25);

        $report = [
            'data' => [],

            'summary' => [
                'total' => 0,
                'out_of_stock' => 0,
                'critical' => 0,
                'reorder' => 0,
                'insufficient_data' => 0,
                'sufficient' => 0,
            ],

            'pagination' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => 0,
                'last_page' => 1,
            ],
        ];

        $categories = [];

        if ($storeId !== null) {
            $storeId = (int) $storeId;

            $report = $this->criticalStockReport->generate(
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

        return Inertia::render('Report/Store/CriticalStock', [
            'stores' => $stores,
            'categories' => $categories,
            'report' => $report,

            'filters' => [
                'store_id' => $storeId,

                'category_id' => isset($filters['category_id'])
                    ? (int) $filters['category_id']
                    : null,

                'search' => $filters['search'] ?? '',

                'status' => $filters['status'] ?? null,

                'is_instrument' => isset($filters['is_instrument'])
                    ? (bool) $filters['is_instrument']
                    : null,

                'page' => $page,
                'per_page' => $perPage,
            ],
        ]);
    }
}