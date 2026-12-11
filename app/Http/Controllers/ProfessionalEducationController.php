<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfessionalEducationRequest;
use App\Models\ProfessionalProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ProfessionalEducationController extends Controller
{
    public function store(
        ProfessionalEducationRequest $request
    ): RedirectResponse {
        $profile = $this->getProfile($request);

        $profile->educations()->create(
            $request->validated()
        );

        return back()->with(
            'success',
            __('Освіту успішно додано')
        );
    }

    public function update(
        ProfessionalEducationRequest $request,
        int $education
    ): RedirectResponse {
        $profile = $this->getProfile($request);

        $item = $profile->educations()
            ->findOrFail($education);

        $item->update($request->validated());

        return back()->with(
            'success',
            __('Дані про освіту успішно оновлено')
        );
    }

    public function destroy(
        Request $request,
        int $education
    ): RedirectResponse {
        $profile = $this->getProfile($request);

        $item = $profile->educations()
            ->findOrFail($education);

        $item->delete();

        return back()->with(
            'success',
            __('Запис про освіту видалено')
        );
    }

    private function getProfile(
        Request $request
    ): ProfessionalProfile {
        return ProfessionalProfile::firstOrCreate([
            'user_id' => $request->user()->id,
        ]);
    }
}