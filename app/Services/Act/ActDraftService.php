<?php


namespace App\Services\Act;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ActDraftService
{
    public function __construct(
        private readonly ActCalculationService $calculator,
    ) {}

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

    public function test_update_act_draft(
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

            if (empty($rows)) {
                throw ValidationException::withMessages([
                    'rows' => 'Акт не містить послуг.',
                ]);
            }

            $actDate = \Carbon\Carbon::parse(
                $act->act_date
            )->toDateString();


            return [
                'act_id' => $actId,
                'status' => 'posted',
                'draft' => true,
            ];
        });
    }

    public function save(
        int $clinicId,
        int $filialId,
        int $storeId,
        ?int $actId,
        array $payload,
    ): int {
        return DB::transaction(function () use (
            $clinicId,
            $filialId,
            $storeId,
            $actId,
            $payload
        ): int {

            // Здесь наши проверки схемы и склада
            $schema = DB::selectOne(
                'SELECT current_schema() AS schema'
            )->schema;

            if ($clinicId <= 0 || $schema !== "clinic_{$clinicId}") {
                throw new \LogicException(
                    'Контекст клініки не відповідає акту.'
                );
            }

            $store = DB::table('stores')
                ->where('id', $storeId)
                ->where('clinic_id', $clinicId)
                ->where('filial_id', $filialId)
                ->sharedLock()
                ->first();

            if (!$store) {
                throw ValidationException::withMessages([
                    'store' => 'Склад не належить поточному філіалу.',
                ]);
            }



            if ($actId !== null) {
                $act = DB::table('acts')
                    ->where('id', $actId)
                    ->where('filial_id', $filialId)
                    ->lockForUpdate()
                    ->first();

                if (!$act) {
                    throw ValidationException::withMessages([
                        'act' => 'Акт не знайдено.',
                    ]);
                }

                if ($act->status !== 'draft') {
                    throw ValidationException::withMessages([
                        'act' => 'Акт проведено, оновлення заборонено.',
                    ]);
                }

                if (!$act) {
                    throw ValidationException::withMessages([
                        'act' => 'Акт не знайдено.',
                    ]);
                }

                if ($act->status !== 'draft') {
                    throw ValidationException::withMessages([
                        'act' => 'Редагувати можна лише чернетку.',
                    ]);
                }

                $hasMovements = DB::table('store_movements')
                    ->where('document_type', 'act')
                    ->where('document_id', $actId)
                    ->exists();

                $hasFinancials = DB::table('act_service_financials')
                    ->where('act_id', $actId)
                    ->exists();

                if ($hasMovements || $hasFinancials) {
                    throw ValidationException::withMessages([
                        'act' => 'Акт вже містить проведені операції.',
                    ]);
                }
            }


            $calculation = $this->calculator->calculate(
                $storeId,
                \Carbon\Carbon::parse($payload['act_date'])->toDateString(),
                $payload['rows']
            );

            $actData = [
                'act_number'   => $payload['act_number'],
                'act_date'     => $payload['act_date'],
                'patient_id'   => $payload['patient_id'],
                'doctor_id'    => $payload['doctor_id'] ?? null,
                'visit_id'     => $payload['visit_id'] ?? null,
                'total_amount' => $calculation['totals']['total'],
                'updated_at'   => now(),
            ];

            if ($actId === null) {

                // Создание нового черновика
                $actId = DB::table('acts')->insertGetId([
                    ...$actData,
                    'filial_id'  => $filialId,
                    'status'     => 'draft',
                    'created_at' => now(),
                ]);

            } else {

                // Редактирование существующего черновика
                $updated = DB::table('acts')
                    ->where('id', $actId)
                    ->where('filial_id', $filialId)
                    ->where('status', 'draft')
                    ->update($actData);

                if ($updated !== 1) {
                    throw new \LogicException(
                        'Не вдалося оновити чернетку акта.'
                    );
                }

                DB::table('act_items')
                    ->where('act_id', $actId)
                    ->delete();
            }

            foreach ($calculation['rows'] as $row) {

                $quantity = (string) $row['quantity'];
                $total = (string) $row['total'];

                $price = bcdiv($total, $quantity, 8);

                $components = array_map(
                    static fn (array $component): array => [
                        'material_id' => $component['material_id'],
                        'quantity'    => (string) $component['quantity'],
                        'mark_up'     => (string) $component['mark_up'],
                    ],
                    $row['components']
                );

                DB::table('act_items')->insert([
                    'act_id'     => $actId,
                    'service_id' => $row['pricing_id'],
                    'qty'        => $quantity,
                    'price'      => $price,
                    'total'      => $total,
                    'components' => json_encode(
                        $components,
                        JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
                    ),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return (int) $actId;

        });


    }
}