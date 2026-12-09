<?php

namespace App\Http\Controllers;

use App\Http\Requests\PatientUpdateRequest;
use App\Models\Clinic;
use App\Models\ClinicFilial;
use App\Models\Patient;
use App\Models\ActDocument;
use App\Models\Cabinet;
use App\Models\PatientDocument;
use App\Models\PriceCategory;
use App\Models\Pricing;
use App\Models\Scheduler;
use App\Models\Size;
use App\Models\User;
use App\Models\Store;
use App\Models\PatientTreatment;
use App\Models\VisitScheduleStatus;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Support\Facades\Storage;
use DateTime;
use App\Services\AuditLogService;
use App\Services\ClinicSchemaService;


class PatientController extends Controller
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
            $filialId = $request->session()->get('filial_id');
            $segment = $request->input('segment');

            $perPage = 50;
            $page = $request->input('page', 1);
            $offset = ($page - 1) * $perPage;

            // Fetch filtered patients with balance using the core function
            $results = DB::select("
                SELECT *, patient_id as id 
                FROM core.patients_with_balance_ordering(
                    p_schema       => :schema,
                    p_filial_id    => :filial_id,
                    p_patient_name => :patient_name,
                    p_phone        => :phone,
                    p_segment      => :segment,
                    p_limit        => :limit,
                    p_offset       => :offset
                )
            ", [
                'schema'       => "clinic_{$clinicId}",
                'filial_id'    => $filialId,
                'patient_name' => $request->search ?: null,
                'phone'        => $request->filterPhone ?: null,
                'segment'      => $segment ?: null,
                'limit'        => $perPage,
                'offset'       => $offset
            ]);


            // Calculate total count for pagination links
            $countQuery = DB::table('patients')
                ->leftJoin('core.users', 'core.users.id', '=', 'patients.user_id')
                ->leftJoin('patient_filial_user', 'patient_filial_user.user_id', '=', 'core.users.id')
                ->where('patient_filial_user.filial_id', $filialId);

            if ($request->filterName) {
                $countQuery->where('core.users.name', 'ILIKE', '%' . $request->filterName . '%');
            }
            if ($request->filterPhone) {
                $countQuery->whereIn('patients.id', function($q) use ($request) {
                    $q->select('patient_id')->from('phones')->where('phone', 'LIKE', '%' . $request->filterPhone . '%');
                });
            }
            $totalCount = $countQuery->count();

            $customerData = DB::table('core.clinic_user as cu')
                ->join('core.users as u', 'cu.user_id', '=', 'u.id')
                ->leftJoin("clinic_{$clinicId}.patients as pt", 'pt.user_id', '=', 'u.id')
                ->leftJoin("clinic_{$clinicId}.clinic_filial_user as pfu", function ($join) use ($filialId) {
                    $join->on('pfu.user_id', '=', 'u.id')
                        ->where('pfu.filial_id', $filialId);
                })
                ->leftJoin("clinic_{$clinicId}.roles as r", 'r.id', '=', 'pfu.role_id')
                ->where('cu.clinic_id', $clinicId)
                ->whereNull('pt.id') // 💥 вот ключевая строка
                ->select(
                    'u.id',
                    DB::raw("CONCAT(u.first_name, ' ', u.last_name) as name"),
                    'u.first_name',
                    'u.last_name',
                    'u.email',
                    'cu.avatar',
                    'pfu.color',
                    'pfu.avatar',
                    'r.name as role_name'
                )
                ->orderBy('u.last_name')
                ->get();
            

            $listData = new \Illuminate\Pagination\LengthAwarePaginator(
                $results,
                $totalCount,
                $perPage,
                $page,
                ['path' => $request->url(), 'query' => $request->query()]
            );
            $currency = $clinic->currency->symbol;

            return Inertia::render('Patient/List', [
                'clinicData' => $clinic,
                'listData' => $listData,
                'currency' => $currency,
                'customerData' => $customerData,
            ]);
        });
    }

    public function uploadDocuments(Request $request)
    {
        return $this->withClinicSchema($request, function($clinicId) use ($request) {
            $validated = $request->validate([
                'patient_id' => ['required', 'integer', 'exists:patients,id'],
                'category'   => ['required', 'string', 'in:photo,ct,xray,consent'],
                'tooth'      => ['nullable', 'string', 'max:50'],
                'note'       => ['nullable', 'string', 'max:255'],
                'files'      => ['required', 'array', 'min:1'],
                'files.*'    => ['file', 'max:51200', 'mimes:jpg,jpeg,png,pdf,dcm,dicom'], // 50 MB
            ]);

            $patientId = $validated['patient_id'];
            // Учитывая мультитенантность (если файлы раскладываются по клинике/тенанту):
            // $tenantPrefix = tenant('id') ?? auth()->user()->clinic_id;
            $baseDir = "patients/{$patientId}/documents/{$validated['category']}";

            foreach ($request->file('files') as $uploadedFile) {
                $path = $uploadedFile->store($baseDir, 'public');
                $now = now()->toDateTimeString();

                $rows[] = [
                    'patient_id'    => $patientId,
                    'category'      => $validated['category'],
                    'tooth'         => $validated['tooth'] ?? null,
                    'note'          => $validated['note'] ?? null,
                    'original_name' => $uploadedFile->getClientOriginalName(),
                    'disk'          => 'public',
                    'file_path'     => $path,
                    'mime_type'     => $uploadedFile->getClientMimeType(),
                    'size'          => $uploadedFile->getSize() ?? 0,
                    'uploaded_by'   => auth()->id(),
                    'created_at'    => $now,
                    'updated_at'    => $now,
                ];
            }
            if (!empty($rows)) {
                DB::table('patient_documents')->insert($rows);
            }

            return back()->with('success', 'Файли успішно завантажено');
        });

    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request) {
        return $this->withClinicSchema($request, function($clinicId) use ($request) {
            if (!$request->user()->canClinic('patient-create')) {
                return Inertia::render('Patient/List', ['error' => 'Insufficient permissions']);
            }

            // Получаем данные клиники для текущего филиала (аналогично методу edit)
            $clinicData = $request->user()->clinicByFilial($clinicId);

            // Получаем пользователей, связанных с этой клиникой/филиалом
            $customerData = DB::table('core.clinic_user as cu')
                ->join('core.users as u', 'cu.user_id', '=', 'u.id')
                ->where('cu.clinic_id', $clinicId)
                ->select('u.*', 'cu.avatar')
                ->orderBy('u.last_name')
                ->get();

            // Контакты (если они привязаны к схеме клиники или общие — поправь название таблицы при необходимости)
            $contactData = []; // Или ваш запрос к таблице контактов
            $contactTypeData = [
                [
                    'type' => 'phone',
                    'label' => 'Телефон',
                    'value' => 'phone',
                    'icon' => 'phone',
                ],
                [
                    'type' => 'telegram',
                    'label' => 'Telegram',
                    'value' => 'telegram', // или откуда берутся данные
                    'icon' => 'send',
                ],
                [
                    'type' => 'email',
                    'label' => 'Email',
                    'value' => 'email',
                    'icon' => 'mail',
                ],
                [
                    'type' => 'viber',
                    'label' => 'Viber',
                    'value' => 'viber',
                    'icon' => 'message-circle',
                ],
                [
                    'type' => 'whatsapp',
                    'label' => 'WhatsApp',
                    'value' => 'whatsapp',
                    'icon' => 'phone-call',
                ],
            ];

            // Пустой объект/массив для формы создания нового пациента
            $formData = [
                'id' => null,
                'name' => '',
                'first_name' => '',
                'last_name' => '',
                'email' => '',
                'inn' => '',
                'phone' => '',
                'medical_card_no' => '',
                'discount' => 0,
                'balance' => 0,
            ];

            return Inertia::render('Patient/Create', [
                'clinicData' => $clinicData,
                'contactData' => $contactData,
                'customerData' => $customerData,
                'contactTypeData' => $contactTypeData,
                'formData' => $formData,
            ]);
        });
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Request $request, $id) {
        
        return $this->withClinicSchema($request, function($clinicId) use ($request, $id) {
            if (!$request->user()->canClinic('patient-edit')) {
                return Inertia::render('PatientStatus/List', ['error' => 'Insufficient permissions']);
            }

            $clinicData = $request->user()->clinicByFilial($clinicId);
            $customerData = DB::table('core.clinic_user as cu')
                ->join('core.users as u', 'cu.user_id', '=', 'u.id')
                ->leftJoin("clinic_{$clinicId}.patients as pt", 'pt.user_id', '=', 'u.id')
                ->where('cu.clinic_id', $clinicId)
                ->whereNull('pt.id') // 💥 вот ключевая строка
                ->select(
                    'u.id',
                    'u.first_name',
                    'u.last_name',
                    'u.email',
                    'cu.avatar',
                    \DB::raw("CONCAT(u.first_name, ' ', u.last_name) as name")
                )
                ->orderBy('u.last_name')
                ->get();
            $statusesData = DB::table('patient_discount_statuses')
                ->select('patient_discount_statuses.*')
                ->orderBy('name')->get();
            
            $contactData = DB::table('phones')->where('patient_id', '=', $id)->get();
            $contactTypeData = [
                [
                    'type' => 'phone',
                    'label' => 'Телефон',
                    'value' => 'phone',
                    'icon' => 'phone',
                ],
                [
                    'type' => 'telegram',
                    'label' => 'Telegram',
                    'value' => 'telegram', // или откуда берутся данные
                    'icon' => 'send',
                ],
                [
                    'type' => 'email',
                    'label' => 'Email',
                    'value' => 'email',
                    'icon' => 'mail',
                ],
                [
                    'type' => 'viber',
                    'label' => 'Viber',
                    'value' => 'viber',
                    'icon' => 'message-circle',
                ],
                [
                    'type' => 'whatsapp',
                    'label' => 'WhatsApp',
                    'value' => 'whatsapp',
                    'icon' => 'phone-call',
                ],
            ];


            $formData = DB::selectOne("
                SELECT * FROM core.patient_base_info_full(
                    p_schema => :schema,
                    p_patient_id => :patient_id
                )
            ", [
                'schema' => "clinic_{$clinicId}",
                'patient_id' => $id
                ]);
            return Inertia::render('Patient/Edit', [
                'formData' => $formData,
                'customerData' => $customerData,
                'contactData' => $contactData,
                'contactTypeData' => $contactTypeData,
                'statusesData' => $statusesData
            ]);

        });
    }


    private function getClinicDoctors($clinicId, $filialId = null)
    {
        return DB::table('core.clinic_user as cu')
            ->join('core.users as u', 'cu.user_id', '=', 'u.id')
            ->leftJoin("clinic_{$clinicId}.patients as pt", 'pt.user_id', '=', 'u.id')
            ->leftJoin("clinic_{$clinicId}.clinic_filial_user as pfu", function ($join) use ($filialId) {
                $join->on('pfu.user_id', '=', 'u.id');
                if ($filialId) {
                    $join->where('pfu.filial_id', $filialId);
                }
            })
            ->leftJoin("clinic_{$clinicId}.roles as r", 'r.id', '=', 'pfu.role_id')
            ->where('cu.clinic_id', $clinicId)
            ->whereNull('pt.id')
            ->select([
                'u.id',
                'u.first_name',
                'u.last_name',
                'u.email',
                'cu.avatar',
                'r.name as role_name',
            ])
            ->orderBy('u.last_name')
            ->orderBy('u.first_name')
            ->get()
            ->unique('id')
            ->values();
    }

    public function daySlots(Request $request, $id)
    {
        return $this->withClinicSchema($request, function ($clinicId) use ($request, $id) {
            $validated = $request->validate([
                'date' => ['required', 'date_format:Y-m-d'],
                'doctor_id' => ['required', 'integer'],
                'cabinet_id' => ['required', 'integer'],
                'duration' => ['nullable', 'integer', 'min:15', 'max:480'],
            ]);

            $date = $validated['date'];
            $doctorId = (int) $validated['doctor_id'];
            $cabinetId = (int) $validated['cabinet_id'];
            $duration = (int) ($validated['duration'] ?? 45);
            $filialId = $request->session()->get('filial_id');

            $cancelledStatuses = ['cancelled', 'canceled', 'no_show', 'cancel'];

            $events = DB::table('schedulers')
                ->leftJoin("clinic_{$clinicId}.cabinets as ct", 'ct.id', '=', 'schedulers.cabinet_id')
                ->leftJoin("clinic_{$clinicId}.patients as pt", 'pt.id', '=', 'schedulers.patient_id')
                ->leftJoin('core.users as up', 'up.id', '=', 'pt.user_id')
                ->leftJoin('core.users as ud', 'ud.id', '=', 'schedulers.doctor_id')
                ->whereDate('schedulers.event_date', $date)
                ->when($filialId, fn($q) => $q->where(function ($sub) use ($filialId) {
                    $sub->where('schedulers.filial_id', $filialId)
                        ->orWhereNull('schedulers.filial_id');
                }))
                ->where(function ($q) use ($doctorId, $cabinetId) {
                    $q->where('schedulers.doctor_id', $doctorId)
                        ->orWhere('schedulers.cabinet_id', $cabinetId);
                })
                ->select([
                    'schedulers.id',
                    'schedulers.title',
                    'schedulers.doctor_id',
                    'schedulers.cabinet_id',
                    'schedulers.patient_id',
                    'schedulers.event_time_from',
                    'schedulers.event_time_to',
                    'schedulers.status_name',
                    'schedulers.plan_id',
                    'schedulers.stage_id',
                    'ct.name as cabinet_name',
                    'ud.first_name as doctor_first_name',
                    'ud.last_name as doctor_last_name',
                    'up.first_name as patient_first_name',
                    'up.last_name as patient_last_name',
                ])
                ->orderBy('schedulers.event_time_from')
                ->get();

            $toMinutes = function ($timeStr) {
                if (!$timeStr) return null;
                if (!preg_match('/^(\d{1,2}):(\d{2})/', trim((string) $timeStr), $m)) return null;
                return ((int) $m[1]) * 60 + ((int) $m[2]);
            };

            $toClock = function ($mins) {
                $h = str_pad((string) floor($mins / 60), 2, '0', STR_PAD_LEFT);
                $m = str_pad((string) ($mins % 60), 2, '0', STR_PAD_LEFT);
                return "{$h}:{$m}";
            };

            $busyIntervals = [];
            foreach ($events as $ev) {
                $statusKey = strtolower((string) $ev->status_name);
                if (in_array($statusKey, $cancelledStatuses, true)) {
                    continue;
                }

                $start = $toMinutes($ev->event_time_from);
                if ($start === null) continue;

                $end = $toMinutes($ev->event_time_to);
                if ($end === null || $end <= $start) {
                    $end = $start + 30;
                }

                $isSameDoctor = (int) $ev->doctor_id === $doctorId;
                $isSameCabinet = (int) $ev->cabinet_id === $cabinetId;
                $isCurrentPatient = (int) $ev->patient_id === (int) $id;

                $reason = match (true) {
                    $isCurrentPatient => 'Поточний пацієнт',
                    $isSameDoctor && $isSameCabinet => 'Зайнято (лікар і кабінет)',
                    $isSameDoctor => 'Лікар зайнятий',
                    default => 'Зайнято кабінет',
                };

                $busyIntervals[] = [
                    'id' => $ev->id,
                    'from' => $toClock($start),
                    'to' => $toClock($end),
                    'start_min' => $start,
                    'end_min' => $end,
                    'reason' => $reason,
                    'title' => $ev->title,
                    'is_current_patient' => $isCurrentPatient,
                ];
            }

            // Робочий день 09:00–19:00, крок 15 хв
            $workStart = 9 * 60;
            $workEnd = 19 * 60;
            $step = 15;
            $freeSlots = [];

            for ($t = $workStart; $t + $duration <= $workEnd; $t += $step) {
                $slotEnd = $t + $duration;
                $hasConflict = false;

                foreach ($busyIntervals as $b) {
                    if ($t < $b['end_min'] && $slotEnd > $b['start_min']) {
                        $hasConflict = true;
                        break;
                    }
                }

                if (!$hasConflict) {
                    $freeSlots[] = [
                        'time_from' => $toClock($t),
                        'time_to' => $toClock($slotEnd),
                        'duration' => $duration,
                    ];
                }
            }

            return response()->json([
                'date' => $date,
                'doctor_id' => $doctorId,
                'cabinet_id' => $cabinetId,
                'duration' => $duration,
                'work_hours' => ['from' => '09:00', 'to' => '19:00'],
                'free_slots' => $freeSlots,
                'busy_intervals' => $busyIntervals,
            ]);
        });
    }

    public function storeQuickVisit(Request $request, $id)
    {
        return $this->withClinicSchema($request, function ($clinicId) use ($request, $id) {
            $validated = $request->validate([
                'event_date' => ['required', 'date_format:Y-m-d'],
                'event_time_from' => ['required', 'string', 'max:10'],
                'event_time_to' => ['required', 'string', 'max:10'],
                'doctor_id' => ['required', 'integer'],
                'cabinet_id' => ['required', 'integer'],
                'plan_id' => ['nullable', 'integer'],
                'stage_id' => ['nullable', 'integer'],
                'title' => ['nullable', 'string', 'max:255'],
                'description' => ['nullable', 'string', 'max:2000'],
                'services' => ['nullable', 'array'],
                'total_price' => ['nullable', 'numeric', 'min:0'],
            ]);

            $filialId = $request->session()->get('filial_id');
            $servicesList = $validated['services'] ?? [];
            $totalPrice = isset($validated['total_price'])
                ? (float) $validated['total_price']
                : (float) collect($servicesList)->sum(fn($s) => (float) ($s['total_price'] ?? $s['price'] ?? 0));

            $linkParts = array_filter([
                !empty($validated['plan_id']) ? 'План #' . $validated['plan_id'] : null,
                !empty($validated['stage_id']) ? 'Етап #' . $validated['stage_id'] : null,
            ]);

            $descriptionParts = array_filter([
                !empty($linkParts) ? implode(', ', $linkParts) : null,
                $validated['description'] ?? null,
            ]);

            Scheduler::create([
                'title' => $validated['title'] ?: 'Візит пацієнта',
                'doctor_id' => (int) $validated['doctor_id'],
                'patient_id' => (int) $id,
                'cabinet_id' => (int) $validated['cabinet_id'],
                'event_date' => $validated['event_date'],
                'event_time_from' => strlen($validated['event_time_from']) === 5
                    ? $validated['event_time_from'] . ':00'
                    : $validated['event_time_from'],
                'event_time_to' => strlen($validated['event_time_to']) === 5
                    ? $validated['event_time_to'] . ':00'
                    : $validated['event_time_to'],
                'description' => !empty($descriptionParts) ? implode(' — ', $descriptionParts) : null,
                'status_name' => 'planned',
                'status_color' => '#3B82F6',
                'services' => !empty($servicesList) ? json_encode($servicesList) : null,
                'total_price' => $totalPrice,
                'plan_id' => $validated['plan_id'],
                'stage_id' => $validated['stage_id']
            ]);

            return back()->with('success', 'Візит створено у розкладі');
        });
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(PatientUpdateRequest $request) {
        return $this->withClinicSchema($request, function($clinicId) use ($request) {
            if (!$request->user()->canClinic('patient-edit')) {
                return Inertia::render('PatientStatus/List', ['error' => 'Insufficient permissions']);
            }
            $clinicData = Clinic::where('id', session('clinic_id'))->first();
            $isNew = false;
            $patientId = $request->patient_id;

            if ($patientId)
                $patient = Patient::find($patientId);
            else {
                $patient = new Patient();
                $isNew = true;
            }
//            dd($request->all());exit;
            $patient->fill($request->validated());
            $patient->save();

            $user = User::find($patient->user_id);
            if($request->has('first_name')) $user->first_name = $request->first_name;
            if($request->has('last_name')) $user->last_name = $request->last_name;
            $user->save();
            
            // connect patient with filial
            if ($isNew) {
                $patientRoleId = DB::table('roles')->where('name', 'patient')->value('id');
                DB::table('clinic_filial_user')->insert(
                    [
                        'user_id' => $patient->user_id,
                        'filial_id' => $request->session()->get('filial_id'),
                        'clinic_id' => $clinicId,
                        'role_id' => $patientRoleId ?? 6 // Default to patient role id from seeder if not found
                    ]
                );
            }

            if ($request->file) {
                $fileName = 'Patient'.$patient->id.'.'.$request->file->extension();  
                $patient->avatar = $fileName;
                $patient->save();
                $request->file->move(public_path('uploads/patients'), $fileName);
            }
            if ($isNew) {
                return Redirect::route('patient.cliniccard', ['id' => $patient->id]);
            } else {
                $backUrl = $request->input('return_url') ?? route('patient.index');
                return redirect()->to($backUrl);
//                $backUrl = session('back_to_list_url', route('patient.index'));
//                session()->forget('back_to_list_url'); // Очищаем за собой
//
//                return redirect()->to($backUrl);
            }
        });
    }

    public function createTreatment(Request $request)
    {
        return $this->withClinicSchema($request, function ($clinicId) use ($request) {
            if (!$request->user()->canClinic('patient-edit')) {
                return Inertia::render('Customer/List', ['error' => 'Insufficient permissions']);
            }
            // 1. Якщо створюємо сам Етап лікування (папку)
//            if ($request->type === 'stage') {
//                $stage = new PatientTreatment();
//                $stage->user_id = $request->user_id;
//                $stage->stage_name = $request->stage_name ?: 'Етап лікування (' . date('d.m.Y') . ')';
//                $stage->type = 'stage';
//                $stage->treatment_date = $request->treatment_date ?: date('Y-m-d');
//                $stage->diagnosis = '';
//                $stage->save();
//
//                return Redirect::back();
//            }

            // 2. Визначаємо, до якого етапу прикріпити документ (formula / perio / psr)
//            $stageId = $request->stage_id;

            // Якщо лікар ввів назву нового етапу і одразу натиснув "+ Періо карта" — створюємо цей етап автоматично
//            if (!$stageId && $request->filled('stage_name')) {
//                $newStage = new PatientTreatment();
//                $newStage->user_id = $request->user_id;
//                $newStage->stage_name = $request->stage_name;
//                $newStage->type = 'stage';
//                $newStage->treatment_date = date('Y-m-d');
//                $newStage->diagnosis = '';
//                $newStage->save();
//
//                $stageId = $newStage->id;
//            }

            // Якщо нічого не вводили — беремо останній створений етап пацієнта (якщо він є)
//            if (!$stageId) {
//                $stageId = PatientTreatment::where('user_id', $request->user_id)
//                    ->where('type', 'stage')
//                    ->latest('id')
//                    ->value('id');
//            }

            // 3. Створюємо сам документ (formula / perio / psr)
            $patientTreatment = new PatientTreatment();
            $patientTreatment->patient_id = $request->user_id;
            $patientTreatment->type = $request->type;
            if ($request->type === 'formula') {
                $patientTreatment->formula_type = 'adult';
            }
            $patientTreatment->treatment_date = $request->treatment_date ?: date('Y-m-d');
            $patientTreatment->diagnosis = $request->diagnosis ?: '';
            $patientTreatment->save();
            if ($request->type === 'formula') {
                return Redirect::route('patient.formula.edit', ['id' => $patientTreatment->id]);
            } elseif ($request->type === 'perio') {
                return Redirect::route('patient.perio.edit', ['id' => $patientTreatment->id]);
            } elseif ($request->type === 'psr') {
                return Redirect::route('patient.psr.edit', ['id' => $patientTreatment->id]);
            }

            return Redirect::back();
        });
    }

    public function createTreatmentOld(Request $request) {

        return $this->withClinicSchema($request, function($clinicId) use ($request) {
            // Проверка прав
            if (!$request->user()->canClinic('patient-edit')) {
                return Inertia::render('Customer/List', ['error' => 'Insufficient permissions']);
            }
            // dd($request->all());exit;

            $patientTreatment = new PatientTreatment();
            $patientTreatment->user_id = $request->user_id;
            $patientTreatment->stage_name = $request->stage_name;
            $patientTreatment->type = $request->type;
            $patientTreatment->treatment_date = $request->treatment_date ?: date('Y-m-d');
            $patientTreatment->diagnosis = $request->diagnosis ?: '';
            // $patientTreatment->doctor_id = $request->doctor_id;
            // $patientTreatment->assistant_id = $request->assistant_id;
            // $patientTreatment->anamnesis = $request->anamnesis;
            // $patientTreatment->complaints = $request->complaints;
            // $patientTreatment->objective_status = $request->objective_status;
            // $patientTreatment->treatment_plan = $request->treatment_plan;
            // $patientTreatment->treatment_result = $request->treatment_result;
            // $patientTreatment->fill($request->all());
            $patientTreatment->save();

            $patientData = Patient::withUser()->where('patients.id', '=', $request->user_id)->first();

            $clinicData = $request->user()->clinicByFilial($clinicId);

            if ($request->type === 'formula') {
                return Redirect::route('patient.formula.edit', ['id' => $patientTreatment->id]);
            } else if ($request->type === 'perio') {
                return Redirect::route('patient.perio.edit', ['id' => $patientTreatment->id]);
            } else if ($request->type === 'psr') {
                return Redirect::route('patient.psr.edit', ['id' => $patientTreatment->id]);
            } else if ($request->type === 'stage') {
                $patientTreatment->type = 'stage';
            }
        });
    }

    public function generateCategories($categories, &$arrCat, $level) {
        foreach ($categories as $category) {
            $category->level = $level;
            $category->producerName = $category->producer();
            $arrCat[] = $category;
            // if (count($category->children) > 0) {
            //     $this->generateCategories($category->children, $arrCat, ($level+1));
            // }
        }

        return $arrCat;
    }


    public function updateAct(Request $request) {
        $clinicData = Clinic::where('user_id', '=', $request->user()->id)->first();
        $schedule = Scheduler::find($request->schedule_id);

        $doc = new ActDocument();
        $date = new DateTime();
        $doc->doc_number = date("dmyHis");
        $doc->doc_date = $date->format('Y-m-d H:i:s');;
        $doc->clinic_id = $clinicData->id;
        $doc->filial_id = $request->session()->get('filial_id');
        $doc->doctor_id = $schedule->doctor_id;
        $doc->patient_id = $schedule->patient_id;
        $doc->schedule_id = $schedule->id;
        $doc->currency_id = $clinicData->currency->id;
        $doc->services = json_encode($request->services);
        $doc->discount = $request->discount;
        $doc->total = $request->total;
        $doc->total_with_discount = $request->total_with_discount;
        $doc->save();

        $schedule->services = json_encode($request->services);
        $schedule->save();

        return redirect()->route('patient.view', ['id' => $schedule->patient_id]);
    }

    public function view(Request $request, $id, $scheduleId = '')
    {
        return $this->withClinicSchema($request, function ($clinicId) use ($request, $id, $scheduleId) {
            $clinicData = $request->user()->clinicByFilial($clinicId);
            $patientData = Patient::withUser()
                ->where('patients.id', '=', $id)
                ->leftJoin('patient_discount_statuses', 'patient_discount_statuses.id', '=', 'patients.patient_status_id')
                ->leftJoin('phones', function ($join) {
                    $join->on('phones.patient_id', '=', 'patients.id')
                        ->where('phones.is_primary', '=', true);
                })
                ->addSelect('patient_discount_statuses.name as discountStatus', 'phones.phone as primary_phone')
                ->first();

            $categories = PriceCategory::get();
            $arrServices = [];
            foreach ($categories as $category) {
                $arrServices[$category->id] = Pricing::where('category_id', '=', $category->id)->orderBy('name')->get();
            }
            $arrCat = [];
            $tree = $this->generateCategories($categories, $arrCat, 0);
            $type = $request->get('type');
            $actData = [];
            $visitsData = Scheduler::query()
                ->where('schedulers.patient_id', $patientData->id)
                ->leftJoin("clinic_{$clinicId}.cabinets as ct", 'ct.id', '=', 'schedulers.cabinet_id')
                ->leftJoin('core.users as ud', 'ud.id', '=', 'schedulers.doctor_id')
                ->select([
                    'schedulers.id',
                    'schedulers.title',
                    'schedulers.services',
                    'schedulers.total_price',
                    'schedulers.doctor_id',
                    'schedulers.patient_id',
                    'schedulers.cabinet_id',
                    'schedulers.event_date',
                    'schedulers.event_time_from',
                    'schedulers.event_time_to',
                    'schedulers.status_color',
                    'schedulers.status_name',
                    'schedulers.plan_id',
                    'schedulers.stage_id',
                    'ud.first_name AS doctor_first_name',
                    'ud.last_name AS doctor_last_name',
                    'ct.name AS cabinet_name',
                ])
                ->orderByDesc('schedulers.event_date')
                ->orderByDesc('schedulers.event_time_from')
                ->get()
                ->map(function ($visit) {
                    $services = is_array($visit->services)
                        ? $visit->services
                        : (json_decode($visit->services ?? '[]', true) ?: []);

                    $visit->services_list = $services;
                    $visit->services_duration_minutes = collect($services)->sum(function ($srv) {
                        return (float) ($srv['duration'] ?? 0) * max(1, (int) ($srv['qty'] ?? 1));
                    });
                    $visit->computed_total_price = !is_null($visit->total_price)
                        ? (float) $visit->total_price
                        : collect($services)->sum(function ($srv) {
                            return (float) ($srv['total_price'] ?? ((float) ($srv['price'] ?? 0) * max(1, (int) ($srv['qty'] ?? 1))));
                        });

                    return $visit;
                });
            $visitStatuses = VisitScheduleStatus::all();
            $documentsData = PatientDocument::where('patient_id', $patientData->id)->get();
            $allTreatmentData = PatientTreatment::where('patient_id', '=', $id)
                ->orderBy('created_at', 'desc')
                ->get();

            // Плани лікування пацієнта + етапи + позиції
            $plans = DB::table('treatment_plans')
                ->leftJoin('core.users as lead_doctors', 'treatment_plans.lead_doctor_id', '=', 'lead_doctors.id')
                ->where('treatment_plans.patient_id', $id)
                ->select([
                    'treatment_plans.*',
                    'lead_doctors.name as lead_doctor_name',
                    'lead_doctors.first_name as lead_doctor_first_name',
                    'lead_doctors.last_name as lead_doctor_last_name',
                    'lead_doctors.email as lead_doctor_email',
                ])
                ->orderByDesc('treatment_plans.created_at')
                ->orderByDesc('treatment_plans.id')
                ->get();

            // 1. Собираем все ID из attached_treatment_data_ids и attached_document_ids всех планов
            $allTreatmentIds = $plans
                ->flatMap(function ($plan) {
                    $raw = $plan->attached_treatment_data_ids ?? [];
                    $ids = is_string($raw) ? json_decode($raw, true) : (array) $raw;
                    return is_array($ids) ? $ids : [];
                })
                ->filter(fn($val) => is_numeric($val))
                ->map(fn($val) => (int) $val)
                ->unique()
                ->values()
                ->all();

            $allDocumentIds = $plans
                ->flatMap(function ($plan) {
                    $raw = $plan->attached_document_ids ?? [];
                    $ids = is_string($raw) ? json_decode($raw, true) : (array) $raw;
                    return is_array($ids) ? $ids : [];
                })
                ->filter(fn($val) => is_numeric($val))
                ->map(fn($val) => (int) $val)
                ->unique()
                ->values()
                ->all();

            // 2. Одним запросом тянем записи из patient_treatments и patient_documents
            $treatmentsById = collect();
            if (!empty($allTreatmentIds)) {
                $treatmentsById = DB::table('patient_treatments')
                    ->whereIn('id', $allTreatmentIds)
                    ->select([
                        'id',
                        'stage_name',
                        'type',
                        'treatment_date',
                    ])
                    ->get()
                    ->keyBy('id');
            }

            $documentsById = collect();
            if (!empty($allDocumentIds)) {
                $documentsById = DB::table('patient_documents')
                    ->whereIn('id', $allDocumentIds)
                    ->select([
                        'id',
                        'category',
                        'tooth',
                        'note',
                        'original_name',
                        'disk',
                        'file_path',
                        'mime_type',
                        'created_at',
                    ])
                    ->get()
                    ->keyBy('id')
                    ->map(function ($doc) {
                        $disk = $doc->disk ?: 'public';
                        $url = $doc->file_path ? \Illuminate\Support\Facades\Storage::disk($disk)->url($doc->file_path) : null;
                        $isImage = is_string($doc->mime_type) && str_starts_with($doc->mime_type, 'image/');

                        return [
                            'id' => (int) $doc->id,
                            'category' => $doc->category,
                            'tooth' => $doc->tooth,
                            'note' => $doc->note,
                            'original_name' => $doc->original_name,
                            'mime_type' => $doc->mime_type,
                            'is_image' => $isImage,
                            'url' => $url,
                            'created_at' => $doc->created_at,
                        ];
                    });
            }

            $planIds = $plans->pluck('id')->all();

            $stages = !empty($planIds)
                ? DB::table('treatment_plan_stages')
                    ->whereIn('plan_id', $planIds)
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->get()
                : collect();

            $stageIds = $stages->pluck('id')->all();

            $items = !empty($stageIds)
                ? DB::table('treatment_plan_items')
                    ->whereIn('stage_id', $stageIds)
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->get()
                : collect();

            $itemsByStage = $items->groupBy('stage_id');
            $stagesByPlan = $stages->groupBy('plan_id');

            $treatmentPlans = $plans->map(function ($plan) use ($stagesByPlan, $itemsByStage, $treatmentsById, $documentsById) {
                $planStages = ($stagesByPlan->get($plan->id) ?? collect())->map(function ($stage) use ($itemsByStage) {
                    $stageItems = ($itemsByStage->get($stage->id) ?? collect())->values();

                    $teeth = $stageItems
                        ->pluck('tooth_code')
                        ->filter()
                        ->flatMap(fn ($code) => array_map('trim', explode(',', (string) $code)))
                        ->filter()
                        ->unique()
                        ->values()
                        ->all();

                    $stageTotal = round((float) $stageItems->sum(fn ($row) => (float) $row->total_price), 2);

                    return [
                        'id' => $stage->id,
                        'plan_id' => $stage->plan_id,
                        'sort_order' => $stage->sort_order,
                        'title' => $stage->title,
                        'description' => $stage->description,
                        'status' => $stage->status,
                        'planned_date' => $stage->planned_date,
                        'teeth' => $teeth,
                        'total_amount' => $stageTotal,
                        'items' => $stageItems->map(fn ($item) => [
                            'id' => $item->id,
                            'stage_id' => $item->stage_id,
                            'sort_order' => $item->sort_order,
                            'target_type' => $item->target_type,
                            'tooth_code' => $item->tooth_code,
                            'diagnosis_code' => $item->diagnosis_code,
                            'diagnosis_label' => $item->diagnosis_label,
                            'service_id' => $item->service_id,
                            'service_name' => $item->service_name,
                            'quantity' => (int) $item->quantity,
                            'unit_label' => $item->unit_label,
                            'unit_price' => (float) $item->unit_price,
                            'discount_percent' => (float) $item->discount_percent,
                            'total_price' => (float) $item->total_price,
                            'is_completed' => (bool) $item->is_completed,
                        ])->all(),
                    ];
                })->values();

                $attachedTreatmentDataIds = is_string($plan->attached_treatment_data_ids)
                    ? (json_decode($plan->attached_treatment_data_ids, true) ?? [])
                    : (array) ($plan->attached_treatment_data_ids ?? []);
                $attachedTreatmentDataIds = array_values(array_map('intval', $attachedTreatmentDataIds));

                $attachedDocumentIds = is_string($plan->attached_document_ids)
                    ? (json_decode($plan->attached_document_ids, true) ?? [])
                    : (array) ($plan->attached_document_ids ?? []);
                $attachedDocumentIds = array_values(array_map('intval', $attachedDocumentIds));

                $attachedTreatmentRecords = collect($attachedTreatmentDataIds)
                    ->map(fn($tid) => $treatmentsById->get($tid))
                    ->filter()
                    ->values()
                    ->all();

                $attachedDocuments = collect($attachedDocumentIds)
                    ->map(fn($did) => $documentsById->get($did))
                    ->filter()
                    ->values()
                    ->all();

                $totalAmount = round((float) $planStages->sum('total_amount'), 2);

                return [
                    'id' => $plan->id,
                    'patient_id' => $plan->patient_id,
                    'curator_id' => $plan->curator_id,
                    'lead_doctor_id' => $plan->lead_doctor_id,
                    'lead_doctor_first_name' => $plan->lead_doctor_first_name,
                    'lead_doctor_last_name' => $plan->lead_doctor_last_name,
                    'title' => $plan->title,
                    'plan_variant' => $plan->plan_variant,
                    'status' => $plan->status,
                    'estimated_duration' => $plan->estimated_duration,
                    'notes' => $plan->notes,
                    'source_formula_treatment_id' => $plan->source_formula_treatment_id,
                    'attached_treatment_data_ids' => $attachedTreatmentDataIds,
                    'attached_document_ids' => $attachedDocumentIds,
                    'attached_treatment_records' => $attachedTreatmentRecords,
                    'attached_documents' => $attachedDocuments,
                    'total_amount' => $totalAmount,
                    'created_at' => $plan->created_at,
                    'stages' => $planStages->all(),
                ];
            })->values()->all();

            $filialId = $request->session()->get('filial_id');
            $doctorsData = $this->getClinicDoctors($clinicId, $filialId);
            $cabinetsData = DB::table('cabinets')->orderBy('name')->get();

            $commonProps = [
                'patientData' => $patientData,
                'typeTab' => $type,
                'clinicData' => $clinicData,
                'currency' => $clinicData->currency->symbol,
                'discountStatus' => $patientData->discountStatus ? $patientData->discountStatus->name : '',
                'discountValue' => $patientData->discountStatus ? $patientData->discountStatus->discount : 0,
                'priceCategories' => $categories,
                'services' => $arrServices,
                'tree' => $tree,
                'scheduleId' => $scheduleId,
                'actData' => $actData,
                'visitsData' => $visitsData,
                'documentsData' => $documentsData,
                'treatmentPlans' => $treatmentPlans,
                'visitStatuses' => $visitStatuses,
                'filialId' => $filialId,
                'doctorsData' => $doctorsData,
                'cabinetsData' => $cabinetsData,
            ];

            if ($scheduleId) {
                $quickActData = Scheduler::where('id', '=', $scheduleId)->get();

                return Inertia::render('Patient/View', array_merge($commonProps, [
                    'treatmentData' => [],
                    'quickActData' => $quickActData[0] ?? null,
                ]));
            }

            return Inertia::render('Patient/View', array_merge($commonProps, [
                'treatmentData' => $allTreatmentData,
                'quickActData' => [],
            ]));
        });
    }

    public function viewOld(Request $request, $id, $scheduleId = '')
    {
        return $this->withClinicSchema($request, function ($clinicId) use ($request, $id, $scheduleId) {
            $clinicData = $request->user()->clinicByFilial($clinicId);
            $patientData = Patient::withUser()
                ->where('patients.id', '=', $id)
                ->leftJoin('patient_discount_statuses', 'patient_discount_statuses.id', '=', 'patients.patient_status_id')
                ->leftJoin('phones', function ($join) {
                    $join->on('phones.patient_id', '=', 'patients.id')
                        ->where('phones.is_primary', '=', true);
                })
                ->addSelect('patient_discount_statuses.name as discountStatus', 'phones.phone as primary_phone')
                ->first();

            $categories = PriceCategory::get();
            $arrServices = [];
            foreach ($categories as $category) {
                $arrServices[$category->id] = Pricing::where('category_id', '=', $category->id)->orderBy('name')->get();
            }
            $arrCat = [];
            $tree = $this->generateCategories($categories, $arrCat, 0);
            $type = $request->get('type');
            $actData = [];
            $visitsData = Scheduler::where('patient_id', $patientData->id)->get();
            $documentsData = PatientDocument::where('patient_id', $patientData->id)->get();
            $allTreatmentData = PatientTreatment::where('patient_id', '=', $id)
                ->orderBy('created_at', 'desc')
                ->get();

            // Плани лікування пацієнта + етапи + позиції
            $plans = DB::table('treatment_plans')
                ->leftJoin('core.users as lead_doctors', 'treatment_plans.lead_doctor_id', '=', 'lead_doctors.id')
                ->where('treatment_plans.patient_id', $id)
                ->select([
                    'treatment_plans.*',
                    'lead_doctors.name as lead_doctor_name',
                    'lead_doctors.first_name as lead_doctor_first_name',
                    'lead_doctors.last_name as lead_doctor_last_name',
                    'lead_doctors.email as lead_doctor_email',
                ])
                ->orderByDesc('treatment_plans.created_at')
                ->orderByDesc('treatment_plans.id')
                ->get();


            // 1. Собираем все ID из attached_treatment_data_ids всех планов
            $allTreatmentIds = $plans
                ->flatMap(function ($plan) {
                    $raw = $plan->attached_treatment_data_ids ?? [];
                    $ids = is_string($raw) ? json_decode($raw, true) : (array) $raw;
                    return is_array($ids) ? $ids : [];
                })
                ->filter(fn($val) => is_numeric($val))
                ->map(fn($val) => (int) $val)
                ->unique()
                ->values()
                ->all();

            // 2. Одним запросом тянем нужные поля и id из patient_treatments
            $treatmentsById = collect();
            if (!empty($allTreatmentIds)) {
                $treatmentsById = DB::table('patient_treatments')
                    ->whereIn('id', $allTreatmentIds)
                    ->select([
                        'id',
                        'stage_name',
                        'type',
                        'treatment_date',
                    ])
                    ->get()
                    ->keyBy('id');
            }


            $planIds = $plans->pluck('id')->all();

            $stages = !empty($planIds)
                ? DB::table('treatment_plan_stages')
                    ->whereIn('plan_id', $planIds)
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->get()
                : collect();

            $stageIds = $stages->pluck('id')->all();

            $items = !empty($stageIds)
                ? DB::table('treatment_plan_items')
                    ->whereIn('stage_id', $stageIds)
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->get()
                : collect();

            $itemsByStage = $items->groupBy('stage_id');
            $stagesByPlan = $stages->groupBy('plan_id');
            $treatmentPlans = $plans->map(function ($plan) use ($stagesByPlan, $itemsByStage) {
                $planStages = ($stagesByPlan->get($plan->id) ?? collect())->map(function ($stage) use ($itemsByStage) {
                    $stageItems = ($itemsByStage->get($stage->id) ?? collect())->values();

                    $teeth = $stageItems
                        ->pluck('tooth_code')
                        ->filter()
                        ->flatMap(fn ($code) => array_map('trim', explode(',', (string) $code)))
                        ->filter()
                        ->unique()
                        ->values()
                        ->all();

                    $stageTotal = round((float) $stageItems->sum(fn ($row) => (float) $row->total_price), 2);

                    return [
                        'id' => $stage->id,
                        'plan_id' => $stage->plan_id,
                        'sort_order' => $stage->sort_order,
                        'title' => $stage->title,
                        'description' => $stage->description,
                        'status' => $stage->status,
                        'planned_date' => $stage->planned_date,
                        'teeth' => $teeth,
                        'total_amount' => $stageTotal,
                        'items' => $stageItems->map(fn ($item) => [
                            'id' => $item->id,
                            'stage_id' => $item->stage_id,
                            'sort_order' => $item->sort_order,
                            'target_type' => $item->target_type,
                            'tooth_code' => $item->tooth_code,
                            'diagnosis_code' => $item->diagnosis_code,
                            'diagnosis_label' => $item->diagnosis_label,
                            'service_id' => $item->service_id,
                            'service_name' => $item->service_name,
                            'quantity' => (int) $item->quantity,
                            'unit_label' => $item->unit_label,
                            'unit_price' => (float) $item->unit_price,
                            'discount_percent' => (float) $item->discount_percent,
                            'total_price' => (float) $item->total_price,
                            'is_completed' => (bool) $item->is_completed,
                        ])->all(),
                    ];
                })->values();

                $attachedTreatmentDataIds = is_string($plan->attached_treatment_data_ids)
                    ? (json_decode($plan->attached_treatment_data_ids, true) ?? [])
                    : (array) ($plan->attached_treatment_data_ids ?? []);

                $attachedDocumentIds = is_string($plan->attached_document_ids)
                    ? (json_decode($plan->attached_document_ids, true) ?? [])
                    : (array) ($plan->attached_document_ids ?? []);

                $totalAmount = round((float) $planStages->sum('total_amount'), 2);

                return [
                    'id' => $plan->id,
                    'patient_id' => $plan->patient_id,
                    'curator_id' => $plan->curator_id,
                    'lead_doctor_id' => $plan->lead_doctor_id,
                    'lead_doctor_first_name' => $plan->lead_doctor_first_name,
                    'lead_doctor_last_name' => $plan->lead_doctor_last_name,
                    'title' => $plan->title,
                    'plan_variant' => $plan->plan_variant,
                    'status' => $plan->status,
                    'estimated_duration' => $plan->estimated_duration,
                    'notes' => $plan->notes,
                    'source_formula_treatment_id' => $plan->source_formula_treatment_id,
                    'attached_treatment_data_ids' => array_values(array_map('intval', $attachedTreatmentDataIds)),
                    'attached_document_ids' => array_values(array_map('intval', $attachedDocumentIds)),
                    'total_amount' => $totalAmount,
                    'created_at' => $plan->created_at,
                    'stages' => $planStages->all(),
                ];
            })->values()->all();

            $commonProps = [
                'patientData' => $patientData,
                'typeTab' => $type,
                'clinicData' => $clinicData,
                'currency' => $clinicData->currency->symbol,
                'discountStatus' => $patientData->discountStatus ? $patientData->discountStatus->name : '',
                'discountValue' => $patientData->discountStatus ? $patientData->discountStatus->discount : 0,
                'priceCategories' => $categories,
                'services' => $arrServices,
                'tree' => $tree,
                'scheduleId' => $scheduleId,
                'actData' => $actData,
                'visitsData' => $visitsData,
                'documentsData' => $documentsData,
                'treatmentPlans' => $treatmentPlans,
            ];

            if ($scheduleId) {
                $quickActData = Scheduler::where('id', '=', $scheduleId)->get();

                return Inertia::render('Patient/View', array_merge($commonProps, [
                    'treatmentData' => [],
                    'quickActData' => $quickActData[0] ?? null,
                ]));
            }
            return Inertia::render('Patient/View', array_merge($commonProps, [
                'treatmentData' => $allTreatmentData,
                'quickActData' => [],
            ]));
        });
    }

    public function addStage(Request $request, $patientId, $planId)
    {
        return $this->withClinicSchema($request, function ($clinicId) use ($request, $patientId, $planId) {
            $plan = DB::table('treatment_plans')
                ->where('id', (int) $planId)
                ->where('patient_id', (int) $patientId)
                ->first();

            if (!$plan) {
                abort(404);
            }

            $validated = $request->validate([
                'title' => ['required', 'string', 'max:255'],
                'teeth' => ['nullable', 'array'],
                'teeth.*' => ['string', 'max:20'],
                'items' => ['nullable', 'array'],
                'items.*.serviceId' => ['nullable'],
                'items.*.service_id' => ['nullable'],
                'items.*.name' => ['required_with:items', 'string', 'max:255'],
                'items.*.unitPrice' => ['nullable', 'numeric', 'min:0'],
                'items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
                'items.*.quantity' => ['required_with:items', 'integer', 'min:1'],
            ]);

            foreach ($validated['items'] ?? [] as $idx => $item) {
                $hasPrice = array_key_exists('unitPrice', $item) && $item['unitPrice'] !== null && $item['unitPrice'] !== ''
                    || array_key_exists('unit_price', $item) && $item['unit_price'] !== null && $item['unit_price'] !== '';
                if (!$hasPrice) {
                    return back()->withErrors(["items.{$idx}.unit_price" => 'Не вказано ціну послуги.']);
                }
            }

            DB::transaction(function () use ($plan, $validated) {
                $nextStageOrder = ((int) DB::table('treatment_plan_stages')
                        ->where('plan_id', $plan->id)
                        ->max('sort_order')) + 1;

                $stageId = DB::table('treatment_plan_stages')->insertGetId([
                    'plan_id' => $plan->id,
                    'sort_order' => $nextStageOrder,
                    'title' => $validated['title'],
                    'status' => 'draft',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $stageTeeth = array_values(array_filter($validated['teeth'] ?? []));
                $stageItems = $validated['items'] ?? [];
                $doctorId = $plan->curator_id ?? $plan->lead_doctor_id;
                $itemSortOrder = 1;

                foreach ($stageItems as $item) {
                    $qty = max(1, (int) ($item['quantity'] ?? 1));
                    $rawUnitPrice = $item['unit_price'] ?? $item['unitPrice'] ?? 0;
                    $unitPrice = (float) $rawUnitPrice;
                    $lineTotal = round($qty * $unitPrice, 2);
                    $rawServiceId = $item['service_id'] ?? $item['serviceId'] ?? null;

                    if (count($stageTeeth) > 1 && $qty === count($stageTeeth)) {
                        $perToothPrice = round($lineTotal / count($stageTeeth), 2);
                        foreach ($stageTeeth as $toothCode) {
                            DB::table('treatment_plan_items')->insert([
                                'stage_id' => $stageId,
                                'sort_order' => $itemSortOrder++,
                                'target_type' => 'tooth',
                                'tooth_code' => (string) $toothCode,
                                'service_id' => !empty($rawServiceId) ? (int) $rawServiceId : null,
                                'service_name' => $item['name'],
                                'doctor_id' => $doctorId,
                                'quantity' => 1,
                                'unit_label' => 'посл.',
                                'unit_price' => $unitPrice,
                                'discount_percent' => 0,
                                'total_price' => $perToothPrice,
                                'is_completed' => false,
                                'created_at' => now(),
                                'updated_at' => now(),
                            ]);
                        }
                    } else {
                        $toothCode = count($stageTeeth) === 1
                            ? (string) $stageTeeth[0]
                            : (!empty($stageTeeth) ? implode(',', $stageTeeth) : null);

                        DB::table('treatment_plan_items')->insert([
                            'stage_id' => $stageId,
                            'sort_order' => $itemSortOrder++,
                            'target_type' => !empty($stageTeeth) ? 'tooth' : 'general',
                            'tooth_code' => $toothCode,
                            'service_id' => !empty($rawServiceId) ? (int) $rawServiceId : null,
                            'service_name' => $item['name'],
                            'doctor_id' => $doctorId,
                            'quantity' => $qty,
                            'unit_label' => 'посл.',
                            'unit_price' => $unitPrice,
                            'discount_percent' => 0,
                            'total_price' => $lineTotal,
                            'is_completed' => false,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }

                DB::table('treatment_plans')
                    ->where('id', $plan->id)
                    ->update(['updated_at' => now()]);
            });

            return redirect()
                ->back()
                ->with('success', 'Новий етап додано до плану лікування');
        });
    }

    public function addStageOld(Request $request, $patientId, $planId)
    {
        return $this->withClinicSchema($request, function ($clinicId) use ($request, $patientId, $planId) {
            $plan = DB::table('treatment_plans')
                ->where('id', (int) $planId)
                ->where('patient_id', (int) $patientId)
                ->first();

            if (!$plan) {
                abort(404);
            }

            $validated = $request->validate([
                'title' => ['required', 'string', 'max:255'],
                'teeth' => ['nullable', 'array'],
                'teeth.*' => ['string', 'max:20'],
                'items' => ['nullable', 'array'],
                'items.*.serviceId' => ['nullable'],
                'items.*.name' => ['required_with:items', 'string', 'max:255'],
                'items.*.unitPrice' => ['required_with:items', 'numeric', 'min:0'],
                'items.*.quantity' => ['required_with:items', 'integer', 'min:1'],
            ]);

            DB::transaction(function () use ($plan, $validated) {
                $nextStageOrder = ((int) DB::table('treatment_plan_stages')
                        ->where('plan_id', $plan->id)
                        ->max('sort_order')) + 1;

                $stageId = DB::table('treatment_plan_stages')->insertGetId([
                    'plan_id' => $plan->id,
                    'sort_order' => $nextStageOrder,
                    'title' => $validated['title'],
                    'status' => 'draft',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $stageTeeth = array_values(array_filter($validated['teeth'] ?? []));
                $stageItems = $validated['items'] ?? [];
                $doctorId = $plan->curator_id ?? $plan->lead_doctor_id;
                $itemSortOrder = 1;

                foreach ($stageItems as $item) {
                    $qty = max(1, (int) ($item['quantity'] ?? 1));
                    $unitPrice = (float) ($item['unitPrice'] ?? 0);
                    $lineTotal = round($qty * $unitPrice, 2);

                    if (count($stageTeeth) > 1 && $qty === count($stageTeeth)) {
                        $perToothPrice = round($lineTotal / count($stageTeeth), 2);
                        foreach ($stageTeeth as $toothCode) {
                            DB::table('treatment_plan_items')->insert([
                                'stage_id' => $stageId,
                                'sort_order' => $itemSortOrder++,
                                'target_type' => 'tooth',
                                'tooth_code' => (string) $toothCode,
                                'service_id' => !empty($item['serviceId']) ? (int) $item['serviceId'] : null,
                                'service_name' => $item['name'],
                                'doctor_id' => $doctorId,
                                'quantity' => 1,
                                'unit_label' => 'посл.',
                                'unit_price' => $unitPrice,
                                'discount_percent' => 0,
                                'total_price' => $perToothPrice,
                                'is_completed' => false,
                                'created_at' => now(),
                                'updated_at' => now(),
                            ]);
                        }
                    } else {
                        $toothCode = count($stageTeeth) === 1
                            ? (string) $stageTeeth[0]
                            : (!empty($stageTeeth) ? implode(',', $stageTeeth) : null);

                        DB::table('treatment_plan_items')->insert([
                            'stage_id' => $stageId,
                            'sort_order' => $itemSortOrder++,
                            'target_type' => !empty($stageTeeth) ? 'tooth' : 'general',
                            'tooth_code' => $toothCode,
                            'service_id' => !empty($item['serviceId']) ? (int) $item['serviceId'] : null,
                            'service_name' => $item['name'],
                            'doctor_id' => $doctorId,
                            'quantity' => $qty,
                            'unit_label' => 'посл.',
                            'unit_price' => $unitPrice,
                            'discount_percent' => 0,
                            'total_price' => $lineTotal,
                            'is_completed' => false,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }

                DB::table('treatment_plans')
                    ->where('id', $plan->id)
                    ->update(['updated_at' => now()]);
            });

            return redirect()
                ->back()
                ->with('success', 'Новий етап додано до плану лікування');
        });
    }


    /**
     * view patient clinic card
     */
    public function view1(Request $request, $id, $scheduleId = '') {
        return $this->withClinicSchema($request, function($clinicId) use ($request, $id, $scheduleId) {
            $clinicData = $request->user()->clinicByFilial($clinicId);
            $patientData = Patient::withUser()
                ->where('patients.id', '=', $id)
                ->leftJoin('patient_discount_statuses', 'patient_discount_statuses.id', '=', 'patients.patient_status_id')
                ->leftJoin('phones', function ($join) {
                    $join->on('phones.patient_id', '=', 'patients.id')
                         ->where('phones.is_primary', '=', true);
                })
                ->addSelect('patient_discount_statuses.name as discountStatus', 'phones.phone as primary_phone')
                ->first();

            $categories = PriceCategory::get();
            $arrServices = [];
            foreach ($categories as $category) {
                $arrServices[$category->id] = Pricing::where('category_id', '=', $category->id)->orderBy('name')->get();
            }
            $arrCat = array();
            $tree = $this->generateCategories($categories, $arrCat, 0);
            $type = $request->get('type');
            //get acts
            // $actData = ActDocument::where('patient_id', '=', $id)->orderBy('doc_date', 'DESC')->get();
            $actData = [];
            $visitsData = Scheduler::where('patient_id', $patientData->id)->get();
            $documentsData = PatientDocument::where('patient_id', $patientData->id)->get();
            $quickActData = '';
            if ($scheduleId) {
                $quickActData = Scheduler::where('id', '=', $scheduleId)->get();

                return Inertia::render('Patient/View', [
                    'patientData' => $patientData,
                    'typeTab' => $type,
                    // 'treatmentData' => PatientTreatment::where('user_id', '=', $id)->orderBy('created_at', 'desc')->get(),
                    'treatmentData' => [],
                    'clinicData' => $clinicData,
                    'quickActData' => $quickActData[0],
                    'currency' => $clinicData->currency->symbol,
                    'discountStatus' => $patientData->discountStatus ? $patientData->discountStatus->name : '',
                    'discountValue' => $patientData->discountStatus ? $patientData->discountStatus->discount : 0,
                    'categoriesData' => $categories,
                    'services' => $arrServices,
                    'tree' => $tree,
                    'scheduleId' => $scheduleId,
                    'actData' => $actData,
                    'visitsData' => $visitsData,
                    'documentsData' => $documentsData
                ]);
            } else {
                return Inertia::render('Patient/View', [
                    'patientData' => $patientData,
                    'typeTab' => $type,
                    'treatmentData' => PatientTreatment::where('patient_id', '=', $id)->orderBy('created_at', 'desc')->get(),
                    'clinicData' => $clinicData,
                    'quickActData' => [],
                    'currency' => $clinicData->currency->symbol,
                    'discountStatus' => $patientData->discountStatus ? $patientData->discountStatus->name : '',
                    'discountValue' => $patientData->discountStatus ? $patientData->discountStatus->discount : 0,
                    'categoriesData' => $categories,
                    'services' => $arrServices,
                    'tree' => $tree,
                    'scheduleId' => $scheduleId,
                    'actData' => $actData,
                    'visitsData' => $visitsData,
                    'documentsData' => $documentsData
                ]);
            }
        });
    }




    public function createPlan(Request $request, $id) {
        return $this->withClinicSchema($request, function($clinicId) use ($request, $id) {
            $clinicData = $request->user()->clinicByFilial($clinicId);
            $patientData = Patient::withUser()
                ->where('patients.id', '=', $id)
                ->leftJoin('patient_discount_statuses', 'patient_discount_statuses.id', '=', 'patients.patient_status_id')
                ->leftJoin('phones', function ($join) {
                    $join->on('phones.patient_id', '=', 'patients.id')
                        ->where('phones.is_primary', '=', true);
                })
                ->addSelect('patient_discount_statuses.name as discountStatus', 'phones.phone as primary_phone')
                ->first();

            $patientTreatment = PatientTreatment::where('patient_id', '=', $id)->orderBy('created_at', 'ASC')->get();
            $patientDocuments = PatientDocument::where('patient_id', '=', $id)->get();

            $categories = PriceCategory::get();
            $arrServices = [];
            foreach ($categories as $category) {
                $arrServices[$category->id] = Pricing::where('category_id', '=', $category->id)->orderBy('name')->get();
            }
            $arrCat = array();
            $tree = $this->generateCategories($categories, $arrCat, 0);
            $doctorsData = DB::table('core.clinic_user as cu')
                ->join('core.users as u', 'cu.user_id', '=', 'u.id')
                ->leftJoin("clinic_{$clinicId}.patients as pt", 'pt.user_id', '=', 'u.id')
                ->where('cu.clinic_id', $clinicId)
                ->whereNull('pt.id') // 💥 вот ключевая строка
                ->select(
                    'u.id',
                    'u.first_name',
                    'u.last_name',
                    'u.email',
                    'cu.avatar'
                )
                ->orderBy('u.last_name')
                ->get();

            return Inertia::render('Patient/TreatmentPlan/Create', [
                'patientData' => $patientData,
                'curators' => $doctorsData,
                'treatmentData' => $patientTreatment,
                'documentsData' => $patientDocuments,
                'priceCategories' => $tree,
                'priceServices' => $tree,
                'services' => $arrServices,
                'clinicData' => $clinicData,
            ]);
        });
    }

    public function editPlan(Request $request,$planId)
    {
        return $this->withClinicSchema($request, function ($clinicId) use ($request, $planId) {$clinicData = $request->user()->clinicByFilial($clinicId);

            $plan = DB::table('treatment_plans')
                ->where('id', '=', $planId)
                ->first();

            abort_if(!$plan, 404);

            $patientId =$plan->patient_id;

            $stages = DB::table('treatment_plan_stages')
                ->where('plan_id', '=', $plan->id)
                ->orderBy('sort_order', 'ASC')
                ->orderBy('id', 'ASC')
                ->get();

            $stageIds =$stages->pluck('id')->all();

            $itemsByStage = collect();
            if (!empty($stageIds)) {$itemsByStage = DB::table('treatment_plan_items')
                ->whereIn('stage_id', $stageIds)
                ->orderBy('sort_order', 'ASC')
                ->orderBy('id', 'ASC')
                ->get()
                ->groupBy('stage_id');
            }

            $plan->stages = $stages->map(function ($stage) use ($itemsByStage) {$stage->items = $itemsByStage->get($stage->id, collect())->values();
                return $stage;
            })->values();

            $patientData = Patient::withUser()
                ->where('patients.id', '=', $patientId)
                ->leftJoin('patient_discount_statuses', 'patient_discount_statuses.id', '=', 'patients.patient_status_id')
                ->leftJoin('phones', function ($join) {$join->on('phones.patient_id', '=', 'patients.id')
                    ->where('phones.is_primary', '=', true);
                })
                ->addSelect('patient_discount_statuses.name as discountStatus', 'phones.phone as primary_phone')
                ->first();

            $patientTreatment = PatientTreatment::where('patient_id', '=',$patientId)
                ->orderBy('created_at', 'ASC')
                ->get();
            $patientDocuments = PatientDocument::where('patient_id', '=',$patientId)->get();

            $categories = PriceCategory::get();$arrServices = [];
            foreach ($categories as $category) {$arrServices[$category->id] = Pricing::where('category_id', '=',$category->id)
                ->orderBy('name')
                ->get();
            }

            $arrCat = [];
            $tree =$this->generateCategories($categories,$arrCat, 0);

            $doctorsData = DB::table('core.clinic_user as cu')
                ->join('core.users as u', 'cu.user_id', '=', 'u.id')
                ->leftJoin("clinic_{$clinicId}.patients as pt", 'pt.user_id', '=', 'u.id')
                ->where('cu.clinic_id', $clinicId)
                ->whereNull('pt.id')
                ->select(
                    'u.id',
                    'u.first_name',
                    'u.last_name',
                    'u.email',
                    'cu.avatar'
                )
                ->orderBy('u.last_name')
                ->get();

            return Inertia::render('Patient/TreatmentPlan/Edit', [
                'plan' => $plan,
                'patientData' => $patientData,
                'curators' => $doctorsData,
                'treatmentData' => $patientTreatment,
                'documentsData' => $patientDocuments,
                'priceCategories' => $tree,
                'priceServices' => $tree,
                'services' => $arrServices,
                'clinicData' => $clinicData,
            ]);
        });
    }

    public function savePlan(Request $request, $patientId)
    {
        return $this->withClinicSchema($request, function ($clinicId) use ($request, $patientId) {
            $validated = $request->validate([
                'title' => ['required', 'string', 'max:255'],
                'variant' => ['nullable', 'in:optimal,alternative'],
                'curator_id' => ['nullable'],
                'duration' => ['nullable', 'string', 'max:100'],
                'treatment_data_ids' => ['nullable', 'array'],
                'treatment_data_ids.*' => ['integer'],
                'document_ids' => ['nullable', 'array'],
                'document_ids.*' => ['integer'],
                'stages' => ['nullable', 'array'],
                'stages.*.title' => ['nullable', 'string', 'max:255'],
                'stages.*.teeth' => ['nullable', 'array'],
                'stages.*.items' => ['nullable', 'array'],
                'stages.*.items.*.serviceId' => ['nullable'],
                'stages.*.items.*.name' => ['required_with:stages.*.items', 'string', 'max:255'],
                'stages.*.items.*.unitPrice' => ['required_with:stages.*.items', 'numeric', 'min:0'],
                'stages.*.items.*.quantity' => ['required_with:stages.*.items', 'integer', 'min:1'],
            ]);

            $stages = $validated['stages'] ?? [];
            $treatmentDataIds = $validated['treatment_data_ids'] ?? [];
            $sourceFormulaId = !empty($treatmentDataIds) ? (int) $treatmentDataIds[0] : null;
            $curatorId = !empty($validated['curator_id']) ? (int) $validated['curator_id'] : null;
            $documentIds = array_values(array_unique(array_map('intval', $validated['document_ids'] ?? [])));
            $sourceFormulaId = !empty($treatmentDataIds) ? $treatmentDataIds[0] : null;
            $userId = $request->user()?->id;

            DB::transaction(function () use (
                $patientId,
                $validated,
                $stages,
                $treatmentDataIds,
                $documentIds,
                $sourceFormulaId,
                $curatorId,
                $userId
            ) {
                $planId = DB::table('treatment_plans')->insertGetId([
                    'patient_id' => (int) $patientId,
                    'curator_id' => $curatorId,
                    'lead_doctor_id' => $curatorId,
                    'title' => $validated['title'],
                    'plan_variant' => $validated['variant'] ?? 'optimal',
                    'status' => 'draft',
                    'estimated_duration' => $validated['duration'] ?? null,
                    'source_formula_treatment_id' => $sourceFormulaId,
                    'attached_treatment_data_ids' => json_encode($treatmentDataIds),
                    'attached_document_ids' => json_encode($documentIds),
                    'created_by' => $userId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $itemSortOrder = 1;

                foreach ($stages as $index => $stage) {
                    $stageId = DB::table('treatment_plan_stages')->insertGetId([
                        'plan_id' => $planId,
                        'sort_order' => $index + 1,
                        'title' => $stage['title'] ?? ('Етап ' . ($index + 1)),
                        'status' => 'draft',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    $stageTeeth = array_values(array_filter($stage['teeth'] ?? []));
                    $stageItems = $stage['items'] ?? [];

                    foreach ($stageItems as $item) {
                        $qty = max(1, (int) ($item['quantity'] ?? 1));
                        $unitPrice = (float) ($item['unitPrice'] ?? 0);
                        $lineTotal = round($qty * $unitPrice, 2);

                        // Якщо в етапі вибрано 1 зуб — ставимо його в tooth_code;
                        // якщо кілька (наприклад 2 коронки на 2 зуби й qty == count(teeth)) — розподіляємо по зубах,
                        // інакше пишемо один рядок з першим зубом або null
                        if (count($stageTeeth) > 1 && $qty === count($stageTeeth)) {
                            $perToothPrice = round($lineTotal / count($stageTeeth), 2);
                            foreach ($stageTeeth as $toothCode) {
                                DB::table('treatment_plan_items')->insert([
                                    'stage_id' => $stageId,
                                    'sort_order' => $itemSortOrder++,
                                    'target_type' => 'tooth',
                                    'tooth_code' => (string) $toothCode,
                                    'service_id' => !empty($item['serviceId']) ? (int) $item['serviceId'] : null,
                                    'service_name' => $item['name'],
                                    'doctor_id' => $curatorId,
                                    'quantity' => 1,
                                    'unit_label' => 'посл.',
                                    'unit_price' => $unitPrice,
                                    'discount_percent' => 0,
                                    'total_price' => $perToothPrice,
                                    'is_completed' => false,
                                    'created_at' => now(),
                                    'updated_at' => now(),
                                ]);
                            }
                        } else {
                            $toothCode = count($stageTeeth) === 1
                                ? (string) $stageTeeth[0]
                                : (!empty($stageTeeth) ? implode(',', $stageTeeth) : null);

                            DB::table('treatment_plan_items')->insert([
                                'stage_id' => $stageId,
                                'sort_order' => $itemSortOrder++,
                                'target_type' => !empty($stageTeeth) ? 'tooth' : 'general',
                                'tooth_code' => $toothCode,
                                'service_id' => !empty($item['serviceId']) ? (int) $item['serviceId'] : null,
                                'service_name' => $item['name'],
                                'doctor_id' => $curatorId,
                                'quantity' => $qty,
                                'unit_label' => 'посл.',
                                'unit_price' => $unitPrice,
                                'discount_percent' => 0,
                                'total_price' => $lineTotal,
                                'is_completed' => false,
                                'created_at' => now(),
                                'updated_at' => now(),
                            ]);
                        }
                    }
                }
            });

            return redirect()
                ->to("/patient/view/{$patientId}?type=plans")
                ->with('success', 'План лікування збережено');
        });
    }

    public function updatePlan(Request $request, $patientId, $planId)
    {
        return $this->withClinicSchema($request, function ($clinicId) use ($request, $patientId, $planId) {
            $validated = $request->validate([
                'title' => ['required', 'string', 'max:255'],
                'variant' => ['nullable', 'in:optimal,alternative'],
                'curator_id' => ['nullable'],
                'duration' => ['nullable', 'string', 'max:100'],
                'treatment_data_ids' => ['nullable', 'array'],
                'treatment_data_ids.*' => ['integer'],
                'document_ids' => ['nullable', 'array'],
                'document_ids.*' => ['integer'],
                'stages' => ['nullable', 'array'],
                'stages.*.title' => ['nullable', 'string', 'max:255'],
                'stages.*.teeth' => ['nullable', 'array'],
                'stages.*.items' => ['nullable', 'array'],
                'stages.*.items.*.serviceId' => ['nullable'],
                'stages.*.items.*.name' => ['required_with:stages.*.items', 'string', 'max:255'],
                'stages.*.items.*.unitPrice' => ['required_with:stages.*.items', 'numeric', 'min:0'],
                'stages.*.items.*.quantity' => ['required_with:stages.*.items', 'integer', 'min:1'],
            ]);

            $plan = DB::table('treatment_plans')
                ->where('id', '=', (int) $planId)
                ->where('patient_id', '=', (int) $patientId)
                ->first();

            abort_if(!$plan, 404);

            $stages = $validated['stages'] ?? [];
            $treatmentDataIds = array_values(array_unique(array_map('intval', $validated['treatment_data_ids'] ?? [])));
            $documentIds = array_values(array_unique(array_map('intval', $validated['document_ids'] ?? [])));
            $sourceFormulaId = !empty($treatmentDataIds) ? $treatmentDataIds[0] : null;
            $curatorId = !empty($validated['curator_id']) ? (int) $validated['curator_id'] : null;

            DB::transaction(function () use (
                $planId,
                $validated,
                $stages,
                $treatmentDataIds,
                $documentIds,
                $sourceFormulaId,
                $curatorId
            ) {
                DB::table('treatment_plans')
                    ->where('id', '=', (int) $planId)
                    ->update([
                        'curator_id' => $curatorId,
                        'lead_doctor_id' => $curatorId,
                        'title' => $validated['title'],
                        'plan_variant' => $validated['variant'] ?? 'optimal',
                        'estimated_duration' => $validated['duration'] ?? null,
                        'source_formula_treatment_id' => $sourceFormulaId,
                        'attached_treatment_data_ids' => json_encode($treatmentDataIds),
                        'attached_document_ids' => json_encode($documentIds),
                        'updated_at' => now(),
                    ]);

                $existingStageIds = DB::table('treatment_plan_stages')
                    ->where('plan_id', '=', (int) $planId)
                    ->pluck('id')
                    ->all();

                if (!empty($existingStageIds)) {
                    DB::table('treatment_plan_items')
                        ->whereIn('stage_id', $existingStageIds)
                        ->delete();

                    DB::table('treatment_plan_stages')
                        ->where('plan_id', '=', (int) $planId)
                        ->delete();
                }

                $itemSortOrder = 1;

                foreach ($stages as $index => $stage) {
                    $stageId = DB::table('treatment_plan_stages')->insertGetId([
                        'plan_id' => (int) $planId,
                        'sort_order' => $index + 1,
                        'title' => $stage['title'] ?? ('Етап ' . ($index + 1)),
                        'status' => 'draft',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    $stageTeeth = array_values(array_filter($stage['teeth'] ?? []));
                    $stageItems = $stage['items'] ?? [];

                    foreach ($stageItems as $item) {
                        $qty = max(1, (int) ($item['quantity'] ?? 1));
                        $unitPrice = (float) ($item['unitPrice'] ?? 0);
                        $lineTotal = round($qty * $unitPrice, 2);

                        if (count($stageTeeth) > 1 && $qty === count($stageTeeth)) {
                            $perToothPrice = round($lineTotal / count($stageTeeth), 2);
                            foreach ($stageTeeth as $toothCode) {
                                DB::table('treatment_plan_items')->insert([
                                    'stage_id' => $stageId,
                                    'sort_order' => $itemSortOrder++,
                                    'target_type' => 'tooth',
                                    'tooth_code' => (string) $toothCode,
                                    'service_id' => !empty($item['serviceId']) ? (int) $item['serviceId'] : null,
                                    'service_name' => $item['name'],
                                    'doctor_id' => $curatorId,
                                    'quantity' => 1,
                                    'unit_label' => 'посл.',
                                    'unit_price' => $unitPrice,
                                    'discount_percent' => 0,
                                    'total_price' => $perToothPrice,
                                    'is_completed' => false,
                                    'created_at' => now(),
                                    'updated_at' => now(),
                                ]);
                            }
                        } else {
                            $toothCode = count($stageTeeth) === 1
                                ? (string) $stageTeeth[0]
                                : (!empty($stageTeeth) ? implode(',', $stageTeeth) : null);

                            DB::table('treatment_plan_items')->insert([
                                'stage_id' => $stageId,
                                'sort_order' => $itemSortOrder++,
                                'target_type' => !empty($stageTeeth) ? 'tooth' : 'general',
                                'tooth_code' => $toothCode,
                                'service_id' => !empty($item['serviceId']) ? (int) $item['serviceId'] : null,
                                'service_name' => $item['name'],
                                'doctor_id' => $curatorId,
                                'quantity' => $qty,
                                'unit_label' => 'посл.',
                                'unit_price' => $unitPrice,
                                'discount_percent' => 0,
                                'total_price' => $lineTotal,
                                'is_completed' => false,
                                'created_at' => now(),
                                'updated_at' => now(),
                            ]);
                        }
                    }
                }
            });

            return redirect()
                ->to("/patient/view/{$patientId}?type=plans")
                ->with('success', 'План лікування оновлено');
        });
    }

    /**
     * view patient clinic card
     */
    public function cliniccard(Request $request, $id) {
        $patientData = Patient::withUser()->where('patients.id', '=', $id)->first();

        return Inertia::render('Patient/Cliniccard', [
            'patientData' => $patientData
        ]);
    }

    /**
     * view patient clinic card
     * 
     * @param Request $request
     * @param int $id
     * @return Response
     */
    public function formulaEdit(Request $request, $id) {
        return $this->withClinicSchema($request, function($clinicId) use ($request, $id) {
            $patientTreatment = PatientTreatment::where('id', '=', $id)->first();
            $patientData = Patient::withUser()
                ->where('patients.id', '=', $patientTreatment->patient_id)
                ->leftJoin('patient_discount_statuses', 'patient_discount_statuses.id', '=', 'patients.patient_status_id')
                ->leftJoin('phones', function ($join) {
                    $join->on('phones.patient_id', '=', 'patients.id')
                        ->where('phones.is_primary', '=', true);
                })
                ->addSelect('patient_discount_statuses.name as discountStatus', 'phones.phone as primary_phone')
                ->first();
            $clinicData = Clinic::where('user_id', '=', $request->user()->id)->first();

            return Inertia::render('Patient/EditFormula', [
                'patientData' => $patientData,
                'discountStatus' => $patientData->discountStatus ? $patientData->discountStatus->name : '',
                'discountValue' => $patientData->discountStatus ? $patientData->discountStatus->discount : 0,
                'clinicData' => $clinicData,
                'treatmentData' => $patientTreatment,
            ]);
        });
    }

    /**
     * view patient clinic card
     *
     * @param Request $request
     * @param int $id
     * @return Response
     */
    public function formulaCopy(Request $request, $id) {
        $patientTreatment = PatientTreatment::where('id', '=', $id)->first();
        $patientData = Patient::withUser()->where('patients.id', '=', $patientTreatment->user_id)->first();
        $clinicData = Clinic::where('user_id', '=', $request->user()->id)->first();

        // copy row
        $patientTreatmentCopy = new PatientTreatment();
        $patientTreatmentCopy->user_id = $patientTreatment->user_id;
        $patientTreatmentCopy->stage_name = ($patientTreatment->stage_name ?? '') . ' copy';
        $patientTreatmentCopy->treatment_date = date('Y-m-d');
        $patientTreatmentCopy->type = $patientTreatment->type;
        $patientTreatmentCopy->perioValues = $patientTreatment->perioValues;
        $patientTreatmentCopy->formula = $patientTreatment->formula;
        $patientTreatmentCopy->save();
        return Inertia::render('Patient/EditFormula', [
            'patientData' => $patientData,
            'clinicData' => $clinicData,
            'treatmentData' => $patientTreatment,
        ]);
    }

    public function updateFormula(Request $request) {
        
        return $this->withClinicSchema($request, function($clinicId) use ($request) {
            if ($request->user()->canClinic('patient-edit')) {
                $requestData = $request->all();
                $formulaId = $requestData['id'];
                $patientTreatment = PatientTreatment::where('id', '=', $formulaId)->first();
                $patientTreatment->formula = json_encode($requestData['treatmentData']);
                $patientTreatment->formula_type = $requestData['teethType'];
                $patientTreatment->save();

                return redirect()->route('patient.view', ['id' => $requestData['patientData']['id'], 'type' => 'medic_data']);
            }
        });
    }

    public function updatePerio(Request $request)
    {
        return $this->withClinicSchema(
            $request,
            function ($clinicId) use ($request) {

                abort_unless(
                    $request->user()->canClinic('patient-edit'),
                    403
                );

                $data = $request->validate([
                    'id' => ['required', 'integer'],
                    'treatmentData' => ['required', 'array'],
                    'perioValues' => ['required', 'array'],
                    'patientData.id' => ['required', 'integer'],
                ]);

                $patientTreatment = PatientTreatment::findOrFail(
                    $data['id']
                );

                $patientTreatment->formula = json_encode(
                    $data['treatmentData'],
                    JSON_THROW_ON_ERROR
                );

                $patientTreatment->perioValues = json_encode(
                    $data['perioValues'],
                    JSON_THROW_ON_ERROR
                );

                $patientTreatment->save();

                return redirect()->route('patient.view', [
                    'id' => $data['patientData']['id'],
                    'type' => 'medic_data',
                ]);
            }
        );
    }


    public function updatePerioOld(Request $request) {
        return $this->withClinicSchema($request, function($clinicId) use ($request) {
            if ($request->user()->canClinic('patient-edit')) {
                $requestData = $request->all();
                $formulaId = $requestData['id'];
                $patientTreatment = PatientTreatment::where('id', '=', $formulaId)->first();
                $patientTreatment->formula = json_encode($requestData['treatmentData']);
                $patientTreatment->perioValues = json_encode($requestData['perioValues']);
                $patientTreatment->chartsData = json_encode($requestData['chartsData']);
                $patientTreatment->save();

                return redirect()->route('patient.view', ['id' => $requestData['patientData']['id'], 'type' => 'medic_data']);
            }
        });
    }


    public function updatePSR(Request $request) {
        return $this->withClinicSchema($request, function($clinicId) use ($request) {
            if ($request->user()->can('patient-edit')) {
                $requestData = $request->all();
                $formulaId = $requestData['id'];
                $patientTreatment = PatientTreatment::where('id', '=', $formulaId)->first();
                $patientTreatment->psr = json_encode($requestData['treatmentData']);
                $patientTreatment->save();

                return redirect()->route('patient.view', ['id' => $requestData['patientData']['id'], 'type' => 'medic_data']);
            }
        });
    }

    /**
     * view patient clinic card
     * 
     * @param Request $request
     * @param int $id
     * @return Response
     */
    public function perioEdit(Request $request, $id) {
        return $this->withClinicSchema($request, function($clinicId) use ($request, $id) {
            $patientTreatment = PatientTreatment::where('id', '=', $id)->first();
            $patientData = Patient::withUser()
                ->where('patients.id', '=', $patientTreatment->patient_id)
                ->leftJoin('patient_discount_statuses', 'patient_discount_statuses.id', '=', 'patients.patient_status_id')
                ->leftJoin('phones', function ($join) {
                    $join->on('phones.patient_id', '=', 'patients.id')
                        ->where('phones.is_primary', '=', true);
                })
                ->addSelect('patient_discount_statuses.name as discountStatus', 'phones.phone as primary_phone')
                ->first();
            $clinicData = Clinic::where('user_id', '=', $request->user()->id)->first();
            return Inertia::render('Patient/EditPerio', [
                'patientData' => $patientData,
                'clinicData' => $clinicData,
                'treatmentData' => $patientTreatment,
                'discountStatus' => $patientData->discountStatus ? $patientData->discountStatus->name : '',
                'discountValue' => $patientData->discountStatus ? $patientData->discountStatus->discount : 0,
            ]);
        });
    }

    /**
     * view patient clinic card
     *
     * @param Request $request
     * @param int $id
     * @return Response
     */
    public function perioCopy(Request $request, $id) {
        $patientTreatment = PatientTreatment::where('id', '=', $id)->first();
        $patientData = Patient::withUser()->where('patients.id', '=', $patientTreatment->user_id)->first();
        $clinicData = Clinic::where('user_id', '=', $request->user()->id)->first();

        // copy row
        $patientTreatmentCopy = new PatientTreatment();
        $patientTreatmentCopy->user_id = $patientTreatment->user_id;
        $patientTreatmentCopy->stage_name = ($patientTreatment->stage_name ?? '') . ' copy';
        $patientTreatmentCopy->treatment_date = date('Y-m-d');
        $patientTreatmentCopy->type = $patientTreatment->type;
        $patientTreatmentCopy->perioValues = $patientTreatment->perioValues;
        $patientTreatmentCopy->formula = $patientTreatment->formula;
        $patientTreatmentCopy->save();

        return Inertia::render('Patient/EditPerio', [
            'patientData' => $patientData,
            'clinicData' => $clinicData,
            'treatmentData' => $patientTreatmentCopy,
        ]);
    }

    /**
     * view patient clinic card
     * 
     * @param Request $request
     * @param int $id
     * @return Response
     */
    public function psrEdit(Request $request, $id) {
        return $this->withClinicSchema($request, function($clinicId) use ($request, $id) {
            $patientTreatment = PatientTreatment::where('id', '=', $id)->first();
            $patientData = Patient::withUser()
                ->where('patients.id', '=', $patientTreatment->patient_id)
                ->leftJoin('patient_discount_statuses', 'patient_discount_statuses.id', '=', 'patients.patient_status_id')
                ->leftJoin('phones', function ($join) {
                    $join->on('phones.patient_id', '=', 'patients.id')
                        ->where('phones.is_primary', '=', true);
                })
                ->addSelect('patient_discount_statuses.name as discountStatus', 'phones.phone as primary_phone')
                ->first();
            $clinicData = Clinic::where('user_id', '=', $request->user()->id)->first();

            return Inertia::render('Patient/EditPSR', [
                'patientData' => $patientData,
                'clinicData' => $clinicData,
                'treatmentData' => $patientTreatment,
                'discountStatus' => $patientData->discountStatus ? $patientData->discountStatus->name : '',
                'discountValue' => $patientData->discountStatus ? $patientData->discountStatus->discount : 0,

            ]);
        });
    }

    /**
     * view patient clinic card
     *
     * @param Request $request
     * @param int $id
     * @return Response
     */
    public function psrCopy(Request $request, $id) {
        $patientTreatment = PatientTreatment::where('id', '=', $id)->first();
        $patientData = Patient::withUser()->where('patients.id', '=', $patientTreatment->user_id)->first();
        $clinicData = Clinic::where('user_id', '=', $request->user()->id)->first();

        // copy row
        $patientTreatmentCopy = new PatientTreatment();
        $patientTreatmentCopy->user_id = $patientTreatment->user_id;
        $patientTreatmentCopy->stage_name = ($patientTreatment->stage_name ?? '') . ' copy';
        $patientTreatmentCopy->treatment_date = date('Y-m-d');
        $patientTreatmentCopy->type = $patientTreatment->type;
        $patientTreatmentCopy->psr = $patientTreatment->psr;
        $patientTreatmentCopy->save();

        return Inertia::render('Patient/EditPSR', [
            'patientData' => $patientData,
            'clinicData' => $clinicData,
            'treatmentData' => $patientTreatmentCopy,
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Producer $producer) {
        //
    }
}
