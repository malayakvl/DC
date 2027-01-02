<?php

declare(strict_types=1);

namespace App\Services\OutgoingInvoice;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

trait OutgoingInvoiceContext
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
                'Контекст клініки не відповідає видатковій накладній.'
            );
        }

        return $expectedSchema;
    }

    private function ensureTransaction(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException(
                'Операція видаткової накладної потребує транзакції.'
            );
        }
    }

    private function ensureStoreContext(
        int $clinicId,
        int $filialId,
        int $storeId,
        User $user,
        string $permission
    ): object {
        $this->ensureTransaction();
        $this->ensureClinicContext($clinicId);

        if ($filialId <= 0 || $storeId <= 0) {
            throw ValidationException::withMessages([
                'store_id' => 'Некоректні параметри складу.',
            ]);
        }

        $filialExists = DB::table('clinic_filials')
            ->where('id', $filialId)
            ->where('clinic_id', $clinicId)
            ->exists();

        if (!$filialExists) {
            throw ValidationException::withMessages([
                'filial_id' => 'Філіал не належить поточній клініці.',
            ]);
        }

        $store = DB::table('stores')
            ->where('id', $storeId)
            ->where('clinic_id', $clinicId)
            ->where('filial_id', $filialId)
            ->where('is_main', false)
            ->sharedLock()
            ->first();

        if (!$store) {
            throw ValidationException::withMessages([
                'store_id' =>
                    'Продаж дозволено лише зі складу поточного філіалу.',
            ]);
        }

        abort_unless(
            $user->canClinicFilial(
                $permission,
                $clinicId,
                $filialId
            ),
            403,
            'Недостатньо прав для роботи з видатковою накладною.'
        );

        return $store;
    }

    private function lockStore(
        string $schema,
        int $storeId
    ): void {
        $this->ensureTransaction();

        DB::selectOne(
            'SELECT core.lock_store(
                CAST(? AS text),
                CAST(? AS bigint)
            )',
            [$schema, $storeId]
        );
    }

    private function lockDraftInvoice(
        int $invoiceId,
        int $filialId
    ): object {
        $this->ensureTransaction();

        $invoice = DB::table('outgoing_invoices')
            ->where('id', $invoiceId)
            ->where('filial_id', $filialId)
            ->lockForUpdate()
            ->first();

        if (!$invoice) {
            throw ValidationException::withMessages([
                'invoice' => 'Видаткову накладну не знайдено.',
            ]);
        }

        if ($invoice->status !== 'draft') {
            throw ValidationException::withMessages([
                'invoice' =>
                    'Видаткову накладну проведено, оновлення заборонено.',
            ]);
        }

        return $invoice;
    }

    private function timestamp(): string
    {
        return DB::selectOne(
            'SELECT clock_timestamp()::timestamp AS value'
        )->value;
    }

    private function loadItems(
        int $invoiceId
    ): array {
        $this->ensureTransaction();

        return DB::table('outgoing_invoice_items')
            ->where('invoice_id', $invoiceId)
            ->orderBy('id')
            ->get()
            ->map(static fn ($item): array => [
                'invoice_item_id' => (int) $item->id,
                'material_id' => (int) $item->material_id,
                'unit_id' => (int) $item->unit_id,

                'qty' => (string) $item->qty,
                'fact_qty' => (string) $item->fact_qty,

                'price' => (string) $item->price,
                'discount_amount' => (string) $item->discount_amount,

                'net_amount' => (string) $item->net_amount,
                'tax_amount' => (string) $item->tax_amount,
                'total' => (string) $item->total,

                'cost_amount' => (string) $item->cost_amount,
            ])
            ->values()
            ->all();
    }

    private function ensureNoStockEffects(
        int $invoiceId
    ): void {
        $this->ensureTransaction();

        $hasMovements = DB::table('store_movements')
            ->where('document_type', 'outgoing_invoice')
            ->where('document_id', $invoiceId)
            ->exists();

        $hasAllocations = DB::table(
            'outgoing_invoice_item_batches as b'
        )
            ->join(
                'outgoing_invoice_items as i',
                'i.id',
                '=',
                'b.invoice_item_id'
            )
            ->where('i.invoice_id', $invoiceId)
            ->exists();

        if ($hasMovements || $hasAllocations) {
            throw ValidationException::withMessages([
                'invoice' =>
                    'Чернетка містить складські операції. Зміни заборонено.',
            ]);
        }
    }
}
