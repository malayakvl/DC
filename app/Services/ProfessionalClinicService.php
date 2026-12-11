<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class ProfessionalClinicService
{
    public function getForUser(User $user): array
    {
        return DB::table('core.clinic_user as cu')
            ->join('core.clinics as c', 'c.id', '=', 'cu.clinic_id')
            ->where('cu.user_id', $user->id)
            ->select([
                'c.id',
                'c.name',
                'cu.created_at as joined_at',
            ])
            ->orderBy('c.name')
            ->get()
            ->toArray();
    }
}