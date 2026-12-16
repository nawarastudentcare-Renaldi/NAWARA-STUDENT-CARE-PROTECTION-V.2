<?php

namespace Tests\\Feature;

use App\\Models\\User;
use Illuminate\\Support\\Facades\\Hash;
use Tests\\TestCase;

class UserMassAssignmentSecurityTest extends TestCase
{
    public function test_privileged_account_fields_cannot_be_mass_assigned(): void
    {
        $user = new User();

        $user->fill([
            'name' => 'Test User',
            'username' => 'test-user',
            'role' => 'admin',
            'status' => 'approved',
            'must_change_password' => false,
        ]);

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test-user', $user->username);
        $this->assertNull($user->role);
        $this->assertNull($user->status);
        $this->assertNull($user->must_change_password);
    }

    public function test_password_cast_hashes_a_plain_text_password(): void
    {
        $user = new User();
        $user->password = 'InitialPassword123';

        $this->assertNotSame('InitialPassword123', $user->getAttributes()['password']);
        $this->assertTrue(Hash::check('InitialPassword123', $user->password));
    }

    public function test_password_and_remember_token_are_hidden_from_serialized_user(): void
    {
        $user = new User();
        $user->password = 'InitialPassword123';
        $user->remember_token = 'private-token';

        $serialized = $user->toArray();

        $this->assertArrayNotHasKey('password', $serialized);
        $this->assertArrayNotHasKey('remember_token', $serialized);
    }
}
