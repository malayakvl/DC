<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfessionalQualificationRequest;
use App\Models\ProfessionalProfile;
use App\Services\ProfessionalAttachmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProfessionalQualificationController extends Controller
{
    private function getProfile(Request $request): ProfessionalProfile
    {
        return ProfessionalProfile::firstOrCreate([
            'user_id' => $request->user()->id,
        ]);
    }

    public function store(
        ProfessionalQualificationRequest $request
    ): RedirectResponse {
        $profile = $this->getProfile($request);

        $profile->qualifications()->create(
            $request->validated()
        );

        return back()->with(
            'success',
            __('Кваліфікацію успішно додано')
        );
    }

    public function update(
        ProfessionalQualificationRequest $request,
        int $qualification
    ): RedirectResponse {
        $profile = $this->getProfile($request);

        $item = $profile->qualifications()
            ->findOrFail($qualification);

        $item->update($request->validated());

        return back()->with(
            'success',
            __('Кваліфікацію успішно оновлено')
        );
    }

    public function destroy(
        Request $request,
        int $qualification,
        ProfessionalAttachmentService $attachmentService
    ): RedirectResponse {
        $profile = $this->getProfile($request);

        DB::transaction(function () use (
            $profile,
            $qualification,
            $attachmentService
        ) {
            $item = $profile->qualifications()
                ->lockForUpdate()
                ->findOrFail($qualification);

            $attachmentService->deleteAllForAttachable(
                $profile,
                'qualification',
                $item->id
            );

            $item->delete();
        });

        return back()->with(
            'success',
            __('Кваліфікацію видалено')
        );
    }
}