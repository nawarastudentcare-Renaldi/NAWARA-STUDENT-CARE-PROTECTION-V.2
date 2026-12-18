<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class RoleDashboardAndProfileTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role, string $username): User
    {
        $user = User::forceCreate([
            'name' => 'Pengguna ' . $username,
            'username' => $username,
            'email' => $username . '@example.test',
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

    public function test_each_approved_role_can_open_its_own_dashboard(): void
    {
        $routes = [
            'admin' => 'admin.dashboard',
            'guru_bk' => 'guru-bk.dashboard',
            'student' => 'student.dashboard',
            'principal' => 'principal.dashboard',
            'anti_bullying' => 'anti-bullying.dashboard',
        ];

        foreach ($routes as $role => $routeName) {
            $user = $this->makeUser($role, 'role-' . $role);

            $this->actingAs($user)
                ->get(route($routeName))
                ->assertOk()
                ->assertSee('NAWARA')
                ->assertSee('Profil Akun')
                ;
        }
    }


    public function test_admin_dashboard_displays_pending_student_registration_count(): void
    {
        $admin = $this->makeUser('admin', 'admin-pending-count');
        User::forceCreate([
            'name' => 'Murid Menunggu',
            'username' => 'murid-menunggu-count',
            'email' => 'murid-menunggu-count@example.test',
            'role' => 'student',
            'status' => 'pending',
            'password' => 'Password12345',
            'must_change_password' => false,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Pendaftaran Murid Menunggu: 1')
            ->assertSee('Pendaftaran Menunggu (1)');
    }


    public function test_dashboard_shows_unread_notification_count_for_signed_in_role(): void
    {
        $admin = $this->makeUser('admin', 'admin-unread-badge');

        DB::table('notifications')->insert([
            'id' => (string) Str::uuid(),
            'type' => 'nawara.system',
            'notifiable_type' => User::class,
            'notifiable_id' => $admin->id,
            'data' => json_encode([
                'title' => 'Pemberitahuan',
                'message' => 'Ada pembaruan.',
                'url' => '/notifikasi',
                'event' => 'test.notification',
            ]),
            'read_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('notification-count')
            ->assertSee('>1</span>', false);
    }

    public function test_user_can_only_see_their_own_profile_information(): void
    {
        $user = $this->makeUser('student', 'murid-profile');

        $this->actingAs($user)
            ->get(route('profile.show'))
            ->assertOk()
            ->assertSee('Pengguna murid-profile')
            ->assertSee('murid-profile')
            ->assertSee('murid-profile@example.test')
            ->assertDontSee('Password12345');
    }

    public function test_unapproved_user_cannot_open_profile(): void
    {
        $user = User::forceCreate([
            'name' => 'Akun Menunggu',
            'username' => 'akun-menunggu-profile',
            'email' => 'menunggu@example.test',
            'role' => 'student',
            'status' => 'pending',
            'password' => 'Password12345',
            'must_change_password' => false,
        ]);

        $this->actingAs($user)->get(route('profile.show'))->assertUnauthorized();
    }

    public function test_admin_and_guru_bk_dashboards_show_report_navigation(): void
    {
        foreach (['admin', 'guru_bk'] as $role) {
            $user = $this->makeUser($role, 'report-nav-' . $role);

            $this->actingAs($user)
                ->get(route($role === 'admin' ? 'admin.dashboard' : 'guru-bk.dashboard'))
                ->assertOk()
                ->assertSee(route('admin.reports.index'), false);
        }
    }


}
