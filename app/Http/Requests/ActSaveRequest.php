<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ActSaveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id' => ['nullable', 'integer', 'min:1'],

            'payload' => [
                'required',
                'array:act_number,act_date,patient_id,doctor_id,visit_id,status,rows',
            ],

            // Номер акта присвоюється лише на сервері.
            'payload.act_number' => ['exclude'],

            'payload.act_date' => [
                'required', 'date_format:Y-m-d H:i:s',
            ],

            'payload.patient_id' => [
                'required', 'integer', 'min:1',
            ],

            'payload.doctor_id' => [
                'nullable', 'integer', 'min:1',
            ],

            'payload.visit_id' => [
                'nullable', 'integer', 'min:1',
            ],

            'payload.status' => [
                'required', 'in:draft,posted',
            ],

            'payload.rows' => [
                'required', 'array', 'min:1',
            ],

            'payload.rows.*' => [
                'required',
                'array:row_id,pricing_id,quantity,components',
            ],

            'payload.rows.*.row_id' => [
                'required', 'string', 'max:64', 'distinct:strict',
            ],

            'payload.rows.*.pricing_id' => [
                'required', 'integer', 'min:1',
            ],

            'payload.rows.*.quantity' => [
                'required', 'integer', 'min:1', 'max:99999999',
            ],

            'payload.rows.*.components' => [
                'present', 'array',
            ],

            'payload.rows.*.components.*' => [
                'required',
                'array:material_id,quantity,mark_up,broken_batch_ids',
            ],

            'payload.rows.*.components.*.material_id' => [
                'required', 'integer', 'min:1',
            ],

            'payload.rows.*.components.*.quantity' => [
                'required',
                'string',
                'regex:/^\d{1,8}(\.\d{1,4})?$/D',
                'numeric',
                'gt:0',
            ],

            'payload.rows.*.components.*.broken_batch_ids' => [
                'sometimes',
                'array',
                'list',
            ],

            'payload.rows.*.components.*.broken_batch_ids.*' => [
                'required',
                'integer',
                'min:1',
            ],

            'payload.rows.*.components.*.mark_up' => [
                'sometimes',
                'required',
                'string',
                'regex:/^\d{1,6}(\.\d{1,4})?$/D',
                'numeric',
                'min:0',
            ],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'акт',
            'payload.act_date' => 'дата акта',
            'payload.patient_id' => 'пацієнт',
            'payload.doctor_id' => 'лікар',
            'payload.visit_id' => 'візит',
            'payload.status' => 'статус акта',
            'payload.rows' => 'послуги',
            'payload.rows.*.row_id' => 'ідентифікатор рядка',
            'payload.rows.*.pricing_id' => 'послуга',
            'payload.rows.*.quantity' => 'кількість послуг',
            'payload.rows.*.components' => 'матеріали',
            'payload.rows.*.components.*.material_id' => 'матеріал',
            'payload.rows.*.components.*.quantity' => 'кількість матеріалу',
            'payload.rows.*.components.*.mark_up' => 'націнка',
        ];
    }
}
