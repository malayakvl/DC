<?php

declare(strict_types=1);

namespace App\Http\Requests\Reports;

class StoreCriticalStockPageRequest extends StoreCriticalStockReportRequest
{
    public function rules(): array
    {
        $rules = parent::rules();

        $rules['store_id'] = [
            'nullable',
            'integer',
            'min:1',
        ];

        return $rules;
    }
}