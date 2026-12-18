<?php

namespace Tests\Feature;

use App\Models\ConsultationRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

        $requestNotice = DB::table('notifications')
            ->where('notifiable_type', User::class)
            ->where('notifiable_id', $counselor->id)
            ->first();
        $this->assertNotNull($requestNotice, 'Guru BK yang dipilih harus menerima notifikasi permohonan konsultasi.');
        $this->assertSame('consultation.requested', json_decode($requestNotice->data, true)['event']);
        $this->assertDatabaseMissing('notifications', [
            'notifiable_type' => User::class,
            'notifiable_id' => $student->id,
        ]);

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
        $responseNotice = DB::table('notifications')
            ->where('notifiable_type', User::class)
            ->where('notifiable_id', $student->id)
            ->first();
        $this->assertNotNull($responseNotice, 'Murid harus menerima notifikasi tanggapan konsultasi.');
        $this->assertSame('consultation.responded', json_decode($responseNotice->data, true)['event']);
        $this->assertDatabaseMissing('notifications', [
            'notifiable_type' => User::class,
            'notifiable_id' => $counselor->id,
            'data' => $responseNotice->data,
        ]);
    }

    public function test_student_cannot_request_consultation_from_inactive_or_unapproved_counselor(): void
    {
        $student = $this->student();
        $inactive = $this->counselor('bk-inactive-intake');
        $inactive->staffProfile->forceFill(['employment_status' => 'inactive'])->save();

        $this->actingAs($student)->post(route('student.consultations.store'), [
            'counselor_staff_profile_id' => $inactive->staffProfile->id,
            'topic' => 'Dukungan belajar',
            'details' => 'Saya membutuhkan arahan untuk kegiatan belajar.',
        ])->assertNotFound();

        $unapproved = $this->counselor('bk-unapproved-intake');
        $unapproved->forceFill(['status' => 'pending'])->save();

        $this->actingAs($student)->post(route('student.consultations.store'), [
            'counselor_staff_profile_id' => $unapproved->staffProfile->id,
            'topic' => 'Dukungan belajar',
            'details' => 'Saya membutuhkan arahan untuk kegiatan belajar.',
        ])->assertNotFound();

        $this->assertDatabaseCount('consultation_requests', 0);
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

        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $admin->id,
            'event' => 'consultation.admin_monitoring_viewed',
            'subject_type' => ConsultationRequest::class,
            'subject_id' => null,
        ]);
    }

    public function test_unapproved_or_inactive_counselor_cannot_open_or_respond_to_consultations(): void
    {
        $student = $this->student();
        $counselor = $this->counselor('bk-inactive-consultation');
        $consultation = ConsultationRequest::create([
            'student_id' => $student->student->id,
            'counselor_staff_profile_id' => $counselor->staffProfile->id,
            'topic' => 'Dukungan belajar',
            'details' => 'Saya membutuhkan bantuan mengatur kegiatan belajar.',
            'status' => 'pending',
        ]);

        $counselor->forceFill(['status' => 'pending'])->save();
        $this->actingAs($counselor)->get(route('guru-bk.consultations.index'))->assertUnauthorized();
        $this->actingAs($counselor)->post(route('guru-bk.consultations.respond', $consultation), [
            'decision' => 'accepted',
            'response_note' => 'Permohonan diterima dan akan dijadwalkan.',
        ])->assertUnauthorized();
        $this->assertSame('pending', $consultation->fresh()->status);

        $counselor->forceFill(['status' => 'approved'])->save();
        $counselor->staffProfile->forceFill(['employment_status' => 'inactive'])->save();
        $this->actingAs($counselor)->get(route('guru-bk.consultations.index'))->assertForbidden();
        $this->actingAs($counselor)->post(route('guru-bk.consultations.respond', $consultation), [
            'decision' => 'accepted',
            'response_note' => 'Permohonan diterima dan akan dijadwalkan.',
        ])->assertForbidden();
        $this->assertSame('pending', $consultation->fresh()->status);
    }



    public function test_counselor_inbox_view_is_audited_without_recording_consultation_content(): void
    {
        $student = $this->student();
        $counselor = $this->counselor('bk-consultation-inbox-audit');
        ConsultationRequest::create([
            'student_id' => $student->student->id,
            'counselor_staff_profile_id' => $counselor->staffProfile->id,
            'topic' => 'Topik rahasia murid',
            'details' => 'Isi konsultasi pribadi tidak boleh masuk metadata audit.',
            'status' => 'pending',
        ]);

        $this->actingAs($counselor)->get(route('guru-bk.consultations.index'))
            ->assertOk()
            ->assertSee('Topik rahasia murid');

        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $counselor->id,
            'event' => 'consultation.counselor_inbox_viewed',
            'subject_type' => ConsultationRequest::class,
            'subject_id' => null,
        ]);

        $audit = \App\Models\AuditLog::query()
            ->where('actor_user_id', $counselor->id)
            ->where('event', 'consultation.counselor_inbox_viewed')
            ->firstOrFail();

        $metadata = json_encode($audit->new_values);
        $this->assertStringNotContainsString('Topik rahasia murid', $metadata);
        $this->assertStringNotContainsString('Isi konsultasi pribadi', $metadata);
    }


    public function test_consultation_response_audit_does_not_store_private_response_text(): void
    {
        $student = $this->student();
        $counselor = $this->counselor('bk-consultation-private-audit');
        $consultation = ConsultationRequest::create([
            'student_id' => $student->student->id,
            'counselor_staff_profile_id' => $counselor->staffProfile->id,
            'topic' => 'Konsultasi pribadi',
            'details' => 'Rincian pribadi dari murid untuk pengujian.',
            'status' => 'pending',
        ]);
        $privateNote = 'Catatan tanggapan pribadi yang tidak boleh tersimpan di audit.';

        $this->actingAs($counselor)->post(route('guru-bk.consultations.respond', $consultation), [
            'decision' => 'accepted',
            'response_note' => $privateNote,
        ])->assertRedirect();

        $audit = \App\Models\AuditLog::query()
            ->where('event', 'consultation.responded')
            ->where('subject_id', $consultation->id)
            ->firstOrFail();

        $metadata = json_encode([$audit->old_values, $audit->new_values]);
        $this->assertStringNotContainsString($privateNote, $metadata);
        $this->assertStringNotContainsString('Rincian pribadi dari murid', $metadata);
        $this->assertSame('pending', $audit->old_values['status']);
        $this->assertSame('accepted', $audit->new_values['status']);
        $this->assertTrue($audit->new_values['response_note_changed']);
        $this->assertSame($privateNote, $consultation->fresh()->response_note);
    }


    public function test_student_consultation_inbox_is_scoped_and_access_is_audited_without_private_content(): void
    {
        $student = $this->student();
        $otherStudent = $this->user('student', 'murid-konsultasi-lain');
        $otherStudent->student()->create([
            'nis' => 'NIS-KONSULTASI-02',
            'gender' => 'L',
            'program' => 'regular',
            'enrollment_status' => 'active',
        ]);
        $counselor = $this->counselor('bk-student-inbox-audit');

        ConsultationRequest::create([
            'student_id' => $student->student->id,
            'counselor_staff_profile_id' => $counselor->staffProfile->id,
            'topic' => 'Topik milik murid pertama',
            'details' => 'Isi konsultasi privat milik murid pertama.',
            'status' => 'pending',
        ]);
        ConsultationRequest::create([
            'student_id' => $otherStudent->student->id,
            'counselor_staff_profile_id' => $counselor->staffProfile->id,
            'topic' => 'Topik milik murid lain',
            'details' => 'Isi konsultasi privat milik murid lain.',
            'status' => 'pending',
        ]);

        $this->actingAs($student)->get(route('student.consultations.index'))
            ->assertOk()
            ->assertSee('Topik milik murid pertama')
            ->assertDontSee('Topik milik murid lain');

        $audit = \App\Models\AuditLog::query()
            ->where('actor_user_id', $student->id)
            ->where('event', 'consultation.student_inbox_viewed')
            ->firstOrFail();

        $metadata = json_encode($audit->new_values);
        $this->assertStringNotContainsString('Topik milik murid pertama', $metadata);
        $this->assertStringNotContainsString('Isi konsultasi privat', $metadata);
        $this->assertSame(1, $audit->new_values['total_records']);
    }


    public function test_admin_can_respond_as_substitute_only_when_assigned_counselor_is_unavailable(): void
    {
        $student = $this->student();
        $counselor = $this->counselor('bk-substitute-consultation');
        $consultation = ConsultationRequest::create([
            'student_id' => $student->student->id,
            'counselor_staff_profile_id' => $counselor->staffProfile->id,
            'topic' => 'Permohonan pengganti',
            'details' => 'Murid membutuhkan tanggapan saat Guru BK tidak tersedia.',
            'status' => 'pending',
        ]);
        $admin = $this->user('admin', 'admin-substitute-consultation');

        $this->actingAs($admin)->post(route('admin.consultations.substitute-respond', $consultation), [
            'decision' => 'accepted',
            'response_note' => 'Admin bertugas sebagai petugas pengganti.',
        ])->assertStatus(409);

        $counselor->staffProfile->forceFill(['employment_status' => 'inactive'])->save();

        $this->actingAs($admin)->post(route('admin.consultations.substitute-respond', $consultation), [
            'decision' => 'accepted',
            'response_note' => 'Admin bertugas sebagai petugas pengganti.',
        ])->assertRedirect();

        $this->assertSame('accepted', $consultation->fresh()->status);
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $admin->id,
            'event' => 'consultation.admin_substitute_responded',
            'subject_type' => ConsultationRequest::class,
            'subject_id' => $consultation->id,
        ]);
    }


    public function test_consultation_request_audit_does_not_store_private_topic_or_details(): void
    {
        $student = $this->student();
        $counselor = $this->counselor('bk-consultation-request-audit');
        $privateTopic = 'TOPIK-RAHASIA-UNIK-NAWARA';
        $privateDetails = 'DETAIL-RAHASIA-UNIK-NAWARA';

        $this->actingAs($student)->post(route('student.consultations.store'), [
            'counselor_staff_profile_id' => $counselor->staffProfile->id,
            'topic' => $privateTopic,
            'details' => $privateDetails,
        ])->assertRedirect(route('student.consultations.index'));

        $audit = \App\Models\AuditLog::query()
            ->where('actor_user_id', $student->id)
            ->where('event', 'consultation.requested')
            ->firstOrFail();

        $metadata = json_encode([$audit->old_values, $audit->new_values]);
        $this->assertStringNotContainsString($privateTopic, $metadata);
        $this->assertStringNotContainsString($privateDetails, $metadata);
        $this->assertTrue($audit->new_values['topic_recorded']);
        $this->assertSame('pending', $audit->new_values['status']);
    }


    public function test_counselor_inbox_only_displays_consultations_assigned_to_its_own_profile(): void
    {
        $student = $this->student();
        $assignedCounselor = $this->counselor('bk-inbox-assigned-scope');
        $otherCounselor = $this->counselor('bk-inbox-other-scope');

        ConsultationRequest::create([
            'student_id' => $student->student->id,
            'counselor_staff_profile_id' => $assignedCounselor->staffProfile->id,
            'topic' => 'Topik penugasan sendiri',
            'details' => 'Rincian yang hanya boleh terlihat oleh Guru BK tujuan.',
            'status' => 'pending',
        ]);
        ConsultationRequest::create([
            'student_id' => $student->student->id,
            'counselor_staff_profile_id' => $otherCounselor->staffProfile->id,
            'topic' => 'Topik penugasan Guru BK lain',
            'details' => 'Rincian ini tidak boleh terlihat oleh Guru BK pertama.',
            'status' => 'pending',
        ]);

        $this->actingAs($assignedCounselor)->get(route('guru-bk.consultations.index'))
            ->assertOk()
            ->assertSee('Topik penugasan sendiri')
            ->assertDontSee('Topik penugasan Guru BK lain')
            ->assertDontSee('Rincian ini tidak boleh terlihat oleh Guru BK pertama.');
    }

    public function test_student_with_inactive_enrollment_cannot_open_consultation_history(): void
    {
        $student = $this->student();
        $student->student->forceFill(['enrollment_status' => 'alumni'])->save();

        $this->actingAs($student)->get(route('student.consultations.index'))
            ->assertForbidden();
    }

}
