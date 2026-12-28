<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\StockTransfer\StockTransferDraftService;
use App\Services\StockTransfer\StockTransferPostingService;
use App\Services\StockTransfer\StockTransferStoreAccess;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class StockTransferController extends Controller
{
    private const VIEW = 'stock-transfer-view';
    private const CREATE = 'stock-transfer-create';
    private const EDIT = 'stock-transfer-edit';
    private const DELETE = 'stock-transfer-delete';
    private const POST = 'stock-transfer-post';

    /**
     * Контекст береться тільки із сесії.
     * Після операції відновлюємо початковий search_path.
     */
    private function withClinicSchema(Request $request, Closure $callback): mixed
    {
        $user = $request->user();
        $clinicId = filter_var(
            $request->session()->get('clinic_id'),
            FILTER_VALIDATE_INT
        );
        $filialId = filter_var(
            $request->session()->get('filial_id'),
            FILTER_VALIDATE_INT
        );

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

            return $callback((int) $clinicId, (int) $filialId, $user);
        } finally {
            DB::select(
                "SELECT set_config('search_path', ?, false)",
                [$original]
            );
        }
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

    /**
     * Перевіряємо право на конкретну операцію, а не просто
     * членство у філії. Склади інших клінік не повертаються.
     */
    private function availableStores(
        User $user,
        int $clinicId,
        int $filialId,
        string $permission
    ): Collection {
        $stores = DB::table('stores')
            ->where('clinic_id', $clinicId)
            ->where(function (Builder $query) {
                $query->where('filial_id', '>', 0)
                    ->orWhere(function (Builder $main) {
                        $main->whereNull('filial_id')->where('is_main', true);
                    });
            })
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name', 'clinic_id', 'filial_id', 'is_main']);

        $owner = StockTransferStoreAccess::isOwner($user, $clinicId);
        $allowed = [];

        return $stores->filter(function ($store) use (
            $user, $clinicId, $filialId, $permission, $owner, &$allowed
        ) {
            if (StockTransferStoreAccess::isMain($store) && !$owner) {
                return false;
            }

            $target = StockTransferStoreAccess::permissionFilial($store, $filialId);

            return $allowed[$target] ??= $user->canClinicFilial(
                $permission, $clinicId, $target
            );
        })->values();
    }

    private function storeProps(Collection $stores, int $filialId): array
    {
        return [
            'storeFromData' => $stores
                ->filter(fn ($store) => StockTransferStoreAccess::isSource($store, $filialId))
                ->values(),
            'storeToData' => $stores,
        ];
    }

    /**
     * Документ належить поточній філії (включно з видачею з головного складу).
     * Посилання на нього не надає доступу до інших філій.
     */
    private function document(
        int $clinicId,
        int $filialId,
        int $id,
        User $user,
        string $permission,
        bool $draft = false,
        bool $lock = false
    ): object {
        $query = DB::table('stock_transfers')
            ->where('id', $id)
            ->where('filial_id', $filialId);

        if ($lock) {
            $query->lockForUpdate();
        }

        $document = $query->first();

        abort_unless($document, 404, 'Переміщення не знайдено.');

        $stores = DB::table('stores')
            ->where('clinic_id', $clinicId)
            ->whereIn('id', [
                $document->store_from_id,
                $document->store_to_id,
            ])
            ->get(['id', 'name', 'filial_id', 'is_main'])
            ->keyBy('id');

        $source = $stores->get($document->store_from_id);
        $destination = $stores->get($document->store_to_id);

        abort_unless(
            StockTransferStoreAccess::isSource($source, $filialId)
            && StockTransferStoreAccess::isDestination($source, $destination, $filialId),
            404,
            'Склади переміщення недоступні.'
        );

        foreach ([$source, $destination] as $store) {
            abort_unless(
                StockTransferStoreAccess::canUse($user, $clinicId, $filialId, $store, $permission),
                403,
                'Недостатньо прав.'
            );
        }

        abort_if(
            $draft && $document->status !== 'draft',
            409,
            'Проведене переміщення не можна змінювати.'
        );

        $document->store_from_name = $source->name;
        $document->store_to_name = $destination->name;
        $document->destination_filial_id = $destination->filial_id;

        return $document;
    }

    private function documentPermissions(
        User $user,
        int $clinicId,
        int $filialId,
        object $document
    ): array {
        $source = $this->filialPermissions($user, $clinicId, $filialId);
        $destinationFilialId = (int) ($document->destination_filial_id ?? $filialId);
        $destination = $destinationFilialId === $filialId
            ? $source
            : $this->filialPermissions($user, $clinicId, $destinationFilialId);

        $draft = $document->status === 'draft';

        return [
            'view' => $source['view'] && $destination['view'],
            'edit' => $draft && $source['edit'] && $destination['edit'],
            'delete' => $draft && $source['delete'] && $destination['delete'],
            'post' => $draft && $source['post'] && $destination['post'],
        ];
    }

    private function documentsQuery(
        int $clinicId,
        int $filialId,
        Collection $stores
    ): Builder {
        return DB::table('stock_transfers as t')
            ->join('stores as sf', 'sf.id', '=', 't.store_from_id')
            ->join('stores as st', 'st.id', '=', 't.store_to_id')
            ->where('t.filial_id', $filialId)
            ->where('sf.clinic_id', $clinicId)
            ->where('st.clinic_id', $clinicId)
            ->whereIn('sf.id', $stores->pluck('id')->all())
            ->whereIn('st.id', $stores->pluck('id')->all())
            ->where(function (Builder $query) use ($filialId) {
                $query->where('sf.filial_id', $filialId)
                    ->orWhere(function (Builder $main) use ($filialId) {
                        $main->whereNull('sf.filial_id')
                            ->where('sf.is_main', true)
                            ->where('st.filial_id', $filialId);
                    });
            })
            ->select(
                't.*',
                'sf.name as store_from_name',
                'st.name as store_to_name',
                'st.filial_id as destination_filial_id'
            );
    }

    public function index(Request $request): Response
    {
        return $this->authorized(
            $request,
            self::VIEW,
            function (int $clinicId, int $filialId, User $user) use ($request) {
                $data = $request->validate([
                    'store_from_id' => ['nullable', 'integer', 'min:1'],
                    'store_to_id' => ['nullable', 'integer', 'min:1'],
                    'status' => ['nullable', 'in:draft,posted'],
                    'date_from' => ['nullable', 'date_format:Y-m-d'],
                    'date_to' => ['nullable', 'date_format:Y-m-d'],
                    'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
                    'offset' => ['nullable', 'integer', 'min:0'],
                ]);

                if (isset($data['date_from'], $data['date_to'])) {
                    $request->validate([
                        'date_to' => ['after_or_equal:date_from'],
                    ]);
                }

                $stores = $this->availableStores($user, $clinicId, $filialId, self::VIEW);
                $storeProps = $this->storeProps($stores, $filialId);
                $query = $this->documentsQuery($clinicId, $filialId, $stores);

                foreach ([
                    'store_from_id' => 'storeFromData',
                    'store_to_id' => 'storeToData',
                ] as $field => $prop) {
                    if (isset($data[$field])) {
                        abort_unless(
                            $storeProps[$prop]->contains(
                                fn ($store) => (int) $store->id === (int) $data[$field]
                            ),
                            403,
                            'Склад недоступний.'
                        );

                        $query->where("t.{$field}", $data[$field]);
                    }
                }

                if (isset($data['status'])) {
                    $query->where('t.status', $data['status']);
                }

                if (isset($data['date_from'])) {
                    $query->whereDate('t.transfer_date', '>=', $data['date_from']);
                }

                if (isset($data['date_to'])) {
                    $query->whereDate('t.transfer_date', '<=', $data['date_to']);
                }

                $total = (clone $query)->count();

                $list = $query
                    ->selectSub(
                        DB::table('stock_transfer_items as i')
                            ->whereColumn('i.transfer_id', 't.id')
                            ->selectRaw('COUNT(*)'),
                        'items_count'
                    )
                    ->selectSub(
                        DB::table('stock_transfer_items as i')
                            ->whereColumn('i.transfer_id', 't.id')
                            ->selectRaw('COALESCE(SUM(i.cost_amount), 0)'),
                        'cost_amount'
                    )
                    ->orderByDesc('t.transfer_date')
                    ->orderByDesc('t.id')
                    ->offset((int) ($data['offset'] ?? 0))
                    ->limit((int) ($data['limit'] ?? 20))
                    ->get();

                $permissionCache = [];
                $sourcePermissions = $this->filialPermissions($user, $clinicId, $filialId);
                $permissionCache[$filialId] = $sourcePermissions;

                foreach ($list as $row) {
                    $destination = (int) ($row->destination_filial_id ?? $filialId);
                    $permissionCache[$destination] ??= $this->filialPermissions(
                        $user,
                        $clinicId,
                        $destination
                    );
                    $p = $permissionCache[$destination];
                    $draft = $row->status === 'draft';

                    $row->permissions = [
                        'view' => true,
                        'edit' => $draft && $sourcePermissions['edit'] && $p['edit'],
                        'delete' => $draft && $sourcePermissions['delete'] && $p['delete'],
                        'post' => $draft && $sourcePermissions['post'] && $p['post'],
                    ];
                }

                return Inertia::render('StockTransfer/List', [
                    'clinicData' => $user->clinicByFilial($clinicId),
                    ...$storeProps,
                    'total' => $total,
                    'listData' => $list,
                    'filters' => $data,
                    'permissions' => $sourcePermissions,
                ]);
            }
        );
    }

    public function create(Request $request): Response
    {
        return $this->authorized(
            $request,
            self::CREATE,
            function (int $clinicId, int $filialId, User $user) {
                $stores = $this->availableStores($user, $clinicId, $filialId, self::CREATE);

                return Inertia::render('StockTransfer/Create', [
                    'clinicData' => $user->clinicByFilial($clinicId),
                    ...$this->storeProps($stores, $filialId),
                    'formData' => [
                        'id' => null,
                        'store_from_id' => null,
                        'store_to_id' => null,
                        'transfer_number' => null,
                        'transfer_date' => null,
                        'status' => 'draft',
                        'comment' => null,
                    ],
                    'formRowData' => [],
                    'permissions' => $this->filialPermissions($user, $clinicId, $filialId),
                ]);
            }
        );
    }

    /**
     * Для чернетки повертаємо ручний вибір партій.
     * Для проведеного документа — фактичні рухи, а не план.
     */
    private function documentRows(object $document): Collection
    {
        $rows = DB::table('stock_transfer_items as i')
            ->leftJoin('materials as m', 'm.id', '=', 'i.material_id')
            ->leftJoin('units as u', 'u.id', '=', 'm.unit_id')
            ->leftJoin('units as wu', 'wu.id', '=', 'm.weightunit_id')
            ->where('i.transfer_id', $document->id)
            ->orderBy('i.id')
            ->get([
                'i.*',
                'm.name as material_name',
                'm.articul',
                'm.weight',
                'm.unit_id',
                'm.weightunit_id',
                'm.is_instrument',
                'm.expected_uses',
                'u.name as unit_name',
                'wu.name as fact_unit_name',
            ]);

        if ($rows->isEmpty()) {
            return $rows;
        }

        $itemIds = $rows->pluck('id')->all();

        if ($document->status === 'posted') {
            $batches = DB::table('store_movements as sm')
                ->where('sm.document_type', 'stock_transfer')
                ->where('sm.document_id', $document->id)
                ->where('sm.store_id', $document->store_from_id)
                ->where('sm.direction', -1)
                ->whereIn('sm.transfer_item_id', $itemIds)
                ->orderBy('sm.id')
                ->get([
                    'sm.transfer_item_id',
                    'sm.batch_id',
                    'sm.qty',
                    'sm.fact_qty',
                    'sm.uses_qty',
                    'sm.cost_amount',
                    'sm.expiry_date',
                ])
                ->groupBy('transfer_item_id');
        } else {
            $batches = DB::table('stock_transfer_item_batches')
                ->whereIn('transfer_item_id', $itemIds)
                ->orderBy('id')
                ->get(['transfer_item_id', 'batch_id', 'fact_qty'])
                ->groupBy('transfer_item_id');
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
            function (int $clinicId, int $filialId, User $user) use ($id, $edit, $permission) {
                $document = $this->document(
                    $clinicId, $filialId, $id, $user, $permission, $edit
                );

                $rows = $this->documentRows($document);
                $permissions = $this->documentPermissions($user, $clinicId, $filialId, $document);

                if (!$edit) {
                    // У формі перегляду немає дій редагування.
                    // Перехід до edit для чернетки — окрема сторінка.
                    $permissions['post'] = false;
                    $permissions['delete'] = false;
                }

                $stores = $this->availableStores($user, $clinicId, $filialId, $permission);

                return Inertia::render(
                    $edit ? 'StockTransfer/Edit' : 'StockTransfer/View',
                    [
                        'clinicData' => $user->clinicByFilial($clinicId),
                        ...$this->storeProps($stores, $filialId),
                        'formData' => $document,
                        'formRowData' => $rows,
                        'permissions' => $permissions,
                    ]
                );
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

    /**
     * Створення заголовка та рядків — одна транзакція.
     * Редагування вже збереженої чернетки потребує окремого права.
     */
    public function update(Request $request, StockTransferDraftService $service): JsonResponse
    {
        return $this->withClinicSchema(
            $request,
            function (int $clinicId, int $filialId, User $user) use ($request, $service) {
                $id = $request->validate([
                    'id' => ['nullable', 'integer', 'min:1'],
                ])['id'] ?? null;

                $creating = $id === null;
                $permission = $creating ? self::CREATE : self::EDIT;

                $this->authorizeFilial($user, $permission, $clinicId, $filialId);

                $rules = [
                    'store_from_id' => ['required', 'integer', 'min:1'],
                    'store_to_id' => ['required', 'integer', 'min:1', 'different:store_from_id'],
                    'comment' => ['nullable', 'string', 'max:10000'],
                    'items' => $creating
                        ? ['sometimes', 'array']
                        : ['present', 'array'],
                    'status' => ['prohibited'],
                    'transfer_number' => ['prohibited'],
                    'transfer_date' => ['prohibited'],
                    'created_by' => ['prohibited'],
                    'posted_at' => ['prohibited'],
                    'posted_by' => ['prohibited'],
                    'clinic_id' => ['prohibited'],
                    'filial_id' => ['prohibited'],
                    'schema' => ['prohibited'],
                ];

                if ($creating) {
                    $data = $request->validate($rules);

                    $id = $service->create(
                        $clinicId,
                        $filialId,
                        (int) $data['store_from_id'],
                        (int) $data['store_to_id'],
                        $user,
                        $data['comment'] ?? null,
                        $data['items'] ?? []
                    );

                    return response()->json(['id' => $id], 201);
                }

                DB::transaction(function () use (
                    $request, $service, $clinicId, $filialId, $user, $id, $rules
                ): void {
                    $this->document(
                        $clinicId, $filialId, (int) $id, $user, self::EDIT, true, true
                    );

                    $data = $request->validate($rules);

                    // Валідація рядків, партій, нових складів та
                    // зміна чернетки залишаються у сервісі.
                    $service->update(
                        $clinicId, $filialId, (int) $id, $user, $data
                    );
                });

                return response()->json(['id' => (int) $id], 200);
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
            function (int $clinicId, int $filialId, User $user) use ($id, $permission, $callback) {
                return DB::transaction(function () use (
                    $clinicId, $filialId, $user, $id, $permission, $callback
                ): JsonResponse {
                    $this->document(
                        $clinicId, $filialId, $id, $user, $permission, true, true
                    );

                    $callback($clinicId, $filialId, $user);

                    return response()->json(['id' => $id]);
                });
            }
        );
    }

    public function preview(
        Request $request,
        int $id,
        StockTransferDraftService $service
    ): JsonResponse {
        return $this->authorized(
            $request,
            self::EDIT,
            function (int $clinicId, int $filialId, User $user) use ($id, $service) {
                return DB::transaction(function () use ($clinicId, $filialId, $user, $id, $service) {
                    $this->document(
                        $clinicId, $filialId, $id, $user, self::EDIT, true, true
                    );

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
        StockTransferPostingService $service
    ): JsonResponse {
        return $this->mutate(
            $request,
            $id,
            self::POST,
            fn ($clinicId, $filialId, $user) => $service->post(
                $clinicId, $filialId, $id, $user
            )
        );
    }

    public function destroy(
        Request $request,
        int $id,
        StockTransferDraftService $service
    ): JsonResponse {
        return $this->mutate(
            $request,
            $id,
            self::DELETE,
            fn ($clinicId, $filialId, $user) => $service->delete(
                $clinicId, $filialId, $id, $user
            )
        );
    }

    /**
     * Пошук лише серед фізично наявних матеріалів складу
     * відправлення. Прострочені партії також переміщуються.
     */
    public function searchMaterials(Request $request, int $id): JsonResponse
    {
        return $this->authorized(
            $request,
            self::EDIT,
            function (int $clinicId, int $filialId, User $user) use ($request, $id) {
                $document = $this->document(
                    $clinicId, $filialId, $id, $user, self::EDIT, true
                );

                return $this->searchResults($request, (int) $document->store_from_id);
            }
        );
    }

    public function batches(Request $request, int $id): JsonResponse
    {
        return $this->authorized(
            $request,
            self::EDIT,
            function (int $clinicId, int $filialId, User $user) use ($request, $id) {
                $document = $this->document(
                    $clinicId, $filialId, $id, $user, self::EDIT, true
                );

                return $this->batchResults($request, (int) $document->store_from_id);
            }
        );
    }

    /**
     * Підбір для нової форми або зміненого заголовка чернетки.
     * ID відсутній при створенні; при редагуванні перевіряємо стару
     * чернетку та права на нову пару складів.
     */
    private function withSelectionContext(
        Request $request,
        StockTransferDraftService $service,
        Closure $callback
    ): JsonResponse {
        return $this->withClinicSchema(
            $request,
            function (int $clinicId, int $filialId, User $user) use ($request, $service, $callback) {
                $id = $request->validate([
                    'id' => ['nullable', 'integer', 'min:1'],
                ])['id'] ?? null;

                $permission = $id === null ? self::CREATE : self::EDIT;
                $this->authorizeFilial($user, $permission, $clinicId, $filialId);

                return DB::transaction(function () use (
                    $request, $service, $callback, $clinicId, $filialId, $user, $id
                ): JsonResponse {
                    if ($id !== null) {
                        $this->document(
                            $clinicId, $filialId, (int) $id, $user, self::EDIT, true, true
                        );
                    }

                    $data = $request->validate([
                        'store_from_id' => ['required', 'integer', 'min:1'],
                        'store_to_id' => ['required', 'integer', 'min:1', 'different:store_from_id'],
                        'clinic_id' => ['prohibited'],
                        'filial_id' => ['prohibited'],
                        'schema' => ['prohibited'],
                    ]);

                    $from = (int) $data['store_from_id'];
                    $service->authorizeSelection(
                        $clinicId,
                        $filialId,
                        $from,
                        (int) $data['store_to_id'],
                        $user,
                        $id === null
                    );

                    return $callback($from);
                });
            }
        );
    }

    public function searchSelectionMaterials(
        Request $request,
        StockTransferDraftService $service
    ): JsonResponse {
        return $this->withSelectionContext(
            $request, $service,
            fn (int $storeId) => $this->searchResults($request, $storeId)
        );
    }

    public function selectionBatches(
        Request $request,
        StockTransferDraftService $service
    ): JsonResponse {
        return $this->withSelectionContext(
            $request, $service,
            fn (int $storeId) => $this->batchResults($request, $storeId)
        );
    }

    private function searchResults(Request $request, int $storeId): JsonResponse
    {
        $data = $request->validate([
            'searchName' => ['nullable', 'string', 'max:255'],
        ]);

        $name = trim($data['searchName'] ?? '');

        if (mb_strlen($name) < 2) {
            return response()->json(['items' => []]);
        }

        $pattern = '%' . strtr($name, [
            '\\' => '\\\\',
            '%' => '\\%',
            '_' => '\\_',
        ]) . '%';

        $stock = DB::table('store_batches')
            ->where('store_id', $storeId)
            ->where('fact_qty_left', '>', 0)
            ->groupBy('material_id')
            ->selectRaw(
                'material_id, SUM(fact_qty_left) AS fact_qty_left,
                 COUNT(*) AS batches_count'
            );

        $items = DB::table('materials as m')
            ->joinSub($stock, 'stock', 'stock.material_id', '=', 'm.id')
            ->leftJoin('units as u', 'u.id', '=', 'm.unit_id')
            ->leftJoin('units as wu', 'wu.id', '=', 'm.weightunit_id')
            ->leftJoin('producers as p', 'p.id', '=', 'm.producer_id')
            ->where('m.is_kit', false)
            ->where(function (Builder $query) use ($pattern) {
                $query->where('m.name', 'ILIKE', $pattern)
                    ->orWhere('m.articul', 'ILIKE', $pattern);
            })
            ->orderBy('m.name')
            ->orderBy('m.id')
            ->limit(50)
            ->get([
                'm.id', 'm.name', 'm.articul', 'm.weight',
                'm.unit_id', 'm.weightunit_id', 'm.is_instrument',
                'm.expected_uses', 'm.producer_id',
                'p.name as producer_name',
                'u.name as unit_name',
                'wu.name as fact_unit_name',
                'stock.fact_qty_left',
                'stock.batches_count',
            ]);

        return response()->json(['items' => $items]);
    }

    private function batchResults(Request $request, int $storeId): JsonResponse
    {
        $data = $request->validate([
            'material_id' => ['required', 'integer', 'min:1'],
        ]);

        $items = DB::table('store_batches')
            ->where('store_id', $storeId)
            ->where('material_id', (int) $data['material_id'])
            ->where('fact_qty_left', '>', 0)
            ->orderByRaw('expiry_date ASC NULLS LAST')
            ->orderBy('arrived_at')
            ->orderBy('id')
            ->get([
                'id as batch_id',
                'material_id',
                'arrived_at',
                'expiry_date',
                'qty_left',
                'fact_qty_left',
                'cost_left',
                'price_per_unit',
                'uses_total',
                'uses_left',
                'instrument_history_unknown',
                'producer_id',
                'supplier_id',
            ]);

        return response()->json(['items' => $items]);
    }
}
