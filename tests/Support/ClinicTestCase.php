<?php

namespace Tests\Support;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

abstract class ClinicTestCase extends TestCase
{
    use DatabaseTransactions;

    protected int $clinicId = 1;
    protected int $filialId;
    protected int $roleId;

    protected User $clinicUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame(
            'dentalcare_test',
            DB::selectOne(
                'SELECT current_database() AS name'
            )->name
        );

        $this->assertTrue(
            DB::table('information_schema.schemata')
                ->where('schema_name', $this->clinicSchema())
                ->exists()
        );

        $this->assertTrue(
            DB::table('core.clinics')
                ->where('id', $this->clinicId)
                ->exists(),
            'Test clinic does not exist.'
        );
    }

    protected function clinicSchema(): string
    {
        return 'clinic_' . $this->clinicId;
    }

    protected function clinicTable(string $table): string
    {
        return $this->clinicSchema() . '.' . $table;
    }

    protected function createClinicContext(
        array $permissions = []
    ): void {
        $token = Str::uuid()->toString();

        // 1. Создаём тестового пользователя
        $userId = DB::table('core.users')->insertGetId([
            'name' => 'Test Employee',
            'first_name' => 'Test',
            'last_name' => 'Employee',
            'email' => "test-{$token}@example.test",
            'password' => Hash::make(Str::random(32)),
            'locale' => 'uk',
            'email_verified_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->clinicUser = User::findOrFail($userId);

        // 2. Привязываем пользователя к клинике
        DB::table('core.clinic_user')->insert([
            'clinic_id' => $this->clinicId,
            'user_id' => $userId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 3. Создаём отдельный тестовый филиал
        $this->filialId = DB::table(
            $this->clinicTable('clinic_filials')
        )->insertGetId([
            'name' => "Test Filial {$token}",
            'clinic_id' => $this->clinicId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 4. Создаём отдельную тестовую роль
        $this->roleId = DB::table(
            $this->clinicTable('roles')
        )->insertGetId([
            'name' => "test-role-{$token}",
            'guard_name' => 'web',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 5. Назначаем только необходимые разрешения
        foreach (array_unique($permissions) as $permission) {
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
                'role_id' => $this->roleId,
            ]);
        }

        // 6. Привязываем сотрудника к филиалу
        DB::table(
            $this->clinicTable('clinic_filial_user')
        )->insert([
            'clinic_id' => $this->clinicId,
            'filial_id' => $this->filialId,
            'user_id' => $userId,
            'role_id' => $this->roleId,
            'in_scheduler' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 7. Авторизация и контекст сессии
        $this->actingAs($this->clinicUser, 'web');

        $this->withSession([
            'clinic_id' => $this->clinicId,
            'filial_id' => $this->filialId,
        ]);
    }
}