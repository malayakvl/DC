<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\LoginClinicRequest;
use App\Models\ClinicUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Support\Facades\URL;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): Response
    {
        return Inertia::render('Auth/Login', [
            'canResetPassword' => Route::has('password.request'),
            'status' => session('status'),
        ]);
    }

    public function accept(Request $request) {
        $clinicData = DB::table('users')
            ->leftJoin('clinic_user', 'users.id', '=', 'clinic_user.user_id')
            ->leftJoin('clinics', 'clinics.id', '=', 'clinic_user.clinic_id')
            ->where('clinic_token', $request->access_token)->get();

        return Inertia::render('Auth/LoginInvite', [
            'status' => session('status'),
            'clinicData' => $clinicData[0]
        ]);
    }

    public function storeClinicLogin(LoginClinicRequest $request): RedirectResponse
    {
        $request->authenticateToClinic();
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false));
    }

    public function store(LoginRequest $request)
    {
        $request->authenticate();
        $request->session()->regenerate();

        /** @var \App\Models\User $logUser */
        $logUser = Auth::user();

        // Очищаємо попередній контекст клініки
        $request->session()->forget([
            'clinic_id',
            'filial_id',
            'auth_roles',
            'auth_permissions',
        ]);

        // Перевіряємо посилання підтвердження email
        $intendedUrl = $request->session()->pull('url.intended');

        if (is_string($intendedUrl)) {
            $verificationPath = route(
                'verification.verify',
                [
                    'id' => $logUser->getKey(),
                    'hash' => sha1(
                        $logUser->getEmailForVerification()
                    ),
                ],
                absolute: false
            );

            $intendedPath = parse_url(
                $intendedUrl,
                PHP_URL_PATH
            );

            if ($intendedPath === $verificationPath) {
                $query = parse_url(
                    $intendedUrl,
                    PHP_URL_QUERY
                );

                $relativeUrl = $verificationPath
                    . ($query ? '?' . $query : '');

                $verificationRequest = Request::create(
                    $request->getSchemeAndHttpHost() . $relativeUrl,
                    'GET'
                );

                if (URL::hasValidSignature($verificationRequest)) {
                    return response()->json([
                        'dashboardSelect' => false,
                        'redirect_url' => $relativeUrl,
                    ]);
                }
            }
        }

        // Єдина точка входу для всіх користувачів
        return response()->json([
            'dashboardSelect' => false,
            'select_clinic' => false,
            'select_filial' => false,
            'clinic_id' => null,
            'filial_id' => null,

            'redirect_url' => $logUser->hasVerifiedEmail()
                ? route('professional-profile.index', absolute: false)
                : route('verification.notice', absolute: false),
        ]);
    }

    public function storeOld(LoginRequest $request)
    {
        $request->authenticate();
        $request->session()->regenerate();

        /** @var \App\Models\User $logUser */
        $logUser = Auth::user();

        // Очищаємо попередній контекст клініки
        $request->session()->forget([
            'clinic_id',
            'filial_id',
            'auth_roles',
            'auth_permissions',
        ]);

        // Перевіряємо, чи користувач прийшов
        // за посиланням підтвердження email
        $intendedUrl = $request->session()->pull('url.intended');

        if (is_string($intendedUrl)) {
            $verificationPath = route(
                'verification.verify',
                [
                    'id' => $logUser->getKey(),
                    'hash' => sha1(
                        $logUser->getEmailForVerification()
                    ),
                ],
                absolute: false
            );

            $intendedPath = parse_url(
                $intendedUrl,
                PHP_URL_PATH
            );

            if ($intendedPath === $verificationPath) {
                $query = parse_url(
                    $intendedUrl,
                    PHP_URL_QUERY
                );

                $relativeUrl = $verificationPath
                    . ($query ? '?' . $query : '');

                $verificationRequest = Request::create(
                    $request->getSchemeAndHttpHost() . $relativeUrl,
                    'GET'
                );

                // Перевіряємо підпис та термін дії посилання
                if (URL::hasValidSignature($verificationRequest)) {
                    return response()->json([
                        'dashboardSelect' => false,
                        'redirect_url' => $relativeUrl,
                    ]);
                }

                // Посилання недійсне або термін дії закінчився
                return response()->json([
                    'dashboardSelect' => false,
                    'redirect_url' => $logUser->hasVerifiedEmail()
                        ? route('professional-profile.index', absolute: false)
                        : route('verification.notice', absolute: false),
                ]);
            }
        }

        // Отримуємо клініки користувача
        $userClinics = DB::table('core.clinic_user')
            ->where('user_id', $logUser->id)
            ->get();

        /*
        |--------------------------------------------------------------------------
        | 1. Незалежний користувач — без клініки
        |--------------------------------------------------------------------------
        */

        if ($userClinics->isEmpty()) {
            return response()->json([
                'dashboardSelect' => false,
                'select_clinic' => false,
                'select_filial' => false,
                'clinic_id' => null,
                'filial_id' => null,

                'redirect_url' => $logUser->hasVerifiedEmail()
                    ? route('professional-profile.index', absolute: false)
                    : route('verification.notice', absolute: false),
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | 2. Користувач працює в декількох клініках
        |--------------------------------------------------------------------------
        */

        if ($userClinics->count() > 1) {
            $clinics = DB::table('core.clinics')
                ->whereIn('id', $userClinics->pluck('clinic_id'))
                ->select('id', 'name')
                ->get();

            return response()->json([
                'dashboardSelect' => true,
                'clinics' => $clinics,
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | 3. Користувач працює в одній клініці
        |--------------------------------------------------------------------------
        */

        $clinicId = (int) $userClinics->first()->clinic_id;

        $schemaName = "clinic_{$clinicId}";

        // Отримуємо тільки призначені користувачу філії
        $assignedFilials = DB::table(
            "{$schemaName}.clinic_filial_user as assignment"
        )
            ->join(
                "{$schemaName}.clinic_filials as filial",
                'filial.id',
                '=',
                'assignment.filial_id'
            )
            ->where('assignment.user_id', $logUser->id)
            ->where('assignment.clinic_id', $clinicId)
            ->select(
                'filial.id',
                'filial.name'
            )
            ->distinct()
            ->get();

        /*
        |--------------------------------------------------------------------------
        | 4. Філії ще не призначені
        |--------------------------------------------------------------------------
        */

        if ($assignedFilials->isEmpty()) {
            return response()->json([
                'dashboardSelect' => false,
                'select_clinic' => false,
                'select_filial' => false,
                'clinic_id' => null,
                'filial_id' => null,

                'redirect_url' => $logUser->hasVerifiedEmail()
                    ? route('professional-profile.index', absolute: false)
                    : route('verification.notice', absolute: false),
            ]);
        }

        $request->session()->put('clinic_id', $clinicId);

        /*
        |--------------------------------------------------------------------------
        | 5. Декілька філій — вибір філії
        |--------------------------------------------------------------------------
        */

        if ($assignedFilials->count() > 1) {
            return response()->json([
                'dashboardSelect' => true,
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | 6. Одна філія — автоматичний вибір
        |--------------------------------------------------------------------------
        */

        $filial = $assignedFilials->first();

        $request->session()->put(
            'filial_id',
            $filial->id
        );

        return response()->json([
            'dashboardSelect' => false,
            'select_clinic' => false,
            'select_filial' => false,
            'clinic_id' => $clinicId,
            'filial_id' => $filial->id,
            'filial_name' => $filial->name,
        ]);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function storeOld1(LoginRequest $request)
    {
        $request->authenticate();
        $request->session()->regenerate();

        /** @var \App\Models\User $logUser */
        $logUser = Auth::user();
        /**
         * 1) Получаем клиники из core.clinic_user
         */
        $userClinics = DB::table('core.clinic_user')
            ->where('user_id', $logUser->id)
            ->get();

        /**
         * 2) Если клиник > 1 → показываем выбор клиники
         */
        
        if ($userClinics->count() > 1) {
            $clinics = DB::table('clinics')
                ->whereIn('id', $userClinics->pluck('clinic_id'))
                ->select('id', 'name')
                ->get();

            return response()->json([
                'dashboardSelect' => true,
                'clinics' => $clinics
            ]);
        }

        /**
         * 3) Одна клиника → выбираем её автоматически
         */
        $clinicId = $userClinics[0]->clinic_id;
        $request->session()->put('clinic_id', $clinicId);

        /**
         * 4) Получаем список всех филиалов в СХЕМЕ клиники
         */
        $originalSearchPath = DB::select("SHOW search_path")[0]->search_path;
        $assignedFilialsCnt = 1;
        try {
            $schemaName = "clinic_{$clinicId}";
            DB::statement("SET search_path TO {$schemaName}, public, core");

            $filials = DB::table('clinic_filials')->get();
            
            // если филиалов больше одного, надо понимать какой филиал вибрать
            // if (count($filials) > 1) {
            //     return response()->json([
            //         'dashboardSelect' => true,
            //     ]);
            // } 

            $assignedFilials = DB::table('clinic_filial_user')
                ->where('user_id', $logUser->id)
                ->where('clinic_id', $clinicId)
                ->pluck('filial_id');
            $assignedFilialsCnt = $assignedFilials->count();

        } finally {
            DB::statement("SET search_path TO {$originalSearchPath}");
        }

        /**
         * 5) Получаем филиалы, к которым пользователь назначен
         */
        // $assignedFilials = DB::table('clinic_filial_user')
        //     ->where('user_id', $logUser->id)
        //     ->where('clinic_id', $clinicId)
        //     ->pluck('filial_id');
        /**
         * 6) Если:
         *    - филиалов >1
         *    ИЛИ
         *    - назначено несколько филиалов
         *    ИЛИ
         *    - назначено 0 филиалов
         *
         *    → показываем выбор филиала
         */
        // dd($assignedFilialsCnt);exit;
        if (
            $assignedFilialsCnt > 1
        ) {
            return response()->json([
                'dashboardSelect' => true,
            ]);
        }

        /**
         * 7) Один филиал → автоматически выбираем
         */
        $filialId = $assignedFilials->first();
        $request->session()->put('filial_id', $filialId);

        // 🔹 Добавляем это в ответ:
        $filialName = DB::table('clinic_filials')
            ->where('id', $filialId)
            ->value('name');

        return response()->json([
            'select_clinic' => false,
            'select_filial' => false,
            'clinic_id'     => $clinicId,
            'filial_id'     => $filialId,
            'filial_name'   => $filialName,
        ]);


        // return response()->json([
        //     'select_clinic' => false,
        //     'select_filial' => false,
        //     'clinic_id' => $clinicId,
        //     'filial_id' => $filialId
        // ]);
    }

    public function storeOldLatest(LoginRequest $request)
    {
        $request->authenticate();
        $request->session()->regenerate();
        /** @var \App\Models\User $logUser */
        $logUser = Auth::user();
        // find 
        // First, we need to get the clinics that this user belongs to
        // Using the new user_clinic_roles table in the core schema
        $userClinics = DB::table('core.clinic_user')
            ->select('*')
            ->where('user_id', $logUser->id)
            ->get();

        // if (!$userClinics->isEmpty()) {
        //     // User is not associated with any clinic
        //     return response()->json([
        //         'dashboardSelect' => false,
        //     ]);
        // }
        // If user belongs to multiple clinics, they need to select one
        if (count($userClinics) > 1) {
            // Get the list of clinics for the user
            $clinics = [];
            foreach ($userClinics as $userClinic) {
                $clinic = DB::table('clinics')->find($userClinic->clinic_id);
                if ($clinic) {
                    $clinics[] = [
                        'id' => $clinic->id,
                        'name' => $clinic->name
                    ];
                }
            }
            
            return response()->json([
                'dashboardSelect' => true,
                'clinics' => $clinics
            ]);
        }
        
        // User belongs to only one clinic, get the clinic_id
        $clinicId = $userClinics[0]->clinic_id;
        $roleName = $userClinics[0]->role_name;
        
        // Assign the role we got from user_clinic_roles table
        $logUser->assignRole($roleName);
        
        // Set session data
        $request->session()->put('clinic_id', $clinicId);

        // We still need to get the filial_id from the clinic schema
        $originalSearchPath = DB::select("SHOW search_path")[0]->search_path;
        
        try {
            // Set search_path to clinic schema
            $schemaName = 'clinic_' . $clinicId;
            DB::statement("SET search_path TO {$schemaName}");
            
            // Get filial_id from clinic schema
            $data = DB::table('clinic_filial_user')
                ->select('clinic_filial_user.filial_id')
                ->where('user_id', $logUser->id)
                ->where('clinic_id', $clinicId)
                ->first();
                
            if ($data) {
                $request->session()->put('filial_id', $data->filial_id);
            }
        } finally {
            // Restore original search_path
            DB::statement("SET search_path TO {$originalSearchPath}");
        }
        
        return response()->json([
            'dashboardSelect' => false,
            'clinic_id' => $clinicId,
            'filial_id' => $request->session()->get('filial_id')
        ]);
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        $user->syncRoles([]);
        Auth::guard('web')->logout();
        $request->session()->forget('clinic_id');
        $request->session()->forget('filial_id');
        $request->session()->flush();
        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }
}
