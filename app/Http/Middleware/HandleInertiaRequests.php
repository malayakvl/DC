<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Middleware;
use Spatie\Permission\Models\Role;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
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

        $clinicId = $clinicId > 0 ? $clinicId : null;
        $filialId = $filialId > 0 ? $filialId : null;

        $roles = [];
        $permissions = [];

        $user?->setRelation('roles', collect());

        if ($user && $clinicId && $filialId) {

            // Проверяем членство до обращения к tenant-схеме.
            $isMember = DB::table('core.clinic_user')
                ->where('clinic_id', $clinicId)
                ->where('user_id', $user->id)
                ->exists();

            if ($isMember) {
                $schema = "clinic_{$clinicId}";

                $originalSearchPath = DB::selectOne(
                    'SHOW search_path'
                )->search_path;

                try {
                    DB::selectOne(
                        "SELECT set_config('search_path', ?, false)",
                        ["{$schema}, public, core"]
                    );

                    $roleData = DB::table(
                        "{$schema}.clinic_filial_user as cfu"
                    )
                        ->join(
                            "{$schema}.roles as r",
                            'r.id',
                            '=',
                            'cfu.role_id'
                        )
                        ->where('cfu.user_id', $user->id)
                        ->where('cfu.clinic_id', $clinicId)
                        ->where('cfu.filial_id', $filialId)
                        ->where('r.guard_name', 'web')
                        ->select('r.id', 'r.name')
                        ->first();

                    if ($roleData) {
                        $roles = [$roleData->name];

                        $roleModel = Role::find($roleData->id);

                        if ($roleModel) {
                            $user->setRelation(
                                'roles',
                                collect([$roleModel])
                            );
                        }

                        $permissions = DB::table(
                            "{$schema}.role_has_permissions as rp"
                        )
                            ->join(
                                "{$schema}.permissions as p",
                                'p.id',
                                '=',
                                'rp.permission_id'
                            )
                            ->where('rp.role_id', $roleData->id)
                            ->where('p.guard_name', 'web')
                            ->pluck('p.name')
                            ->mapWithKeys(
                                fn ($permission) => [
                                    $permission => true,
                                ]
                            )
                            ->toArray();
                    }

                } finally {
                    DB::selectOne(
                        "SELECT set_config('search_path', ?, false)",
                        [$originalSearchPath]
                    );
                }
            }
        }

        $user?->load('clinicUser');

        return array_merge(parent::share($request), [
            'auth' => [
                'user' => $user,
                'role' => $roles,
                'can' => $permissions,
                'clinic_id' => $clinicId,
                'filial_id' => $filialId,
            ],
        ]);
    }
}