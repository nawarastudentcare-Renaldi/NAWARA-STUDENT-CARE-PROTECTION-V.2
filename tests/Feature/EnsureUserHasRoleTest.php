<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EnsureUserHasRoleTest extends TestCase
{
    use RefreshDatabase;

    private function makeRoleUser(string $role, string $suffix): User
    {
        $user = User::forceCreate([
            'name' => 'Pengguna ' . $suffix,
            'username' => 'role-' . $role . '-' . $suffix,
            'email' => 'role-' . $role . '-' . $suffix . '@example.test',
            'role' => $role,
            'status' => 'approved',
            'password' => 'Password12345',
            'must_change_password' => false,
        ]);

        if ($role === 'guru_bk') {
            $user->staffProfile()->create(['employment_status' => 'active']);
        }

        return $user;
    }

    private function designateAdminUtama(User $admin): void
    {
        DB::table('story_identity_settings')->insert([
            'id' => 1,
            'code_hash' => hash('sha256', 'feature-test-code'),
            'authorized_admin_user_id' => $admin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private array $dashboards = [
        'admin' => '/admin/dashboard',
        'guru_bk' => '/guru-bk/dashboard',
        'student' => '/murid/dashboard',
        'principal' => '/kepala-sekolah/dashboard',
        'anti_bullying' => '/anti-bullying/dashboard',
    ];

    public function test_each_role_can_access_its_own_dashboard(): void
    {
        foreach ($this->dashboards as $role => $url) {
            $user = $this->makeRoleUser($role, 'dashboard-' . $role);

            $this->actingAs($user)
                ->get($url)
                ->assertOk();
        }
    }

    public function test_roles_cannot_access_other_roles_dashboards(): void
    {
        foreach ($this->dashboards as $role => $ownUrl) {
            $user = $this->makeRoleUser($role, 'dashboard-' . $role);

            foreach ($this->dashboards as $otherRole => $otherUrl) {
                if ($role === $otherRole) {
                    continue;
                }

                $this->actingAs($user)
                    ->get($otherUrl)
                    ->assertForbidden();
            }
        }
    }

    public function test_dashboard_redirects_users_according_to_role(): void
    {
        foreach ($this->dashboards as $role => $url) {
            $user = $this->makeRoleUser($role, 'dashboard-' . $role);

            $this->actingAs($user)
                ->get('/dashboard')
                ->assertRedirect($url);
        }
    }

    public function test_guest_cannot_access_role_dashboards(): void
    {
        foreach ($this->dashboards as $url) {
            $this->get($url)
                ->assertRedirect('/login');
        }
    }

    public function test_pending_admin_cannot_access_admin_dashboard(): void
    {
        $user = User::forceCreate([
            'name' => 'Admin Pending',
            'username' => 'admin-pending',
            'email' => 'admin-pending@example.test',
            'role' => 'admin',
            'status' => 'pending',
            'password' => 'Password12345',
            'must_change_password' => false,
        ]);

        $this->actingAs($user)
            ->get('/admin/dashboard')
            ->assertUnauthorized();
    }

    public function test_inactive_guru_bk_cannot_access_role_protected_pages(): void
    {
        $user = User::forceCreate([
            'name' => 'Guru BK Nonaktif',
            'username' => 'bk-inactive-role',
            'email' => 'bk-inactive-role@example.test',
            'role' => 'guru_bk',
            'status' => 'approved',
            'password' => 'Password12345',
            'must_change_password' => false,
        ]);

        $user->staffProfile()->create([
            'employment_status' => 'inactive',
        ]);

        $this->actingAs($user)
            ->get('/guru-bk/dashboard')
            ->assertForbidden();

        $this->assertAuthenticatedAs($user);
    }

    public function test_admin_only_audit_log_endpoint_rejects_every_other_role(): void
    {
        foreach (['guru_bk', 'student', 'principal', 'anti_bullying'] as $role) {
            $user = User::forceCreate([
                'name' => 'Pengguna ' . $role,
                'username' => 'access-' . $role,
                'email' => $role . '@example.test',
                'role' => $role,
                'status' => 'approved',
                'password' => 'Password12345',
                'must_change_password' => false,
            ]);

            $this->actingAs($user)
                ->get('/admin/audit-logs')
                ->assertForbidden();
        }

        $admin = User::forceCreate([
            'name' => 'Admin NAWARA',
            'username' => 'access-admin',
            'email' => 'admin-access@example.test',
            'role' => 'admin',
            'status' => 'approved',
            'password' => 'Password12345',
            'must_change_password' => false,
        ]);

        $this->designateAdminUtama($admin);

        $this->actingAs($admin)
            ->get('/admin/audit-logs')
            ->assertOk();
    }


}
