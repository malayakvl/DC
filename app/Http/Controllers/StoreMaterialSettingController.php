<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StoreMaterialSettingRequest;
use App\Services\StoreMaterialSettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StoreMaterialSettingController extends Controller
{
    public function __construct(
        private readonly StoreMaterialSettingService $service
    ) {}

    public function index(
        Request $request,
        int $storeId
    ): JsonResponse {
        return response()->json([
            'data' => $this->service->get(
                $request->user(),
                $storeId
            ),
        ]);
    }

    public function save(
        StoreMaterialSettingRequest $request
    ): JsonResponse {
        $setting = $this->service->save(
            $request->user(),
            $request->validated()
        );

        return response()->json([
            'message' => 'Налаштування моніторингу збережено.',
            'data' => $setting,
        ]);
    }

    public function destroy(
        Request $request,
        int $storeId,
        int $materialId
    ): JsonResponse {
        $this->service->delete(
            $request->user(),
            $storeId,
            $materialId
        );

        return response()->json([
            'message' => 'Налаштування моніторингу видалено.',
        ]);
    }
}
