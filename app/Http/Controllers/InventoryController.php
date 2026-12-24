<?php

namespace App\Http\Controllers;

use App\Models\Inventory;
use App\Models\Store;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class InventoryController extends Controller
{
    /**
     * Виконання операцій у схемі поточної клініки.
     */
    private function withClinicSchema(
        Request $request,
        Closure $callback
    ) {
        $clinicId = (int) $request->session()->get('clinic_id');

        abort_unless(
            $clinicId > 0,
            403,
            'Клініку не обрано.'
        );

        $originalSearchPath = DB::selectOne(
            'SHOW search_path'
        )->search_path;

        try {
            DB::statement(
                "SET search_path TO clinic_{$clinicId}, public, core"
            );

            return $callback($clinicId);
        } finally {
            DB::select(
                "SELECT set_config('search_path', ?, false)",
                [$originalSearchPath]
            );
        }
    }

    /**
     * Отримання поточної філії.
     */
    private function getFilialId(Request $request): int
    {
        $filialId = (int) $request->session()->get('filial_id');

        abort_unless(
            $filialId > 0,
            403,
            'Філію не обрано.'
        );

        return $filialId;
    }

    /**
     * Форма створення інвентаризації.
     */
    public function create(Request $request): Response
    {
        return $this->withClinicSchema(
            $request,
            function ($clinicId) use ($request) {

                abort_unless(
                    $request->user()->canClinic('inventory-create'),
                    403,
                    'Недостатньо прав.'
                );

                $filialId = $this->getFilialId($request);

                $clinicData = $request->user()
                    ->clinicByFilial($clinicId);

                $storeData = Store::query()
                    ->where('filial_id', $filialId)
                    ->orderBy('name')
                    ->get();

                return Inertia::render('Inventory/Create', [
                    'clinicData' => $clinicData,

                    'storeData' => $storeData,

                    'formData' => [
                        'id' => null,
                        'store_id' => null,
                        'document_number' => null,
                        'document_date' => null,
                        'inventory_type' => Inventory::TYPE_PARTIAL,
                        'status' => Inventory::STATUS_DRAFT,
                        'comment' => null,
                        'items' => [],
                    ],

                    'typeData' => [
                        [
                            'id' => Inventory::TYPE_FULL,
                            'name' => 'Повна інвентаризація',
                        ],
                        [
                            'id' => Inventory::TYPE_PARTIAL,
                            'name' => 'Часткова інвентаризація',
                        ],
                    ],
                ]);
            }
        );
    }
}