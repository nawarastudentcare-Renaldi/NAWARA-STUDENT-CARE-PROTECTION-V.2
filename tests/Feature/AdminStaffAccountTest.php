<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminStaffAccountTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role): User
    {
        return User::forceCreate([
            'name' => 'Pengguna Uji',
            'username' => 'uji-' . $role,
            'email' => $role . '@example.test',
            'role' => $role,
            'status' => 'approved',
            'password' => 'Password12345',
            'must_change_password' => false,
        ]);
    }

    public function test_admin_can_open_staff_account_management(): void
    {
        $this->actingAs($this->makeUser('admin'))
            ->get(route('admin.staff-accounts.index'))
            ->assertOk()
            ->assertSee('Manajemen Akun Petugas');
    }

    public function test_non_admin_cannot_open_staff_account_management(): void
    {
        $this->actingAs($this->makeUser('guru_bk'))
            ->get(route('admin.staff-accounts.index'))
            ->assertForbidden();
    }

    public function test_admin_can_create_approved_staff_account_with_forced_password_change(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)
            ->post(route('admin.staff-accounts.store'), [
                'name' => 'Guru Bimbingan',
                'username' => 'guru.bk01',
                'email' => 'guru.bk01@example.test',
                'role' => 'guru_bk',
                'initial_password' => 'PasswordAwal123',
                'employee_number' => 'BK-001',
                'phone' => '081234567890',
            ])
            ->assertRedirect(route('admin.staff-accounts.index'));

        $staff = User::where('username', 'guru.bk01')->firstOrFail();

        $this->assertSame('guru_bk', $staff->role);
        $this->assertSame('approved', $staff->status);
        $this->assertTrue($staff->must_change_password);
        $this->assertTrue(Hash::check('PasswordAwal123', $staff->password));
        $this->assertSame('BK-001', $staff->staffProfile->employee_number);

        $audit = AuditLog::where('event', 'staff_account.created')->firstOrFail();
        $this->assertSame($admin->id, $audit->actor_user_id);
        $this->assertSame($staff->id, $audit->subject_id);
        $this->assertArrayNotHasKey('password', $audit->new_values);
        $this->assertArrayNotHasKey('initial_password', $audit->new_values);
    }

    public function test_admin_cannot_create_admin_or_student_through_staff_form(): void
    {
        $this->actingAs($this->makeUser('admin'))
            ->from(route('admin.staff-accounts.create'))
            ->post(route('admin.staff-accounts.store'), [
                'name' => 'Akun Tidak Diizinkan',
                'username' => 'akun-terlarang',
                'role' => 'admin',
                'initial_password' => 'PasswordAwal123',
            ])
            ->assertSessionHasErrors('role');

        $this->assertDatabaseMissing('users', [
            'username' => 'akun-terlarang',
        ]);
    }
}
