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

            'invoice_number' => ['required', 'string', 'max:255'],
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

            'ttn' => ['nullable', 'string', 'max:255'],

            'total_amount' => ['nullable', 'numeric', 'min:0'],

            'rows' => ['required', 'array', 'min:1'],

            'rows.*.product_id' => ['required', 'integer', 'min:1'],
            'rows.*.unit_id' => ['required', 'integer', 'min:1'],

            'rows.*.quantity' => ['required', 'numeric', 'gt:0'],
            'rows.*.fact_qty' => ['required', 'numeric', 'gt:0'],

            'rows.*.price' => ['required', 'numeric', 'min:0'],
            'rows.*.total' => ['required', 'numeric', 'min:0'],

            'rows.*.expiry_date' => ['nullable', 'date'],
        ];
    }
}