<?php

namespace App\Http\Controllers;

use App\Models\Inventory;
use App\Models\Store;
use App\Services\Inventory\InventoryDraftService;
use App\Services\Inventory\InventoryPostingService;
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

    private function authorized(Request $request, string $permission, Closure $callback)
    {
        return $this->withClinicSchema($request, function ($clinicId) use ($request, $permission, $callback) {
            abort_unless($request->user()->canClinic($permission), 403, 'Недостатньо прав.');
            return $callback($clinicId, $this->getFilialId($request));
        });
    }

    private function document(int $filialId, int $id, bool $draft = false, bool $lock = false)
    {
        $query = Inventory::query()->where('filial_id', $filialId);
        if ($lock) {
            $query->lockForUpdate();
        }
        $document = $query->findOrFail($id);
        abort_if($draft && $document->status !== Inventory::STATUS_DRAFT, 409,
            'Проведену інвентаризацію не можна змінювати.');
        return $document;
    }

    public function index(Request $request)
    {
        return $this->authorized($request, 'inventory-view', function ($clinicId, $filialId) use ($request) {
            $data = $request->validate([
                'store_id' => ['nullable', 'integer', 'min:1'],
                'status' => ['nullable', 'in:draft,posted'],
                'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
                'offset' => ['nullable', 'integer', 'min:0'],
            ]);
            $stores = Store::query()->where('filial_id', $filialId)->orderBy('name')->get();
            $query = DB::table('inventories as i')->join('stores as s', 's.id', '=', 'i.store_id')
                ->where('i.filial_id', $filialId)->where('s.filial_id', $filialId)
                ->select('i.*', 's.name as store_name');
            if (isset($data['store_id'])) {
                abort_unless($stores->contains(fn ($store) => (int) $store->id === (int) $data['store_id']), 403);
                $query->where('i.store_id', $data['store_id']);
            }
            if (isset($data['status'])) {
                $query->where('i.status', $data['status']);
            }
            return Inertia::render('Inventory/List', [
                'clinicData' => $request->user()->clinicByFilial($clinicId),
                'storeData' => $stores,
                'total' => (clone $query)->count(),
                'listData' => $query->orderByDesc('i.document_date')->orderByDesc('i.id')
                    ->offset($data['offset'] ?? 0)->limit($data['limit'] ?? 20)->get(),
                'filters' => $data,
            ]);
        });
    }

    private function renderDocument(Request $request, int $id, bool $edit)
    {
        return $this->authorized($request, $edit ? 'inventory-edit' : 'inventory-view',
            function ($clinicId, $filialId) use ($request, $id, $edit) {
                $document = $this->document($filialId, $id, $edit);
                $rows = DB::table('inventory_items as i')->leftJoin('materials as m', 'm.id', '=', 'i.material_id')
                    ->where('i.inventory_id', $id)->select('i.*', 'm.name as material_name',
                        'm.articul', 'm.is_instrument', 'm.expected_uses', 'm.unit_id', 'm.weightunit_id')
                    ->orderBy('i.material_id')->orderBy('i.id')->get();
                $scope = DB::table('inventory_materials as im')->leftJoin('materials as m', 'm.id', '=', 'im.material_id')
                    ->where('im.inventory_id', $id)->select('im.*', 'm.name as material_name')
                    ->orderBy('im.material_id')->get();
                return Inertia::render($edit ? 'Inventory/Edit' : 'Inventory/View', [
                    'clinicData' => $request->user()->clinicByFilial($clinicId),
                    'storeData' => Store::query()->where('filial_id', $filialId)->orderBy('name')->get(),
                    'formData' => $document,
                    'formRowData' => $rows,
                    'materialScope' => $scope,
                ]);
            });
    }

    public function edit(Request $request, int $id)
    {
        return $this->renderDocument($request, $id, true);
    }

    public function view(Request $request, int $id)
    {
        return $this->renderDocument($request, $id, false);
    }

    public function update(Request $request, InventoryDraftService $service)
    {
        return $this->withClinicSchema($request, function ($clinicId) use ($request, $service) {
            $filialId = $this->getFilialId($request);
            $id = $request->validate(['id' => ['nullable', 'integer', 'min:1']])['id'] ?? null;
            abort_unless($request->user()->canClinic($id === null ? 'inventory-create' : 'inventory-edit'), 403);
            $data = $request->validate([
                'store_id' => [$id === null ? 'required' : 'prohibited', 'integer', 'min:1'],
                'inventory_type' => [$id === null ? 'required' : 'prohibited', 'in:full,partial'],
                'comment' => ['nullable', 'string', 'max:10000'],
                'status' => ['prohibited'],
                'document_date' => ['prohibited'],
                'document_number' => ['prohibited'],
            ]);
            if ($id === null) {
                Store::query()->where('filial_id', $filialId)->findOrFail($data['store_id']);
                $id = $service->create($clinicId, $filialId, (int) $data['store_id'],
                    (int) $request->user()->id, $data['inventory_type'], $data['comment'] ?? null);
            } else {
                DB::transaction(function () use ($filialId, $id, $data) {
                    $document = $this->document($filialId, (int) $id, true, true);
                    if (array_key_exists('comment', $data)) {
                        DB::table('inventories')->where('id', $document->id)->update([
                            'comment' => $data['comment'], 'updated_at' => DB::raw('clock_timestamp()::timestamp'),
                        ]);
                    }
                });
            }
            // Створення не надає автоматично права редагування.
            return response()->json(['id' => (int) $id], $request->input('id') === null ? 201 : 200);
        });
    }

    private function mutate(Request $request, int $id, Closure $callback, string $permission = 'inventory-edit')
    {
        return $this->authorized($request, $permission, function ($clinicId, $filialId) use ($id, $callback) {
            $this->document($filialId, $id, true);
            // Сервіс повторно перевіряє статус під блокуванням у транзакції.
            return response()->json(['id' => $id, 'result' => $callback($clinicId, $filialId)]);
        });
    }

    public function addMaterials(Request $request, int $id, InventoryDraftService $service)
    {
        return $this->mutate($request, $id, function ($c, $f) use ($request, $id, $service) {
            $data = $request->validate(['material_ids' => ['required', 'array', 'min:1']]);
            return $service->addMaterials($c, $f, $id, $data['material_ids']);
        });
    }

    public function removeMaterials(Request $request, int $id, InventoryDraftService $service)
    {
        return $this->mutate($request, $id, function ($c, $f) use ($request, $id, $service) {
            $data = $request->validate(['material_ids' => ['required', 'array', 'min:1']]);
            return $service->removeMaterials($c, $f, $id, $data['material_ids']);
        });
    }

    public function saveCounts(Request $request, int $id, InventoryDraftService $service)
    {
        return $this->mutate($request, $id, function ($c, $f) use ($request, $id, $service) {
            $data = $request->validate(['items' => ['required', 'array', 'min:1']]);
            return $service->saveCounts($c, $f, $id, $data['items']);
        });
    }

    public function saveSurplus(Request $request, int $id, InventoryDraftService $service)
    {
        return $this->mutate($request, $id, function ($c, $f) use ($request, $id, $service) {
            $data = $request->validate(['items' => ['required', 'array', 'min:1']]);
            return $service->saveSurplus($c, $f, $id, $data['items']);
        });
    }

    public function deleteSurplus(Request $request, int $id, int $itemId, InventoryDraftService $service)
    {
        return $this->mutate($request, $id, fn ($c, $f) => $service->deleteSurplus($c, $f, $id, $itemId));
    }

    public function recount(Request $request, int $id, InventoryDraftService $service)
    {
        return $this->mutate($request, $id, fn ($c, $f) => $service->recount($c, $f, $id));
    }

    public function confirmEmpty(Request $request, int $id, InventoryDraftService $service)
    {
        return $this->mutate($request, $id, function ($c, $f) use ($request, $id, $service) {
            $data = $request->validate(['material_id' => ['nullable', 'integer', 'min:1']]);
            $service->confirmEmpty($c, $f, $id, isset($data['material_id']) ? (int) $data['material_id'] : null);
        });
    }

    public function post(Request $request, int $id, InventoryPostingService $service)
    {
        return $this->mutate($request, $id, fn ($c, $f) => $service->post($c, $f, $id,
            (int) $request->user()->id), 'inventory-post');
    }

    public function destroy(Request $request, int $id, InventoryDraftService $service)
    {
        return $this->mutate($request, $id, fn ($c, $f) => $service->destroy($c, $f, $id));
    }
}
