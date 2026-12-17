<?php

namespace App\Services\Inventory;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;
use RuntimeException;

class StoreMovementService
{
    /**
     * Списання матеріалу або ресурсу інструмента
     * за результатами BatchAllocationService.
     */
    public function consume(
        string $schema,
        array $allocation,
        string $documentType,
        int $documentId,
        int $itemId
    ): int {
        return $this->apply(
            schema: $schema,
            storeId: (int) $allocation['store_id'],
            materialId: (int) $allocation['material_id'],
            batchId: (int) $allocation['batch_id'],
            direction: -1,
            qty: (string) $allocation['qty'],
            factQty: (string) $allocation['fact_qty'],
            usesQty: (string) $allocation['uses_qty'],
            costAmount: (string) $allocation['cost_amount'],
            documentType: $documentType,
            documentId: $documentId,
            itemId: $itemId,
            expiryDate: $allocation['expiry_date']
        );
    }

    /**
     * Єдина точка виклику складської функції PostgreSQL.
     */
    private function apply(
        string $schema,
        int $storeId,
        int $materialId,
        int $batchId,
        int $direction,
        string $qty,
        string $factQty,
        string $usesQty,
        string $costAmount,
        string $documentType,
        int $documentId,
        int $itemId,
        ?string $expiryDate
    ): int {
        // Рухи дозволені тільки в межах транзакції.
        if (DB::transactionLevel() === 0) {
            throw new LogicException(
                'Складський рух потребує активної транзакції.'
            );
        }

        if (!preg_match('/^clinic_[1-9][0-9]*$/D', $schema)) {
            throw new InvalidArgumentException(
                'Некоректна схема клініки.'
            );
        }

        $context = DB::selectOne(
            'SELECT current_schema() AS schema_name'
        );

        if ($context->schema_name !== $schema) {
            throw new LogicException(
                'Схема руху не відповідає поточній схемі клініки.'
            );
        }

        if (!in_array($direction, [-1, 1], true)) {
            throw new InvalidArgumentException(
                'Некоректний напрямок складського руху.'
            );
        }

        foreach ([
                     $storeId,
                     $materialId,
                     $batchId,
                     $documentId,
                     $itemId,
                 ] as $id) {
            if ($id <= 0) {
                throw new InvalidArgumentException(
                    'Некоректний ідентифікатор складського руху.'
                );
            }
        }

        $this->validateDecimal($qty, 8, 4, 'qty');
        $this->validateDecimal($factQty, 8, 4, 'fact_qty');
        $this->validateDecimal($usesQty, 8, 4, 'uses_qty');
        $this->validateDecimal($costAmount, 14, 2, 'cost_amount');

        if (
            bccomp($qty, '0', 4) === 0
            && bccomp($factQty, '0', 4) === 0
            && bccomp($usesQty, '0', 4) === 0
        ) {
            throw new InvalidArgumentException(
                'Порожній складський рух.'
            );
        }

        // Явне приведення типів виключає виклик старої функції.
        $result = DB::selectOne(
            "
            SELECT core.apply_store_movement(
                CAST(? AS text),
                CAST(? AS bigint),
                CAST(? AS bigint),
                CAST(? AS bigint),
                CAST(? AS integer),
                CAST(? AS numeric),
                CAST(? AS numeric),
                CAST(? AS numeric),
                CAST(? AS numeric),
                CAST(? AS text),
                CAST(? AS bigint),
                CAST(? AS bigint),
                CAST(? AS date)
            ) AS movement_id
            ",
            [
                $schema,
                $storeId,
                $materialId,
                $batchId,
                $direction,
                $qty,
                $factQty,
                $usesQty,
                $costAmount,
                $documentType,
                $documentId,
                $itemId,
                $expiryDate,
            ]
        );

        $movementId = (int) ($result->movement_id ?? 0);

        if ($movementId <= 0) {
            throw new RuntimeException(
                'Не вдалося створити складський рух.'
            );
        }

        return $movementId;
    }

    /**
     * Перевірка десяткових значень без float.
     */
    private function validateDecimal(
        string $value,
        int $integerDigits,
        int $scale,
        string $field
    ): void {
        $pattern = '/^\d{1,' . $integerDigits . '}'
            . '(\.\d{1,' . $scale . '})?$/D';

        if (!preg_match($pattern, $value)) {
            throw new InvalidArgumentException(
                "Некоректне значення {$field}."
            );
        }
    }
}