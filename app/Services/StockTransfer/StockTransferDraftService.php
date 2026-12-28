<?php

declare(strict_types=1);

namespace App\Services\StockTransfer;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use LogicException;

class StockTransferDraftService
{
    use StockTransferContext;

    public function __construct(
        private readonly StockTransferPlanner $planner
    ) {
    }

    private function nextTransferId(string $schema): int
    {
        $result = DB::selectOne(
            "SELECT nextval(
                pg_get_serial_sequence(?, 'id')::regclass
            ) AS id",
            ["{$schema}.stock_transfers"]
        );

        if (!$result || (int) $result->id <= 0) {
            throw new LogicException(
                'Не вдалося отримати номер переміщення.'
            );
        }

        return (int) $result->id;
    }

    private function generateDocumentNumber(
        int $transferId,
        string $date
    ): string {
        return \Carbon\Carbon::parse($date)
                ->format('dmy')
            . '-'
            . str_pad(
                (string) $transferId,
                7,
                '0',
                STR_PAD_LEFT
            );
    }

    private function timestamp(): string
    {
        return DB::selectOne(
            'SELECT clock_timestamp()::timestamp AS value'
        )->value;
    }

    public function create(
        int $clinicId,
        int $filialId,
        int $storeFromId,
        int $storeToId,
        User $user,
        ?string $comment = null,
        array $items = []
    ): int {
        return DB::transaction(function () use (
            $clinicId,
            $filialId,
            $storeFromId,
            $storeToId,
            $user,
            $comment,
            $items
        ): int {
            $schema = $this->ensureClinicContext(
                $clinicId
            );

            $this->ensureStoresContext(
                $clinicId,
                $filialId,
                $storeFromId,
                $storeToId,
                $user,
                'stock-transfer-create'
            );

            $validated = $this->validateDraftData([
                'store_from_id' => $storeFromId,
                'store_to_id' => $storeToId,
                'comment' => $comment,
                'items' => $items,
            ]);
            $this->validateItems($storeFromId, $validated['items']);

            $transferId = $this->nextTransferId(
                $schema
            );

            $timestamp = $this->timestamp();

            DB::table('stock_transfers')->insert([
                'id' => $transferId,
                'filial_id' => $filialId,
                'store_from_id' => $storeFromId,
                'store_to_id' => $storeToId,

                'transfer_number' =>
                    $this->generateDocumentNumber(
                        $transferId,
                        $timestamp
                    ),

                'transfer_date' => $timestamp,
                'status' => 'draft',
                'comment' => $comment,
                'created_by' => (int) $user->id,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);

            $this->insertItems($transferId, $validated['items'], $timestamp);

            return $transferId;
        });
    }

    public function update(
        int $clinicId,
        int $filialId,
        int $transferId,
        User $user,
        array $data
    ): void {
        DB::transaction(function () use (
            $clinicId,
            $filialId,
            $transferId,
            $user,
            $data
        ): void {
            $this->ensureClinicContext($clinicId);

            $transfer = $this->lockDraftTransfer(
                $transferId,
                $filialId
            );

            // Перевіряємо доступ до поточних складів.
            $this->ensureStoresContext(
                $clinicId,
                $filialId,
                (int) $transfer->store_from_id,
                (int) $transfer->store_to_id,
                $user,
                'stock-transfer-edit'
            );

            $validated = $this->validateDraftData($data);

            $storeFromId = (int) $validated['store_from_id'];
            $storeToId = (int) $validated['store_to_id'];

            // Перевіряємо доступ до нових складів.
            $this->ensureStoresContext(
                $clinicId,
                $filialId,
                $storeFromId,
                $storeToId,
                $user,
                'stock-transfer-edit'
            );

            $this->validateItems(
                $storeFromId,
                $validated['items']
            );

            $this->ensureNoStockEffects($transferId);

            $timestamp = $this->timestamp();

            DB::table('stock_transfers')
                ->where('id', $transferId)
                ->update([
                    'store_from_id' => $storeFromId,
                    'store_to_id' => $storeToId,
                    'comment' => $validated['comment'] ?? null,
                    'updated_at' => $timestamp,
                ]);

            // Ручний вибір видаляється через CASCADE.
            DB::table('stock_transfer_items')
                ->where('transfer_id', $transferId)
                ->delete();

            $this->insertItems($transferId, $validated['items'], $timestamp);
        });
    }

    /**
     * Перевірка обраних складів для пошуку без збереження документа.
     * Викликається контролером у транзакції після перевірки поточного
     * документа (якщо редагується вже створена чернетка).
     */
    public function authorizeSelection(
        int $clinicId,
        int $filialId,
        int $storeFromId,
        int $storeToId,
        User $user,
        bool $creating
    ): void {
        $this->ensureStoresContext(
            $clinicId,
            $filialId,
            $storeFromId,
            $storeToId,
            $user,
            $creating ? 'stock-transfer-create' : 'stock-transfer-edit'
        );
    }

    private function validateDraftData(array $data): array
    {
        return Validator::make($data, [
            'store_from_id' => [
                'required', 'integer', 'min:1',
            ],
            'store_to_id' => [
                'required', 'integer', 'min:1',
            ],
            'comment' => [
                'nullable', 'string',
            ],
            'items' => [
                'present', 'array',
            ],

            // NEW: перевірка структури рядка матеріалу.
            'items.*' => [
                'required', 'array',
            ],

            'items.*.material_id' => [
                'required', 'integer', 'min:1',
            ],
            'items.*.fact_qty' => [
                'required',
                'regex:/^\d{1,8}(?:\.\d{1,4})?$/D',
            ],
            'items.*.batches' => [
                'sometimes', 'array',
            ],

            // NEW: перевірка структури рядка партії.
            'items.*.batches.*' => [
                'required', 'array',
            ],

            'items.*.batches.*.batch_id' => [
                'required', 'integer', 'min:1',
            ],
            'items.*.batches.*.fact_qty' => [
                'required',
                'regex:/^\d{1,8}(?:\.\d{1,4})?$/D',
            ],
        ])->validate();
    }

    private function insertItems(int $transferId, array $items, string $timestamp): void
    {
        foreach ($items as $item) {
            $itemId = DB::table('stock_transfer_items')
                ->insertGetId([
                    'transfer_id' => $transferId,
                    'material_id' => (int) $item['material_id'],

                    // Розраховуються при проведенні.
                    'qty' => '0.0000',
                    'cost_amount' => '0.00',

                    'fact_qty' => bcadd(
                        (string) $item['fact_qty'],
                        '0',
                        4
                    ),

                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ]);

            foreach ($item['batches'] ?? [] as $batch) {
                DB::table('stock_transfer_item_batches')
                    ->insert([
                        'transfer_item_id' => $itemId,
                        'batch_id' => (int) $batch['batch_id'],

                        'fact_qty' => bcadd(
                            (string) $batch['fact_qty'],
                            '0',
                            4
                        ),

                        'created_at' => $timestamp,
                        'updated_at' => $timestamp,
                    ]);
            }
        }
    }

    private function validateItems(
        int $storeId,
        array $items
    ): void {
        if ($items === []) {
            return;
        }

        $materialIds = array_values(array_unique(
            array_map(
                static fn (array $item): int =>
                (int) $item['material_id'],
                $items
            )
        ));

        $materials = DB::table('materials')
            ->whereIn('id', $materialIds)
            ->get()
            ->keyBy('id');

        $batchIds = [];

        foreach ($items as $item) {
            foreach ($item['batches'] ?? [] as $batch) {
                $batchIds[] = (int) $batch['batch_id'];
            }
        }

        $batches = DB::table('store_batches')
            ->where('store_id', $storeId)
            ->whereIn('id', array_unique($batchIds))
            ->get()
            ->keyBy('id');

        foreach ($items as $item) {
            $materialId = (int) $item['material_id'];
            $material = $materials->get($materialId);

            if (!$material) {
                $this->fail(
                    'Матеріал не знайдено.'
                );
            }

            $quantity = (string) $item['fact_qty'];

            if (bccomp($quantity, '0', 4) <= 0) {
                $this->fail(
                    'Кількість повинна бути більшою за нуль.'
                );
            }

            if (
                $material->is_instrument
                && bccomp(
                    $quantity,
                    bcadd($quantity, '0', 0),
                    4
                ) !== 0
            ) {
                $this->fail(
                    'Інструмент можна переміщувати лише цілою одиницею.'
                );
            }

            $selected = $item['batches'] ?? [];

            if ($selected === []) {
                continue;
            }

            $total = '0.0000';
            $usedBatchIds = [];

            foreach ($selected as $selection) {
                $batchId = (int) $selection['batch_id'];
                $batch = $batches->get($batchId);

                if (
                    !$batch
                    || (int) $batch->material_id !== $materialId
                ) {
                    $this->fail(
                        'Вибрана партія не належить матеріалу або складу відправлення.'
                    );
                }

                if (isset($usedBatchIds[$batchId])) {
                    $this->fail(
                        'Партію вибрано повторно.'
                    );
                }

                $usedBatchIds[$batchId] = true;

                $batchQuantity =
                    (string) $selection['fact_qty'];

                if (bccomp($batchQuantity, '0', 4) <= 0) {
                    $this->fail(
                        'Кількість партії повинна бути більшою за нуль.'
                    );
                }

                if (
                    $batch->uses_total !== null
                    && bccomp($batchQuantity, '1', 4) !== 0
                ) {
                    $this->fail(
                        'Інструмент можна переміщувати лише цілою одиницею.'
                    );
                }

                $total = bcadd(
                    $total,
                    $batchQuantity,
                    4
                );
            }

            if (bccomp($total, $quantity, 4) !== 0) {
                $this->fail(
                    'Кількість вибраних партій не відповідає кількості матеріалу.'
                );
            }
        }
    }

    public function preview(
        int $clinicId,
        int $filialId,
        int $transferId,
        User $user
    ): array {
        return DB::transaction(function () use (
            $clinicId,
            $filialId,
            $transferId,
            $user
        ): array {
            $schema = $this->ensureClinicContext(
                $clinicId
            );

            $transfer = $this->lockDraftTransfer(
                $transferId,
                $filialId
            );

            $storeFromId = (int) $transfer->store_from_id;
            $storeToId = (int) $transfer->store_to_id;

            $this->ensureStoresContext(
                $clinicId,
                $filialId,
                $storeFromId,
                $storeToId,
                $user,
                'stock-transfer-edit'
            );

            $this->lockStores(
                $schema,
                $storeFromId,
                $storeToId
            );

            $items = $this->loadItems($transferId);

            try {
                $plan = $this->planner->plan(
                    $storeFromId,
                    $items
                );

                return [
                    'can_post' => true,
                    'items' => $plan,
                    'errors' => [],
                ];
            } catch (ValidationException $exception) {
                return [
                    'can_post' => false,
                    'items' => [],
                    'errors' => $exception->errors(),
                ];
            }
        });
    }

    private function loadItems(int $transferId): array
    {
        $items = DB::table('stock_transfer_items')
            ->where('transfer_id', $transferId)
            ->orderBy('id')
            ->get();

        $selections = DB::table('stock_transfer_item_batches')
            ->whereIn('transfer_item_id', $items->pluck('id'))
            ->orderBy('id')
            ->get()
            ->groupBy('transfer_item_id');

        return $items->map(
            static function ($item) use ($selections): array {
                return [
                    'material_id' => (int) $item->material_id,
                    'fact_qty' => (string) $item->fact_qty,

                    'batches' => $selections
                        ->get($item->id, collect())
                        ->map(static fn ($batch): array => [
                            'batch_id' => (int) $batch->batch_id,
                            'fact_qty' => (string) $batch->fact_qty,
                        ])
                        ->values()
                        ->all(),
                ];
            }
        )->all();
    }

    public function delete(
        int $clinicId,
        int $filialId,
        int $transferId,
        User $user
    ): void {
        DB::transaction(function () use (
            $clinicId,
            $filialId,
            $transferId,
            $user
        ): void {
            $this->ensureClinicContext($clinicId);

            $transfer = $this->lockDraftTransfer(
                $transferId,
                $filialId
            );

            $this->ensureStoresContext(
                $clinicId,
                $filialId,
                (int) $transfer->store_from_id,
                (int) $transfer->store_to_id,
                $user,
                'stock-transfer-delete'
            );

            $this->ensureNoStockEffects($transferId);

            DB::table('stock_transfer_items')
                ->where('transfer_id', $transferId)
                ->delete();

            DB::table('stock_transfers')
                ->where('id', $transferId)
                ->delete();
        });
    }

    private function ensureNoStockEffects(
        int $transferId
    ): void {
        $hasMovements = DB::table('store_movements')
            ->where('document_type', 'stock_transfer')
            ->where('document_id', $transferId)
            ->exists();

        $hasBatches = DB::table('store_batches')
            ->where('source_type', 'stock_transfer')
            ->where('source_id', $transferId)
            ->exists();

        if ($hasMovements || $hasBatches) {
            throw ValidationException::withMessages([
                'transfer' =>
                    'Чернетка містить складські операції. Зміни заборонено.',
            ]);
        }
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages([
            'items' => $message,
        ]);
    }
}
