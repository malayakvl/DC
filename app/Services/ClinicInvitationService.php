<?php

namespace App\Services;

use App\Models\ClinicInvitation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use App\Models\User;

class ClinicInvitationService
{
    private const EXPIRATION_DAYS = 7;

    private function respond(
        int $invitationId,
        User $user,
        bool $accept
    ): ClinicInvitation {
        abort_unless($user->hasVerifiedEmail(), 403);

        $email = mb_strtolower(trim($user->email));

        $query = ClinicInvitation::query()
            ->where('id', $invitationId)
            ->where('email', $email)
            ->where(function ($query) use ($user) {
                $query->whereNull('user_id')
                    ->orWhere('user_id', $user->id);
            });

        $clinicId = (clone $query)
            ->firstOrFail()
            ->clinic_id;

        return DB::transaction(function () use (
            $query,
            $clinicId,
            $user,
            $accept
        ) {
            // Дотримуємося того самого порядку блокування,
            // що й при створенні запрошення
            $clinic = DB::table('core.clinics')
                ->where('id', $clinicId)
                ->lockForUpdate()
                ->first();

            abort_unless($clinic, 404);

            $invitation = (clone $query)
                ->where('clinic_id', $clinicId)
                ->lockForUpdate()
                ->firstOrFail();

            if (!$invitation->canRespond()) {
                throw ValidationException::withMessages([
                    'invitation' =>
                        'Запрошення вже неактивне або термін його дії минув.',
                ]);
            }

            $now = now();

            if ($accept) {
                // Створюємо зв'язок користувача з клінікою
                DB::table('core.clinic_user')->insertOrIgnore([
                    'clinic_id' => $invitation->clinic_id,
                    'user_id' => $user->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $invitation->update([
                    'user_id' => $user->id,
                    'status' => ClinicInvitation::STATUS_ACCEPTED,
                    'accepted_at' => $now,
                ]);
            } else {
                $invitation->update([
                    'user_id' => $user->id,
                    'status' => ClinicInvitation::STATUS_REJECTED,
                    'rejected_at' => $now,
                ]);
            }

            return $invitation->refresh();
        });
    }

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

    public function getForUser(User $user): array
    {
        abort_unless($user->hasVerifiedEmail(), 403);

        $email = mb_strtolower(trim($user->email));
        $now = now();

        $invitations = DB::table('core.clinic_invitations as ci')
            ->join(
                'core.clinics as c',
                'c.id',
                '=',
                'ci.clinic_id'
            )
            ->leftJoin(
                'core.users as inviter',
                'inviter.id',
                '=',
                'ci.invited_by'
            )
            ->where('ci.email', $email)
            ->where(function ($query) use ($user) {
                $query->whereNull('ci.user_id')
                    ->orWhere('ci.user_id', $user->id);
            })
            ->select([
                'ci.id',
                'ci.clinic_id',
                'ci.message',
                'ci.status',
                'ci.created_at',
                'ci.expires_at',
                'ci.accepted_at',
                'ci.rejected_at',
                'ci.cancelled_at',
                'c.name as clinic_name',
                'inviter.first_name as inviter_first_name',
                'inviter.last_name as inviter_last_name',
            ])
            ->orderByDesc('ci.created_at')
            ->orderByDesc('ci.id')
            ->get()
            ->map(function ($invitation) use ($now) {
                if (
                    $invitation->status === ClinicInvitation::STATUS_PENDING
                    && \Illuminate\Support\Carbon::parse(
                        $invitation->expires_at
                    )->lte($now)
                ) {
                    $invitation->status =
                        ClinicInvitation::STATUS_EXPIRED;
                }

                $invitation->inviter_name = trim(
                    $invitation->inviter_first_name . ' ' .
                    $invitation->inviter_last_name
                );

                unset(
                    $invitation->inviter_first_name,
                    $invitation->inviter_last_name
                );

                return $invitation;
            });

        return [
            'invitations' => $invitations,
            'pending_count' => $invitations
                ->where('status', ClinicInvitation::STATUS_PENDING)
                ->count(),
        ];
    }

    public function accept(
        int $invitationId,
        User $user
    ): ClinicInvitation {
        return $this->respond($invitationId, $user, true);
    }

    public function reject(
        int $invitationId,
        User $user
    ): ClinicInvitation {
        return $this->respond($invitationId, $user, false);
    }
}