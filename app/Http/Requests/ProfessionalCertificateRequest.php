<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfessionalCertificateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasVerifiedEmail() ?? false;
    }

    public function rules(): array
    {
        return [
            'title' => [
                'required',
                'string',
                'max:255',
            ],

            'event_type' => [
                'nullable',
                'string',
                'max:50',
            ],

            'organizer' => [
                'nullable',
                'string',
                'max:255',
            ],

            'certificate_number' => [
                'nullable',
                'string',
                'max:100',
            ],

            'start_date' => [
                'nullable',
                'date_format:Y-m-d',
                'before_or_equal:today',
            ],

            'end_date' => [
                'nullable',
                'date_format:Y-m-d',
                'before_or_equal:today',
                Rule::when(
                    $this->filled('start_date'),
                    ['after_or_equal:start_date']
                ),
            ],

            'issued_at' => [
                'nullable',
                'date_format:Y-m-d',
                'before_or_equal:today',
                Rule::when(
                    $this->filled('end_date'),
                    ['after_or_equal:end_date']
                ),
            ],

            'valid_until' => [
                'nullable',
                'date_format:Y-m-d',
                Rule::when(
                    $this->filled('issued_at'),
                    ['after_or_equal:issued_at']
                ),
                Rule::when(
                    !$this->filled('issued_at')
                    && $this->filled('end_date'),
                    ['after_or_equal:end_date']
                ),
            ],

            'bpr_points' => [
                'nullable',
                'numeric',
                'decimal:0,2',
                'min:0',
                'max:999999.99',
            ],

            'duration_hours' => [
                'nullable',
                'numeric',
                'decimal:0,2',
                'min:0',
                'max:999999.99',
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
            'title' => 'назва заходу',
            'event_type' => 'тип заходу',
            'organizer' => 'організатор',
            'certificate_number' => 'номер сертифіката',
            'start_date' => 'дата початку',
            'end_date' => 'дата завершення',
            'issued_at' => 'дата видачі сертифіката',
            'valid_until' => 'термін дії',
            'bpr_points' => 'бали БПР',
            'duration_hours' => 'кількість годин',
            'notes' => 'додаткова інформація',
        ];
    }
}