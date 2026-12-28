<?php

declare(strict_types=1);

namespace App\Services\StockTransfer;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class StockTransferStoreAccess
{
    public static function isMain(object $store): bool
    {
        return $store->filial_id === null
            && in_array($store->is_main, [true, 1, '1', 't', 'true'], true);
    }

    public static function isSource(?object $store, int $filialId): bool
    {
        return $store !== null
            && $filialId > 0
            && (self::isMain($store) || (int) $store->filial_id === $filialId);
    }

    public static function isDestination(
        ?object $source,
        ?object $destination,
        int $filialId
    ): bool {
        if (!self::isSource($source, $filialId) || $destination === null) {
            return false;
        }

        if (self::isMain($source)) {
            // Головний склад видає матеріали лише в поточну філію.
            return (int) $destination->filial_id === $filialId;
        }

        return self::isMain($destination)
            || (int) $destination->filial_id > 0;
    }

    public static function isOwner(User $user, int $clinicId): bool
    {
        return DB::table('core.clinics')
            ->where('id', $clinicId)
            ->where('user_id', $user->id)
            ->exists();
    }

    public static function permissionFilial(object $store, int $filialId): int
    {
        return self::isMain($store) ? $filialId : (int) $store->filial_id;
    }

    public static function canUse(
        User $user,
        int $clinicId,
        int $filialId,
        object $store,
        string $permission
    ): bool {
        if (self::isMain($store) && !self::isOwner($user, $clinicId)) {
            return false;
        }

        return $user->canClinicFilial(
            $permission,
            $clinicId,
            self::permissionFilial($store, $filialId)
        );
    }
}
