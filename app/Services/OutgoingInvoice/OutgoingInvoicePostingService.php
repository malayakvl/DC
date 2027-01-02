<?php

declare(strict_types=1);

namespace App\Services\OutgoingInvoice;

use App\Models\User;
use App\Services\Inventory\StoreMovementService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

final class OutgoingInvoicePostingService
{
    use OutgoingInvoiceContext;

    private const POST = 'invoice-outgoing-post';

    public function __construct(
        private readonly OutgoingInvoiceCalculationService $calculation,
        private readonly StoreMovementService $movements
    ) {
    }

    public function post(
        int $clinicId,
        int $filialId,
        int $invoiceId,
        User $user
    ): void {
        DB::transaction(function () use (
            $clinicId,
            $filialId,
            $invoiceId,
            $user
        ): void {
            $schema = $this->ensureClinicContext($clinicId);

            abort_unless(
                $user->canClinicFilial(self::POST, $clinicId, $filialId),
                403,
                'Недостатньо прав для проведення видаткової накладної.'
            );

            // Блокуємо чернетку. Повторне проведення неможливе.
            $invoice = $this->lockDraftInvoice($invoiceId, $filialId);
            $storeId = (int) $invoice->store_id;

            $this->ensureStoreContext(
                $clinicId,
                $filialId,
                $storeId,
                $user,
                self::POST
            );

            // Спільне блокування складу для всіх складських операцій.
            $this->lockStore($schema, $storeId);
            $this->ensureNoStockEffects($invoiceId);

            $items = $this->loadItems($invoiceId);

            if ($items === []) {
                $this->fail('items', 'Накладна не містить товарів.');
            }

            $currency = DB::table('currencies')
                ->where('id', $invoice->currency_id)
                ->where('name', 'UAH')
                ->sharedLock()
                ->first();

            if (!$currency) {
                $this->fail('currency_id', 'Продаж дозволено лише у гривні.');
            }

            if (bccomp((string) $invoice->cost_amount, '0', 2) !== 0) {
                throw new LogicException(
                    'Чернетка містить зафіксовану собівартість.'
                );
            }

            // Облікові характеристики товарів не повинні змінюватися
            // під час розрахунку та проведення.
            DB::table('materials')
                ->whereIn('id', array_unique(array_column($items, 'material_id')))
                ->orderBy('id')
                ->sharedLock()
                ->get(['id']);

            // Використовуємо збережену ставку ПДВ, ціни та знижки.
            // Дата відбору партій така сама, як у preview чернетки.
            // Партії блокуються до завершення транзакції.
            $plan = $this->calculation->calculateStock(
                $storeId,
                $items,
                (string) $invoice->tax_rate,
                substr((string) $invoice->invoice_date, 0, 10),
                true
            );

            if (!$plan['can_post']) {
                $this->fail(
                    'items',
                    'Недостатньо доступного залишку товарів для проведення.'
                );
            }

            $this->ensurePlanMatchesInvoice($invoice, $items, $plan, $storeId);

            $cost = '0.00';
            $movementCount = 0;
            $timestamp = $this->timestamp();

            foreach ($plan['items'] as $index => $plannedItem) {
                $itemId = $items[$index]['invoice_item_id'];

                $totals = [
                    'qty' => '0.0000',
                    'fact_qty' => '0.0000',
                    'cost_amount' => '0.00',
                ];

                foreach ($plannedItem['batches'] as $batch) {
                    // SQL-функція перевіряє саме цей розподіл.
                    // Тому запис обов'язково створюємо ДО складського руху.
                    $inserted = DB::table('outgoing_invoice_item_batches')
                        ->insert([
                            'invoice_item_id' => $itemId,
                            'batch_id' => (int) $batch['batch_id'],
                            'qty' => (string) $batch['qty'],
                            'fact_qty' => (string) $batch['fact_qty'],
                            'cost_amount' => (string) $batch['cost_amount'],
                            'created_at' => $timestamp,
                        ]);

                    if (!$inserted) {
                        throw new LogicException(
                            'Не вдалося зберегти розподіл партії.'
                        );
                    }

                    $movementId = $this->movements->consume(
                        $schema,
                        $batch,
                        'outgoing_invoice',
                        $invoiceId,
                        $itemId
                    );

                    $movement = $this->verifyMovement(
                        $movementId,
                        $invoiceId,
                        $itemId,
                        $batch
                    );

                    foreach (['qty' => 4, 'fact_qty' => 4, 'cost_amount' => 2] as $field => $scale) {
                        $totals[$field] = bcadd(
                            $totals[$field],
                            (string) $movement->{$field},
                            $scale
                        );
                    }

                    $movementCount++;
                }

                // Зберігаємо фактичні результати складського ядра.
                foreach (['qty' => 4, 'fact_qty' => 4, 'cost_amount' => 2] as $field => $scale) {
                    if (bccomp($totals[$field], (string) $plannedItem[$field], $scale) !== 0) {
                        throw new LogicException(
                            "Результат списання не відповідає плану: {$field}."
                        );
                    }
                }

                $updated = DB::table('outgoing_invoice_items')
                    ->where('id', $itemId)
                    ->where('invoice_id', $invoiceId)
                    ->update([
                        'qty' => $totals['qty'],
                        'cost_amount' => $totals['cost_amount'],
                        'updated_at' => $timestamp,
                    ]);

                if ($updated !== 1) {
                    throw new LogicException(
                        'Не вдалося зафіксувати позицію видаткової накладної.'
                    );
                }

                $cost = bcadd($cost, $totals['cost_amount'], 2);
            }

            $actualCount = DB::table('store_movements')
                ->where('document_type', 'outgoing_invoice')
                ->where('document_id', $invoiceId)
                ->count();

            if (
                $actualCount !== $movementCount
                || bccomp($cost, (string) $plan['cost_amount'], 2) !== 0
            ) {
                throw new LogicException(
                    'Складські рухи не відповідають видатковій накладній.'
                );
            }

            // Статус змінюємо лише після успішного списання всіх партій.
            $postedAt = $this->timestamp();

            $updated = DB::table('outgoing_invoices')
                ->where('id', $invoiceId)
                ->where('filial_id', $filialId)
                ->where('status', 'draft')
                ->update([
                    'total_net' => $plan['total_net'],
                    'total_tax' => $plan['total_tax'],
                    'total_amount' => $plan['total_amount'],
                    'cost_amount' => $cost,
                    'status' => 'posted',
                    'posted_by' => (int) $user->id,
                    'posted_at' => $postedAt,
                    'updated_at' => $postedAt,
                ]);

            if ($updated !== 1) {
                throw new LogicException(
                    'Не вдалося завершити проведення видаткової накладної.'
                );
            }
        });
    }

    private function ensurePlanMatchesInvoice(
        object $invoice,
        array $items,
        array $plan,
        int $storeId
    ): void {
        if (count($items) !== count($plan['items'])) {
            throw new LogicException(
                'План списання не відповідає видатковій накладній.'
            );
        }

        // Не змінюємо фінансові умови збереженої чернетки мовчки.
        foreach (['tax_rate', 'total_net', 'total_tax', 'total_amount'] as $field) {
            if (bccomp((string) $invoice->{$field}, (string) $plan[$field], 2) !== 0) {
                $this->fail(
                    'invoice',
                    'Суми чернетки не відповідають розрахунку. Збережіть накладну повторно.'
                );
            }
        }

        foreach ($plan['items'] as $index => $plannedItem) {
            $item = $items[$index];

            if (
                (int) $item['material_id'] !== (int) $plannedItem['material_id']
                || (int) $item['unit_id'] !== (int) $plannedItem['unit_id']
            ) {
                $this->fail(
                    "items.{$index}.material_id",
                    'Облікові характеристики товару змінилися. Перевірте накладну.'
                );
            }

            if (
                bccomp($item['qty'], '0', 4) !== 0
                || bccomp($item['cost_amount'], '0', 2) !== 0
                || !$plannedItem['can_post']
                || $plannedItem['batches'] === []
            ) {
                throw new LogicException(
                    'Некоректний стан позиції перед проведенням.'
                );
            }

            foreach ([
                'fact_qty' => 4,
                'price' => 2,
                'discount_amount' => 2,
                'net_amount' => 2,
                'tax_amount' => 2,
                'total' => 2,
            ] as $field => $scale) {
                if (bccomp($item[$field], (string) $plannedItem[$field], $scale) !== 0) {
                    $this->fail(
                        "items.{$index}.{$field}",
                        'Позиція не відповідає розрахунку. Збережіть накладну повторно.'
                    );
                }
            }

            $totals = [
                'qty' => '0.0000',
                'fact_qty' => '0.0000',
                'cost_amount' => '0.00',
            ];
            $seen = [];

            foreach ($plannedItem['batches'] as $batch) {
                $batchId = (int) $batch['batch_id'];
                $factQty = (string) $batch['fact_qty'];

                if (
                    $batchId <= 0
                    || isset($seen[$batchId])
                    || (int) $batch['store_id'] !== $storeId
                    || (int) $batch['material_id'] !== $item['material_id']
                    || bccomp((string) $batch['uses_qty'], '0', 4) !== 0
                    || bccomp($factQty, '0', 4) <= 0
                    || bccomp($factQty, bcadd($factQty, '0', 0), 4) !== 0
                    || bccomp((string) $batch['qty'], '0', 4) < 0
                    || bccomp((string) $batch['cost_amount'], '0', 2) < 0
                ) {
                    throw new LogicException(
                        'Некоректний розподіл партій роздрібного товару.'
                    );
                }

                $seen[$batchId] = true;

                foreach (['qty' => 4, 'fact_qty' => 4, 'cost_amount' => 2] as $field => $scale) {
                    $totals[$field] = bcadd(
                        $totals[$field],
                        (string) $batch[$field],
                        $scale
                    );
                }
            }

            foreach (['qty' => 4, 'fact_qty' => 4, 'cost_amount' => 2] as $field => $scale) {
                if (bccomp($totals[$field], (string) $plannedItem[$field], $scale) !== 0) {
                    throw new LogicException(
                        "Суми розподілених партій не відповідають позиції: {$field}."
                    );
                }
            }
        }
    }

    private function verifyMovement(
        int $movementId,
        int $invoiceId,
        int $itemId,
        array $batch
    ): object {
        $movement = DB::table('store_movements')
            ->where('id', $movementId)
            ->first();

        if (
            !$movement
            || $movement->document_type !== 'outgoing_invoice'
            || (int) $movement->document_id !== $invoiceId
            || (int) $movement->outgoing_invoice_item_id !== $itemId
            || (int) $movement->direction !== -1
            || (int) $movement->store_id !== (int) $batch['store_id']
            || (int) $movement->material_id !== (int) $batch['material_id']
            || (int) $movement->batch_id !== (int) $batch['batch_id']
            || $movement->act_item_id !== null
            || $movement->inventory_item_id !== null
            || $movement->transfer_item_id !== null
        ) {
            throw new LogicException(
                'Некоректне посилання складського руху на видаткову накладну.'
            );
        }

        foreach ([
            'qty' => 4,
            'fact_qty' => 4,
            'uses_qty' => 4,
            'cost_amount' => 2,
        ] as $field => $scale) {
            if (bccomp((string) $movement->{$field}, (string) $batch[$field], $scale) !== 0) {
                throw new LogicException(
                    "Складський рух не відповідає розподілу партії: {$field}."
                );
            }
        }

        return $movement;
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([
            $field => $message,
        ]);
    }
}
