<?php

declare(strict_types=1);

namespace App\Services\OutgoingInvoice;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class OutgoingInvoiceDraftService
{
    use OutgoingInvoiceContext;

    public function __construct(
        private readonly OutgoingInvoiceCalculationService $calculationService
    ) {
    }

    public function create(
        int $clinicId,
        int $filialId,
        User $user,
        array $data
    ): int {
        return DB::transaction(function () use (
            $clinicId,
            $filialId,
            $user,
            $data
        ): int {
            $schema = $this->ensureClinicContext($clinicId);

            $storeId = $this->positiveId(
                $data['store_id'] ?? null,
                'store_id'
            );

            $this->ensureStoreContext(
                $clinicId,
                $filialId,
                $storeId,
                $user,
                'invoice-outgoing-create'
            );

            $prepared = $this->prepare($data);
            $now = $this->timestamp();

            $id = (int) DB::selectOne(
                "SELECT nextval(
                    pg_get_serial_sequence(?, 'id')::regclass
                ) AS id",
                ["{$schema}.outgoing_invoices"]
            )->id;

            $number = date(
                    'dmy',
                    strtotime($prepared['header']['invoice_date'])
                ) . '-' . str_pad(
                    (string) $id,
                    7,
                    '0',
                    STR_PAD_LEFT
                );

            DB::table('outgoing_invoices')->insert(
                array_merge($prepared['header'], [
                    'id' => $id,
                    'filial_id' => $filialId,
                    'invoice_number' => $number,
                    'status' => 'draft',
                    'cost_amount' => '0.00',
                    'created_by' => $user->id,
                    'posted_by' => null,
                    'posted_at' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])
            );

            $this->saveItems(
                $id,
                $prepared['items'],
                $now
            );

            return $id;
        });
    }

    public function update(
        int $clinicId,
        int $filialId,
        int $invoiceId,
        User $user,
        array $data
    ): int {
        return DB::transaction(function () use (
            $clinicId,
            $filialId,
            $invoiceId,
            $user,
            $data
        ): int {
            $this->ensureClinicContext($clinicId);

            $this->authorize(
                $clinicId,
                $filialId,
                $user,
                'invoice-outgoing-edit'
            );

            $invoice = $this->lockDraftInvoice(
                $invoiceId,
                $filialId
            );

            $this->ensureStoreContext(
                $clinicId,
                $filialId,
                (int) $invoice->store_id,
                $user,
                'invoice-outgoing-edit'
            );

            $storeId = $this->positiveId(
                $data['store_id'] ?? null,
                'store_id'
            );

            $this->ensureStoreContext(
                $clinicId,
                $filialId,
                $storeId,
                $user,
                'invoice-outgoing-edit'
            );

            $this->ensureNoStockEffects($invoiceId);

            $prepared = $this->prepare($data);
            $now = $this->timestamp();

            DB::table('outgoing_invoices')
                ->where('id', $invoiceId)
                ->update(array_merge(
                    $prepared['header'],
                    [
                        'cost_amount' => '0.00',
                        'updated_at' => $now,
                    ]
                ));

            DB::table('outgoing_invoice_items')
                ->where('invoice_id', $invoiceId)
                ->delete();

            $this->saveItems(
                $invoiceId,
                $prepared['items'],
                $now
            );

            return $invoiceId;
        });
    }

    public function delete(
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
            $this->ensureClinicContext($clinicId);

            $this->authorize(
                $clinicId,
                $filialId,
                $user,
                'invoice-outgoing-delete'
            );

            $invoice = $this->lockDraftInvoice(
                $invoiceId,
                $filialId
            );

            $this->ensureStoreContext(
                $clinicId,
                $filialId,
                (int) $invoice->store_id,
                $user,
                'invoice-outgoing-delete'
            );

            $this->ensureNoStockEffects($invoiceId);

            DB::table('outgoing_invoice_items')
                ->where('invoice_id', $invoiceId)
                ->delete();

            DB::table('outgoing_invoices')
                ->where('id', $invoiceId)
                ->delete();
        });
    }

    /**
     * Попередній розрахунок збереженої чернетки.
     * Не створює складських рухів або алокацій.
     */
    public function preview(
        int $clinicId,
        int $filialId,
        int $invoiceId,
        User $user
    ): array {
        return DB::transaction(function () use (
            $clinicId,
            $filialId,
            $invoiceId,
            $user
        ): array {
            $schema = $this->ensureClinicContext($clinicId);

            $this->authorize(
                $clinicId,
                $filialId,
                $user,
                'invoice-outgoing-edit'
            );

            $invoice = $this->lockDraftInvoice(
                $invoiceId,
                $filialId
            );

            $storeId = (int) $invoice->store_id;

            $this->ensureStoreContext(
                $clinicId,
                $filialId,
                $storeId,
                $user,
                'invoice-outgoing-edit'
            );

            $this->ensureNoStockEffects($invoiceId);

            $this->lockStore(
                $schema,
                $storeId
            );

            return $this->calculationService->calculateStock(
                $storeId,
                $this->loadItems($invoiceId),
                (string) $invoice->tax_rate,
                substr((string) $invoice->invoice_date, 0, 10),
                true
            );
        });
    }

    /**
     * Підготовка чернетки без складської калькуляції.
     */
    private function prepare(array $data): array
    {
        $storeId = $this->positiveId(
            $data['store_id'] ?? null,
            'store_id'
        );

        $currencyId = $this->resolveCurrency(
            $data['currency_id'] ?? null
        );

        $patientId = $this->resolvePatient(
            $data['patient_id'] ?? null
        );

        $tax = $this->resolveTax(
            $data['tax_id'] ?? null
        );

        $invoiceDate = $this->validateDate(
            $data['invoice_date'] ?? null
        );

        $items = $data['items'] ?? [];

        if (!is_array($items) || !array_is_list($items)) {
            $this->fail(
                'items',
                'Некоректний список позицій.'
            );
        }

        $comment = $data['comment'] ?? null;

        if ($comment !== null && !is_string($comment)) {
            $this->fail(
                'comment',
                'Некоректний коментар.'
            );
        }

        $financial = $this->calculationService->calculate(
            $items,
            (string) $tax->rate
        );

        $validatedItems =
            $this->calculationService->validateRetailItems(
                $financial['items']
            );

        return [
            'header' => [
                'store_id' => $storeId,
                'patient_id' => $patientId,
                'currency_id' => $currencyId,
                'tax_id' => (int) $tax->id,
                'tax_rate' => $financial['tax_rate'],
                'invoice_date' => $invoiceDate,

                'total_net' => $financial['total_net'],
                'total_tax' => $financial['total_tax'],
                'total_amount' => $financial['total_amount'],

                'comment' => $comment,
            ],

            'items' => $validatedItems,
        ];
    }

    private function saveItems(
        int $invoiceId,
        array $items,
        string $now
    ): void {
        $this->ensureTransaction();

        foreach ($items as $item) {
            DB::table('outgoing_invoice_items')->insert([
                'invoice_id' => $invoiceId,
                'material_id' => $item['material_id'],
                'unit_id' => $item['unit_id'],

                'qty' => '0.0000',
                'fact_qty' => $item['fact_qty'],

                'price' => $item['price'],
                'discount_amount' => $item['discount_amount'],

                'net_amount' => $item['net_amount'],
                'tax_amount' => $item['tax_amount'],
                'total' => $item['total'],

                'cost_amount' => '0.00',

                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    private function resolveCurrency(mixed $value): int
    {
        $currencyIds = DB::table('currencies')
            ->where('name', 'UAH')
            ->sharedLock()
            ->pluck('id');

        if ($currencyIds->count() !== 1) {
            $this->fail(
                'currency_id',
                'У довіднику повинна бути одна валюта UAH.'
            );
        }

        $currencyId = (int) $currencyIds->first();

        if ($value !== null) {
            $requestedId = $this->positiveId(
                $value,
                'currency_id'
            );

            if ($requestedId !== $currencyId) {
                $this->fail(
                    'currency_id',
                    'Роздрібний продаж дозволено лише у гривні.'
                );
            }
        }

        return $currencyId;
    }

    private function resolvePatient(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $patientId = $this->positiveId(
            $value,
            'patient_id'
        );

        $patient = DB::table('patients')
            ->where('id', $patientId)
            ->sharedLock()
            ->first(['id']);

        if (!$patient) {
            $this->fail(
                'patient_id',
                'Пацієнта не знайдено.'
            );
        }

        return $patientId;
    }

    private function resolveTax(mixed $value): object
    {
        $taxId = $this->positiveId(
            $value,
            'tax_id'
        );

        $tax = DB::table('taxes')
            ->where('id', $taxId)
            ->sharedLock()
            ->first([
                'id',
                'rate',
            ]);

        if (!$tax) {
            $this->fail(
                'tax_id',
                'Ставку ПДВ не знайдено.'
            );
        }

        return $tax;
    }

    private function validateDate(mixed $value): string
    {
        if (
            !is_string($value)
            || !preg_match(
                '/^\d{4}-\d{2}-\d{2}$/D',
                $value
            )
            || !checkdate(
                (int) substr($value, 5, 2),
                (int) substr($value, 8, 2),
                (int) substr($value, 0, 4)
            )
        ) {
            $this->fail(
                'invoice_date',
                'Некоректна дата накладної.'
            );
        }

        return $value;
    }

    private function positiveId(
        mixed $value,
        string $field
    ): int {
        $id = (
            is_int($value) || is_string($value)
        )
            ? filter_var($value, FILTER_VALIDATE_INT)
            : false;

        if ($id === false || $id <= 0) {
            $this->fail(
                $field,
                'Некоректний ідентифікатор.'
            );
        }

        return (int) $id;
    }

    private function authorize(
        int $clinicId,
        int $filialId,
        User $user,
        string $permission
    ): void {
        abort_unless(
            $user->canClinicFilial(
                $permission,
                $clinicId,
                $filialId
            ),
            403,
            'Недостатньо прав для роботи з видатковою накладною.'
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
