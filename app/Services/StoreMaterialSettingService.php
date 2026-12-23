<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Services\Reports\StoreAccessService;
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
        int $storeId,
        array $filters = []
    ): array {
        $schema = $this->storeAccess->authorizeStore(
            $user,
            $storeId
        );

        // Параметри фільтрації та пагінації.
        $page = max(
            1,
            min(1000000, (int) ($filters['page'] ?? 1))
        );

        $perPage = max(
            1,
            min(100, (int) ($filters['per_page'] ?? 25))
        );

        $search = trim((string) ($filters['search'] ?? ''));

        $materialId = $filters['material_id'] ?? null;
        $categoryId = $filters['category_id'] ?? null;
        $isInstrument = $filters['is_instrument'] ?? null;
        $monitoringMode = $filters['monitoring_mode'] ?? null;

        // Усі матеріали, які коли-небудь
        // надходили на вибраний склад.
        $receivedMaterials = DB::table(
            "{$schema}.store_movements as sm"
        )
            ->where('sm.store_id', $storeId)
            ->where('sm.direction', 1)
            ->select([
                'sm.store_id',
                'sm.material_id',
            ])
            ->distinct();

        // Базова вибірка матеріалів з ефективними
        // налаштуваннями моніторингу.
        $materials = DB::query()
            ->fromSub($receivedMaterials, 'rm')
            ->join(
                "{$schema}.materials as m",
                'm.id',
                '=',
                'rm.material_id'
            )
            ->leftJoin(
                "{$schema}.store_material_settings as sms",
                function ($join) {
                    $join
                        ->on('sms.store_id', '=', 'rm.store_id')
                        ->on('sms.material_id', '=', 'rm.material_id');
                }
            )
            ->select([
                'sms.id',
                'rm.store_id',
                'rm.material_id',
                'm.name as material_name',
                'm.category_id',
                'm.is_instrument',
                'sms.min_qty',
                'sms.min_fact_qty',
                'sms.min_uses_left',
                'sms.created_at',
                'sms.updated_at',
            ])
            ->selectRaw("
            COALESCE(sms.is_monitored, true) AS is_monitored,
            COALESCE(sms.analysis_days, 30) AS analysis_days,
            COALESCE(sms.lead_time_days, 7) AS lead_time_days,
            COALESCE(sms.safety_days, 3) AS safety_days,
            CASE
                WHEN sms.id IS NULL THEN 'automatic'
                WHEN sms.is_monitored = false THEN 'excluded'
                ELSE 'custom'
            END AS monitoring_mode
        ");

        // Загальна статистика всього складу.
        // Не залежить від активних фільтрів.
        $summary = DB::query()
            ->fromSub(clone $materials, 'monitoring')
            ->selectRaw("
            COUNT(*) AS total,
            COUNT(*) FILTER (
                WHERE monitoring_mode = 'automatic'
            ) AS automatic,
            COUNT(*) FILTER (
                WHERE monitoring_mode = 'custom'
            ) AS custom,
            COUNT(*) FILTER (
                WHERE monitoring_mode = 'excluded'
            ) AS excluded
        ")
            ->first();

        // Вибірка з урахуванням активних фільтрів.
        $filtered = DB::query()
            ->fromSub($materials, 'monitoring');

        if ($search !== '') {
            $filtered->where(
                'material_name',
                'ilike',
                '%' . $search . '%'
            );
        }

        if ($materialId !== null) {
            $filtered->where(
                'material_id',
                (int) $materialId
            );
        }

        if ($categoryId !== null) {
            $filtered->where(
                'category_id',
                (int) $categoryId
            );
        }

        if ($isInstrument !== null) {
            $filtered->where(
                'is_instrument',
                (bool) $isInstrument
            );
        }

        if ($monitoringMode !== null) {
            $filtered->where(
                'monitoring_mode',
                $monitoringMode
            );
        }

        // Кількість записів після застосування фільтрів.
        $total = (int) (clone $filtered)->count();

        // Стабільна сортировка та пагінація.
        $data = $filtered
            ->orderBy('material_name')
            ->orderBy('material_id')
            ->forPage($page, $perPage)
            ->get();

        return [
            'data' => $data,

            'summary' => [
                'total' => (int) $summary->total,
                'automatic' => (int) $summary->automatic,
                'custom' => (int) $summary->custom,
                'excluded' => (int) $summary->excluded,
            ],

            'pagination' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => max(
                    1,
                    (int) ceil($total / $perPage)
                ),
            ],
        ];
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

            // Налаштування моніторингу доступні лише
            // для матеріалів з історією надходжень
            // на вибраний склад.
            $hasReceiptHistory = DB::table(
                "{$schema}.store_movements"
            )
                ->where('store_id', $storeId)
                ->where('material_id', $materialId)
                ->where('direction', 1)
                ->exists();

            if (!$hasReceiptHistory) {
                throw ValidationException::withMessages([
                    'material_id' => [
                        'Матеріал ще не надходив на вибраний склад.',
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

    public function bulk(
        User $user,
        array $data
    ): array {
        $this->authorizeEdit($user);

        $storeId = (int) $data['store_id'];

        $materialIds = array_map(
            'intval',
            $data['material_ids']
        );

        sort($materialIds, SORT_NUMERIC);

        $isMonitored = (bool) $data['is_monitored'];

        $schema = $this->storeAccess->authorizeStore(
            $user,
            $storeId
        );

        return DB::transaction(function () use (
            $schema,
            $storeId,
            $materialIds,
            $isMonitored
        ) {
            // Перевіряємо історію надходжень усіх
            // вибраних матеріалів на конкретний склад.
            $receivedIds = DB::table(
                "{$schema}.store_movements"
            )
                ->where('store_id', $storeId)
                ->where('direction', 1)
                ->whereIn('material_id', $materialIds)
                ->distinct()
                ->pluck('material_id')
                ->map(fn ($id) => (int) $id)
                ->all();

            $invalidIds = array_diff(
                $materialIds,
                $receivedIds
            );

            if ($invalidIds !== []) {
                throw ValidationException::withMessages([
                    'material_ids' => [
                        'Деякі матеріали ще не надходили '
                        . 'на вибраний склад.',
                    ],
                ]);
            }

            $now = now();

            $created = 0;

            // При виключенні автоматичних матеріалів
            // створюємо записи зі стандартними налаштуваннями.
            if (!$isMonitored) {
                $rows = array_map(
                    fn (int $materialId) => [
                        'store_id' => $storeId,
                        'material_id' => $materialId,
                        'min_qty' => null,
                        'min_fact_qty' => null,
                        'min_uses_left' => null,
                        'is_monitored' => false,
                        'analysis_days' => 30,
                        'lead_time_days' => 7,
                        'safety_days' => 3,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ],
                    $materialIds
                );

                $created = DB::table(
                    "{$schema}.store_material_settings"
                )->insertOrIgnore($rows);
            }

            // Оновлюємо лише записи, стан яких
            // відрізняється від запитаного.
            $updated = DB::table(
                "{$schema}.store_material_settings"
            )
                ->where('store_id', $storeId)
                ->whereIn('material_id', $materialIds)
                ->where('is_monitored', !$isMonitored)
                ->update([
                    'is_monitored' => $isMonitored,
                    'updated_at' => $now,
                ]);

            return [
                'requested' => count($materialIds),
                'created' => $created,
                'updated' => $updated,
                'unchanged' => count($materialIds)
                    - $created
                    - $updated,
            ];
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
