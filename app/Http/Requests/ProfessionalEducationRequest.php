<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfessionalEducationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasVerifiedEmail() ?? false;
    }

    public function rules(): array
    {
        $currentYear = now()->year;

        return [
            'institution' => [
                'required',
                'string',
                'max:255',
            ],

            'education_level' => [
                'nullable',
                'string',
                'max:100',
            ],

            'speciality' => [
                'nullable',
                'string',
                'max:255',
            ],

            'qualification' => [
                'nullable',
                'string',
                'max:255',
            ],

            'start_year' => [
                'nullable',
                'integer',
                'min:1900',
                'max:' . $currentYear,
            ],

            'graduation_year' => [
                'nullable',
                'integer',
                'min:1900',
                'max:' . $currentYear,
                Rule::when(
                    $this->filled('start_year'),
                    ['gte:start_year']
                ),
            ],

            'diploma_number' => [
                'nullable',
                'string',
                'max:100',
            ],

            'issued_at' => [
                'nullable',
                'date_format:Y-m-d',
                'before_or_equal:today',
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
            'institution' => 'навчальний заклад',
            'education_level' => 'рівень освіти',
            'speciality' => 'спеціальність',
            'qualification' => 'кваліфікація',
            'start_year' => 'рік вступу',
            'graduation_year' => 'рік закінчення',
            'diploma_number' => 'номер диплома',
            'issued_at' => 'дата видачі диплома',
            'notes' => 'додаткова інформація',
        ];
    }
}