<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfessionalDocumentRequest;
use App\Models\ProfessionalProfile;
use App\Services\ProfessionalAttachmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProfessionalDocumentController extends Controller
{
    private function getProfile(Request $request): ProfessionalProfile
    {
        return ProfessionalProfile::firstOrCreate([
            'user_id' => $request->user()->id,
        ]);
    }

    public function store(
        ProfessionalDocumentRequest $request
    ): RedirectResponse {
        $profile = $this->getProfile($request);

        $profile->documents()->create(
            $request->validated()
        );

        return back()->with(
            'success',
            __('Документ успішно додано')
        );
    }

    public function update(
        ProfessionalDocumentRequest $request,
        int $document
    ): RedirectResponse {
        $profile = $this->getProfile($request);

        $item = $profile->documents()
            ->findOrFail($document);

        $item->update($request->validated());

        return back()->with(
            'success',
            __('Документ успішно оновлено')
        );
    }

    public function destroy(
        Request $request,
        int $document,
        ProfessionalAttachmentService $attachmentService
    ): RedirectResponse {
        $profile = $this->getProfile($request);

        DB::transaction(function () use (
            $profile,
            $document,
            $attachmentService
        ) {
            $item = $profile->documents()
                ->lockForUpdate()
                ->findOrFail($document);

            $attachmentService->deleteAllForAttachable(
                $profile,
                'document',
                $item->id
            );

            $item->delete();
        });

        return back()->with(
            'success',
            __('Документ видалено')
        );
    }
}