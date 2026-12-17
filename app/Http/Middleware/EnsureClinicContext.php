<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class EnsureClinicContext
{
    public function handle(
        Request $request,
        Closure $next
    ): Response {
        $user = $request->user();

        abort_unless($user, 401);

        $clinicId = filter_var(
            $request->session()->get('clinic_id'),
            FILTER_VALIDATE_INT
        );

        $filialId = filter_var(
            $request->session()->get('filial_id'),
            FILTER_VALIDATE_INT
        );

        abort_unless(
            $clinicId > 0 && $filialId > 0,
            403,
            'Clinic context is missing.'
        );

        // Проверяем существование клиники.
        $clinicExists = DB::table('core.clinics')
            ->where('id', $clinicId)
            ->exists();

        abort_unless(
            $clinicExists,
            403,
            'Clinic not found.'
        );

        // Проверяем принадлежность пользователя к клинике.
        $isMember = DB::table('core.clinic_user')
            ->where('clinic_id', $clinicId)
            ->where('user_id', $user->id)
            ->exists();

        abort_unless(
            $isMember,
            403,
            'User not assigned to this clinic.'
        );

        $schema = "clinic_{$clinicId}";

        // Проверяем существование tenant-схемы.
        $schemaExists = DB::table('information_schema.schemata')
            ->where('schema_name', $schema)
            ->exists();

        abort_unless(
            $schemaExists,
            403,
            'Clinic schema is unavailable.'
        );

        // Проверяем принадлежность к выбранному филиалу.
        $assignmentExists = DB::table(
            "{$schema}.clinic_filial_user"
        )
            ->where('clinic_id', $clinicId)
            ->where('filial_id', $filialId)
            ->where('user_id', $user->id)
            ->exists();

        abort_unless(
            $assignmentExists,
            403,
            'User not assigned to this filial.'
        );

        $originalSearchPath = DB::selectOne(
            'SHOW search_path'
        )->search_path;

        try {
            DB::selectOne(
                "SELECT set_config('search_path', ?, false)",
                ["{$schema}, public, core"]
            );

            return $next($request);

        } finally {
            DB::selectOne(
                "SELECT set_config('search_path', ?, false)",
                [$originalSearchPath]
            );
        }
    }
}