<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
