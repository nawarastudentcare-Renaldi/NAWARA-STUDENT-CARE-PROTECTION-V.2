<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\FormalComplaint;
use App\Models\SchoolClass;
use App\Models\StudentClassHistory;
use App\Models\StudentSuspension;
use App\Models\StudentViolation;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AlumniRetentionTest extends TestCase
{
    use RefreshDatabase;

    private function makeAlumni(string $suffix, string $expiry): array
    {
        $user = User::forceCreate([
            'name' => 'Alumni ' . $suffix,
            'username' => 'alumni-' . $suffix,
            'email' => 'alumni-' . $suffix . '@example.test',
            'role' => 'student',
            'status' => 'approved',
            'password' => 'Password12345',
            'must_change_password' => false,
        ]);

        $student = Student::forceCreate([
            'user_id' => $user->id,
            'nis' => 'NIS-ALUMNI-' . strtoupper($suffix),
            'gender' => 'L',
            'program' => 'bilingual',
            'enrollment_status' => 'alumni',
            'alumni_at' => now()->subYear(),
            'alumni_retention_expires_at' => $expiry,
        ]);

        return [$user, $student];
    }

    public function test_expired_alumni_account_is_deactivated_and_student_record_is_preserved(): void
    {
        [$user, $student] = $this->makeAlumni('expired', now()->subMinute()->toDateTimeString());
        [$futureUser, $futureStudent] = $this->makeAlumni('future', now()->addDay()->toDateTimeString());

        $this->artisan('nawara:archive-expired-alumni')->assertExitCode(0);

        $this->assertSame('inactive', $user->fresh()->status);
        $this->assertSame('archived', $student->fresh()->enrollment_status);
        $this->assertNotNull($student->fresh()->alumni_archived_at);
        $this->assertSame('approved', $futureUser->fresh()->status);
        $this->assertSame('alumni', $futureStudent->fresh()->enrollment_status);
        $this->assertNull($futureStudent->fresh()->alumni_archived_at);

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'student.alumni_archived',
            'actor_user_id' => null,
            'subject_type' => Student::class,
            'subject_id' => $student->id,
        ]);

        $archiveAudit = AuditLog::where('event', 'student.alumni_archived')
            ->where('subject_type', Student::class)
            ->where('subject_id', $student->id)
            ->sole();
        $this->assertSame('alumni', $archiveAudit->old_values['enrollment_status']);
        $this->assertSame('approved', $archiveAudit->old_values['account_status']);
        $this->assertSame('archived', $archiveAudit->new_values['enrollment_status']);
        $this->assertSame('inactive', $archiveAudit->new_values['account_status']);
        $this->assertTrue($archiveAudit->new_values['linked_records_preserved']);
        $this->assertNotEmpty($archiveAudit->new_values['alumni_archived_at']);

        $this->artisan('nawara:archive-expired-alumni')->assertExitCode(0);
        $this->assertSame(1, AuditLog::where('event', 'student.alumni_archived')->count());
        $this->assertDatabaseHas('students', ['id' => $student->id, 'user_id' => $user->id]);

        // Archived alumni records remain available to authorized staff, but the account
        // must no longer enter student-only application routes.
        $this->actingAs($user->fresh())
            ->get(route('student.dashboard'))
            ->assertUnauthorized();
    }

    public function test_student_roster_defaults_to_active_and_keeps_alumni_and_archives_in_explicit_filters(): void
    {
        $admin = User::forceCreate([
            'name' => 'Admin Roster',
            'username' => 'admin-roster-alumni',
            'email' => 'admin-roster-alumni@example.test',
            'role' => 'admin',
            'status' => 'approved',
            'password' => 'Password12345',
            'must_change_password' => false,
        ]);

        [, $alumni] = $this->makeAlumni('roster-alumni', now()->addYear()->toDateTimeString());
        [, $archived] = $this->makeAlumni('roster-archived', now()->subDay()->toDateTimeString());
        $archived->forceFill(['enrollment_status' => 'archived', 'alumni_archived_at' => now()])->save();

        $activeUser = User::forceCreate([
            'name' => 'Murid Aktif Roster',
            'username' => 'murid-aktif-roster',
            'email' => 'murid-aktif-roster@example.test',
            'role' => 'student',
            'status' => 'approved',
            'password' => 'Password12345',
            'must_change_password' => false,
        ]);
        Student::forceCreate([
            'user_id' => $activeUser->id,
            'nis' => 'NIS-ROSTER-ACTIVE',
            'gender' => 'L',
            'program' => 'bilingual',
            'enrollment_status' => 'active',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.students.index'))
            ->assertOk()
            ->assertSee('Murid Aktif Roster')
            ->assertDontSee('Alumni roster-alumni')
            ->assertDontSee('Alumni roster-archived');

        $this->get(route('admin.students.index', ['status' => 'alumni']))
            ->assertOk()
            ->assertSee('Alumni roster-alumni')
            ->assertDontSee('Alumni roster-archived');

        $this->get(route('admin.students.index', ['status' => 'archived']))
            ->assertOk()
            ->assertSee('Alumni roster-archived')
            ->assertDontSee('Alumni roster-alumni');

        $this->get(route('admin.students.index', ['status' => 'all']))
            ->assertOk()
            ->assertSee('Murid Aktif Roster')
            ->assertSee('Alumni roster-alumni')
            ->assertSee('Alumni roster-archived');
    }

    public function test_archiving_alumni_preserves_class_discipline_suspension_and_complaint_history(): void
    {
        [$user, $student] = $this->makeAlumni('preserved', now()->subMinute()->toDateTimeString());
        $staff = User::forceCreate([
            'name' => 'Petugas Arsip',
            'username' => 'petugas-arsip-alumni',
            'email' => 'petugas-arsip-alumni@example.test',
            'role' => 'guru_bk',
            'status' => 'approved',
            'password' => 'Password12345',
            'must_change_password' => false,
        ]);

        $year = AcademicYear::create([
            'name' => '2026/2027',
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
            'status' => 'active',
        ]);
        $class = SchoolClass::forceCreate([
            'academic_year_id' => $year->id,
            'name' => 'VII Bilingual A',
            'grade_level' => 'VII',
            'program' => 'bilingual',
            'capacity' => 40,
            'status' => 'active',
        ]);
        $history = StudentClassHistory::forceCreate([
            'student_id' => $student->id,
            'school_class_id' => $class->id,
            'start_date' => '2026-07-01',
            'placement_method' => 'manual',
            'status' => 'completed',
        ]);
        $violation = StudentViolation::forceCreate([
            'student_id' => $student->id,
            'recorded_by_user_id' => $staff->id,
            'incident_date' => '2026-08-01',
            'category' => 'Ketertiban',
            'description' => 'Riwayat pelanggaran yang wajib dipertahankan sebagai arsip.',
            'points' => 5,
            'status' => 'revoked',
        ]);
        $suspension = StudentSuspension::forceCreate([
            'student_id' => $student->id,
            'created_by_user_id' => $staff->id,
            'starts_on' => '2026-08-02',
            'ends_on' => '2026-08-03',
            'internal_reason' => 'Riwayat skorsing yang harus tetap tersedia untuk arsip sekolah.',
            'status' => 'completed',
        ]);
        $task = $suspension->tasks()->create([
            'created_by_user_id' => $staff->id,
            'title' => 'Tugas arsip',
            'instructions' => 'Tugas yang telah diberikan kepada murid.',
            'student_response' => 'Jawaban tugas murid yang harus tetap tersimpan.',
            'status' => 'reviewed',
        ]);
        $complaint = FormalComplaint::create([
            'student_id' => $student->id,
            'assigned_to_user_id' => $staff->id,
            'reference_number' => 'NWR-ALUMNI-PRESERVED',
            'category' => 'Perundungan',
            'title' => 'Riwayat pengaduan',
            'description' => 'Isi riwayat pengaduan yang tetap terhubung ke data murid.',
            'status' => 'resolved',
        ]);

        $this->artisan('nawara:archive-expired-alumni')->assertExitCode(0);

        $this->assertSame('inactive', $user->fresh()->status);
        $this->assertSame('archived', $student->fresh()->enrollment_status);
        $this->assertDatabaseHas('student_class_histories', ['id' => $history->id, 'student_id' => $student->id]);
        $this->assertDatabaseHas('student_violations', ['id' => $violation->id, 'student_id' => $student->id]);
        $this->assertDatabaseHas('student_suspensions', ['id' => $suspension->id, 'student_id' => $student->id]);
        $this->assertDatabaseHas('suspension_tasks', ['id' => $task->id, 'student_response' => 'Jawaban tugas murid yang harus tetap tersimpan.']);
        $this->assertDatabaseHas('formal_complaints', ['id' => $complaint->id, 'student_id' => $student->id]);
    }


    public function test_student_roster_shows_retention_alerts_for_due_and_expiring_alumni_only(): void
    {
        $admin = User::forceCreate([
            'name' => 'Admin Retention Alerts',
            'username' => 'admin-retention-alerts',
            'email' => 'admin-retention-alerts@example.test',
            'role' => 'admin',
            'status' => 'approved',
            'password' => 'Password12345',
            'must_change_password' => false,
        ]);

        [, $due] = $this->makeAlumni('alert-due', now()->subDay()->toDateTimeString());
        [, $soon] = $this->makeAlumni('alert-soon', now()->addDays(15)->toDateTimeString());
        [, $archived] = $this->makeAlumni('alert-archived', now()->subDay()->toDateTimeString());
        $archived->forceFill(['enrollment_status' => 'archived', 'alumni_archived_at' => now()])->save();

        $this->actingAs($admin)
            ->get(route('admin.students.index'))
            ->assertOk()
            ->assertSee('Pengingat Retensi Alumni')
            ->assertSee('1 alumni telah melewati masa retensi')
            ->assertSee('1 alumni akan memasuki akhir masa retensi dalam 30 hari')
            ->assertSee('Data kasus, riwayat kelas, dan catatan pembinaan tetap dipertahankan');
    }

    public function test_archived_alumni_profile_cannot_be_modified_by_staff(): void
    {
        $admin = User::forceCreate([
            'name' => 'Admin Arsip Readonly',
            'username' => 'admin-arsip-readonly',
            'email' => 'admin-arsip-readonly@example.test',
            'role' => 'admin',
            'status' => 'approved',
            'password' => 'Password12345',
            'must_change_password' => false,
        ]);
        [$user, $student] = $this->makeAlumni('readonly-archive', now()->subDay()->toDateTimeString());
        $student->forceFill([
            'enrollment_status' => 'archived',
            'alumni_archived_at' => now(),
        ])->save();

        $this->actingAs($admin)
            ->get(route('admin.students.edit', $student))
            ->assertOk()
            ->assertSee('Arsip alumni — hanya baca.')
            ->assertSee('Kembali ke Arsip Alumni')
            ->assertDontSee('Simpan Perubahan');

        $this->actingAs($admin)
            ->put(route('admin.students.update', $student), [
                'name' => 'Nama Arsip Diubah',
                'nis' => $student->nis,
                'gender' => 'P',
            ])
            ->assertStatus(422);

        $this->assertSame('Alumni readonly-archive', $user->fresh()->name);
        $this->assertSame('archived', $student->fresh()->enrollment_status);
        $this->assertSame('L', $student->fresh()->gender);
        $this->assertDatabaseMissing('audit_logs', [
            'event' => 'student.profile_updated',
            'subject_type' => Student::class,
            'subject_id' => $student->id,
        ]);
    }

}
