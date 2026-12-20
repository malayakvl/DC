<?php

declare(strict_types=1);

namespace App\Http\Requests\Reports;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCriticalStockReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && (
                $user->canClinic('report-view')
                || $user->canClinic('report-all')
            )
            && (
                $user->canClinic('store-view')
                || $user->canClinic('store-all')
            );
    }

    public function rules(): array
    {
        return [
            'store_id' => [
                'required',
                'integer',
                'min:1',
            ],

            'search' => [
                'nullable',
                'string',
                'max:255',
            ],

            'category_id' => [
                'nullable',
                'integer',
                'min:1',
            ],

            'status' => [
                'nullable',
                Rule::in([
                    'out_of_stock',
                    'critical',
                    'reorder',
                    'insufficient_data',
                    'sufficient',
                ]),
            ],

            'is_instrument' => [
                'nullable',
                'boolean',
            ],

            'page' => [
                'sometimes',
                'integer',
                'min:1',
                'max:1000000',
            ],

            'per_page' => [
                'sometimes',
                'integer',
                'min:1',
                'max:100',
            ],

            'clinic_id' => ['prohibited'],
            'filial_id' => ['prohibited'],
            'schema' => ['prohibited'],
        ];
    }

    public function attributes(): array
    {
        return [
            'store_id' => 'склад',
            'search' => 'пошук',
            'category_id' => 'категорія матеріалу',
            'status' => 'статус залишку',
            'is_instrument' => 'тип матеріалу',
            'page' => 'номер сторінки',
            'per_page' => 'кількість записів на сторінці',
        ];
    }
}
