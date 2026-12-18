<?php

declare(strict_types=1);

namespace App\Http\Requests\Reports;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreTurnoverDetailsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'page' => $this->input('page', 1),

            'per_page' => $this->input('per_page', 25),
        ]);
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                // Сравниваем только успешно валидированные даты.
                if (
                    $validator->errors()->has('date_from')
                    || $validator->errors()->has('date_to')
                ) {
                    return;
                }

                $dateFrom = $this->input('date_from');
                $dateTo = $this->input('date_to');

                if ($dateFrom > $dateTo) {
                    $validator->errors()->add(
                        'date_to',
                        __('validation.after_or_equal', [
                            'attribute' => 'date_to',
                            'date' => 'date_from',
                        ])
                    );
                }
            },
        ];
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