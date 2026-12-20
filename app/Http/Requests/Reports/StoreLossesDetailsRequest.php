<?php

declare(strict_types=1);

namespace App\Http\Requests\Reports;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLossesDetailsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function withValidator(
        \Illuminate\Validation\Validator $validator
    ): void {
        $validator->after(function ($validator): void {
            if (
                $validator->errors()->has('date_from')
                || $validator->errors()->has('date_to')
            ) {
                return;
            }

            $from = $this->input('date_from');
            $to = $this->input('date_to');

            if ($from > $to) {
                $validator->errors()->add(
                    'date_to',
                    'Дата завершення періоду не може бути раніше дати початку.'
                );
            }
        });
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'page' => $this->input('page', 1),

            'per_page' => $this->input('per_page', 25),
        ]);
    }

    public function rules(): array
    {
        $today = now('Europe/Kyiv')->toDateString();

        return [
            'store_id' => [
                'required',
                'integer',
                'min:1',
                'max:9223372036854775807',
            ],

            'material_id' => [
                'required',
                'integer',
                'min:1',
                'max:9223372036854775807',
            ],

            'date_from' => [
                'bail',
                'required',
                'string',
                'date_format:Y-m-d',
                'before_or_equal:' . $today,
            ],

            'date_to' => [
                'bail',
                'required',
                'string',
                'date_format:Y-m-d',
                'before_or_equal:' . $today,
            ],

            'loss_type' => [
                'nullable',
                'string',
                Rule::in([
                    'instrument_breakage',
                    'expired',
                    'damaged',
                    'lost',
                    'inventory_shortage',
                    'other',
                ]),
            ],

            'is_instrument' => [
                'nullable',
                'boolean',
            ],

            'page' => [
                'required',
                'integer',
                'min:1',
                'max:2147483647',
            ],

            'per_page' => [
                'required',
                'integer',
                'min:1',
                'max:100',
            ],
        ];
    }
}
