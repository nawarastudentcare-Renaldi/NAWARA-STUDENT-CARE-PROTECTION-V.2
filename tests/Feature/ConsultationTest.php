<?php

namespace Tests\Feature;

use App\Models\ConsultationRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConsultationTest extends TestCase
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

    private function student(): User
    {
        $user = $this->user('student', 'murid-konsultasi');
        $user->student()->create([
            'nis' => 'NIS-KONSULTASI-01',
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

    public function test_student_can_request_consultation_and_assigned_counselor_can_accept_with_note(): void
    {
        $student = $this->student();
        $counselor = $this->counselor('bk-konsultasi');

        $this->actingAs($student)->post(route('student.consultations.store'), [
            'counselor_staff_profile_id' => $counselor->staffProfile->id,
            'topic' => 'Kesulitan belajar',
            'details' => 'Saya membutuhkan arahan untuk mengatur waktu belajar.',
        ])->assertRedirect(route('student.consultations.index'));

        $consultation = ConsultationRequest::firstOrFail();
        $this->assertSame('pending', $consultation->status);

        $this->actingAs($counselor)->post(route('guru-bk.consultations.respond', $consultation), [
            'decision' => 'accepted',
            'response_note' => 'Permohonan diterima. Silakan koordinasikan jadwal.',
        ])->assertRedirect();

        $this->assertSame('accepted', $consultation->fresh()->status);
        $this->assertNotNull($consultation->fresh()->responded_at);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'consultation.responded',
            'actor_user_id' => $counselor->id,
            'subject_id' => $consultation->id,
        ]);
    }

    public function test_counselor_cannot_respond_to_another_counselors_consultation(): void
    {
        $student = $this->student();
        $assigned = $this->counselor('bk-konsultasi-assigned');
        $other = $this->counselor('bk-konsultasi-other');

        $consultation = ConsultationRequest::create([
            'student_id' => $student->student->id,
            'counselor_staff_profile_id' => $assigned->staffProfile->id,
            'topic' => 'Pertemanan',
            'details' => 'Saya ingin berkonsultasi mengenai pertemanan.',
            'status' => 'pending',
        ]);

        $this->actingAs($other)->post(route('guru-bk.consultations.respond', $consultation), [
            'decision' => 'rejected',
            'response_note' => 'Tidak dapat menerima permohonan.',
        ])->assertNotFound();

        $this->assertSame('pending', $consultation->fresh()->status);
    }

    public function test_consultation_can_only_be_responded_to_once(): void
    {
        $student = $this->student();
        $counselor = $this->counselor('bk-konsultasi-once');

        $consultation = ConsultationRequest::create([
            'student_id' => $student->student->id,
            'counselor_staff_profile_id' => $counselor->staffProfile->id,
            'topic' => 'Masalah pribadi',
            'details' => 'Saya ingin meminta waktu untuk konsultasi.',
            'status' => 'accepted',
            'response_note' => 'Sudah dijadwalkan.',
        ]);

        $this->actingAs($counselor)->post(route('guru-bk.consultations.respond', $consultation), [
            'decision' => 'rejected',
            'response_note' => 'Perubahan tanggapan.',
        ])->assertStatus(409);

        $this->assertSame('accepted', $consultation->fresh()->status);
    }
    public function test_admin_can_open_read_only_consultation_monitoring(): void
    {
        $student = $this->student();
        $counselor = $this->counselor('bk-admin-monitor');
        ConsultationRequest::create([
            'student_id' => $student->student->id,
            'counselor_staff_profile_id' => $counselor->staffProfile->id,
            'topic' => 'Pemantauan admin',
            'details' => 'Informasi konsultasi tidak boleh diubah oleh admin.',
            'status' => 'pending',
        ]);
        $admin = $this->user('admin', 'admin-konsultasi-monitor');

        $this->actingAs($admin)->get(route('admin.consultations.index'))
            ->assertOk()
            ->assertSee('Pemantauan Konsultasi BK')
            ->assertSee('Pemantauan admin');
    }

}
