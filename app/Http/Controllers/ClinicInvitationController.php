<?php

namespace App\Http\Controllers;

use App\Http\Requests\ClinicInvitationRequest;
use App\Models\ClinicInvitation;
use App\Services\ClinicInvitationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Mail\ClinicInvitationMail;
use Illuminate\Support\Facades\Mail;
use Throwable;

class ClinicInvitationController extends Controller
{
    public function __construct(
        private readonly ClinicInvitationService $invitationService
    ) {}

    /**
     * Список запрошень поточної клініки
     */
    public function index(Request $request): JsonResponse
    {
        $clinicId = $this->getClinicId($request);

        // Оновлюємо статус прострочених запрошень
        ClinicInvitation::query()
            ->where('clinic_id', $clinicId)
            ->where('status', ClinicInvitation::STATUS_PENDING)
            ->where('expires_at', '<=', now())
            ->update([
                'status' => ClinicInvitation::STATUS_EXPIRED,
            ]);

        $invitations = ClinicInvitation::query()
            ->where('clinic_id', $clinicId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'invitations' => $invitations,
        ]);
    }

    /**
     * Створення запрошення
     */
    public function store(
        ClinicInvitationRequest $request
    ): JsonResponse {
        $clinicId = $this->getClinicId($request);

        $validated = $request->validated();

        $result = $this->invitationService->create(
            clinicId: $clinicId,
            invitedBy: $request->user()->id,
            email: $validated['email'],
            message: $validated['message'] ?? null,
        );

        $invitation = $result['invitation'];

        $clinicName = DB::table('core.clinics')
            ->where('id', $clinicId)
            ->value('name');

        $recipientLocale = $invitation->user_id
            ? DB::table('core.users')
                ->where('id', $invitation->user_id)
                ->value('locale')
            : 'uk';

        $locale = in_array($recipientLocale, ['uk', 'en'], true)
            ? $recipientLocale
            : 'uk';

        $invitationUrl = route('invitations.open', [
            'token' => $result['token'],
        ]);

        $inviterName = trim(
            $request->user()->first_name . ' ' .
            $request->user()->last_name
        );

        $mailSent = false;

        try {
            Mail::to($invitation->email)
                ->locale($locale)
                ->send(new ClinicInvitationMail(
                    clinicName: $clinicName,
                    inviterName: $inviterName,
                    invitationUrl: $invitationUrl,
                    expiresAt: $invitation->expires_at
                        ->format('d.m.Y H:i'),
                    invitationMessage: $invitation->message,
                ));

            $mailSent = true;

        } catch (Throwable $e) {
            report($e);
        }

        return response()->json([
            'message' => $mailSent
                ? 'Запрошення успішно надіслано.'
                : 'Запрошення створено, але не вдалося надіслати лист.',

            'invitation' => $invitation,
            'mail_sent' => $mailSent,
        ], 201);
    }

    /**
     * Скасування запрошення
     */
    public function cancel(
        Request $request,
        int $invitation
    ): JsonResponse {
        $clinicId = $this->getClinicId($request);

        $item = DB::transaction(function () use (
            $clinicId,
            $invitation
        ) {
            $item = ClinicInvitation::query()
                ->where('clinic_id', $clinicId)
                ->lockForUpdate()
                ->findOrFail($invitation);

            abort_unless(
                $item->canRespond(),
                422,
                'Це запрошення вже не можна скасувати.'
            );

            $item->update([
                'status' => ClinicInvitation::STATUS_CANCELLED,
                'cancelled_at' => now(),
            ]);

            return $item;
        });

        return response()->json([
            'message' => 'Запрошення скасовано.',
            'invitation' => $item,
        ]);
    }

    /**
     * Поточний контекст клініки
     */
    private function getClinicId(Request $request): int
    {
        $clinicId = (int) $request->session()->get('clinic_id');

        abort_unless($clinicId > 0, 403);

        $isMember = DB::table('core.clinic_user')
            ->where('clinic_id', $clinicId)
            ->where('user_id', $request->user()->id)
            ->exists();

        abort_unless($isMember, 403);

        return $clinicId;
    }
}