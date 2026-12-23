<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMaterialSettingIndexRequest extends FormRequest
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
            'search' => [
                'nullable',
                'string',
                'max:255',
            ],

            'material_id' => [
                'nullable',
                'integer',
                'min:1',
            ],

            'category_id' => [
                'nullable',
                'integer',
                'min:1',
            ],

            'is_instrument' => [
                'nullable',
                'boolean',
            ],

            'monitoring_mode' => [
                'nullable',
                Rule::in([
                    'automatic',
                    'custom',
                    'excluded',
                ]),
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
            'store_id' => ['prohibited'],
        ];
    }

    public function attributes(): array
    {
        return [
            'search' => 'пошуковий запит',
            'material_id' => 'матеріал',
            'category_id' => 'категорія матеріалу',
            'is_instrument' => 'тип матеріалу',
            'monitoring_mode' => 'режим моніторингу',
            'page' => 'номер сторінки',
            'per_page' => 'кількість записів на сторінці',
        ];
    }
}