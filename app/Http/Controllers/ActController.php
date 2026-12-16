<?php

namespace App\Http\Controllers;

use App\Constants\Invoices;
use App\Models\ClinicFilial;
use App\Models\Currency;
use App\Models\Act;
use App\Models\ActItem;
use App\Models\Invoice;
use App\Models\Tax;
use App\Models\Unit;
use App\Services\CustomerService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use App\Services\AuditLogService;
use App\Services\ClinicSchemaService;

/***************
НОВИЕ СЕРВИСИ
 * ************/
use App\Http\Requests\ActPreviewRequest;
use App\Http\Requests\ActSaveRequest;
use App\Services\Act\ActCalculationService;
use App\Services\Act\ActPostingService;
use Illuminate\Validation\ValidationException;
use App\Services\Act\ActDraftService;


class ActController extends Controller
{
//    protected AuditLogService $auditLogService;
//    protected ClinicSchemaService $schemaService;
//    protected CustomerService $customerService;

//    public function __construct(ClinicSchemaService $schemaService, AuditLogService $auditLogService, CustomerService $customerService)
//    {
//        $this->schemaService = $schemaService;
//        $this->auditLogService = $auditLogService;
//        $this->customerService = $customerService;
//    }
    public function __construct(
        protected ClinicSchemaService $schemaService,
        protected AuditLogService $auditLogService,
        protected CustomerService $customerService,
        protected ActCalculationService $actCalculationService,
        protected ActPostingService $actPostingService,
        protected ActDraftService $actDraftService,

    ) {}

    private function actStatuses(): array
    {
        return [
            ['id' => 'draft', 'name' => 'Чернетка'],
            ['id' => 'posted', 'name' => 'Проведений'],
            ['id' => 'cancelled', 'name' => 'Скасований'],
        ];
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




    public function findMaterial(Request $request)
    {
        return $this->withClinicSchema($request, function () use ($request) {
            $data = $request->validate([
                'searchName' => ['required', 'string', 'min:1'],
            ]);

            $filialId = $request->session()->get('filial_id');
            $storeId = DB::table('stores')->where('filial_id', $filialId)->value('id');

            if (!$storeId) {
                return response()->json(['items' => [], 'error' => 'Для поточного філіалу не знайдено склад'], 422);
            }

            $searchName = trim($data['searchName']);

            // Шукаємо матеріали по назві та підтягуємо сумарний залишок на складі або базову ціну
            $materials = DB::table('materials')
                ->where('name', 'like', "%{$searchName}%")
                ->limit(20)
                ->get(['id', 'name', 'price', 'is_instrument', 'expected_uses']);

            // Опціонально: можемо збагатити загальним залишком на складі для зручності
            $items = $materials->map(function ($material) use ($storeId) {
                $totalStock = DB::table('store_batches')
                    ->where('store_id', $storeId)
                    ->where('material_id', $material->id)
                    ->sum('fact_qty_left');

                return [
                    'id' => $material->id,
                    'name' => $material->name,
                    'price' => (float) ($material->price ?? 0),
                    'is_instrument' => (bool) $material->is_instrument,
                    'expected_uses' => (int) $material->expected_uses,
                    'total_stock' => (float) $totalStock,
                ];
            });

            return response()->json(['items' => $items]);
        });
    }


    /**
     * Read-only FIFO calculation for the act form.
     * It deliberately does not reserve or change batches: the form can be edited
     * freely and the actual write-off will happen only when the act is posted.
     */
    public function fifoPreview(ActPreviewRequest $request)
    {
        return $this->withClinicSchema(
            $request,
            function ($clinicId) use ($request) {
                $data = $request->validated();

                $filialId = (int) $request->session()
                    ->get('filial_id');

                $storeId = DB::table('stores')
                    ->where('clinic_id', $clinicId)
                    ->where('filial_id', $filialId)
                    ->value('id');

                if (!$storeId) {
                    throw ValidationException::withMessages([
                        'store' => 'Для поточного філіалу не знайдено склад.',
                    ]);
                }

                $calculation = $this->actCalculationService->calculate(
                    (int) $storeId,
                    $data['act_date'],
                    $data['rows']
                );

                return response()->json($calculation);
            }
        );
    }

    public function index(Request $request)
    {
        return $this->withClinicSchema(
            $request,
            function ($clinicId) use ($request) {

                $user = $request->user();

                $filialId = (int) $request->session()
                    ->get('filial_id');

                abort_unless($filialId > 0, 403);

                abort_unless(
                    $user->canClinic('act-view'),
                    403
                );

                $clinic = $user->clinicByFilial($clinicId);

                $schema = "clinic_{$clinicId}";

                // Агрегуємо платежі за актами.
                $paymentsQuery = DB::table("{$schema}.payments")
                    ->select('act_id')
                    ->selectRaw('SUM(amount) as payment_amount')
                    ->where('filial_id', $filialId)
                    ->whereNotNull('act_id')
                    ->groupBy('act_id');

                $acts = DB::table("{$schema}.acts as acts")
                    ->select(
                        'acts.*',

                        // Пацієнт
                        'patient_user.first_name as patient_first_name',
                        'patient_user.last_name as patient_last_name',

                        // Лікар
                        'doctor_user.first_name as doctor_first_name',
                        'doctor_user.last_name as doctor_last_name',

                        // Валюта
                        'currencies.name as currency_name'
                    )
                    ->selectRaw(
                        'COALESCE(payments.payment_amount, 0) as payment_amount'
                    )

                    // Пацієнт
                    ->leftJoin(
                        "{$schema}.patients as patients",
                        'patients.id',
                        '=',
                        'acts.patient_id'
                    )
                    ->leftJoin(
                        'core.users as patient_user',
                        'patient_user.id',
                        '=',
                        'patients.user_id'
                    )

                    // Лікар
                    ->leftJoin(
                        'core.users as doctor_user',
                        'doctor_user.id',
                        '=',
                        'acts.doctor_id'
                    )

                    // Валюта
                    ->leftJoin(
                        "{$schema}.currencies as currencies",
                        'currencies.id',
                        '=',
                        'acts.currency_id'
                    )

                    // Загальна сума платежів за актом
                    ->leftJoinSub(
                        $paymentsQuery,
                        'payments',
                        function ($join) {
                            $join->on(
                                'payments.act_id',
                                '=',
                                'acts.id'
                            );
                        }
                    )

                    // Ізоляція поточного філіалу
                    ->where('acts.filial_id', $filialId)

                    // Стабільне сортування
                    ->orderByDesc('acts.created_at')
                    ->orderByDesc('acts.id')

                    ->paginate(20)
                    ->withQueryString();

                return Inertia::render('Act/List', [
                    'clinicData' => $clinic,
                    'listData' => $acts,
                ]);
            }
        );
    }




    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request): Response
    {
        return $this->withClinicSchema(
            $request,
            function ($clinicId) use ($request) {
                $user = $request->user();
                $filialId = (int) $request->session()->get('filial_id');

                abort_unless($filialId > 0, 403);
                abort_unless($user->canClinic('act-create'), 403);

                $data = $request->validate([
                    'visit_id' => ['nullable', 'integer', 'min:1'],
                ]);

                $clinicData = $user->clinicByFilial($clinicId);

                $formData = new Act();
                $formData->act_date = now()->format('Y-m-d H:i:s');
                $formData->status = 'draft';

                // Номер присвоюється лише під час першого збереження.
                $formData->act_number = null;

                $patientsData = DB::table('patients')
                    ->join('core.users', 'core.users.id', '=', 'patients.user_id')
                    ->select('patients.id', 'users.first_name', 'users.last_name', 'users.email')
                    ->orderBy('users.last_name')
                    ->get();

                $customerData = $this->customerService
                    ->getEmploeeClinicFilialData($clinicId, $filialId);

                $visitsQuery = DB::table('schedulers as schedulers')
                    ->leftJoin('patients as patients', 'patients.id', '=', 'schedulers.patient_id')
                    ->leftJoin('core.users as patient_user', 'patient_user.id', '=', 'patients.user_id')
                    ->select(
                        'schedulers.id',
                        'schedulers.patient_id',
                        'schedulers.doctor_id',
                        'schedulers.event_date',
                        'schedulers.event_time_from',
                        'schedulers.services',
                        DB::raw("CONCAT(schedulers.event_date, ' — ', COALESCE(patient_user.last_name, ''), ' ', COALESCE(patient_user.first_name, '')) as name")
                    )
                    ->where('schedulers.clinic_id', $clinicId)
                    ->where('schedulers.filial_id', $filialId);

                $visitsData = (clone $visitsQuery)
                    ->orderByDesc('schedulers.event_date')
                    ->orderByDesc('schedulers.event_time_from')
                    ->orderByDesc('schedulers.id')
                    ->limit(100)
                    ->get();

                if (isset($data['visit_id'])) {
                    $visit = (clone $visitsQuery)
                        ->where('schedulers.id', (int) $data['visit_id'])
                        ->first();

                    abort_unless($visit !== null, 404);

                    // Вибраний візит може бути старішим за останні 100.
                    if (!$visitsData->contains('id', $visit->id)) {
                        $visitsData->prepend($visit);
                    }

                    $formData->visit_id = $visit->id;
                    $formData->patient_id = $visit->patient_id;
                    $formData->doctor_id = $visit->doctor_id;
                    $formData->act_date = trim($visit->event_date . ' ' . $visit->event_time_from);
                }

                $visitsData = $visitsData->map(function ($visit) {
                    $services = json_decode($visit->services ?? '[]', true);
                    $visit->services = is_array($services) ? $services : [];

                    return $visit;
                })->values();
//                dd([
//                    'clinic_id' => $clinicId,
//                    'filial_id' => $filialId,
//                    'database' => DB::connection()->getDatabaseName(),
//                    'schema' => DB::selectOne('SELECT current_schema() AS schema'),
//                    'visit_53' => DB::table('schedulers')
//                        ->where('id', 53)
//                        ->first(),
//                    'filtered_visits' => DB::table('schedulers')
//                        ->where('clinic_id', $clinicId)
//                        ->where('filial_id', $filialId)
//                        ->count(),
//                ]);

                return Inertia::render('Act/Create', [
                    'clinicData' => $clinicData,
                    'formData' => $formData,
                    'patientsData' => $patientsData,
                    'customerData' => $customerData,
                    'statusData' => [
                        ['id' => 'draft', 'name' => 'Чернетка'],
                        ['id' => 'posted', 'name' => 'Проведений'],
                    ],
                    'visitsData' => $visitsData,
                    'unitsData' => Unit::orderBy('name')->get(),
                    'typeData' => [],
                ]);
            }
        );
    }

    public function edit(Request $request, $id)
    {
        return $this->withClinicSchema(
            $request,
            function ($clinicId) use ($request, $id) {

                $filialId = (int) $request->session()
                    ->get('filial_id');

                abort_unless($filialId > 0, 403);

                $user = $request->user();

                $canView = $user->canClinic('act-view');
                $canEdit = $user->canClinic('act-edit');

                abort_unless($canView || $canEdit, 403);

                // Акт повинен належати поточному філіалу
                $formData = Act::query()
                    ->where('filial_id', $filialId)
                    ->whereKey($id)
                    ->firstOrFail();

                // Дозволені статуси документа
                abort_unless(
                    in_array(
                        $formData->status,
                        ['draft', 'posted'],
                        true
                    ),
                    404
                );

                $isPosted = $formData->status === 'posted';

                // Проведений акт — перегляд.
                // Чернетка — редагування.
                abort_unless(
                    $isPosted ? $canView : $canEdit,
                    403
                );

                $clinicData = $user->clinicByFilial($clinicId);

                // Послуги та матеріали акта
                $rowData = ActItem::select(
                    'act_items.*',
                    'pricings.name as product'
                )
                    ->leftJoin(
                        'pricings',
                        'pricings.id',
                        '=',
                        'act_items.service_id'
                    )
                    ->where('act_items.act_id', $formData->id)
                    ->get();

                // Нормалізація компонентів
                $materialIds = [];

                foreach ($rowData as $item) {
                    $components = $item->components ?? [];

                    // Підтримка старих JSON-даних
                    if (is_string($components)) {
                        $components = json_decode(
                            $components,
                            true
                        );
                    }

                    if (is_string($components)) {
                        $components = json_decode(
                            $components,
                            true
                        );
                    }

                    $components = is_array($components)
                        ? $components
                        : [];

                    foreach ($components as $component) {
                        if (!empty($component['material_id'])) {
                            $materialIds[] = $component['material_id'];
                        }
                    }

                    $item->components = $components;
                }

                // Назви матеріалів одним запитом
                $materialMap = !empty($materialIds)
                    ? DB::table('materials')
                        ->whereIn(
                            'id',
                            array_unique($materialIds)
                        )
                        ->pluck('name', 'id')
                        ->toArray()
                    : [];

                $rowData->each(function ($item) use ($materialMap) {
                    $components = $item->components;

                    foreach ($components as &$component) {
                        $materialId = $component['material_id'] ?? null;

                        if (
                            $materialId &&
                            isset($materialMap[$materialId])
                        ) {
                            $component['product'] = $materialMap[$materialId];
                        }
                    }

                    unset($component);

                    $item->components = $components;
                });

                // Пацієнт
                $patient = DB::table('patients')
                    ->join(
                        'core.users',
                        'core.users.id',
                        '=',
                        'patients.user_id'
                    )
                    ->where('patients.id', $formData->patient_id)
                    ->select(
                        'users.first_name',
                        'users.last_name',
                        'users.email'
                    )
                    ->first();

                // Лікар
                $doctor = DB::table('core.users')
                    ->where('id', $formData->doctor_id)
                    ->select('first_name', 'last_name')
                    ->first();

                $props = [
                    'clinicData' => $clinicData,
                    'formData' => $formData,
                    'formRowData' => $rowData,
                    'patient' => $patient,
                    'doctor' => $doctor,
                ];

                // Проведений акт — тільки перегляд
                if ($isPosted) {
                    return Inertia::render('Act/View', $props);
                }

                // Додаткові дані для редагування чернетки
                $props['patientsData'] = DB::table('patients')
                    ->join(
                        'core.users',
                        'core.users.id',
                        '=',
                        'patients.user_id'
                    )
                    ->select(
                        'users.first_name',
                        'users.last_name',
                        'patients.id'
                    )
                    ->orderBy('users.last_name')
                    ->get();

                $props['customerData'] = DB::table('core.clinic_user')
                    ->join(
                        'core.users',
                        'clinic_user.user_id',
                        '=',
                        'users.id'
                    )
                    ->select(
                        'users.id',
                        'users.first_name',
                        'users.last_name'
                    )
                    ->where('clinic_user.clinic_id', $clinicId)
                    ->get();

                $props['statusData'] = [
                    ['id' => 'draft', 'name' => 'Чернетка'],
                    ['id' => 'posted', 'name' => 'Проведений'],
                ];

                return Inertia::render('Act/Edit', $props);
            }
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, $id) {
        //
        if ($request->user()->can('invoice-incoming-view')) {
            $filial = ClinicFilial::find($id);
            return Inertia::render('Store/FilialView', [
                'filialData' => $filial,
            ]);
        } else {

        }
    }


    public function update(ActSaveRequest $request)
    {
        return $this->withClinicSchema(
            $request,
            function ($clinicId) use ($request) {

                $data = $request->validated();
                $payload = $data['payload'];

                $actId = isset($data['id'])
                    ? (int) $data['id']
                    : null;

                $permission = $actId === null
                    ? 'act-create'
                    : 'act-edit';

                abort_unless(
                    $request->user()->canClinic($permission),
                    403,
                    'No permission'
                );

                $clinicId = (int) $clinicId;

                $filialId = (int) $request->session()
                    ->get('filial_id');

                $storeId = DB::table('stores')
                    ->where('clinic_id', $clinicId)
                    ->where('filial_id', $filialId)
                    ->value('id');

                if (!$storeId) {
                    throw ValidationException::withMessages([
                        'store' => 'Для поточного філіалу не знайдено склад.',
                    ]);
                }

                $storeId = (int) $storeId;

                DB::transaction(function () use (
                    $clinicId,
                    $filialId,
                    $storeId,
                    $actId,
                    $payload
                ) {
                    $savedActId = $this->actDraftService->save(
                        $clinicId,
                        $filialId,
                        $storeId,
                        $actId,
                        $payload
                    );

                    if ($payload['status'] === 'posted') {
                        $this->actPostingService->post(
                            $clinicId,
                            $savedActId,
                            $storeId,
                            $payload['rows']
                        );
                    }
                });

                $message = $payload['status'] === 'posted'
                    ? 'Акт успішно проведено.'
                    : 'Акт успішно збережено.';

                return redirect()
                    ->route('act.index')
                    ->with('success', $message);
            }
        );
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Invoice $invoice) {
        //
    }
}
