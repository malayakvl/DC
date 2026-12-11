<?php

namespace App\Http\Controllers;

use App\Models\ProfessionalProfile;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use App\Http\Requests\ProfessionalProfileUpdateRequest;
use Illuminate\Http\RedirectResponse;
use App\Http\Requests\ProfessionalAvatarRequest;
use Illuminate\Support\Facades\Storage;
use App\Services\ClinicInvitationService;
use App\Services\ProfessionalClinicService;

class ProfessionalProfileController extends Controller
{
    public function __construct(
        private readonly ClinicInvitationService $invitationService,
        private readonly ProfessionalClinicService $clinicService
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();

        $profile = ProfessionalProfile::firstOrCreate([
            'user_id' => $user->id,
        ]);
        $profile->load([
            'educations' => fn ($query) => $query
                ->orderByRaw('graduation_year DESC NULLS LAST')
                ->orderByDesc('id'),

            'educations.attachments' => fn ($query) => $query
                ->orderByDesc('id'),

            'qualifications' => fn ($query) => $query
                ->orderByRaw('issued_at DESC NULLS LAST')
                ->orderByDesc('id'),

            'qualifications.attachments' => fn ($query) => $query
                ->orderByDesc('id'),

            'certificates' => fn ($query) => $query
                ->orderByRaw('end_date DESC NULLS LAST')
                ->orderByDesc('id'),

            'certificates.attachments' => fn ($query) => $query
                ->orderByDesc('id'),

            'documents' => fn ($query) => $query
                ->orderBy('document_type')
                ->orderByDesc('issued_at')
                ->orderByDesc('id'),

            'documents.attachments' => fn ($query) => $query
                ->orderByDesc('id'),
        ]);
        $invitationData = $this->invitationService->getForUser($user);
        $clinics = $this->clinicService->getForUser($user);


        return Inertia::render('ProfessionalProfile/Index', [
            'profile' => $profile,
            'invitations' => $invitationData['invitations'],
            'pendingInvitationsCount' => $invitationData['pending_count'],
            'clinics' => $clinics,
            'user' => $user->only([
                'id',
                'first_name',
                'last_name',
                'email',
                'email_verified_at',
            ]),
        ]);
    }

    public function update(
        ProfessionalProfileUpdateRequest $request
    ): RedirectResponse {
        $profile = ProfessionalProfile::firstOrCreate([
            'user_id' => $request->user()->id,
        ]);

        $profile->update($request->validated());

        return back()->with('success', __('Профіль успішно оновлено'));
    }

    public function updateAvatar(
        ProfessionalAvatarRequest $request
    ): RedirectResponse {
        $user = $request->user();

        $profile = ProfessionalProfile::firstOrCreate([
            'user_id' => $user->id,
        ]);

        $oldAvatar = $profile->avatar;

        $path = $request->file('avatar')->store(
            "professional-profiles/{$user->id}/avatar",
            'local'
        );

        if (!$path) {
            return back()->withErrors([
                'avatar' => __('Не вдалося завантажити фотографію'),
            ]);
        }

        try {
            $profile->update([
                'avatar' => $path,
            ]);
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);

            throw $e;
        }

        if ($oldAvatar) {
            Storage::disk('local')->delete($oldAvatar);
        }

        return back()->with('success', __('Фотографію оновлено'));
    }

    public function showAvatar(Request $request)
    {
        $profile = ProfessionalProfile::where(
            'user_id',
            $request->user()->id
        )->firstOrFail();

        abort_unless(
            $profile->avatar &&
            Storage::disk('local')->exists($profile->avatar),
            404
        );

        return Storage::disk('local')->response(
            $profile->avatar,
            null,
            [
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]
        );
    }

    public function destroyAvatar(Request $request): RedirectResponse
    {
        $profile = ProfessionalProfile::where(
            'user_id',
            $request->user()->id
        )->firstOrFail();

        $oldAvatar = $profile->avatar;

        $profile->update([
            'avatar' => null,
        ]);

        if ($oldAvatar) {
            Storage::disk('local')->delete($oldAvatar);
        }

        return back()->with('success', __('Фотографію видалено'));
    }
}