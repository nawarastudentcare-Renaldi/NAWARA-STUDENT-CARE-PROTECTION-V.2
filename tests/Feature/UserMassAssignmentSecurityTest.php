<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class UserMassAssignmentSecurityTest extends TestCase
{
    public function test_role_and_account_status_are_not_mass_assignable(): void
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
        $this->assertNull($user->role);
        $this->assertNull($user->status);
        $this->assertNull($user->must_change_password);
    }
}
