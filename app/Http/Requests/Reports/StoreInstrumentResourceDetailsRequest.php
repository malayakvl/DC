<?php

declare(strict_types=1);

namespace App\Http\Requests\Reports;

use Illuminate\Foundation\Http\FormRequest;

class StoreInstrumentResourceDetailsRequest extends FormRequest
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

            'as_of' => [
                'bail',
                'nullable',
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