<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ActPreviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Права доступа остаются на уровне
        // существующих middleware и контроллера.
        return true;
    }

    public function rules(): array
    {
        return [
            'act_date' => [
                'required',
                'date_format:Y-m-d',
            ],

            'rows' => [
                'required',
                'array',
                'min:1',
            ],

            'rows.*' => [
                'required',
                'array:row_id,pricing_id,quantity,components',
            ],

            'rows.*.row_id' => [
                'required',
                'string',
                'max:64',
                'distinct:strict',
            ],

            'rows.*.pricing_id' => [
                'required',
                'integer',
                'min:1',
            ],

            'rows.*.quantity' => [
                'required',
                'integer',
                'min:1',
                'max:99999999',
            ],

            'rows.*.components' => [
                'present',
                'array',
            ],

            'rows.*.components.*' => [
                'required',
                'array:material_id,quantity,mark_up,broken_batch_ids',
            ],

            'rows.*.components.*.material_id' => [
                'required',
                'integer',
                'min:1',
            ],

            'rows.*.components.*.quantity' => [
                'required',
                'string',
                'regex:/^\d{1,8}(\.\d{1,4})?$/D',
                'numeric',
                'gt:0',
            ],

            'rows.*.components.*.broken_batch_ids' => [
                'sometimes',
                'array',
                'list',
            ],

            'rows.*.components.*.broken_batch_ids.*' => [
                'required',
                'integer',
                'min:1',
            ],

            'rows.*.components.*.mark_up' => [
                'sometimes',
                'required',
                'string',
                'regex:/^\d{1,6}(\.\d{1,4})?$/D',
                'numeric',
                'min:0',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'act_date.required' =>
                'Вкажіть дату акта.',

            'act_date.date_format' =>
                'Некоректний формат дати акта.',

            'rows.required' =>
                'Додайте хоча б одну послугу.',

            'rows.*.row_id.distinct' =>
                'Ідентифікатори рядків не можуть повторюватися.',

            'rows.*.pricing_id.required' =>
                'Оберіть послугу.',

            'rows.*.quantity.min' =>
                'Кількість послуг повинна бути більшою за нуль.',

            'rows.*.components.*.material_id.required' =>
                'Оберіть матеріал.',

            'rows.*.components.*.quantity.regex' =>
                'Кількість матеріалу може містити до 4 знаків після коми.',

            'rows.*.components.*.quantity.gt' =>
                'Кількість матеріалу повинна бути більшою за нуль.',

            'rows.*.components.*.mark_up.regex' =>
                'Некоректне значення націнки.',
        ];
    }
}