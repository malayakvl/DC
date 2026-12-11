<?php
namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SalarySettingsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'shift_minutes' => [
                'required',
                'integer',
                'min:1',
                'max:1440',
            ],

            'deduct_material_cost' => [
                'required',
                'boolean',
            ],

            'admin_time_source' => [
                'required',
                Rule::in([
                    'clinic_hours',
                    'appointments',
                ]),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'shift_minutes.required' =>
                'Вкажіть тривалість зміни.',

            'shift_minutes.integer' =>
                'Тривалість зміни має бути цілим числом.',

            'shift_minutes.min' =>
                'Мінімальна тривалість зміни — 1 хвилина.',

            'shift_minutes.max' =>
                'Максимальна тривалість зміни — 1440 хвилин.',

            'deduct_material_cost.boolean' =>
                'Некоректне значення налаштування собівартості.',

            'admin_time_source.in' =>
                'Некоректне джерело обліку робочого часу.',
        ];
    }
}