<?php

namespace Tests\Feature;

use App\Models\StudentViolation;
use App\Models\User;
use App\Models\ViolationCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ViolationVerificationTest extends TestCase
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

    private function student(string $username): User
    {
        $user = $this->user('student', $username);
        $user->student()->create([
            'nis' => 'NIS-' . strtoupper(str_replace('-', '', $username)),
            'gender' => 'P',
            'program' => 'bilingual',
            'enrollment_status' => 'active',
        ]);

        return $user;
    }

    private function counselor(string $username): User
    {
        $user = $this->user('guru_bk', $username);
        $user->staffProfile()->create(['employment_status' => 'active']);

        return $user;
    }

    public function test_only_admin_can_manage_official_violation_catalog(): void
    {
        $admin = $this->user('admin', 'admin-katalog');
        $counselor = $this->counselor('bk-katalog');

        $this->actingAs($admin)
            ->post(route('admin.violation-catalog.store'), [
                'category' => 'Perundungan verbal',
                'description' => 'Ketentuan resmi sekolah untuk tindakan perundungan secara verbal.',
                'points' => 30,
            ])
            ->assertRedirect(route('admin.violation-catalog.index'));

        $this->assertDatabaseHas('violation_catalog', [
            'category' => 'Perundungan verbal',
            'points' => 30,
            'is_active' => true,
        ]);

        $this->actingAs($counselor)
            ->get(route('admin.violation-catalog.index'))
            ->assertForbidden();
    }

    public function test_violation_points_are_added_only_after_verification_and_student_can_respond_without_seeing_internal_details(): void
    {
        $admin = $this->user('admin', 'admin-verifikasi-pelanggaran');
        $counselor = $this->counselor('bk-verifikasi-pelanggaran');
        $student = $this->student('murid-verifikasi-pelanggaran');
        $catalog = ViolationCatalog::create([
            'category' => 'Perundungan',
            'description' => 'Bobot sesuai ketentuan resmi sekolah untuk perundungan.',
            'points' => 30,
            'is_active' => true,
            'created_by_user_id' => $admin->id,
        ]);

        $this->actingAs($counselor)
            ->post(route('staff.discipline.violations.store', $student->student), [
                'incident_date' => now()->toDateString(),
                'violation_catalog_id' => $catalog->id,
                'description' => 'Uraian internal kejadian yang hanya dapat dibaca petugas berwenang.',
            ])
            ->assertRedirect(route('staff.discipline.show', $student->student));

        $violation = StudentViolation::query()->firstOrFail();
        $this->assertSame('pending_verification', $violation->status);
        $this->assertSame(0, (int) $student->student->violations()->whereIn('status', ['verified', 'active'])->sum('points'));

        $this->actingAs($student)
            ->get(route('student.discipline.summary'))
            ->assertOk()
            ->assertSee('Perundungan')
            ->assertSee('Menunggu Verifikasi')
            ->assertDontSee('Uraian internal kejadian');

        $this->actingAs($student)
            ->post(route('student.discipline.respond', $violation), [
                'student_response' => 'Saya ingin menjelaskan bahwa saya tidak melakukan tindakan seperti yang dilaporkan.',
            ])
            ->assertRedirect(route('student.discipline.summary'));

        $this->assertDatabaseHas('student_violations', [
            'id' => $violation->id,
            'student_response' => 'Saya ingin menjelaskan bahwa saya tidak melakukan tindakan seperti yang dilaporkan.',
        ]);

        $this->actingAs($counselor)
            ->patch(route('staff.discipline.violations.verify', [$student->student, $violation]), [
                'decision' => 'verified',
                'verification_note' => 'Keterangan dan bukti telah diperiksa secara objektif oleh Guru BK.',
            ])
            ->assertRedirect(route('staff.discipline.show', $student->student));

        $this->assertDatabaseHas('student_violations', [
            'id' => $violation->id,
            'status' => 'verified',
            'verified_by_user_id' => $counselor->id,
            'points' => 30,
        ]);
        $this->assertSame(30, (int) $student->student->violations()->where('status', 'verified')->sum('points'));

        $secondCatalog = ViolationCatalog::create([
            'category' => 'Ketidaktertiban',
            'description' => 'Bobot sesuai ketentuan resmi sekolah untuk ketidaktertiban.',
            'points' => 25,
            'is_active' => true,
            'created_by_user_id' => $admin->id,
        ]);

        $this->actingAs($counselor)
            ->post(route('staff.discipline.violations.store', $student->student), [
                'incident_date' => now()->toDateString(),
                'violation_catalog_id' => $secondCatalog->id,
                'description' => 'Uraian internal kejadian kedua untuk pengujian keputusan tidak terbukti.',
            ])
            ->assertRedirect(route('staff.discipline.show', $student->student));

        $unproven = StudentViolation::query()->latest('id')->firstOrFail();
        $this->actingAs($counselor)
            ->patch(route('staff.discipline.violations.verify', [$student->student, $unproven]), [
                'decision' => 'unproven',
                'verification_note' => 'Pemeriksaan tidak menemukan bukti yang cukup untuk membuktikan laporan.',
            ])
            ->assertRedirect(route('staff.discipline.show', $student->student));

        $this->assertDatabaseHas('student_violations', [
            'id' => $unproven->id,
            'status' => 'unproven',
        ]);
        $this->assertSame(30, (int) $student->student->violations()->where('status', 'verified')->sum('points'));
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $counselor->id,
            'event' => 'student.violation_verified',
            'subject_id' => $unproven->id,
        ]);
    }
}
