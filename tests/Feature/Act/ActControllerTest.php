<?php

namespace Tests\Feature\Act;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use App\Services\Act\ActDraftService;
use Illuminate\Database\QueryException;
use Inertia\Testing\AssertableInertia as Assert;

class ActControllerTest extends TestCase
{
    private const USER_ID = 3;
    private const CLINIC_ID = 1;
    private const FILIAL_ID = 1;
    private const STORE_ID = 2;
    private const ACT_ID = 9633;
    private const POSTED_ACT_ID = 9626;
    private const OTHER_FILIAL_ID = 2;
    private const USER_WITHOUT_PERMISSIONS_ID = 6;

    protected function setUp(): void
    {
        parent::setUp();

        // Защита рабочей базы данных.
        if (
            !app()->environment('testing')
            || DB::connection()->getDatabaseName() !== 'dentalcare_test'
        ) {
            throw new \LogicException(
                'Integration tests require dentalcare_test database.'
            );
        }

        // Проверяем фактическое подключение PostgreSQL.
        $database = DB::selectOne(
            'SELECT current_database() AS db'
        )->db;

        if ($database !== 'dentalcare_test') {
            throw new \LogicException(
                'Unsafe database connection: ' . $database
            );
        }

        $this->setClinicSchema();
    }

    private function setClinicSchema(): void
    {
        DB::statement(
            'SET search_path TO clinic_1, public, core'
        );
    }

    private function authenticateClinicUserWithoutPermission(
        string $permission
    ): void {
        $user = User::find(self::USER_WITHOUT_PERMISSIONS_ID);

        $this->assertNotNull(
            $user,
            'Test user without permissions not found.'
        );

        $this->actingAs($user);

        $this->withSession([
            'clinic_id' => self::CLINIC_ID,
            'filial_id' => self::FILIAL_ID,
        ]);

        $this->assertFalse(
            $user->canClinic($permission),
            "Test user unexpectedly has {$permission} permission."
        );
    }

    public function test_can_edit_draft_act(): void
    {
        // ARRANGE

        $this->authenticateClinicUser('act-edit');

        $act = DB::table('acts')
            ->where('id', self::ACT_ID)
            ->first();

        $this->assertNotNull($act);
        $this->assertSame('draft', $act->status);

        $this->assertSame(
            self::FILIAL_ID,
            (int) $act->filial_id
        );

        $itemsCount = DB::table('act_items')
            ->where('act_id', self::ACT_ID)
            ->count();

        $before = $this->snapshot();

        // ACT

        $response = $this->get(
            route('act.edit', ['id' => self::ACT_ID])
        );

        // ASSERT — HTTP

        $response->assertOk();

        // ASSERT — Inertia

        $response->assertInertia(
            fn (Assert $page) => $page
                ->component('Act/Edit')
                ->where('formData.id', self::ACT_ID)
                ->where('formData.status', 'draft')
                ->where('formData.filial_id', self::FILIAL_ID)
                ->has('formRowData', $itemsCount)
                ->has('clinicData')
                ->has('patient')
                ->has('doctor')
                ->has('patientsData')
                ->has('customerData')
                ->has('statusData', 2)
                ->etc()
        );

        // ASSERT — открытие акта не изменяет данные

        $this->setClinicSchema();

        $this->assertSame(
            $before,
            $this->snapshot(),
            'Opening draft act modified database.'
        );

        $this->assertSame(0, DB::transactionLevel());
    }


    public function test_can_view_posted_act(): void
    {
        // ARRANGE

        $this->authenticateClinicUser('act-view');

        $act = DB::table('acts')
            ->where('id', self::POSTED_ACT_ID)
            ->first();

        $this->assertNotNull($act);
        $this->assertSame('posted', $act->status);

        $this->assertSame(
            self::FILIAL_ID,
            (int) $act->filial_id
        );

        $itemsCount = DB::table('act_items')
            ->where('act_id', self::POSTED_ACT_ID)
            ->count();

        $before = $this->snapshot();

        // ACT

        $response = $this->get(
            route('act.edit', ['id' => self::POSTED_ACT_ID])
        );

        // ASSERT — HTTP

        $response->assertOk();

        // ASSERT — Inertia

        $response->assertInertia(
            fn (Assert $page) => $page
                ->component('Act/View')
                ->where('formData.id', self::POSTED_ACT_ID)
                ->where('formData.status', 'posted')
                ->where('formData.filial_id', self::FILIAL_ID)
                ->has('formRowData', $itemsCount)
                ->has('clinicData')
                ->has('patient')
                ->has('doctor')
                ->missing('patientsData')
                ->missing('customerData')
                ->missing('statusData')
                ->etc()
        );

        // ASSERT — просмотр не изменяет данные

        $this->setClinicSchema();

        $this->assertSame(
            $before,
            $this->snapshot(),
            'Viewing posted act modified database.'
        );

        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_cannot_edit_act_from_another_filial(): void
    {
        $this->assertSame(0, DB::transactionLevel());

        DB::beginTransaction();

        try {
            // ARRANGE

            $this->authenticateClinicUser('act-edit');

            $act = DB::table('acts')
                ->where('id', self::ACT_ID)
                ->first();

            $this->assertNotNull($act);
            $this->assertSame('draft', $act->status);

            $this->assertSame(
                self::FILIAL_ID,
                (int) $act->filial_id
            );

            // Временно переносим акт в другой филиал.

            $affected = DB::table('acts')
                ->where('id', self::ACT_ID)
                ->update([
                    'filial_id' => self::OTHER_FILIAL_ID,
                ]);

            $this->assertSame(1, $affected);

            $this->assertSame(
                self::OTHER_FILIAL_ID,
                (int) DB::table('acts')
                    ->where('id', self::ACT_ID)
                    ->value('filial_id')
            );

            // Пользователь остаётся в первом филиале.

            $this->assertSame(
                self::FILIAL_ID,
                (int) session('filial_id')
            );

            $before = $this->snapshot();

            // ACT

            $response = $this->get(
                route('act.edit', ['id' => self::ACT_ID])
            );

            // ASSERT — доступ запрещён.

            $response->assertNotFound();

            $this->setClinicSchema();

            // Запрос не должен изменять данные.

            $this->assertSame(
                $before,
                $this->snapshot(),
                'Foreign filial request modified database.'
            );

            $this->assertSame(1, DB::transactionLevel());

        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        }

        $this->assertSame(0, DB::transactionLevel());
    }


    public function test_cannot_view_posted_act_from_another_filial(): void
    {
        $this->assertSame(0, DB::transactionLevel());

        DB::beginTransaction();

        try {
            // ARRANGE

            $this->authenticateClinicUser('act-view');

            $act = DB::table('acts')
                ->where('id', self::POSTED_ACT_ID)
                ->first();

            $this->assertNotNull($act);
            $this->assertSame('posted', $act->status);

            $this->assertSame(
                self::FILIAL_ID,
                (int) $act->filial_id
            );

            // Временно переносим проведённый акт
            // в другой филиал.

            $affected = DB::table('acts')
                ->where('id', self::POSTED_ACT_ID)
                ->update([
                    'filial_id' => self::OTHER_FILIAL_ID,
                ]);

            $this->assertSame(1, $affected);

            $this->assertSame(
                self::OTHER_FILIAL_ID,
                (int) DB::table('acts')
                    ->where('id', self::POSTED_ACT_ID)
                    ->value('filial_id')
            );

            // Пользователь остаётся в первом филиале.

            $this->assertSame(
                self::FILIAL_ID,
                (int) session('filial_id')
            );

            $before = $this->snapshot();

            // ACT

            $response = $this->get(
                route('act.edit', [
                    'id' => self::POSTED_ACT_ID,
                ])
            );

            // ASSERT — доступ запрещён.

            $response->assertNotFound();

            $this->setClinicSchema();

            $this->assertSame(
                $before,
                $this->snapshot(),
                'Foreign posted act request modified database.'
            );

            $this->assertSame(1, DB::transactionLevel());

        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        }

        $this->assertSame(0, DB::transactionLevel());
    }


    public function test_cannot_open_act_without_permission(): void
    {
        // ARRANGE

        $this->authenticateClinicUserWithoutPermission('act-edit');

        $this->assertFalse(
            auth()->user()->canClinic('act-view')
        );

        $draftAct = DB::table('acts')
            ->where('id', self::ACT_ID)
            ->first();

        $postedAct = DB::table('acts')
            ->where('id', self::POSTED_ACT_ID)
            ->first();

        $this->assertNotNull($draftAct);
        $this->assertNotNull($postedAct);

        $this->assertSame('draft', $draftAct->status);
        $this->assertSame('posted', $postedAct->status);

        $this->assertSame(
            self::FILIAL_ID,
            (int) $draftAct->filial_id
        );

        $this->assertSame(
            self::FILIAL_ID,
            (int) $postedAct->filial_id
        );

        $before = $this->snapshot();

        // ACT & ASSERT — черновик

        $this->get(
            route('act.edit', ['id' => self::ACT_ID])
        )->assertForbidden();

        $this->setClinicSchema();

        // ACT & ASSERT — проведённый акт

        $this->get(
            route('act.edit', ['id' => self::POSTED_ACT_ID])
        )->assertForbidden();

        $this->setClinicSchema();

        // ASSERT — данные не изменились

        $this->assertSame(
            $before,
            $this->snapshot(),
            'Unauthorized request modified database.'
        );

        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_cannot_open_nonexistent_act(): void
    {
        // ARRANGE

        $this->authenticateClinicUser('act-edit');

        // Гарантированно отсутствующий ID.

        $nonexistentId = (int) DB::table('acts')->max('id') + 1;

        $this->assertFalse(
            DB::table('acts')
                ->where('id', $nonexistentId)
                ->exists()
        );

        $before = $this->snapshot();

        // ACT

        $response = $this->get(
            route('act.edit', ['id' => $nonexistentId])
        );

        // ASSERT — HTTP

        $response->assertNotFound();

        $this->setClinicSchema();

        // ASSERT — данные не изменились.

        $this->assertSame(
            $before,
            $this->snapshot(),
            'Nonexistent act request modified database.'
        );

        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_user_with_view_permission_cannot_edit_draft(): void
    {
        $this->assertSame(0, DB::transactionLevel());

        DB::beginTransaction();

        try {
            // ARRANGE

            $this->authenticateClinicUser('act-view');

            $user = auth()->user();

            $this->assertTrue(
                $user->canClinic('act-edit')
            );

            // Отримуємо роль користувача в поточному філіалі.

            $roleId = DB::table('clinic_filial_user')
                ->where('user_id', self::USER_ID)
                ->where('filial_id', self::FILIAL_ID)
                ->value('role_id');

            $this->assertNotNull($roleId);

            // Отримуємо ID дозволу на редагування.

            $permissionId = DB::table('permissions')
                ->where('name', 'act-edit')
                ->value('id');

            $this->assertNotNull($permissionId);

            // Тимчасово забираємо право редагування.

            $deleted = DB::table('role_has_permissions')
                ->where('role_id', $roleId)
                ->where('permission_id', $permissionId)
                ->delete();

            $this->assertSame(1, $deleted);

            // Перевіряємо фактичні права користувача.

            $this->assertTrue(
                $user->canClinic('act-view')
            );

            $this->assertFalse(
                $user->canClinic('act-edit')
            );

            $before = $this->snapshot();

            // ACT & ASSERT — чернетка недоступна.

            $this->get(
                route('act.edit', ['id' => self::ACT_ID])
            )->assertForbidden();

            $this->setClinicSchema();

            // ACT & ASSERT — проведений акт доступний.

            $response = $this->get(
                route('act.edit', [
                    'id' => self::POSTED_ACT_ID,
                ])
            );

            $response->assertOk();

            $response->assertInertia(
                fn (Assert $page) => $page
                    ->component('Act/View')
                    ->where('formData.id', self::POSTED_ACT_ID)
                    ->where('formData.status', 'posted')
                    ->etc()
            );

            $this->setClinicSchema();

            // Дані актів, складу та фінансів не змінилися.

            $this->assertSame(
                $before,
                $this->snapshot()
            );

            $this->assertSame(1, DB::transactionLevel());

        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        }

        $this->assertSame(0, DB::transactionLevel());

        // Перевіряємо відновлення дозволів після rollback.

        $this->setClinicSchema();

        $this->assertTrue(
            auth()->user()->canClinic('act-edit')
        );

        $this->assertTrue(
            auth()->user()->canClinic('act-view')
        );
    }

    public function test_user_with_edit_permission_cannot_view_posted_act(): void
    {
        $this->assertSame(0, DB::transactionLevel());

        DB::beginTransaction();

        try {
            // ARRANGE

            $this->authenticateClinicUser('act-edit');

            $user = auth()->user();

            $this->assertTrue(
                $user->canClinic('act-view')
            );

            $roleId = DB::table('clinic_filial_user')
                ->where('user_id', self::USER_ID)
                ->where('filial_id', self::FILIAL_ID)
                ->value('role_id');

            $this->assertNotNull($roleId);

            $permissionId = DB::table('permissions')
                ->where('name', 'act-view')
                ->value('id');

            $this->assertNotNull($permissionId);

            // Тимчасово забираємо право перегляду.

            $deleted = DB::table('role_has_permissions')
                ->where('role_id', $roleId)
                ->where('permission_id', $permissionId)
                ->delete();

            $this->assertSame(1, $deleted);

            // Перевіряємо фактичні права користувача.

            $this->assertTrue(
                $user->canClinic('act-edit')
            );

            $this->assertFalse(
                $user->canClinic('act-view')
            );

            $before = $this->snapshot();

            // ACT & ASSERT — проведений акт недоступний.

            $this->get(
                route('act.edit', [
                    'id' => self::POSTED_ACT_ID,
                ])
            )->assertForbidden();

            $this->setClinicSchema();

            // ACT & ASSERT — чернетка доступна.

            $response = $this->get(
                route('act.edit', [
                    'id' => self::ACT_ID,
                ])
            );

            $response->assertOk();

            $response->assertInertia(
                fn (Assert $page) => $page
                    ->component('Act/Edit')
                    ->where('formData.id', self::ACT_ID)
                    ->where('formData.status', 'draft')
                    ->etc()
            );

            $this->setClinicSchema();

            // Дані актів, складу та фінансів не змінилися.

            $this->assertSame(
                $before,
                $this->snapshot()
            );

            $this->assertSame(1, DB::transactionLevel());

        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        }

        $this->assertSame(0, DB::transactionLevel());

        // Перевіряємо відновлення дозволів після rollback.

        $this->setClinicSchema();

        $this->assertTrue(
            auth()->user()->canClinic('act-edit')
        );

        $this->assertTrue(
            auth()->user()->canClinic('act-view')
        );
    }


    public function test_can_view_act_list(): void
    {
        $this->assertSame(0, DB::transactionLevel());

        // ARRANGE

        $this->authenticateClinicUser('act-view');

        $expectedTotal = DB::table('acts')
            ->where('filial_id', self::FILIAL_ID)
            ->count();

        $this->assertGreaterThan(0, $expectedTotal);

        $before = $this->snapshot();

        // ACT

        $response = $this->get(route('act.index'));

        // ASSERT

        $response->assertOk();

        $response->assertInertia(
            fn (Assert $page) => $page
                ->component('Act/List')
                ->has('clinicData')
                ->has('listData')
                ->where('listData.total', $expectedTotal)
                ->where('listData.per_page', 20)
                ->where('listData.current_page', 1)
                ->has('listData.data', min(20, $expectedTotal))
                ->etc()
        );

        $this->setClinicSchema();

        $this->assertSame(
            $before,
            $this->snapshot()
        );

        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_cannot_view_act_list_without_permission(): void
    {
        $this->assertSame(0, DB::transactionLevel());

        // ARRANGE

        $this->authenticateClinicUserWithoutPermission('act-view');

        $this->assertFalse(
            auth()->user()->canClinic('act-view')
        );

        $before = $this->snapshot();

        // ACT & ASSERT

        $this->get(route('act.index'))
            ->assertForbidden();

        $this->setClinicSchema();

        // Перевіряємо незмінність даних.

        $this->assertSame(
            $before,
            $this->snapshot()
        );

        $this->assertSame(0, DB::transactionLevel());
    }


    public function test_act_list_contains_only_current_filial_acts(): void
    {
        $this->assertSame(0, DB::transactionLevel());

        DB::beginTransaction();

        try {
            // ARRANGE

            $this->authenticateClinicUser('act-view');

            $act = DB::table('acts')
                ->where('id', self::ACT_ID)
                ->first();

            $this->assertNotNull($act);

            $this->assertSame(
                self::FILIAL_ID,
                (int) $act->filial_id
            );

            // Переносимо акт до іншого філіалу.

            $updated = DB::table('acts')
                ->where('id', self::ACT_ID)
                ->update([
                    'filial_id' => self::OTHER_FILIAL_ID,
                ]);

            $this->assertSame(1, $updated);

            $this->assertSame(
                self::OTHER_FILIAL_ID,
                (int) DB::table('acts')
                    ->where('id', self::ACT_ID)
                    ->value('filial_id')
            );

            $expectedTotal = DB::table('acts')
                ->where('filial_id', self::FILIAL_ID)
                ->count();

            $this->assertGreaterThan(0, $expectedTotal);

            $expectedIds = DB::table('acts')
                ->where('filial_id', self::FILIAL_ID)
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit(20)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();

            $before = $this->snapshot();

            // ACT

            $response = $this->get(route('act.index'));

            // ASSERT

            $response->assertOk();

            $response->assertInertia(
                fn (Assert $page) => $page
                    ->component('Act/List')
                    ->where('listData.total', $expectedTotal)
                    ->has('listData.data', count($expectedIds))
                    ->where(
                        'listData.data',
                        function ($rows) use ($expectedIds) {
                            $rows = collect($rows);

                            $actualIds = $rows
                                ->pluck('id')
                                ->map(fn ($id) => (int) $id)
                                ->all();

                            return $actualIds === $expectedIds
                                && !in_array(
                                    self::ACT_ID,
                                    $actualIds,
                                    true
                                )
                                && $rows->every(
                                    fn ($row) =>
                                        (int) $row['filial_id']
                                        === self::FILIAL_ID
                                );
                        }
                    )
                    ->etc()
            );

            $this->setClinicSchema();

            $this->assertSame(
                $before,
                $this->snapshot()
            );

            $this->assertSame(1, DB::transactionLevel());

        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        }

        $this->assertSame(0, DB::transactionLevel());

        $this->setClinicSchema();

        // Перевіряємо відновлення початкового філіалу.

        $this->assertSame(
            self::FILIAL_ID,
            (int) DB::table('acts')
                ->where('id', self::ACT_ID)
                ->value('filial_id')
        );
    }

    public function test_act_list_aggregates_multiple_payments(): void
    {
        $this->assertSame(0, DB::transactionLevel());

        DB::beginTransaction();

        try {
            // ARRANGE

            $this->authenticateClinicUser('act-view');

            $act = DB::table('acts')
                ->where('id', self::POSTED_ACT_ID)
                ->first();

            $this->assertNotNull($act);

            $this->assertSame('posted', $act->status);

            $this->assertSame(
                self::FILIAL_ID,
                (int) $act->filial_id
            );

            // Гарантуємо присутність акта на першій сторінці.

            DB::table('acts')
                ->where('id', self::POSTED_ACT_ID)
                ->update([
                    'created_at' => now()->addDay(),
                ]);

            // Видаляємо наявні платежі лише в межах транзакції.

            DB::table('payments')
                ->where('act_id', self::POSTED_ACT_ID)
                ->delete();

            $expectedTotal = DB::table('acts')
                ->where('filial_id', self::FILIAL_ID)
                ->count();

            // Створюємо три платежі за одним актом.

            foreach (['100.25', '200.50', '50.15'] as $amount) {
                DB::table('payments')->insert([
                    'filial_id' => self::FILIAL_ID,
                    'patient_id' => $act->patient_id,
                    'act_id' => self::POSTED_ACT_ID,
                    'payment_date' => now(),
                    'amount' => $amount,
                ]);
            }

            $this->assertSame(
                3,
                DB::table('payments')
                    ->where('act_id', self::POSTED_ACT_ID)
                    ->count()
            );

            $before = $this->snapshot();

            $paymentsBefore = DB::table('payments')
                ->where('act_id', self::POSTED_ACT_ID)
                ->orderBy('id')
                ->get()
                ->toArray();

            // ACT

            $response = $this->get(route('act.index'));

            // ASSERT

            $response->assertOk();

            $response->assertInertia(
                fn (Assert $page) => $page
                    ->component('Act/List')
                    ->where('listData.total', $expectedTotal)
                    ->has('listData.data', min(20, $expectedTotal))
                    ->where('listData.data', function ($rows) {
                        $rows = collect($rows);

                        $actRows = $rows->filter(
                            fn ($row) =>
                                (int) $row['id'] === self::POSTED_ACT_ID
                        );

                        $this->assertCount(1, $actRows);

                        $row = $actRows->first();

                        $this->assertSame(
                            self::FILIAL_ID,
                            (int) $row['filial_id']
                        );

                        $this->assertArrayHasKey(
                            'payment_amount',
                            $row
                        );

                        $this->assertNotNull(
                            $row['payment_amount']
                        );

                        $this->assertSame(
                            0,
                            bccomp(
                                (string) $row['payment_amount'],
                                '350.90',
                                2
                            )
                        );

                        // Жоден акт не дублюється.

                        $this->assertSame(
                            $rows->count(),
                            $rows->pluck('id')->unique()->count()
                        );

                        return true;
                    })
                    ->etc()
            );

            $this->setClinicSchema();

            // Перегляд списку не змінює дані.

            $this->assertSame(
                $before,
                $this->snapshot()
            );

            $this->assertEquals(
                $paymentsBefore,
                DB::table('payments')
                    ->where('act_id', self::POSTED_ACT_ID)
                    ->orderBy('id')
                    ->get()
                    ->toArray()
            );

            $this->assertSame(1, DB::transactionLevel());

        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        }

        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_act_list_excludes_payments_from_another_filial(): void
    {
        $this->assertSame(0, DB::transactionLevel());

        DB::beginTransaction();

        try {
            // ARRANGE

            $this->authenticateClinicUser('act-view');

            $act = DB::table('acts')
                ->where('id', self::POSTED_ACT_ID)
                ->first();

            $this->assertNotNull($act);

            $this->assertSame('posted', $act->status);

            $this->assertSame(
                self::FILIAL_ID,
                (int) $act->filial_id
            );

            // Гарантуємо присутність акта на першій сторінці.

            DB::table('acts')
                ->where('id', self::POSTED_ACT_ID)
                ->update([
                    'created_at' => now()->addDay(),
                ]);

            // Видаляємо наявні платежі в межах транзакції.

            DB::table('payments')
                ->where('act_id', self::POSTED_ACT_ID)
                ->delete();

            // Коректний платіж поточного філіалу.

            DB::table('payments')->insert([
                'filial_id' => self::FILIAL_ID,
                'patient_id' => $act->patient_id,
                'act_id' => self::POSTED_ACT_ID,
                'payment_date' => now(),
                'amount' => '125.75',
            ]);

            // Некоректний платіж іншого філіалу.

            DB::table('payments')->insert([
                'filial_id' => self::OTHER_FILIAL_ID,
                'patient_id' => $act->patient_id,
                'act_id' => self::POSTED_ACT_ID,
                'payment_date' => now(),
                'amount' => '999.99',
            ]);

            $this->assertSame(
                2,
                DB::table('payments')
                    ->where('act_id', self::POSTED_ACT_ID)
                    ->count()
            );

            $expectedTotal = DB::table('acts')
                ->where('filial_id', self::FILIAL_ID)
                ->count();

            $before = $this->snapshot();

            $paymentsBefore = DB::table('payments')
                ->where('act_id', self::POSTED_ACT_ID)
                ->orderBy('id')
                ->get()
                ->toArray();

            // ACT

            $response = $this->get(route('act.index'));

            // ASSERT

            $response->assertOk();

            $response->assertInertia(
                fn (Assert $page) => $page
                    ->component('Act/List')
                    ->where('listData.total', $expectedTotal)
                    ->has('listData.data', min(20, $expectedTotal))
                    ->where('listData.data', function ($rows) {
                        $rows = collect($rows);

                        $actRows = $rows->filter(
                            fn ($row) =>
                                (int) $row['id'] === self::POSTED_ACT_ID
                        );

                        $this->assertCount(1, $actRows);

                        $row = $actRows->first();

                        $this->assertSame(
                            self::FILIAL_ID,
                            (int) $row['filial_id']
                        );

                        $this->assertArrayHasKey(
                            'payment_amount',
                            $row
                        );

                        $this->assertNotNull(
                            $row['payment_amount']
                        );

                        // Враховується лише платіж поточного філіалу.

                        $this->assertSame(
                            0,
                            bccomp(
                                (string) $row['payment_amount'],
                                '125.75',
                                2
                            )
                        );

                        return true;
                    })
                    ->etc()
            );

            $this->setClinicSchema();

            // Перегляд списку не змінює дані.

            $this->assertSame(
                $before,
                $this->snapshot()
            );

            $this->assertEquals(
                $paymentsBefore,
                DB::table('payments')
                    ->where('act_id', self::POSTED_ACT_ID)
                    ->orderBy('id')
                    ->get()
                    ->toArray()
            );

            $this->assertSame(1, DB::transactionLevel());

        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        }

        $this->assertSame(0, DB::transactionLevel());
    }


    public function test_act_list_pagination_and_sorting(): void
    {
        $this->assertSame(0, DB::transactionLevel());

        DB::beginTransaction();

        try {
            // ARRANGE

            $this->authenticateClinicUser('act-view');

            $expectedTotal = DB::table('acts')
                ->where('filial_id', self::FILIAL_ID)
                ->count();

            $this->assertGreaterThanOrEqual(21, $expectedTotal);

            $testIds = DB::table('acts')
                ->where('filial_id', self::FILIAL_ID)
                ->orderByDesc('id')
                ->limit(21)
                ->pluck('id')
                ->all();

            $this->assertCount(21, $testIds);

            // Створюємо однаковий created_at для 21 акта.

            $latestDate = DB::table('acts')
                ->where('filial_id', self::FILIAL_ID)
                ->max('created_at');

            $testDate = \Illuminate\Support\Carbon::parse($latestDate)
                ->addDay();

            $updated = DB::table('acts')
                ->whereIn('id', $testIds)
                ->update([
                    'created_at' => $testDate,
                ]);

            $this->assertSame(21, $updated);

            $expectedIds = DB::table('acts')
                ->where('filial_id', self::FILIAL_ID)
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit(40)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();

            $expectedFirstPage = array_slice($expectedIds, 0, 20);
            $expectedSecondPage = array_slice($expectedIds, 20, 20);

            $before = $this->snapshot();

            // ACT & ASSERT — перша сторінка.

            $firstResponse = $this->get(
                route('act.index', ['page' => 1])
            );

            $firstResponse->assertOk();

            $firstResponse->assertInertia(
                fn (Assert $page) => $page
                    ->component('Act/List')
                    ->where('listData.total', $expectedTotal)
                    ->where('listData.current_page', 1)
                    ->where('listData.per_page', 20)
                    ->where(
                        'listData.last_page',
                        (int) ceil($expectedTotal / 20)
                    )
                    ->has('listData.data', 20)
                    ->where(
                        'listData.data',
                        fn ($rows) => collect($rows)
                                ->pluck('id')
                                ->map(fn ($id) => (int) $id)
                                ->all() === $expectedFirstPage
                    )
                    ->etc()
            );

            $this->setClinicSchema();

            // ACT & ASSERT — друга сторінка.

            $secondResponse = $this->get(
                route('act.index', ['page' => 2])
            );

            $secondResponse->assertOk();

            $secondResponse->assertInertia(
                fn (Assert $page) => $page
                    ->component('Act/List')
                    ->where('listData.total', $expectedTotal)
                    ->where('listData.current_page', 2)
                    ->where('listData.per_page', 20)
                    ->where(
                        'listData.last_page',
                        (int) ceil($expectedTotal / 20)
                    )
                    ->has(
                        'listData.data',
                        count($expectedSecondPage)
                    )
                    ->where(
                        'listData.data',
                        function ($rows) use (
                            $expectedFirstPage,
                            $expectedSecondPage
                        ) {
                            $actualIds = collect($rows)
                                ->pluck('id')
                                ->map(fn ($id) => (int) $id)
                                ->all();

                            $this->assertSame(
                                $expectedSecondPage,
                                $actualIds
                            );

                            // Акти першої сторінки не повторюються.

                            $this->assertEmpty(
                                array_intersect(
                                    $expectedFirstPage,
                                    $actualIds
                                )
                            );

                            return true;
                        }
                    )
                    ->etc()
            );

            $this->setClinicSchema();

            // Перегляд списку не змінює дані.

            $this->assertSame(
                $before,
                $this->snapshot()
            );

            $this->assertSame(1, DB::transactionLevel());

        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        }

        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_act_posting_is_atomic_via_http(): void
    {
        $this->assertSame(0, DB::transactionLevel());

        DB::beginTransaction();

        try {
            // ==========================================
            // ARRANGE
            // ==========================================

            $this->authenticateClinicUser('act-edit');

            $originalAct = DB::table('acts')
                ->where('id', self::ACT_ID)
                ->first();

            $this->assertNotNull($originalAct);
            $this->assertSame('draft', $originalAct->status);

            $this->assertSame(
                self::FILIAL_ID,
                (int) $originalAct->filial_id
            );

            $payload = [
                'act_number' => $originalAct->act_number,
                'act_date' => '2026-12-14 10:15:00',
                'patient_id' => $originalAct->patient_id,
                'doctor_id' => $originalAct->doctor_id,
                'visit_id' => null,
                'status' => 'posted',

                'rows' => [
                    [
                        'row_id' => 'http-atomic-posting-001',
                        'pricing_id' => 19,
                        'quantity' => '1',

                        'components' => [
                            [
                                'material_id' => 2,
                                'quantity' => '1.0000',
                                'mark_up' => '25.0000',
                            ],
                            [
                                'material_id' => 13,
                                'quantity' => '1.0000',
                                'mark_up' => '15.0000',
                            ],
                            [
                                'material_id' => 16,
                                'quantity' => '1.0000',
                                'mark_up' => '40.0000',
                            ],
                            [
                                'material_id' => 29,
                                'quantity' => '1.0000',
                                'mark_up' => '25.0000',
                            ],
                        ],
                    ],
                ],
            ];

            // Запрещаем создание новых финансовых
            // записей материалов.

            DB::statement("
            ALTER TABLE act_material_financials
            ADD CONSTRAINT test_http_posting_failure
            CHECK (FALSE) NOT VALID
        ");

            $before = $this->snapshot();

            // Laravel не должен перехватывать исключение.
            $this->withoutExceptionHandling();

            // ==========================================
            // ACT
            // ==========================================

            $exception = null;

            try {
                $this->post(
                    route('act.updated'),
                    [
                        'id' => self::ACT_ID,
                        'payload' => $payload,
                    ]
                );
            } catch (QueryException $e) {
                $exception = $e;
            }

            // ==========================================
            // ASSERT — EXPECTED FAILURE
            // ==========================================

            $this->assertNotNull(
                $exception,
                'Posting must fail during financial recording.'
            );

            $this->assertSame(
                '23514',
                (string) $exception->getCode()
            );

            $this->assertStringContainsString(
                'test_http_posting_failure',
                $exception->getMessage()
            );

            $this->assertStringContainsString(
                'act_material_financials',
                $exception->getSql()
            );

            // Внешняя тестовая транзакция ещё открыта.

            $this->assertSame(1, DB::transactionLevel());

            $this->setClinicSchema();

            // ==========================================
            // ASSERT — APPLICATION ROLLBACK
            // ==========================================

            $after = $this->snapshot();

            foreach ($before as $table => $checksum) {
                $this->assertSame(
                    $checksum,
                    $after[$table],
                    "Failed posting modified {$table}."
                );
            }

            $restoredAct = DB::table('acts')
                ->where('id', self::ACT_ID)
                ->first();

            $this->assertNotNull($restoredAct);

            $this->assertSame(
                'draft',
                $restoredAct->status
            );

            $this->assertEquals(
                $originalAct,
                $restoredAct
            );

        } finally {
            $this->withExceptionHandling();

            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        }

        $this->assertSame(0, DB::transactionLevel());
    }


    public function test_cannot_create_act_without_permission(): void
    {
        $this->assertCannotSaveActWithoutPermission(
            null,
            'draft',
            'act-create'
        );
    }

    public function test_cannot_create_posted_act_without_permission(): void
    {
        $this->assertCannotSaveActWithoutPermission(
            null,
            'posted',
            'act-create'
        );
    }

    public function test_cannot_update_act_without_permission(): void
    {
        $this->assertCannotSaveActWithoutPermission(
            self::ACT_ID,
            'draft',
            'act-edit'
        );
    }

    public function test_cannot_post_act_without_permission(): void
    {
        $this->assertCannotSaveActWithoutPermission(
            self::ACT_ID,
            'posted',
            'act-edit'
        );
    }

    private function assertCannotSaveActWithoutPermission(
        ?int $actId,
        string $status,
        string $permission
    ): void {
        $this->assertSame(0, DB::transactionLevel());

        DB::beginTransaction();

        try {
            // ARRANGE

            $this->authenticateClinicUserWithoutPermission(
                $permission
            );

            $originalAct = DB::table('acts')
                ->where('id', self::ACT_ID)
                ->first();

            $this->assertNotNull($originalAct);
            $this->assertSame('draft', $originalAct->status);

            $this->assertSame(
                self::FILIAL_ID,
                (int) $originalAct->filial_id
            );

            $payload = [
                'act_number' => $actId === null
                    ? '161226-0099002'
                    : $originalAct->act_number,

                'act_date' => '2026-12-14 10:15:00',
                'patient_id' => $originalAct->patient_id,
                'doctor_id' => $originalAct->doctor_id,
                'visit_id' => null,
                'status' => $status,
                'rows' => [
                    [
                        'row_id' => 'http-permission-001',
                        'pricing_id' => 19,
                        'quantity' => '1',
                        'components' => [
                            [
                                'material_id' => 2,
                                'quantity' => '1.0000',
                                'mark_up' => '25.0000',
                            ],
                        ],
                    ],
                ],
            ];

            $requestData = [
                'payload' => $payload,
            ];

            if ($actId !== null) {
                $requestData['id'] = $actId;
            }

            // Снимок всех семи таблиц.

            $before = $this->snapshot();

            // ACT

            $response = $this->post(
                route('act.updated'),
                $requestData
            );

            // ASSERT — HTTP.

            $response->assertForbidden();

            $response->assertSessionMissing('success');

            $this->setClinicSchema();

            // ASSERT — база данных не изменилась.

            $after = $this->snapshot();

            foreach ($before as $table => $checksum) {
                $this->assertSame(
                    $checksum,
                    $after[$table],
                    "Unauthorized request modified {$table}."
                );
            }

            $this->assertSame(1, DB::transactionLevel());

        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        }

        $this->assertSame(0, DB::transactionLevel());
    }

    private function authenticateClinicUser(
        string $permission = 'act-create'
    ): void {
        $user = User::find(self::USER_ID);

        $this->assertNotNull(
            $user,
            'Test user not found.'
        );

        // Авторизуем реального пользователя.
        $this->actingAs($user);

        // Имитируем выбранную клинику и филиал.
        $this->withSession([
            'clinic_id' => self::CLINIC_ID,
            'filial_id' => self::FILIAL_ID,
        ]);

        // Проверяем права пользователя.
        $this->assertTrue(
            $user->canClinic($permission),
            "Test user has no {$permission} permission."
        );
    }

    private function assertMoney(
        string $expected,
        mixed $actual,
        string $message = ''
    ): void {
        $this->assertNotNull($actual, $message);

        $this->assertSame(
            0,
            bccomp((string) $actual, $expected, 2),
            $message ?: "Expected {$expected}, got {$actual}"
        );
    }

    private function actNumberSequenceState(): array
    {
        $sequence = DB::selectOne("
        SELECT last_value, is_called
        FROM clinic_1.act_number_seq
    ");

        return [
            'last_value' => (int) $sequence->last_value,
            'is_called' => (bool) $sequence->is_called,
        ];
    }


    private function snapshot(): array
    {
        $tables = [
            'acts',
            'act_items',
            'store_batches',
            'store_balances',
            'store_movements',
            'act_service_financials',
            'act_material_financials',
        ];

        $snapshot = [];

        foreach ($tables as $table) {
            $snapshot[$table] = DB::selectOne("
            SELECT md5(
                COALESCE(
                    string_agg(data, ',' ORDER BY data),
                    ''
                )
            ) AS checksum
            FROM (
                SELECT row_to_json(t)::text AS data
                FROM {$table} t
            ) rows_data
        ")->checksum;
        }

        return $snapshot;
    }


    public function test_cannot_update_act_from_another_filial_via_http(): void
    {
        $this->assertCannotSaveActFromAnotherFilial('draft');
    }

    public function test_cannot_post_act_from_another_filial_via_http(): void
    {
        $this->assertCannotSaveActFromAnotherFilial('posted');
    }

    private function assertCannotSaveActFromAnotherFilial(
        string $status
    ): void {
        $this->assertSame(0, DB::transactionLevel());

        DB::beginTransaction();

        try {
            // ARRANGE

            $this->authenticateClinicUser('act-edit');

            $originalAct = DB::table('acts')
                ->where('id', self::ACT_ID)
                ->first();

            $this->assertNotNull($originalAct);
            $this->assertSame('draft', $originalAct->status);

            $this->assertSame(
                self::FILIAL_ID,
                (int) $originalAct->filial_id
            );

            // Временно переносим акт в другой филиал.

            DB::table('acts')
                ->where('id', self::ACT_ID)
                ->update([
                    'filial_id' => self::OTHER_FILIAL_ID,
                ]);

            $foreignAct = DB::table('acts')
                ->where('id', self::ACT_ID)
                ->first();

            $this->assertNotNull($foreignAct);

            $this->assertSame(
                self::OTHER_FILIAL_ID,
                (int) $foreignAct->filial_id
            );

            // Пользователь остаётся в первом филиале.

            $this->assertSame(
                self::FILIAL_ID,
                (int) session('filial_id')
            );

            $payload = [
                'act_number' => $foreignAct->act_number,
                'act_date' => '2026-12-14 10:15:00',
                'patient_id' => $foreignAct->patient_id,
                'doctor_id' => $foreignAct->doctor_id,
                'visit_id' => null,
                'status' => $status,
                'rows' => [
                    [
                        'row_id' => 'http-foreign-filial-001',
                        'pricing_id' => 19,
                        'quantity' => '5',
                        'components' => [
                            [
                                'material_id' => 2,
                                'quantity' => '1.0000',
                                'mark_up' => '25.0000',
                            ],
                        ],
                    ],
                ],
            ];

            // Снимок состояния после подготовки данных,
            // но до HTTP-запроса.

            $before = $this->snapshot();

            // ACT

            $response = $this->post(
                route('act.updated'),
                [
                    'id' => self::ACT_ID,
                    'payload' => $payload,
                ]
            );

            // ASSERT — HTTP.

            $response->assertRedirect();

            $response->assertSessionHasErrors([
                'act' => 'Акт не знайдено.',
            ]);

            $response->assertSessionMissing('success');

            $this->setClinicSchema();

            // ASSERT — ни одна таблица не изменилась.

            $after = $this->snapshot();

            foreach ($before as $table => $checksum) {
                $this->assertSame(
                    $checksum,
                    $after[$table],
                    "Foreign filial request modified {$table}."
                );
            }

            $this->assertSame(1, DB::transactionLevel());

        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        }

        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_can_update_act_draft_via_http(): void
    {
        DB::beginTransaction();

        try {
            // ARRANGE
            $this->authenticateClinicUser('act-edit');

            $originalAct = DB::table('acts')
                ->where('id', self::ACT_ID)
                ->first();

            $this->assertNotNull($originalAct);
            $this->assertSame('draft', $originalAct->status);

            $payload = [
                'act_number' => '161226-0099003',
                'act_date' => '2026-12-14 10:15:00',
                'patient_id' => $originalAct->patient_id,
                'doctor_id' => $originalAct->doctor_id,
                'visit_id' => null,
                'status' => 'draft',
                'rows' => [
                    [
                        'row_id' => 'http-update-001',
                        'pricing_id' => 19,
                        'quantity' => '1',
                        'components' => [],
                    ],
                    [
                        'row_id' => 'http-update-002',
                        'pricing_id' => 21,
                        'quantity' => '1',
                        'components' => [],
                    ],
                ],
            ];

            $actsCount = DB::table('acts')->count();
            $sequenceBefore = $this->actNumberSequenceState();

            // ACT
            $response = $this->post(
                route('act.updated'),
                [
                    'id' => self::ACT_ID,
                    'payload' => $payload,
                ]
            );

            // ASSERT — HTTP
            $response->assertSessionHasNoErrors();

            $response->assertRedirect(
                route('act.index')
            );

            $response->assertSessionHas(
                'success',
                'Акт успішно збережено.'
            );

            $this->setClinicSchema();

            // ASSERT — акт
            $act = DB::table('acts')
                ->where('id', self::ACT_ID)
                ->first();

            $this->assertNotNull($act);
            $this->assertSame('draft', $act->status);

            // Номер існуючого акта не змінюється.
            $this->assertSame(
                $originalAct->act_number,
                $act->act_number
            );

            $this->assertNotSame(
                $payload['act_number'],
                $act->act_number
            );

            // Послідовність не витрачається повторно.
            $this->assertSame(
                $sequenceBefore,
                $this->actNumberSequenceState(),
                'Updating draft consumed an act number.'
            );

            $this->assertSame(
                self::ACT_ID,
                (int) $act->id
            );

            $this->assertSame(
                self::FILIAL_ID,
                (int) $act->filial_id
            );

            // Новый акт не должен создаваться.
            $this->assertSame(
                $actsCount,
                DB::table('acts')->count()
            );

            $this->assertMoney(
                '200.00',
                $act->total_amount
            );

            // ASSERT — позиции акта
            $items = DB::table('act_items')
                ->where('act_id', self::ACT_ID)
                ->get();

            $this->assertCount(2, $items);

            $firstItem = $items->firstWhere('service_id', 19);
            $secondItem = $items->firstWhere('service_id', 21);

            $this->assertNotNull($firstItem);
            $this->assertNotNull($secondItem);

            $this->assertMoney('1.00', $firstItem->qty);
            $this->assertMoney('1.00', $secondItem->qty);

            $this->assertMoney('150.00', $firstItem->total);
            $this->assertMoney('50.00', $secondItem->total);

            // ASSERT — отсутствие складских движений
            $this->assertFalse(
                DB::table('store_movements')
                    ->where('document_type', 'act')
                    ->where('document_id', self::ACT_ID)
                    ->exists()
            );

            // ASSERT — отсутствие финансовых записей услуг.
            $this->assertFalse(
                DB::table('act_service_financials')
                    ->where('act_id', self::ACT_ID)
                    ->exists()
            );

// ASSERT — отсутствие финансовых записей материалов.
            $this->assertFalse(
                DB::table('act_material_financials as amf')
                    ->join(
                        'act_service_financials as asf',
                        'asf.id',
                        '=',
                        'amf.act_service_financial_id'
                    )
                    ->where('asf.act_id', self::ACT_ID)
                    ->exists()
            );

            // ASSERT — отсутствие финансовых записей
//            foreach ([
//                         'act_service_financials',
//                         'act_material_financials',
//                     ] as $table) {
//                $this->assertFalse(
//                    DB::table($table)
//                        ->where('act_id', self::ACT_ID)
//                        ->exists()
//                );
//            }

            $this->assertSame(1, DB::transactionLevel());

        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        }

        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_cannot_update_posted_act_via_http(): void
    {
        DB::beginTransaction();

        try {
            // ARRANGE
            $this->authenticateClinicUser('act-edit');

            $originalAct = DB::table('acts')
                ->where('id', self::POSTED_ACT_ID)
                ->first();

            $this->assertNotNull($originalAct);
            $this->assertSame('posted', $originalAct->status);

            $originalItems = DB::table('act_items')
                ->where('act_id', self::POSTED_ACT_ID)
                ->orderBy('id')
                ->get()
                ->toArray();

            $payload = [
                'act_number' => $originalAct->act_number,
                'act_date' => '2026-12-14 10:15:00',
                'patient_id' => $originalAct->patient_id,
                'doctor_id' => $originalAct->doctor_id,
                'visit_id' => null,
                'status' => 'draft',
                'rows' => [
                    [
                        'row_id' => 'http-posted-001',
                        'pricing_id' => 19,
                        'quantity' => '5',
                        'components' => [],
                    ],
                ],
            ];

            // ACT
            $response = $this->post(
                route('act.updated'),
                [
                    'id' => self::POSTED_ACT_ID,
                    'payload' => $payload,
                ]
            );

            // ASSERT — HTTP
            $response->assertRedirect();
//            $response->assertSessionHasErrors();
            $response->assertSessionHasErrors([
                'act' => 'Акт проведено, оновлення заборонено.',
            ]);
            $response->assertSessionMissing('success');

//            dump(session('errors')->getBag('default')->toArray());

            $this->setClinicSchema();

            // ASSERT — шапка акта не изменилась.
            $currentAct = DB::table('acts')
                ->where('id', self::POSTED_ACT_ID)
                ->first();

            $this->assertEquals(
                $originalAct,
                $currentAct,
                'Posted act was modified.'
            );

            // ASSERT — позиции акта не изменились.
            $currentItems = DB::table('act_items')
                ->where('act_id', self::POSTED_ACT_ID)
                ->orderBy('id')
                ->get()
                ->toArray();

            $this->assertEquals(
                $originalItems,
                $currentItems,
                'Posted act items were modified.'
            );

            $this->assertSame(1, DB::transactionLevel());

        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        }

        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_can_post_act_via_http(): void
    {
        $this->assertSame(0, DB::transactionLevel());

        DB::beginTransaction();

        try {
            // ARRANGE
            $this->authenticateClinicUser('act-edit');

            $originalAct = DB::table('acts')
                ->where('id', self::ACT_ID)
                ->first();

            $this->assertNotNull($originalAct);
            $this->assertSame('draft', $originalAct->status);

            $payload = [
                'act_number' => '161226-0099004',
                'act_date' => $originalAct->act_date,
                'patient_id' => $originalAct->patient_id,
                'doctor_id' => $originalAct->doctor_id,
                'visit_id' => $originalAct->visit_id,
                'status' => 'posted',
                'rows' => [
                    [
                        'row_id' => 'http-posting-001',
                        'pricing_id' => 19,
                        'quantity' => '1',
                        'components' => [
                            [
                                'material_id' => 2,
                                'quantity' => '1.0000',
                                'mark_up' => '25.0000',
                            ],
                            [
                                'material_id' => 13,
                                'quantity' => '1.0000',
                                'mark_up' => '15.0000',
                            ],
                            [
                                'material_id' => 16,
                                'quantity' => '1.0000',
                                'mark_up' => '40.0000',
                            ],
                            [
                                'material_id' => 29,
                                'quantity' => '1.0000',
                                'mark_up' => '25.0000',
                            ],
                        ],
                    ],
                ],
            ];

            $actsCount = DB::table('acts')->count();
            $sequenceBefore = $this->actNumberSequenceState();

            // ACT — проводим акт через HTTP.

            $response = $this->post(
                route('act.updated'),
                [
                    'id' => self::ACT_ID,
                    'payload' => $payload,
                ]
            );

            // ASSERT — HTTP.

            $response->assertSessionHasNoErrors();

            $response->assertRedirect(
                route('act.index')
            );

            $response->assertSessionHas(
                'success',
                'Акт успішно проведено.'
            );

            $this->setClinicSchema();

            // ASSERT — шапка акта.

            $act = DB::table('acts')
                ->where('id', self::ACT_ID)
                ->first();

            $this->assertNotNull($act);
            $this->assertSame('posted', $act->status);

            // Номер існуючого акта не змінюється.
            $this->assertSame(
                $originalAct->act_number,
                $act->act_number
            );

            $this->assertNotSame(
                $payload['act_number'],
                $act->act_number
            );

            // Послідовність не витрачається повторно.
            $this->assertSame(
                $sequenceBefore,
                $this->actNumberSequenceState(),
                'Posting existing draft consumed an act number.'
            );

            $this->assertSame(
                self::FILIAL_ID,
                (int) $act->filial_id
            );

            $this->assertSame(
                $actsCount,
                DB::table('acts')->count()
            );

            $this->assertMoney(
                '432.92',
                $act->total_amount
            );

            // ASSERT — позиции акта.

            $items = DB::table('act_items')
                ->where('act_id', self::ACT_ID)
                ->get();

            $this->assertCount(1, $items);

            $item = $items->first();

            $this->assertSame(
                19,
                (int) $item->service_id
            );

            $this->assertMoney('432.92', $item->total);

            $components = json_decode(
                $item->components,
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            $this->assertCount(4, $components);

            // ASSERT — складские движения.

            $movements = DB::table('store_movements')
                ->where('document_type', 'act')
                ->where('document_id', self::ACT_ID)
                ->get();

            $this->assertCount(6, $movements);

            $this->assertMoney(
                '226.53',
                $movements->sum('cost_amount')
            );

            $this->assertTrue(
                $movements->every(
                    fn ($movement) =>
                        (int) $movement->direction === -1
                )
            );

            $this->assertTrue(
                $movements->every(
                    fn ($movement) =>
                        (int) $movement->act_item_id === (int) $item->id
                )
            );

            // ASSERT — финансы услуг.

            $financials = DB::table('act_service_financials')
                ->where('act_id', self::ACT_ID)
                ->get();

            $this->assertCount(1, $financials);

            $financial = $financials->first();

            $expectedFinancials = [
                'service_amount' => '150.00',
                'materials_cost' => '226.53',
                'materials_amount' => '282.92',
                'materials_margin' => '56.39',
                'gross_revenue' => '432.92',
                'discount_amount' => '0.00',
                'revenue_amount' => '432.92',
                'gross_margin' => '206.39',
            ];

            foreach ($expectedFinancials as $field => $expected) {
                $this->assertMoney(
                    $expected,
                    $financial->$field,
                    $field
                );
            }

            // ASSERT — финансы материалов.

            $details = DB::table('act_material_financials')
                ->where(
                    'act_service_financial_id',
                    $financial->id
                )
                ->get();

            $this->assertCount(6, $details);

            $this->assertMoney(
                '226.53',
                $details->sum('cost_amount')
            );

            $this->assertMoney(
                '282.92',
                $details->sum('revenue_amount')
            );

            $this->assertMoney(
                '56.39',
                $details->sum('margin_amount')
            );

            // Каждому складскому движению должна
            // соответствовать финансовая запись.

            $movementIds = $movements
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->sort()
                ->values()
                ->all();

            $financialMovementIds = $details
                ->pluck('movement_id')
                ->map(fn ($id) => (int) $id)
                ->sort()
                ->values()
                ->all();

            $this->assertSame(
                $movementIds,
                $financialMovementIds
            );

            // Внешняя тестовая транзакция не закрыта.

            $this->assertSame(1, DB::transactionLevel());

        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        }

        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_cannot_repost_act_via_http(): void
    {
        DB::beginTransaction();

        try {
            // ARRANGE
            $this->authenticateClinicUser('act-edit');

            $originalAct = DB::table('acts')
                ->where('id', self::POSTED_ACT_ID)
                ->first();

            $this->assertNotNull($originalAct);
            $this->assertSame('posted', $originalAct->status);

            $originalItems = DB::table('act_items')
                ->where('act_id', self::POSTED_ACT_ID)
                ->orderBy('id')
                ->get()
                ->toArray();

            $payload = [
                'act_number' => $originalAct->act_number,
                'act_date' => '2026-12-14 10:15:00',
                'patient_id' => $originalAct->patient_id,
                'doctor_id' => $originalAct->doctor_id,
                'visit_id' => null,
                'status' => 'posted',
                'rows' => [
                    [
                        'row_id' => 'http-posted-001',
                        'pricing_id' => 19,
                        'quantity' => '5',
                        'components' => [],
                    ],
                ],
            ];

            // ACT
            $response = $this->post(
                route('act.updated'),
                [
                    'id' => self::POSTED_ACT_ID,
                    'payload' => $payload,
                ]
            );

            // ASSERT — HTTP
            $response->assertRedirect();
//            $response->assertSessionHasErrors();
            $response->assertSessionHasErrors([
                'act' => 'Акт проведено, оновлення заборонено.',
            ]);
            $response->assertSessionMissing('success');

//            dump(session('errors')->getBag('default')->toArray());

            $this->setClinicSchema();

            // ASSERT — шапка акта не изменилась.
            $currentAct = DB::table('acts')
                ->where('id', self::POSTED_ACT_ID)
                ->first();

            $this->assertEquals(
                $originalAct,
                $currentAct,
                'Posted act was modified.'
            );

            // ASSERT — позиции акта не изменились.
            $currentItems = DB::table('act_items')
                ->where('act_id', self::POSTED_ACT_ID)
                ->orderBy('id')
                ->get()
                ->toArray();

            $this->assertEquals(
                $originalItems,
                $currentItems,
                'Posted act items were modified.'
            );

            $this->assertSame(1, DB::transactionLevel());

        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        }

        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_can_create_act_draft_via_http(): void
    {
        $this->assertSame(0, DB::transactionLevel());

        DB::beginTransaction();

        try {
            // ARRANGE — подготавливаем данные.

            $this->authenticateClinicUser();

            $originalAct = DB::table('acts')
                ->where('id', self::ACT_ID)
                ->first();

            $this->assertNotNull($originalAct);

            $actNumber = '161226-0099001';

            $payload = [
                'act_number' => $actNumber,
                'act_date' => '2026-12-14 10:15:00',
                'patient_id' => $originalAct->patient_id,
                'doctor_id' => $originalAct->doctor_id,
                'visit_id' => null,
                'status' => 'draft',
                'rows' => [
                    [
                        'row_id' => 'http-draft-001',
                        'pricing_id' => 19,
                        'quantity' => '1',
                        'components' => [],
                    ],
                ],
            ];

            // Убеждаемся, что такого акта ещё нет.
            $this->assertFalse(
                DB::table('acts')
                    ->where('filial_id', self::FILIAL_ID)
                    ->where('act_number', $actNumber)
                    ->exists()
            );

            $actsCountBefore = DB::table('acts')->count();

            $sequenceBefore = $this->actNumberSequenceState();

            $expectedSequenceNumber = $sequenceBefore['last_value']
                + ($sequenceBefore['is_called'] ? 1 : 0);

            $expectedActNumber = now()->format('dmy') . '-' . str_pad(
                    (string) $expectedSequenceNumber,
                    7,
                    '0',
                    STR_PAD_LEFT
                );

            // ACT — отправляем настоящий HTTP-запрос.

            $response = $this->post(
                route('act.updated'),
                [
                    'payload' => $payload,
                ]
            );

            // ASSERT — проверяем HTTP-ответ.

            $response->assertSessionHasNoErrors();

            $response->assertRedirect(
                route('act.index')
            );

            $response->assertSessionHas(
                'success',
                'Акт успішно збережено.'
            );

            // Восстанавливаем контекст схемы для проверки БД.
            $this->setClinicSchema();

            // Проверяем сохранённый акт.

            $act = DB::table('acts')
                ->where('filial_id', self::FILIAL_ID)
                ->where('act_number', $expectedActNumber)
                ->first();

            $this->assertNotNull($act);

// Створено рівно один новий акт.
            $this->assertSame(
                $actsCountBefore + 1,
                DB::table('acts')->count()
            );

// Номер згенеровано сервером.
            $this->assertSame(
                $expectedActNumber,
                $act->act_number
            );

// Номер, переданий клієнтом, проігноровано.
            $this->assertNotSame(
                $actNumber,
                $act->act_number
            );

// Послідовність використано рівно один раз.
            $this->assertSame(
                [
                    'last_value' => $expectedSequenceNumber,
                    'is_called' => true,
                ],
                $this->actNumberSequenceState()
            );

// Акт із клієнтським номером не створено.
            $this->assertFalse(
                DB::table('acts')
                    ->where('filial_id', self::FILIAL_ID)
                    ->where('act_number', $actNumber)
                    ->exists()
            );

            $this->assertSame('draft', $act->status);

            $this->assertSame(
                self::FILIAL_ID,
                (int) $act->filial_id
            );

            $this->assertSame(
                (int) $payload['patient_id'],
                (int) $act->patient_id
            );

            $this->assertSame(
                $payload['doctor_id'],
                $act->doctor_id
            );

            $this->assertNull($act->visit_id);

            $this->assertMoney(
                '150.00',
                $act->total_amount
            );

            // Проверяем позиции акта.

            $items = DB::table('act_items')
                ->where('act_id', $act->id)
                ->get();

            $this->assertCount(1, $items);

            $item = $items->first();

            $this->assertSame(
                19,
                (int) $item->service_id
            );

            $this->assertMoney('1.00', $item->qty);
            $this->assertMoney('150.00', $item->price);
            $this->assertMoney('150.00', $item->total);

            $this->assertSame(
                [],
                json_decode(
                    $item->components,
                    true,
                    512,
                    JSON_THROW_ON_ERROR
                )
            );

            // Черновик не должен создавать складские движения.

            $this->assertFalse(
                DB::table('store_movements')
                    ->where('document_type', 'act')
                    ->where('document_id', $act->id)
                    ->exists()
            );

            // Черновик не должен создавать финансовые записи.

            $this->assertFalse(
                DB::table('act_service_financials')
                    ->where('act_id', $act->id)
                    ->exists()
            );

            // Внешняя тестовая транзакция должна оставаться открытой.
            $this->assertSame(1, DB::transactionLevel());

        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        }

        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_can_create_act_draft_without_number_via_http(): void
    {
        $this->assertSame(0, DB::transactionLevel());

        DB::beginTransaction();

        try {
            // ARRANGE — подготавливаем данные.

            $this->authenticateClinicUser();

            $originalAct = DB::table('acts')
                ->where('id', self::ACT_ID)
                ->first();

            $this->assertNotNull($originalAct);

            $actNumber = '161226-0099001';

            $payload = [
                'act_date' => '2026-12-14 10:15:00',
                'patient_id' => $originalAct->patient_id,
                'doctor_id' => $originalAct->doctor_id,
                'visit_id' => null,
                'status' => 'draft',
                'rows' => [
                    [
                        'row_id' => 'http-draft-no-number-001',
                        'pricing_id' => 19,
                        'quantity' => '1',
                        'components' => [],
                    ],
                ],
            ];

            // Убеждаемся, что такого акта ещё нет.
            $this->assertFalse(
                DB::table('acts')
                    ->where('filial_id', self::FILIAL_ID)
                    ->where('act_number', $actNumber)
                    ->exists()
            );

            $actsCountBefore = DB::table('acts')->count();

            $sequenceBefore = $this->actNumberSequenceState();

            $expectedSequenceNumber = $sequenceBefore['last_value']
                + ($sequenceBefore['is_called'] ? 1 : 0);

            $expectedActNumber = now()->format('dmy') . '-' . str_pad(
                    (string) $expectedSequenceNumber,
                    7,
                    '0',
                    STR_PAD_LEFT
                );

            // ACT — отправляем настоящий HTTP-запрос.

            $response = $this->post(
                route('act.updated'),
                [
                    'payload' => $payload,
                ]
            );

            // ASSERT — проверяем HTTP-ответ.

            $response->assertSessionHasNoErrors();

            $response->assertRedirect(
                route('act.index')
            );

            $response->assertSessionHas(
                'success',
                'Акт успішно збережено.'
            );

            // Восстанавливаем контекст схемы для проверки БД.
            $this->setClinicSchema();

            // Проверяем сохранённый акт.

            $act = DB::table('acts')
                ->where('filial_id', self::FILIAL_ID)
                ->where('act_number', $expectedActNumber)
                ->first();

            $this->assertNotNull($act);

// Створено рівно один новий акт.
            $this->assertSame(
                $actsCountBefore + 1,
                DB::table('acts')->count()
            );

// Номер згенеровано сервером.
            $this->assertSame(
                $expectedActNumber,
                $act->act_number
            );

// Номер, переданий клієнтом, проігноровано.
            $this->assertNotSame(
                $actNumber,
                $act->act_number
            );

// Послідовність використано рівно один раз.
            $this->assertSame(
                [
                    'last_value' => $expectedSequenceNumber,
                    'is_called' => true,
                ],
                $this->actNumberSequenceState()
            );

// Акт із клієнтським номером не створено.
            $this->assertFalse(
                DB::table('acts')
                    ->where('filial_id', self::FILIAL_ID)
                    ->where('act_number', $actNumber)
                    ->exists()
            );

            $this->assertSame('draft', $act->status);

            $this->assertSame(
                self::FILIAL_ID,
                (int) $act->filial_id
            );

            $this->assertSame(
                (int) $payload['patient_id'],
                (int) $act->patient_id
            );

            $this->assertSame(
                $payload['doctor_id'],
                $act->doctor_id
            );

            $this->assertNull($act->visit_id);

            $this->assertMoney(
                '150.00',
                $act->total_amount
            );

            // Проверяем позиции акта.

            $items = DB::table('act_items')
                ->where('act_id', $act->id)
                ->get();

            $this->assertCount(1, $items);

            $item = $items->first();

            $this->assertSame(
                19,
                (int) $item->service_id
            );

            $this->assertMoney('1.00', $item->qty);
            $this->assertMoney('150.00', $item->price);
            $this->assertMoney('150.00', $item->total);

            $this->assertSame(
                [],
                json_decode(
                    $item->components,
                    true,
                    512,
                    JSON_THROW_ON_ERROR
                )
            );

            // Черновик не должен создавать складские движения.

            $this->assertFalse(
                DB::table('store_movements')
                    ->where('document_type', 'act')
                    ->where('document_id', $act->id)
                    ->exists()
            );

            // Черновик не должен создавать финансовые записи.

            $this->assertFalse(
                DB::table('act_service_financials')
                    ->where('act_id', $act->id)
                    ->exists()
            );

            // Внешняя тестовая транзакция должна оставаться открытой.
            $this->assertSame(1, DB::transactionLevel());

        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        }

        $this->assertSame(0, DB::transactionLevel());
    }

    private function withCreateFormTransaction(\Closure $callback): void
    {
        $this->assertSame(0, DB::transactionLevel());
        DB::beginTransaction();

        try {
            $callback();
            $this->assertSame(1, DB::transactionLevel());
        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        }

        $this->assertSame(0, DB::transactionLevel());
    }

    private function createFormSnapshot(): array
    {
        return [
            'documents' => $this->snapshot(),
            'sequence' => $this->actNumberSequenceState(),
            'visits' => DB::selectOne("SELECT md5(COALESCE(string_agg(row_to_json(s)::text, ',' ORDER BY s.id), '')) AS checksum FROM schedulers s")->checksum,
        ];
    }

    private function insertCreateFormVisit(array $overrides = []): int
    {
        $act = DB::table('acts')->where('id', self::ACT_ID)->first();
        $this->assertNotNull($act);

        return (int) DB::table('schedulers')->insertGetId(array_replace([
            'title' => 'Act create regression test',
            'clinic_id' => self::CLINIC_ID,
            'filial_id' => self::FILIAL_ID,
            'patient_id' => $act->patient_id,
            'doctor_id' => $act->doctor_id,
            'event_date' => '2026-12-14',
            'event_time_from' => '10:15:00',
            'event_time_to' => '10:30:00',
            'services' => '[]',
        ], $overrides));
    }

    private function assertCreateFormUnchanged(array $before): void
    {
        $this->setClinicSchema();
        $this->assertSame($before, $this->createFormSnapshot());
    }

    public function test_can_open_act_create_form(): void
    {
        $this->withCreateFormTransaction(function () {
            $this->authenticateClinicUser('act-create');
            $before = $this->createFormSnapshot();

            $this->get(route('act.create'))->assertOk()->assertInertia(
                fn (Assert $page) => $page->component('Act/Create')
                    ->where('formData.status', 'draft')
                    ->where('formData.act_number', null)
                    ->missing('formData.id')
                    ->has('formData.act_date')
                    ->has('clinicData')->has('patientsData')->has('customerData')
                    ->has('visitsData')->has('unitsData')->has('typeData')
                    ->has('statusData', 2)
                    ->where('statusData.0.id', 'draft')
                    ->where('statusData.1.id', 'posted')->etc()
            );

            $this->assertCreateFormUnchanged($before);
        });
    }

    public function test_cannot_open_act_create_without_permission(): void
    {
        $this->withCreateFormTransaction(function () {
            $this->authenticateClinicUserWithoutPermission('act-create');
            $before = $this->createFormSnapshot();
            $this->get(route('act.create'))->assertForbidden();
            $this->assertCreateFormUnchanged($before);
        });
    }

    public function test_act_create_contains_only_current_filial_visits(): void
    {
        $this->withCreateFormTransaction(function () {
            $this->authenticateClinicUser('act-create');
            $date = \Illuminate\Support\Carbon::parse(DB::table('schedulers')->max('event_date') ?? now())->addDay()->toDateString();
            $own = $this->insertCreateFormVisit(['event_date' => $date]);
            $foreign = $this->insertCreateFormVisit(['event_date' => $date, 'filial_id' => self::OTHER_FILIAL_ID]);
            $unassigned = $this->insertCreateFormVisit(['event_date' => $date, 'filial_id' => null]);
            // Некоректний clinic_id у поточній схемі також не повинен потрапити у форму.
            $otherClinic = $this->insertCreateFormVisit(['event_date' => $date, 'clinic_id' => self::CLINIC_ID + 1]);
            $expected = DB::table('schedulers')->where('clinic_id', self::CLINIC_ID)
                ->where('filial_id', self::FILIAL_ID)->orderByDesc('event_date')
                ->orderByDesc('event_time_from')->orderByDesc('id')->limit(100)
                ->pluck('id')->map(fn ($id) => (int) $id)->all();
            $this->assertContains($own, $expected);
            $before = $this->createFormSnapshot();

            $this->get(route('act.create'))->assertOk()->assertInertia(
                fn (Assert $page) => $page->component('Act/Create')
                    ->where('visitsData', function ($rows) use ($expected, $foreign, $unassigned, $otherClinic) {
                        $ids = collect($rows)->pluck('id')->map(fn ($id) => (int) $id)->all();
                        $this->assertSame($expected, $ids);
                        $this->assertEmpty(array_intersect([$foreign, $unassigned, $otherClinic], $ids));
                        return true;
                    })->etc()
            );
            $this->assertCreateFormUnchanged($before);
        });
    }

    public function test_can_create_act_from_visit(): void
    {
        $this->withCreateFormTransaction(function () {
            $this->authenticateClinicUser('act-create');
            $services = [['pricing_id' => 19, 'quantity' => 1]];
            $id = $this->insertCreateFormVisit(['services' => json_encode($services, JSON_THROW_ON_ERROR)]);
            $visit = DB::table('schedulers')->where('id', $id)->first();
            $before = $this->createFormSnapshot();

            $this->get(route('act.create', ['visit_id' => $id]))->assertOk()->assertInertia(
                fn (Assert $page) => $page->component('Act/Create')
                    ->where('formData.visit_id', $id)
                    ->where('formData.patient_id', (int) $visit->patient_id)
                    ->where('formData.doctor_id', $visit->doctor_id === null ? null : (int) $visit->doctor_id)
                    ->where('formData.act_date', '2026-12-14 10:15:00')
                    ->where('formData.act_number', null)
                    ->where('visitsData', function ($rows) use ($id, $services) {
                        $matches = collect($rows)->filter(fn ($row) => (int) $row['id'] === $id);
                        $this->assertCount(1, $matches);
                        $this->assertSame($services, $matches->first()['services']);
                        return true;
                    })->etc()
            );
            $this->assertCreateFormUnchanged($before);
        });
    }

    public function test_can_create_act_from_old_visit(): void
    {
        $this->withCreateFormTransaction(function () {
            $this->authenticateClinicUser('act-create');
            $id = $this->insertCreateFormVisit(['event_date' => '2020-01-01']);
            for ($i = 0; $i < 100; $i++) {
                $this->insertCreateFormVisit(['event_date' => '2026-12-14']);
            }
            $recent = DB::table('schedulers')->where('clinic_id', self::CLINIC_ID)
                ->where('filial_id', self::FILIAL_ID)->orderByDesc('event_date')
                ->orderByDesc('event_time_from')->orderByDesc('id')->limit(100)
                ->pluck('id')->map(fn ($id) => (int) $id)->all();
            $this->assertCount(100, $recent);
            $this->assertNotContains($id, $recent);
            $before = $this->createFormSnapshot();

            $this->get(route('act.create', ['visit_id' => $id]))->assertOk()->assertInertia(
                fn (Assert $page) => $page->component('Act/Create')
                    ->where('formData.visit_id', $id)
                    ->where('formData.act_date', '2020-01-01 10:15:00')
                    ->where('formData.act_number', null)
                    ->has('visitsData', 101)
                    ->where('visitsData', fn ($rows) => collect($rows)->pluck('id')
                        ->map(fn ($value) => (int) $value)->all() === array_merge([$id], $recent))
                    ->etc()
            );
            $this->assertCreateFormUnchanged($before);
        });
    }

    public function test_cannot_create_act_from_another_filial_visit(): void
    {
        $this->withCreateFormTransaction(function () {
            $this->authenticateClinicUser('act-create');
            $id = $this->insertCreateFormVisit(['filial_id' => self::OTHER_FILIAL_ID]);
            $before = $this->createFormSnapshot();
            $this->get(route('act.create', ['visit_id' => $id]))->assertNotFound();
            $this->assertCreateFormUnchanged($before);
        });
    }

    public function test_cannot_create_act_from_nonexistent_visit(): void
    {
        $this->withCreateFormTransaction(function () {
            $this->authenticateClinicUser('act-create');
            $id = (int) DB::table('schedulers')->max('id') + 1;
            $this->assertFalse(DB::table('schedulers')->where('id', $id)->exists());
            $before = $this->createFormSnapshot();
            $this->get(route('act.create', ['visit_id' => $id]))->assertNotFound();
            $this->assertCreateFormUnchanged($before);
        });
    }

    public function test_cannot_create_act_with_invalid_visit_id(): void
    {
        $this->withCreateFormTransaction(function () {
            $this->authenticateClinicUser('act-create');
            $before = $this->createFormSnapshot();
            foreach (['abc', '0', '-1', '1.5'] as $id) {
                $this->getJson(route('act.create', ['visit_id' => $id]))
                    ->assertUnprocessable()->assertJsonValidationErrors('visit_id');
                $this->assertCreateFormUnchanged($before);
            }
        });
    }

    public function test_breakage_can_be_posted_via_http(): void
    {
        DB::beginTransaction();
        try {
            $this->authenticateClinicUser('act-edit');
            $act = DB::table('acts')->where('id', self::ACT_ID)->sole();
            $payload = [
                'act_date' => $act->act_date, 'patient_id' => $act->patient_id,
                'doctor_id' => $act->doctor_id, 'visit_id' => null, 'status' => 'posted',
                'rows' => [['row_id' => 'http-breakage', 'pricing_id' => 19, 'quantity' => '1',
                    'components' => [['material_id' => 16, 'quantity' => '1.0000',
                        'mark_up' => '40.0000', 'broken_batch_ids' => [196]]]]],
            ];
            $this->post(route('act.updated'), ['id' => self::ACT_ID, 'payload' => $payload])
                ->assertSessionHasNoErrors()->assertRedirect(route('act.index'));
            $this->setClinicSchema();
            $act = DB::table('acts')->where('id', self::ACT_ID)->sole();
            $this->assertSame('posted', $act->status);
            $this->assertSame(0, bccomp('171.98', (string) $act->total_amount, 2));
            $financial = DB::table('act_service_financials')->where('act_id', self::ACT_ID)->sole();
            $this->assertSame(0, bccomp('298.30', (string) $financial->loss_amount, 2));
            $item = DB::table('act_items')->where('act_id', self::ACT_ID)->sole();
            $components = json_decode($item->components, true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame([196], $components[0]['broken_batch_ids']);
        } finally {
            while (DB::transactionLevel() > 0) { DB::rollBack(); }
        }
    }


    public function test_edit_restores_broken_batch_selection(): void
    {
        $before = $this->snapshot();
        DB::beginTransaction();
        try {
            $this->authenticateClinicUser('act-edit');
            $act = DB::table('acts')->where('id', self::ACT_ID)->sole();
            $payload = [
                'act_date' => $act->act_date,
                'patient_id' => $act->patient_id,
                'doctor_id' => $act->doctor_id,
                'visit_id' => null,
                'status' => 'draft',
                'rows' => $this->breakagePreviewRows(),
            ];
            $this->post(route('act.updated'), ['id' => self::ACT_ID, 'payload' => $payload])
                ->assertSessionHasNoErrors()->assertRedirect(route('act.index'));
            $this->setClinicSchema();
            $saved = $this->snapshot();
            foreach (['store_batches', 'store_balances', 'store_movements',
                'act_service_financials', 'act_material_financials'] as $table) {
                $this->assertSame($before[$table], $saved[$table]);
            }
            $this->get(route('act.edit', ['id' => self::ACT_ID]))->assertOk()
                ->assertInertia(fn (Assert $page) => $page->component('Act/Edit')
                    ->where('formData.status', 'draft')
                    ->has('formRowData', 1)
                    ->where('formRowData.0.components.0.material_id', 16)
                    ->where('formRowData.0.components.0.broken_batch_ids', [196])
                    ->etc());
            $this->setClinicSchema();
            $this->assertSame($saved, $this->snapshot());
            $this->assertSame(1, DB::transactionLevel());
        } finally {
            while (DB::transactionLevel() > 0) { DB::rollBack(); }
        }
        $this->assertSame($before, $this->snapshot());
    }

    private function breakagePreviewRows(): array
    {
        return [['row_id' => 'preview-breakage', 'pricing_id' => 19, 'quantity' => '1',
            'components' => [['material_id' => 16, 'quantity' => '1.0000',
                'mark_up' => '40.0000', 'broken_batch_ids' => [196]]]]];
    }

    public function test_fifo_preview_breakage_is_read_only(): void
    {
        $this->authenticateClinicUser('act-edit');
        $before = $this->snapshot();
        $rows = $this->breakagePreviewRows();
        $normal = $rows;
        unset($normal[0]['components'][0]['broken_batch_ids']);
        $baseline = $this->postJson('/act/fifo-preview', ['act_date' => '2026-12-14', 'rows' => $normal])
            ->assertOk()->assertJsonPath('can_post', true)->json();
        $this->setClinicSchema();
        $this->assertSame($before, $this->snapshot());
        $result = $this->postJson('/act/fifo-preview', ['act_date' => '2026-12-14', 'rows' => $rows])
            ->assertOk()->assertJsonPath('can_post', true)->json();
        $component = $result['rows'][0]['components'][0];
        $this->assertSame([196], $component['broken_batch_ids']);
        $this->assertCount(1, $component['write_offs']);
        $this->assertSame(196, (int) $component['write_offs'][0]['batch_id']);
        $this->assertMoney('19', $component['write_offs'][0]['uses_qty']);
        $this->assertMoney('298.30', $component['loss_amount']);
        $this->assertMoney('298.30', $result['totals']['loss_amount']);
        $this->assertMoney('171.98', $result['totals']['total']);
        $this->assertMoney('0', $baseline['totals']['loss_amount']);
        foreach (['total', 'materials_cost', 'materials_amount', 'gross_margin'] as $field) {
            $this->assertMoney((string) $baseline['totals'][$field], $result['totals'][$field]);
        }
        $this->assertMoney('-142.02', $result['totals']['margin_after_losses']);
        $this->setClinicSchema();
        $this->assertSame($before, $this->snapshot());
        $this->assertSame(0, DB::transactionLevel());
    }

}
