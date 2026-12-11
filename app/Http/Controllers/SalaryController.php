<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use App\Http\Requests\SalarySettingsRequest;
use App\Services\SalaryService;
use Illuminate\Http\RedirectResponse;

class SalaryController extends Controller
{
    private function withClinicSchema(
        Request $request,
        \Closure $callback
    ) {
        $clinicId = (int) $request->session()->get('clinic_id');
        $filialId = (int) $request->session()->get('filial_id');

        abort_if(!$clinicId || !$filialId, 403);

        $originalSearchPath = DB::select(
            "SHOW search_path"
        )[0]->search_path;

        try {
            DB::statement(
                "SET search_path TO clinic_{$clinicId}, public, core"
            );

            return $callback($clinicId, $filialId);
        } finally {
            DB::statement(
                "SET search_path TO {$originalSearchPath}"
            );
        }
    }

    /**
     * Індивідуальні умови оплати праці співробітника.
     */
    public function employee(
        Request $request,
        int $userId
    ): Response {
        return $this->withClinicSchema(
            $request,
            function ($clinicId, $filialId) use ($request, $userId) {

                // 1. Перевірка прав доступу
                abort_unless(
                    $request->user()->canClinic('customer-edit'),
                    403
                );

                $schema = "clinic_{$clinicId}";

                $clinicData = $request->user()
                    ->clinicByFilial($clinicId);

                abort_unless($clinicData, 403);

                // 2. Поточний філіал
                $filial = DB::table("{$schema}.clinic_filials")
                    ->where('id', $filialId)
                    ->where('clinic_id', $clinicId)
                    ->first();

                abort_unless($filial, 404);

                // 3. Співробітник поточного філіалу
                $employee = DB::table('core.users as u')
                    ->join('core.clinic_user as cu', function ($join) use ($clinicId) {
                        $join->on('cu.user_id', '=', 'u.id')
                            ->where('cu.clinic_id', $clinicId);
                    })
                    ->join("{$schema}.clinic_filial_user as cfu", function ($join) use ($clinicId, $filialId) {
                        $join->on('cfu.user_id', '=', 'u.id')
                            ->where('cfu.clinic_id', $clinicId)
                            ->where('cfu.filial_id', $filialId);
                    })
                    ->where('u.id', $userId)
                    ->select(
                        'u.id',
                        'u.first_name',
                        'u.last_name',
                        'cu.avatar',
                        'cfu.role_id',
                        'cfu.color'
                    )
                    ->first();

                abort_unless($employee, 404);

                // 4. Загальні налаштування оплати праці
                $branchSettings = DB::table("{$schema}.salary_settings")
                    ->where('filial_id', $filialId)
                    ->first();

                // Значення за замовчуванням,
                // якщо налаштування ще не створені
                if (!$branchSettings) {
                    $branchSettings = [
                        'filial_id' => $filialId,
                        'shift_minutes' => 240,
                        'deduct_material_cost' => false,
                        'admin_time_source' => 'clinic_hours',
                    ];
                }

                // 5. Договори співробітника в поточному філіалі
                $contracts = DB::table("{$schema}.salary_contracts")
                    ->where('user_id', $userId)
                    ->where('filial_id', $filialId)
                    ->orderByDesc('valid_from')
                    ->orderByDesc('id')
                    ->get();

                // 6. Чинні на сьогодні умови оплати
                $today = now()->toDateString();

                $contract = $contracts->first(
                    fn ($item) =>
                        $item->valid_from <= $today
                        && (
                            $item->valid_to === null
                            || $item->valid_to >= $today
                        )
                );
                $historyRates = DB::table("{$schema}.salary_service_rates")
                    ->whereIn('salary_contract_id', $contracts->pluck('id'))
                    ->select(
                        'salary_contract_id',
                        'pricing_id',
                        'doctor_percent',
                        'assistant_percent'
                    )
                    ->get()
                    ->groupBy('salary_contract_id')
                    ->map(function ($items) {
                        return $items->map(function ($item) {
                            return [
                                'pricing_id' => $item->pricing_id,
                                'doctor_percent' => $item->doctor_percent,
                                'assistant_percent' => $item->assistant_percent,
                            ];
                        })->values();
                    });

                // 7. Інші версії умов оплати
                $history = $contracts
                    ->reject(
                        fn ($item) =>
                            $contract && $item->id === $contract->id
                    )
                    ->values();

                // 8. Категорії прайсу
                $categories = DB::table("{$schema}.price_categories")
                    ->select('id', 'name')
                    ->orderBy('name')
                    ->get();

                // 9. Прайс послуг
                $pricings = DB::table("{$schema}.pricings")
                    ->select(
                        'id',
                        'name',
                        'category_id',
                        'price',
                        'total_price',
                        'duration'
                    )
                    ->orderBy('name')
                    ->get();

                // 10. Індивідуальні відсотки за послуги
                $serviceRates = $contract
                    ? DB::table("{$schema}.salary_service_rates")
                        ->where('salary_contract_id', $contract->id)
                        ->select(
                            'pricing_id',
                            'doctor_percent',
                            'assistant_percent'
                        )
                        ->get()
                        ->keyBy('pricing_id')
                    : (object) [];

                return Inertia::render('Salary/EmployeeSalary', [
                    'clinicData' => $clinicData,
                    'employee' => $employee,
                    'filial' => $filial,
                    'branchSettings' => $branchSettings,
                    'contract' => $contract,
                    'categories' => $categories,
                    'pricings' => $pricings,
                    'serviceRates' => $serviceRates,
                    'history' => $history,
                    'historyRates' => (object) $historyRates->all(),
                ]);
            }
        );
    }

    public function settings(Request $request): Response
    {
        return $this->withClinicSchema(
            $request,
            function ($clinicId, $filialId) use ($request) {

                abort_unless(
                    $request->user()->canClinic('customer-edit'),
                    403
                );

                $schema = "clinic_{$clinicId}";

                $filial = DB::table("{$schema}.clinic_filials")
                    ->where('id', $filialId)
                    ->where('clinic_id', $clinicId)
                    ->select(
                        'id',
                        'clinic_id',
                        'name',
                        'start_at',
                        'end_at'
                    )
                    ->first();

                abort_unless($filial, 404);

                $branchSettings = DB::table("{$schema}.salary_settings")
                    ->where('filial_id', $filialId)
                    ->first();

                if (!$branchSettings) {
                    $branchSettings = [
                        'filial_id' => $filialId,
                        'shift_minutes' => 240,
                        'deduct_material_cost' => false,
                        'admin_time_source' => 'clinic_hours',
                    ];
                }

                return Inertia::render('Salary/Settings', [
                    'filial' => $filial,
                    'branchSettings' => $branchSettings,
                ]);
            }
        );
    }

    public function storeSettings(SalarySettingsRequest $request,SalaryService $salaryService): RedirectResponse {
        return $this->withClinicSchema($request, function($clinicId) use ($request, $salaryService) {
            $clinicData = $request->user()->clinicByFilial($clinicId);
            // Проверка прав
            if (!$request->user()->canClinic('customer-view')) {
                return Inertia::render('Customer/List', ['error' => 'Insufficient permissions']);
            }
            $filialId = $request->session()->get('filial_id');

            $filialExists = DB::table("clinic_filials")
                ->where('id', $filialId)
                ->where('clinic_id', $clinicId)
                ->exists();

            abort_unless($filialExists, 404);
            $salaryService->storeSettings(
                $clinicId,
                $filialId,
                $request->validated()
            );

            return redirect()
                ->route('salary.settings')
                ->with(
                    'success',
                    'Налаштування оплати праці збережено.'
                );
        });
    }
}