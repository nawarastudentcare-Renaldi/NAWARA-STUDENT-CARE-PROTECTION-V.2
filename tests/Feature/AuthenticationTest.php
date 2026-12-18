<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private function createTestUser(
        string $status = 'approved',
        bool $mustChangePassword = false
    ): User {
        return User::forceCreate([
            'name' => 'Pengguna Uji',
            'username' => 'uji001',
            'email' => 'uji001@example.test',
            'role' => 'student',
            'status' => $status,
            'password' => 'Password12345',
            'must_change_password' => $mustChangePassword,
        ]);
    }

    public function test_approved_user_can_login(): void
    {
        $this->createTestUser();

        $this->post('/login', [
            'username' => 'uji001',
            'password' => 'Password12345',
        ])->assertRedirect('/dashboard');

        $this->assertAuthenticated();
    }

    public function test_pending_user_cannot_login(): void
    {
        $this->createTestUser('pending');

        $this->from('/login')->post('/login', [
            'username' => 'uji001',
            'password' => 'Password12345',
        ])->assertRedirect('/login')
          ->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_wrong_password_is_rejected(): void
    {
        $this->createTestUser();

        $this->from('/login')->post('/login', [
            'username' => 'uji001',
            'password' => 'PasswordSalah123',
        ])->assertRedirect('/login')
          ->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_login_submission_route_has_a_five_attempts_per_minute_limit(): void
    {
        $route = Route::getRoutes()->getByName('login.store');

        $this->assertNotNull($route);
        $this->assertContains('throttle:5,1', $route->gatherMiddleware());
    }

    public function test_user_must_change_password_when_required(): void
    {
        $this->createTestUser('approved', true);

        $this->post('/login', [
            'username' => 'uji001',
            'password' => 'Password12345',
        ])->assertRedirect('/change-password');

        $this->assertAuthenticated();
    }

    public function test_authenticated_user_can_logout(): void
    {
        $user = $this->createTestUser();

        $this->actingAs($user)
            ->post('/logout')
            ->assertRedirect('/login');

        $this->assertGuest();
    }

    public function test_session_id_changes_after_login(): void
    {
        $this->createTestUser();

        $oldSessionId = session()->getId();

        $this->post('/login', [
            'username' => 'uji001',
            'password' => 'Password12345',
        ])->assertRedirect('/dashboard');

        $this->assertNotSame($oldSessionId, session()->getId());
    }

    public function test_user_must_change_password_before_accessing_dashboard(): void
    {
        $user = $this->createTestUser('approved', true);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertRedirect('/change-password');
    }

    public function test_inactive_guru_bk_cannot_establish_a_login_session(): void
    {
        $user = User::forceCreate([
            'name' => 'Guru BK Nonaktif',
            'username' => 'bk-nonaktif',
            'email' => 'bk-nonaktif@example.test',
            'role' => 'guru_bk',
            'status' => 'approved',
            'password' => 'Password12345',
            'must_change_password' => false,
        ]);

        $user->staffProfile()->create([
            'employment_status' => 'inactive',
        ]);

        $this->from('/login')->post('/login', [
            'username' => 'bk-nonaktif',
            'password' => 'Password12345',
        ])->assertRedirect('/login')
          ->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_existing_session_is_invalidated_when_guru_bk_becomes_inactive(): void
    {
        $user = User::forceCreate([
            'name' => 'Guru BK Uji',
            'username' => 'bk-uji',
            'email' => 'bk-uji@example.test',
            'role' => 'guru_bk',
            'status' => 'approved',
            'password' => 'Password12345',
            'must_change_password' => false,
        ]);

        $user->staffProfile()->create([
            'employment_status' => 'active',
        ]);

        $this->actingAs($user)
            ->get('/profil')
            ->assertOk();

        $user->staffProfile()->update([
            'employment_status' => 'inactive',
        ]);

        $this->get('/profil')
            ->assertForbidden();

        $this->assertAuthenticatedAs($user);
    }
}
