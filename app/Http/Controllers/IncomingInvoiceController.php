<?php

namespace App\Http\Controllers;

use App\Constants\Invoices;
use App\Http\Requests\InvoiceUpdateRequest;
use App\Models\ClinicFilial;
use App\Models\Currency;
use App\Models\CurrencyExchange;
use App\Models\InvoiceItems;
use App\Models\Material;
use App\Models\Store;
use App\Models\Invoice;
use App\Models\Supplier;
use App\Models\Tax;
use App\Models\Unit;
use App\Services\CustomerService;
use Illuminate\Http\Request;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use App\Services\AuditLogService;
use App\Services\ClinicSchemaService;


class IncomingInvoiceController extends Controller
{
    protected AuditLogService $auditLogService;
    protected ClinicSchemaService $schemaService;
    protected CustomerService $customerService;


    public function __construct(ClinicSchemaService $schemaService, AuditLogService $auditLogService, CustomerService $customerService)
    {
        $this->schemaService = $schemaService;
        $this->auditLogService = $auditLogService;
        $this->customerService = $customerService;
    }


    /**
     * Helper для работы с текущей схемой клиники
     */
    private function withClinicSchema(Request $request, \Closure $callback)
    {
        $clinicId = (int) $request->session()->get('clinic_id');
        if ($clinicId <= 0) {
            abort(403, 'Clinic not selected in session.');
        }

        $originalSearchPath = DB::select("SHOW search_path")[0]->search_path;

        try {
            // 🔹 Добавляем public и core в search_path, чтобы модели могли найти свои таблицы
            DB::statement("SET search_path TO clinic_{$clinicId}, public, core");
            return $callback($clinicId);
        } finally {
            DB::select("SELECT set_config('search_path', ?, false)", [$originalSearchPath]);
        }
    }
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        return $this->withClinicSchema($request, function($clinicId) use ($request) {
            if (!$request->user()->canClinic('invoice-incoming-all')) {
                return Inertia::render('Act/List', ['error' => 'Insufficient permissions']);
            }
            $clinic = $request->user()->clinicByFilial($clinicId);

            // Получаем доступные склады для филиала
            $filialId = $request->session()->get('filial_id');
            $storesData = Store::where('filial_id', '=', $filialId)->get();
            $allowedStoreIds = $storesData->pluck('id')->toArray();
            $currencyData = Currency::all();

            $schema = 'clinic_'.$clinicId;
            $limit = $request->limit ?? 20;
            $offset = $request->offset ?? 0;

            $dateFrom = $request->date_from ?: null;
            $dateTo = $request->date_to ?: null;
            $supplierId = $request->supplier_id ?: null;
            $search = $request->search ?: null;
            $paymentStatus = $request->payment_status ?: null;
            $selectedStoreId = $request->store_id ?: null;

            // Только склады текущего филиала; пустой список не означает все склады.
            if ($selectedStoreId !== null) {
                abort_unless(in_array((int) $selectedStoreId, array_map('intval', $allowedStoreIds), true), 403);
                $allowedStoreIds = [(int) $selectedStoreId];
            }
            $storeIdsPgArray = '{' . implode(',', array_map('intval', $allowedStoreIds)) . '}';
            // Вызов функции (ровно 9 параметров)
            $invoiceData = empty($allowedStoreIds) ? [] : DB::select("
            SELECT *
            FROM core.get_income_invoices_by_clinic(
                ?, 
                ?,
                ?,
                ?,
                ?,
                ?,
                ?,
                ?,
                ?
            )
        ", [
                $schema,
                $storeIdsPgArray,
                $supplierId,
                $dateFrom,
                $dateTo,
                $search,
                $paymentStatus,
                (int)$limit,
                (int)$offset
            ]);

            $suppliers = DB::table('suppliers')->select('id', 'name')->orderBy('name')->get();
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

            return Inertia::render('InvoiceIncoming/List', [
                'clinicData' => $clinic,
                'listData' => $invoiceData,
                'suppliers' => $suppliers,
                'paymentMethods' => $paymentMethods,
                'storesData' => $storesData,
                'currencyData' => $currencyData,
                'filters' => $request->only([
                    'search', 'store_id', 'supplier_id', 'payment_status', 'date_from', 'date_to'
                ]),
            ]);
        });
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request): Response {
        return $this->withClinicSchema($request, function($clinicId) use ($request) {
            if (!$request->user()->canClinic('invoice-incoming-create')) {
                return Inertia::render('Act/List', ['error' => 'Insufficient permissions']);
            }
            if ($request->user()->canClinic('invoice-incoming-create')) {
                $clinicData = $request->user()->clinicByFilial($clinicId);
                $filialId = $request->session()->get('filial_id');
                $storeData = Store::where('filial_id', $request->session()->get('filial_id'))->get();
                $currencyData = Currency::all();
                $unitsData = Unit::all();
                $taxData = Tax::all();
                $typeData = array();
                $formData = new Invoice();
                $lastInvoiceNum = DB::table('invoices')
                    // ->where('clinic_id', $clinicData->id)
                    ->max('invoice_number');
                if (!$lastInvoiceNum) {
                    $num = 1;
                } else {
                    $maxNum = (explode('-', $lastInvoiceNum));
                    if (intval($maxNum[1])) {
                        $num = intval($maxNum[1]);
                    }
                    ++$num;
                }
                $formData->invoice_number = date("dmy").'-'.$paddedNumber = str_pad($num, 7, '0', STR_PAD_LEFT);;
                $producerData = Supplier::all();
                $customerData = $this->customerService->getEmploeeClinicFilialData($clinicId, $filialId);

                return Inertia::render('InvoiceIncoming/Create', [
                    'clinicData' => $clinicData,
                    'filialData' => $storeData,
                    'formData' => $formData,
                    'storeData' => $storeData,
                    'customerData' => $customerData,
                    'producerData' => $producerData,
                    'statusData' => Invoices::INVOICE_STATUSES,
                    'typeData' => $typeData,
                    'currencyData' => $currencyData,
                    'unitsData' => $unitsData,
                    'taxData' => $taxData
                ]);
            } else {
                return Inertia::render('Layouts/NoPermission', [
                ]);
            }
        });


    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Request $request, $id) {
        return $this->withClinicSchema($request, function($clinicId) use ($request, $id) {
            if ($request->user()->canClinic('invoice-incoming-edit')) {
                $clinicData = $request->user()->clinicByFilial($clinicId);
                $storeData = Store::where('filial_id', $request->session()->get('filial_id'))->get();

                $typeData = array();
                $unitsData = Unit::all();
                $storeName = '';
                $formData = Invoice::query()
                    ->where('document_type', 'income')
                    ->where('filial_id', $request->session()->get('filial_id'))
                    ->findOrFail($id);

                $currencyData = Currency::all();
                $taxData = Tax::all();;
                $rowData = $this->incomingRows($id, $formData->status);
                if (count($rowData) == 0) {
                    return Inertia::render('Exceptions/NoFound', [
                        'message' => 'No data found'
                    ]);
                }
                $producerData = Supplier::all();
                $customerData = $this->customerService->getEmploeeClinicFilialData($clinicId, $request->session()->get('filial_id'));
                if ($formData->status === 'posted') {
                    $currencyData = Currency::all();
                    $storeName = '';
                    foreach ($storeData as $store) {
                        if ($store->id == $formData->store_id) {
                            $storeName = $store->name;
                        }
                    }
                    $currencyData = Currency::where('id', '=', $formData->currency_id)->first();
                    $producerData = Supplier::where('id', '=', $formData->supplier_id)->first();
                    $taxData = Tax::where('id', '=', $formData->tax_id)->first();
                    return Inertia::render('InvoiceIncoming/View', [
                        'clinicData' => $clinicData,
                        'filialData' => $storeData,
                        'formData' => $formData,
                        'formRowData' => $rowData,
                        'storeData' => $storeName,
                        'customerData' => $customerData,
                        'producerData' => $producerData,
                        'statusData' => Invoices::INVOICE_STATUSES,
                        'typeData' => $typeData,
                        'currencyData' => $currencyData,
                        'unitsData' => $unitsData,
                        'taxData' => $taxData
                    ]);

                } else {
                    return Inertia::render('InvoiceIncoming/Edit', [
                        'clinicData' => $clinicData,
                        'filialData' => $storeData,
                        'formData' => $formData,
                        'formRowData' => $rowData,
                        'storeData' => $storeData,
                        'customerData' => $customerData,
                        'producerData' => $producerData,
                        'statusData' => Invoices::INVOICE_STATUSES,
                        'typeData' => $typeData,
                        'currencyData' => $currencyData,
                        'unitsData' => $unitsData,
                        'taxData' => $taxData
                    ]);
                }

            } else {
                return Inertia::render('Layouts/NoPermission', [
                ]);
            }
        });
    }

    public function view(Request $request, $id) {
        return $this->withClinicSchema($request, function($clinicId) use ($request, $id) {
            if ($request->user()->canClinic('invoice-incoming-edit')) {
                $clinicData = $request->user()->clinicByFilial($clinicId);
                $storeData = Store::where('filial_id', $request->session()->get('filial_id'))->get();

                $typeData = array();
                $unitsData = Unit::all();
                $storeName = '';
                $formData = Invoice::query()
                    ->where('document_type', 'income')
                    ->where('filial_id', $request->session()->get('filial_id'))
                    ->findOrFail($id);

                $currencyData = Currency::all();
                $taxData = Tax::all();;
                $rowData = $this->incomingRows($id, $formData->status);
                if (count($rowData) == 0) {
                    return Inertia::render('Exceptions/NoFound', [
                        'message' => 'No data found'
                    ]);
                }
                $producerData = Supplier::all();
                $customerData = $this->customerService->getEmploeeClinicFilialData($clinicId, $request->session()->get('filial_id'));
                if ($formData->status === 'posted') {
                    $currencyData = Currency::all();
                    $storeName = '';
                    foreach ($storeData as $store) {
                        if ($store->id == $formData->store_id) {
                            $storeName = $store->name;
                        }
                    }
                    $currencyData = Currency::where('id', '=', $formData->currency_id)->first();
                    $producerData = Supplier::where('id', '=', $formData->supplier_id)->first();
                    $taxData = Tax::where('id', '=', $formData->tax_id)->first();
                    return Inertia::render('InvoiceIncoming/View', [
                        'clinicData' => $clinicData,
                        'filialData' => $storeData,
                        'formData' => $formData,
                        'formRowData' => $rowData,
                        'storeData' => $storeName,
                        'customerData' => $customerData,
                        'producerData' => $producerData,
                        'statusData' => Invoices::INVOICE_STATUSES,
                        'typeData' => $typeData,
                        'currencyData' => $currencyData,
                        'unitsData' => $unitsData,
                        'taxData' => $taxData
                    ]);

                } else {
                    return Inertia::render('InvoiceIncoming/Edit', [
                        'clinicData' => $clinicData,
                        'filialData' => $storeData,
                        'formData' => $formData,
                        'formRowData' => $rowData,
                        'storeData' => $storeData,
                        'customerData' => $customerData,
                        'producerData' => $producerData,
                        'statusData' => Invoices::INVOICE_STATUSES,
                        'typeData' => $typeData,
                        'currencyData' => $currencyData,
                        'unitsData' => $unitsData,
                        'taxData' => $taxData
                    ]);
                }

            } else {
                return Inertia::render('Layouts/NoPermission', [
                ]);
            }
        });
    }


    /**
     * Display the specified resource.
     */
    public function show(Request $request, $id) {
        //
        if ($request->user()->canClinic('invoice-incoming-view')) {
            $filial = ClinicFilial::find($id);
            return Inertia::render('Store/FilialView', [
                'filialData' => $filial,
            ]);
        } else {

        }
    }

    public function update(InvoiceUpdateRequest $request)
    {
        try {
            return $this->withClinicSchema(
                $request,
                function ($clinicId) use ($request) {

                    $data = $request->validated();

                    $filialId = (int) $request->session()->get('filial_id');
                    $schema = 'clinic_' . (int) $clinicId;

                    abort_unless($filialId > 0, 403, 'Filial not selected');

                    $permission = !empty($data['id'])
                        ? 'invoice-incoming-edit'
                        : 'invoice-incoming-create';

                    abort_unless(
                        $request->user()->canClinic($permission),
                        403,
                        'No permission'
                    );

                    return DB::transaction(function () use (
                        $data,
                        $filialId,
                        $schema
                    ) {

                        // -----------------------------------------
                        // 1. Проверяем существующий документ
                        // -----------------------------------------

                        if (!empty($data['id'])) {

                            $invoice = Invoice::query()
                                ->where('document_type', 'income')
                                ->where('filial_id', $filialId)
                                ->lockForUpdate()
                                ->findOrFail($data['id']);

                            abort_unless(
                                $invoice->status === 'draft',
                                409,
                                'Проведену накладну не можна змінювати.'
                            );

                            $hasBatches = DB::table('store_batches')
                                ->where('invoice_id', $invoice->id)
                                ->exists();

                            abort_if(
                                $hasBatches,
                                409,
                                'Накладна вже має складські партії.'
                            );

                        } else {
                            $invoice = new Invoice();
                        }

                        // -----------------------------------------
                        // 2. Проверяем склад и справочники
                        // -----------------------------------------

                        $store = Store::query()
                            ->where('filial_id', $filialId)
                            ->findOrFail($data['store_id']);

                        Supplier::findOrFail($data['supplier_id']);
                        Currency::findOrFail($data['currency_id']);

                        $tax = Tax::findOrFail($data['tax_id']);

                        // -----------------------------------------
                        // 3. Сохраняем шапку документа
                        // -----------------------------------------

                        $invoice->invoice_number = $data['invoice_number'];
                        $invoice->invoice_date = $data['invoice_date'];

                        $invoice->supplier_id = $data['supplier_id'];
                        $invoice->customer_id = $data['customer_id'];
                        $invoice->store_id = $store->id;

                        $invoice->filial_id = $filialId;

                        $invoice->type = 'income';
                        $invoice->document_type = 'income';

                        // До завершения всех операций — черновик
                        $invoice->status = 'draft';

                        $invoice->tax_id = $data['tax_id'];
                        $invoice->currency_id = $data['currency_id'];
                        $invoice->ttn = $data['ttn'] ?? null;

                        $rate = CurrencyExchange::query()
                            ->where('currency_id', $data['currency_id'])
                            ->whereDate('rate_date', '<=', $data['invoice_date'])
                            ->orderByDesc('rate_date')
                            ->first();

                        $invoice->currency_rate = $rate->rate_value ?? 1;

                        $invoice->total_amount = 0;

                        $invoice->save();

                        $invoiceId = $invoice->id;

                        // -----------------------------------------
                        // 4. Удаляем только позиции черновика
                        // -----------------------------------------

                        DB::table('invoice_items')
                            ->where('invoice_id', $invoiceId)
                            ->delete();

                        // Никаких удалений store_batches,
                        // store_movements или store_balances!

                        // -----------------------------------------
                        // 5. Сохраняем позиции
                        // -----------------------------------------

                        foreach ($data['rows'] as $rowIndex => $row) {
                            $path = "rows.{$rowIndex}";
                            $material = Material::findOrFail($row['product_id']);
                            $isKit = filter_var($row['is_kit'] ?? false, FILTER_VALIDATE_BOOLEAN);
                            if ($isKit !== (bool) $material->is_kit) {
                                $this->invalidIncomingRow($path, 'Тип позиції не відповідає довіднику.');
                            }
                            if (!$isKit) {
                                $this->saveIncomingMaterial($invoiceId, $row, $material, $path);
                                continue;
                            }

                            Unit::findOrFail($row['unit_id']);
                            if ((int) $row['unit_id'] !== (int) $material->unit_id) {
                                $this->invalidIncomingRow($path, 'Невірна одиниця комплекту.');
                            }
                            $children = $row['kit_items'];
                            $allowed = DB::table('material_kit_items')
                                ->where('kit_id', $material->id)->pluck('material_id')
                                ->map(fn ($id) => (int) $id)->all();
                            $childMaterials = [];
                            $commonUnit = null;
                            foreach ($children as $i => $child) {
                                $childPath = "{$path}.kit_items.{$i}";
                                $component = Material::findOrFail($child['product_id']);
                                if (!in_array((int) $component->id, $allowed, true) || $component->is_kit) {
                                    $this->invalidIncomingRow($childPath, 'Матеріал не належить комплекту.');
                                }
                                // Поки підтримуємо однорідні комплекти без перерахунку фасовки.
                                if ((int) $component->unit_id !== (int) $component->weightunit_id
                                    || (float) $component->weight !== 1.0
                                    || (int) $child['unit_id'] !== (int) $component->unit_id
                                    || (float) $child['quantity'] !== (float) $child['fact_qty']
                                    || ($commonUnit !== null && $commonUnit !== (int) $component->weightunit_id)) {
                                    $this->invalidIncomingRow($childPath, 'Змішані одиниці або фасовки комплекту поки не підтримуються.');
                                }
                                $commonUnit = (int) $component->weightunit_id;
                                $childMaterials[$i] = $component;
                            }
                            $parentId = DB::table('invoice_items')->insertGetId([
                                'invoice_id' => $invoiceId, 'material_id' => $material->id,
                                'qty' => 1, 'fact_qty' => null, 'pack_qty' => null,
                                'price' => $row['price'], 'total' => $row['price'], 'price_per_unit' => 0,
                                'pack_unit_id' => $row['unit_id'], 'unit_id' => null,
                                'is_kit' => true, 'parent_item_id' => null, 'expiry_date' => null,
                                'created_at' => now(), 'updated_at' => now(),
                            ]);
                            $allocated = $this->allocateIncomingKit($row['price'], $children);
                            foreach ($children as $i => $child) {
                                $child['price'] = $allocated[$i];
                                $this->saveIncomingMaterial($invoiceId, $child, $childMaterials[$i], "{$path}.kit_items.{$i}", $parentId);
                            }
                        }

                        // Точна десяткова арифметика PostgreSQL; дочірні рядки не дублюють підсумок.
                        $totals = DB::selectOne('SELECT net, vat, net + vat AS gross FROM (
                            SELECT net, round(net * CAST(? AS numeric) / 100, 2) AS vat FROM (
                                SELECT COALESCE(sum(total), 0) AS net FROM invoice_items
                                WHERE invoice_id = ? AND parent_item_id IS NULL
                            ) n
                        ) t', [$tax->rate ?? 0, $invoiceId]);
                        $totalAmount = $totals->net;
                        $vatAmount = $totals->vat;
                        $totalWithVat = $totals->gross;

                        $limits = DB::selectOne('SELECT CASE WHEN
                            abs(CAST(? AS numeric)) < 1000000000000
                            AND abs(CAST(? AS numeric)) < 1000000000000
                            AND abs(CAST(? AS numeric)) < 10000000000
                            THEN 1 ELSE 0 END AS fits',
                            [$totalAmount, $vatAmount, $totalWithVat]);
                        if ((int) $limits->fits !== 1) {
                            throw ValidationException::withMessages([
                                'rows' => 'Перевищено допустиму суму накладної з урахуванням ПДВ.',
                            ]);
                        }

                        $invoice->net_amount = $totalAmount;
                        $invoice->total_tax = $vatAmount;
                        $invoice->total_amount = $totalWithVat;

                        $invoice->save();

                        // -----------------------------------------
                        // 7. Проведение документа
                        // -----------------------------------------

                        if ($data['status'] === 'posted') {

                            // Защита от повторной финансовой записи
                            $hasSupplierMovement = DB::table('supplier_movements')
                                ->where('document_type', 'income')
                                ->where('document_id', $invoiceId)
                                ->exists();

                            abort_if(
                                $hasSupplierMovement,
                                409,
                                'Накладна вже має фінансові проводки.'
                            );

                            // Создание партий и складских движений
                            DB::statement(
                                'SELECT core.post_invoice(?, ?)',
                                [$schema, $invoiceId]
                            );

                            // Задолженность поставщику
                            DB::table('supplier_movements')->insert([
                                'supplier_id' => $invoice->supplier_id,
                                'document_type' => 'income',
                                'document_id' => $invoiceId,

                                'total_sum' => $totalWithVat,
                                'net_sum' => $totalAmount,
                                'tax_sum' => $vatAmount,

                                'tax_type' => $invoice->tax_id,
                                'currency_id' => $invoice->currency_id,

                                'created_at' => $invoice->invoice_date,
                                'updated_at' => now(),
                            ]);

                            // Статус меняем только после успешных операций
                            $invoice->status = 'posted';
                            $invoice->save();
                        }

                        return redirect()->route('invoice.incoming.index');

                    });
                }
            );
        } catch (QueryException $e) {
            if ((string) ($e->errorInfo[0] ?? $e->getCode()) !== '22003') {
                throw $e;
            }

            throw ValidationException::withMessages([
                'rows' => 'Перевищено допустиму суму, собівартість або складський залишок.',
            ]);
        }
    }


    private function invalidIncomingRow(string $path, string $message): never
    {
        throw \Illuminate\Validation\ValidationException::withMessages([$path => $message]);
    }

    private function allocateIncomingKit($price, array $children): array
    {
        // Метод найбільших залишків, порядок рядків вирішує рівні залишки.
        $weights = array_values(array_map(fn ($child) => (string) $child['quantity'], $children));
        $rows = DB::select(<<<'SQL'
            WITH weights AS (
                SELECT ord, value::numeric AS qty
                FROM jsonb_array_elements_text(CAST(? AS jsonb)) WITH ORDINALITY AS w(value, ord)
            ), shares AS (
                SELECT ord, CAST(? AS numeric) * 100 AS cents,
                       qty, sum(qty) OVER () AS total_qty FROM weights
            ), parts AS (
                SELECT ord, cents, div(cents * qty, total_qty) AS base,
                       mod(cents * qty, total_qty) AS remainder FROM shares
            ), ranked AS (
                SELECT *, row_number() OVER (ORDER BY remainder DESC, ord) AS rank,
                       cents - sum(base) OVER () AS extra FROM parts
            )
            SELECT ord, ((base + CASE WHEN rank <= extra THEN 1 ELSE 0 END) / 100)::numeric(16,2) AS amount
            FROM ranked ORDER BY ord
            SQL, [json_encode($weights, JSON_THROW_ON_ERROR), $price]);
        return array_map(fn ($row) => (string) $row->amount, $rows);
    }

    private function saveIncomingMaterial($invoiceId, array $row, Material $material, string $path, $parentId = null): void
    {
        Unit::findOrFail($row['unit_id']);
        Unit::findOrFail($row['fact_unit_id']);
        if ($material->is_kit || (int) $material->weightunit_id !== (int) $row['fact_unit_id']) {
            $this->invalidIncomingRow($path, 'Одиниця фактичної кількості або тип матеріалу не відповідає довіднику.');
        }
        if ($material->is_instrument && ((int) $material->expected_uses <= 0
            || floor((float) $row['fact_qty']) !== (float) $row['fact_qty'])) {
            $this->invalidIncomingRow($path, 'Інструмент повинен мати цілу фактичну кількість та додатний ресурс.');
        }
        $unitCost = DB::selectOne('SELECT round(CAST(? AS numeric) / CAST(? AS numeric), 8) AS cost',
            [$row['price'], $row['fact_qty']])->cost;
        $limit = DB::selectOne('SELECT CASE WHEN abs(CAST(? AS numeric)) < 1000000000000
            THEN 1 ELSE 0 END AS fits', [$unitCost]);
        if ((int) $limit->fits !== 1) {
            $this->invalidIncomingRow($path, 'Перевищено допустиму собівартість одиниці матеріалу.');
        }
        DB::table('invoice_items')->insert([
            'invoice_id' => $invoiceId, 'material_id' => $material->id,
            'qty' => $row['quantity'], 'fact_qty' => $row['fact_qty'],
            'price' => $row['price'], 'total' => $row['price'], 'price_per_unit' => $unitCost,
            'pack_unit_id' => $row['unit_id'], 'unit_id' => $row['fact_unit_id'],
            'pack_qty' => (int) $material->unit_id === (int) $row['unit_id'] ? $material->weight : null,
            'expiry_date' => $row['expiry_date'] ?? null,
            'is_kit' => false, 'parent_item_id' => $parentId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function incomingRows($invoiceId, string $status)
    {
        $rows = DB::table('invoice_items as ii')
            ->leftJoin('materials as m', 'm.id', '=', 'ii.material_id')
            ->where('ii.invoice_id', $invoiceId)
            ->select('ii.*', 'ii.qty as quantity', 'm.name as product',
                'm.articul', 'm.is_instrument', 'm.expected_uses',
                'm.weightunit_id as catalog_fact_unit_id')
            ->orderBy('ii.id')->get();
        $children = $rows->filter(fn ($row) => $row->parent_item_id !== null)->groupBy('parent_item_id');
        return $rows->filter(fn ($row) => $row->parent_item_id === null)
            ->map(function ($row) use ($children, $status) {
                $row->is_kit = (bool) $row->is_kit;
                $row->fact_unit_id = $status === 'draft' && $row->pack_unit_id === null
                    ? $row->catalog_fact_unit_id : $row->unit_id;
                if ($row->is_kit) {
                    $row->kit_items = $children->get($row->id, collect())->map(fn ($child) => [
                        'material_id' => $child->material_id,
                        'name' => $child->product,
                        'articul' => $child->articul,
                        'quantity' => (string) $child->fact_qty,
                        'unit_id' => $child->pack_unit_id,
                        'weightunit_id' => $child->unit_id,
                        'is_instrument' => (bool) $child->is_instrument,
                        'expected_uses' => $child->expected_uses,
                        'expiry_date' => $child->expiry_date ? substr((string) $child->expiry_date, 0, 10) : '',
                        'price' => (string) $child->price,
                        'total' => (string) $child->total,
                    ])->values()->all();
                }
                return $row;
            })->values();
    }

    public function payment(Request $request)
    {
        return $this->withClinicSchema($request, function ($clinicId) use ($request) {
            $schema = "clinic_{$clinicId}";
            abort_unless($request->user()->canClinic('invoice-incoming-edit'), 403);
            $request->validate([
                'invoiceId' => ['required', 'integer', 'min:1'],
                'amount' => ['required', 'numeric', 'gt:0'],
                'currency_rate' => ['nullable', 'numeric', 'gt:0'],
                'currency_id' => ['required', 'integer', 'min:1'],
                'paymentMethodId' => ['required', 'integer', 'min:1'],
            ]);
            $invoice = Invoice::query()
                ->where('document_type', 'income')
                ->where('filial_id', $request->session()->get('filial_id'))
                ->where('status', 'posted')
                ->findOrFail($request->invoiceId);
            abort_unless(DB::table('payment_methods')->where('id', $request->paymentMethodId)
                ->where('currency_id', $request->currency_id)->exists(), 422, 'Invalid payment account');

            $amountInput = (float) $request->amount; // Сумма в валюте оплаты
            $currencyRate = (float) $request->currency_rate ?: 1.0; // Курс (если пустой/нулевой, то 1)

            // Считаем эквивалент в базовой валюте (для погашения долга по накладной)
            $totalSumInBaseCurrency = $amountInput * $currencyRate;

            // Заворачиваем всё в транзакцию для безопасности данных
            DB::transaction(function () use ($schema, $invoice, $request, $amountInput, $currencyRate, $totalSumInBaseCurrency) {

                // 1. Запись в движение средств по поставщику
                DB::table("{$schema}.supplier_movements")->insert([
                    'supplier_id'     => $invoice->supplier_id,
                    'document_type'   => 'payment',
                    'document_id'     => $invoice->id,
                    'total_sum'       => $totalSumInBaseCurrency,
                    'net_sum'         => $totalSumInBaseCurrency,
                    'tax_sum'         => 0,
                    'currency_id'     => $request->currency_id,
                    'currency_rate'   => $currencyRate,
                    'currency_amount' => $amountInput,
                    'created_at'      => now(),
                    'updated_at'      => now(),
                ]);

                // 2. Создание документа оттока денег
                $moneyOutId = DB::table("{$schema}.money_out")->insertGetId([
                    'document_number' => $invoice->invoice_number,
                    'document_date'   => now(),
                    'status'          => 'posted',
                    'filial_id'       => $invoice->filial_id,
                    'account_id'      => $request->paymentMethodId,
                    'customer_id'     => $request->user()->id,
                    'currency_id'     => $request->currency_id,
                    'amount'          => $amountInput,
                    'payed_document'  => 'invoice',
                    'payed_document_id' => $invoice->id,
                    'created_at'      => now(),
                    'updated_at'      => now(),
                ]);

                // 3. Вызов функции движения по кассе/счёту
                DB::statement("SELECT core.add_money_movement(?, ?, ?, ?, ?, ?)", [
                    $schema,
                    $request->paymentMethodId,
                    'money_out',
                    $moneyOutId,
                    $amountInput,
                    -1
                ]);
            });

            return redirect()->back();
        });
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, int $id)
    {
        $filialId = (int) session('filial_id');

        abort_if($filialId <= 0, 403);

        return $this->withClinicSchema($request, function () use ($id, $filialId) {

            // Проверяем разрешение после переключения схемы
            abort_unless(
                auth()->user()->canClinic('invoice-incoming-delete'),
                403
            );

            DB::transaction(function () use ($id, $filialId) {

                $invoice = Invoice::query()
                    ->where('document_type', 'income')
                    ->where('filial_id', $filialId)
                    ->lockForUpdate()
                    ->findOrFail($id);

                abort_unless(
                    $invoice->status === 'draft',
                    409,
                    'Видаляти можна лише чернетки накладних.'
                );

                $hasBatches = DB::table('store_batches')
                    ->where('invoice_id', $invoice->id)
                    ->exists();

                abort_if(
                    $hasBatches,
                    409,
                    'Накладна має пов’язані складські партії.'
                );

                $hasMovements = DB::table('store_movements')
                    ->where('document_type', 'income')
                    ->where('document_id', $invoice->id)
                    ->exists();

                abort_if(
                    $hasMovements,
                    409,
                    'Накладна має пов’язані складські рухи.'
                );

                $hasSupplierMovements = DB::table('supplier_movements')
                    ->where('document_type', 'income')
                    ->where('document_id', $invoice->id)
                    ->exists();

                abort_if(
                    $hasSupplierMovements,
                    409,
                    'Накладна має пов’язані фінансові операції.'
                );

                DB::table('invoice_items')
                    ->where('invoice_id', $invoice->id)
                    ->delete();

                $invoice->delete();
            });

            return redirect()
                ->route('invoice.incoming.index')
                ->with('success', 'Чернетку накладної видалено.');
        });
    }
}
