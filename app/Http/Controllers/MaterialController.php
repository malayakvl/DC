<?php

namespace App\Http\Controllers;

use App\Models\Material;
use App\Models\MaterialCategories;
use App\Models\Producer;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\Size;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Inertia\Inertia;
use App\Services\AuditLogService;
use App\Services\ClinicSchemaService;
use App\Services\UploadService;
use App\Services\MaterialService;
use App\Http\Requests\Material\MaterialSaveRequest;


class MaterialController extends Controller
{
    protected AuditLogService $auditLogService;
    protected ClinicSchemaService $schemaService;

    public function __construct(ClinicSchemaService $schemaService, AuditLogService $auditLogService)
    {
        $this->schemaService = $schemaService;
        $this->auditLogService = $auditLogService;
    }

    /**
     * Helper для работы с текущей схемой клиники
     */
    private function withClinicSchema(Request $request, \Closure $callback)
    {
        $clinicId = $request->session()->get('clinic_id');
        if (!$clinicId) {
            abort(403, 'Clinic not selected in session.');
        }

        $originalSearchPath = DB::select("SHOW search_path")[0]->search_path;

        try {
            // 🔹 Добавляем public и core в search_path, чтобы модели могли найти свои таблицы
            DB::statement("SET search_path TO clinic_{$clinicId}, public, core");
            return $callback($clinicId);
        } finally {
            DB::statement("SET search_path TO {$originalSearchPath}");
        }
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        return $this->withClinicSchema($request, function($clinicId) use ($request) {
            $clinic = $request->user()->clinicByFilial($clinicId);
            if (!$request->user()->canClinic('store-view')) {
                return Inertia::render('Currency/List', ['error' => 'Insufficient permissions']);
            }
            $clinic = $request->user()->clinicByFilial($clinicId);
            // check filter paramters
            $supplierId = $request->query('supplier_id');
            $categoryId = $request->query('category_id');
            $search = trim((string) $request->query('search', ''));
            $type = $request->query('type', 'all');
            if (!in_array($type, ['all', 'material', 'instrument', 'kit'], true)) {
                $type = 'all';
            }

            $perPage = 50;
            $page = $request->input('page', 1);
            $offset = ($page - 1) * $perPage;

            // 2. Будуємо запит
            $query = DB::table('materials')
                ->select(
                    'materials.*',
                    'material_categories.name AS categoryName',
                    'producers.name AS producerName',
                    DB::raw('COALESCE(materials.percent, material_categories.percent) AS percent'),
                    'units.name AS unitName',
                    'weight_units.name AS weightUnitName'
                )
                ->leftJoin('material_categories', 'material_categories.id', '=', 'materials.category_id')
                ->leftJoin('producers', 'producers.id', '=', 'materials.producer_id')
                ->leftJoin('units', 'units.id', '=', 'materials.unit_id')
                ->leftJoin('units AS weight_units', 'weight_units.id', '=', 'materials.weightunit_id');

// 3. Додаємо фільтр за пошуком (наприклад, за назвою матеріалу)
            if (!empty($search)) {
                $query->where(function ($q) use ($search) {
                    $q->where('materials.name', 'ILIKE', "%{$search}%")
                        ->orWhere('materials.articul', 'ILIKE', "%{$search}%");
                });
            }

// 4. Фільтр за категорією
            if (!empty($categoryId)) {
                $query->where('materials.category_id', '=', $categoryId);
            }

// 5. Фільтр за постачальником (producer_id)
            if (!empty($supplierId)) {
                $query->where('materials.producer_id', '=', $supplierId);
            }

            if ($type === 'kit') {
                $query->where('materials.is_kit', true);
            } elseif ($type === 'instrument') {
                $query->where('materials.is_instrument', true)->where('materials.is_kit', false);
            } elseif ($type === 'material') {
                $query->where('materials.is_instrument', false)->where('materials.is_kit', false);
            } elseif ($search === '') {
                $query->whereNotExists(function ($q) {
                    $q->selectRaw('1')->from('material_kit_items as k')
                        ->whereColumn('k.material_id', 'materials.id');
                });
            }

            // 6. Сортування, пагінація та збереження параметрів у посиланнях
            $listData = $query->orderBy('materials.name')->orderBy('materials.id')->paginate($perPage)->withQueryString();
            $kitIds = $listData->getCollection()->filter(fn ($item) => $item->is_kit)->pluck('id');
            $components = DB::table('material_kit_items as k')
                ->join('materials as m', 'm.id', '=', 'k.material_id')
                ->leftJoin('units as u', 'u.id', '=', 'm.weightunit_id')
                ->whereIn('k.kit_id', $kitIds)
                ->orderBy('k.id')
                ->get(['k.kit_id', 'k.quantity', 'm.id', 'm.name', 'm.articul', 'm.is_instrument', 'm.expected_uses', 'u.name as unitName'])
                ->groupBy('kit_id');
            $listData->getCollection()->each(function ($item) use ($components) {
                $item->kit_items = $components->get($item->id, collect())->values();
            });
            $categories = MaterialCategories::where('parent_id', null)
                ->orWhere('special', true)
                ->get();
            $arrCat = array();
            $tree = $this->generateCategories($categories, $arrCat, 0);

            //suppliers
            $suppliers = Producer::orderBy('name')->get();

            return Inertia::render('Material/List', [
                'clinicData' => $clinic,
                'listData' => $listData,
                'categoryData' => $tree,
                'supplierData' => $suppliers,
                'filters' => ['search' => $search, 'category_id' => $categoryId, 'supplier_id' => $supplierId, 'type' => $type],
                'currency' => $clinic->currency()->get()[0]->symbol,
            ]);
        });
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request)
    {
        $clinicData = $request->user()->clinicByFilial(session('clinic_id'));
        return $this->withClinicSchema($request, function ($clinicId) use ($request, $clinicData) {
            if (!$request->user()->canClinic('store-create')) {
                return Inertia::render('Store/Edit', ['error' => 'Insufficient permissions']);
            }
            $categories = MaterialCategories::whereNull('parent_id')->orWhere('special', true)->get();
            $tree = [];
            $this->generateCategories($categories, $tree, 0);
            return Inertia::render('Material/Create', [
                'clinicData' => $clinicData,
                'categoryData' => $tree,
                'producerData' => Producer::all(),
                'unitsData' => Unit::all(),
                'currency' => $clinicData->currency()->first()?->symbol,
                'formData' => new Material(['price' => 0, 'retail_price' => 0]),
                'photoPath' => null,
            ]);
        });
    }

    public function edit(Request $request, $id)
    {
        $clinicData = $request->user()->clinicByFilial(session('clinic_id'));
        return $this->withClinicSchema($request, function ($clinicId) use ($request, $id, $clinicData) {
            if (!$request->user()->canClinic('store-edit')) {
                return Inertia::render('Unit/List', ['error' => 'Insufficient permissions']);
            }
            $categories = MaterialCategories::whereNull('parent_id')->orWhere('special', true)->get();
            $tree = [];
            $this->generateCategories($categories, $tree, 0);
            $material = Material::query()->findOrFail($id);
            $formData = $material->toArray();
            $formData['producer'] = Producer::find($material->producer_id)?->name;
            $formData['unit'] = Unit::find($material->unit_id)?->name;
            $formData['percent'] = $material->percent ?? MaterialCategories::find($material->category_id)?->percent;
            $formData['kit_items'] = DB::table('material_kit_items as k')
                ->join('materials as m', 'm.id', '=', 'k.material_id')
                ->where('k.kit_id', $id)
                ->orderBy('k.id')
                ->get(['k.material_id', 'k.quantity', 'm.name', 'm.articul', 'm.is_instrument', 'm.weightunit_id as unit_id', 'm.expected_uses']);
            return Inertia::render('Material/Edit', [
                'clinicData' => $clinicData,
                'currency' => $clinicData->currency()->first()?->symbol,
                'categoryData' => $tree,
                'formData' => $formData,
                'percent' => $formData['percent'],
                'unitsData' => Unit::all(),
                'photoPath' => $material->image ? asset("storage/materials/{$id}/{$material->image}") : null,
            ]);
        });
    }

    public function update(MaterialSaveRequest $request, UploadService $uploadService, MaterialService $materialService)
    {
        return $this->withClinicSchema($request, function ($clinicId) use ($request, $uploadService, $materialService) {
            if (!$request->user()->canClinic('store-edit')) {
                return Inertia::render('Currency/List', ['error' => 'Insufficient permissions']);
            }
            $data = $request->validated();
            DB::transaction(function () use ($request, $data, $clinicId, $uploadService, $materialService) {
                $material = $materialService->save($data);
                if ($request->hasFile('file')) {
                    $material->image = $uploadService->uploadPhoto($request->file('file'), $clinicId, 'materials', $material->id);
                    $material->save();
                }
                $this->auditLogService->log($request->user(), 'material.updated', $material, null, $material->toArray());
            });
            return Redirect::route('material.index');
        });
    }


    public function generateCategories($categories, &$arrCat, $level) {
        foreach ($categories as $category) {
            $category->level = $level;
            $category->producerName = $category->producer();
            $arrCat[] = $category;
            if (count($category->children) > 0) {
                $this->generateCategories($category->children, $arrCat, ($level+1));
            }
        }

        return $arrCat;
    }

    public function findStoreMaterial(Request $request) {
        $name = $request->searchName;
        $storeId = $request->storeId;

        $resData = DB::select('
            SELECT SUM(sm.fact_qty) AS unit_total, SUM(sm.qty) AS pack_total, u.name AS pack_name, 
                   u2.name as unit_name, sm.material_id, m.name AS material_name,
                   sm.unit_id, sm.fact_unit_id, sm.material_id 
            FROM store_materials sm
                LEFT JOIN materials m ON m.id = sm.material_id
                LEFT JOIN units u ON u.id = sm.unit_id
                LEFT JOIN units u2 ON u2.id = sm.fact_unit_id
            WHERE LOWER(m.name) LIKE \'%' .mb_strtolower($name). '%\' AND store_id = ' .$storeId. '
                    AND fact_unit_id > 0
            GROUP BY material_id, store_id, u.name, u2.name, sm.material_id, m.name,
                sm.unit_id, sm.fact_unit_id, sm.material_id            
        ');



        return response()->json([
            'items' => $resData
        ]);
    }

    public function findMaterial(Request $request)
    {
        return $this->withClinicSchema(
            $request,
            function ($clinicId) use ($request) {

                $name = trim((string) $request->searchName);
                $search = '%' . mb_strtolower($name) . '%';

                $resData = DB::table('materials')
                    ->select(
                        'materials.*',
                        'material_categories.percent as category_percent',
                        'producers.name as producer_name'
                    )
                    ->leftJoin(
                        'material_categories',
                        'materials.category_id',
                        '=',
                        'material_categories.id'
                    )
                    ->leftJoin(
                        'producers',
                        'materials.producer_id',
                        '=',
                        'producers.id'
                    )
                    ->where(function ($query) use ($search) {
                        $query
                            ->whereRaw(
                                'LOWER(materials.name) LIKE ?',
                                [$search]
                            )
                            ->orWhereRaw(
                                'LOWER(materials.articul) LIKE ?',
                                [$search]
                            );
                    })
                    ->orderBy('materials.name')
                    ->orderBy('materials.id')
                    ->get();

                // Собираем ID найденных комплектов
                $kitIds = $resData
                    ->filter(fn ($material) => $material->is_kit)
                    ->pluck('id')
                    ->all();

                $kitItems = collect();

                // Получаем состав всех комплектов одним запросом
                if (!empty($kitIds)) {
                    $kitItems = DB::table('material_kit_items as ki')
                        ->join(
                            'materials as m',
                            'm.id',
                            '=',
                            'ki.material_id'
                        )
                        ->whereIn('ki.kit_id', $kitIds)
                        ->select(
                            'ki.id',
                            'ki.kit_id',
                            'ki.material_id',
                            'ki.quantity',
                            'm.name',
                            'm.articul',
                            'm.unit_id',
                            'm.weightunit_id',
                            'm.weight',
                            'm.is_instrument',
                            'm.expected_uses'
                        )
                        ->orderBy('ki.id')
                        ->get()
                        ->groupBy('kit_id');
                }

                // Добавляем состав к результатам поиска
                foreach ($resData as $material) {
                    $material->kit_items = $kitItems
                        ->get($material->id, collect())
                        ->values()
                        ->all();
                }

                return response()->json([
                    'items' => $resData
                ]);
            }
        );
    }

    public function findMaterialOld(Request $request) {
        return $this->withClinicSchema($request, function($clinicId) use ($request) {
            $name = $request->searchName;
            $resData = DB::table('materials')->select('materials.*', 'material_categories.percent as category_percent', 'producers.name as producer_name')
                ->leftJoin('material_categories', 'materials.category_id', '=', 'material_categories.id')
                ->leftJoin('producers', 'materials.producer_id', '=', 'producers.id')
                ->whereRaw('LOWER(materials.name) LIKE ?', '%' .mb_strtolower($name). '%')
                ->groupBy('materials.name', 'materials.id', 'material_categories.percent', 'producers.name')
                ->get();

            return response()->json([
                'items' => $resData
            ]);
        });
    }

    public function findMaterialCalc(Request $request)
    {
        return $this->withClinicSchema(
            $request,
            function ($clinicId) use ($request) {

                $name = trim((string) $request->searchName);

                if (mb_strlen($name) < 3) {
                    return response()->json([
                        'items' => []
                    ]);
                }

                $search = '%' . $name . '%';

                $resData = DB::table('materials as m')
                    ->leftJoin(
                        'material_categories as mc',
                        'mc.id',
                        '=',
                        'm.category_id'
                    )
                    ->leftJoin(
                        'units as u',
                        'u.id',
                        '=',
                        'm.weightunit_id'
                    )
                    ->select(
                        'm.id',
                        'm.name',
                        'm.articul',
                        'm.is_instrument',
                        'm.expected_uses',
                        'm.weight',
                        'm.weightunit_id as unit_id',
                        'u.name as unit_name',
                        'mc.name as category_name',

                        DB::raw('
                        COALESCE(m.percent, mc.percent, 0)
                        AS category_percent
                    '),

                        DB::raw('
                        CASE
                            WHEN m.is_instrument = true
                            THEN ROUND(
                                m.price
                                / NULLIF(m.weight, 0)
                                / NULLIF(m.expected_uses, 0),
                                8
                            )
                            ELSE ROUND(
                                m.price
                                / NULLIF(m.weight, 0),
                                8
                            )
                        END AS price
                    ')
                    )
                    ->where('m.is_kit', false)
                    ->where(function ($query) use ($search) {
                        $query
                            ->where('m.name', 'ILIKE', $search)
                            ->orWhere('m.articul', 'ILIKE', $search);
                    })
                    ->orderBy('m.name')
                    ->orderBy('m.id')
                    ->limit(50)
                    ->get();

                return response()->json([
                    'items' => $resData
                ]);
            }
        );
    }

    public function findMaterialCalcOld(Request $request) {
        return $this->withClinicSchema($request, function($clinicId) use ($request) {
            $name = $request->searchName;
            $resData = DB::table('materials')
                ->select(
                    DB::raw('MIN(materials.id) as id'),
                    'materials.name',
                    'material_categories.name as category_name',
                    'material_categories.percent as category_percent',
                    'materials.is_instrument',
                    'materials.expected_uses',
                    // Считаем цену с учетом амортизации для инструментов (цена / expected_uses)
                    DB::raw('CASE 
            WHEN materials.is_instrument = true AND materials.expected_uses > 0 THEN 
                COALESCE(
                    (SELECT price_per_unit FROM clinic_1.store_batches WHERE material_id = materials.id ORDER BY arrived_at DESC, id DESC LIMIT 1),
                    materials.price_per_unit,
                    0
                ) / materials.expected_uses
            ELSE 
                COALESCE(
                    (SELECT price_per_unit FROM clinic_1.store_batches WHERE material_id = materials.id ORDER BY arrived_at DESC, id DESC LIMIT 1),
                    materials.price_per_unit,
                    0
                )
        END as price'),
                    // Флаг: 1, если партий прихода нет вообще (из справочника), и 0, если уже приходовался
                    DB::raw('CASE WHEN (
            SELECT id FROM clinic_1.store_batches 
            WHERE material_id = materials.id 
            LIMIT 1
        ) IS NULL THEN 1 ELSE 0 END as is_from_directory'),
                )
                ->leftJoin('material_categories', 'materials.category_id', '=', 'material_categories.id')
                ->whereRaw('LOWER(materials.name) LIKE ?', ['%' . mb_strtolower($name) . '%'])
                ->groupBy('materials.name', 'material_categories.percent', 'materials.id', 'materials.price_per_unit', 'materials.is_instrument', 'materials.expected_uses', 'material_categories.name')
                ->get();

            return response()->json([
                'items' => $resData
            ]);
        });
    }

    public function findMaterialCalc1(Request $request) {
        return $this->withClinicSchema($request, function($clinicId) use ($request) {
            $name = $request->searchName;

            $resData = DB::table('materials')
                ->select(
                    DB::raw('MIN(materials.id) as id'), // Берём ID для связи
                    'materials.name',
                    'material_categories.percent as category_percent'
                )
                ->leftJoin('material_categories', 'materials.category_id', '=', 'material_categories.id')
                ->whereRaw('LOWER(materials.name) LIKE ?', ['%' . mb_strtolower($name) . '%'])
                ->groupBy('materials.name', 'material_categories.percent')
                ->get();
            return response()->json([
                'items' => $resData
            ]);
        });
    }


    public function findUnit(Request $request) {
        $name = $request->searchName;
        return $this->withClinicSchema($request, function($clinicId) use ($request) {
            $name = $request->searchName;
            $producerData = DB::table('units')->select('name', 'id')
                ->where('name', 'like', $name.'%')
                ->get();
        });
        return response()->json([
            'items' => $producerData
        ]);
    }

    public function findSize(Request $request) {
        return $this->withClinicSchema($request, function($clinicId) use ($request) {
            $name = $request->searchName;
            $producerData = DB::table('sizes')->select('name', 'id')
                ->where('name', 'like', $name.'%')
                ->get();

            return response()->json([
                'items' => $producerData
            ]);
        });
    }

    public function findPercent(Request $request) {
        return $this->withClinicSchema($request, function($clinicId) use ($request) {
            $catData = DB::table('material_categories')->select('percent', 'id')
                ->where('id', '=', $request->searchId)
                ->get();
            return response()->json([
                'percent' => $catData[0]->percent
            ]);
        });
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Producer $producer) {
        //
    }
}
