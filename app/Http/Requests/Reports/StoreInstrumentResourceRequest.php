<?php

declare(strict_types=1);

namespace App\Http\Requests\Reports;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInstrumentResourceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'search' => is_string($this->input('search'))
                ? trim($this->input('search'))
                : $this->input('search'),

            'page' => $this->input('page', 1),

            'per_page' => $this->input('per_page', 25),

            'hide_zero' => $this->input(
                'hide_zero',
                true
            ),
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

            'as_of' => [
                'bail',
                'nullable',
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

            'resource_status' => [
                'nullable',
                'string',
                Rule::in([
                    'new',
                    'working',
                    'low_resource',
                    'fully_depreciated',
                    'depleted',
                    'unknown',
                ]),
            ],

            'hide_zero' => [
                'required',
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