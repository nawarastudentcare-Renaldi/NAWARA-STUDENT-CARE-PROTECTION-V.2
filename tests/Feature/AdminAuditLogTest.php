<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminAuditLogTest extends TestCase
{
    use RefreshDatabase;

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
        $this->designateAdminUtama($admin);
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

    public function test_non_designated_approved_admin_cannot_open_audit_history(): void
    {
        $admin = $this->user('admin', 'admin-not-designated');

        $this->actingAs($admin)
            ->get(route('admin.audit-logs.index'))
            ->assertForbidden();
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
    public function test_opening_audit_history_itself_is_recorded_without_copying_sensitive_log_contents(): void
    {
        $admin = $this->user('admin', 'admin-audit-read');
        $this->designateAdminUtama($admin);

        AuditLog::create([
            'actor_user_id' => $admin->id,
            'event' => 'complaint.detail_viewed',
            'subject_type' => 'App\\Models\\FormalComplaint',
            'subject_id' => 77,
            'old_values' => [],
            'new_values' => ['reference_number' => 'NWR-PRIVATE-77', 'read_only_monitoring' => true],
            'created_at' => now()->subMinute(),
        ]);

        $this->actingAs($admin)->get(route('admin.audit-logs.index', ['event' => 'complaint.detail_viewed']))
            ->assertOk()
            ->assertSee('complaint.detail_viewed');

        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $admin->id,
            'event' => 'audit_log.viewed',
            'subject_type' => AuditLog::class,
            'subject_id' => null,
        ]);

        $accessLog = AuditLog::query()->where('event', 'audit_log.viewed')->latest('created_at')->firstOrFail();
        $this->assertSame(['event' => 'complaint.detail_viewed'], $accessLog->new_values['filters']);
        $this->assertSame(1, $accessLog->new_values['total_records']);
        $this->assertArrayNotHasKey('description', $accessLog->new_values);
    }

}
