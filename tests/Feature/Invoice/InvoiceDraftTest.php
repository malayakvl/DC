<?php

namespace Tests\Feature\Invoice;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\InvoiceTestCase;

class InvoiceDraftTest extends InvoiceTestCase
{
    public function test_draft_invoice_can_be_created_and_updated_without_affecting_stock(): void
    {
        $this->createClinicContext([
            'invoice-incoming-create',
            'invoice-incoming-edit',
        ]);

        $payload = $this->createInvoicePayload();

        // Фиксируем исходное состояние склада и финансов

        $before = $this->stockSnapshot();

        // -----------------------------------------
        // 1. Создание черновика
        // -----------------------------------------

        $invoice = $this->saveInvoice($payload);

        $this->assertDraftInvoice(
            $invoice,
            $payload,
            expectedTotal: 200,
            expectedPricePerUnit: 10
        );

        $this->assertStockUnchanged($before);

        // -----------------------------------------
        // 2. Редактирование черновика
        // -----------------------------------------

        $payload['id'] = $invoice->id;

        $payload['rows'][0]['quantity'] = 3;
        $payload['rows'][0]['fact_qty'] = 30;
        $payload['rows'][0]['price'] = 450;

        // Снова передаём неправильные итоги

        $payload['rows'][0]['total'] = 999;
        $payload['total_amount'] = 999;

        $updatedInvoice = $this->saveInvoice($payload);

        // ID документа не должен измениться

        $this->assertEquals(
            $invoice->id,
            $updatedInvoice->id,
            'Updating draft created a new invoice.'
        );

        $this->assertDraftInvoice(
            $updatedInvoice,
            $payload,
            expectedTotal: 450,
            expectedPricePerUnit: 15
        );

        // Склад и финансы по-прежнему неизменны

        $this->assertStockUnchanged($before);
    }

    public function test_draft_invoice_can_be_deleted_without_affecting_stock(): void
    {
        $this->createClinicContext([
            'invoice-incoming-create',
            'invoice-incoming-delete',
        ]);

        $payload = $this->createInvoicePayload();

        $before = $this->stockSnapshot();

        // Создаём черновик
        $invoice = $this->saveInvoice($payload);

        $this->assertDraftInvoice(
            $invoice,
            $payload,
            expectedTotal: 200,
            expectedPricePerUnit: 10
        );

        $this->assertStockUnchanged($before);

        // Удаляем черновик
        $response = $this->delete(
            route('invoice.incoming.destroy', [
                'id' => $invoice->id,
            ])
        );

        $response->assertSessionHasNoErrors();

        $response->assertRedirect(
            route('invoice.incoming.index')
        );

        // Шапка накладной удалена
        $this->assertDatabaseMissing(
            $this->clinicTable('invoices'),
            ['id' => $invoice->id]
        );

        // Все позиции накладной удалены
        $this->assertDatabaseMissing(
            $this->clinicTable('invoice_items'),
            ['invoice_id' => $invoice->id]
        );

        // Склад и финансы не изменились
        $this->assertStockUnchanged($before);
    }

    public function test_draft_invoice_item_can_be_removed_without_affecting_stock(): void
    {
        $this->createClinicContext([
            'invoice-incoming-create',
            'invoice-incoming-edit',
        ]);

        $payload = $this->createInvoicePayload();

        $firstMaterialId = $payload['rows'][0]['product_id'];

        // Создаём второй независимый материал
        $material = (array) DB::table(
            $this->clinicTable('materials')
        )
            ->where('id', $firstMaterialId)
            ->first();

        unset($material['id']);

        $material['name'] = 'Test Material 2 ' . Str::uuid();
        $material['created_at'] = now();
        $material['updated_at'] = now();

        $secondMaterialId = DB::table(
            $this->clinicTable('materials')
        )->insertGetId($material);

        // Добавляем вторую позицию
        $secondRow = $payload['rows'][0];

        $secondRow['product_id'] = $secondMaterialId;
        $secondRow['quantity'] = 1;
        $secondRow['fact_qty'] = 10;
        $secondRow['price'] = 150;
        $secondRow['total'] = 150;

        $payload['rows'][] = $secondRow;

        $payload['total_amount'] = 999;

        // Снимок склада и финансов до создания накладной
        $before = $this->stockSnapshot();

        // Создаём накладную с двумя позициями
        $invoice = $this->saveInvoice($payload);

        $this->assertSame('draft', $invoice->status);

        $this->assertEquals(350, $invoice->net_amount);
        $this->assertEquals(0, $invoice->total_tax);
        $this->assertEquals(350, $invoice->total_amount);

        $items = DB::table(
            $this->clinicTable('invoice_items')
        )
            ->where('invoice_id', $invoice->id)
            ->get();

        $this->assertCount(2, $items);

        // Проверяем наличие первого материала
        $this->assertDatabaseHas(
            $this->clinicTable('invoice_items'),
            [
                'invoice_id' => $invoice->id,
                'material_id' => $firstMaterialId,
                'total' => 200,
            ]
        );

        // Проверяем наличие второго материала
        $this->assertDatabaseHas(
            $this->clinicTable('invoice_items'),
            [
                'invoice_id' => $invoice->id,
                'material_id' => $secondMaterialId,
                'total' => 150,
            ]
        );

        $this->assertStockUnchanged($before);

        // Редактируем накладную:
        // оставляем только первый материал
        $payload['id'] = $invoice->id;
        $payload['rows'] = [$payload['rows'][0]];

        // Намеренно передаём неправильную сумму
        $payload['total_amount'] = 999;

        $updatedInvoice = $this->saveInvoice($payload);

        // ID накладной не должен измениться
        $this->assertEquals(
            $invoice->id,
            $updatedInvoice->id
        );

        // Проверяем оставшуюся позицию и итоговые суммы
        $this->assertDraftInvoice(
            $updatedInvoice,
            $payload,
            expectedTotal: 200,
            expectedPricePerUnit: 10
        );

        // Второй материал должен исчезнуть из накладной
        $this->assertDatabaseMissing(
            $this->clinicTable('invoice_items'),
            [
                'invoice_id' => $invoice->id,
                'material_id' => $secondMaterialId,
            ]
        );

        // Но сам материал должен остаться в справочнике
        $this->assertDatabaseHas(
            $this->clinicTable('materials'),
            [
                'id' => $secondMaterialId,
            ]
        );

        // Складские и финансовые данные не изменились
        $this->assertStockUnchanged($before);
    }

    public function test_invoice_cannot_be_updated_or_deleted_from_another_filial(): void
    {
        $this->createClinicContext([
            'invoice-incoming-create',
            'invoice-incoming-edit',
            'invoice-incoming-delete',
        ]);

        $payload = $this->createInvoicePayload();

        $firstFilialId = $this->filialId;

        $before = $this->stockSnapshot();

        // Создаём накладную в первом филиале
        $invoice = $this->saveInvoice($payload);

        $this->assertDraftInvoice(
            $invoice,
            $payload,
            expectedTotal: 200,
            expectedPricePerUnit: 10
        );

        // Создаём второй филиал
        $secondFilialId = DB::table(
            $this->clinicTable('clinic_filials')
        )->insertGetId([
            'clinic_id' => $this->clinicId,
            'name' => 'Test Filial 2 ' . Str::uuid(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertNotEquals(
            $firstFilialId,
            $secondFilialId
        );

        // Назначаем сотруднику ту же роль во втором филиале
        DB::table(
            $this->clinicTable('clinic_filial_user')
        )->insert([
            'clinic_id' => $this->clinicId,
            'filial_id' => $secondFilialId,
            'user_id' => $this->clinicUser->id,
            'role_id' => $this->roleId,
            'in_scheduler' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Создаём склад второго филиала
        $secondStoreId = DB::table(
            $this->clinicTable('stores')
        )->insertGetId([
            'clinic_id' => $this->clinicId,
            'filial_id' => $secondFilialId,
            'user_id' => $this->clinicUser->id,
            'name' => 'Test Store 2 ' . Str::uuid(),
            'is_main' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Сохраняем полное состояние накладной
        $invoiceBefore = (array) DB::table(
            $this->clinicTable('invoices')
        )
            ->where('id', $invoice->id)
            ->first();

        $itemsBefore = DB::table(
            $this->clinicTable('invoice_items')
        )
            ->where('invoice_id', $invoice->id)
            ->orderBy('id')
            ->get()
            ->map(fn ($row) => (array) $row)
            ->all();

        // Переключаемся на второй филиал
        $this->withSession([
            'clinic_id' => $this->clinicId,
            'filial_id' => $secondFilialId,
        ]);

        // Пытаемся изменить накладную первого филиала
        $foreignPayload = $payload;

        $foreignPayload['id'] = $invoice->id;
        $foreignPayload['store_id'] = $secondStoreId;
        $foreignPayload['rows'][0]['quantity'] = 5;
        $foreignPayload['rows'][0]['fact_qty'] = 50;
        $foreignPayload['rows'][0]['price'] = 750;
        $foreignPayload['rows'][0]['total'] = 750;
        $foreignPayload['total_amount'] = 750;

        $this->post(
            route('invoice.incoming.updated'),
            $foreignPayload
        )->assertNotFound();

        // Пытаемся удалить накладную первого филиала
        $this->delete(
            route('invoice.incoming.destroy', [
                'id' => $invoice->id,
            ])
        )->assertNotFound();

        // Проверяем полную неизменность шапки
        $invoiceAfter = (array) DB::table(
            $this->clinicTable('invoices')
        )
            ->where('id', $invoice->id)
            ->first();

        $this->assertSame(
            $invoiceBefore,
            $invoiceAfter,
            'Foreign filial modified invoice header.'
        );

        // Проверяем полную неизменность позиций
        $itemsAfter = DB::table(
            $this->clinicTable('invoice_items')
        )
            ->where('invoice_id', $invoice->id)
            ->orderBy('id')
            ->get()
            ->map(fn ($row) => (array) $row)
            ->all();

        $this->assertSame(
            $itemsBefore,
            $itemsAfter,
            'Foreign filial modified invoice items.'
        );

        // Склад и финансы не изменились
        $this->assertStockUnchanged($before);
    }

    public function test_draft_kit_invoice_distributes_cost_without_affecting_stock(): void
    {
        $this->createClinicContext([
            'invoice-incoming-create',
        ]);

        $payload = $this->createKitInvoicePayload();

        $kitId = $payload['rows'][0]['product_id'];

        $before = $this->stockSnapshot();

        $invoice = $this->saveInvoice($payload);

        // Проверяем шапку накладной
        $this->assertSame('draft', $invoice->status);
        $this->assertSame('income', $invoice->document_type);

        $this->assertEquals(100, $invoice->net_amount);
        $this->assertEquals(0, $invoice->total_tax);
        $this->assertEquals(100, $invoice->total_amount);

        // Получаем все позиции накладной
        $items = DB::table(
            $this->clinicTable('invoice_items')
        )
            ->where('invoice_id', $invoice->id)
            ->orderBy('id')
            ->get();

        // Один комплект + три компонента
        $this->assertCount(4, $items);

        // Родительская позиция
        $parents = $items->filter(
            fn ($item) => $item->parent_item_id === null
        );

        $this->assertCount(1, $parents);

        $parent = $parents->first();

        $this->assertTrue((bool) $parent->is_kit);
        $this->assertEquals($kitId, $parent->material_id);
        $this->assertEquals(1, $parent->qty);
        $this->assertEquals(100, $parent->price);
        $this->assertEquals(100, $parent->total);
        $this->assertEquals(0, $parent->price_per_unit);
        $this->assertNull($parent->parent_item_id);
        $this->assertNull($parent->fact_qty);

        // Дочерние позиции
        $children = $items->filter(
            fn ($item) => $item->parent_item_id !== null
        )->values();

        $this->assertCount(3, $children);

        $expectedMaterialIds = collect(
            $payload['rows'][0]['kit_items']
        )
            ->pluck('product_id')
            ->map(fn ($id) => (int) $id)
            ->sort()
            ->values()
            ->all();

        $actualMaterialIds = $children
            ->pluck('material_id')
            ->map(fn ($id) => (int) $id)
            ->sort()
            ->values()
            ->all();

        $this->assertSame(
            $expectedMaterialIds,
            $actualMaterialIds
        );

        foreach ($children as $child) {

            $this->assertFalse((bool) $child->is_kit);

            $this->assertEquals(
                $parent->id,
                $child->parent_item_id
            );

            $this->assertEquals(
                $invoice->id,
                $child->invoice_id
            );

            $this->assertEquals(1, $child->qty);
            $this->assertEquals(1, $child->fact_qty);
            $this->assertEquals(1, $child->pack_qty);

            $this->assertEquals(
                $payload['rows'][0]['unit_id'],
                $child->unit_id
            );

            $this->assertEquals(
                $child->price,
                $child->total
            );

            $this->assertSame(
                number_format((float) $child->total, 8, '.', ''),
                number_format((float) $child->price_per_unit, 8, '.', '')
            );
        }

        // Проверяем распределение стоимости
        // Используем целые копейки вместо float
        $allocatedCents = $children
            ->map(
                fn ($child) => (int) round(
                    (float) $child->total * 100
                )
            )
            ->sort()
            ->values()
            ->all();

        $this->assertSame(
            [3333, 3333, 3334],
            $allocatedCents
        );

        // Ни одна копейка не потерялась
        $this->assertSame(
            10000,
            array_sum($allocatedCents)
        );

        // Черновик не создаёт складские партии
        $this->assertDatabaseMissing(
            $this->clinicTable('store_batches'),
            ['invoice_id' => $invoice->id]
        );

        // Черновик не создаёт задолженность поставщику
        $this->assertDatabaseMissing(
            $this->clinicTable('supplier_movements'),
            [
                'document_type' => 'income',
                'document_id' => $invoice->id,
            ]
        );

        $this->assertStockUnchanged($before);
    }

    public function test_draft_kit_invoice_can_be_updated_and_deleted_without_affecting_stock(): void
    {
        $this->createClinicContext([
            'invoice-incoming-create',
            'invoice-incoming-edit',
            'invoice-incoming-delete',
        ]);

        $payload = $this->createKitInvoicePayload();

        $kitId = $payload['rows'][0]['product_id'];

        $materialIds = collect($payload['rows'][0]['kit_items'])
            ->pluck('product_id')
            ->push($kitId)
            ->all();

        // Сохраняем состояние справочника материалов
        $materialsBefore = DB::table(
            $this->clinicTable('materials')
        )
            ->whereIn('id', $materialIds)
            ->orderBy('id')
            ->get()
            ->map(fn ($row) => (array) $row)
            ->all();

        // Сохраняем состав комплекта
        $kitItemsBefore = DB::table(
            $this->clinicTable('material_kit_items')
        )
            ->where('kit_id', $kitId)
            ->orderBy('id')
            ->get()
            ->map(fn ($row) => (array) $row)
            ->all();

        $before = $this->stockSnapshot();

        // -----------------------------------------
        // 1. Создаём черновик
        // -----------------------------------------

        $invoice = $this->saveInvoice($payload);

        $this->assertSame('draft', $invoice->status);
        $this->assertEquals(100, $invoice->total_amount);

        $oldItems = DB::table(
            $this->clinicTable('invoice_items')
        )
            ->where('invoice_id', $invoice->id)
            ->get();

        $this->assertCount(4, $oldItems);

        $oldItemIds = $oldItems->pluck('id')->all();

        $this->assertStockUnchanged($before);

        // -----------------------------------------
        // 2. Редактируем стоимость комплекта
        // -----------------------------------------

        $payload['id'] = $invoice->id;

        $payload['rows'][0]['price'] = 200;

        // Намеренно передаём неправильные суммы
        $payload['rows'][0]['total'] = 999;
        $payload['total_amount'] = 999;

        $updatedInvoice = $this->saveInvoice($payload);

        // Накладная не должна дублироваться
        $this->assertEquals(
            $invoice->id,
            $updatedInvoice->id
        );

        $this->assertSame('draft', $updatedInvoice->status);

        $this->assertEquals(200, $updatedInvoice->net_amount);
        $this->assertEquals(0, $updatedInvoice->total_tax);
        $this->assertEquals(200, $updatedInvoice->total_amount);

        // -----------------------------------------
        // 3. Проверяем удаление старых позиций
        // -----------------------------------------

        foreach ($oldItemIds as $oldItemId) {

            $this->assertDatabaseMissing(
                $this->clinicTable('invoice_items'),
                ['id' => $oldItemId]
            );
        }

        // Получаем обновлённые позиции
        $newItems = DB::table(
            $this->clinicTable('invoice_items')
        )
            ->where('invoice_id', $invoice->id)
            ->orderBy('id')
            ->get();

        $this->assertCount(4, $newItems);

        $parents = $newItems->filter(
            fn ($item) => $item->parent_item_id === null
        );

        $this->assertCount(1, $parents);

        $parent = $parents->first();

        $this->assertTrue((bool) $parent->is_kit);
        $this->assertEquals($kitId, $parent->material_id);
        $this->assertEquals(200, $parent->price);
        $this->assertEquals(200, $parent->total);

        $children = $newItems->filter(
            fn ($item) => $item->parent_item_id !== null
        )->values();

        $this->assertCount(3, $children);

        // Проверяем, что состав не изменился
        $expectedMaterialIds = collect(
            $payload['rows'][0]['kit_items']
        )
            ->pluck('product_id')
            ->map(fn ($id) => (int) $id)
            ->sort()
            ->values()
            ->all();

        $actualMaterialIds = $children
            ->pluck('material_id')
            ->map(fn ($id) => (int) $id)
            ->sort()
            ->values()
            ->all();

        $this->assertSame(
            $expectedMaterialIds,
            $actualMaterialIds
        );

        foreach ($children as $child) {

            $this->assertFalse((bool) $child->is_kit);

            $this->assertEquals(
                $parent->id,
                $child->parent_item_id
            );

            $this->assertEquals(
                $invoice->id,
                $child->invoice_id
            );

            $this->assertEquals(1, $child->qty);
            $this->assertEquals(1, $child->fact_qty);

            $this->assertSame(
                number_format((float) $child->total, 8, '.', ''),
                number_format((float) $child->price_per_unit, 8, '.', '')
            );
        }

        // -----------------------------------------
        // 4. Проверяем перераспределение стоимости
        // -----------------------------------------

        $allocatedCents = $children
            ->map(
                fn ($child) => (int) round(
                    (float) $child->total * 100
                )
            )
            ->sort()
            ->values()
            ->all();

        $this->assertSame(
            [6666, 6667, 6667],
            $allocatedCents
        );

        $this->assertSame(
            20000,
            array_sum($allocatedCents)
        );

        $this->assertStockUnchanged($before);

        // -----------------------------------------
        // 5. Удаляем черновик
        // -----------------------------------------

        $this->delete(
            route('invoice.incoming.destroy', [
                'id' => $invoice->id,
            ])
        )
            ->assertSessionHasNoErrors()
            ->assertRedirect(
                route('invoice.incoming.index')
            );

        // Шапка удалена
        $this->assertDatabaseMissing(
            $this->clinicTable('invoices'),
            ['id' => $invoice->id]
        );

        // Все родительские и дочерние позиции удалены
        $this->assertDatabaseMissing(
            $this->clinicTable('invoice_items'),
            ['invoice_id' => $invoice->id]
        );

        // -----------------------------------------
        // 6. Проверяем сохранность справочников
        // -----------------------------------------

        $materialsAfter = DB::table(
            $this->clinicTable('materials')
        )
            ->whereIn('id', $materialIds)
            ->orderBy('id')
            ->get()
            ->map(fn ($row) => (array) $row)
            ->all();

        $this->assertSame(
            $materialsBefore,
            $materialsAfter,
            'Invoice operations modified material catalog.'
        );

        $kitItemsAfter = DB::table(
            $this->clinicTable('material_kit_items')
        )
            ->where('kit_id', $kitId)
            ->orderBy('id')
            ->get()
            ->map(fn ($row) => (array) $row)
            ->all();

        $this->assertSame(
            $kitItemsBefore,
            $kitItemsAfter,
            'Invoice operations modified kit composition.'
        );

        // Склад и финансы полностью неизменны
        $this->assertStockUnchanged($before);
    }

    public function test_draft_kit_invoice_allocates_cost_proportionally_to_component_quantities(): void
    {
        $this->createClinicContext([
            'invoice-incoming-create',
        ]);

        $payload = $this->createKitInvoicePayload();

        $kitId = $payload['rows'][0]['product_id'];

        $quantities = [1, 2, 3];

        // -----------------------------------------
        // 1. Настраиваем количество компонентов
        // -----------------------------------------

        foreach ($quantities as $index => $quantity) {

            $materialId = $payload['rows'][0]
            ['kit_items'][$index]['product_id'];

            // Обновляем состав тестового комплекта
            DB::table(
                $this->clinicTable('material_kit_items')
            )
                ->where('kit_id', $kitId)
                ->where('material_id', $materialId)
                ->update([
                    'quantity' => $quantity,
                    'updated_at' => now(),
                ]);

            // Обновляем данные запроса
            $payload['rows'][0]['kit_items'][$index]['quantity']
                = $quantity;

            $payload['rows'][0]['kit_items'][$index]['fact_qty']
                = $quantity;
        }

        $before = $this->stockSnapshot();

        // -----------------------------------------
        // 2. Создаём черновик
        // -----------------------------------------

        $invoice = $this->saveInvoice($payload);

        $this->assertSame('draft', $invoice->status);
        $this->assertSame('income', $invoice->document_type);

        $this->assertEquals(100, $invoice->net_amount);
        $this->assertEquals(0, $invoice->total_tax);
        $this->assertEquals(100, $invoice->total_amount);

        // -----------------------------------------
        // 3. Получаем позиции накладной
        // -----------------------------------------

        $items = DB::table(
            $this->clinicTable('invoice_items')
        )
            ->where('invoice_id', $invoice->id)
            ->orderBy('id')
            ->get();

        $this->assertCount(4, $items);

        $parents = $items->filter(
            fn ($item) => $item->parent_item_id === null
        );

        $this->assertCount(1, $parents);

        $parent = $parents->first();

        $this->assertTrue((bool) $parent->is_kit);
        $this->assertEquals($kitId, $parent->material_id);
        $this->assertEquals(1, $parent->qty);
        $this->assertEquals(100, $parent->total);

        $children = $items
            ->filter(fn ($item) => $item->parent_item_id !== null)
            ->keyBy('material_id');

        $this->assertCount(3, $children);

        // -----------------------------------------
        // 4. Ожидаемые результаты распределения
        // -----------------------------------------

        $expected = [
            [
                'quantity' => 1,
                'total' => '16.67',
                'price_per_unit' => '16.67000000',
                'cents' => 1667,
            ],
            [
                'quantity' => 2,
                'total' => '33.33',
                'price_per_unit' => '16.66500000',
                'cents' => 3333,
            ],
            [
                'quantity' => 3,
                'total' => '50.00',
                'price_per_unit' => '16.66666667',
                'cents' => 5000,
            ],
        ];

        $allocatedCents = 0;

        foreach ($expected as $index => $values) {

            $materialId = $payload['rows'][0]
            ['kit_items'][$index]['product_id'];

            $child = $children->get($materialId);

            $this->assertNotNull(
                $child,
                "Missing kit component {$materialId}."
            );

            $this->assertFalse((bool) $child->is_kit);

            $this->assertEquals(
                $parent->id,
                $child->parent_item_id
            );

            $this->assertEquals(
                $invoice->id,
                $child->invoice_id
            );

            $this->assertEquals(
                $values['quantity'],
                $child->qty
            );

            $this->assertEquals(
                $values['quantity'],
                $child->fact_qty
            );

            $this->assertEquals(1, $child->pack_qty);

            // Проверяем стоимость без преобразования во float
            $this->assertSame(
                $values['total'],
                (string) $child->price
            );

            $this->assertSame(
                $values['total'],
                (string) $child->total
            );

            // Проверяем точность себестоимости до 8 знаков
            $this->assertSame(
                $values['price_per_unit'],
                (string) $child->price_per_unit
            );

            // Переводим десятичную строку в целые копейки
            $actualCents = (int) str_replace(
                '.',
                '',
                (string) $child->total
            );

            $this->assertSame(
                $values['cents'],
                $actualCents
            );

            $allocatedCents += $actualCents;
        }

        // -----------------------------------------
        // 5. Проверяем отсутствие потерь
        // -----------------------------------------

        $this->assertSame(10000, $allocatedCents);

        $this->assertEquals(
            6,
            $children->sum('fact_qty')
        );

        // -----------------------------------------
        // 6. Склад и финансы неизменны
        // -----------------------------------------

        $this->assertDatabaseMissing(
            $this->clinicTable('store_batches'),
            ['invoice_id' => $invoice->id]
        );

        $this->assertDatabaseMissing(
            $this->clinicTable('supplier_movements'),
            [
                'document_type' => 'income',
                'document_id' => $invoice->id,
            ]
        );

        $this->assertStockUnchanged($before);
    }

    public function test_draft_invoice_cannot_be_deleted_without_permission(): void
    {
        $this->createClinicContext([
            'invoice-incoming-create',
        ]);

        $payload = $this->createInvoicePayload();

        $invoice = $this->saveInvoice($payload);

        $before = $this->stockSnapshot();

        // Попытка удаления без разрешения
        $response = $this->delete(
            route('invoice.incoming.destroy', [
                'id' => $invoice->id,
            ])
        );

        $response->assertForbidden();

        // Накладная должна остаться
        $this->assertDatabaseHas(
            $this->clinicTable('invoices'),
            [
                'id' => $invoice->id,
                'status' => 'draft',
            ]
        );

        // Позиции и расчёты должны сохраниться
        $this->assertDraftInvoice(
            $invoice,
            $payload,
            expectedTotal: 200,
            expectedPricePerUnit: 10
        );

        $this->assertStockUnchanged($before);
    }

    public function test_deleted_draft_invoice_cannot_be_deleted_again(): void
    {
        $this->createClinicContext([
            'invoice-incoming-create',
            'invoice-incoming-delete',
        ]);

        $payload = $this->createInvoicePayload();

        $invoice = $this->saveInvoice($payload);

        $before = $this->stockSnapshot();

        $url = route('invoice.incoming.destroy', [
            'id' => $invoice->id,
        ]);

        // Первое удаление
        $this->delete($url)
            ->assertRedirect(
                route('invoice.incoming.index')
            );

        // Повторное удаление
        $this->delete($url)
            ->assertNotFound();

        $this->assertDatabaseMissing(
            $this->clinicTable('invoices'),
            ['id' => $invoice->id]
        );

        $this->assertDatabaseMissing(
            $this->clinicTable('invoice_items'),
            ['invoice_id' => $invoice->id]
        );

        $this->assertStockUnchanged($before);
    }
}
