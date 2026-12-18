<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ConsultationRequest;
use App\Models\FormalComplaint;
use App\Models\StoryConversation;
use App\Models\StaffAssignment;
use App\Models\StaffPosition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PersonnelManagementTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role, string $username): User
    {
        return User::forceCreate([
            'name' => 'Pengguna Uji',
            'username' => $username,
            'email' => $username.'@example.test',
            'role' => $role,
            'status' => 'approved',
            'password' => 'Password12345',
            'must_change_password' => false,
        ]);
    }

    public function test_admin_can_open_personnel_management_but_other_roles_cannot(): void
    {
        $admin = $this->makeUser('admin', 'admin-personnel');
        $this->actingAs($admin)->get(route('admin.personnel.index'))
            ->assertOk()->assertSee('Manajemen Personel');

        $this->actingAs($this->makeUser('guru_bk', 'bk-personnel'))
            ->get(route('admin.personnel.index'))->assertForbidden();
    }

    public function test_non_admin_roles_cannot_change_personnel_profiles_positions_or_assignments(): void
    {
        $counselor = $this->makeUser('guru_bk', 'bk-personnel-write-block');
        $staff = $this->makeUser('principal', 'principal-personnel-write-block');
        $position = StaffPosition::create([
            'name' => 'Jabatan Uji Terbatas',
            'code' => 'jabatan_uji_terbatas',
            'is_active' => true,
        ]);

        $this->actingAs($counselor)->patch(route('admin.personnel.profile.update', $staff), [
            'gender' => 'L',
            'employment_status' => 'inactive',
        ])->assertForbidden();

        $this->post(route('admin.personnel.positions.store'), [
            'name' => 'Jabatan Tidak Sah',
            'code' => 'jabatan_tidak_sah',
        ])->assertForbidden();

        $this->post(route('admin.personnel.assignments.store'), [
            'user_id' => $staff->id,
            'staff_position_id' => $position->id,
            'start_date' => '2026-12-17',
        ])->assertForbidden();

        $this->assertDatabaseMissing('staff_positions', ['code' => 'jabatan_tidak_sah']);
        $this->assertDatabaseCount('staff_assignments', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_unapproved_admin_cannot_write_personnel_records_or_audit_changes(): void
    {
        $admin = $this->makeUser('admin', 'admin-unapproved-personnel');
        $admin->forceFill(['status' => 'inactive'])->save();
        $staff = $this->makeUser('guru_bk', 'bk-unapproved-personnel');
        $position = StaffPosition::create([
            'name' => 'Jabatan Admin Nonaktif',
            'code' => 'jabatan_admin_nonaktif',
            'is_active' => true,
        ]);

        $this->actingAs($admin)->post(route('admin.personnel.positions.store'), [
            'name' => 'Jabatan Tidak Diizinkan',
            'code' => 'jabatan_tidak_diizinkan',
        ])->assertUnauthorized();

        $this->patch(route('admin.personnel.profile.update', $staff), [
            'employment_status' => 'leave',
        ])->assertUnauthorized();

        $this->post(route('admin.personnel.assignments.store'), [
            'user_id' => $staff->id,
            'staff_position_id' => $position->id,
            'start_date' => '2026-12-16',
        ])->assertUnauthorized();

        $this->patch(route('admin.personnel.positions.deactivate', $position))
            ->assertUnauthorized();

        $this->assertDatabaseMissing('staff_positions', ['code' => 'jabatan_tidak_diizinkan']);
        $this->assertTrue($position->fresh()->is_active);
        $this->assertSame('active', $staff->fresh()->staffProfile?->employment_status ?? 'active');
        $this->assertDatabaseCount('staff_assignments', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_admin_can_update_staff_profile_and_audit_before_and_after_values(): void
    {
        $admin = $this->makeUser('admin', 'admin-profile');
        $staff = $this->makeUser('guru_bk', 'bk-profile');
        $profile = $staff->staffProfile()->create([
            'gender' => 'L',
            'employment_status' => 'active',
        ]);
        DB::table('sessions')->insert([
            'id' => 'personnel-session-to-revoke',
            'user_id' => $staff->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Feature test',
            'payload' => base64_encode('session-payload'),
            'last_activity' => now()->timestamp,
        ]);

        $this->actingAs($admin)->patch(route('admin.personnel.profile.update', $staff), [
            'gender' => 'P',
            'join_date' => '2026-07-01',
            'employment_status' => 'leave',
        ])->assertRedirect();

        $profile->refresh();
        $this->assertSame('P', $profile->gender);
        $this->assertSame('leave', $profile->employment_status);
        $this->assertSame('inactive', $staff->fresh()->status);
        $this->assertDatabaseMissing('sessions', ['id' => 'personnel-session-to-revoke']);

        $audit = AuditLog::where('event', 'staff_profile.updated')->firstOrFail();
        $this->assertSame('L', $audit->old_values['gender']);
        $this->assertSame('P', $audit->new_values['gender']);
        $this->assertSame('leave', $audit->new_values['employment_status']);
        $this->assertSame('approved', $audit->old_values['account_status']);
        $this->assertSame('inactive', $audit->new_values['account_status']);
        $this->assertTrue($audit->new_values['sessions_revoked']);
    }

    public function test_staff_profile_cannot_be_deactivated_while_counselor_has_open_case_work(): void
    {
        $admin = $this->makeUser('admin', 'admin-profile-open-work');
        $counselor = $this->makeUser('guru_bk', 'bk-profile-open-work');
        $profile = $counselor->staffProfile()->create(['employment_status' => 'active']);

        $studentUser = $this->makeUser('student', 'murid-profile-open-work');
        $studentUser->student()->create([
            'nis' => 'NIS-PROFILE-OPEN-WORK',
            'gender' => 'P',
            'program' => 'bilingual',
            'enrollment_status' => 'active',
        ]);

        $complaint = FormalComplaint::create([
            'student_id' => $studentUser->student->id,
            'assigned_to_user_id' => $counselor->id,
            'reference_number' => 'NWR-PROFILE-OPEN-001',
            'category' => 'lainnya',
            'title' => 'Kasus aktif',
            'description' => 'Kasus ini masih menunggu penanganan Guru BK yang ditugaskan.',
            'status' => 'submitted',
            'assigned_at' => now(),
        ]);

        $consultation = ConsultationRequest::create([
            'student_id' => $studentUser->student->id,
            'counselor_staff_profile_id' => $profile->id,
            'topic' => 'Konsultasi',
            'details' => 'Permohonan konsultasi yang belum ditanggapi.',
            'status' => 'pending',
        ]);

        $story = StoryConversation::forceCreate([
            'student_id' => $studentUser->student->id,
            'counselor_staff_profile_id' => $profile->id,
            'is_anonymous' => true,
            'status' => 'waiting_response',
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.personnel.profile.update', $counselor), [
                'employment_status' => 'leave',
            ])
            ->assertStatus(422)
            ->assertSee('masih ada penugasan atau penanganan aktif');

        $this->assertSame('active', $profile->fresh()->employment_status);
        $this->assertSame($counselor->id, $complaint->fresh()->assigned_to_user_id);
        $this->assertSame('pending', $consultation->fresh()->status);
        $this->assertNull($story->fresh()->closed_at);
        $this->assertDatabaseMissing('audit_logs', [
            'event' => 'staff_profile.updated',
            'subject_id' => $profile->id,
        ]);
    }

    public function test_staff_status_can_change_after_all_assignments_are_ended(): void
    {
        $admin = $this->makeUser('admin', 'admin-status-after-end');
        $staff = $this->makeUser('guru_bk', 'bk-status-after-end');
        $profile = $staff->staffProfile()->create(['employment_status' => 'active']);
        $position = StaffPosition::create([
            'name' => 'Koordinator Selesai',
            'code' => 'koordinator_selesai',
            'is_active' => true,
        ]);
        $assignment = StaffAssignment::create([
            'staff_profile_id' => $profile->id,
            'staff_position_id' => $position->id,
            'assigned_by_user_id' => $admin->id,
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-16',
        ]);

        $this->actingAs($admin)->patch(route('admin.personnel.profile.update', $staff), [
            'employment_status' => 'leave',
        ])->assertRedirect();

        $this->assertSame('leave', $profile->fresh()->employment_status);
        $this->assertSame('2026-12-16', $assignment->fresh()->end_date->toDateString());

        $audit = AuditLog::where('event', 'staff_profile.updated')->firstOrFail();
        $this->assertSame('active', $audit->old_values['employment_status']);
        $this->assertSame('leave', $audit->new_values['employment_status']);
    }

    public function test_staff_status_cannot_become_inactive_while_active_assignments_remain(): void
    {
        $admin = $this->makeUser('admin', 'admin-status-assignment');
        $staff = $this->makeUser('guru_bk', 'bk-status-assignment');
        $profile = $staff->staffProfile()->create(['employment_status' => 'active']);
        $position = StaffPosition::create([
            'name' => 'Koordinator Status',
            'code' => 'koordinator_status',
            'is_active' => true,
        ]);
        StaffAssignment::create([
            'staff_profile_id' => $profile->id,
            'staff_position_id' => $position->id,
            'assigned_by_user_id' => $admin->id,
            'start_date' => '2026-01-01',
        ]);

        $this->actingAs($admin)->patch(route('admin.personnel.profile.update', $staff), [
            'employment_status' => 'leave',
        ])->assertStatus(422)
            ->assertSee('Akhiri seluruh penugasan aktif');

        $this->assertSame('active', $profile->fresh()->employment_status);
        $this->assertNull(StaffAssignment::firstOrFail()->end_date);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_admin_can_deactivate_position_only_after_active_assignments_end_and_audit_it(): void
    {
        $admin = $this->makeUser('admin', 'admin-position-deactivate');
        $staff = $this->makeUser('guru_bk', 'bk-position-deactivate');
        $profile = $staff->staffProfile()->create(['employment_status' => 'active']);
        $position = StaffPosition::create([
            'name' => 'Jabatan Dinonaktifkan',
            'code' => 'jabatan_dinonaktifkan',
            'is_active' => true,
        ]);
        $assignment = StaffAssignment::create([
            'staff_profile_id' => $profile->id,
            'staff_position_id' => $position->id,
            'assigned_by_user_id' => $admin->id,
            'start_date' => '2026-01-01',
        ]);

        $this->actingAs($admin)->patch(route('admin.personnel.positions.deactivate', $position))
            ->assertStatus(422);
        $this->assertTrue($position->fresh()->is_active);
        $this->assertDatabaseCount('audit_logs', 0);

        $assignment->update(['end_date' => '2026-12-16']);

        $this->patch(route('admin.personnel.positions.deactivate', $position))
            ->assertRedirect();

        $this->assertFalse($position->fresh()->is_active);
        $this->assertSame('2026-12-16', $assignment->fresh()->end_date->toDateString());
        $audit = AuditLog::where('event', 'staff_position.deactivated')->firstOrFail();
        $this->assertTrue($audit->old_values['is_active']);
        $this->assertFalse($audit->new_values['is_active']);
    }

    public function test_assignment_cannot_be_created_for_a_deactivated_position(): void
    {
        $admin = $this->makeUser('admin', 'admin-inactive-position');
        $staff = $this->makeUser('guru_bk', 'bk-inactive-position');
        $position = StaffPosition::create([
            'name' => 'Jabatan Sudah Nonaktif',
            'code' => 'jabatan_sudah_nonaktif',
            'is_active' => false,
        ]);

        $this->actingAs($admin)->post(route('admin.personnel.assignments.store'), [
            'user_id' => $staff->id,
            'staff_position_id' => $position->id,
            'start_date' => '2026-12-17',
        ])->assertNotFound();

        $this->assertDatabaseCount('staff_assignments', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_admin_can_create_position_and_assign_it_to_active_staff(): void
    {
        $admin = $this->makeUser('admin', 'admin-assignment');
        $staff = $this->makeUser('guru_bk', 'bk-assignment');

        $this->actingAs($admin)->post(route('admin.personnel.positions.store'), [
            'name' => 'Koordinator BK',
            'code' => 'koordinator_bk',
            'description' => 'Koordinasi layanan BK',
        ])->assertRedirect();

        $position = StaffPosition::where('code', 'koordinator_bk')->firstOrFail();

        $this->post(route('admin.personnel.assignments.store'), [
            'user_id' => $staff->id,
            'staff_position_id' => $position->id,
            'start_date' => '2026-12-16',
            'notes' => 'Penugasan awal',
        ])->assertRedirect();

        $assignment = StaffAssignment::firstOrFail();
        $this->assertSame($staff->staffProfile->id, $assignment->staff_profile_id);
        $this->assertSame($admin->id, $assignment->assigned_by_user_id);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'staff_assignment.created',
            'subject_id' => $assignment->id,
        ]);
    }

    public function test_duplicate_active_assignment_is_rejected(): void
    {
        $admin = $this->makeUser('admin', 'admin-duplicate');
        $staff = $this->makeUser('guru_bk', 'bk-duplicate');
        $profile = $staff->staffProfile()->create([]);
        $position = StaffPosition::create([
            'name' => 'Koordinator Kesiswaan',
            'code' => 'koordinator_kesiswaan',
            'is_active' => true,
        ]);
        StaffAssignment::create([
            'staff_profile_id' => $profile->id,
            'staff_position_id' => $position->id,
            'assigned_by_user_id' => $admin->id,
            'start_date' => '2026-01-01',
        ]);

        $this->actingAs($admin)->from(route('admin.personnel.index'))
            ->post(route('admin.personnel.assignments.store'), [
                'user_id' => $staff->id,
                'staff_position_id' => $position->id,
                'start_date' => '2026-12-16',
            ])->assertStatus(422);

        $this->assertSame(1, StaffAssignment::count());
    }

    public function test_staff_status_cannot_be_changed_while_active_assignments_remain_open(): void
    {
        $admin = $this->makeUser('admin', 'admin-status-open-assignment');
        $staff = $this->makeUser('guru_bk', 'bk-status-open-assignment');
        $profile = $staff->staffProfile()->create(['employment_status' => 'active']);
        $position = StaffPosition::create([
            'name' => 'Petugas Aktif',
            'code' => 'petugas_aktif_status',
            'is_active' => true,
        ]);
        $assignment = StaffAssignment::create([
            'staff_profile_id' => $profile->id,
            'staff_position_id' => $position->id,
            'assigned_by_user_id' => $admin->id,
            'start_date' => '2026-01-01',
        ]);

        $this->actingAs($admin)->patch(route('admin.personnel.profile.update', $staff), [
            'employment_status' => 'leave',
        ])->assertStatus(422);

        $this->assertSame('active', $profile->fresh()->employment_status);
        $this->assertNull($assignment->fresh()->end_date);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_assignment_end_date_cannot_precede_start_date_or_be_in_future(): void
    {
        $admin = $this->makeUser('admin', 'admin-invalid-assignment-dates');
        $staff = $this->makeUser('principal', 'principal-invalid-assignment-dates');
        $profile = $staff->staffProfile()->create([]);
        $position = StaffPosition::create([
            'name' => 'Jabatan Validasi Tanggal',
            'code' => 'jabatan_validasi_tanggal',
            'is_active' => true,
        ]);
        $assignment = StaffAssignment::create([
            'staff_profile_id' => $profile->id,
            'staff_position_id' => $position->id,
            'assigned_by_user_id' => $admin->id,
            'start_date' => '2026-12-10',
        ]);

        $this->actingAs($admin)->patch(route('admin.personnel.assignments.end', $assignment), [
            'end_date' => '2026-12-09',
        ])->assertSessionHasErrors('end_date');

        $this->patch(route('admin.personnel.assignments.end', $assignment), [
            'end_date' => now()->addDay()->toDateString(),
        ])->assertSessionHasErrors('end_date');

        $this->assertNull($assignment->fresh()->end_date);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_inactive_admin_cannot_end_an_existing_personnel_assignment(): void
    {
        $admin = $this->makeUser('admin', 'admin-inactive-end-assignment');
        $staff = $this->makeUser('principal', 'principal-inactive-end-assignment');
        $profile = $staff->staffProfile()->create([]);
        $position = StaffPosition::create([
            'name' => 'Jabatan Perlindungan Riwayat',
            'code' => 'jabatan_perlindungan_riwayat',
            'is_active' => true,
        ]);
        $assignment = StaffAssignment::create([
            'staff_profile_id' => $profile->id,
            'staff_position_id' => $position->id,
            'assigned_by_user_id' => $admin->id,
            'start_date' => '2026-01-01',
        ]);
        $admin->forceFill(['status' => 'inactive'])->save();

        $this->actingAs($admin)->patch(route('admin.personnel.assignments.end', $assignment), [
            'end_date' => '2026-12-16',
        ])->assertUnauthorized();

        $this->assertNull($assignment->fresh()->end_date);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_ending_assignment_preserves_history_and_writes_audit(): void
    {
        $admin = $this->makeUser('admin', 'admin-end');
        $staff = $this->makeUser('principal', 'principal-end');
        $profile = $staff->staffProfile()->create([]);
        $position = StaffPosition::create([
            'name' => 'Kepala Sekolah',
            'code' => 'kepala_sekolah',
            'is_active' => true,
        ]);
        $assignment = StaffAssignment::create([
            'staff_profile_id' => $profile->id,
            'staff_position_id' => $position->id,
            'assigned_by_user_id' => $admin->id,
            'start_date' => '2026-01-01',
        ]);

        $this->actingAs($admin)->patch(route('admin.personnel.assignments.end', $assignment), [
            'end_date' => '2026-12-16',
        ])->assertRedirect();

        $this->assertDatabaseHas('staff_assignments', [
            'id' => $assignment->id,
            'end_date' => '2026-12-16 00:00:00',
        ]);
        $audit = AuditLog::where('event', 'staff_assignment.ended')->firstOrFail();
        $this->assertNull($audit->old_values['end_date']);
        $this->assertSame('2026-12-16', $audit->new_values['end_date']);

        // A repeated request must not rewrite the historical end date or add
        // a second "ended" audit event.
        $this->actingAs($admin)->patch(route('admin.personnel.assignments.end', $assignment), [
            'end_date' => '2026-12-17',
        ])->assertStatus(422);

        $this->assertSame(1, AuditLog::where('event', 'staff_assignment.ended')->count());
        $this->assertDatabaseHas('staff_assignments', [
            'id' => $assignment->id,
            'end_date' => '2026-12-16 00:00:00',
        ]);
    }


    public function test_personnel_with_inactive_employment_status_cannot_receive_assignment(): void
    {
        $admin = $this->makeUser('admin', 'admin-inactive-personnel');
        $staff = $this->makeUser('guru_bk', 'bk-inactive-personnel');
        $staff->staffProfile()->create(['employment_status' => 'leave']);
        $position = StaffPosition::create([
            'name' => 'Petugas Cuti',
            'code' => 'petugas_cuti',
            'is_active' => true,
        ]);

        $this->actingAs($admin)->post(route('admin.personnel.assignments.store'), [
            'user_id' => $staff->id,
            'staff_position_id' => $position->id,
            'start_date' => '2026-12-16',
        ])->assertStatus(422);

        $this->assertDatabaseCount('staff_assignments', 0);
    }

    public function test_assignment_rejects_non_staff_users(): void
    {
        $admin = $this->makeUser('admin', 'admin-reject');
        $student = $this->makeUser('student', 'student-reject');
        $position = StaffPosition::create([
            'name' => 'Petugas Uji',
            'code' => 'petugas_uji',
            'is_active' => true,
        ]);

        $this->actingAs($admin)->post(route('admin.personnel.assignments.store'), [
            'user_id' => $student->id,
            'staff_position_id' => $position->id,
            'start_date' => '2026-12-16',
        ])->assertStatus(422);

        $this->assertDatabaseCount('staff_assignments', 0);
    }
}
