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


    /**
     * view patient clinic card
     */
    public function view(Request $request, $id, $scheduleId = '') {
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

            return Inertia::render('Patient/TreatmentPlan/Create', [
                'patientData' => $patientData,
                'treatmentData' => $patientTreatment,
                'documentsData' => $patientDocuments,
                'priceCategories' => $tree,
                'priceServices' => $tree,
                'services' => $arrServices,
                'clinicData' => $clinicData,
            ]);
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


    public function updatePerio(Request $request) {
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

                return redirect()->route('patient.view', ['id' => $requestData['patientData']['id'], 'type' => 'history']);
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
