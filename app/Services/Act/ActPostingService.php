<?php

namespace App\Services\Act;

use App\Services\Inventory\StoreMovementService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

class ActPostingService
{
    public function __construct(
        private readonly ActCalculationService $calculator,
        private readonly StoreMovementService $movement,
        private readonly ActFinancialService $financial,
    ) {
    }

    private function ensureStoreContext(
        int $clinicId,
        int $storeId,
        int $filialId,
    ): void {
        $store = DB::table('stores')
            ->where('id', $storeId)
            ->sharedLock()
            ->first();

        if (!$store) {
            throw ValidationException::withMessages([
                'store' => 'Склад не знайдено.',
            ]);
        }

        if ((int) $store->clinic_id !== $clinicId) {
            throw ValidationException::withMessages([
                'store' => 'Склад не належить поточній клініці.',
            ]);
        }

        if (
            $store->filial_id === null
            || (int) $store->filial_id !== $filialId
        ) {
            throw ValidationException::withMessages([
                'store' => 'Склад не належить філіалу акта.',
            ]);
        }
    }

    public function post(
        int $clinicId,
        int $actId,
        int $storeId,
        array $rows,
    ): array {
        return DB::transaction(function () use (
            $clinicId,
            $actId,
            $storeId,
            $rows,
        ): array {
            $schema = $this->ensureClinicContext($clinicId);

            $act = $this->lockDraftAct($actId);

            $this->ensureNotProcessed($actId);

            $this->ensureStoreContext(
                $clinicId,
                $storeId,
                (int) $act->filial_id,
            );

            if (empty($rows)) {
                throw ValidationException::withMessages([
                    'rows' => 'Акт не містить послуг.',
                ]);
            }

            // Загальна транзакційна блокировка складу.
            DB::selectOne(
                'SELECT core.lock_store(CAST(? AS text), CAST(? AS bigint))',
                [$schema, $storeId],
            );

            $actDate = \Carbon\Carbon::parse(
                $act->act_date
            )->toDateString();

            $calculation = $this->calculator->calculate(
                $storeId,
                $actDate,
                $rows,
                true,
            );

            if (!$calculation['can_post']) {
                throw ValidationException::withMessages([
                    'materials' => 'Недостатньо матеріалів для проведення акта.',
                ]);
            }

            $calculation['rows'] = $this->saveActItems(
                $actId,
                $calculation['rows'],
            );

            $calculation['rows'] = $this->applyStockMovements(
                $schema,
                $actId,
                $calculation['rows'],
            );

            $calculation['rows'] = $this->saveFinancials(
                $act,
                $calculation['rows'],
                $storeId,
            );

            $this->finalizeAct(
                $actId,
                $calculation['totals']['total'],
            );

            return [
                'act_id' => $actId,
                'status' => 'posted',
                'posted' => true,
                'calculation' => $calculation,
            ];
        });
    }

    private function finalizeAct(
        int $actId,
        string $totalAmount,
    ): void {
        if (bccomp($totalAmount, '0.00', 2) < 0) {
            throw new LogicException(
                'Сума акта не може бути від’ємною.'
            );
        }

        $updated = DB::table('acts')
            ->where('id', $actId)
            ->where('status', 'draft')
            ->update([
                'total_amount' => $totalAmount,
                'status' => 'posted',
                'updated_at' => now(),
            ]);

        if ($updated !== 1) {
            throw new LogicException(
                'Не вдалося завершити проведення акта.'
            );
        }
    }

    private function saveFinancials(
        object $act,
        array $rows,
        int $storeId,
    ): array {
        $context = [
            'act_id' => (int) $act->id,
            'store_id' => $storeId,
            'filial_id' => (int) $act->filial_id,
            'patient_id' => (int) $act->patient_id,

            'doctor_id' => $act->doctor_id !== null
                ? (int) $act->doctor_id
                : null,

            'currency_id' => $act->currency_id !== null
                ? (int) $act->currency_id
                : null,

            'performed_at' => $act->act_date,
        ];

        foreach ($rows as $index => $row) {
            $financialId = $this->financial->saveService(
                $context,
                $row['act_item_id'],
                $row,
            );

            $rows[$index]['financial_id'] = $financialId;
        }

        return $rows;
    }


    private function applyStockMovements(
        string $schema,
        int $actId,
        array $rows,
    ): array {
        foreach ($rows as $rowIndex => $row) {
            foreach ($row['components'] as $componentIndex => $component) {
                foreach (['batches', 'write_offs'] as $group) {
                    foreach (($component[$group] ?? []) as $batchIndex => $batch) {

                        $movementId = $this->movement->consume(
                            $schema,
                            $batch,
                            'act',
                            $actId,
                            $row['act_item_id'],
                        );

                        $rows[$rowIndex]['components'][$componentIndex]
                        [$group][$batchIndex]['movement_id'] = $movementId;
                    }
                }
            }
        }

        return $rows;
    }


    private function saveActItems(
        int $actId,
        array $rows,
    ): array {
        DB::table('act_items')
            ->where('act_id', $actId)
            ->delete();

        $savedRows = [];
        $now = now();

        foreach ($rows as $row) {
            $quantity = (string) $row['quantity'];
            $total = (string) $row['total'];

            $price = bcdiv($total, $quantity, 8);

            $components = [];

            foreach ($row['components'] as $component) {
                $components[] = [
                    'material_id' => (int) $component['material_id'],
                    'quantity' => (string) $component['quantity'],
                    'mark_up' => (string) $component['mark_up'],
                ];

                if (!empty($component['broken_batch_ids'])) {
                    $components[array_key_last($components)]['broken_batch_ids'] =
                        $component['broken_batch_ids'];
                }
            }

            $itemId = DB::table('act_items')->insertGetId([
                'act_id' => $actId,
                'service_id' => $row['pricing_id'],
                'qty' => $quantity,
                'price' => $price,
                'total' => $total,
                'components' => json_encode(
                    $components,
                    JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
                ),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $row['act_item_id'] = (int) $itemId;

            $savedRows[] = $row;
        }

        return $savedRows;
    }

    private function ensureClinicContext(int $clinicId): string
    {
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
                'Контекст клініки не відповідає акту.'
            );
        }

        return $expectedSchema;
    }

    private function lockDraftAct(int $actId): object
    {
        $act = DB::table('acts')
            ->where('id', $actId)
            ->lockForUpdate()
            ->first();

        if (!$act) {
            throw ValidationException::withMessages([
                'act' => 'Акт не знайдено.',
            ]);
        }

        if ($act->status !== 'draft') {
            throw ValidationException::withMessages([
                'act' => 'Провести можна лише чернетку акта.',
            ]);
        }

        return $act;
    }

    private function ensureNotProcessed(int $actId): void
    {
        $hasMovements = DB::table('store_movements')
            ->where('document_type', 'act')
            ->where('document_id', $actId)
            ->exists();

        if ($hasMovements) {
            throw new LogicException(
                'Акт вже містить складські рухи.'
            );
        }

        $hasFinancials = DB::table('act_service_financials')
            ->where('act_id', $actId)
            ->exists();

        if ($hasFinancials) {
            throw new LogicException(
                'Акт вже містить фінансові записи.'
            );
        }
    }
}