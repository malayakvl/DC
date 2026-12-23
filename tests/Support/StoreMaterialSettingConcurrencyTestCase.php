<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

abstract class StoreMaterialSettingConcurrencyTestCase
    extends ConcurrencyTestCase
{
    protected int $clinicId = 1;

    protected array $fixture = [];

    protected function clinicTable(string $table): string
    {
        return "clinic_{$this->clinicId}.{$table}";
    }

    protected function createFixture(): array
    {
        $this->assertSame(0, DB::transactionLevel());
        $this->assertSame([], $this->fixture);

        $data = DB::transaction(function () {
            $token = Str::uuid()->toString();

            $userId = DB::table('core.users')->insertGetId([
                'name' => 'Concurrency Employee',
                'first_name' => 'Concurrency',
                'last_name' => 'Employee',
                'email' => "race-{$token}@example.test",
                'password' => Hash::make(Str::random(32)),
                'locale' => 'uk',
                'email_verified_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('core.clinic_user')->insert([
                'clinic_id' => $this->clinicId,
                'user_id' => $userId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $filialId = DB::table(
                $this->clinicTable('clinic_filials')
            )->insertGetId([
                'name' => "Race Filial {$token}",
                'clinic_id' => $this->clinicId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $roleId = DB::table(
                $this->clinicTable('roles')
            )->insertGetId([
                'name' => "race-role-{$token}",
                'guard_name' => 'web',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ([
                         'invoice-incoming-create',
                         'invoice-incoming-edit',
                         'report-view',
                         'store-view',
                         'store-edit',
                     ] as $permission) {
                $permissionId = DB::table(
                    $this->clinicTable('permissions')
                )
                    ->where('name', $permission)
                    ->where('guard_name', 'web')
                    ->value('id');

                $this->assertNotNull(
                    $permissionId,
                    "Permission not found: {$permission}"
                );

                DB::table(
                    $this->clinicTable('role_has_permissions')
                )->insert([
                    'permission_id' => $permissionId,
                    'role_id' => $roleId,
                ]);
            }

            DB::table(
                $this->clinicTable('clinic_filial_user')
            )->insert([
                'clinic_id' => $this->clinicId,
                'filial_id' => $filialId,
                'user_id' => $userId,
                'role_id' => $roleId,
                'in_scheduler' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->actingAs(
                User::findOrFail($userId),
                'web'
            )->withSession([
                'clinic_id' => $this->clinicId,
                'filial_id' => $filialId,
            ]);

            $template = DB::table(
                $this->clinicTable('materials')
            )->orderBy('id')->first();

            $this->assertNotNull($template);

            $packUnitId = DB::table(
                $this->clinicTable('units')
            )->orderBy('id')->value('id');

            $factUnitId = DB::table(
                $this->clinicTable('units')
            )
                ->where('id', '!=', $packUnitId)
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
            $this->assertNotNull($currencyId);
            $this->assertNotNull($taxId);

            $storeId = DB::table(
                $this->clinicTable('stores')
            )->insertGetId([
                'name' => "Race Store {$token}",
                'clinic_id' => $this->clinicId,
                'filial_id' => $filialId,
                'user_id' => $userId,
                'is_main' => true,
            ]);

            $supplierId = DB::table(
                $this->clinicTable('suppliers')
            )->insertGetId([
                'name' => "Race Supplier {$token}",
            ]);

            $materials = [];
            $rows = [];

            foreach ([
                         'automatic',
                         'custom',
                         'excluded',
                     ] as $mode) {
                $instrument = $mode === 'excluded';

                $materialId = DB::table(
                    $this->clinicTable('materials')
                )->insertGetId([
                    'name' => "Race {$mode} {$token}",
                    'category_id' => $template->category_id,
                    'producer_id' => $template->producer_id,
                    'unit_id' => $packUnitId,
                    'weight' => $instrument ? 3 : 10,
                    'weightunit_id' => $factUnitId,
                    'price' => 0,
                    'retail_price' => 0,
                    'price_per_unit' => 0,
                    'percent' => 0,
                    'is_instrument' => $instrument,
                    'expected_uses' => $instrument ? 20 : null,
                    'is_kit' => false,
                ]);

                $materials[$mode] = (int) $materialId;

                $rows[] = [
                    'product_id' => $materialId,
                    'unit_id' => $packUnitId,
                    'fact_unit_id' => $factUnitId,
                    'quantity' => $instrument ? 1 : 2,
                    'fact_qty' => $instrument ? 3 : 20,
                    'pack_qty' => $instrument ? 3 : 10,
                    'price' => $instrument ? 100 : 200,
                    'total' => 999,
                    'is_kit' => false,
                ];
            }

            $invoiceNumber = "TEST-RACE-{$token}";

            $this->post(
                route('invoice.incoming.updated'),
                [
                    'invoice_number' => $invoiceNumber,
                    'invoice_date' => now()->toDateString(),
                    'supplier_id' => $supplierId,
                    'customer_id' => $userId,
                    'store_id' => $storeId,
                    'currency_id' => $currencyId,
                    'tax_id' => $taxId,
                    'status' => 'posted',
                    'total_amount' => 999,
                    'rows' => $rows,
                ]
            )
                ->assertSessionHasNoErrors()
                ->assertRedirect(
                    route('invoice.incoming.index')
                );

            $invoice = DB::table(
                $this->clinicTable('invoices')
            )
                ->where('invoice_number', $invoiceNumber)
                ->sole();

            $this->assertSame('posted', $invoice->status);

            foreach ($materials as $materialId) {
                $this->assertTrue(
                    DB::table(
                        $this->clinicTable('store_movements')
                    )
                        ->where('store_id', $storeId)
                        ->where('material_id', $materialId)
                        ->where('direction', 1)
                        ->exists()
                );
            }

            $this->postJson(
                route('store.material-settings.save'),
                [
                    'store_id' => $storeId,
                    'material_id' => $materials['custom'],
                    'min_qty' => '1.0000',
                    'min_fact_qty' => '5.5000',
                    'min_uses_left' => null,
                    'is_monitored' => true,
                    'analysis_days' => 60,
                    'lead_time_days' => 14,
                    'safety_days' => 5,
                ]
            )->assertOk();

            $this->postJson(
                route('store.material-settings.save'),
                [
                    'store_id' => $storeId,
                    'material_id' => $materials['excluded'],
                    'min_qty' => null,
                    'min_fact_qty' => null,
                    'min_uses_left' => '5.0000',
                    'is_monitored' => false,
                    'analysis_days' => 90,
                    'lead_time_days' => 21,
                    'safety_days' => 10,
                ]
            )->assertOk();

            return [
                'clinic_id' => $this->clinicId,
                'user_id' => (int) $userId,
                'filial_id' => (int) $filialId,
                'role_id' => (int) $roleId,
                'store_id' => (int) $storeId,
                'supplier_id' => (int) $supplierId,
                'invoice_id' => (int) $invoice->id,
                'material_ids' => array_values($materials),
                'automatic_id' => $materials['automatic'],
                'custom_id' => $materials['custom'],
                'excluded_id' => $materials['excluded'],
            ];
        });

        $this->fixture = $data;

        $this->assertSame(0, DB::transactionLevel());

        return $this->fixture;
    }

    protected function settingsQuery(int $materialId)
    {
        return DB::table(
            $this->clinicTable('store_material_settings')
        )
            ->where('store_id', $this->fixture['store_id'])
            ->where('material_id', $materialId);
    }

    protected function inventorySnapshot(): array
    {
        $tables = [
            'store_batches' => ['id'],
            'store_movements' => ['id'],
            'store_balances' => ['store_id', 'material_id'],
            'supplier_movements' => ['id'],
            'act_material_financials' => ['id'],
            'act_service_financials' => ['id'],
            'invoices' => ['id'],
            'invoice_items' => ['id'],
        ];

        $snapshot = [];

        foreach ($tables as $table => $columns) {
            $query = DB::table($this->clinicTable($table));

            foreach ($columns as $column) {
                $query->orderBy($column);
            }

            $snapshot[$table] = $query->get()
                ->map(fn ($row) => (array) $row)
                ->all();
        }

        return $snapshot;
    }

    protected function cleanupFixture(): void
    {
        if ($this->fixture === []) {
            return;
        }

        if (
            !app()->environment('testing')
            || DB::selectOne(
                'SELECT current_database() AS name'
            )->name !== 'dentalcare_concurrency_test'
        ) {
            throw new \RuntimeException('Unsafe fixture cleanup.');
        }

        $this->assertSame(0, DB::transactionLevel());

        $data = $this->fixture;

        DB::transaction(function () use ($data) {
            foreach ([
                         'store_material_settings',
                         'store_movements',
                         'store_batches',
                         'store_balances',
                     ] as $table) {
                DB::table($this->clinicTable($table))
                    ->where('store_id', $data['store_id'])
                    ->whereIn(
                        'material_id',
                        $data['material_ids']
                    )
                    ->delete();
            }

            DB::table(
                $this->clinicTable('supplier_movements')
            )
                ->where('supplier_id', $data['supplier_id'])
                ->where('document_type', 'income')
                ->where('document_id', $data['invoice_id'])
                ->delete();

            DB::table($this->clinicTable('invoice_items'))
                ->where('invoice_id', $data['invoice_id'])
                ->delete();

            DB::table($this->clinicTable('invoices'))
                ->where('id', $data['invoice_id'])
                ->where('store_id', $data['store_id'])
                ->delete();

            DB::table($this->clinicTable('stores'))
                ->where('id', $data['store_id'])
                ->delete();

            DB::table($this->clinicTable('materials'))
                ->whereIn('id', $data['material_ids'])
                ->delete();

            DB::table($this->clinicTable('suppliers'))
                ->where('id', $data['supplier_id'])
                ->delete();

            DB::table($this->clinicTable('clinic_filial_user'))
                ->where('user_id', $data['user_id'])
                ->where('filial_id', $data['filial_id'])
                ->delete();

            DB::table($this->clinicTable('role_has_permissions'))
                ->where('role_id', $data['role_id'])
                ->delete();

            DB::table($this->clinicTable('roles'))
                ->where('id', $data['role_id'])
                ->delete();

            DB::table($this->clinicTable('clinic_filials'))
                ->where('id', $data['filial_id'])
                ->delete();

            DB::table('core.clinic_user')
                ->where('user_id', $data['user_id'])
                ->where('clinic_id', $data['clinic_id'])
                ->delete();

            DB::table('core.users')
                ->where('id', $data['user_id'])
                ->delete();
        });

        $this->fixture = [];
    }

    protected function tearDown(): void
    {
        try {
            $this->cleanupFixture();
        } finally {
            parent::tearDown();
        }
    }
}
