<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreMaterialSettingRequest extends FormRequest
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

            'material_id' => [
                'required',
                'integer',
                'min:1',
            ],

            'min_qty' => [
                'present',
                'nullable',
                'numeric',
                'decimal:0,4',
                'min:0',
                'max:99999999.9999',
            ],

            'min_fact_qty' => [
                'present',
                'nullable',
                'numeric',
                'decimal:0,4',
                'min:0',
                'max:99999999.9999',
            ],

            'min_uses_left' => [
                'present',
                'nullable',
                'numeric',
                'decimal:0,4',
                'min:0',
                'max:99999999.9999',
            ],

            'is_monitored' => [
                'required',
                'boolean',
            ],

            'analysis_days' => [
                'required',
                'integer',
                'between:1,365',
            ],

            'lead_time_days' => [
                'required',
                'integer',
                'between:0,365',
            ],

            'safety_days' => [
                'required',
                'integer',
                'between:0,365',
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
            'material_id' => 'матеріал',
            'min_qty' => 'мінімальна кількість',
            'min_fact_qty' => 'мінімальна фактична кількість',
            'min_uses_left' => 'мінімальний залишок ресурсу',
            'is_monitored' => 'моніторинг',
            'analysis_days' => 'період аналізу',
            'lead_time_days' => 'термін постачання',
            'safety_days' => 'страховий період',
        ];
    }
}
