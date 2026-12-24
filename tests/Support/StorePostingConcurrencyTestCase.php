<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

abstract class StorePostingConcurrencyTestCase
    extends StoreMaterialSettingConcurrencyTestCase
{
    protected array $postingFixture = [];

    protected function createPostingFixture(): array
    {
        $fixture = $this->createFixture();

        $this->postingFixture = DB::transaction(
            function () use ($fixture): array {
                $token = Str::uuid()->toString();

                $materialId = $fixture['automatic_id'];

                $material = DB::table(
                    $this->clinicTable('materials')
                )->where('id', $materialId)->sole();

                $patientId = DB::table(
                    $this->clinicTable('patients')
                )->insertGetId([
                    'user_id' => $fixture['user_id'],
                    'registered_at' => now()->toDateString(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $pricingId = DB::table(
                    $this->clinicTable('pricings')
                )->insertGetId([
                    'name' => "Race Service {$token}",
                    'price' => 150,
                    'total_price' => 160,
                    'duration' => 30,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                DB::table(
                    $this->clinicTable('pricing_items')
                )->insert([
                    'pricing_id' => $pricingId,
                    'material_id' => $materialId,
                    'quantity' => 1,
                    'unit_id' => $material->weightunit_id,
                    'price' => 10,
                    'base_price' => 10,
                    'total' => 10,
                    'mark_up' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $actId = DB::table(
                    $this->clinicTable('acts')
                )->insertGetId([
                    'filial_id' => $fixture['filial_id'],
                    'act_number' => 'RACE-' . Str::random(12),
                    'act_date' => now(),
                    'patient_id' => $patientId,
                    'doctor_id' => $fixture['user_id'],
                    'visit_id' => null,
                    'total_amount' => 0,
                    'status' => 'draft',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $currencyId = DB::table(
                    $this->clinicTable('currencies')
                )->where('name', 'UAH')->value('id');

                $taxId = DB::table(
                    $this->clinicTable('taxes')
                )->where('rate', 0)->value('id');

                $invoiceNumber = "TEST-POST-{$token}";

                $payload = [
                    'invoice_number' => $invoiceNumber,
                    'invoice_date' => now()->toDateString(),
                    'supplier_id' => $fixture['supplier_id'],
                    'customer_id' => $fixture['user_id'],
                    'store_id' => $fixture['store_id'],
                    'currency_id' => $currencyId,
                    'tax_id' => $taxId,
                    'status' => 'draft',
                    'total_amount' => 200,
                    'rows' => [
                        [
                            'product_id' => $materialId,
                            'unit_id' => $material->unit_id,
                            'fact_unit_id' => $material->weightunit_id,
                            'quantity' => 2,
                            'fact_qty' => 20,
                            'pack_qty' => 10,
                            'price' => 200,
                            'total' => 200,
                            'is_kit' => false,
                        ],
                    ],
                ];

                $this->post(
                    route('invoice.incoming.updated'),
                    $payload
                )
                    ->assertSessionHasNoErrors()
                    ->assertRedirect(
                        route('invoice.incoming.index')
                    );

                $invoice = DB::table(
                    $this->clinicTable('invoices')
                )->where(
                    'invoice_number',
                    $invoiceNumber
                )->sole();

                $this->assertSame('draft', $invoice->status);

                return [
                    'act_id' => (int) $actId,
                    'patient_id' => (int) $patientId,
                    'pricing_id' => (int) $pricingId,
                    'material_id' => (int) $materialId,
                    'invoice_id' => (int) $invoice->id,
                    'invoice_payload' => $payload,
                    'rows' => [
                        [
                            'row_id' => 'race-posting',
                            'pricing_id' => $pricingId,
                            'quantity' => '1',
                            'components' => [
                                [
                                    'material_id' => $materialId,
                                    'quantity' => '1.0000',
                                    'mark_up' => '0.0000',
                                ],
                            ],
                        ],
                    ],
                ];
            }
        );

        return array_merge(
            $fixture,
            $this->postingFixture
        );
    }

    protected function cleanupPostingFixture(): void
    {
        if ($this->postingFixture === []) {
            return;
        }

        $this->assertSame(
            'dentalcare_concurrency_test',
            DB::selectOne(
                'SELECT current_database() AS name'
            )->name
        );

        $this->assertSame(0, DB::transactionLevel());

        $data = $this->postingFixture;

        DB::transaction(function () use ($data): void {
            $financialIds = DB::table(
                $this->clinicTable('act_service_financials')
            )->where('act_id', $data['act_id'])
                ->pluck('id');

            DB::table(
                $this->clinicTable('act_material_financials')
            )->whereIn(
                'act_service_financial_id',
                $financialIds
            )->delete();

            DB::table(
                $this->clinicTable('act_service_financials')
            )->where('act_id', $data['act_id'])->delete();

            DB::table(
                $this->clinicTable('store_movements')
            )->where('document_type', 'act')
                ->where('document_id', $data['act_id'])
                ->delete();

            DB::table(
                $this->clinicTable('act_items')
            )->where('act_id', $data['act_id'])->delete();

            DB::table(
                $this->clinicTable('acts')
            )->where('id', $data['act_id'])->delete();

            DB::table(
                $this->clinicTable('store_movements')
            )->where('document_type', 'income')
                ->where('document_id', $data['invoice_id'])
                ->delete();

            DB::table(
                $this->clinicTable('store_batches')
            )->where('invoice_id', $data['invoice_id'])
                ->delete();

            DB::table(
                $this->clinicTable('supplier_movements')
            )->where('document_type', 'income')
                ->where('document_id', $data['invoice_id'])
                ->delete();

            DB::table(
                $this->clinicTable('invoice_items')
            )->where('invoice_id', $data['invoice_id'])
                ->delete();

            DB::table(
                $this->clinicTable('invoices')
            )->where('id', $data['invoice_id'])->delete();

            DB::table(
                $this->clinicTable('pricing_items')
            )->where('pricing_id', $data['pricing_id'])
                ->delete();

            DB::table(
                $this->clinicTable('pricings')
            )->where('id', $data['pricing_id'])->delete();

            DB::table(
                $this->clinicTable('patients')
            )->where('id', $data['patient_id'])->delete();
        });

        $this->postingFixture = [];
    }

    protected function tearDown(): void
    {
        try {
            $this->cleanupPostingFixture();
        } finally {
            parent::tearDown();
        }
    }
}