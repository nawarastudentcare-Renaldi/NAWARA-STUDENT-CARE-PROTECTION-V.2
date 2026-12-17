<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAuditLogTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, string $username): User
    {
        return User::forceCreate([
            'name' => 'Nama ' . $username,
            'username' => $username,
            'email' => $username . '@example.test',
            'role' => $role,
            'status' => 'approved',
            'password' => 'Password12345',
            'must_change_password' => false,
        ]);
    }

    public function test_admin_can_view_and_filter_audit_history(): void
    {
        $admin = $this->user('admin', 'admin-audit');
        AuditLog::create([
            'actor_user_id' => $admin->id,
            'event' => 'student.class_transferred',
            'subject_type' => User::class,
            'subject_id' => $admin->id,
            'old_values' => ['class' => 'VII A'],
            'new_values' => ['class' => 'VII B'],
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Feature Test',
            'created_at' => now(),
        ]);
        AuditLog::create([
            'actor_user_id' => $admin->id,
            'event' => 'staff_profile.updated',
            'subject_type' => User::class,
            'subject_id' => $admin->id,
            'old_values' => ['employment_status' => 'active'],
            'new_values' => ['employment_status' => 'leave'],
            'created_at' => now()->subDay(),
        ]);

        $this->actingAs($admin)->get(route('admin.audit-logs.index'))
            ->assertOk()
            ->assertSee('student.class_transferred')
            ->assertSee('staff_profile.updated')
            ->assertSee('VII A')
            ->assertSee('VII B');

        $this->get(route('admin.audit-logs.index', ['event' => 'student.class_transferred']))
            ->assertOk()
            ->assertSee('student.class_transferred')
            ->assertDontSee('staff_profile.updated');
    }

    public function test_non_admin_and_unapproved_admin_cannot_open_audit_history(): void
    {
        $counselor = $this->user('guru_bk', 'bk-audit-forbidden');

        $this->actingAs($counselor)
            ->get(route('admin.audit-logs.index'))
            ->assertForbidden();

        $pendingAdmin = $this->user('admin', 'admin-audit-pending');
        $pendingAdmin->forceFill(['status' => 'pending'])->save();

        $this->actingAs($pendingAdmin)
            ->get(route('admin.audit-logs.index'))
            ->assertUnauthorized();
    }
}
