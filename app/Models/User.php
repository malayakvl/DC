<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Traits\HasRoles;
use Chatify\Traits\InteractsWithChatify;
use Illuminate\Database\Eloquent\Relations\HasOne;

class User extends Authenticatable implements MustVerifyEmail, HasLocalePreference
{
    use HasFactory, Notifiable, HasRoles, InteractsWithChatify;

    protected $fillable = [
        'name',
        'email',
        'password',
        'first_name',
        'last_name',
        'locale'
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
    ];

    public function preferredLocale(): string
    {
        return in_array($this->locale, ['uk', 'en'], true)
            ? $this->locale
            : 'uk';
    }

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyEmailNotification());
    }

    // 🔹 Добавляем атрибуты для сериализации
    protected $appends = ['clinic_id', 'filial_id', 'current_clinic', 'current_filial'];

    // 🔹 Возвращаем clinic_id из сессии
    public function getClinicIdAttribute()
    {
        return session('clinic_id');
    }

    // 🔹 Возвращаем filial_id из сессии
    public function getFilialIdAttribute()
    {
        return session('filial_id');
    }

    public function clinic(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Clinic::class);
    }

    public function getCurrentClinicAttribute()
    {
        $clinicId = session('clinic_id');

        if (!$clinicId) {
            return null;
        }

        // всегда дергаем клинику из core
        $original = DB::select("SHOW search_path")[0]->search_path;

        try {
            DB::statement("SET search_path TO core");
            return Clinic::find($clinicId);
        } finally {
            DB::statement("SET search_path TO {$original}");
        }
    }

    public function currentClinic()
    {
        $clinicId = session('clinic_id');

        if (!$clinicId) {
            return null;
        }

        // Клиники всегда лежат в схеме core — так что просто ищем там
        $originalSearchPath = DB::select("SHOW search_path")[0]->search_path;

        try {
            DB::statement("SET search_path TO core");
            return Clinic::find($clinicId);
        } finally {
            DB::statement("SET search_path TO {$originalSearchPath}");
        }
    }

    public function getCurrentFilialAttribute()
    {
        $filialId = session('filial_id');
        $clinicId = session('clinic_id');

        if (!$filialId || !$clinicId) {
            return null;
        }
        $filialName = DB::table('clinic_'.$clinicId.'.clinic_filials')
            ->where('id', $filialId)
            ->select('name')
            ->first();

        return $filialName->name;

        // // Клиники всегда лежат в схеме core — так что просто ищем там
        // $originalSearchPath = DB::select("SHOW search_path")[0]->search_path;

        // try {
        //     DB::statement("SET search_path TO core");
        //     return Filial::find($filialId);
        // } finally {
        //     DB::statement("SET search_path TO {$originalSearchPath}");
        // }
    }

    public function clinicByFilial($clinicId)
    {
        if (!$clinicId) {
            return $this->clinic ?? null;
        } else {
            // Save current search_path
            $originalSearchPath = DB::select("SHOW search_path")[0]->search_path;

            try {
                // Switch to core schema to find the clinic
                DB::statement("SET search_path TO core");
                $clinic = Clinic::find($clinicId);
                return $clinic;
            } finally {
                // Restore original search_path
                DB::statement("SET search_path TO {$originalSearchPath}");
            }
        }
    }

    public function canClinic(string $permission): bool
    {
        $clinicId = session('clinic_id');
        $filialId = session('filial_id');

        if (!$clinicId || !$filialId) {
            return false;
        }

        // Берём роль именно для этого филиала
        $roleData = DB::table('clinic_'. $clinicId .'.clinic_filial_user')
            ->where('user_id', $this->id)
            ->where('filial_id', $filialId)
            ->first();

        if (!$roleData) {
            return false;
        }

        // Проверяем право именно для этой роли через БД
        return DB::table('role_has_permissions')
            ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
            ->where('role_has_permissions.role_id', $roleData->role_id)
            ->where('permissions.name', $permission)
            ->exists();
    }

    public function clinicUser()
    {
        return $this->hasOne(ClinicUser::class, 'user_id', 'id');
    }

    public function professionalProfile(): HasOne
    {
        return $this->hasOne(ProfessionalProfile::class, 'user_id');
    }
}
