<?php

declare(strict_types=1);

namespace App\Http\Requests\Reports;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBatchesRequest extends FormRequest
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

            'hide_zero' => $this->input('hide_zero', true),
        ]);
    }

    public function rules(): array
    {
        return [
            'store_id' => [
                'nullable',
                'integer',
                'min:1',
                'max:9223372036854775807',
            ],

            'as_of' => [
                'nullable',
                'string',
                'date_format:Y-m-d',
                'before_or_equal:' . now('Europe/Kyiv')->toDateString(),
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

            'is_instrument' => [
                'nullable',
                'boolean',
            ],

            'supplier_id' => [
                'nullable',
                'integer',
                'min:1',
                'max:9223372036854775807',
            ],

            'expiry_status' => [
                'nullable',
                'string',
                Rule::in([
                    'expired',
                    'expiring',
                    'valid',
                    'no_expiry',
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