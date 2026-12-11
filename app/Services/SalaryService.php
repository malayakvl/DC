<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class SalaryService
{
    public function storeSettings(
        int $clinicId,
        int $filialId,
        array $data
    ): void {
        $schema = "clinic_{$clinicId}";
        $now = now();

        DB::table("salary_settings")
            ->upsert(
                [
                    [
                        'filial_id' => $filialId,

                        'shift_minutes' =>
                            (int) $data['shift_minutes'],

                        'deduct_material_cost' =>
                            (bool) $data['deduct_material_cost'],

                        'admin_time_source' =>
                            $data['admin_time_source'],

                        'created_at' => $now,
                        'updated_at' => $now,
                    ],
                ],
                ['filial_id'],
                [
                    'shift_minutes',
                    'deduct_material_cost',
                    'admin_time_source',
                    'updated_at',
                ]
            );
    }
}