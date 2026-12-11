<?php

namespace App\Http\Controllers;

use App\Http\Requests\ClinicInvitationRequest;
use App\Models\ClinicInvitation;
use App\Services\ClinicInvitationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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

        // Тут підключимо відправлення email
        // $result['token'] — оригінальний токен

        return response()->json([
            'message' => 'Запрошення успішно створено.',
            'invitation' => $invitation,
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