<?php

namespace Tests\Feature;

use App\Models\FormalComplaint;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FormalComplaintTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, string $username): User
    {
        return User::forceCreate([
            'name' => 'Nama '.$username,
            'username' => $username,
            'email' => $username.'@example.test',
            'role' => $role,
            'status' => 'approved',
            'password' => 'Password12345',
            'must_change_password' => false,
        ]);
    }

    private function student(string $username = 'murid-pengaduan'): User
    {
        $user = $this->user('student', $username);
        $user->student()->create([
            'nis' => 'NIS-'.strtoupper(str_replace('-', '', $username)),
            'gender' => 'P',
            'program' => 'bilingual',
            'enrollment_status' => 'active',
        ]);
        return $user;
    }

    private function staff(string $role, string $username): User
    {
        $user = $this->user($role, $username);
        $user->staffProfile()->create(['employment_status' => 'active']);
        return $user;
    }

    public function test_student_complaint_is_automatically_assigned_to_lowest_workload_counselor(): void
    {
        $student = $this->student();
        $first = $this->staff('guru_bk', 'bk-formal-a');
        $second = $this->staff('guru_bk', 'bk-formal-b');

        $this->actingAs($student)->post(route('student.complaints.store'), [
            'category' => 'perundungan_verbal',
            'title' => 'Ejekan berulang',
            'description' => 'Saya mendapat ejekan berulang dari beberapa teman di sekolah.',
        ])->assertRedirect(route('student.complaints.index'));

        $complaint = FormalComplaint::firstOrFail();
        $this->assertSame($first->id, $complaint->assigned_to_user_id);
        $this->assertSame('submitted', $complaint->status);
        $this->assertNotNull($complaint->retention_expires_at);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'complaint.submitted',
            'actor_user_id' => $student->id,
            'subject_id' => $complaint->id,
        ]);

        $secondStudent = $this->student('murid-pengaduan-kedua');
        $this->actingAs($secondStudent)->post(route('student.complaints.store'), [
            'category' => 'perundungan_digital',
            'title' => 'Pesan menyakitkan',
            'description' => 'Saya menerima pesan yang menyakitkan melalui media sosial.',
        ])->assertRedirect();

        $this->assertSame($second->id, FormalComplaint::query()->latest('id')->firstOrFail()->assigned_to_user_id);
    }

    public function test_counselor_can_only_access_assigned_complaints_and_escalate_to_principal(): void
    {
        $student = $this->student();
        $assigned = $this->staff('guru_bk', 'bk-formal-assigned');
        $other = $this->staff('guru_bk', 'bk-formal-other');

        $complaint = FormalComplaint::create([
            'student_id' => $student->student->id,
            'assigned_to_user_id' => $assigned->id,
            'reference_number' => 'NWR-TEST-001',
            'category' => 'lainnya',
            'title' => 'Perlu penanganan',
            'description' => 'Laporan yang membutuhkan tindak lanjut.',
            'status' => 'submitted',
            'assigned_at' => now(),
        ]);

        $this->actingAs($other)->get(route('guru-bk.complaints.show', $complaint))->assertForbidden();

        $this->actingAs($assigned)->post(route('guru-bk.complaints.escalate', $complaint), [
            'escalation_note' => 'Kasus ini memerlukan kewenangan dan dukungan lintas pihak.',
        ])->assertRedirect(route('guru-bk.complaints.index'));

        $this->assertSame('escalated', $complaint->fresh()->status);
        $this->assertNotNull($complaint->fresh()->escalated_at);
    }

    public function test_only_principal_can_assign_anti_bullying_team_after_escalation(): void
    {
        $student = $this->student();
        $counselor = $this->staff('guru_bk', 'bk-formal-escalate');
        $teamMember = $this->staff('anti_bullying', 'tim-formal-one');
        $complaint = FormalComplaint::create([
            'student_id' => $student->student->id,
            'assigned_to_user_id' => $counselor->id,
            'reference_number' => 'NWR-TEST-002',
            'category' => 'lainnya',
            'title' => 'Kasus eskalasi',
            'description' => 'Kasus yang sudah dieskalasikan.',
            'status' => 'escalated',
            'escalated_at' => now(),
            'escalation_note' => 'Perlu koordinasi lanjutan dengan sekolah.',
        ]);

        $payload = ['staff_profile_ids' => [$teamMember->staffProfile->id]];
        $this->actingAs($counselor)->post(route('principal.complaints.team.assign', $complaint), $payload)->assertForbidden();

        $principal = $this->user('principal', 'kepsek-formal');
        $this->actingAs($principal)->post(route('principal.complaints.team.assign', $complaint), $payload)->assertRedirect();

        $this->assertDatabaseHas('formal_complaint_team_assignments', [
            'formal_complaint_id' => $complaint->id,
            'staff_profile_id' => $teamMember->staffProfile->id,
            'assigned_by_user_id' => $principal->id,
            'ended_at' => null,
        ]);
    }

    public function test_anti_bullying_member_sees_only_cases_assigned_to_them(): void
    {
        $student = $this->student();
        $counselor = $this->staff('guru_bk', 'bk-formal-view');
        $assigned = $this->staff('anti_bullying', 'tim-formal-assigned');
        $unassigned = $this->staff('anti_bullying', 'tim-formal-unassigned');
        $complaint = FormalComplaint::create([
            'student_id' => $student->student->id,
            'assigned_to_user_id' => $counselor->id,
            'reference_number' => 'NWR-TEST-003',
            'category' => 'lainnya',
            'title' => 'Kasus terbatas',
            'description' => 'Hanya anggota tim yang ditugaskan yang boleh melihat.',
            'status' => 'escalated',
            'escalated_at' => now(),
            'escalation_note' => 'Eskalasi kepada tim.',
        ]);
        $complaint->teamAssignments()->create([
            'staff_profile_id' => $assigned->staffProfile->id,
            'assigned_by_user_id' => $this->user('principal', 'kepsek-formal-view')->id,
            'assigned_at' => now(),
        ]);

        $this->actingAs($unassigned)->get(route('anti-bullying.complaints.index'))->assertOk()->assertDontSee('NWR-TEST-003');
        $this->actingAs($assigned)->get(route('anti-bullying.complaints.index'))->assertOk()->assertSee('NWR-TEST-003');
    }
}
