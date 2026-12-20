<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\StoreLossesRequest;
use App\Http\Requests\Reports\StoreLossesDetailsRequest;
use App\Services\Reports\StoreAccessService;
use App\Services\Reports\StoreLossesReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class StoreLossesController extends Controller
{
    public function __construct(
        private readonly StoreAccessService $storeAccess,
        private readonly StoreLossesReport $lossesReport
    ) {
    }

    public function index(
        StoreLossesRequest $request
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
                'operations_count' => 0,
                'documents_count' => 0,
                'batches_count' => 0,
                'instruments_qty' => 0,
                'uses_qty' => 0,
                'loss_amount' => 0,
                'instrument_loss_amount' => 0,
                'material_loss_amount' => 0,
            ],

            'date_from' => $filters['date_from'],
            'date_to' => $filters['date_to'],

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
            $report = $this->lossesReport->generate(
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

        return Inertia::render('Report/Store/Losses', [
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

                'loss_type' => $filters['loss_type'] ?? null,

                'is_instrument' => isset($filters['is_instrument'])
                    ? (bool) $filters['is_instrument']
                    : null,

                'page' => (int) $filters['page'],

                'per_page' => (int) $filters['per_page'],
            ],
        ]);
    }

    public function details(
        StoreLossesDetailsRequest $request
    ): JsonResponse {
        $user = $request->user();
        $filters = $request->validated();

        // Сервис повторно проверяет доступ к складу.
        // Контекст основного отчёта не считается
        // подтверждением прав доступа.
        $report = $this->lossesReport->details(
            $user,
            (int) $filters['store_id'],
            (int) $filters['material_id'],
            $filters
        );

        return response()->json($report);
    }
}
