<?php

namespace App\Services;

use App\Models\ClinicInvitation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ClinicInvitationService
{
    private const EXPIRATION_DAYS = 7;

    public function create(
        int $clinicId,
        int $invitedBy,
        string $email,
        ?string $message = null
    ): array {
        $email = mb_strtolower(trim($email));

        return DB::transaction(function () use (
            $clinicId,
            $invitedBy,
            $email,
            $message
        ) {
            // Блокуємо запис клініки для захисту
            // від одночасного створення запрошень
            $clinic = DB::table('core.clinics')
                ->where('id', $clinicId)
                ->lockForUpdate()
                ->first();

            abort_unless($clinic, 404);

            // Перевіряємо належність відправника до клініки
            $isMember = DB::table('core.clinic_user')
                ->where('clinic_id', $clinicId)
                ->where('user_id', $invitedBy)
                ->exists();

            abort_unless($isMember, 403);

            // Шукаємо зареєстрованого користувача
            $user = DB::table('core.users')
                ->whereRaw('LOWER(email) = ?', [$email])
                ->first();

            // Перевіряємо, чи користувач
            // вже є співробітником клініки
            if ($user) {
                $alreadyMember = DB::table('core.clinic_user')
                    ->where('clinic_id', $clinicId)
                    ->where('user_id', $user->id)
                    ->exists();

                if ($alreadyMember) {
                    throw ValidationException::withMessages([
                        'email' =>
                            'Цей користувач вже є співробітником клініки.',
                    ]);
                }
            }

            // Позначаємо попередні прострочені запрошення
            ClinicInvitation::query()
                ->where('clinic_id', $clinicId)
                ->where('email', $email)
                ->where('status', ClinicInvitation::STATUS_PENDING)
                ->where('expires_at', '<=', now())
                ->update([
                    'status' => ClinicInvitation::STATUS_EXPIRED,
                ]);

            // Перевіряємо наявність активного запрошення
            $hasActiveInvitation = ClinicInvitation::query()
                ->where('clinic_id', $clinicId)
                ->where('email', $email)
                ->where('status', ClinicInvitation::STATUS_PENDING)
                ->where('expires_at', '>', now())
                ->exists();

            if ($hasActiveInvitation) {
                throw ValidationException::withMessages([
                    'email' =>
                        'На цю електронну пошту вже надіслано активне запрошення.',
                ]);
            }

            // Генеруємо токен для посилання
            $plainToken = Str::random(64);

            $invitation = ClinicInvitation::create([
                'clinic_id' => $clinicId,
                'invited_by' => $invitedBy,
                'user_id' => $user?->id,
                'email' => $email,
                'token' => hash('sha256', $plainToken),
                'status' => ClinicInvitation::STATUS_PENDING,
                'message' => $message,
                'expires_at' => now()->addDays(
                    self::EXPIRATION_DAYS
                ),
            ]);

            return [
                'invitation' => $invitation,
                'token' => $plainToken,
            ];
        });
    }
}