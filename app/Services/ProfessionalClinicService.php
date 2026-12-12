<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class ProfessionalClinicService
{
    public function getForUser(User $user): array
    {
        $clinics = DB::table('core.clinic_user as cu')
            ->join('core.clinics as c', 'c.id', '=', 'cu.clinic_id')
            ->where('cu.user_id', $user->id)
            ->select(
                'c.id',
                'c.name',
                'c.license',
                'c.user_id as owner_id',
                'cu.created_at as joined_at'
            )
            ->orderBy('c.name')
            ->get();

        return $clinics->map(function ($clinic) use ($user) {

            $clinicId = (int) $clinic->id;
            $schema = "clinic_{$clinicId}";

            $isOwner = (int) $clinic->owner_id === (int) $user->id;

            $filials = DB::table("{$schema}.clinic_filial_user as a")
                ->join(
                    "{$schema}.clinic_filials as f",
                    'f.id',
                    '=',
                    'a.filial_id'
                )
                ->join(
                    "{$schema}.roles as r",
                    'r.id',
                    '=',
                    'a.role_id'
                )
                ->where('a.clinic_id', $clinicId)
                ->where('a.user_id', $user->id)
                ->select(
                    'f.id',
                    'f.name',
                    'f.address',
                    'f.start_at',
                    'f.end_at',
                    'a.role_id',
                    'r.name as role_name'
                )
                ->orderBy('f.name')
                ->distinct()
                ->get();

            return [
                'id' => $clinicId,
                'name' => $clinic->name,
                'license' => $clinic->license,
                'joined_at' => $clinic->joined_at,
                'is_owner' => $isOwner,
                'filials' => $filials->toArray(),
                'has_access' => $filials->isNotEmpty(),
            ];

        })->toArray();
    }
}