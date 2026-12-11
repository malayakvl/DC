<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfessionalAttachmentRequest;
use App\Models\ProfessionalProfile;
use App\Services\ProfessionalAttachmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProfessionalAttachmentController extends Controller
{
    public function __construct(
        private readonly ProfessionalAttachmentService $service
    ) {}

    public function store(
        ProfessionalAttachmentRequest $request,
        string $type,
        int $attachable
    ): RedirectResponse {
        $profile = $this->getProfile($request);

        $this->service->upload(
            $profile,
            $type,
            $attachable,
            $request->file('file'),
            $request->validated('title')
        );

        return back()->with(
            'success',
            __('Документ успішно завантажено')
        );
    }

    public function show(
        Request $request,
        int $attachment
    ): StreamedResponse {
        $profile = $this->getProfile($request);

        $item = $this->service->findOwnedAttachment(
            $profile,
            $attachment
        );

        $disk = Storage::disk($item->disk);

        abort_unless($disk->exists($item->path), 404);

        return $disk->response(
            $item->path,
            $item->original_name,
            [
                'Content-Type' => $item->mime_type,
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
                'Content-Security-Policy' => "sandbox; default-src 'none'",
            ],
            'inline'
        );
    }

    public function download(
        Request $request,
        int $attachment
    ): StreamedResponse {
        $profile = $this->getProfile($request);

        $item = $this->service->findOwnedAttachment(
            $profile,
            $attachment
        );

        $disk = Storage::disk($item->disk);

        abort_unless($disk->exists($item->path), 404);

        return $disk->download(
            $item->path,
            $item->original_name,
            [
                'Content-Type' => $item->mime_type,
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]
        );
    }

    public function destroy(
        Request $request,
        int $attachment
    ): RedirectResponse {
        $profile = $this->getProfile($request);

        $this->service->delete(
            $profile,
            $attachment
        );

        return back()->with(
            'success',
            __('Документ успішно видалено')
        );
    }

    private function getProfile(
        Request $request
    ): ProfessionalProfile {
        return ProfessionalProfile::where(
            'user_id',
            $request->user()->id
        )->firstOrFail();
    }
}