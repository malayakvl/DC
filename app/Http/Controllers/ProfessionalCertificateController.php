<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfessionalCertificateRequest;
use App\Models\ProfessionalProfile;
use App\Services\ProfessionalAttachmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProfessionalCertificateController extends Controller
{
    private function getProfile(Request $request): ProfessionalProfile
    {
        return ProfessionalProfile::firstOrCreate([
            'user_id' => $request->user()->id,
        ]);
    }

    public function store(
        ProfessionalCertificateRequest $request
    ): RedirectResponse {
        $profile = $this->getProfile($request);

        $profile->certificates()->create(
            $request->validated()
        );

        return back()->with(
            'success',
            __('Сертифікат успішно додано')
        );
    }

    public function update(
        ProfessionalCertificateRequest $request,
        int $certificate
    ): RedirectResponse {
        $profile = $this->getProfile($request);

        $item = $profile->certificates()
            ->findOrFail($certificate);

        $item->update($request->validated());

        return back()->with(
            'success',
            __('Сертифікат успішно оновлено')
        );
    }

    public function destroy(
        Request $request,
        int $certificate,
        ProfessionalAttachmentService $attachmentService
    ): RedirectResponse {
        $profile = $this->getProfile($request);

        DB::transaction(function () use (
            $profile,
            $certificate,
            $attachmentService
        ) {
            $item = $profile->certificates()
                ->lockForUpdate()
                ->findOrFail($certificate);

            $attachmentService->deleteAllForAttachable(
                $profile,
                'certificate',
                $item->id
            );

            $item->delete();
        });

        return back()->with(
            'success',
            __('Сертифікат видалено')
        );
    }
}