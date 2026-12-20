<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreMaterialSettingBulkRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && (
                $user->canClinic('store-edit')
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

            'material_ids' => [
                'required',
                'array',
                'list',
                'min:1',
                'max:500',
            ],

            'material_ids.*' => [
                'required',
                'integer',
                'min:1',
                'distinct',
            ],

            'is_monitored' => [
                'required',
                'boolean',
            ],

            'clinic_id' => ['prohibited'],
            'filial_id' => ['prohibited'],
            'schema' => ['prohibited'],
            'id' => ['prohibited'],
        ];
    }

    public function attributes(): array
    {
        return [
            'store_id' => 'склад',
            'material_ids' => 'матеріали',
            'material_ids.*' => 'матеріал',
            'is_monitored' => 'стан моніторингу',
        ];
    }
}