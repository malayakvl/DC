<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InvoiceUpdateRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'id' => ['nullable', 'integer', 'min:1'],

            'invoice_number' => ['required', 'string', 'max:100'],
            'invoice_date' => ['required', 'date'],

            'supplier_id' => ['required', 'integer', 'min:1'],
            'customer_id' => ['required', 'integer', 'min:1'],
            'store_id' => ['required', 'integer', 'min:1'],
            'currency_id' => ['required', 'integer', 'min:1'],
            'tax_id' => ['required', 'integer', 'min:1'],

            'status' => [
                'required',
                Rule::in(['draft', 'posted']),
            ],

            'ttn' => ['nullable', 'string', 'max:100'],

            'total_amount' => ['nullable', 'numeric', 'min:0'],

            'rows' => ['required', 'array', 'min:1'],
            'rows.*' => ['required', 'array:product_id,unit_id,fact_unit_id,quantity,fact_qty,pack_qty,price,total,expiry_date,is_kit,kit_items'],

            'rows.*.is_kit' => ['sometimes', 'boolean'],
            'rows.*.product_id' => ['required', 'integer', 'min:1'],
            'rows.*.unit_id' => ['required', 'integer', 'min:1'],
            'rows.*.fact_unit_id' => ['required_unless:rows.*.is_kit,true', 'nullable', 'integer', 'min:1'],
            'rows.*.quantity' => ['required', 'numeric', 'gt:0', 'max:99999999.9999', 'decimal:0,4'],
            'rows.*.fact_qty' => ['required_unless:rows.*.is_kit,true', 'nullable', 'numeric', 'gt:0', 'max:99999999.9999', 'decimal:0,4'],
            'rows.*.pack_qty' => ['nullable', 'numeric', 'min:0', 'max:99999999.9999', 'decimal:0,4'],
            'rows.*.price' => ['required', 'numeric', 'min:0', 'max:99999999999999.99', 'decimal:0,2'],
            'rows.*.total' => ['required', 'numeric', 'min:0', 'max:99999999999999.99', 'decimal:0,2'],
            'rows.*.expiry_date' => ['nullable', 'date'],
            'rows.*.kit_items' => ['required_if:rows.*.is_kit,true', 'prohibited_unless:rows.*.is_kit,true', 'array', 'min:1'],
            'rows.*.kit_items.*' => ['required', 'array:product_id,unit_id,fact_unit_id,quantity,fact_qty,price,total,expiry_date'],
            'rows.*.kit_items.*.product_id' => ['required', 'integer', 'min:1'],
            'rows.*.kit_items.*.unit_id' => ['required', 'integer', 'min:1'],
            'rows.*.kit_items.*.fact_unit_id' => ['required', 'integer', 'min:1'],
            'rows.*.kit_items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:99999999.9999', 'decimal:0,4'],
            'rows.*.kit_items.*.fact_qty' => ['required', 'numeric', 'gt:0', 'max:99999999.9999', 'decimal:0,4'],
            'rows.*.kit_items.*.price' => ['required', 'numeric', 'min:0', 'max:99999999999999.99', 'decimal:0,2'],
            'rows.*.kit_items.*.total' => ['required', 'numeric', 'min:0', 'max:99999999999999.99', 'decimal:0,2'],
            'rows.*.kit_items.*.expiry_date' => ['nullable', 'date'],
        ];
    }

    public function after(): array
    {
        return [function (\Illuminate\Validation\Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            foreach ($this->input('rows', []) as $index => $row) {
                if (!filter_var($row['is_kit'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                    continue;
                }

                if ((string) ($row['quantity'] ?? '') !== '1' && (float) $row['quantity'] !== 1.0) {
                    $validator->errors()->add("rows.{$index}.quantity", 'Один рядок комплекту має відповідати одному комплекту.');
                }

                if (($row['fact_qty'] ?? null) !== null || ($row['fact_unit_id'] ?? null) !== null) {
                    $validator->errors()->add("rows.{$index}.fact_qty", 'Комплект не має власної фактичної кількості.');
                }

                $seen = [];
                foreach ($row['kit_items'] as $childIndex => $child) {
                    $id = (int) $child['product_id'];
                    if (isset($seen[$id]) || $id === (int) $row['product_id']) {
                        $validator->errors()->add("rows.{$index}.kit_items.{$childIndex}.product_id", 'Повторна або недопустима позиція комплекту.');
                    }
                    $seen[$id] = true;
                }
            }
        }];
    }
}
