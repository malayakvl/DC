<?php

declare(strict_types=1);

namespace App\Services\OutgoingInvoice;

use Illuminate\Validation\ValidationException;
use App\Services\Inventory\BatchAllocationService;
use Illuminate\Support\Facades\DB;
use LogicException;

final class OutgoingInvoiceCalculationService
{
    private const MONEY_SCALE = 2;
    private const QTY_SCALE = 4;
    private const CALC_SCALE = 8;

    private const MAX_MONEY = '99999999999999.99';

    public function __construct(
        private readonly BatchAllocationService $batchAllocationService
        = new BatchAllocationService()
    ) {
    }

    /**
     * Фінансовий розрахунок видаткової накладної.
     *
     * Ціна за фактичну одиницю без ПДВ.
     * Знижка задається на всю позицію.
     * ПДВ нараховується після знижки.
     *
     * Метод не змінює дані в базі.
     */
    public function calculate(
        array $items,
        string $taxRate
    ): array {
        $taxRate = $this->validateTaxRate($taxRate);

        $result = [];

        $totalNet = '0.00';
        $totalTax = '0.00';
        $totalAmount = '0.00';
        $totalDiscount = '0.00';

        foreach ($items as $index => $item) {
            if (!is_array($item)) {
                $this->fail(
                    "items.{$index}",
                    'Некоректна структура позиції.'
                );
            }

            $quantity = $this->validateQuantity(
                $item['fact_qty'] ?? null,
                "items.{$index}.fact_qty"
            );

            $price = $this->validateMoney(
                $item['price'] ?? null,
                "items.{$index}.price"
            );

            $discount = $this->validateMoney(
                $item['discount_amount'] ?? '0',
                "items.{$index}.discount_amount"
            );

            $grossAmount = bcmul(
                $quantity,
                $price,
                self::MONEY_SCALE
            );

            $this->ensureMoneyRange(
                $grossAmount,
                "items.{$index}.price"
            );

            if (
                bccomp(
                    $discount,
                    $grossAmount,
                    self::MONEY_SCALE
                ) > 0
            ) {
                $this->fail(
                    "items.{$index}.discount_amount",
                    'Знижка не може перевищувати вартість позиції.'
                );
            }

            $netAmount = bcsub(
                $grossAmount,
                $discount,
                self::MONEY_SCALE
            );

            $taxAmount = $this->roundMoney(
                bcdiv(
                    bcmul(
                        $netAmount,
                        $taxRate,
                        self::CALC_SCALE
                    ),
                    '100',
                    self::CALC_SCALE
                )
            );

            $total = bcadd(
                $netAmount,
                $taxAmount,
                self::MONEY_SCALE
            );

            $this->ensureMoneyRange(
                $total,
                "items.{$index}.total"
            );

            $result[] = [
                'material_id' => $item['material_id'] ?? null,

                'fact_qty' => $quantity,
                'price' => $price,

                'gross_amount' => $grossAmount,
                'discount_amount' => $discount,

                'net_amount' => $netAmount,
                'tax_amount' => $taxAmount,
                'total' => $total,
            ];

            $totalNet = bcadd(
                $totalNet,
                $netAmount,
                self::MONEY_SCALE
            );

            $totalTax = bcadd(
                $totalTax,
                $taxAmount,
                self::MONEY_SCALE
            );

            $totalAmount = bcadd(
                $totalAmount,
                $total,
                self::MONEY_SCALE
            );

            $totalDiscount = bcadd(
                $totalDiscount,
                $discount,
                self::MONEY_SCALE
            );
        }

        $this->ensureMoneyRange($totalNet, 'total_net');
        $this->ensureMoneyRange($totalTax, 'total_tax');
        $this->ensureMoneyRange($totalAmount, 'total_amount');
        $this->ensureMoneyRange($totalDiscount, 'total_discount');

        return [
            'tax_rate' => $taxRate,

            'items' => $result,

            'total_net' => $totalNet,
            'total_tax' => $totalTax,
            'total_amount' => $totalAmount,
            'total_discount' => $totalDiscount,
        ];
    }


    /**
     * Перевірка роздрібних товарів та визначення
     * фактичних одиниць обліку.
     *
     * Не завантажує складські партії.
     * Не змінює дані в базі.
     */
    public function validateRetailItems(array $items): array
    {
        $materialIds = [];

        foreach ($items as $index => &$item) {
            if (!is_array($item)) {
                $this->fail(
                    "items.{$index}",
                    'Некоректна структура позиції.'
                );
            }

            $value = $item['material_id'] ?? null;

            $materialId = (
                is_int($value) || is_string($value)
            )
                ? filter_var($value, FILTER_VALIDATE_INT)
                : false;

            if ($materialId === false || $materialId <= 0) {
                $this->fail(
                    "items.{$index}.material_id",
                    'Некоректний ідентифікатор товару.'
                );
            }

            $item['material_id'] = (int) $materialId;
            $materialIds[] = (int) $materialId;
        }

        unset($item);

        if ($items === []) {
            return [];
        }

        $materialIds = array_values(
            array_unique($materialIds)
        );

        $materials = DB::table('materials')
            ->whereIn('id', $materialIds)
            ->where('is_retail', true)
            ->where('is_instrument', false)
            ->where('is_kit', false)
            ->get([
                'id',
                'weightunit_id',
            ])
            ->keyBy('id');

        foreach ($items as $index => &$item) {
            $material = $materials->get(
                $item['material_id']
            );

            if (!$material) {
                $this->fail(
                    "items.{$index}.material_id",
                    'Матеріал не є роздрібним товаром.'
                );
            }

            if ((int) $material->weightunit_id <= 0) {
                $this->fail(
                    "items.{$index}.material_id",
                    'Для товару не визначено фактичну одиницю обліку.'
                );
            }

            $item['unit_id'] = (int) $material->weightunit_id;
        }

        unset($item);

        return $items;
    }



    /**
     * Розрахунок фінансових показників та плану
     * списання роздрібних товарів.
     *
     * Не створює складських рухів.
     * Не змінює залишки в базі.
     *
     * При проведенні викликається всередині
     * транзакції після блокування складу.
     */
    public function calculateStock(
        int $storeId,
        array $items,
        string $taxRate,
        string $operationDate,
        bool $lockForUpdate = false
    ): array {
        if ($storeId <= 0) {
            $this->fail(
                'store_id',
                'Некоректний склад.'
            );
        }

        if (
            $lockForUpdate
            && DB::transactionLevel() === 0
        ) {
            throw new LogicException(
                'Блокування партій потребує активної транзакції.'
            );
        }

        if (
            !preg_match(
                '/^\d{4}-\d{2}-\d{2}$/D',
                $operationDate
            )
            || !checkdate(
                (int) substr($operationDate, 5, 2),
                (int) substr($operationDate, 8, 2),
                (int) substr($operationDate, 0, 4)
            )
        ) {
            $this->fail(
                'invoice_date',
                'Некоректна дата накладної.'
            );
        }

        // Повторний фінансовий розрахунок.
        // Готовим сумам із клієнта не довіряємо.
        $financial = $this->calculate(
            $items,
            $taxRate
        );

        $financial['items'] = $this->validateRetailItems(
            $financial['items']
        );

        $materialIds = array_values(
            array_unique(
                array_column(
                    $financial['items'],
                    'material_id'
                )
            )
        );

        // Єдиний пул партій для всіх позицій.
        $availableBatches =
            $this->batchAllocationService->loadBatches(
                $storeId,
                $materialIds,
                $operationDate,
                $lockForUpdate
            );

        // Роздрібний товар не може мати дробового
        // фактичного залишку або ресурсу інструмента.
        foreach ($availableBatches as $batches) {
            foreach ($batches as $batch) {
                $factQty = $batch['fact_qty_left'];

                if (
                    bccomp(
                        $factQty,
                        bcadd($factQty, '0', 0),
                        self::QTY_SCALE
                    ) !== 0
                ) {
                    $this->fail(
                        'items',
                        "Партія #{$batch['id']} має дробовий залишок роздрібного товару."
                    );
                }

                if ($batch['uses_total'] !== null) {
                    $this->fail(
                        'items',
                        "Партія #{$batch['id']} має облік ресурсу інструмента."
                    );
                }
            }
        }

        $result = [];
        $hasShortage = false;
        $allocatedCost = '0.00';

        foreach ($financial['items'] as $index => $item) {
            $materialId = $item['material_id'];

            $allocation =
                $this->batchAllocationService->allocate(
                    $availableBatches,
                    $materialId,
                    $item['fact_qty'],
                    false
                );

            $itemHasShortage = $allocation['has_shortage'];

            if ($itemHasShortage) {
                $hasShortage = true;
            }

            $rowAllocatedCost = $allocation['raw_cost'];

            $this->ensureMoneyRange(
                $rowAllocatedCost,
                "items.{$index}.cost_amount"
            );

            $allocatedCost = bcadd(
                $allocatedCost,
                $rowAllocatedCost,
                self::MONEY_SCALE
            );

            // Кількість в одиницях пакування.
            $packQty = '0.0000';

            foreach ($allocation['batches'] as $batch) {
                $packQty = bcadd(
                    $packQty,
                    $batch['qty'],
                    self::QTY_SCALE
                );
            }

            if (
                bccomp(
                    $packQty,
                    '99999999.9999',
                    self::QTY_SCALE
                ) > 0
            ) {
                $this->fail(
                    "items.{$index}.qty",
                    'Перевищено допустиму кількість пакування.'
                );
            }

            $result[] = array_merge($item, [
                'qty' => $itemHasShortage
                    ? null
                    : $packQty,

                'allocated_pack_qty' => $packQty,

                'required_qty' =>
                    $allocation['required_qty'],

                'available_qty' =>
                    $allocation['available_qty'],

                'shortage_qty' =>
                    $allocation['shortage_qty'],

                'has_shortage' => $itemHasShortage,

                'can_post' => !$itemHasShortage,

                'allocated_cost_amount' =>
                    $rowAllocatedCost,

                'cost_amount' => $itemHasShortage
                    ? null
                    : $rowAllocatedCost,

                'average_unit_cost' => $itemHasShortage
                    ? null
                    : $allocation['average_unit_cost'],

                'gross_profit' => $itemHasShortage
                    ? null
                    : bcsub(
                        $item['net_amount'],
                        $rowAllocatedCost,
                        self::MONEY_SCALE
                    ),

                'batches' => $allocation['batches'],
            ]);
        }

        $this->ensureMoneyRange(
            $allocatedCost,
            'cost_amount'
        );

        $canPost = $result !== [] && !$hasShortage;

        return array_merge($financial, [
            'items' => $result,

            'has_shortage' => $hasShortage,

            'can_post' => $canPost,

            'allocated_cost_amount' => $allocatedCost,

            'cost_amount' => $canPost
                ? $allocatedCost
                : null,

            'gross_profit' => $canPost
                ? bcsub(
                    $financial['total_net'],
                    $allocatedCost,
                    self::MONEY_SCALE
                )
                : null,
        ]);
    }


    /**
     * Роздрібний товар продається цілими одиницями.
     */
    private function validateQuantity(
        mixed $value,
        string $field
    ): string {
        if (
            (!is_string($value) && !is_int($value))
            || !preg_match(
                '/^\d{1,8}(?:\.0{1,4})?$/D',
                (string) $value
            )
        ) {
            $this->fail(
                $field,
                'Кількість товару повинна бути цілим числом.'
            );
        }

        $quantity = bcadd(
            (string) $value,
            '0',
            self::QTY_SCALE
        );

        if (
            bccomp(
                $quantity,
                '0',
                self::QTY_SCALE
            ) <= 0
        ) {
            $this->fail(
                $field,
                'Кількість товару повинна бути більшою за нуль.'
            );
        }

        return $quantity;
    }

    /**
     * Перевірка невід’ємної грошової суми.
     */
    private function validateMoney(
        mixed $value,
        string $field
    ): string {
        if (
            (!is_string($value) && !is_int($value))
            || !preg_match(
                '/^\d{1,14}(?:\.\d{1,2})?$/D',
                (string) $value
            )
        ) {
            $this->fail(
                $field,
                'Некоректна грошова сума.'
            );
        }

        return bcadd(
            (string) $value,
            '0',
            self::MONEY_SCALE
        );
    }

    private function validateTaxRate(
        string $value
    ): string {
        if (
            !preg_match(
                '/^\d{1,3}(?:\.\d{1,2})?$/D',
                $value
            )
        ) {
            $this->fail(
                'tax_rate',
                'Некоректна ставка ПДВ.'
            );
        }

        $rate = bcadd(
            $value,
            '0',
            self::MONEY_SCALE
        );

        if (!in_array(
            $rate,
            ['0.00', '7.00', '20.00'],
            true
        )) {
            $this->fail(
                'tax_rate',
                'Недопустима ставка ПДВ.'
            );
        }

        return $rate;
    }

    private function ensureMoneyRange(
        string $value,
        string $field
    ): void {
        if (
            bccomp(
                $value,
                self::MAX_MONEY,
                self::MONEY_SCALE
            ) > 0
        ) {
            $this->fail(
                $field,
                'Перевищено допустиму грошову суму.'
            );
        }
    }

    /**
     * Округлення HALF_UP невід’ємної суми.
     */
    private function roundMoney(
        string $value
    ): string {
        return bcadd(
            $value,
            '0.005',
            self::MONEY_SCALE
        );
    }

    private function fail(
        string $field,
        string $message
    ): never {
        throw ValidationException::withMessages([
            $field => $message,
        ]);
    }
}
