<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

abstract class InvoiceTestCase extends ClinicTestCase
{
    protected function stockSnapshot(): array
    {
        $tables = [
            'store_batches' => ['id'],
            'store_movements' => ['id'],
            'store_balances' => ['store_id', 'material_id'],
            'supplier_movements' => ['id'],
        ];

        $snapshot = [];

        foreach ($tables as $table => $columns) {
            $query = DB::table(
                $this->clinicTable($table)
            );

            foreach ($columns as $column) {
                $query->orderBy($column);
            }

            $snapshot[$table] = $query->get()
                ->map(fn ($row) => (array) $row)
                ->all();
        }

        return $snapshot;
    }

    protected function assertStockUnchanged(array $before): void
    {
        $after = $this->stockSnapshot();

        foreach ($before as $table => $rows) {
            $this->assertSame(
                $rows,
                $after[$table],
                "Draft invoice changed {$table}."
            );
        }
    }

    protected function createInvoicePayload(): array
    {
        $token = Str::uuid()->toString();

        // 1. Подготавливаем справочники

        $template = DB::table(
            $this->clinicTable('materials')
        )->orderBy('id')->first();

        $this->assertNotNull(
            $template,
            'Material catalog is empty.'
        );

        $packUnitId = DB::table(
            $this->clinicTable('units')
        )->orderBy('id')->value('id');

        $factUnitId = DB::table(
            $this->clinicTable('units')
        )->where('id', '!=', $packUnitId)
            ->orderBy('id')
            ->value('id');

        $currencyId = DB::table(
            $this->clinicTable('currencies')
        )->where('name', 'UAH')->value('id');

        $taxId = DB::table(
            $this->clinicTable('taxes')
        )->where('rate', 0)->value('id');

        $this->assertNotNull($packUnitId);
        $this->assertNotNull($factUnitId);
        $this->assertNotNull($currencyId, 'UAH not found.');
        $this->assertNotNull($taxId, 'Zero tax not found.');

        // 2. Создаём тестовый склад

        $storeId = DB::table(
            $this->clinicTable('stores')
        )->insertGetId([
            'name' => "Test Store {$token}",
            'clinic_id' => $this->clinicId,
            'filial_id' => $this->filialId,
            'user_id' => $this->clinicUser->id,
            'is_main' => true,
        ]);

        // 3. Создаём тестового поставщика

        $supplierId = DB::table(
            $this->clinicTable('suppliers')
        )->insertGetId([
            'name' => "Test Supplier {$token}",
        ]);

        // 4. Создаём тестовый материал

        $materialId = DB::table(
            $this->clinicTable('materials')
        )->insertGetId([
            'name' => "Test Material {$token}",
            'category_id' => $template->category_id,
            'producer_id' => $template->producer_id,
            'unit_id' => $packUnitId,
            'weight' => 10,
            'weightunit_id' => $factUnitId,
            'price' => 0,
            'retail_price' => 0,
            'price_per_unit' => 0,
            'percent' => 0,
            'is_instrument' => false,
            'is_kit' => false,
        ]);

        // 5. Формируем payload

        return [
            'invoice_number' => "TEST-{$token}",
            'invoice_date' => now()->toDateString(),
            'supplier_id' => $supplierId,
            'customer_id' => $this->clinicUser->id,
            'store_id' => $storeId,
            'currency_id' => $currencyId,
            'tax_id' => $taxId,
            'status' => 'draft',

            // Намеренно неправильная сумма
            'total_amount' => 999,

            'rows' => [
                [
                    'product_id' => $materialId,
                    'unit_id' => $packUnitId,
                    'fact_unit_id' => $factUnitId,
                    'quantity' => 2,
                    'fact_qty' => 20,
                    'pack_qty' => 10,
                    'price' => 200,

                    // Намеренно неправильный итог
                    'total' => 999,

                    'is_kit' => false,
                ],
            ],
        ];
    }

    protected function saveInvoice(array $payload): object
    {
        $response = $this->post(
            route('invoice.incoming.updated'),
            $payload
        );

        $response->assertSessionHasNoErrors();

        $response->assertRedirect(
            route('invoice.incoming.index')
        );

        $query = DB::table(
            $this->clinicTable('invoices')
        )->where(
            'invoice_number',
            $payload['invoice_number']
        );

        $this->assertSame(
            1,
            (clone $query)->count(),
            'Invoice is missing or duplicated.'
        );

        $invoice = $query->first();

        $this->assertNotNull($invoice);

        return $invoice;
    }

    protected function assertDraftInvoice(
        object $invoice,
        array $payload,
        float $expectedTotal,
        float $expectedPricePerUnit
    ): void {
        // Проверяем шапку накладной

        $this->assertSame('draft', $invoice->status);
        $this->assertSame('income', $invoice->document_type);

        $this->assertEquals(
            $payload['store_id'],
            $invoice->store_id
        );

        $this->assertEquals(
            $this->filialId,
            $invoice->filial_id
        );

        $this->assertEquals(
            $payload['supplier_id'],
            $invoice->supplier_id
        );

        $this->assertEquals(
            $expectedTotal,
            $invoice->net_amount
        );

        $this->assertEquals(0, $invoice->total_tax);

        $this->assertEquals(
            $expectedTotal,
            $invoice->total_amount
        );

        // Проверяем позиции накладной

        $items = DB::table(
            $this->clinicTable('invoice_items')
        )->where('invoice_id', $invoice->id)->get();

        $this->assertCount(1, $items);

        $item = $items->first();
        $row = $payload['rows'][0];

        $this->assertEquals(
            $row['product_id'],
            $item->material_id
        );

        $this->assertEquals(
            $row['quantity'],
            $item->qty
        );

        $this->assertEquals(
            $row['fact_qty'],
            $item->fact_qty
        );

        $this->assertEquals(
            $row['pack_qty'],
            $item->pack_qty
        );

        $this->assertEquals(
            $row['unit_id'],
            $item->pack_unit_id
        );

        $this->assertEquals(
            $row['fact_unit_id'],
            $item->unit_id
        );

        $this->assertEquals(
            $row['price'],
            $item->price
        );

        $this->assertEquals(
            $expectedTotal,
            $item->total
        );

        $this->assertEquals(
            $expectedPricePerUnit,
            $item->price_per_unit
        );

        // Проверяем отсутствие складских партий

        $this->assertDatabaseMissing(
            $this->clinicTable('store_batches'),
            ['invoice_id' => $invoice->id]
        );

        // Проверяем отсутствие задолженности поставщику

        $this->assertDatabaseMissing(
            $this->clinicTable('supplier_movements'),
            [
                'document_type' => 'income',
                'document_id' => $invoice->id,
            ]
        );
    }

    protected function createKitInvoicePayload(): array
    {
        $payload = $this->createInvoicePayload();

        $template = (array) DB::table(
            $this->clinicTable('materials')
        )
            ->where('id', $payload['rows'][0]['product_id'])
            ->first();

        unset($template['id']);

        $unitId = $template['unit_id'];

        $template['weight'] = 1;
        $template['weightunit_id'] = $unitId;
        $template['is_instrument'] = false;
        $template['expected_uses'] = null;
        $template['is_kit'] = false;
        $template['created_at'] = now();
        $template['updated_at'] = now();

        // Создаём родительский материал — комплект
        $kit = $template;

        $kit['name'] = 'Test Kit ' . Str::uuid();
        $kit['is_kit'] = true;

        $kitId = DB::table(
            $this->clinicTable('materials')
        )->insertGetId($kit);

        $children = [];

        // Создаём три компонента комплекта
        for ($i = 1; $i <= 3; $i++) {

            $component = $template;

            $component['name'] =
                'Test Kit Component ' . $i . ' ' . Str::uuid();

            $componentId = DB::table(
                $this->clinicTable('materials')
            )->insertGetId($component);

            // Добавляем материал в состав комплекта
            DB::table(
                $this->clinicTable('material_kit_items')
            )->insert([
                'kit_id' => $kitId,
                'material_id' => $componentId,
                'quantity' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $children[] = [
                'product_id' => $componentId,
                'unit_id' => $unitId,
                'fact_unit_id' => $unitId,
                'quantity' => 1,
                'fact_qty' => 1,
                'price' => 999,
                'total' => 999,
                'expiry_date' => null,
            ];
        }

        // Формируем позицию комплекта
        $payload['rows'] = [
            [
                'product_id' => $kitId,
                'unit_id' => $unitId,
                'fact_unit_id' => null,
                'quantity' => 1,
                'fact_qty' => null,
                'pack_qty' => null,
                'price' => 100,
                'total' => 999,
                'expiry_date' => null,
                'is_kit' => true,
                'kit_items' => $children,
            ],
        ];

        $payload['total_amount'] = 999;

        return $payload;
    }
}
