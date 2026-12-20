<?php

namespace App\Http\Controllers;

use App\Constants\Invoices;
use App\Http\Requests\InvoiceUpdateRequest;
use App\Models\Clinic;
use App\Models\ClinicFilial;
use App\Models\Currency;
use App\Models\StoreBatches;
use App\Models\StoreMovements;
use App\Models\InvoiceItems;
use App\Models\Act;
use App\Models\ActItem;
use App\Models\InvoiceStatus;
use App\Models\InvoiceType;
use App\Models\Patient;
use App\Models\Supplier;
use App\Models\Tax;
use App\Models\Unit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use App\Services\AuditLogService;
use App\Services\ClinicSchemaService;


class ReportController extends Controller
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


    

    public function balance(Request $request)
    {
        return $this->withClinicSchema($request, function($clinicId) use ($request) {
            if (!$request->user()->canClinic('store-all')) {
                return Inertia::render('Report/Balance', ['error' => 'Insufficient permissions']);
            }
            $clinic = $request->user()->clinicByFilial($clinicId);
            $filials = ClinicFilial::where('clinic_id', $clinicId)->get();
            $dateFrom = $request->input('date_from', now()->startOfWeek()->format('Y-m-d'));
            $dateTo = $request->input('date_to', now()->endOfWeek()->format('Y-m-d'));
            return Inertia::render('Report/Balance', [
                'clinicData' => $clinic,
                'filials'   => $filials,
                'dateFrom'  => $dateFrom,
                'dateTo'    => $dateTo,
            ]);
        });
    }

    public function invoices(Request $request) {
        return $this->withClinicSchema($request, function($clinicId) use ($request) {
            if (!$request->user()->canClinic('producer-all')) {
                return Inertia::render('Report/Invoices', ['error' => 'Insufficient permissions']);
            }
            $clinic = $request->user()->clinicByFilial($clinicId);
            $filials = ClinicFilial::where('clinic_id', $clinicId)->get();
            $dateFrom = $request->input('date_from', now()->startOfWeek()->format('Y-m-d'));
            $dateTo = $request->input('date_to', now()->endOfWeek()->format('Y-m-d'));
            $suppliersData = DB::table('suppliers')
                ->select('suppliers.*')
                ->orderBy('name')->get();
            
            return Inertia::render('Report/Invoices', [
                'clinicData' => $clinic,
                'filials'   => $filials,
                'dateFrom'  => $dateFrom,
                'dateTo'    => $dateTo,
                'suppliers' => $suppliersData
            ]);
        });
    }

    

    public function fetchPatient(Request $request, $value) {
        return $this->withClinicSchema($request, function($clinicId) use ($request, $value) {
            return Patient::leftJoin('core.users', 'core.users.id', '=', 'patients.user_id')
                ->select('patients.id', 'core.users.first_name', 'core.users.last_name', 'core.users.email', 'core.users.name')
                ->where('core.users.name', 'like', "%{$value}%")
                ->orWhere('core.users.email', 'like', "%{$value}%")
                ->orWhere('core.users.first_name', 'like', "%{$value}%")
                ->orWhere('core.users.last_name', 'like', "%{$value}%")
                ->get();
        });
    }

    public function generateBalanceReport(Request $request) {
        return $this->withClinicSchema($request, function($clinicId) use ($request) {
            $clinic = $request->user()->clinicByFilial($clinicId);
            $params = $request->get('values');
            $filialId = $params['filial_id'];
            $dateFrom = $params['dateFrom'];
            $dateTo = $params['dateTo'];
            $patientId = $params['patient_id'];

            $pid = $patientId ?? 'NULL';
            $fid = $filialId ?? 'NULL';

            $query = "SELECT * FROM core.balance_documents('clinic_{$clinicId}', {$pid}, {$fid});";
            $result = DB::select($query);

            return response()->json($result);
        });
    }



    public function generateInvoicesReport(Request $request)
    {
        return $this->withClinicSchema($request, function ($clinicId) use ($request) {
            $params = $request->get('values');
            $dateFrom = $params['dateFrom'] ?? null;
            $dateTo = $params['dateTo'] ?? null;
            $supplierId = $params['supplier_id'] ?? null;

            $sid = ($supplierId && $supplierId !== '') ? (int)$supplierId : 'NULL';
            $df = $dateFrom ? DB::getPdo()->quote($dateFrom) : 'NULL';
            $dt = $dateTo ? DB::getPdo()->quote($dateTo) : 'NULL';
            $s_ids = 'NULL'; // p_store_ids is BIGINT[]

            $query = "SELECT * FROM core.get_supplier_ledger_by_clinic('clinic_{$clinicId}', {$sid}, {$s_ids}, {$df}, {$dt});";
            $result = DB::select($query);

            return response()->json($result);
        });
    }

    public function monthlyReport(Request $request)
    {
        return $this->withClinicSchema($request, function($clinicId) use ($request) {
            $schema = "clinic_{$clinicId}";

            $month = $request->input('month', now()->format('m'));
            $year = $request->input('year', now()->format('Y'));

            // 1. Отримуємо всіх співробітників з їхніми базовими ставками
            $employees = DB::table("{$schema}.employee_salary_settings as ess")
                ->join('core.users as u', 'ess.user_id', '=', 'u.id')
                ->select('u.id as user_id', 'u.first_name', 'u.last_name', 'ess.base_salary', 'ess.id as setting_id')
                ->get();

            $reportData = [];

            foreach ($employees as $emp) {
                // 2. Отримуємо комісії по категоріях для цього лікаря [category_id => percentage]
                $commissions = DB::table("{$schema}.employee_category_commissions")
                    ->where('employee_salary_setting_id', $emp->setting_id)
                    ->pluck('percentage', 'category_id')
                    ->toArray();

                // 3. Збираємо всі візити (schedulers) лікаря за обраний місяць/рік
                $schedulers = DB::table("{$schema}.schedulers")
                    ->where('doctor_id', $emp->user_id)
                    ->whereYear('event_date', $year)
                    ->whereMonth('event_date', $month)
                    ->select('services', 'total_price')
                    ->get();

                $totalCommission = 0;
                $totalServicesAmount = 0;

                foreach ($schedulers as $schedule) {
                    // Демодуємо JSON-послуги з поля services (як у твоєму прикладі)
                    $services = json_decode($schedule->services, true);

                    if (is_array($services)) {
                        foreach ($services as $service) {
                            $price = (float)($service['total_price'] ?? $service['price'] ?? 0);
                            $categoryId = (int)($service['category_id'] ?? 0);
                            $qty = (int)($service['qty'] ?? 1);

                            $itemTotal = $price * $qty;
                            $totalServicesAmount += $itemTotal;

                            // Шукаємо персональний відсоток для цієї категорії прайсу
                            $percentage = $commissions[$categoryId] ?? 0;

                            // Додаємо бонус до загальної комісії лікаря
                            $totalCommission += ($itemTotal * $percentage) / 100;
                        }
                    }
                }

                $totalPayout = (float)$emp->base_salary + $totalCommission;

                $reportData[] = [
                    'user_id' => $emp->user_id,
                    'full_name' => "{$emp->last_name} {$emp->first_name}",
                    'base_salary' => (float)$emp->base_salary,
                    'services_amount' => (float)$totalServicesAmount,
                    'total_commission' => (float)$totalCommission,
                    'total_payout' => (float)$totalPayout,
                ];
            }

            return Inertia::render('Report/SalaryReport', [
                'reportData' => $reportData,
                'filters' => [
                    'month' => $month,
                    'year' => $year,
                ],
            ]);
        });
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Invoice $invoice) {
        //
    }
}
