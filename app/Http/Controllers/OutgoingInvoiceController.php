<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Store;
use App\Models\User;
use App\Services\OutgoingInvoice\OutgoingInvoiceDraftService;
use App\Services\OutgoingInvoice\OutgoingInvoicePostingService;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class OutgoingInvoiceController extends Controller
{
    private const VIEW = 'invoice-outgoing-view';
    private const CREATE = 'invoice-outgoing-create';
    private const EDIT = 'invoice-outgoing-edit';
    private const DELETE = 'invoice-outgoing-delete';
    private const POST = 'invoice-outgoing-post';

    /**
     * Контекст визначається тільки за сесією.
     * Після будь-якої операції відновлюємо початковий search_path.
     */
    private function withClinicSchema(Request $request, Closure $callback): mixed
    {
        $user = $request->user();
        $clinicId = filter_var($request->session()->get('clinic_id'), FILTER_VALIDATE_INT);
        $filialId = filter_var($request->session()->get('filial_id'), FILTER_VALIDATE_INT);

        abort_unless(
            $user instanceof User && $clinicId > 0 && $filialId > 0,
            403,
            'Клініку або філію не обрано.'
        );

        abort_unless(
            DB::table('core.clinic_user')
                ->where('clinic_id', $clinicId)
                ->where('user_id', $user->id)
                ->exists(),
            403,
            'Недостатньо прав.'
        );

        $schema = 'clinic_' . $clinicId;
        $original = DB::selectOne('SHOW search_path')->search_path;

        try {
            DB::statement("SET search_path TO {$schema}, public, core");

            abort_unless(
                DB::selectOne('SELECT current_schema() AS name')->name === $schema,
                403,
                'Контекст клініки недоступний.'
            );

            abort_unless(
                DB::table('clinic_filials')
                    ->where('id', $filialId)
                    ->where('clinic_id', $clinicId)
                    ->exists(),
                403,
                'Філіал не належить поточній клініці.'
            );

            return $callback((int) $clinicId, (int) $filialId, $user);
        } finally {
            DB::select("SELECT set_config('search_path', ?, false)", [$original]);
        }
    }

    private function authorizeFilial(
        User $user,
        string $permission,
        int $clinicId,
        int $filialId
    ): void {
        abort_unless(
            $user->canClinicFilial($permission, $clinicId, $filialId),
            403,
            'Недостатньо прав.'
        );
    }

    private function authorized(
        Request $request,
        string $permission,
        Closure $callback
    ): mixed {
        return $this->withClinicSchema(
            $request,
            function (int $clinicId, int $filialId, User $user) use ($permission, $callback) {
                $this->authorizeFilial($user, $permission, $clinicId, $filialId);

                return $callback($clinicId, $filialId, $user);
            }
        );
    }

    private function filialPermissions(User $user, int $clinicId, int $filialId): array
    {
        return [
            'view' => $user->canClinicFilial(self::VIEW, $clinicId, $filialId),
            'create' => $user->canClinicFilial(self::CREATE, $clinicId, $filialId),
            'edit' => $user->canClinicFilial(self::EDIT, $clinicId, $filialId),
            'delete' => $user->canClinicFilial(self::DELETE, $clinicId, $filialId),
            'post' => $user->canClinicFilial(self::POST, $clinicId, $filialId),
        ];
    }

    private function documentPermissions(array $permissions, object $invoice): array
    {
        $draft = $invoice->status === 'draft';

        return [
            'view' => $permissions['view'],
            'edit' => $draft && $permissions['edit'],
            'delete' => $draft && $permissions['delete'],
            'post' => $draft && $permissions['post'],
        ];
    }

    /**
     * Роздрібний продаж можливий лише зі складу поточного філіалу,
     * не з головного складу.
     */
    private function storesQuery(int $clinicId, int $filialId): Builder
    {
        return DB::table('stores')
            ->where('clinic_id', $clinicId)
            ->where('filial_id', $filialId)
            ->where('is_main', false);
    }

    private function availableStores(int $clinicId, int $filialId): Collection
    {
        return $this->storesQuery($clinicId, $filialId)
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name', 'clinic_id', 'filial_id', 'is_main']);
    }

    /**
     * Викликається у транзакції, щоб заголовок і рядки читались узгоджено.
     * Для змін блокуємо заголовок до завершення бізнес-операції.
     */
    private function document(
        int $clinicId,
        int $filialId,
        int $id,
        bool $draft = false,
        bool $lockForUpdate = false
    ): object {
        $query = DB::table('outgoing_invoices')
            ->where('id', $id)
            ->where('filial_id', $filialId);

        $invoice = $lockForUpdate
            ? $query->lockForUpdate()->first()
            : $query->sharedLock()->first();

        abort_unless($invoice, 404, 'Видаткову накладну не знайдено.');

        $store = $this->storesQuery($clinicId, $filialId)
            ->where('id', $invoice->store_id)
            ->sharedLock()
            ->first(['id', 'name']);

        abort_unless($store, 404, 'Склад видаткової накладної недоступний.');

        abort_if(
            $draft && $invoice->status !== 'draft',
            409,
            'Видаткову накладну проведено, оновлення заборонено.'
        );

        $invoice->store_name = $store->name;

        return $invoice;
    }

    private function documentsQuery(int $clinicId, int $filialId): Builder
    {
        return DB::table('outgoing_invoices as o')
            ->join('stores as s', 's.id', '=', 'o.store_id')
            ->leftJoin('patients as p', 'p.id', '=', 'o.patient_id')
            ->leftJoin('core.users as pu', 'pu.id', '=', 'p.user_id')
            ->leftJoin('currencies as c', 'c.id', '=', 'o.currency_id')
            ->where('o.filial_id', $filialId)
            ->where('s.clinic_id', $clinicId)
            ->where('s.filial_id', $filialId)
            ->where('s.is_main', false)
            ->select([
                'o.*',
                's.name as store_name',
                'c.name as currency_name',
                'c.symbol as currency_symbol',
            ])
            ->selectRaw(
                "CASE WHEN p.id IS NULL THEN NULL
                      ELSE COALESCE(
                          NULLIF(TRIM(CONCAT_WS(' ', pu.last_name, pu.first_name)), ''),
                          pu.name
                      ) END AS patient_name"
            );
    }

    public function index(Request $request): Response
    {
        return $this->authorized(
            $request,
            self::VIEW,
            function (int $clinicId, int $filialId, User $user) use ($request) {
                $data = $request->validate([
                    'store_id' => ['nullable', 'integer', 'min:1'],
                    'status' => ['nullable', 'in:draft,posted'],
                    'date_from' => ['nullable', 'date_format:Y-m-d'],
                    'date_to' => ['nullable', 'date_format:Y-m-d'],
                    'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
                    'offset' => ['nullable', 'integer', 'min:0'],
                ]);

                if (isset($data['date_from'], $data['date_to'])) {
                    $request->validate(['date_to' => ['after_or_equal:date_from']]);
                }
                $schema = 'clinic_'.$clinicId;

                $paymentMethods = DB::select("
                    SELECT 
                        pm.id,
                        pm.name,
                        c.name as currency_name,
                        COALESCE(SUM(mm.direction * mm.amount), 0) as balance
                    FROM {$schema}.payment_methods pm
                    LEFT JOIN {$schema}.money_movements mm 
                        ON mm.account_id = pm.id
                    LEFT JOIN {$schema}.currencies c 
                        ON c.id = pm.currency_id
                    GROUP BY pm.id, pm.name, c.name
                    ORDER BY pm.name
                ");

                $stores = $this->availableStores($clinicId, $filialId);
                $query = $this->documentsQuery($clinicId, $filialId);

                if (isset($data['store_id'])) {
                    abort_unless(
                        $stores->contains(
                            fn ($store) => (int) $store->id === (int) $data['store_id']
                        ),
                        403,
                        'Склад недоступний.'
                    );

                    $query->where('o.store_id', $data['store_id']);
                }

                if (isset($data['status'])) {
                    $query->where('o.status', $data['status']);
                }

                if (isset($data['date_from'])) {
                    $query->whereDate('o.invoice_date', '>=', $data['date_from']);
                }

                if (isset($data['date_to'])) {
                    $query->whereDate('o.invoice_date', '<=', $data['date_to']);
                }

                $total = (clone $query)->count();
                $permissions = $this->filialPermissions($user, $clinicId, $filialId);

                $list = $query
                    ->selectSub(
                        DB::table('outgoing_invoice_items as i')
                            ->whereColumn('i.invoice_id', 'o.id')
                            ->selectRaw('COUNT(*)'),
                        'items_count'
                    )
                    ->orderByDesc('o.invoice_date')
                    ->orderByDesc('o.id')
                    ->offset((int) ($data['offset'] ?? 0))
                    ->limit((int) ($data['limit'] ?? 20))
                    ->get();

                foreach ($list as $row) {
                    $row->permissions = $this->documentPermissions($permissions, $row);
                }

                return Inertia::render('InvoiceOutgoing/List', [
                    'clinicData' => $user->clinicByFilial($clinicId),
                    'storeData' => $stores,
                    'paymentMethods' => $paymentMethods,
                    'listData' => $list,
                    'total' => $total,
                    'filters' => [
                        ...$data,
                        'limit' => (int) ($data['limit'] ?? 20),
                        'offset' => (int) ($data['offset'] ?? 0),
                    ],
                    'permissions' => $permissions,
                ]);
            }
        );
    }

    private function patientQuery(): Builder
    {
        return DB::table('patients as p')
            ->leftJoin('core.users as u', 'u.id', '=', 'p.user_id')
            ->select(['p.id', 'p.medical_card_no'])
            ->selectRaw(
                "COALESCE(
                    NULLIF(TRIM(CONCAT_WS(' ', u.last_name, u.first_name)), ''),
                    u.name,
                    'Пацієнт #' || p.id::text
                ) AS name"
            );
    }

    private function formProps(
        int $clinicId,
        int $filialId,
        ?int $patientId = null
    ): array {
        $patients = $patientId === null
            ? collect()
            : $this->patientQuery()->where('p.id', $patientId)->get();

        return [
            'storeData' => $this->availableStores($clinicId, $filialId),
            'currencyData' => DB::table('currencies')
                ->where('name', 'UAH')
                ->orderBy('id')
                ->get(['id', 'name', 'symbol']),
            'taxData' => DB::table('taxes')
                ->whereIn('rate', [0, 7, 20])
                ->orderBy('rate')
                ->orderBy('id')
                ->get(['id', 'name', 'rate']),
            // Повний список пацієнтів не завантажуємо у форму.
            'patientData' => $patients,
        ];
    }

    public function create(Request $request): Response
    {
        return $this->authorized(
            $request,
            self::CREATE,
            function (int $clinicId, int $filialId, User $user) {
                $props = $this->formProps($clinicId, $filialId);

                $currency = $props['currencyData']->count() === 1
                    ? $props['currencyData']->first()
                    : null;

                $zeroTaxes = $props['taxData']->filter(
                    static fn ($tax) => bccomp((string) $tax->rate, '0', 2) === 0
                )->values();

                $tax = $zeroTaxes->count() === 1 ? $zeroTaxes->first() : null;

                return Inertia::render('InvoiceOutgoing/Create', [
                    'clinicData' => $user->clinicByFilial($clinicId),
                    ...$props,
                    'formData' => [
                        'id' => null,
                        'invoice_number' => null,
                        'invoice_date' => now()->toDateString(),
                        'store_id' => null,
                        'patient_id' => null,
                        'currency_id' => $currency?->id,
                        'tax_id' => $tax?->id,
                        'tax_rate' => $tax ? (string) $tax->rate : null,
                        'status' => 'draft',
                        'total_net' => '0.00',
                        'total_tax' => '0.00',
                        'total_amount' => '0.00',
                        'cost_amount' => '0.00',
                        'comment' => null,
                    ],
                    'formRowData' => [],
                    'permissions' => $this->filialPermissions($user, $clinicId, $filialId),
                ]);
            }
        );
    }

    private function documentRows(object $invoice): Collection
    {
        $rows = DB::table('outgoing_invoice_items as i')
            ->leftJoin('materials as m', 'm.id', '=', 'i.material_id')
            ->leftJoin('units as u', 'u.id', '=', 'i.unit_id')
            ->where('i.invoice_id', $invoice->id)
            ->orderBy('i.id')
            ->get([
                'i.*',
                'm.name as material_name',
                'm.articul',
                'u.name as unit_name',
            ]);

        $batches = collect();

        if ($invoice->status === 'posted' && $rows->isNotEmpty()) {
            // Для проведеного документа повертаємо фактичні складські рухи.
            $batches = DB::table('store_movements as sm')
                ->where('sm.document_type', 'outgoing_invoice')
                ->where('sm.document_id', $invoice->id)
                ->where('sm.store_id', $invoice->store_id)
                ->where('sm.direction', -1)
                ->whereIn('sm.outgoing_invoice_item_id', $rows->pluck('id'))
                ->orderBy('sm.id')
                ->get([
                    'sm.id as movement_id',
                    'sm.outgoing_invoice_item_id as invoice_item_id',
                    'sm.batch_id',
                    'sm.qty',
                    'sm.fact_qty',
                    'sm.cost_amount',
                    'sm.expiry_date',
                ])
                ->groupBy('invoice_item_id');
        }

        foreach ($rows as $row) {
            $row->batches = $batches->get($row->id, collect())->values();
        }

        return $rows;
    }

    private function renderDocument(Request $request, int $id, bool $edit): Response
    {
        $permission = $edit ? self::EDIT : self::VIEW;

        return $this->authorized(
            $request,
            $permission,
            function (int $clinicId, int $filialId, User $user) use ($id, $edit) {
                return DB::transaction(function () use ($clinicId, $filialId, $user, $id, $edit) {
                    $invoice = $this->document($clinicId, $filialId, $id, $edit);
                    $rows = $this->documentRows($invoice);

                    $permissions = $this->documentPermissions(
                        $this->filialPermissions($user, $clinicId, $filialId),
                        $invoice
                    );

                    if (!$edit) {
                        // View — тільки перегляд, без проведення або видалення.
                        $permissions['post'] = false;
                        $permissions['delete'] = false;
                    }

                    $invoice->invoice_date = substr((string) $invoice->invoice_date, 0, 10);

                    $props = $this->formProps(
                        $clinicId,
                        $filialId,
                        $invoice->patient_id === null ? null : (int) $invoice->patient_id
                    );

                    $invoice->patient_name = $props['patientData']->first()?->name;

                    return Inertia::render(
                        $edit ? 'InvoiceOutgoing/Edit' : 'InvoiceOutgoing/View',
                        [
                            'clinicData' => $user->clinicByFilial($clinicId),
                            ...$props,
                            'formData' => $invoice,
                            'formRowData' => $rows,
                            'permissions' => $permissions,
                        ]
                    );
                });
            }
        );
    }

    public function edit(Request $request, int $id): Response
    {
        return $this->renderDocument($request, $id, true);
    }

    public function view(Request $request, int $id): Response
    {
        return $this->renderDocument($request, $id, false);
    }

    private function draftRules(bool $creating): array
    {
        return [
            'store_id' => ['required', 'integer', 'min:1'],
            'patient_id' => ['nullable', 'integer', 'min:1'],
            'currency_id' => ['nullable', 'integer', 'min:1'],
            'tax_id' => ['required', 'integer', 'min:1'],
            'invoice_date' => ['required', 'date_format:Y-m-d'],
            'comment' => ['nullable', 'string', 'max:10000'],
            'items' => [$creating ? 'sometimes' : 'present', 'array', 'list'],
            'items.*' => ['required', 'array:material_id,fact_qty,price,discount_amount'],
            'items.*.material_id' => ['required', 'integer', 'min:1'],
            // Точний формат десяткових значень і фінансові правила — у сервісі.
            'items.*.fact_qty' => ['required'],
            'items.*.price' => ['required'],
            'items.*.discount_amount' => ['sometimes', 'required'],
            'status' => ['prohibited'],
            'invoice_number' => ['prohibited'],
            'tax_rate' => ['prohibited'],
            'total_net' => ['prohibited'],
            'total_tax' => ['prohibited'],
            'total_amount' => ['prohibited'],
            'cost_amount' => ['prohibited'],
            'created_by' => ['prohibited'],
            'created_at' => ['prohibited'],
            'updated_at' => ['prohibited'],
            'posted_at' => ['prohibited'],
            'posted_by' => ['prohibited'],
            'clinic_id' => ['prohibited'],
            'filial_id' => ['prohibited'],
            'schema' => ['prohibited'],
        ];
    }

    /**
     * Єдиний endpoint збереження чернетки.
     * Клієнт не може передати системні суми або статус.
     */
    public function update(Request $request, OutgoingInvoiceDraftService $service): JsonResponse
    {
        return $this->withClinicSchema(
            $request,
            function (int $clinicId, int $filialId, User $user) use ($request, $service) {
                $id = $request->validate([
                    'id' => ['nullable', 'integer', 'min:1'],
                ])['id'] ?? null;

                $creating = $id === null;

                $this->authorizeFilial(
                    $user,
                    $creating ? self::CREATE : self::EDIT,
                    $clinicId,
                    $filialId
                );

                if ($creating) {
                    $data = $request->validate($this->draftRules(true));

                    $id = $service->create($clinicId, $filialId, $user, $data);

                    return response()->json(['id' => $id], 201);
                }

                DB::transaction(function () use ($request, $service, $clinicId, $filialId, $user, $id) {
                    $this->document($clinicId, $filialId, (int) $id, true, true);

                    $data = $request->validate($this->draftRules(false));

                    $service->update($clinicId, $filialId, (int) $id, $user, $data);
                });

                return response()->json(['id' => (int) $id]);
            }
        );
    }

    private function mutate(
        Request $request,
        int $id,
        string $permission,
        Closure $callback
    ): JsonResponse {
        return $this->authorized(
            $request,
            $permission,
            function (int $clinicId, int $filialId, User $user) use ($id, $callback) {
                return DB::transaction(function () use ($clinicId, $filialId, $user, $id, $callback) {
                    $this->document($clinicId, $filialId, $id, true, true);
                    $callback($clinicId, $filialId, $user);

                    return response()->json(['id' => $id]);
                });
            }
        );
    }

    public function preview(
        Request $request,
        int $id,
        OutgoingInvoiceDraftService $service
    ): JsonResponse {
        return $this->authorized(
            $request,
            self::EDIT,
            function (int $clinicId, int $filialId, User $user) use ($id, $service) {
                return DB::transaction(function () use ($clinicId, $filialId, $user, $id, $service) {
                    $this->document($clinicId, $filialId, $id, true, true);

                    return response()->json(
                        $service->preview($clinicId, $filialId, $id, $user)
                    );
                });
            }
        );
    }

    public function post(
        Request $request,
        int $id,
        OutgoingInvoicePostingService $service
    ): JsonResponse {
        return $this->mutate(
            $request,
            $id,
            self::POST,
            fn (int $clinicId, int $filialId, User $user) =>
                $service->post($clinicId, $filialId, $id, $user)
        );
    }

    public function destroy(
        Request $request,
        int $id,
        OutgoingInvoiceDraftService $service
    ): JsonResponse {
        return $this->mutate(
            $request,
            $id,
            self::DELETE,
            fn (int $clinicId, int $filialId, User $user) =>
                $service->delete($clinicId, $filialId, $id, $user)
        );
    }

    /**
     * Доступ до підбору у новій формі або при редагуванні.
     * Якщо ID передано, він повинен належати доступній чернетці.
     */
    private function withSelectionContext(Request $request, Closure $callback): JsonResponse
    {
        return $this->withClinicSchema(
            $request,
            function (int $clinicId, int $filialId, User $user) use ($request, $callback) {
                $id = $request->validate([
                    'id' => ['nullable', 'integer', 'min:1'],
                    'clinic_id' => ['prohibited'],
                    'filial_id' => ['prohibited'],
                    'schema' => ['prohibited'],
                ])['id'] ?? null;

                $this->authorizeFilial(
                    $user,
                    $id === null ? self::CREATE : self::EDIT,
                    $clinicId,
                    $filialId
                );

                return DB::transaction(function () use ($clinicId, $filialId, $id, $callback) {
                    if ($id !== null) {
                        $this->document($clinicId, $filialId, (int) $id, true);
                    }

                    return $callback($clinicId, $filialId);
                });
            }
        );
    }

    private function searchPattern(string $value): string
    {
        return '%' . strtr($value, [
            '\\' => '\\\\',
            '%' => '\\%',
            '_' => '\\_',
        ]) . '%';
    }

    public function searchMaterials(Request $request): JsonResponse
    {
        return $this->withSelectionContext(
            $request,
            function (int $clinicId, int $filialId) use ($request) {
                $data = $request->validate([
                    'store_id' => ['required', 'integer', 'min:1'],
                    'invoice_date' => ['required', 'date_format:Y-m-d'],
                    'searchName' => ['nullable', 'string', 'max:255'],
                ]);

                $store = $this->storesQuery($clinicId, $filialId)
                    ->where('id', $data['store_id'])
                    ->sharedLock()
                    ->first(['id']);

                abort_unless($store, 403, 'Склад недоступний.');

                $name = trim($data['searchName'] ?? '');

                if (mb_strlen($name) < 2) {
                    return response()->json(['items' => []]);
                }

                $pattern = $this->searchPattern($name);

                // Пошук підказує доступний запас на дату накладної.
                // Це не резервування; остаточний розрахунок — у сервісі.
                $stock = DB::table('store_batches')
                    ->where('store_id', $store->id)
                    ->where('fact_qty_left', '>', 0)
                    ->whereDate('arrived_at', '<=', $data['invoice_date'])
                    ->where(function (Builder $query) use ($data) {
                        $query->whereNull('expiry_date')
                            ->orWhereDate('expiry_date', '>=', $data['invoice_date']);
                    })
                    ->groupBy('material_id')
                    ->selectRaw('material_id, SUM(fact_qty_left) AS available_qty, COUNT(*) AS batches_count');

                $items = DB::table('materials as m')
                    ->joinSub($stock, 'stock', 'stock.material_id', '=', 'm.id')
                    ->leftJoin('units as u', 'u.id', '=', 'm.weightunit_id')
                    ->where('m.is_retail', true)
                    ->where('m.is_instrument', false)
                    ->where('m.is_kit', false)
                    ->whereNotNull('m.weightunit_id')
                    ->where(function (Builder $query) use ($pattern) {
                        $query->where('m.name', 'ILIKE', $pattern)
                            ->orWhere('m.articul', 'ILIKE', $pattern);
                    })
                    ->orderBy('m.name')
                    ->orderBy('m.id')
                    ->limit(50)
                    ->get([
                        'm.id',
                        'm.name',
                        'm.articul',
                        'm.retail_price',
                        'm.weightunit_id as unit_id',
                        'u.name as unit_name',
                        'stock.available_qty',
                        'stock.batches_count',
                    ]);

                return response()->json(['items' => $items]);
            }
        );
    }

    public function searchPatients(Request $request): JsonResponse
    {
        return $this->withSelectionContext(
            $request,
            function (int $clinicId, int $filialId) use ($request) {
                $data = $request->validate([
                    'searchName' => ['nullable', 'string', 'max:255'],
                ]);

                $name = trim($data['searchName'] ?? '');

                if (mb_strlen($name) < 2) {
                    return response()->json(['items' => []]);
                }

                $pattern = $this->searchPattern($name);

                $items = $this->patientQuery()
                    ->where(function (Builder $query) use ($pattern) {
                        $query->where('u.name', 'ILIKE', $pattern)
                            ->orWhereRaw("CONCAT_WS(' ', u.last_name, u.first_name) ILIKE ?", [$pattern])
                            ->orWhereRaw("CONCAT_WS(' ', u.first_name, u.last_name) ILIKE ?", [$pattern])
                            ->orWhere('p.medical_card_no', 'ILIKE', $pattern);
                    })
                    ->orderBy('name')
                    ->orderBy('p.id')
                    ->limit(50)
                    ->get();

                return response()->json(['items' => $items]);
            }
        );
    }
}
