<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PricingUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Перевірка прав залишається в контролері.
        return true;
    }

    protected function prepareForValidation(): void
    {
        $rows = $this->input('rows');

        if (!is_array($rows)) {
            return;
        }

        $rows = array_map(function ($row) {
            if (!is_array($row)) {
                return $row;
            }

            foreach ([
                         'quantity',
                         'price',
                         'base_price',
                         'mark_up',
                         'total',
                     ] as $field) {
                if (isset($row[$field]) && is_string($row[$field])) {
                    $row[$field] = str_replace(
                        ',',
                        '.',
                        trim($row[$field])
                    );
                }
            }

            return $row;
        }, $rows);

        $this->merge(['rows' => $rows]);
    }

    public function rules(): array
    {
        return [
            'id' => [
                'nullable',
                'integer',
                'min:1',
            ],

            'name' => [
                'required',
                'string',
                'max:255',
            ],

            'category_id' => [
                'required',
                'integer',
                'min:1',
            ],

            'price' => [
                'required',
                'numeric',
                'decimal:0,2',
                'min:0',
                'max:99999999999999.99',
            ],

            'duration' => [
                'required',
                'numeric',
                'decimal:0,2',
                'min:0.01',
                'max:99999999.99',
            ],

            'rows' => [
                'present',
                'array',
            ],

            'rows.*' => [
                'required',
                'array',
            ],

            'rows.*.product_id' => [
                'required',
                'integer',
                'min:1',
            ],

            'rows.*.unit_id' => [
                'required',
                'integer',
                'min:1',
            ],

            'rows.*.quantity' => [
                'required',
                'numeric',
                'decimal:0,4',
                'min:0.0001',
                'max:99999999.9999',
            ],

            'rows.*.base_price' => [
                'required',
                'numeric',
                'decimal:0,8',
                'min:0',
                'max:999999999999.99999999',
            ],

            'rows.*.mark_up' => [
                'required',
                'numeric',
                'decimal:0,4',
                'min:-100',
                'max:999999.9999',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' =>
                'Вкажіть назву послуги.',

            'category_id.required' =>
                'Оберіть категорію послуги.',

            'price.required' =>
                'Вкажіть базову вартість послуги.',

            'price.min' =>
                'Вартість послуги не може бути від’ємною.',

            'duration.required' =>
                'Вкажіть тривалість послуги.',

            'duration.min' =>
                'Тривалість послуги має бути більшою за нуль.',

            'rows.*.product_id.required' =>
                'Оберіть матеріал зі списку.',

            'rows.*.unit_id.required' =>
                'Не визначено одиницю виміру матеріалу.',

            'rows.*.quantity.min' =>
                'Норма витрати має бути більшою за нуль.',

            'rows.*.quantity.decimal' =>
                'Допускається до 4 знаків після коми.',

            'rows.*.base_price.required' =>
                'Не визначено базову вартість матеріалу.',

            'rows.*.base_price.min' =>
                'Собівартість не може бути від’ємною.',

            'rows.*.mark_up.min' =>
                'Націнка не може бути меншою за -100%.',
        ];
    }
}