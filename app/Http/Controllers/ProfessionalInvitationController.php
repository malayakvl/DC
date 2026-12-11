<?php

namespace App\Http\Controllers;

use App\Models\ClinicInvitation;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use App\Services\ClinicInvitationService;

class ProfessionalInvitationController extends Controller
{
    public function __construct(
        private readonly ClinicInvitationService $invitationService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        abort_unless(
            $user && $user->hasVerifiedEmail(),
            403
        );

        $email = mb_strtolower(trim($user->email));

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
            ->map(function ($invitation) {
                if (
                    $invitation->status === ClinicInvitation::STATUS_PENDING
                    && \Illuminate\Support\Carbon::parse(
                        $invitation->expires_at
                    )->lte(now())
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

        return response()->json([
            'invitations' => $invitations,

            'pending_count' => $invitations
                ->where('status', ClinicInvitation::STATUS_PENDING)
                ->count(),
        ]);
    }

    public function open(
        Request $request,
        string $token
    ): RedirectResponse {
        $invitation = ClinicInvitation::query()
            ->where('token', hash('sha256', $token))
            ->firstOrFail();

        abort_unless(
            $invitation->canRespond(),
            410,
            'Термін дії запрошення закінчився або воно вже неактивне.'
        );

        // Зберігаємо запрошення для подальшої обробки
        $request->session()->put(
            'pending_clinic_invitation_id',
            $invitation->id
        );

        // Користувач ще не авторизований
        if (!$request->user()) {
            return redirect()->route('login');
        }

        // Перевіряємо відповідність електронної пошти
        abort_unless(
            mb_strtolower(trim($request->user()->email))
            === $invitation->email,
            403,
            'Запрошення адресоване іншому користувачу.'
        );

        // Перевіряємо прив’язку до облікового запису
        abort_unless(
            !$invitation->user_id
            || (int) $invitation->user_id
            === (int) $request->user()->id,
            403
        );

        if (!$request->user()->hasVerifiedEmail()) {
            return redirect()->route('verification.notice');
        }

        return redirect()->route(
            'professional-profile.index',
            ['tab' => 'invitations']
        );
    }


    public function accept(
        Request $request,
        int $invitation
    ): JsonResponse {
        $this->invitationService->accept(
            $invitation,
            $request->user()
        );

        $request->session()->forget('pending_clinic_invitation_id');

        return response()->json([
            'message' => 'Запрошення успішно прийнято.',
        ]);
    }

    public function reject(
        Request $request,
        int $invitation
    ): JsonResponse {
        $this->invitationService->reject(
            $invitation,
            $request->user()
        );

        $request->session()->forget('pending_clinic_invitation_id');

        return response()->json([
            'message' => 'Запрошення відхилено.',
        ]);
    }
}