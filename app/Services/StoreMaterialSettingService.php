<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Services\Reports\StoreAccessService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StoreMaterialSettingService
{
    public function __construct(
        private readonly StoreAccessService $storeAccess
    ) {}

    /**
     * Получить настройки мониторинга склада.
     */
    public function get(
        User $user,
        int $storeId
    ): Collection {
        $schema = $this->storeAccess->authorizeStore(
            $user,
            $storeId
        );

        return DB::table(
            "{$schema}.store_material_settings as sms"
        )
            ->join(
                "{$schema}.materials as m",
                'm.id',
                '=',
                'sms.material_id'
            )
            ->where('sms.store_id', $storeId)
            ->select([
                'sms.*',
                'm.name as material_name',
                'm.is_instrument',
            ])
            ->orderBy('m.name')
            ->orderBy('m.id')
            ->get();
    }

    /**
     * Создать или обновить настройки мониторинга.
     */
    public function save(
        User $user,
        array $data
    ): object {
        $this->authorizeEdit($user);

        $storeId = (int) $data['store_id'];
        $materialId = (int) $data['material_id'];

        $schema = $this->storeAccess->authorizeStore(
            $user,
            $storeId
        );

        return DB::transaction(function () use (
            $schema,
            $storeId,
            $materialId,
            $data
        ) {
            $material = DB::table(
                "{$schema}.materials"
            )
                ->where('id', $materialId)
                ->sharedLock()
                ->first([
                    'id',
                    'is_instrument',
                ]);

            if (!$material) {
                throw ValidationException::withMessages([
                    'material_id' => [
                        'Матеріал не знайдено.',
                    ],
                ]);
            }

            if (
                !$material->is_instrument
                && $data['min_uses_left'] !== null
            ) {
                throw ValidationException::withMessages([
                    'min_uses_left' => [
                        'Мінімальний залишок ресурсу '
                        . 'доступний лише для інструментів.',
                    ],
                ]);
            }

            $now = now();

            DB::table(
                "{$schema}.store_material_settings"
            )->upsert(
                [
                    [
                        'store_id' => $storeId,
                        'material_id' => $materialId,
                        'min_qty' => $data['min_qty'],
                        'min_fact_qty' => $data['min_fact_qty'],
                        'min_uses_left' => $data['min_uses_left'],
                        'is_monitored' => $data['is_monitored'],
                        'analysis_days' => $data['analysis_days'],
                        'lead_time_days' => $data['lead_time_days'],
                        'safety_days' => $data['safety_days'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ],
                ],
                [
                    'store_id',
                    'material_id',
                ],
                [
                    'min_qty',
                    'min_fact_qty',
                    'min_uses_left',
                    'is_monitored',
                    'analysis_days',
                    'lead_time_days',
                    'safety_days',
                    'updated_at',
                ]
            );

            return DB::table(
                "{$schema}.store_material_settings"
            )
                ->where('store_id', $storeId)
                ->where('material_id', $materialId)
                ->sole();
        });
    }

    /**
     * Удалить настройки мониторинга материала.
     */
    public function delete(
        User $user,
        int $storeId,
        int $materialId
    ): void {
        $this->authorizeEdit($user);

        $schema = $this->storeAccess->authorizeStore(
            $user,
            $storeId
        );

        $deleted = DB::table(
            "{$schema}.store_material_settings"
        )
            ->where('store_id', $storeId)
            ->where('material_id', $materialId)
            ->delete();

        abort_if(
            $deleted === 0,
            404,
            'Monitoring settings not found.'
        );
    }

    /**
     * Проверить право изменения настроек склада.
     */
    private function authorizeEdit(User $user): void
    {
        abort_unless(
            $user->canClinic('store-edit')
            || $user->canClinic('store-all'),
            403,
            'Insufficient warehouse edit permissions.'
        );
    }
}
