<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class StoreAccessService
{
    /**
     * Получить проверенный контекст клиники и филиала.
     */
    private function context(User $user): array
    {
        $clinicId = filter_var(
            session('clinic_id'),
            FILTER_VALIDATE_INT
        );

        $filialId = filter_var(
            session('filial_id'),
            FILTER_VALIDATE_INT
        );

        abort_unless(
            $clinicId > 0 && $filialId > 0,
            403,
            'Clinic context is missing.'
        );

        $schema = "clinic_{$clinicId}";

        $clinic = DB::table('core.clinics')
            ->where('id', $clinicId)
            ->first(['id', 'user_id']);

        abort_unless(
            $clinic,
            403,
            'Clinic not found.'
        );

        $isMember = DB::table('core.clinic_user')
            ->where('clinic_id', $clinicId)
            ->where('user_id', $user->id)
            ->exists();

        abort_unless(
            $isMember,
            403,
            'User not assigned to this clinic.'
        );

        $assignment = DB::table(
            "{$schema}.clinic_filial_user"
        )
            ->where('clinic_id', $clinicId)
            ->where('filial_id', $filialId)
            ->where('user_id', $user->id)
            ->first(['role_id']);

        abort_unless(
            $assignment && $assignment->role_id,
            403,
            'User not assigned to this filial.'
        );

        $permissions = DB::table(
            "{$schema}.role_has_permissions as rp"
        )
            ->join(
                "{$schema}.permissions as p",
                'p.id',
                '=',
                'rp.permission_id'
            )
            ->where('rp.role_id', $assignment->role_id)
            ->where('p.guard_name', 'web')
            ->whereIn('p.name', [
                'report-view',
                'report-all',
                'store-view',
                'store-all',
            ])
            ->pluck('p.name');

        $canViewReports =
            $permissions->contains('report-view')
            || $permissions->contains('report-all');

        $canViewStores =
            $permissions->contains('store-view')
            || $permissions->contains('store-all');

        abort_unless(
            $canViewReports && $canViewStores,
            403,
            'Insufficient warehouse report permissions.'
        );

        return [
            'clinic_id' => $clinicId,
            'filial_id' => $filialId,
            'schema' => $schema,
            'is_owner' => (int) $clinic->user_id
                === (int) $user->id,
        ];
    }

    /**
     * Базовая выборка доступных складов.
     */
    private function storesQuery(array $context): Builder
    {
        $query = DB::table(
            "{$context['schema']}.stores"
        )
            ->where(
                'clinic_id',
                $context['clinic_id']
            );

        if (!$context['is_owner']) {
            $query->where(
                'filial_id',
                $context['filial_id']
            );
        }

        return $query;
    }

    /**
     * Список доступных складов для фильтров.
     */
    public function availableStores(User $user): Collection
    {
        $context = $this->context($user);

        return $this->storesQuery($context)
            ->select([
                'id',
                'name',
                'filial_id',
                'is_main',
            ])
            ->orderByDesc('is_main')
            ->orderBy('name')
            ->orderBy('id')
            ->get();
    }

    /**
     * Проверить доступ к конкретному складу.
     * Возвращает доверенное имя tenant-схемы.
     */
    public function authorizeStore(
        User $user,
        int $storeId
    ): string {
        $context = $this->context($user);

        $exists = $this->storesQuery($context)
            ->where('id', $storeId)
            ->exists();

        abort_unless(
            $exists,
            403,
            'Access to this warehouse is denied.'
        );

        return $context['schema'];
    }
}