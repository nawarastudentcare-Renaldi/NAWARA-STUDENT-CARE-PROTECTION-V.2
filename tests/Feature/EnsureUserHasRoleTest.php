<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class EnsureUserHasRoleTest extends TestCase
{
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
            $user = new User();
            $user->role = $role;
            $user->status = 'approved';
            $user->must_change_password = false;

            $this->actingAs($user)
                ->get($url)
                ->assertOk();
        }
    }

    public function test_roles_cannot_access_other_roles_dashboards(): void
    {
        foreach ($this->dashboards as $role => $ownUrl) {
            $user = new User();
            $user->role = $role;
            $user->status = 'approved';
            $user->must_change_password = false;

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
            $user = new User();
            $user->role = $role;
            $user->status = 'approved';
            $user->must_change_password = false;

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
}
