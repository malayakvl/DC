<?php

declare(strict_types=1);

namespace App\Http\Requests\Reports;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLossesRequest extends FormRequest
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
        $today = now('Europe/Kyiv');

        $this->merge([
            'date_from' => $this->input('date_from', $today->copy()->startOfMonth()->toDateString()),
            'date_to' => $this->input('date_to', $today->toDateString()),
            'search' => is_string($this->input('search'))
                ? trim($this->input('search'))
                : $this->input('search'),

            'page' => $this->input('page', 1),

            'per_page' => $this->input('per_page', 25),
        ]);
    }

    public function rules(): array
    {
        $today = now('Europe/Kyiv')->toDateString();

        return [
            'store_id' => [
                'nullable',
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

            'category_id' => [
                'nullable',
                'integer',
                'min:1',
                'max:9223372036854775807',
            ],

            'search' => [
                'nullable',
                'string',
                'max:255',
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
