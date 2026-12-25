<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\OfficialReport;
use App\Models\StudentParentSummons;
use App\Models\StudentSuspension;
use App\Models\StudentViolation;
use App\Models\StoryIdentitySetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class StudentDisciplineTest extends TestCase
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

    private function student(string $username): User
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

    private function counselor(string $username): User
    {
        $user = $this->user('guru_bk', $username);
        $user->staffProfile()->create(['employment_status' => 'active']);
        return $user;
    }

    public function test_active_violation_points_use_the_three_required_thresholds_and_can_be_revoked(): void
    {
        $student = $this->student('murid-poin');
        $counselor = $this->counselor('bk-poin');
        $studentModel = $student->student;

        StudentViolation::create([
            'student_id' => $studentModel->id,
            'recorded_by_user_id' => $counselor->id,
            'incident_date' => now()->toDateString(),
            'category' => 'Kedisiplinan',
            'description' => 'Catatan pelanggaran pertama untuk uji ambang poin.',
            'points' => 30,
            'status' => 'verified',
            'verified_by_user_id' => $counselor->id,
            'verified_at' => now(),
        ]);
        StudentViolation::create([
            'student_id' => $studentModel->id,
            'recorded_by_user_id' => $counselor->id,
            'incident_date' => now()->toDateString(),
            'category' => 'Ketertiban',
            'description' => 'Catatan pelanggaran kedua untuk uji ambang poin.',
            'points' => 20,
            'status' => 'verified',
            'verified_by_user_id' => $counselor->id,
            'verified_at' => now(),
        ]);

        $this->actingAs($counselor)->get(route('staff.discipline.index'))
            ->assertOk()->assertSee('50')->assertSee('Merah');

        $this->actingAs($counselor)->get(route('staff.discipline.show', $studentModel))
            ->assertOk()->assertSee('Catatan Pembinaan Murid')->assertSee('Riwayat Pelanggaran');

        $violation = StudentViolation::query()->where('student_id', $studentModel->id)->firstOrFail();
        $this->actingAs($counselor)->patch(route('staff.discipline.violations.revoke', [$studentModel, $violation]), [
            'revocation_reason' => 'Catatan dibatalkan setelah verifikasi ulang oleh petugas.',
        ])->assertRedirect(route('staff.discipline.show', $studentModel));

        $this->assertSame(20, (int) $studentModel->violations()->where('status', 'verified')->sum('points'));
        $this->assertDatabaseHas('audit_logs', ['event' => 'student.violation_revoked', 'actor_user_id' => $counselor->id]);
    }

    public function test_admin_utama_can_monitor_discipline_read_only_and_download_red_pdf(): void
    {
        $student = $this->student('murid-admin-utama-discipline');
        $counselor = $this->counselor('bk-admin-utama-discipline');
        $designatedAdmin = $this->user('admin', 'admin-utama-discipline');

        StoryIdentitySetting::query()->forceCreate([
            'id' => 1,
            'code_hash' => Hash::make('KodeRahasia-NAWARA-2026'),
            'authorized_admin_user_id' => $designatedAdmin->id,
            'changed_by_user_id' => $designatedAdmin->id,
        ]);

        StudentViolation::create([
            'student_id' => $student->student->id,
            'recorded_by_user_id' => $counselor->id,
            'incident_date' => now()->toDateString(),
            'category' => 'Perundungan',
            'description' => 'Catatan internal untuk pemantauan Admin Utama.',
            'points' => 50,
            'status' => 'verified',
            'verified_by_user_id' => $counselor->id,
            'verified_at' => now(),
        ]);

        $this->actingAs($designatedAdmin)
            ->get(route('staff.discipline.index'))
            ->assertOk()
            ->assertSee('pemantauan baca-saja');

        $this->actingAs($designatedAdmin)
            ->get(route('staff.discipline.show', $student->student))
            ->assertOk()
            ->assertSee('Mode Admin Utama')
            ->assertSee('Catatan internal untuk pemantauan Admin Utama.')
            ->assertDontSee('Simpan untuk Verifikasi');

        $this->actingAs($designatedAdmin)
            ->post(route('staff.discipline.violations.store', $student->student), [])
            ->assertForbidden();

        $pdf = $this->actingAs($designatedAdmin)
            ->get(route('staff.discipline.red-report', $student->student));

        $pdf->assertOk()->assertHeader('content-type', 'application/pdf');

        $report = OfficialReport::query()
            ->where('status', 'issued')
            ->where('summary->report_type', 'student_discipline')
            ->firstOrFail();

        $this->actingAs($designatedAdmin)
            ->get(route('admin.reports.download', $report))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_admin_can_access_discipline_details_only_as_bk_substitute_when_no_active_counselor_exists(): void
    {
        $student = $this->student('murid-admin-substitute-discipline');
        $admin = $this->user('admin', 'admin-substitute-discipline');
        $counselor = $this->counselor('bk-active-discipline');

        $this->actingAs($admin)
            ->get(route('staff.discipline.show', $student->student))
            ->assertForbidden();

        $counselor->staffProfile()->update(['employment_status' => 'inactive']);

        $this->actingAs($admin)
            ->get(route('staff.discipline.show', $student->student))
            ->assertOk();
    }

    public function test_admin_can_monitor_discipline_summary_and_open_student_records(): void
    {
        $student = $this->student('murid-pemantauan-admin');
        $admin = $this->user('admin', 'admin-pemantauan-disiplin');

        StudentViolation::create([
            'student_id' => $student->student->id,
            'recorded_by_user_id' => $admin->id,
            'incident_date' => now()->toDateString(),
            'category' => 'Ketertiban',
            'description' => 'Catatan internal untuk memastikan Admin dapat memantau rincian pembinaan.',
            'points' => 10,
            'status' => 'verified',
            'verified_by_user_id' => $admin->id,
            'verified_at' => now(),
        ]);

        $this->actingAs($admin)->get(route('staff.discipline.index'))
            ->assertOk()
            ->assertSee('Nama murid-pemantauan-admin')
            ->assertSee('10');

        $this->actingAs($admin)->get(route('staff.discipline.show', $student->student))
            ->assertOk()
            ->assertSee('Riwayat Pelanggaran')
            ->assertSee('Catatan internal untuk memastikan Admin dapat memantau rincian pembinaan.');
    }

    public function test_admin_can_monitor_suspension_reasons_and_student_task_responses(): void
    {
        $student = $this->student('murid-pemantauan-skorsing');
        $admin = $this->user('admin', 'admin-pemantauan-skorsing');

        $suspension = StudentSuspension::create([
            'student_id' => $student->student->id,
            'created_by_user_id' => $admin->id,
            'starts_on' => now()->toDateString(),
            'ends_on' => now()->addDays(2)->toDateString(),
            'internal_reason' => 'Alasan internal skorsing untuk pemantauan Admin yang berwenang.',
            'status' => 'active',
        ]);

        $suspension->tasks()->create([
            'created_by_user_id' => $admin->id,
            'title' => 'Tugas refleksi murid',
            'instructions' => 'Tuliskan refleksi tentang sikap saling menghormati di lingkungan sekolah.',
            'student_response' => 'Saya akan menghargai teman dan tidak melakukan tindakan perundungan.',
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);

        $this->actingAs($admin)->get(route('staff.discipline.show', $student->student))
            ->assertOk()
            ->assertSee('Alasan internal skorsing untuk pemantauan Admin yang berwenang.')
            ->assertSee('Saya akan menghargai teman dan tidak melakukan tindakan perundungan.');
    }

    public function test_admin_utama_cannot_review_suspension_task_even_when_no_counselor_is_active(): void
    {
        $student = $this->student('murid-admin-utama-review-tugas');
        $designatedAdmin = $this->user('admin', 'admin-utama-review-tugas');

        StoryIdentitySetting::query()->forceCreate([
            'id' => 1,
            'code_hash' => Hash::make('KodeRahasia-NAWARA-2026'),
            'authorized_admin_user_id' => $designatedAdmin->id,
            'changed_by_user_id' => $designatedAdmin->id,
        ]);

        $suspension = StudentSuspension::create([
            'student_id' => $student->student->id,
            'created_by_user_id' => $designatedAdmin->id,
            'starts_on' => now()->toDateString(),
            'ends_on' => now()->addDays(2)->toDateString(),
            'internal_reason' => 'Alasan internal untuk uji batas akses Admin Utama.',
            'status' => 'active',
        ]);
        $task = $suspension->tasks()->create([
            'created_by_user_id' => $designatedAdmin->id,
            'title' => 'Tugas yang menunggu pemeriksaan',
            'instructions' => 'Tugas untuk memastikan Admin Utama hanya dapat memantau.',
            'student_response' => 'Saya sudah menyelesaikan tugas dan mengirimkan jawaban.',
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);

        $this->actingAs($designatedAdmin)->patch(route('staff.discipline.tasks.review', [$suspension, $task]), [
            'review_feedback' => 'Jawaban diterima.',
        ])->assertForbidden();

        $this->assertDatabaseHas('suspension_tasks', [
            'id' => $task->id,
            'status' => 'submitted',
            'reviewed_by_user_id' => null,
            'review_feedback' => null,
        ]);
        $this->assertDatabaseMissing('audit_logs', [
            'event' => 'student.suspension_task_reviewed',
            'subject_id' => $task->id,
        ]);
    }

    public function test_student_violation_response_is_owner_only_single_submission_and_audited_without_response_text(): void
    {
        $owner = $this->student('murid-tanggapan-pelanggaran');
        $other = $this->student('murid-tanggapan-lain');
        $counselor = $this->counselor('bk-tanggapan-pelanggaran');

        $violation = StudentViolation::create([
            'student_id' => $owner->student->id,
            'recorded_by_user_id' => $counselor->id,
            'incident_date' => now()->toDateString(),
            'category' => 'Kedisiplinan',
            'description' => 'Deskripsi internal pelanggaran yang tidak ditampilkan pada portal murid.',
            'points' => 10,
            'status' => 'pending_verification',
            'verification_note' => 'Catatan pemeriksaan internal rahasia petugas.',
        ]);

        $this->actingAs($other)->post(route('student.discipline.respond', $violation), [
            'student_response' => 'Saya ingin menanggapi laporan yang bukan milik akun saya.',
        ])->assertNotFound();

        $this->actingAs($owner)->get(route('student.discipline.summary'))
            ->assertOk()
            ->assertSee('Kedisiplinan')
            ->assertDontSee('Deskripsi internal pelanggaran')
            ->assertDontSee('Catatan pemeriksaan internal rahasia');

        $responseText = 'Saya ingin menjelaskan kronologi kejadian dan menyampaikan tanggapan saya.';
        $this->actingAs($owner)->post(route('student.discipline.respond', $violation), [
            'student_response' => $responseText,
        ])->assertRedirect(route('student.discipline.summary'));

        $this->actingAs($owner)->post(route('student.discipline.respond', $violation), [
            'student_response' => 'Saya mencoba mengirim tanggapan kedua yang seharusnya ditolak.',
        ])->assertStatus(409);

        $this->assertDatabaseHas('student_violations', [
            'id' => $violation->id,
            'student_response' => $responseText,
            'status' => 'pending_verification',
        ]);
        $audit = AuditLog::query()
            ->where('event', 'student.violation_response_submitted')
            ->where('subject_id', $violation->id)
            ->firstOrFail();
        $this->assertSame(['has_student_response' => true, 'response_length' => mb_strlen($responseText)], $audit->new_values);
        $this->assertStringNotContainsString($responseText, json_encode($audit->new_values));
    }

    public function test_counselor_can_create_suspension_and_student_can_submit_online_task_without_seeing_internal_reason(): void
    {
        $student = $this->student('murid-skors');
        $counselor = $this->counselor('bk-skors');
        $studentModel = $student->student;

        $this->actingAs($counselor)->post(route('staff.discipline.suspensions.store', $studentModel), [
            'starts_on' => now()->toDateString(),
            'ends_on' => now()->addDays(3)->toDateString(),
            'internal_reason' => 'Alasan internal untuk keputusan skorsing yang tidak ditampilkan kepada murid.',
            'task_title' => 'Refleksi perilaku positif',
            'task_instructions' => 'Tuliskan refleksi dan tiga langkah nyata untuk membangun interaksi yang saling menghormati.',
            'task_due_date' => now()->addDays(2)->toDateString(),
        ])->assertRedirect(route('staff.discipline.show', $studentModel));

        $suspension = StudentSuspension::with('tasks')->firstOrFail();
        $task = $suspension->tasks->firstOrFail();

        $this->actingAs($student)->get(route('student.suspension-tasks.index'))
            ->assertOk()
            ->assertSee('Refleksi perilaku positif')
            ->assertDontSee('Alasan internal untuk keputusan skorsing');

        $this->actingAs($student)->post(route('student.suspension-tasks.submit', $task), [
            'student_response' => 'Saya akan menghormati teman, tidak mengejek, dan meminta bantuan guru saat terjadi konflik.',
        ])->assertRedirect(route('student.suspension-tasks.index'));

        $this->assertDatabaseHas('suspension_tasks', [
            'id' => $task->id,
            'status' => 'submitted',
        ]);

        $this->actingAs($student)->post(route('student.suspension-tasks.submit', $task), [
            'student_response' => 'Jawaban kedua ini tidak boleh menimpa jawaban pertama yang telah dikirim.',
        ])->assertStatus(409);

        $this->assertDatabaseHas('suspension_tasks', [
            'id' => $task->id,
            'student_response' => 'Saya akan menghormati teman, tidak mengejek, dan meminta bantuan guru saat terjadi konflik.',
            'status' => 'submitted',
        ]);

        $this->actingAs($student)->get(route('student.suspension-tasks.index'))->assertOk()->assertSee('Jawaban sudah dikirim dan menunggu pemeriksaan Guru BK.')->assertDontSee('Kirim Jawaban');

        $this->actingAs($counselor)->patch(route('staff.discipline.tasks.review', [$suspension, $task]), [
            'review_feedback' => 'Jawaban diterima. Pertahankan komitmen perilaku positif.',
        ])->assertRedirect(route('staff.discipline.show', $studentModel));

        $this->assertDatabaseHas('suspension_tasks', [
            'id' => $task->id,
            'status' => 'reviewed',
            'reviewed_by_user_id' => $counselor->id,
        ]);

        $this->actingAs($student)->get(route('student.suspension-tasks.index'))
            ->assertOk()
            ->assertSee('Jawaban yang sudah dikirim:')
            ->assertSee('Tugas sudah diperiksa.')
            ->assertSee('Jawaban diterima. Pertahankan komitmen perilaku positif.')
            ->assertDontSee('Kirim Jawaban');

        // A reviewed task cannot be reviewed a second time.
        $this->actingAs($counselor)->patch(route('staff.discipline.tasks.review', [$suspension, $task]), [
            'review_feedback' => 'Percobaan pemeriksaan ulang yang harus ditolak.',
        ])->assertNotFound();

        // A submitted task cannot be reviewed through a different suspension.
        $anotherTask = $suspension->tasks()->create([
            'created_by_user_id' => $counselor->id,
            'title' => 'Tugas kedua untuk uji relasi',
            'instructions' => 'Tugas untuk memastikan relasi skorsing selalu diperiksa.',
            'student_response' => 'Saya sudah menyelesaikan tugas kedua dengan baik.',
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);
        $otherSuspension = StudentSuspension::create([
            'student_id' => $studentModel->id,
            'created_by_user_id' => $counselor->id,
            'starts_on' => now()->toDateString(),
            'ends_on' => now()->addDays(2)->toDateString(),
            'internal_reason' => 'Skorsing kedua untuk pengujian kecocokan relasi tugas.',
            'status' => 'active',
        ]);

        $this->actingAs($counselor)->patch(route('staff.discipline.tasks.review', [$otherSuspension, $anotherTask]), [
            'review_feedback' => 'Percobaan pemeriksaan melalui skorsing yang salah.',
        ])->assertNotFound();

        $this->assertDatabaseHas('suspension_tasks', [
            'id' => $anotherTask->id,
            'status' => 'submitted',
            'reviewed_by_user_id' => null,
        ]);
    }


    public function test_suspension_task_submission_audit_keeps_student_answer_private(): void
    {
        $student = $this->student('murid-audit-tugas');
        $counselor = $this->counselor('bk-audit-tugas');
        $suspension = StudentSuspension::create([
            'student_id' => $student->student->id,
            'created_by_user_id' => $counselor->id,
            'starts_on' => now()->toDateString(),
            'ends_on' => now()->addDays(2)->toDateString(),
            'internal_reason' => 'Alasan internal yang tetap rahasia.',
            'status' => 'active',
        ]);
        $task = $suspension->tasks()->create([
            'created_by_user_id' => $counselor->id,
            'title' => 'Tugas refleksi',
            'instructions' => 'Tuliskan refleksi perilaku dan rencana perbaikan diri.',
            'status' => 'assigned',
        ]);
        $responseText = 'SENTINEL_JAWABAN_MURID_PRIVAT_NAWARA_4862';

        $this->actingAs($student)->post(route('student.suspension-tasks.submit', $task), [
            'student_response' => $responseText,
        ])->assertRedirect(route('student.suspension-tasks.index'));

        $audit = AuditLog::query()
            ->where('event', 'student.suspension_task_submitted')
            ->where('subject_id', $task->id)
            ->latest('id')
            ->firstOrFail();

        $auditValues = json_encode([
            'old_values' => $audit->old_values,
            'new_values' => $audit->new_values,
        ], JSON_THROW_ON_ERROR);

        $this->assertStringNotContainsString($responseText, $auditValues);
        $this->assertDatabaseHas('suspension_tasks', [
            'id' => $task->id,
            'student_response' => $responseText,
            'status' => 'submitted',
        ]);
        $this->assertSame('assigned', $audit->old_values['status'] ?? null);
        $this->assertSame('submitted', $audit->new_values['status'] ?? null);
    }

    public function test_student_cannot_submit_suspension_task_after_due_date_while_suspension_is_active(): void
    {
        $student = $this->student('murid-tugas-terlambat');
        $counselor = $this->counselor('bk-tugas-terlambat');

        $suspension = StudentSuspension::create([
            'student_id' => $student->student->id,
            'created_by_user_id' => $counselor->id,
            'starts_on' => now()->subDay()->toDateString(),
            'ends_on' => now()->addDays(2)->toDateString(),
            'internal_reason' => 'Alasan internal untuk menguji batas waktu pengumpulan tugas.',
            'status' => 'active',
        ]);
        $task = $suspension->tasks()->create([
            'created_by_user_id' => $counselor->id,
            'title' => 'Tugas dengan tenggat lewat',
            'instructions' => 'Tugas ini harus ditolak setelah batas pengumpulan berlalu.',
            'due_date' => now()->subDay()->toDateString(),
            'status' => 'assigned',
        ]);

        $this->actingAs($student)->post(route('student.suspension-tasks.submit', $task), [
            'student_response' => 'Saya mencoba mengirim tugas setelah tenggat waktu yang ditentukan.',
        ])->assertForbidden();

        $this->assertDatabaseHas('suspension_tasks', [
            'id' => $task->id,
            'status' => 'assigned',
            'student_response' => null,
            'submitted_at' => null,
        ]);
    }

    public function test_suspension_task_deadline_cannot_extend_beyond_suspension_end_date(): void
    {
        $student = $this->student('murid-batas-tugas-skors');
        $counselor = $this->counselor('bk-batas-tugas-skors');
        $studentModel = $student->student;

        $this->actingAs($counselor)->post(route('staff.discipline.suspensions.store', $studentModel), [
            'starts_on' => now()->toDateString(),
            'ends_on' => now()->addDays(3)->toDateString(),
            'internal_reason' => 'Alasan internal untuk memastikan tanggal tugas sesuai masa skorsing.',
            'task_title' => 'Refleksi masa skorsing',
            'task_instructions' => 'Tuliskan refleksi dan rencana perilaku baik selama masa skorsing.',
            'task_due_date' => now()->addDays(5)->toDateString(),
        ])->assertSessionHasErrors('task_due_date');

        $this->assertDatabaseCount('student_suspensions', 0);
        $this->assertDatabaseCount('suspension_tasks', 0);
    }

    public function test_student_cannot_view_or_submit_suspension_tasks_outside_the_suspension_period(): void
    {
        $student = $this->student('murid-di-luar-periode');
        $counselor = $this->counselor('bk-di-luar-periode');

        $suspension = StudentSuspension::create([
            'student_id' => $student->student->id,
            'created_by_user_id' => $counselor->id,
            'starts_on' => now()->addDay()->toDateString(),
            'ends_on' => now()->addDays(3)->toDateString(),
            'internal_reason' => 'Alasan internal untuk memastikan tugas hanya aktif selama masa skorsing.',
            'status' => 'active',
        ]);
        $task = $suspension->tasks()->create([
            'created_by_user_id' => $counselor->id,
            'title' => 'Tugas selama skorsing',
            'instructions' => 'Kerjakan refleksi perilaku positif selama masa skorsing berlangsung.',
            'status' => 'assigned',
        ]);

        $this->actingAs($student)->get(route('student.suspension-tasks.index'))
            ->assertOk()
            ->assertDontSee('Tugas selama skorsing');

        $this->actingAs($student)->post(route('student.suspension-tasks.submit', $task), [
            'student_response' => 'Saya akan menjaga perilaku dan menghormati semua teman di sekolah.',
        ])->assertNotFound();

        $this->assertDatabaseHas('suspension_tasks', [
            'id' => $task->id,
            'status' => 'assigned',
        ]);
    }

    public function test_unapproved_or_inactive_student_cannot_access_suspension_tasks(): void
    {
        $pendingStudent = $this->student('murid-status-menunggu');
        $pendingStudent->forceFill(['status' => 'pending'])->save();

        $inactiveStudent = $this->student('murid-status-alumni');
        $inactiveStudent->student->forceFill(['enrollment_status' => 'alumni'])->save();

        $this->actingAs($pendingStudent)
            ->get(route('student.suspension-tasks.index'))
            ->assertUnauthorized();

        $this->actingAs($inactiveStudent)
            ->get(route('student.suspension-tasks.index'))
            ->assertForbidden();

        $counselor = $this->counselor('bk-status-tugas');
        foreach ([$pendingStudent, $inactiveStudent] as $index => $account) {
            $suspension = StudentSuspension::create([
                'student_id' => $account->student->id,
                'created_by_user_id' => $counselor->id,
                'starts_on' => now()->toDateString(),
                'ends_on' => now()->addDay()->toDateString(),
                'internal_reason' => 'Alasan internal untuk menguji status akun saat pengiriman tugas.',
                'status' => 'active',
            ]);
            $task = $suspension->tasks()->create([
                'created_by_user_id' => $counselor->id,
                'title' => 'Tugas akun tidak aktif '.$index,
                'instructions' => 'Tugas uji akses akun tidak aktif.',
                'status' => 'assigned',
            ]);

            $this->actingAs($account)->post(route('student.suspension-tasks.submit', $task), [
                'student_response' => 'Percobaan mengirim jawaban dari akun yang tidak memenuhi syarat.',
            ])->assertStatus($index === 0 ? 401 : 403);

            $this->assertDatabaseHas('suspension_tasks', [
                'id' => $task->id,
                'status' => 'assigned',
                'student_response' => null,
            ]);
        }
    }

    public function test_student_cannot_view_or_submit_tasks_after_suspension_is_cancelled(): void
    {
        $student = $this->student('murid-skorsing-dibatalkan');
        $counselor = $this->counselor('bk-skorsing-dibatalkan');

        $suspension = StudentSuspension::create([
            'student_id' => $student->student->id,
            'created_by_user_id' => $counselor->id,
            'starts_on' => now()->toDateString(),
            'ends_on' => now()->addDays(2)->toDateString(),
            'internal_reason' => 'Alasan internal untuk menguji pembatalan masa skorsing.',
            'status' => 'active',
        ]);
        $task = $suspension->tasks()->create([
            'created_by_user_id' => $counselor->id,
            'title' => 'Tugas skorsing yang dibatalkan',
            'instructions' => 'Tugas ini tidak lagi dapat diakses setelah skorsing dibatalkan.',
            'status' => 'assigned',
        ]);

        $this->actingAs($counselor)->patch(
            route('staff.discipline.suspensions.cancel', [$student->student, $suspension]),
            ['cancellation_reason' => 'Skorsing dibatalkan setelah evaluasi dan keputusan petugas sekolah.']
        )->assertRedirect(route('staff.discipline.show', $student->student));

        $this->actingAs($student)->get(route('student.suspension-tasks.index'))
            ->assertOk()
            ->assertDontSee('Tugas skorsing yang dibatalkan');

        $this->actingAs($student)->post(route('student.suspension-tasks.submit', $task), [
            'student_response' => 'Saya mencoba mengirim tugas setelah masa skorsing dibatalkan.',
        ])->assertNotFound();

        $this->assertDatabaseHas('suspension_tasks', [
            'id' => $task->id,
            'status' => 'assigned',
        ]);
    }

    public function test_student_cannot_access_staff_violation_records_or_other_students_suspension_tasks(): void
    {
        $first = $this->student('murid-pembatasan-a');
        $second = $this->student('murid-pembatasan-b');
        $counselor = $this->counselor('bk-pembatasan');

        $this->actingAs($first)->get(route('staff.discipline.index'))->assertForbidden();

        $suspension = StudentSuspension::create([
            'student_id' => $second->student->id,
            'created_by_user_id' => $counselor->id,
            'starts_on' => now()->toDateString(),
            'ends_on' => now()->addDay()->toDateString(),
            'internal_reason' => 'Alasan internal skorsing untuk pengujian pembatasan akses.',
            'status' => 'active',
        ]);

        $task = $suspension->tasks()->create([
            'created_by_user_id' => $counselor->id,
            'title' => 'Tugas khusus murid lain',
            'instructions' => 'Kerjakan refleksi singkat untuk memastikan akses hanya milik murid terkait.',
            'status' => 'assigned',
        ]);

        $ownSuspension = StudentSuspension::create([
            'student_id' => $first->student->id,
            'created_by_user_id' => $counselor->id,
            'starts_on' => now()->toDateString(),
            'ends_on' => now()->addDay()->toDateString(),
            'internal_reason' => 'Alasan internal milik murid pertama.',
            'status' => 'active',
        ]);
        $ownSuspension->tasks()->create([
            'created_by_user_id' => $counselor->id,
            'title' => 'Tugas milik murid sendiri',
            'instructions' => 'Kerjakan refleksi perilaku positif.',
            'status' => 'assigned',
        ]);

        $this->actingAs($first)->get(route('student.suspension-tasks.index'))
            ->assertOk()
            ->assertSee('Tugas milik murid sendiri')
            ->assertDontSee('Tugas khusus murid lain')
            ->assertDontSee('Alasan internal skorsing untuk pengujian pembatasan akses.');

        $this->actingAs($first)->post(route('student.suspension-tasks.submit', $task), [
            'student_response' => 'Jawaban yang tidak boleh dapat dikirim oleh murid yang berbeda.',
        ])->assertNotFound();
    }

    public function test_parent_summons_notes_are_audited_and_included_in_red_category_pdf(): void
    {
        $student = $this->student('murid-merah-pdf');
        $counselor = $this->counselor('bk-merah-pdf');
        $studentModel = $student->student;

        StudentViolation::create([
            'student_id' => $studentModel->id,
            'recorded_by_user_id' => $counselor->id,
            'incident_date' => now()->toDateString(),
            'category' => 'Perundungan',
            'description' => 'SENTINEL_RINCIAN_PELANGGARAN_RAHASIA_NAWARA_7319',
            'points' => 50,
            'status' => 'verified',
            'verified_by_user_id' => $counselor->id,
            'verified_at' => now(),
        ]);

        $this->actingAs($counselor)
            ->post(route('staff.discipline.parent-summons.store', $studentModel), [
                'summons_date' => now()->toDateString(),
                'purpose' => 'SENTINEL_TUJUAN_PEMANGGILAN_RAHASIA_NAWARA_8426',
                'meeting_outcome' => 'SENTINEL_HASIL_PERTEMUAN_RAHASIA_NAWARA_9537',
                'follow_up' => 'SENTINEL_TINDAK_LANJUT_RAHASIA_NAWARA_1648',
            ])
            ->assertRedirect(route('staff.discipline.show', $studentModel));

        $this->assertDatabaseHas('student_parent_summons', [
            'student_id' => $studentModel->id,
            'recorded_by_user_id' => $counselor->id,
            'purpose' => 'SENTINEL_TUJUAN_PEMANGGILAN_RAHASIA_NAWARA_8426',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $counselor->id,
            'event' => 'student.parent_summons_recorded',
            'subject_id' => StudentParentSummons::query()->firstOrFail()->id,
        ]);

        $pdf = $this->actingAs($counselor)
            ->get(route('staff.discipline.red-report', $studentModel));

        $pdf->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('pragma', 'no-cache')
            ->assertHeader('x-content-type-options', 'nosniff');
        $this->assertStringContainsString('private', $pdf->headers->get('cache-control'));
        foreach ([
            'LAPORAN PEMBINAAN MURID - KATEGORI MERAH',
            'Nama murid-merah-pdf',
            'NIS-MURIDMERAHPDF',
            'Total poin pelanggaran terverifikasi: 50',
            'SENTINEL_RINCIAN_PELANGGARAN_RAHASIA_NAWARA_7319',
            'SENTINEL_TUJUAN_PEMANGGILAN_RAHASIA_NAWARA_8426',
            'SENTINEL_HASIL_PERTEMUAN_RAHASIA_NAWARA_9537',
            'SENTINEL_TINDAK_LANJUT_RAHASIA_NAWARA_1648',
            'SCAN UNTUK VERIFIKASI',
            'Hash SHA-256 data laporan: ' . OfficialReport::query()->where('summary->report_type', 'student_discipline')->value('report_hash'),
            '/Subtype /Image',
            '/LogoNawara',
            '/LogoSchool',
        ] as $expected) {
            $this->assertStringContainsString($expected, $pdf->getContent());
        }

        $report = OfficialReport::query()
            ->where('status', 'issued')
            ->where('summary->report_type', 'student_discipline')
            ->firstOrFail();

        $verification = $this->get(route('reports.verify.public', $report->report_hash));

        $verification->assertOk()
            ->assertSee($report->report_number)
            ->assertDontSee('murid-merah-pdf');

        foreach ([
            'SENTINEL_RINCIAN_PELANGGARAN_RAHASIA_NAWARA_7319',
            'SENTINEL_TUJUAN_PEMANGGILAN_RAHASIA_NAWARA_8426',
            'SENTINEL_HASIL_PERTEMUAN_RAHASIA_NAWARA_9537',
            'SENTINEL_TINDAK_LANJUT_RAHASIA_NAWARA_1648',
        ] as $confidentialDetail) {
            $verification->assertDontSee($confidentialDetail);
        }
    }

    public function test_parent_summons_write_is_denied_to_admin_utama_and_regular_admin_while_counselor_is_active(): void
    {
        $student = $this->student('murid-summons-role-guard');
        $studentModel = $student->student;
        $counselor = $this->counselor('bk-summons-role-guard');
        $designatedAdmin = $this->user('admin', 'admin-utama-summons-guard');
        $regularAdmin = $this->user('admin', 'admin-summons-guard');

        StoryIdentitySetting::query()->forceCreate([
            'id' => 1,
            'code_hash' => Hash::make('KodeRahasia-NAWARA-2026'),
            'authorized_admin_user_id' => $designatedAdmin->id,
            'changed_by_user_id' => $designatedAdmin->id,
        ]);

        $payload = [
            'summons_date' => now()->toDateString(),
            'purpose' => 'Pemanggilan orang tua untuk pembinaan murid.',
        ];

        $this->actingAs($designatedAdmin)
            ->post(route('staff.discipline.parent-summons.store', $studentModel), $payload)
            ->assertForbidden();

        $this->actingAs($regularAdmin)
            ->post(route('staff.discipline.parent-summons.store', $studentModel), $payload)
            ->assertForbidden();

        $this->assertDatabaseCount('student_parent_summons', 0);
        $this->assertDatabaseMissing('audit_logs', [
            'event' => 'student.parent_summons_recorded',
        ]);
    }

    public function test_admin_cannot_redownload_student_discipline_pdf_while_a_counselor_is_active(): void
    {
        $student = $this->student('murid-pdf-restricted');
        $counselor = $this->counselor('bk-pdf-restricted');
        $admin = $this->user('admin', 'admin-pdf-restricted');

        StudentViolation::create([
            'student_id' => $student->student->id,
            'recorded_by_user_id' => $counselor->id,
            'incident_date' => now()->toDateString(),
            'category' => 'Perundungan',
            'description' => 'Catatan pelanggaran terverifikasi untuk uji akses unduhan ulang.',
            'points' => 50,
            'status' => 'verified',
            'verified_by_user_id' => $counselor->id,
            'verified_at' => now(),
        ]);

        $this->actingAs($counselor)
            ->get(route('staff.discipline.red-report', $student->student))
            ->assertOk();

        $report = OfficialReport::query()
            ->where('status', 'issued')
            ->where('summary->report_type', 'student_discipline')
            ->firstOrFail();

        $this->actingAs($admin)
            ->get(route('admin.reports.download', $report))
            ->assertForbidden();

        $this->actingAs($counselor)
            ->get(route('admin.reports.download', $report))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_red_category_pdf_is_only_available_at_fifty_active_points_and_shows_empty_parent_summons_section(): void
    {
        $student = $this->student('murid-belum-merah-pdf');
        $counselor = $this->counselor('bk-belum-merah-pdf');
        $studentModel = $student->student;

        StudentViolation::create([
            'student_id' => $studentModel->id,
            'recorded_by_user_id' => $counselor->id,
            'incident_date' => now()->toDateString(),
            'category' => 'Kedisiplinan',
            'description' => 'Catatan pelanggaran aktif dengan poin di bawah kategori merah.',
            'points' => 49,
            'status' => 'verified',
            'verified_by_user_id' => $counselor->id,
            'verified_at' => now(),
        ]);

        $this->actingAs($counselor)
            ->get(route('staff.discipline.red-report', $studentModel))
            ->assertNotFound();

        $violation = StudentViolation::query()->where('student_id', $studentModel->id)->firstOrFail();
        $violation->update(['points' => 50]);

        $pdf = $this->actingAs($counselor)
            ->get(route('staff.discipline.red-report', $studentModel));

        $pdf->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString('Belum ada catatan pemanggilan orang tua/wali.', $pdf->getContent());

        if (env('NAWARA_PDF_ARTIFACTS')) {
            $directory = storage_path('app/ci-pdf-samples');
            if (! is_dir($directory)) {
                mkdir($directory, 0775, true);
            }

            file_put_contents($directory.'/02-pembinaan-kategori-merah.pdf', $pdf->getContent());
        }
    }

}
