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
        return $this->withClinicSchema($request, function($clinicId) use ($request) {
            if (!$request->user()->canClinic('act-view')) {
                return Inertia::render('Act/List', ['error' => 'Insufficient permissions']);
            }
            $clinic = $request->user()->clinicByFilial($clinicId);
            $filialId = $request->session()->get('filial_id');
            $query = DB::table("clinic_{$clinicId}.acts as acts")
                ->select(
                    'acts.*',
                    'payments.amount as payment_amount',

                    // Пациент
                    'patient_user.first_name as patient_first_name',
                    'patient_user.last_name  as patient_last_name',

                    // Доктор
                    'doctor_user.first_name  as doctor_first_name',
                    'doctor_user.last_name   as doctor_last_name',

                    // currency
                    'currencies.name as currency_name',
                )

                // --- пациент ---
                ->leftJoin("clinic_{$clinicId}.patients as patients", 'patients.id', '=', 'acts.patient_id')
                ->leftJoin("clinic_{$clinicId}.currencies as currencies", 'currencies.id', '=', 'acts.currency_id')
                ->leftJoin('core.users as patient_user', 'patient_user.id', '=', 'patients.user_id')

                // --- доктор ---
                ->leftJoin('core.users as doctor_user', 'doctor_user.id', '=', 'acts.doctor_id')
                ->leftJoin("clinic_{$clinicId}.payments as payments", 'payments.act_id', '=', 'acts.id')
                // --- Фільтр: тільки за сьогодні ---
//                ->whereDate('acts.act_date', today())
//                ->where('acts.id', 9626)
                ->orderBy('acts.created_at', 'DESC');


            if ($request->user()->roles[0]->name !== 'Admin') {
                $query->where('acts.filial_id', $filialId);
            }
            $acts = $query->paginate(20);

            return Inertia::render('Act/List', [
                'clinicData' => $clinic,
                'listData'   => $acts
            ]);
        });
    }




    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request): Response {
        return $this->withClinicSchema($request, function($clinicId) use ($request) {
            if (!$request->user()->canClinic('act-create')) {
                return Inertia::render('Act/List', ['error' => 'Insufficient permissions']);
            }
            $clinicData = $request->user()->clinicByFilial($clinicId);
            $filialId = $request->session()->get('filial_id');
            $typeData = array();

            $formData = new Act();
            $formData->act_date = now()->format('Y-m-d H:i:s');
            $formData->status = 'draft';
            $lastInvoiceNum = DB::table('acts')
                ->max('act_number');
            if (!$lastInvoiceNum) {
                $num = 1;
            } else {
                $maxNum = (explode('-', $lastInvoiceNum));
                if (intval($maxNum[1])) {
                    $num = intval($maxNum[1]);
                }
                ++$num;
            }
            $formData->act_number = date("dmy").'-'.$paddedNumber = str_pad($num, 7, '0', STR_PAD_LEFT);
            $patientsData = DB::table('patients')
                ->join('core.users', 'core.users.id', '=', 'patients.user_id')
                ->select('patients.id', 'users.first_name', 'users.last_name', 'users.email')
                ->orderBy('users.last_name')
                ->get();
            $customerData = $this->customerService->getEmploeeClinicFilialData($clinicId, $filialId);

            $visitsData = DB::table('schedulers as schedulers')
                ->leftJoin('patients as patients', 'patients.id', '=', 'schedulers.patient_id')
                ->leftJoin('core.users as patient_user', 'patient_user.id', '=', 'patients.user_id')
                ->select(
                    'schedulers.id', 'schedulers.patient_id', 'schedulers.doctor_id',
                    'schedulers.event_date', 'schedulers.event_time_from', 'schedulers.services',
                    DB::raw("CONCAT(schedulers.event_date, ' — ', COALESCE(patient_user.last_name, ''), ' ', COALESCE(patient_user.first_name, '')) as name")
                )
                ->where('schedulers.clinic_id', $clinicId)
                ->orderByDesc('schedulers.event_date')
                ->orderByDesc('schedulers.event_time_from')
                ->limit(100)
                ->get()

                ->map(function ($visit) {
                    $visit->services = json_decode($visit->services ?? '[]', true) ?: [];
                    return $visit;
                });

            if ($request->filled('visit_id')) {
                $visit = $visitsData->firstWhere('id', (int) $request->visit_id);
                if ($visit) {
                    $formData->visit_id = $visit->id;
                    $formData->patient_id = $visit->patient_id;
                    $formData->doctor_id = $visit->doctor_id;
                    $formData->act_date = trim($visit->event_date . ' ' . $visit->event_time_from);
                }
            }

            return Inertia::render('Act/Create', [
                'clinicData' => $clinicData,
                'formData' => $formData,
                'patientsData' => $patientsData,
                'customerData' => $customerData,
                'statusData' => Invoices::INVOICE_STATUSES,
                'visitsData' => $visitsData,
                'unitsData' => Unit::orderBy('name')->get(),
                'typeData' => $typeData,
            ]);
        });
    }

    public function edit(Request $request, $id) {
        return $this->withClinicSchema($request, function($clinicId) use ($request, $id) {
            if ($request->user()->can('act-edit')) {
                $clinicData = $request->user()->clinicByFilial($clinicId);
                $formData = Act::find($id);

                // Підтягуємо послуги та прив'язані до акта матеріали
                $rowData = ActItem::select('act_items.*', 'pricings.name as product')
                    ->leftJoin('pricings', 'pricings.id', '=', 'act_items.service_id')
                    ->where('act_id', $id)
                    ->get();

                // Збираємо назви матеріалів для виводу специфікації
                $materialIds = [];
                foreach ($rowData as $item) {
                    $components = is_string($item->components) ? json_decode($item->components, true) : ($item->components ?? []);
                    if (is_string($components)) $components = json_decode($components, true);

                    foreach ($components as $comp) {
                        if (!empty($comp['material_id'])) $materialIds[] = $comp['material_id'];
                    }
                }

                $materialMap = !empty($materialIds) ? DB::table('materials')
                    ->whereIn('id', array_unique($materialIds))
                    ->pluck('name', 'id')
                    ->toArray() : [];

                $rowData->each(function ($item) use ($materialMap) {
                    $components = is_string($item->components) ? json_decode($item->components, true) : ($item->components ?? []);
                    if (is_string($components)) $components = json_decode($components, true);

                    foreach ($components as &$comp) {
                        $mId = $comp['material_id'] ?? null;
                        if ($mId && isset($materialMap[$mId])) {
                            $comp['product'] = $materialMap[$mId];
                        }
                    }
                    $item->components = $components;
                });

                // Підтягуємо інформацію про пацієнта та лікаря для друкованої шапки
                $patient = DB::table('patients')
                    ->join('core.users', 'core.users.id', '=', 'patients.user_id')
                    ->where('patients.id', $formData->patient_id)
                    ->select('users.first_name', 'users.last_name', 'users.email')
                    ->first();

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

                // 🚀 Якщо акт проведений — показуємо View (Тільки читання / Друк)
                if ($formData->status === 'posted') {
                    return Inertia::render('Act/View', $props);
                }

                // Якщо ні — режим редагування
                $props['patientsData'] = DB::table('patients')
                    ->join('core.users', 'core.users.id', '=', 'patients.user_id')
                    ->select('users.first_name', 'users.last_name', 'patients.id')
                    ->orderBy('users.last_name')->get();

                $props['customerData'] = DB::table('core.clinic_user')
                    ->join('core.users', 'clinic_user.user_id', '=', 'users.id')
                    ->select('users.id', 'users.first_name', 'users.last_name')
                    ->where('clinic_user.clinic_id', $clinicId)->get();

                $props['statusData'] = Invoices::INVOICE_STATUSES;

                return Inertia::render('Act/Edit', $props);
            } else {
                return Inertia::render('Layouts/NoPermission', []);
            }
        });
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

                if (!$request->user()->can('act-edit')) {
                    abort(403, 'No permission');
                }

                $data = $request->validated();
                $payload = $data['payload'];

                $clinicId = (int) $clinicId;

                $filialId = (int) $request->session()
                    ->get('filial_id');

                $actId = isset($data['id'])
                    ? (int) $data['id']
                    : null;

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

    public function updateOld(Request $request)
    {
        return $this->withClinicSchema($request, function($clinicId) use ($request) {
            if (!$request->user()->can('act-edit')) {
                abort(403, 'No permission');
            }
            $data = $request->validate([
                'payload' => ['required', 'array'], // проверяем, что сам payload существует
                'payload.act_number' => ['required', 'string', 'max:50'],
                'payload.act_date' => ['required', 'date'],
                'payload.patient_id' => ['required', 'integer'],
                'payload.doctor_id' => ['nullable', 'integer'],
                'payload.visit_id' => ['nullable', 'integer'],
                'payload.status' => ['required', 'in:draft,posted,cancelled'],
                'payload.rows' => ['required', 'array', 'min:1'],
                'payload.rows.*.product_id' => ['nullable', 'integer'],
                'payload.rows.*.service_id' => ['nullable', 'integer'],
                'payload.rows.*.quantity' => ['required', 'numeric', 'gt:0'],
                'payload.rows.*.price' => ['required', 'numeric', 'min:0'],
                'payload.rows.*.total' => ['required', 'numeric', 'min:0'],
                'payload.rows.*.components' => ['present', 'array'],
                'payload.rows.*.components.*.material_id' => ['required', 'integer'],
                'payload.rows.*.components.*.quantity' => ['required', 'numeric', 'min:0'],
            ]);

            // После успешной валидации данные можно забрать через $data['payload']
            $validatedPayload = $data['payload'];
            $filialId = (int) $request->session()->get('filial_id');
            $storeId = DB::table('stores')->where('filial_id', $filialId)->value('id');
            if (!$storeId) {
                return back()->withErrors(['error' => 'Для поточного філіалу не знайдено склад']);
            }
            try {
                DB::transaction(function () use ($validatedPayload, $request, $filialId, $storeId, $clinicId) {
                    $act = $request->id
                        ? Act::whereKey($request->id)->lockForUpdate()->firstOrFail()
                        : new Act();

                    // Якщо акт вже існував, повертаємо попередні рухи назад і чистимо старі рядки
                    if ($act->exists) {

                        if ($act->status !== 'draft') {
                            throw \Illuminate\Validation\ValidationException::withMessages([
                                'error' => 'Редагувати можна лише чернетку акта.',
                            ]);
                        }

                        if (DB::table('store_movements')
                            ->where('document_type', 'act')
                            ->where('document_id', $act->id)
                            ->exists()) {

                            throw \Illuminate\Validation\ValidationException::withMessages([
                                'error' => 'Акт вже має складські рухи.',
                            ]);
                        }

                        ActItem::where('act_id', $act->id)->delete();
                    }

                    $act->act_number = $validatedPayload['act_number'];
                    $act->act_date = $validatedPayload['act_date'];
                    $act->patient_id = $validatedPayload['patient_id'];
                    $act->doctor_id = $validatedPayload['doctor_id'] ?? null;
                    $act->visit_id = $validatedPayload['visit_id'] ?? null;
                    $act->filial_id = $filialId;
                    $act->status = $validatedPayload['status'];
                    $act->total_amount = 0;
                    $act->save();

                    $totalAmount = 0.0;
                    $calculatedData = $this->calculateItemsFifoCost($storeId, $validatedPayload['rows']);
                    // 1. Спочатку створюємо всі рядки акта та їх компоненти
                    foreach ($validatedPayload['rows'] as $row) {
                        $serviceId = $row['service_id'] ?? $row['product_id'] ?? null;
                        if (!$serviceId) {
                            throw new \Exception('Не вказано послугу в рядку акта');
                        }

                        $components = $this->componentsWithMarkup($serviceId, $row['components']);
                        ActItem::create([
                            'act_id' => $act->id,
                            'service_id' => $serviceId,
                            'components' => json_encode($components),
                            'qty' => $row['quantity'],
                            'price' => $row['price'],
                            'total' => $row['total'],
                        ]);

                        // Попередній підрахунок суми для не-posted або як базовий
                        $totalAmount += (float) $row['total'];
                    }
//                    $totalAmount = $calculatedData['total_amount'];

                    // 2. Якщо акт проведений — викликаємо FIFO-функцію на ВСІЙ акт одразу у базі даних
                    if ($act->status === 'posted') {
                        // Функція тепер приймає склад і ID акта, а все інше бере з таблиць act_items
                        $this->applyActFifo($storeId, $act->id, $clinicId);

                        // Перераховуємо загальну суму акта на основі актуальних даних після FIFO
                        $totalAmount = (float) ActItem::where('act_id', $act->id)->sum('total');
                    }

                    $act->total_amount = round($totalAmount, 2);
                    $act->save();
                });

                return redirect()->route('act.index')->with('success', 'Акт успішно збережено');
            } catch (\Throwable $e) {
                report($e);
                return back()->withErrors(['error' => $e->getMessage()]);
            }
        });
    }



    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Invoice $invoice) {
        //
    }
}
