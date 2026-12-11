<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfessionalDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasVerifiedEmail() ?? false;
    }

    public function rules(): array
    {
        return [
            'document_type' => [
                'required',
                'string',
                'max:50',
                Rule::in([
                    'passport',
                    'tax_number',
                    'international_passport',
                    'medical_book',
                    'military_document',
                    'name_change',
                    'other',
                ]),
            ],

            'title' => [
                'required',
                'string',
                'max:255',
            ],

            'document_number' => [
                'nullable',
                'string',
                'max:100',
            ],

            'issued_by' => [
                'nullable',
                'string',
                'max:255',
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
            'document_type' => 'тип документа',
            'title' => 'назва документа',
            'document_number' => 'серія та номер документа',
            'issued_by' => 'ким видано',
            'issued_at' => 'дата видачі',
            'valid_until' => 'термін дії',
            'notes' => 'додаткова інформація',
        ];
    }
}