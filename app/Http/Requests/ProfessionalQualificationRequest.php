<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfessionalQualificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasVerifiedEmail() ?? false;
    }

    public function rules(): array
    {
        return [
            'speciality' => [
                'required',
                'string',
                'max:255',
            ],

            'specialization' => [
                'nullable',
                'string',
                'max:255',
            ],

            'qualification' => [
                'nullable',
                'string',
                'max:255',
            ],

            'category' => [
                'nullable',
                'string',
                'max:100',
            ],

            'institution' => [
                'nullable',
                'string',
                'max:255',
            ],

            'document_number' => [
                'nullable',
                'string',
                'max:100',
            ],

            'issued_at' => [
                'nullable',
                'date_format:Y-m-d',
                'before_or_equal:today',
            ],

            'valid_until' => [
                'nullable',
                'date_format:Y-m-d',
                Rule::when(
                    $this->filled('issued_at'),
                    ['after_or_equal:issued_at']
                ),
            ],

            'notes' => [
                'nullable',
                'string',
                'max:5000',
            ],
        ];
    }

    public function attributes(): array
    {
        return [
            'speciality' => 'спеціальність',
            'specialization' => 'спеціалізація',
            'qualification' => 'кваліфікація',
            'category' => 'кваліфікаційна категорія',
            'institution' => 'заклад, що видав документ',
            'document_number' => 'номер документа',
            'issued_at' => 'дата видачі',
            'valid_until' => 'термін дії',
            'notes' => 'додаткова інформація',
        ];
    }
}