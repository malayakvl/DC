<?php

namespace Tests\Feature\Invoice;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\InvoiceTestCase;

class InvoiceValidationTest extends InvoiceTestCase
{
    public static function invalidInvoicePayloadProvider(): array
    {
        return [
            'zero quantity' => [
                'rows.0.quantity', 0,
            ],

            'negative quantity' => [
                'rows.0.quantity', -1,
            ],

            'zero actual quantity' => [
                'rows.0.fact_qty', 0,
            ],

            'negative actual quantity' => [
                'rows.0.fact_qty', -10,
            ],

            'negative price' => [
                'rows.0.price', -100,
            ],

            'negative row total' => [
                'rows.0.total', -100,
            ],

            'negative invoice total' => [
                'total_amount', -100,
            ],

            'negative package quantity' => [
                'rows.0.pack_qty', -1,
            ],

            'quantity precision exceeded' => [
                'rows.0.quantity', '1.12345',
            ],

            'actual quantity precision exceeded' => [
                'rows.0.fact_qty', '10.12345',
            ],

            'price precision exceeded' => [
                'rows.0.price', '100.123',
            ],

            'total precision exceeded' => [
                'rows.0.total', '100.123',
            ],

            'missing material' => [
                'rows.0.product_id', null,
            ],

            'missing actual unit' => [
                'rows.0.fact_unit_id', null,
            ],

            'missing supplier' => [
                'supplier_id', null,
            ],

            'missing store' => [
                'store_id', null,
            ],

            'missing invoice number' => [
                'invoice_number', null,
            ],

            'invalid invoice date' => [
                'invoice_date', 'invalid-date',
            ],

            'invalid invoice status' => [
                'status', 'cancelled',
            ],

            'empty invoice rows' => [
                'rows', [],
            ],
        ];
    }

    #[DataProvider('invalidInvoicePayloadProvider')]
    public function test_invalid_invoice_payload_is_rejected_without_side_effects(
        string $field,
        mixed $value
    ): void {
        $this->createClinicContext([
            'invoice-incoming-create',
        ]);

        $payload = $this->createInvoicePayload();

        // Сохраняем исходное состояние
        $before = $this->stockSnapshot();

        $invoiceCountBefore = DB::table(
            $this->clinicTable('invoices')
        )->count();

        $itemCountBefore = DB::table(
            $this->clinicTable('invoice_items')
        )->count();

        $invoiceNumber = $payload['invoice_number'];

        // Подменяем одно корректное значение
        // на заведомо некорректное
        data_set($payload, $field, $value);

        // Отправляем запрос
        $response = $this->postJson(
            route('invoice.incoming.updated'),
            $payload
        );

        // Проверяем конкретную ошибку валидации
        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field]);

        // Накладная не создана
        $this->assertDatabaseMissing(
            $this->clinicTable('invoices'),
            ['invoice_number' => $invoiceNumber]
        );

        // Количество накладных не изменилось
        $this->assertSame(
            $invoiceCountBefore,
            DB::table(
                $this->clinicTable('invoices')
            )->count()
        );

        // Не осталось лишних позиций
        $this->assertSame(
            $itemCountBefore,
            DB::table(
                $this->clinicTable('invoice_items')
            )->count()
        );

        // Склад и финансы полностью неизменны
        $this->assertStockUnchanged($before);
    }
}