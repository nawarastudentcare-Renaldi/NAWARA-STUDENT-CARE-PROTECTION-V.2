<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ConsultationRequest;
use App\Models\FormalComplaint;
use App\Models\FormalComplaintTeamAssignment;
use App\Models\StoryConversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

    public function test_inactive_admin_cannot_create_update_or_change_staff_account_status(): void
    {
        $admin = $this->makeUser('admin');
        $admin->forceFill(['status' => 'inactive'])->save();

        $staff = $this->makeUser('guru_bk');
        $staff->staffProfile()->create([
            'employee_number' => 'BK-SEC-001',
            'employment_status' => 'active',
        ]);

        $this->actingAs($admin)->post(route('admin.staff-accounts.store'), [
            'name' => 'Petugas Tidak Diizinkan',
            'username' => 'petugas-tidak-diizinkan',
            'email' => 'petugas-tidak-diizinkan@example.test',
            'role' => 'guru_bk',
            'initial_password' => 'PasswordAwal123',
        ])->assertUnauthorized();

        $this->put(route('admin.staff-accounts.update', $staff), [
            'name' => 'Nama Tidak Diizinkan',
            'username' => 'nama-tidak-diizinkan',
            'email' => 'nama-tidak-diizinkan@example.test',
            'employee_number' => 'BK-SEC-001',
        ])->assertUnauthorized();

        $this->patch(route('admin.staff-accounts.status', $staff))
            ->assertUnauthorized();

        $this->assertDatabaseMissing('users', ['username' => 'petugas-tidak-diizinkan']);
        $this->assertSame('Pengguna Uji', $staff->fresh()->name);
        $this->assertSame('approved', $staff->fresh()->status);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_admin_can_create_approved_staff_account_with_forced_password_change(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)
            ->post(route('admin.staff-accounts.store'), [
                'name' => 'Guru Bimbingan',
                'username' => 'guru_bk01',
                'email' => 'guru_bk01@example.test',
                'role' => 'guru_bk',
                'initial_password' => 'PasswordAwal123',
                'employee_number' => 'BK-001',
                'phone' => '081234567890',
            ])
            ->assertRedirect(route('admin.staff-accounts.index'));

        $staff = User::where('username', 'guru_bk01')->firstOrFail();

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

    public function test_admin_can_update_staff_details_and_audit_old_and_new_values(): void
    {
        $admin = $this->makeUser('admin');
        $staff = $this->makeUser('guru_bk');
        $staff->staffProfile()->create([
            'employee_number' => 'BK-OLD',
            'phone' => '0800000000',
        ]);

        $this->actingAs($admin)
            ->put(route('admin.staff-accounts.update', $staff), [
                'name' => 'Nama Petugas Baru',
                'username' => 'guru_bk_baru',
                'email' => 'guru.baru@example.test',
                'employee_number' => 'BK-NEW',
                'phone' => '0811111111',
            ])
            ->assertRedirect(route('admin.staff-accounts.index'));

        $staff->refresh();

        $this->assertSame('Nama Petugas Baru', $staff->name);
        $this->assertSame('guru_bk_baru', $staff->username);
        $this->assertSame('guru_bk', $staff->role);
        $this->assertSame('BK-NEW', $staff->staffProfile->employee_number);

        $audit = AuditLog::where('event', 'staff_account.updated')->firstOrFail();
        $this->assertSame('BK-OLD', $audit->old_values['employee_number']);
        $this->assertSame('BK-NEW', $audit->new_values['employee_number']);
    }

    public function test_admin_can_deactivate_and_reactivate_staff_account_with_audit(): void
    {
        $admin = $this->makeUser('admin');
        $staff = $this->makeUser('guru_bk');

        $this->actingAs($admin)
            ->patch(route('admin.staff-accounts.status', $staff))
            ->assertRedirect(route('admin.staff-accounts.index'));

        $this->assertSame('inactive', $staff->fresh()->status);

        $this->patch(route('admin.staff-accounts.status', $staff))
            ->assertRedirect(route('admin.staff-accounts.index'));

        $this->assertSame('approved', $staff->fresh()->status);
        $this->assertSame(2, AuditLog::where('event', 'staff_account.status_changed')->count());
    }


    public function test_deactivating_staff_revokes_existing_database_sessions_and_records_that_action(): void
    {
        $admin = $this->makeUser('admin');
        $staff = $this->makeUser('guru_bk');

        DB::table('sessions')->insert([
            'id' => 'staff-session-to-revoke',
            'user_id' => $staff->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Feature test',
            'payload' => base64_encode('session-payload'),
            'last_activity' => now()->timestamp,
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.staff-accounts.status', $staff))
            ->assertRedirect(route('admin.staff-accounts.index'));

        $this->assertDatabaseMissing('sessions', ['id' => 'staff-session-to-revoke']);

        $audit = AuditLog::where('event', 'staff_account.status_changed')->firstOrFail();
        $this->assertSame(['status' => 'approved'], $audit->old_values);
        $this->assertSame([
            'status' => 'inactive',
            'sessions_revoked' => true,
        ], $audit->new_values);
    }


    public function test_admin_cannot_deactivate_counselor_with_open_formal_complaints(): void
    {
        $admin = $this->makeUser('admin');
        $counselor = $this->makeUser('guru_bk');
        $counselor->staffProfile()->create(['employment_status' => 'active']);

        $student = User::forceCreate([
            'name' => 'Murid Pengadu',
            'username' => 'murid-pengadu-akun',
            'email' => 'murid-pengadu-akun@example.test',
            'role' => 'student',
            'status' => 'approved',
            'password' => 'Password12345',
            'must_change_password' => false,
        ]);
        $student->student()->create([
            'nis' => 'NIS-PENGADU-AKUN',
            'gender' => 'P',
            'program' => 'bilingual',
            'enrollment_status' => 'active',
        ]);

        $complaint = FormalComplaint::create([
            'student_id' => $student->student->id,
            'assigned_to_user_id' => $counselor->id,
            'reference_number' => 'NWR-ACCOUNT-OPEN-001',
            'category' => 'lainnya',
            'title' => 'Pengaduan yang masih aktif',
            'description' => 'Kasus ini masih membutuhkan tindak lanjut petugas.',
            'status' => 'submitted',
            'assigned_at' => now(),
        ]);

        $consultation = ConsultationRequest::create([
            'student_id' => $student->student->id,
            'counselor_staff_profile_id' => $counselor->staffProfile->id,
            'topic' => 'Konsultasi belajar',
            'details' => 'Murid membutuhkan konsultasi yang belum ditanggapi.',
            'status' => 'pending',
        ]);

        $story = StoryConversation::forceCreate([
            'student_id' => $student->student->id,
            'counselor_staff_profile_id' => $counselor->staffProfile->id,
            'is_anonymous' => true,
            'status' => 'waiting_response',
        ]);

        $this->actingAs($admin)
            ->from(route('admin.staff-accounts.index'))
            ->patch(route('admin.staff-accounts.status', $counselor))
            ->assertStatus(422)
            ->assertSee('masih memiliki penanganan aktif');

        $this->assertSame('approved', $counselor->fresh()->status);
        $this->assertSame($counselor->id, $complaint->fresh()->assigned_to_user_id);
        $this->assertSame('pending', $consultation->fresh()->status);
        $this->assertNull($story->fresh()->closed_at);
        $this->assertDatabaseMissing('audit_logs', [
            'event' => 'staff_account.status_changed',
            'subject_id' => $counselor->id,
        ]);
    }



    public function test_admin_cannot_deactivate_anti_bullying_member_with_active_case_assignment(): void
    {
        $admin = $this->makeUser('admin');
        $member = $this->makeUser('anti_bullying');
        $memberProfile = $member->staffProfile()->create(['employment_status' => 'active']);

        $student = User::forceCreate([
            'name' => 'Murid Eskalasi',
            'username' => 'murid-eskalasi-akun',
            'email' => 'murid-eskalasi-akun@example.test',
            'role' => 'student',
            'status' => 'approved',
            'password' => 'Password12345',
            'must_change_password' => false,
        ]);
        $student->student()->create([
            'nis' => 'NIS-ESKALASI-AKUN',
            'gender' => 'P',
            'program' => 'bilingual',
            'enrollment_status' => 'active',
        ]);

        $complaint = FormalComplaint::create([
            'student_id' => $student->student->id,
            'assigned_to_user_id' => null,
            'reference_number' => 'NWR-TEAM-ACTIVE-001',
            'category' => 'lainnya',
            'title' => 'Kasus eskalasi tim',
            'description' => 'Kasus eskalasi yang masih ditangani tim.',
            'status' => 'escalated',
            'assigned_at' => now(),
            'escalated_at' => now(),
        ]);

        $assignment = FormalComplaintTeamAssignment::create([
            'formal_complaint_id' => $complaint->id,
            'staff_profile_id' => $memberProfile->id,
            'assigned_by_user_id' => $admin->id,
            'assigned_at' => now(),
            'status' => 'in_progress',
        ]);

        $this->actingAs($admin)
            ->from(route('admin.staff-accounts.index'))
            ->patch(route('admin.staff-accounts.status', $member))
            ->assertStatus(422)
            ->assertSee('masih memiliki penanganan aktif');

        $this->assertSame('approved', $member->fresh()->status);
        $this->assertNull($assignment->fresh()->ended_at);
        $this->assertDatabaseMissing('audit_logs', [
            'event' => 'staff_account.status_changed',
            'subject_id' => $member->id,
        ]);
    }


    public function test_staff_account_endpoints_cannot_modify_admin_or_student_accounts(): void
    {
        $adminActor = $this->makeUser('admin');
        $protectedAdmin = User::forceCreate([
            'name' => 'Admin Utama',
            'username' => 'admin-utama',
            'email' => 'admin-utama@example.test',
            'role' => 'admin',
            'status' => 'approved',
            'password' => 'Password12345',
            'must_change_password' => false,
        ]);
        $student = User::forceCreate([
            'name' => 'Murid Uji',
            'username' => 'murid-uji',
            'email' => 'murid-uji@example.test',
            'role' => 'student',
            'status' => 'approved',
            'password' => 'Password12345',
            'must_change_password' => false,
        ]);

        $this->actingAs($adminActor)
            ->get(route('admin.staff-accounts.edit', $protectedAdmin))
            ->assertNotFound();
        $this->put(route('admin.staff-accounts.update', $student), [
            'name' => 'Nama Diubah',
            'username' => 'murid-uji-baru',
            'email' => 'murid-baru@example.test',
        ])->assertNotFound();
        $this->patch(route('admin.staff-accounts.status', $protectedAdmin))
            ->assertNotFound();

        $this->assertSame('Admin Utama', $protectedAdmin->fresh()->name);
        $this->assertSame('Murid Uji', $student->fresh()->name);
    }

}
