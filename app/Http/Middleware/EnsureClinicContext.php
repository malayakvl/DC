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
        $clinicId = filter_var(
            $request->session()->get('clinic_id'),
            FILTER_VALIDATE_INT
        );

        abort_unless(
            $clinicId > 0,
            403,
            'Clinic context is missing.'
        );

        $schema = "clinic_{$clinicId}";

        $originalSearchPath = DB::selectOne(
            'SHOW search_path'
        )->search_path;

        try {
            DB::statement(
                "SET search_path TO {$schema}, public, core"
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