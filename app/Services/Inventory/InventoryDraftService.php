<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\Inventory;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

class InventoryDraftService
{
    private function ensureClinicContext(
        int $clinicId
    ): string {
        if ($clinicId <= 0) {
            throw new LogicException(
                'Некоректний ідентифікатор клініки.'
            );
        }

        $expectedSchema = 'clinic_' . $clinicId;

        $currentSchema = DB::selectOne(
            'SELECT current_schema() AS schema'
        )->schema;

        if ($currentSchema !== $expectedSchema) {
            throw new LogicException(
                'Контекст клініки не відповідає інвентаризації.'
            );
        }

        return $expectedSchema;
    }

    private function ensureStoreContext(
        int $clinicId,
        int $filialId,
        int $storeId
    ): void {
        $store = DB::table('stores')
            ->where('id', $storeId)
            ->where('clinic_id', $clinicId)
            ->where('filial_id', $filialId)
            ->sharedLock()
            ->first();

        if (!$store) {
            throw ValidationException::withMessages([
                'store_id' =>
                    'Склад не належить поточному філіалу.',
            ]);
        }
    }

    private function lockStore(
        string $schema,
        int $storeId
    ): void {
        DB::selectOne(
            'SELECT core.lock_store(
                CAST(? AS text),
                CAST(? AS bigint)
            )',
            [$schema, $storeId]
        );
    }

    private function nextInventoryId(
        string $schema
    ): int {
        $result = DB::selectOne(
            "SELECT nextval(
                pg_get_serial_sequence(?, 'id')::regclass
            ) AS id",
            ["{$schema}.inventories"]
        );

        if (!$result || (int) $result->id <= 0) {
            throw new LogicException(
                'Не вдалося отримати номер інвентаризації.'
            );
        }

        return (int) $result->id;
    }

    private function generateDocumentNumber(
        int $inventoryId,
        string $date
    ): string {
        return \Carbon\Carbon::parse($date)
                ->format('dmy')
            . '-'
            . str_pad(
                (string) $inventoryId,
                7,
                '0',
                STR_PAD_LEFT
            );
    }

    public function create(
        int $clinicId,
        int $filialId,
        int $storeId,
        int $userId,
        string $inventoryType,
        ?string $comment = null
    ): int {
        return DB::transaction(function () use (
            $clinicId,
            $filialId,
            $storeId,
            $userId,
            $inventoryType,
            $comment
        ): int {
            $schema = $this->ensureClinicContext(
                $clinicId
            );

            if (!in_array(
                $inventoryType,
                [
                    Inventory::TYPE_FULL,
                    Inventory::TYPE_PARTIAL,
                ],
                true
            )) {
                throw ValidationException::withMessages([
                    'inventory_type' =>
                        'Некоректний тип інвентаризації.',
                ]);
            }

            $this->ensureStoreContext(
                $clinicId,
                $filialId,
                $storeId
            );

            $this->lockStore(
                $schema,
                $storeId
            );

            $inventoryId = $this->nextInventoryId(
                $schema
            );

            // Фактичний час після отримання
            // блокування складу.

            $timestamp = DB::selectOne(
                'SELECT clock_timestamp()::timestamp AS value'
            )->value;

            DB::table('inventories')->insert([
                'id' => $inventoryId,
                'filial_id' => $filialId,
                'store_id' => $storeId,

                'document_number' =>
                    $this->generateDocumentNumber(
                        $inventoryId,
                        $timestamp
                    ),

                'document_date' => $timestamp,
                'inventory_type' => $inventoryType,
                'status' => Inventory::STATUS_DRAFT,

                'snapshot_at' =>
                    $inventoryType === Inventory::TYPE_FULL
                        ? $timestamp
                        : null,

                'comment' => $comment,
                'created_by' => $userId,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);

            if ($inventoryType === Inventory::TYPE_FULL) {
                $this->createFullSnapshot(
                    $inventoryId,
                    $storeId,
                    $timestamp
                );
            }

            return $inventoryId;
        });
    }

    private function createFullSnapshot(
        int $inventoryId,
        int $storeId,
        string $timestamp
    ): void {
        DB::table('store_batches')
            ->where('store_id', $storeId)
            ->where('fact_qty_left', '>', 0)
            ->chunkById(
                500,
                function ($batches) use (
                    $inventoryId,
                    $timestamp
                ): void {
                    $rows = [];

                    foreach ($batches as $batch) {
                        $rows[] = [
                            'inventory_id' => $inventoryId,
                            'material_id' => $batch->material_id,
                            'batch_id' => $batch->id,
                            'producer_id' => $batch->producer_id,
                            'expiry_date' => $batch->expiry_date,

                            'accounting_qty' =>
                                $batch->qty_left,

                            'accounting_fact_qty' =>
                                $batch->fact_qty_left,

                            'accounting_uses_left' =>
                                $batch->uses_left,

                            'accounting_cost_left' =>
                                $batch->cost_left,

                            'actual_qty' => null,
                            'actual_fact_qty' => null,

                            'price_per_unit' =>
                                $batch->price_per_unit,

                            'cost_amount' => '0.00',

                            'instrument_state' => null,

                            'uses_total' =>
                                $batch->uses_total,

                            'uses_left' =>
                                $batch->uses_left,

                            'created_at' => $timestamp,
                            'updated_at' => $timestamp,
                        ];
                    }

                    DB::table('inventory_items')
                        ->insert($rows);
                },
                'id'
            );
    }
}