<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ProfessionalProfileUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasVerifiedEmail() ?? false;
    }

    public function rules(): array
    {
        return [
            'middle_name'       => ['nullable', 'string', 'max:100'],
            'birth_date'        => ['nullable', 'date_format:Y-m-d', 'before:today'],
            'phone'             => ['nullable', 'string', 'max:30'],
            'country'           => ['nullable', 'string', 'max:100'],
            'region'            => ['nullable', 'string', 'max:100'],
            'city'              => ['nullable', 'string', 'max:100'],
            'career_start_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'bio'               => ['nullable', 'string', 'max:5000'],
        ];
    }
}