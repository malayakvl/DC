<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\StoreCriticalStockReportRequest;
use App\Services\Reports\StoreCriticalStockReport;
use Illuminate\Http\JsonResponse;

class StoreCriticalStockReportController extends Controller
{
    public function __construct(
        private readonly StoreCriticalStockReport $report
    ) {
    }

    public function index(
        StoreCriticalStockReportRequest $request
    ): JsonResponse {
        $filters = $request->validated();

        $storeId = (int) $filters['store_id'];

        unset($filters['store_id']);

        return response()->json(
            $this->report->generate(
                $request->user(),
                $storeId,
                $filters
            )
        );
    }
}
