<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\StoreReportTestCase;

class StoreMaterialSettingBulkAccessTest extends StoreReportTestCase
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
            'Unexpected permissions in bulk access test.'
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

    private function seedSettings(
        array $data,
        bool $isMonitored = true
    ): void {
        DB::table(
            $this->clinicTable('store_material_settings')
        )->insert([
            'store_id' => $data['store_id'],
            'material_id' => $data['material_id'],
            'min_qty' => '1.0000',
            'min_fact_qty' => '5.5000',
            'min_uses_left' => null,
            'is_monitored' => $isMonitored,
            'analysis_days' => 60,
            'lead_time_days' => 14,
            'safety_days' => 5,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function inventorySnapshot(): array
    {
        return [
            'stock' => $this->stockSnapshot(),

            'act_material_financials' => DB::table(
                $this->clinicTable('act_material_financials')
            )
                ->orderBy('id')
                ->get()
                ->all(),

            'act_service_financials' => DB::table(
                $this->clinicTable('act_service_financials')
            )
                ->orderBy('id')
                ->get()
                ->all(),
        ];
    }

    private function snapshot(): array
    {
        return [
            'settings' => DB::table(
                $this->clinicTable('store_material_settings')
            )
                ->orderBy('id')
                ->get()
                ->all(),

            'inventory' => $this->inventorySnapshot(),
        ];
    }

    private function bulkUrl(): string
    {
        return route('store.material-settings.bulk');
    }

    private function indexUrl(array $data): string
    {
        return route('store.material-settings.index', [
            'storeId' => $data['store_id'],
        ]);
    }

    private function bulkPayload(
        array $data,
        bool $isMonitored
    ): array {
        return [
            'store_id' => $data['store_id'],
            'material_ids' => [$data['material_id']],
            'is_monitored' => $isMonitored,
        ];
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

    private function assertNotClinicOwner(): void
    {
        $ownerId = DB::table('core.clinics')
            ->where('id', $this->clinicId)
            ->value('user_id');

        $this->assertNotEquals(
            $ownerId,
            $this->clinicUser->id
        );
    }

    private function assertNoForeignFilialMembership(
        int $filialId
    ): void {
        $this->assertFalse(
            DB::table(
                $this->clinicTable('clinic_filial_user')
            )
                ->where('clinic_id', $this->clinicId)
                ->where('filial_id', $filialId)
                ->where('user_id', $this->clinicUser->id)
                ->exists()
        );
    }

    private function assertBulkForbidden(array $data): void
    {
        $before = $this->snapshot();

        foreach ([false, true] as $isMonitored) {
            $this->postJson(
                $this->bulkUrl(),
                $this->bulkPayload($data, $isMonitored)
            )->assertForbidden();

            $this->assertEquals(
                $before,
                $this->snapshot(),
                'Forbidden bulk request changed database state.'
            );
        }
    }

    private function assertBulkLifecycleAllowed(
        array $data
    ): void {
        $query = $this->settingsQuery($data);

        $this->assertSame(
            0,
            (clone $query)->count()
        );

        $beforeInventory = $this->inventorySnapshot();

        // Виключення автоматичного матеріалу.
        $this->postJson(
            $this->bulkUrl(),
            $this->bulkPayload($data, false)
        )
            ->assertOk()
            ->assertJsonPath('data.requested', 1)
            ->assertJsonPath('data.created', 1)
            ->assertJsonPath('data.updated', 0)
            ->assertJsonPath('data.unchanged', 0);

        $excluded = (clone $query)->sole();

        $this->assertFalse(
            (bool) $excluded->is_monitored
        );

        $this->getJson($this->indexUrl($data))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath(
                'data.0.material_id',
                $data['material_id']
            )
            ->assertJsonPath(
                'data.0.monitoring_mode',
                'excluded'
            );

        $this->travel(2)->seconds();

        // Відновлення моніторингу.
        $this->postJson(
            $this->bulkUrl(),
            $this->bulkPayload($data, true)
        )
            ->assertOk()
            ->assertJsonPath('data.requested', 1)
            ->assertJsonPath('data.created', 0)
            ->assertJsonPath('data.updated', 1)
            ->assertJsonPath('data.unchanged', 0);

        $restored = (clone $query)->sole();

        $this->assertTrue(
            (bool) $restored->is_monitored
        );

        $this->assertEquals(
            $excluded->id,
            $restored->id
        );

        $this->assertSame(
            $excluded->created_at,
            $restored->created_at
        );

        $this->assertGreaterThan(
            strtotime($excluded->updated_at),
            strtotime($restored->updated_at)
        );

        $this->getJson($this->indexUrl($data))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath(
                'data.0.monitoring_mode',
                'custom'
            );

        $this->assertEquals(
            $beforeInventory,
            $this->inventorySnapshot()
        );
    }

    public function test_guest_cannot_use_bulk_operations(): void
    {
        $data = $this->fixture([
            'report-view',
            'store-view',
            'store-edit',
        ]);

        $this->seedSettings($data);

        $before = $this->snapshot();

        $this->app['auth']->guard('web')->logout();

        foreach ([false, true] as $isMonitored) {
            $this->postJson(
                $this->bulkUrl(),
                $this->bulkPayload($data, $isMonitored)
            )->assertUnauthorized();

            $this->assertEquals(
                $before,
                $this->snapshot()
            );
        }
    }

    public function test_read_only_employee_cannot_use_bulk_operations(): void
    {
        $data = $this->fixture([
            'report-view',
            'store-view',
        ]);

        $this->seedSettings($data);

        $this->getJson($this->indexUrl($data))
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->assertBulkForbidden($data);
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

            'report all without store permission' => [
                ['report-all'],
            ],

            'report all and edit without store view' => [
                ['report-all', 'store-edit'],
            ],

            'report all and store view without edit' => [
                ['report-all', 'store-view'],
            ],
        ];
    }

    #[DataProvider('insufficientPermissions')]
    public function test_insufficient_permissions_are_rejected(
        array $permissions
    ): void {
        $data = $this->fixture($permissions);

        $this->seedSettings($data);

        $this->assertBulkForbidden($data);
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
    public function test_authorized_employee_can_use_bulk_operations(
        array $permissions
    ): void {
        $data = $this->fixture($permissions);

        $this->assertNotClinicOwner();

        $this->assertBulkLifecycleAllowed($data);
    }

    public function test_employee_cannot_use_bulk_on_another_filial_store(): void
    {
        $data = $this->fixture([
            'report-view',
            'store-view',
            'store-edit',
        ]);

        $this->assertNotClinicOwner();

        $foreignFilialId = $this->createForeignFilial();

        $foreignData = array_replace($data, [
            'store_id' => $this->createStore($foreignFilialId),
        ]);

        $this->postReceiptToStore(
            $foreignData['store_id']
        );

        $this->assertNoForeignFilialMembership(
            $foreignFilialId
        );

        $this->seedSettings($data);
        $this->seedSettings($foreignData);

        $this->assertBulkForbidden($foreignData);

        $this->getJson($this->indexUrl($data))
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_store_all_does_not_bypass_bulk_filial_isolation(): void
    {
        $data = $this->fixture([
            'report-all',
            'store-all',
        ]);

        $this->assertNotClinicOwner();

        $foreignFilialId = $this->createForeignFilial();

        $foreignData = array_replace($data, [
            'store_id' => $this->createStore($foreignFilialId),
        ]);

        $this->postReceiptToStore(
            $foreignData['store_id']
        );

        $this->assertNoForeignFilialMembership(
            $foreignFilialId
        );

        $this->seedSettings($foreignData, false);

        $this->assertBulkForbidden($foreignData);
    }

    public function test_owner_can_use_bulk_on_another_filial_store(): void
    {
        $data = $this->fixture([
            'report-view',
            'store-view',
            'store-edit',
        ]);

        $this->makeClinicOwner();

        $foreignFilialId = $this->createForeignFilial();

        $foreignData = array_replace($data, [
            'store_id' => $this->createStore($foreignFilialId),
        ]);

        $this->postReceiptToStore(
            $foreignData['store_id']
        );

        $this->assertNoForeignFilialMembership(
            $foreignFilialId
        );

        $this->seedSettings($data);

        $localBefore = $this->settingsQuery($data)->sole();

        $this->assertBulkLifecycleAllowed($foreignData);

        $this->assertEquals(
            $localBefore,
            $this->settingsQuery($data)->sole()
        );
    }

    public function test_owner_without_edit_permission_cannot_use_bulk(): void
    {
        $data = $this->fixture([
            'report-view',
            'store-view',
        ]);

        $this->makeClinicOwner();

        $this->seedSettings($data);

        $this->getJson($this->indexUrl($data))
            ->assertOk();

        $this->assertBulkForbidden($data);
    }

    public function test_owner_without_report_permission_cannot_use_bulk(): void
    {
        $data = $this->fixture([
            'store-all',
        ]);

        $this->makeClinicOwner();

        $this->seedSettings($data);

        $this->assertBulkForbidden($data);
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

        $this->assertFalse(
            DB::table($this->clinicTable('stores'))
                ->where('id', $missingId)
                ->exists()
        );

        $this->assertBulkForbidden(
            array_replace($data, [
                'store_id' => $missingId,
            ])
        );
    }

    public function test_employee_cannot_switch_to_unassigned_filial(): void
    {
        $data = $this->fixture([
            'report-all',
            'store-all',
        ]);

        $this->assertNotClinicOwner();

        $foreignFilialId = $this->createForeignFilial();

        $foreignData = array_replace($data, [
            'store_id' => $this->createStore($foreignFilialId),
        ]);

        $this->postReceiptToStore(
            $foreignData['store_id']
        );

        $this->assertNoForeignFilialMembership(
            $foreignFilialId
        );

        $this->seedSettings($foreignData);

        $this->withSession([
            'clinic_id' => $this->clinicId,
            'filial_id' => $foreignFilialId,
        ]);

        $this->assertBulkForbidden($foreignData);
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

        $this->assertBulkForbidden($data);
    }
}