<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StoreMaterialSettingIndexRequest;
use App\Http\Requests\StoreMaterialSettingRequest;
use App\Services\StoreMaterialSettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Http\Requests\StoreMaterialSettingBulkRequest;

class StoreMaterialSettingController extends Controller
{
    public function __construct(
        private readonly StoreMaterialSettingService $service
    ) {}

    public function index(
        StoreMaterialSettingIndexRequest $request,
        int $storeId
    ): JsonResponse {
        return response()->json(
            $this->service->get(
                $request->user(),
                $storeId,
                $request->validated()
            )
        );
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

    public function bulk(
        StoreMaterialSettingBulkRequest $request
    ): JsonResponse {
        $data = $request->validated();

        $result = $this->service->bulk(
            $request->user(),
            $data
        );

        return response()->json([
            'message' => (bool) $data['is_monitored']
                ? 'Моніторинг вибраних матеріалів відновлено.'
                : 'Вибрані матеріали виключено з моніторингу.',
            'data' => $result,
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