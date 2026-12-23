<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\StoreReportTestCase;

class StoreMaterialSettingAccessTest extends StoreReportTestCase
{
    private array $receiptPayload = [];

    private function fixture(array $permissions): array
    {
        $setupPermissions = [
            'invoice-incoming-create',
            'invoice-incoming-edit',
        ];

        $this->createClinicContext(
            array_unique(array_merge(
                $permissions,
                $setupPermissions
            ))
        );

        $this->receiptPayload = $this->createInvoicePayload();
        $this->receiptPayload['status'] = 'posted';

        $invoice = $this->saveInvoice($this->receiptPayload);

        $this->assertSame('posted', $invoice->status);

        $this->restoreTestPermissions($permissions);

        return [
            'store_id' => (int) $this->receiptPayload['store_id'],
            'material_id' => (int) $this->receiptPayload['rows'][0]['product_id'],
            'min_qty' => '1.0000',
            'min_fact_qty' => '5.5000',
            'min_uses_left' => null,
            'is_monitored' => true,
            'analysis_days' => 30,
            'lead_time_days' => 7,
            'safety_days' => 3,
        ];
    }

    private function postReceiptToStore(int $storeId): void
    {
        $store = DB::table(
            $this->clinicTable('stores')
        )
            ->where('id', $storeId)
            ->where('clinic_id', $this->clinicId)
            ->sole();

        $targetFilialId = (int) $store->filial_id;

        $originalPermissions = DB::table(
            $this->clinicTable('role_has_permissions') . ' as rhp'
        )
            ->join(
                $this->clinicTable('permissions') . ' as p',
                'p.id',
                '=',
                'rhp.permission_id'
            )
            ->where('rhp.role_id', $this->roleId)
            ->pluck('p.name')
            ->all();

        $setupPermissions = [
            'invoice-incoming-create',
            'invoice-incoming-edit',
        ];

        foreach ($setupPermissions as $permission) {
            $permissionId = DB::table(
                $this->clinicTable('permissions')
            )
                ->where('name', $permission)
                ->where('guard_name', 'web')
                ->value('id');

            $this->assertNotNull($permissionId);

            DB::table(
                $this->clinicTable('role_has_permissions')
            )->insertOrIgnore([
                'permission_id' => $permissionId,
                'role_id' => $this->roleId,
            ]);
        }

        $temporaryMembership = $targetFilialId !== $this->filialId;

        $membership = [
            'clinic_id' => $this->clinicId,
            'filial_id' => $targetFilialId,
            'user_id' => $this->clinicUser->id,
            'role_id' => $this->roleId,
        ];

        if ($temporaryMembership) {
            DB::table(
                $this->clinicTable('clinic_filial_user')
            )->insert(array_merge($membership, [
                'in_scheduler' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]));
        }

        try {
            $this->withSession([
                'clinic_id' => $this->clinicId,
                'filial_id' => $targetFilialId,
            ]);

            $payload = array_replace($this->receiptPayload, [
                'invoice_number' => 'TEST-' . Str::uuid(),
                'store_id' => $storeId,
                'status' => 'posted',
            ]);

            $invoice = $this->saveInvoice($payload);

            $this->assertSame('posted', $invoice->status);
            $this->assertEquals($storeId, $invoice->store_id);
            $this->assertEquals($targetFilialId, $invoice->filial_id);

            $this->assertTrue(
                DB::table($this->clinicTable('store_movements'))
                    ->where('store_id', $storeId)
                    ->where(
                        'material_id',
                        $payload['rows'][0]['product_id']
                    )
                    ->where('direction', 1)
                    ->exists()
            );
        } finally {
            if ($temporaryMembership) {
                DB::table(
                    $this->clinicTable('clinic_filial_user')
                )
                    ->where($membership)
                    ->delete();
            }

            $this->withSession([
                'clinic_id' => $this->clinicId,
                'filial_id' => $this->filialId,
            ]);

            $this->restoreTestPermissions($originalPermissions);
        }
    }

    private function restoreTestPermissions(
        array $permissions
    ): void {
        $permissionIds = DB::table(
            $this->clinicTable('permissions')
        )
            ->where('guard_name', 'web')
            ->whereIn('name', $permissions)
            ->pluck('id')
            ->all();

        DB::table(
            $this->clinicTable('role_has_permissions')
        )
            ->where('role_id', $this->roleId)
            ->whereNotIn('permission_id', $permissionIds)
            ->delete();

        $actualPermissions = DB::table(
            $this->clinicTable('role_has_permissions') . ' as rhp'
        )
            ->join(
                $this->clinicTable('permissions') . ' as p',
                'p.id',
                '=',
                'rhp.permission_id'
            )
            ->where('rhp.role_id', $this->roleId)
            ->pluck('p.name')
            ->all();

        $this->assertEqualsCanonicalizing(
            array_values(array_unique($permissions)),
            $actualPermissions,
            'Unexpected permissions in access test.'
        );
    }

    private function settingsQuery(array $data)
    {
        return DB::table(
            $this->clinicTable('store_material_settings')
        )
            ->where('store_id', $data['store_id'])
            ->where('material_id', $data['material_id']);
    }

    private function seedSettings(array $data): void
    {
        DB::table(
            $this->clinicTable('store_material_settings')
        )->insert(array_merge($data, [
            'created_at' => now(),
            'updated_at' => now(),
        ]));
    }

    private function snapshot(): array
    {
        return [
            'settings' => DB::table(
                $this->clinicTable('store_material_settings')
            )
                ->orderBy('id')
                ->get()
                ->toArray(),

            'stock' => $this->stockSnapshot(),

            'act_material_financials' => DB::table(
                $this->clinicTable('act_material_financials')
            )
                ->orderBy('id')
                ->get()
                ->toArray(),

            'act_service_financials' => DB::table(
                $this->clinicTable('act_service_financials')
            )
                ->orderBy('id')
                ->get()
                ->toArray(),
        ];
    }

    private function indexUrl(array $data): string
    {
        return route('store.material-settings.index', [
            'storeId' => $data['store_id'],
        ]);
    }

    private function destroyUrl(array $data): string
    {
        return route('store.material-settings.destroy', [
            'storeId' => $data['store_id'],
            'materialId' => $data['material_id'],
        ]);
    }

    private function saveUrl(): string
    {
        return route('store.material-settings.save');
    }

    private function createStore(int $filialId): int
    {
        return (int) DB::table(
            $this->clinicTable('stores')
        )->insertGetId([
            'name' => 'Test Store ' . Str::uuid(),
            'clinic_id' => $this->clinicId,
            'filial_id' => $filialId,
            'user_id' => $this->clinicUser->id,
            'is_main' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createForeignFilial(): int
    {
        return (int) DB::table(
            $this->clinicTable('clinic_filials')
        )->insertGetId([
            'name' => 'Foreign Filial ' . Str::uuid(),
            'clinic_id' => $this->clinicId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function makeClinicOwner(): void
    {
        DB::table('core.clinics')
            ->where('id', $this->clinicId)
            ->update([
                'user_id' => $this->clinicUser->id,
            ]);
    }

    private function assertAllOperationsForbidden(
        array $data
    ): void {
        $before = $this->snapshot();

        $this->getJson(
            $this->indexUrl($data)
        )->assertForbidden();

        $this->postJson(
            $this->saveUrl(),
            array_replace($data, [
                'min_qty' => '99.0000',
            ])
        )->assertForbidden();

        $this->deleteJson(
            $this->destroyUrl($data)
        )->assertForbidden();

        $this->assertEquals(
            $before,
            $this->snapshot(),
            'Forbidden request changed database state.'
        );
    }

    public function test_guest_cannot_access_settings(): void
    {
        $data = $this->fixture([
            'report-view',
            'store-view',
            'store-edit',
        ]);

        $this->seedSettings($data);

        $before = $this->snapshot();

        $this->app['auth']->guard('web')->logout();

        $this->getJson(
            $this->indexUrl($data)
        )->assertUnauthorized();

        $this->postJson(
            $this->saveUrl(),
            $data
        )->assertUnauthorized();

        $this->deleteJson(
            $this->destroyUrl($data)
        )->assertUnauthorized();

        $this->assertEquals(
            $before,
            $this->snapshot()
        );
    }

    public function test_read_only_employee_can_view_but_cannot_modify(): void
    {
        $data = $this->fixture([
            'report-view',
            'store-view',
        ]);

        $this->seedSettings($data);

        $before = $this->snapshot();

        $this->getJson(
            $this->indexUrl($data)
        )
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->postJson(
            $this->saveUrl(),
            array_replace($data, [
                'min_qty' => '99.0000',
            ])
        )->assertForbidden();

        $this->deleteJson(
            $this->destroyUrl($data)
        )->assertForbidden();

        $this->assertEquals(
            $before,
            $this->snapshot()
        );
    }

    public static function insufficientPermissions(): array
    {
        return [
            'no permissions' => [
                [],
            ],

            'report only' => [
                ['report-view'],
            ],

            'store only' => [
                ['store-view'],
            ],

            'edit only' => [
                ['store-edit'],
            ],

            'no report permission' => [
                ['store-view', 'store-edit'],
            ],

            'no store view permission' => [
                ['report-view', 'store-edit'],
            ],

            'store all without report permission' => [
                ['store-all'],
            ],
        ];
    }

    #[DataProvider('insufficientPermissions')]
    public function test_insufficient_permissions_are_rejected(
        array $permissions
    ): void {
        $data = $this->fixture($permissions);

        $this->seedSettings($data);

        $this->assertAllOperationsForbidden($data);
    }

    public static function allowedPermissions(): array
    {
        return [
            'explicit permissions' => [
                ['report-view', 'store-view', 'store-edit'],
            ],

            'store all' => [
                ['report-view', 'store-all'],
            ],

            'report all' => [
                ['report-all', 'store-view', 'store-edit'],
            ],

            'all permissions' => [
                ['report-all', 'store-all'],
            ],
        ];
    }

    #[DataProvider('allowedPermissions')]
    public function test_authorized_employee_can_manage_settings(
        array $permissions
    ): void {
        $data = $this->fixture($permissions);

        $before = $this->stockSnapshot();

        $this->postJson(
            $this->saveUrl(),
            $data
        )->assertOk();

        $this->assertSame(
            1,
            $this->settingsQuery($data)->count()
        );

        $this->getJson(
            $this->indexUrl($data)
        )
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->deleteJson(
            $this->destroyUrl($data)
        )->assertOk();

        $this->assertSame(
            0,
            $this->settingsQuery($data)->count()
        );

        $this->assertEquals(
            $before,
            $this->stockSnapshot()
        );
    }

    public function test_employee_cannot_access_another_filial_store(): void
    {
        $data = $this->fixture([
            'report-view',
            'store-view',
            'store-edit',
        ]);

        $foreignStore = $this->createStore(
            $this->createForeignFilial()
        );

        $foreignData = array_replace($data, [
            'store_id' => $foreignStore,
        ]);

        $this->seedSettings($data);
        $this->seedSettings($foreignData);

        $this->assertAllOperationsForbidden($foreignData);

        $this->getJson(
            $this->indexUrl($data)
        )
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_store_all_does_not_bypass_filial_isolation(): void
    {
        $data = $this->fixture([
            'report-all',
            'store-all',
        ]);

        $foreignData = array_replace($data, [
            'store_id' => $this->createStore(
                $this->createForeignFilial()
            ),
        ]);

        $this->seedSettings($foreignData);

        $this->assertAllOperationsForbidden($foreignData);
    }

    public function test_owner_can_manage_another_filial_store(): void
    {
        $data = $this->fixture([
            'report-view',
            'store-view',
            'store-edit',
        ]);

        $this->makeClinicOwner();

        $foreignData = array_replace($data, [
            'store_id' => $this->createStore(
                $this->createForeignFilial()
            ),
        ]);

        $this->postReceiptToStore($foreignData['store_id']);

        // Власник не є співробітником іншої філії.
        $this->assertFalse(
            DB::table($this->clinicTable('clinic_filial_user'))
                ->where('clinic_id', $this->clinicId)
                ->where('user_id', $this->clinicUser->id)
                ->where('filial_id', '!=', $this->filialId)
                ->exists()
        );

        $before = $this->stockSnapshot();

        $this->postJson(
            $this->saveUrl(),
            $foreignData
        )->assertOk();

        $this->assertSame(
            1,
            $this->settingsQuery($foreignData)->count()
        );

        $this->getJson(
            $this->indexUrl($foreignData)
        )
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath(
                'data.0.material_id',
                $foreignData['material_id']
            )
            ->assertJsonPath('data.0.monitoring_mode', 'custom');

        $this->deleteJson(
            $this->destroyUrl($foreignData)
        )->assertOk();

        $this->assertSame(
            0,
            $this->settingsQuery($foreignData)->count()
        );

        $this->getJson(
            $this->indexUrl($foreignData)
        )
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.monitoring_mode', 'automatic');

        $this->assertEquals(
            $before,
            $this->stockSnapshot()
        );
    }

    public function test_owner_without_edit_permission_cannot_modify(): void
    {
        $data = $this->fixture([
            'report-view',
            'store-view',
        ]);

        $this->makeClinicOwner();

        $this->seedSettings($data);

        $before = $this->snapshot();

        $this->getJson(
            $this->indexUrl($data)
        )->assertOk();

        $this->postJson(
            $this->saveUrl(),
            array_replace($data, [
                'min_qty' => '99.0000',
            ])
        )->assertForbidden();

        $this->deleteJson(
            $this->destroyUrl($data)
        )->assertForbidden();

        $this->assertEquals(
            $before,
            $this->snapshot()
        );
    }

    public function test_nonexistent_store_is_forbidden(): void
    {
        $data = $this->fixture([
            'report-all',
            'store-all',
        ]);

        $missingId = (int) DB::table(
                $this->clinicTable('stores')
            )->max('id') + 1;

        $this->assertAllOperationsForbidden(
            array_replace($data, [
                'store_id' => $missingId,
            ])
        );
    }

    public function test_same_material_has_independent_settings_per_store(): void
    {
        $data = $this->fixture([
            'report-view',
            'store-view',
            'store-edit',
        ]);

        $secondData = array_replace($data, [
            'store_id' => $this->createStore(
                $this->filialId
            ),
            'min_qty' => '10.0000',
            'min_fact_qty' => '50.0000',
        ]);

        $this->postReceiptToStore($secondData['store_id']);

        $before = $this->stockSnapshot();

        $this->postJson(
            $this->saveUrl(),
            $data
        )->assertOk();

        $this->postJson(
            $this->saveUrl(),
            $secondData
        )->assertOk();

        $secondOriginal = $this
            ->settingsQuery($secondData)
            ->sole();

        $this->postJson(
            $this->saveUrl(),
            array_replace($data, [
                'min_qty' => '3.0000',
            ])
        )->assertOk();

        $first = $this->settingsQuery($data)->sole();

        $this->assertSame(
            0,
            bccomp('3', (string) $first->min_qty, 4)
        );

        $this->assertEquals(
            $secondOriginal,
            $this->settingsQuery($secondData)->sole()
        );

        $this->getJson(
            $this->indexUrl($data)
        )
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $first->id)
            ->assertJsonPath('data.0.monitoring_mode', 'custom');

        $this->getJson(
            $this->indexUrl($secondData)
        )
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $secondOriginal->id)
            ->assertJsonPath('data.0.monitoring_mode', 'custom');

        $this->deleteJson(
            $this->destroyUrl($data)
        )->assertOk();

        $this->assertSame(
            0,
            $this->settingsQuery($data)->count()
        );

        $this->assertEquals(
            $secondOriginal,
            $this->settingsQuery($secondData)->sole()
        );

        // Перший склад повернувся до автоматичного режиму.
        $this->getJson(
            $this->indexUrl($data)
        )
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', null)
            ->assertJsonPath('data.0.monitoring_mode', 'automatic');

        // Другий склад зберіг індивідуальні налаштування.
        $this->getJson(
            $this->indexUrl($secondData)
        )
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $secondOriginal->id)
            ->assertJsonPath('data.0.monitoring_mode', 'custom');

        $this->assertEquals(
            $before,
            $this->stockSnapshot()
        );
    }

    public function test_employee_cannot_switch_to_unassigned_filial(): void
    {
        $data = $this->fixture([
            'report-all',
            'store-all',
        ]);

        $foreignFilial = $this->createForeignFilial();

        $foreignData = array_replace($data, [
            'store_id' => $this->createStore($foreignFilial),
        ]);

        $this->seedSettings($foreignData);

        $this->withSession([
            'clinic_id' => $this->clinicId,
            'filial_id' => $foreignFilial,
        ]);

        $this->assertAllOperationsForbidden($foreignData);
    }

    public function test_employee_cannot_switch_to_another_clinic(): void
    {
        $data = $this->fixture([
            'report-all',
            'store-all',
        ]);

        $this->seedSettings($data);

        $clinic = DB::table('core.clinics')
            ->where('id', $this->clinicId)
            ->sole();

        $attributes = (array) $clinic;

        unset($attributes['id']);

        $attributes['name'] = 'Foreign Clinic ' . Str::uuid();
        $attributes['created_at'] = now();
        $attributes['updated_at'] = now();

        $foreignClinicId = (int) DB::table(
            'core.clinics'
        )->insertGetId($attributes);

        $this->assertFalse(
            DB::table('core.clinic_user')
                ->where('clinic_id', $foreignClinicId)
                ->where('user_id', $this->clinicUser->id)
                ->exists()
        );

        $this->withSession([
            'clinic_id' => $foreignClinicId,
            'filial_id' => $this->filialId,
        ]);

        $this->assertAllOperationsForbidden($data);
    }
}
