<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\FormalComplaint;
use App\Models\FormalComplaintTeamAssignment;
use App\Models\FormalComplaintMessage;
use App\Models\StoryIdentitySetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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

    public function test_designated_admin_can_monitor_all_complaint_messages_read_only_while_regular_admin_cannot_read_private_history(): void
    {
        $student = $this->student('murid-admin-utama-monitor');
        $counselor = $this->staff('guru_bk', 'bk-admin-utama-monitor');
        $designatedAdmin = $this->user('admin', 'admin-utama-monitor');
        $regularAdmin = $this->user('admin', 'admin-biasa-monitor');

        StoryIdentitySetting::query()->forceCreate([
            'id' => 1,
            'code_hash' => Hash::make('KodeRahasia-NAWARA-2026'),
            'authorized_admin_user_id' => $designatedAdmin->id,
            'changed_by_user_id' => $designatedAdmin->id,
        ]);

        $complaint = FormalComplaint::create([
            'student_id' => $student->student->id,
            'assigned_to_user_id' => $counselor->id,
            'reference_number' => 'NWR-ADMIN-UTAMA-READONLY',
            'category' => 'perundungan_verbal',
            'title' => 'Kasus untuk pemantauan Admin Utama',
            'description' => 'Uraian pengaduan untuk menguji akses pemantauan dan kerahasiaan riwayat.',
            'status' => 'in_review',
            'assigned_at' => now(),
        ]);

        FormalComplaintMessage::create([
            'formal_complaint_id' => $complaint->id,
            'sender_user_id' => $counselor->id,
            'message' => 'Riwayat percakapan privat yang hanya dapat dibaca Admin Utama dan petugas terkait.',
        ]);

        $this->actingAs($designatedAdmin)
            ->get(route('admin.complaints.show', $complaint))
            ->assertOk()
            ->assertSee('Riwayat percakapan privat yang hanya dapat dibaca Admin Utama');

        $this->actingAs($regularAdmin)
            ->get(route('admin.complaints.show', $complaint))
            ->assertOk()
            ->assertDontSee('Riwayat percakapan privat yang hanya dapat dibaca Admin Utama');

        $ownedByDesignated = FormalComplaint::create([
            'student_id' => $student->student->id,
            'assigned_to_user_id' => $designatedAdmin->id,
            'reference_number' => 'NWR-ADMIN-UTAMA-READONLY-2',
            'category' => 'lainnya',
            'title' => 'Kasus simulasi penugasan lama',
            'description' => 'Simulasi penugasan lama untuk memastikan Admin Utama tetap baca-saja.',
            'status' => 'in_review',
            'assigned_at' => now(),
        ]);

        $this->actingAs($designatedAdmin)
            ->post(route('admin.complaints.reply', $ownedByDesignated), [
                'message' => 'Admin Utama tidak boleh membalas atas nama petugas.',
            ])
            ->assertForbidden();

        $this->actingAs($designatedAdmin)
            ->patch(route('admin.complaints.update', $ownedByDesignated), [
                'status' => 'resolved',
                'public_summary' => 'Admin Utama tidak boleh menetapkan penyelesaian kasus.',
            ])
            ->assertForbidden();

        $this->actingAs($designatedAdmin)
            ->post(route('admin.complaints.escalate', $ownedByDesignated), [
                'escalation_note' => 'Admin Utama tidak boleh mengambil keputusan eskalasi kasus ini.',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('formal_complaints', [
            'id' => $ownedByDesignated->id,
            'status' => 'in_review',
        ]);
        $this->assertDatabaseMissing('audit_logs', [
            'subject_type' => FormalComplaint::class,
            'subject_id' => $ownedByDesignated->id,
            'event' => 'complaint.updated',
        ]);
        $this->assertDatabaseMissing('audit_logs', [
            'subject_type' => FormalComplaint::class,
            'subject_id' => $ownedByDesignated->id,
            'event' => 'complaint.escalated',
        ]);
    }

    public function test_automatic_substitute_assignment_excludes_designated_admin_utama(): void
    {
        $student = $this->student('murid-auto-admin-utama-excluded');
        $designatedAdmin = $this->user('admin', 'admin-utama-excluded');
        $ordinaryAdmin = $this->user('admin', 'admin-biasa-substitute');

        StoryIdentitySetting::query()->forceCreate([
            'id' => 1,
            'code_hash' => Hash::make('KodeRahasia-NAWARA-2026'),
            'authorized_admin_user_id' => $designatedAdmin->id,
            'changed_by_user_id' => $designatedAdmin->id,
        ]);

        $this->actingAs($student)->post(route('student.complaints.store'), [
            'category' => 'perundungan_verbal',
            'title' => 'Pengaduan saat Guru BK tidak tersedia',
            'description' => 'Pengaduan untuk menguji penunjukan Admin pengganti tanpa melibatkan Admin Utama.',
        ])->assertRedirect(route('student.complaints.index'));

        $complaint = FormalComplaint::query()->firstOrFail();
        $this->assertSame($ordinaryAdmin->id, $complaint->assigned_to_user_id);
        $this->assertNotSame($designatedAdmin->id, $complaint->assigned_to_user_id);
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
        $this->assertNull($complaint->retention_expires_at);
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

    public function test_complaint_allocator_counts_only_open_cases_and_uses_stable_tie_breaking(): void
    {
        $student = $this->student('murid-alokasi-beban');
        $first = $this->staff('guru_bk', 'bk-alokasi-a');
        $second = $this->staff('guru_bk', 'bk-alokasi-b');

        foreach ([
            [$first, 'submitted', 2],
            [$second, 'in_review', 1],
            [$second, 'resolved', 5],
            [$first, 'escalated', 4],
        ] as [$counselor, $status, $count]) {
            for ($i = 0; $i < $count; $i++) {
                FormalComplaint::create([
                    'student_id' => $student->student->id,
                    'assigned_to_user_id' => $counselor->id,
                    'reference_number' => 'NWR-ALLOC-'.$counselor->id.'-'.$status.'-'.$i,
                    'category' => 'lainnya',
                    'title' => 'Kasus pengujian alokasi',
                    'description' => 'Data pengujian pembagian beban kasus Guru BK.',
                    'status' => $status,
                    'assigned_at' => now(),
                ]);
            }
        }

        $newStudent = $this->student('murid-alokasi-baru');
        $this->actingAs($newStudent)->post(route('student.complaints.store'), [
            'category' => 'perundungan_verbal',
            'title' => 'Pengaduan baru untuk alokasi',
            'description' => 'Sistem harus menghitung kasus aktif dan mengabaikan kasus selesai atau eskalasi.',
        ])->assertRedirect(route('student.complaints.index'));

        $this->assertSame($second->id, FormalComplaint::query()->latest('id')->firstOrFail()->assigned_to_user_id);
    }

    public function test_new_formal_complaint_is_not_assigned_to_an_inactive_counselor_account(): void
    {
        $student = $this->student('murid-bk-akun-nonaktif');
        $inactiveCounselor = $this->staff('guru_bk', 'bk-akun-nonaktif-allocator');
        $activeCounselor = $this->staff('guru_bk', 'bk-akun-aktif-allocator');
        $inactiveCounselor->forceFill(['status' => 'inactive'])->save();

        $this->actingAs($student)->post(route('student.complaints.store'), [
            'category' => 'perundungan_verbal',
            'title' => 'Pengaduan saat satu petugas nonaktif',
            'description' => 'Pengaduan harus diberikan kepada Guru BK dengan akun yang masih aktif.',
        ])->assertRedirect(route('student.complaints.index'));

        $complaint = FormalComplaint::query()->firstOrFail();
        $this->assertSame($activeCounselor->id, $complaint->assigned_to_user_id);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'complaint.submitted',
            'subject_id' => $complaint->id,
            'new_values->assigned_to_user_id' => $activeCounselor->id,
        ]);
    }

    public function test_formal_complaint_uses_approved_admin_only_when_no_active_counselor_exists(): void
    {
        $student = $this->student('murid-tanpa-bk-aktif');
        $inactiveCounselor = $this->staff('guru_bk', 'bk-semua-nonaktif');
        $inactiveCounselor->staffProfile->forceFill(['employment_status' => 'inactive'])->save();
        $inactiveCounselor->forceFill(['status' => 'inactive'])->save();
        $admin = $this->user('admin', 'admin-fallback-pengaduan');

        $this->actingAs($student)->post(route('student.complaints.store'), [
            'category' => 'perundungan_verbal',
            'title' => 'Pengaduan tanpa Guru BK aktif',
            'description' => 'Pengaduan harus tetap diterima dan ditangani melalui petugas pengganti yang sah.',
        ])->assertRedirect(route('student.complaints.index'));

        $complaint = FormalComplaint::query()->firstOrFail();
        $this->assertSame($admin->id, $complaint->assigned_to_user_id);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'complaint.submitted',
            'subject_id' => $complaint->id,
            'new_values->assigned_to_user_id' => $admin->id,
        ]);
    }

    public function test_formal_complaint_fails_safely_and_removes_evidence_when_no_handler_is_available(): void
    {
        Storage::fake('local');

        $student = $this->student('murid-tidak-ada-petugas');
        $inactiveCounselor = $this->staff('guru_bk', 'bk-tidak-ada-petugas');
        $inactiveCounselor->staffProfile->forceFill(['employment_status' => 'inactive'])->save();
        $inactiveCounselor->forceFill(['status' => 'inactive'])->save();

        $this->actingAs($student)->post(route('student.complaints.store'), [
            'category' => 'perundungan_verbal',
            'title' => 'Pengaduan tanpa petugas tersedia',
            'description' => 'Sistem harus menolak pengiriman jika tidak ada petugas sah yang tersedia.',
            'attachment' => UploadedFile::fake()->image('bukti.png'),
        ])->assertStatus(503);

        $this->assertDatabaseCount('formal_complaints', 0);
        Storage::disk('local')->assertDirectoryEmpty('formal-complaints/'.$student->student->id);
        $this->assertDatabaseMissing('audit_logs', [
            'event' => 'complaint.submitted',
            'actor_user_id' => $student->id,
        ]);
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

        $this->actingAs($other)->get(route('admin.complaints.show', $complaint))->assertForbidden();

        $this->actingAs($assigned)->post(route('guru-bk.complaints.escalate', $complaint), [
            'escalation_note' => 'Kasus ini memerlukan kewenangan dan dukungan lintas pihak.',
        ])->assertRedirect(route('guru-bk.complaints.index'));

        $this->assertSame('escalated', $complaint->fresh()->status);
        $this->assertNotNull($complaint->fresh()->escalated_at);

        $reassignedComplaint = FormalComplaint::create([
            'student_id' => $student->student->id,
            'assigned_to_user_id' => $assigned->id,
            'reference_number' => 'NWR-TEST-001B',
            'category' => 'lainnya',
            'title' => 'Penugasan yang dipindahkan',
            'description' => 'Petugas lama tidak boleh mengubah kasus setelah penugasan dipindahkan.',
            'status' => 'submitted',
            'assigned_at' => now(),
        ]);
        $reassignedComplaint->update(['assigned_to_user_id' => $other->id]);

        $this->actingAs($assigned)->patch(route('guru-bk.complaints.update', $reassignedComplaint), [
            'status' => 'in_review',
            'public_summary' => 'Petugas lama mencoba mengubah kasus.',
        ])->assertForbidden();

        $this->actingAs($assigned)->post(route('guru-bk.complaints.escalate', $reassignedComplaint), [
            'escalation_note' => 'Petugas lama mencoba mengeskalasi setelah penugasan dipindahkan.',
        ])->assertForbidden();

        $inactiveComplaint = FormalComplaint::create([
            'student_id' => $student->student->id,
            'assigned_to_user_id' => $assigned->id,
            'reference_number' => 'NWR-TEST-001C',
            'category' => 'lainnya',
            'title' => 'Petugas BK nonaktif',
            'description' => 'Petugas nonaktif tidak boleh mengubah pengaduan.',
            'status' => 'submitted',
            'assigned_at' => now(),
        ]);
        $assigned->staffProfile->update(['employment_status' => 'inactive']);

        $this->actingAs($assigned)->patch(route('guru-bk.complaints.update', $inactiveComplaint), [
            'status' => 'in_review',
            'public_summary' => 'Petugas nonaktif mencoba mengubah kasus.',
        ])->assertForbidden();

        $this->actingAs($assigned)->post(route('guru-bk.complaints.escalate', $inactiveComplaint), [
            'escalation_note' => 'Petugas nonaktif mencoba mengeskalasi kasus ini.',
        ])->assertForbidden();
    }

    public function test_only_principal_can_reassign_escalated_complaint_to_an_eligible_handler(): void
    {
        $student = $this->student('murid-reassign-principal');
        $first = $this->staff('guru_bk', 'bk-reassign-first');
        $second = $this->staff('guru_bk', 'bk-reassign-second');
        $admin = $this->user('admin', 'admin-reassign-denied');
        $principal = $this->user('principal', 'principal-reassign-handler');

        $complaint = FormalComplaint::create([
            'student_id' => $student->student->id,
            'assigned_to_user_id' => $first->id,
            'reference_number' => 'NWR-REASSIGN-001',
            'category' => 'perundungan_verbal',
            'title' => 'Kasus eskalasi untuk uji penugasan',
            'description' => 'Uraian kasus eskalasi untuk pengujian penetapan ulang penanggung jawab.',
            'status' => 'escalated',
            'assigned_at' => now()->subDay(),
            'escalated_at' => now(),
            'escalation_note' => 'Kasus memerlukan koordinasi dan penetapan penanggung jawab oleh Kepala Sekolah.',
        ]);

        $payload = [
            'assigned_to_user_id' => $second->id,
            'assignment_reason' => 'Perubahan dilakukan untuk memastikan kesinambungan pendampingan kasus eskalasi.',
        ];

        $this->actingAs($admin)
            ->patch(route('principal.complaints.counselor.assign', $complaint), $payload)
            ->assertForbidden();

        $this->actingAs($principal)
            ->patch(route('principal.complaints.counselor.assign', $complaint), $payload)
            ->assertRedirect(route('principal.complaints.index'));

        $this->assertDatabaseHas('formal_complaints', [
            'id' => $complaint->id,
            'assigned_to_user_id' => $second->id,
            'assigned_by_user_id' => $principal->id,
            'assignment_reason' => $payload['assignment_reason'],
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $principal->id,
            'event' => 'complaint.counselor_assignment_changed',
            'subject_id' => $complaint->id,
        ]);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $second->id,
        ]);
    }

    public function test_principal_can_assign_admin_as_substitute_only_when_no_active_counselor_exists(): void
    {
        $student = $this->student('murid-admin-substitute');
        $admin = $this->user('admin', 'admin-substitute-principal');
        $designatedAdmin = $this->user('admin', 'admin-utama-substitute');
        $principal = $this->user('principal', 'principal-admin-substitute');

        StoryIdentitySetting::query()->forceCreate([
            'id' => 1,
            'code_hash' => Hash::make('KodeRahasia-NAWARA-2026'),
            'authorized_admin_user_id' => $designatedAdmin->id,
            'changed_by_user_id' => $designatedAdmin->id,
        ]);

        $complaint = FormalComplaint::create([
            'student_id' => $student->student->id,
            'assigned_to_user_id' => $admin->id,
            'reference_number' => 'NWR-SUBSTITUTE-001',
            'category' => 'perundungan_verbal',
            'title' => 'Kasus petugas pengganti',
            'description' => 'Uraian kasus untuk menguji penugasan Admin sebagai petugas pengganti.',
            'status' => 'escalated',
            'assigned_at' => now(),
            'escalated_at' => now(),
            'escalation_note' => 'Tidak tersedia Guru BK aktif sehingga diperlukan petugas pengganti.',
        ]);

        $this->actingAs($principal)
            ->patch(route('principal.complaints.counselor.assign', $complaint), [
                'assigned_to_user_id' => $designatedAdmin->id,
                'assignment_reason' => 'Pengujian bahwa Admin Utama tidak boleh ditetapkan sebagai petugas pengganti.',
            ])
            ->assertUnprocessable();

        $this->actingAs($principal)
            ->patch(route('principal.complaints.counselor.assign', $complaint), [
                'assigned_to_user_id' => $admin->id,
                'assignment_reason' => 'Admin ditetapkan sebagai pengganti karena tidak ada Guru BK aktif.',
            ])
            ->assertRedirect(route('principal.complaints.index'));

        $activeCounselor = $this->staff('guru_bk', 'bk-substitute-blocked');
        $this->actingAs($principal)
            ->patch(route('principal.complaints.counselor.assign', $complaint), [
                'assigned_to_user_id' => $admin->id,
                'assignment_reason' => 'Pengujian penolakan Admin ketika Guru BK aktif sudah tersedia.',
            ])
            ->assertUnprocessable();

        $this->assertSame($admin->id, $complaint->fresh()->assigned_to_user_id);
        $this->assertNotNull($activeCounselor->fresh()->staffProfile);
    }

    public function test_only_principal_can_assign_anti_bullying_team_after_escalation(): void
    {
        $student = $this->student();
        $counselor = $this->staff('guru_bk', 'bk-formal-escalate');
        $teamMember = $this->staff('anti_bullying', 'tim-formal-one');
        $replacementMember = $this->staff('anti_bullying', 'tim-formal-replacement');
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

        // Admin has broad monitoring and download access, but cannot appoint or replace the Anti-Bullying team.
        $admin = $this->user('admin', 'admin-cannot-assign-team');
        $this->actingAs($admin)->post(route('principal.complaints.team.assign', $complaint), $payload)->assertForbidden();

        // Students and Anti-Bullying members cannot appoint or replace their own team.
        $this->actingAs($student)->post(route('principal.complaints.team.assign', $complaint), $payload)->assertForbidden();
        $this->actingAs($teamMember)->post(route('principal.complaints.team.assign', $complaint), $payload)->assertForbidden();

        $principal = $this->user('principal', 'kepsek-formal');
        $this->actingAs($principal)->post(route('principal.complaints.team.assign', $complaint), $payload)->assertRedirect();

        $this->assertDatabaseHas('formal_complaint_team_assignments', [
            'formal_complaint_id' => $complaint->id,
            'staff_profile_id' => $teamMember->staffProfile->id,
            'assigned_by_user_id' => $principal->id,
            'ended_at' => null,
        ]);

        $firstAssignment = $complaint->teamAssignments()
            ->where('staff_profile_id', $teamMember->staffProfile->id)
            ->firstOrFail();

        $this->actingAs($principal)->post(route('principal.complaints.team.assign', $complaint), [
            'staff_profile_ids' => [$replacementMember->staffProfile->id],
        ])->assertRedirect();

        $this->assertNotNull($firstAssignment->fresh()->ended_at);
        $this->assertDatabaseHas('formal_complaint_team_assignments', [
            'formal_complaint_id' => $complaint->id,
            'staff_profile_id' => $teamMember->staffProfile->id,
            'assigned_by_user_id' => $principal->id,
        ]);
        $this->assertDatabaseHas('formal_complaint_team_assignments', [
            'formal_complaint_id' => $complaint->id,
            'staff_profile_id' => $replacementMember->staffProfile->id,
            'assigned_by_user_id' => $principal->id,
            'ended_at' => null,
        ]);
    }

    public function test_principal_cannot_assign_inactive_anti_bullying_member_or_end_existing_assignment(): void
    {
        $student = $this->student('murid-tim-nonaktif');
        $counselor = $this->staff('guru_bk', 'bk-tim-nonaktif');
        $activeMember = $this->staff('anti_bullying', 'tim-aktif-existing');
        $inactiveMember = $this->staff('anti_bullying', 'tim-nonaktif-target');
        $inactiveMember->staffProfile->forceFill(['employment_status' => 'inactive'])->save();

        $complaint = FormalComplaint::create([
            'student_id' => $student->student->id,
            'assigned_to_user_id' => $counselor->id,
            'reference_number' => 'NWR-TEST-TEAM-INACTIVE',
            'category' => 'lainnya',
            'title' => 'Kasus tim nonaktif',
            'description' => 'Penetapan anggota tim harus memeriksa status aktif petugas.',
            'status' => 'escalated',
            'escalated_at' => now(),
            'escalation_note' => 'Kasus memerlukan pendampingan lanjutan.',
        ]);

        $existingAssignment = $complaint->teamAssignments()->create([
            'staff_profile_id' => $activeMember->staffProfile->id,
            'assigned_by_user_id' => $this->user('principal', 'kepsek-tim-nonaktif-seed')->id,
            'assigned_at' => now(),
        ]);
        $principal = $this->user('principal', 'kepsek-tim-nonaktif-test');

        $this->actingAs($principal)->post(route('principal.complaints.team.assign', $complaint), [
            'staff_profile_ids' => [$inactiveMember->staffProfile->id],
        ])->assertStatus(422);

        $this->assertNull($existingAssignment->fresh()->ended_at);
        $this->assertDatabaseMissing('formal_complaint_team_assignments', [
            'formal_complaint_id' => $complaint->id,
            'staff_profile_id' => $inactiveMember->staffProfile->id,
        ]);
        $this->assertDatabaseMissing('audit_logs', [
            'event' => 'complaint.anti_bullying_team_changed',
            'subject_id' => $complaint->id,
        ]);
    }

    public function test_deactivated_anti_bullying_account_cannot_update_active_case_assignment(): void
    {
        $student = $this->student('murid-akun-tim-dinonaktifkan');
        $counselor = $this->staff('guru_bk', 'bk-akun-tim-dinonaktifkan');
        $member = $this->staff('anti_bullying', 'tim-akun-dinonaktifkan');
        $complaint = FormalComplaint::create([
            'student_id' => $student->student->id,
            'assigned_to_user_id' => $counselor->id,
            'reference_number' => 'NWR-TEST-TEAM-ACCOUNT-INACTIVE',
            'category' => 'lainnya',
            'title' => 'Penugasan akun nonaktif',
            'description' => 'Akun yang dinonaktifkan tidak boleh memperbarui perkembangan kasus.',
            'status' => 'escalated',
            'escalated_at' => now(),
            'escalation_note' => 'Kasus membutuhkan tindak lanjut.',
        ]);
        $assignment = $complaint->teamAssignments()->create([
            'staff_profile_id' => $member->staffProfile->id,
            'assigned_by_user_id' => $this->user('principal', 'kepsek-akun-tim-nonaktif')->id,
            'assigned_at' => now(),
        ]);
        $member->forceFill(['status' => 'inactive'])->save();

        $this->actingAs($member)->patch(route('anti-bullying.complaints.update', $assignment), [
            'status' => 'in_progress',
            'progress_note' => 'Akun yang sudah nonaktif mencoba memperbarui kasus.',
        ])->assertUnauthorized();

        $this->assertDatabaseHas('formal_complaint_team_assignments', [
            'id' => $assignment->id,
            'status' => 'assigned',
            'progress_note' => null,
            'ended_at' => null,
        ]);
        $this->assertDatabaseMissing('audit_logs', [
            'event' => 'complaint.anti_bullying_progress_updated',
            'subject_id' => $complaint->id,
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

        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $unassigned->id,
            'event' => 'complaint.anti_bullying_assigned_inbox_viewed',
            'subject_type' => FormalComplaint::class,
            'subject_id' => null,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $assigned->id,
            'event' => 'complaint.anti_bullying_assigned_inbox_viewed',
            'subject_type' => FormalComplaint::class,
            'subject_id' => null,
        ]);
        $teamViewLog = AuditLog::query()
            ->where('actor_user_id', $assigned->id)
            ->where('event', 'complaint.anti_bullying_assigned_inbox_viewed')
            ->firstOrFail();
        $this->assertSame(1, $teamViewLog->new_values['total_records']);
        $this->assertArrayNotHasKey('description', $teamViewLog->new_values);
    }

    public function test_principal_and_anti_bullying_evidence_access_is_limited_to_escalated_active_assignments(): void
    {
        Storage::fake('local');
        $student = $this->student('student-role-evidence');
        $counselor = $this->staff('guru_bk', 'bk-role-evidence');
        $activeMember = $this->staff('anti_bullying', 'team-active-evidence');
        $formerMember = $this->staff('anti_bullying', 'team-former-evidence');
        $unassignedMember = $this->staff('anti_bullying', 'team-unassigned-evidence');
        $inactiveMember = $this->staff('anti_bullying', 'team-inactive-evidence');

        $escalated = FormalComplaint::create([
            'student_id' => $student->student->id,
            'assigned_to_user_id' => $counselor->id,
            'reference_number' => 'NWR-ROLE-EVIDENCE-1',
            'category' => 'lainnya',
            'title' => 'Kasus eskalasi dengan bukti',
            'description' => 'Lampiran hanya boleh diakses petugas sesuai kewenangan.',
            'attachment_path' => 'formal-complaints/private/evidence-one.pdf',
            'attachment_mime' => 'application/pdf',
            'attachment_size' => 100,
            'status' => 'escalated',
            'escalated_at' => now(),
        ]);
        Storage::disk('local')->put($escalated->attachment_path, 'private evidence');

        $notEscalated = FormalComplaint::create([
            'student_id' => $student->student->id,
            'assigned_to_user_id' => $counselor->id,
            'reference_number' => 'NWR-ROLE-EVIDENCE-2',
            'category' => 'lainnya',
            'title' => 'Kasus belum eskalasi',
            'description' => 'Kepala Sekolah dan Tim belum boleh membuka bukti.',
            'attachment_path' => 'formal-complaints/private/evidence-two.pdf',
            'attachment_mime' => 'application/pdf',
            'attachment_size' => 100,
            'status' => 'in_review',
        ]);
        Storage::disk('local')->put($notEscalated->attachment_path, 'private evidence');

        $resolved = FormalComplaint::create([
            'student_id' => $student->student->id,
            'assigned_to_user_id' => $counselor->id,
            'reference_number' => 'NWR-ROLE-EVIDENCE-3',
            'category' => 'lainnya',
            'title' => 'Kasus sudah selesai',
            'description' => 'Kepala Sekolah tidak lagi memiliki akses operasional setelah kasus selesai.',
            'attachment_path' => 'formal-complaints/private/evidence-three.pdf',
            'attachment_mime' => 'application/pdf',
            'attachment_size' => 100,
            'status' => 'resolved',
            'resolved_at' => now(),
            'retention_expires_at' => now()->addMonths(6),
        ]);
        Storage::disk('local')->put($resolved->attachment_path, 'private evidence');

        $escalated->teamAssignments()->create([
            'staff_profile_id' => $activeMember->staffProfile->id,
            'assigned_by_user_id' => $this->user('principal', 'principal-role-evidence')->id,
            'assigned_at' => now(),
        ]);
        $escalated->teamAssignments()->create([
            'staff_profile_id' => $formerMember->staffProfile->id,
            'assigned_by_user_id' => $this->user('principal', 'principal-role-former-evidence')->id,
            'assigned_at' => now()->subDay(),
            'ended_at' => now(),
        ]);
        $escalated->teamAssignments()->create([
            'staff_profile_id' => $inactiveMember->staffProfile->id,
            'assigned_by_user_id' => $this->user('principal', 'principal-role-inactive-evidence')->id,
            'assigned_at' => now(),
        ]);
        $inactiveMember->staffProfile->update(['employment_status' => 'inactive']);

        $principal = $this->user('principal', 'principal-evidence-access');
        $this->actingAs($principal)->get(route('principal.complaints.evidence', $escalated))->assertOk();
        $this->get(route('principal.complaints.evidence', $notEscalated))->assertForbidden();
        $this->get(route('principal.complaints.evidence', $resolved))->assertForbidden();

        $admin = $this->user('admin', 'admin-resolved-evidence-access');
        $this->actingAs($admin)->get(route('admin.complaints.evidence', $resolved))->assertOk();
        $this->get(route('admin.complaints.archive', $resolved))->assertOk();

        $this->actingAs($activeMember)->get(route('anti-bullying.complaints.evidence', $escalated))->assertOk();
        $this->actingAs($formerMember)->get(route('anti-bullying.complaints.evidence', $escalated))->assertForbidden();
        $this->actingAs($inactiveMember)->get(route('anti-bullying.complaints.evidence', $escalated))->assertForbidden();
        $this->actingAs($unassignedMember)->get(route('anti-bullying.complaints.evidence', $escalated))->assertForbidden();
        $this->actingAs($activeMember)->get(route('anti-bullying.complaints.evidence', $notEscalated))->assertForbidden();

        // Every successful sensitive-file access is auditable; denied requests must not create access records.
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $principal->id,
            'event' => 'complaint.evidence_download_requested',
            'subject_id' => $escalated->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $admin->id,
            'event' => 'complaint.evidence_download_requested',
            'subject_id' => $resolved->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $admin->id,
            'event' => 'complaint.archive_download_requested',
            'subject_id' => $resolved->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $activeMember->id,
            'event' => 'complaint.evidence_download_requested',
            'subject_id' => $escalated->id,
        ]);
        $this->assertDatabaseMissing('audit_logs', [
            'actor_user_id' => $formerMember->id,
            'event' => 'complaint.evidence_download_requested',
            'subject_id' => $escalated->id,
        ]);
        $this->assertDatabaseMissing('audit_logs', [
            'actor_user_id' => $unassignedMember->id,
            'event' => 'complaint.evidence_download_requested',
            'subject_id' => $escalated->id,
        ]);
        $this->assertDatabaseMissing('audit_logs', [
            'actor_user_id' => $inactiveMember->id,
            'event' => 'complaint.evidence_download_requested',
            'subject_id' => $escalated->id,
        ]);
        $this->assertDatabaseMissing('audit_logs', [
            'actor_user_id' => $activeMember->id,
            'event' => 'complaint.evidence_download_requested',
            'subject_id' => $notEscalated->id,
        ]);
        $this->assertDatabaseMissing('audit_logs', [
            'actor_user_id' => $principal->id,
            'event' => 'complaint.evidence_download_requested',
            'subject_id' => $notEscalated->id,
        ]);
    }

    public function test_admin_is_assigned_as_substitute_only_when_no_active_counselor_exists(): void
    {
        $student = $this->student('murid-admin-substitute');
        $admin = $this->user('admin', 'admin-substitute');

        $this->actingAs($student)->post(route('student.complaints.store'), [
            'category' => 'lainnya',
            'title' => 'Butuh petugas pengganti',
            'description' => 'Belum tersedia Guru BK aktif untuk menerima pengaduan ini.',
        ])->assertRedirect();

        $complaint = FormalComplaint::firstOrFail();
        $this->assertSame($admin->id, $complaint->assigned_to_user_id);

        $this->actingAs($admin)->get(route('admin.complaints.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.complaints.show', $complaint))->assertOk();
        $this->actingAs($admin)->patch(route('admin.complaints.update', $complaint), [
            'status' => 'in_review',
            'public_summary' => 'Pengaduan sedang ditindaklanjuti.',
            'internal_notes' => 'Admin bertugas sebagai petugas pengganti.',
        ])->assertRedirect();

        $this->assertSame('in_review', $complaint->fresh()->status);
    }

    public function test_assigned_anti_bullying_member_can_record_case_progress(): void
    {
        $student = $this->student('murid-tim-progress');
        $counselor = $this->staff('guru_bk', 'bk-tim-progress');
        $member = $this->staff('anti_bullying', 'tim-progress');
        $complaint = FormalComplaint::create([
            'student_id' => $student->student->id,
            'assigned_to_user_id' => $counselor->id,
            'reference_number' => 'NWR-TEST-PROGRESS',
            'category' => 'lainnya',
            'title' => 'Kasus tindak lanjut tim',
            'description' => 'Tim perlu mencatat perkembangan tindak lanjut kasus.',
            'status' => 'escalated',
            'escalated_at' => now(),
            'escalation_note' => 'Kasus perlu penanganan lanjutan oleh tim.',
        ]);
        $assignment = $complaint->teamAssignments()->create([
            'staff_profile_id' => $member->staffProfile->id,
            'assigned_by_user_id' => $this->user('principal', 'kepsek-progress')->id,
            'assigned_at' => now(),
        ]);

        $this->actingAs($member)->patch(route('anti-bullying.complaints.update', $assignment), [
            'status' => 'in_progress',
            'progress_note' => 'Tim sudah melakukan koordinasi awal dan pendalaman.',
        ])->assertRedirect();

        $this->assertSame('in_progress', $assignment->fresh()->status);
        $this->assertNotNull($assignment->fresh()->last_updated_at);
    }


    public function test_anti_bullying_member_cannot_update_ended_assignment_or_non_escalated_case(): void
    {
        $student = $this->student('student-ended-team-assignment');
        $counselor = $this->staff('guru_bk', 'bk-ended-team-assignment');
        $member = $this->staff('anti_bullying', 'team-ended-assignment');
        $complaint = FormalComplaint::create([
            'student_id' => $student->student->id,
            'assigned_to_user_id' => $counselor->id,
            'reference_number' => 'NWR-TEST-ENDED-TEAM',
            'category' => 'lainnya',
            'title' => 'Kasus yang penugasannya berakhir',
            'description' => 'Penugasan tim harus aktif dan kasus tetap dalam status eskalasi.',
            'status' => 'escalated',
            'escalated_at' => now(),
        ]);
        $assignment = $complaint->teamAssignments()->create([
            'staff_profile_id' => $member->staffProfile->id,
            'assigned_by_user_id' => $this->user('principal', 'principal-ended-team')->id,
            'assigned_at' => now(),
        ]);

        $member->staffProfile->update(['employment_status' => 'inactive']);
        $this->actingAs($member)->patch(route('anti-bullying.complaints.update', $assignment), [
            'status' => 'in_progress',
            'progress_note' => 'Petugas nonaktif tidak boleh memperbarui kasus.',
        ])->assertForbidden();
        $member->staffProfile->update(['employment_status' => 'active']);

        $assignment->forceFill(['ended_at' => now()])->save();

        $this->actingAs($member)->patch(route('anti-bullying.complaints.update', $assignment), [
            'status' => 'in_progress',
            'progress_note' => 'Tim mencoba memperbarui penugasan yang sudah berakhir.',
        ])->assertForbidden();

        $assignment->forceFill(['ended_at' => null])->save();
        $complaint->forceFill(['status' => 'resolved'])->save();

        $this->actingAs($member)->patch(route('anti-bullying.complaints.update', $assignment), [
            'status' => 'completed',
            'progress_note' => 'Tim mencoba memperbarui kasus yang bukan lagi eskalasi.',
        ])->assertForbidden();

        $this->assertSame('assigned', $assignment->fresh()->status);
    }

    public function test_retention_command_warns_before_deleting_expired_case(): void
    {
        Storage::fake('local');
        $student = $this->student('murid-retention');
        $counselor = $this->staff('guru_bk', 'bk-retention');
        $reminderCase = FormalComplaint::create([
            'student_id' => $student->student->id,
            'assigned_to_user_id' => $counselor->id,
            'reference_number' => 'NWR-RETENTION-REMINDER',
            'category' => 'lainnya',
            'title' => 'Kasus mendekati retensi',
            'description' => 'Kasus yang perlu diunduh sebelum masa retensi selesai.',
            'status' => 'resolved',
            'resolved_at' => now()->subMonths(6)->addDays(20),
            'retention_expires_at' => now()->addDays(20),
        ]);

        $futureCase = FormalComplaint::create([
            'student_id' => $student->student->id,
            'assigned_to_user_id' => $counselor->id,
            'reference_number' => 'NWR-RETENTION-FUTURE',
            'category' => 'lainnya',
            'title' => 'Kasus belum mendekati retensi',
            'description' => 'Pengingat belum boleh dikirim sebelum masuk jendela 30 hari.',
            'status' => 'resolved',
            'resolved_at' => now()->subMonths(5),
            'retention_expires_at' => now()->addDays(31),
        ]);

        $expiredEvidencePath = 'formal-complaints/1/expired-proof.pdf';
        Storage::disk('local')->put($expiredEvidencePath, 'private evidence');

        $expiredCase = FormalComplaint::create([
            'student_id' => $student->student->id,
            'assigned_to_user_id' => $counselor->id,
            'reference_number' => 'NWR-RETENTION-EXPIRED',
            'category' => 'lainnya',
            'title' => 'Kasus kedaluwarsa',
            'description' => 'Kasus yang sudah melewati masa retensi.',
            'attachment_path' => $expiredEvidencePath,
            'status' => 'resolved',
            'resolved_at' => now()->subMonths(7),
            'retention_expires_at' => now()->subDay(),
        ]);

        DB::table('audit_logs')->insert([
            'actor_user_id' => $student->id,
            'event' => 'complaint.submitted',
            'subject_type' => FormalComplaint::class,
            'subject_id' => $expiredCase->id,
            'old_values' => json_encode(['status' => 'draft'], JSON_THROW_ON_ERROR),
            'new_values' => json_encode(['status' => 'submitted'], JSON_THROW_ON_ERROR),
            'ip_address' => '127.0.0.1',
            'user_agent' => 'retention-test-agent',
            'created_at' => now()->subDays(31),
        ]);

        DB::table('notifications')->insert([
            'id' => (string) Str::uuid(),
            'type' => 'formal_complaint_retention_reminder',
            'notifiable_type' => User::class,
            'notifiable_id' => $counselor->id,
            'data' => json_encode([
                'title' => 'Pengingat kedaluwarsa',
                'message' => 'Referensi kasus yang akan dihapus.',
                'formal_complaint_id' => $expiredCase->id,
                'reference_number' => $expiredCase->reference_number,
            ], JSON_THROW_ON_ERROR),
            'created_at' => now()->subDays(31),
            'updated_at' => now()->subDays(31),
        ]);

        $this->artisan('nawara:process-complaint-retention')->assertExitCode(0);

        $this->assertNotNull($reminderCase->fresh()->retention_reminder_sent_at);
        $this->assertNull($futureCase->fresh()->retention_reminder_sent_at);
        $this->assertDatabaseHas('notifications', [
            'notifiable_type' => User::class,
            'notifiable_id' => $counselor->id,
            'type' => 'formal_complaint_retention_reminder',
        ]);
        $this->assertDatabaseMissing('formal_complaints', ['id' => $expiredCase->id]);
        $this->assertFalse(DB::table('notifications')
            ->where('type', 'formal_complaint_retention_reminder')
            ->whereJsonContains('data->formal_complaint_id', $expiredCase->id)
            ->exists());
        $this->assertDatabaseHas('students', ['id' => $student->student->id]);
        Storage::disk('local')->assertMissing($expiredEvidencePath);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'complaint.submitted',
            'actor_user_id' => $student->id,
            'subject_type' => null,
            'subject_id' => null,
            'old_values' => null,
            'new_values' => null,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'complaint.retention_deleted',
            'subject_type' => null,
            'subject_id' => null,
            'old_values' => json_encode(['retention_policy' => 'six_months']),
            'new_values' => json_encode(['case_content_deleted' => true, 'private_evidence_deleted_after_commit' => true]),
        ]);

        // A repeated scheduled run must not duplicate reminders or retention audit events.
        $this->artisan('nawara:process-complaint-retention')->assertExitCode(0);

        $this->assertSame(1, DB::table('notifications')
            ->where('type', 'formal_complaint_retention_reminder')
            ->where('notifiable_id', $counselor->id)
            ->whereJsonContains('data->formal_complaint_id', $reminderCase->id)
            ->count());
        $this->assertSame(1, AuditLog::where('event', 'complaint.retention_deleted')->count());
    }


    public function test_retention_reminder_is_not_marked_sent_when_complaint_has_no_assigned_counselor(): void
    {
        $student = $this->student('murid-retention-unassigned');
        $complaint = FormalComplaint::create([
            'student_id' => $student->student->id,
            'assigned_to_user_id' => null,
            'reference_number' => 'NWR-RETENTION-UNASSIGNED',
            'category' => 'lainnya',
            'title' => 'Kasus tanpa petugas',
            'description' => 'Pengingat tidak boleh dianggap terkirim jika belum ada Guru BK penerima.',
            'status' => 'submitted',
            'retention_expires_at' => now()->addDays(10),
        ]);

        $this->artisan('nawara:process-complaint-retention')->assertExitCode(0);

        $this->assertNull($complaint->fresh()->retention_reminder_sent_at);
        $this->assertDatabaseMissing('notifications', [
            'type' => 'formal_complaint_retention_reminder',
        ]);
    }

    public function test_inactive_principal_and_anti_bullying_accounts_cannot_access_case_routes(): void
    {
        $principal = $this->user('principal', 'principal-inactive-case');
        $principal->forceFill(['status' => 'inactive'])->save();
        $this->actingAs($principal)->get(route('principal.complaints.index'))->assertUnauthorized();

        $member = $this->staff('anti_bullying', 'team-inactive-case');
        $member->forceFill(['status' => 'inactive'])->save();
        $this->actingAs($member)->get(route('anti-bullying.complaints.index'))->assertUnauthorized();
    }

    public function test_principal_and_anti_bullying_case_lists_enforce_exact_roles(): void
    {
        $adminWithProfile = $this->staff('admin', 'admin-with-staff-profile-case-list');
        $principal = $this->user('principal', 'principal-case-list-role');
        $teamMember = $this->staff('anti_bullying', 'team-case-list-role');

        $this->actingAs($adminWithProfile)->get(route('principal.complaints.index'))->assertForbidden();
        $this->actingAs($adminWithProfile)->get(route('anti-bullying.complaints.index'))->assertForbidden();

        $this->actingAs($principal)->get(route('anti-bullying.complaints.index'))->assertForbidden();
        $this->actingAs($teamMember)->get(route('principal.complaints.index'))->assertForbidden();

        $this->actingAs($principal)->get(route('principal.complaints.index'))->assertOk();
        $this->actingAs($teamMember)->get(route('anti-bullying.complaints.index'))->assertOk();
    }

    public function test_admin_can_open_and_export_complaints_assigned_to_another_handler(): void
    {
        $student = $this->student('student-private-case');
        $admin = $this->user('admin', 'admin-not-assigned');
        DB::table('story_identity_settings')->insert([
            'id' => 1,
            'code_hash' => hash('sha256', 'feature-test-code'),
            'authorized_admin_user_id' => $admin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $counselor = $this->staff('guru_bk', 'bk-private-case');
        $complaint = FormalComplaint::create([
            'student_id' => $student->student->id,
            'assigned_to_user_id' => $counselor->id,
            'reference_number' => 'NWR-TEST-PRIVATE',
            'category' => 'lainnya',
            'title' => 'Kasus privat',
            'description' => 'Data kasus hanya boleh dibuka petugas yang ditugaskan.',
            'status' => 'submitted',
            'assigned_at' => now(),
        ]);

        $other = $this->staff('guru_bk', 'bk-not-assigned-archive');
        $this->actingAs($other)->get(route('guru-bk.complaints.archive', $complaint))->assertForbidden();

        $this->actingAs($admin)->get(route('admin.complaints.show', $complaint))->assertOk();
        $archivePdf = $this->actingAs($admin)->get(route('admin.complaints.archive', $complaint));
        $archivePdf->assertOk()->assertHeader('content-type', 'application/pdf');

        if (env('NAWARA_PDF_ARTIFACTS')) {
            $directory = storage_path('app/ci-pdf-samples');
            if (! is_dir($directory)) {
                mkdir($directory, 0775, true);
            }

            file_put_contents($directory.'/03-arsip-pengaduan-rahasia.pdf', $archivePdf->getContent());
        }

        $otherAdmin = $this->user('admin', 'admin-not-designated-archive');
        $this->actingAs($otherAdmin)->get(route('admin.complaints.archive', $complaint))->assertForbidden();

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'complaint.archive_download_requested',
            'actor_user_id' => $admin->id,
            'subject_id' => $complaint->id,
        ]);
    }


    public function test_admin_and_assigned_handler_can_download_private_evidence(): void
    {
        Storage::fake('local');
        $student = $this->student('murid-private-evidence');
        $assigned = $this->staff('guru_bk', 'bk-private-evidence');
        $other = $this->staff('guru_bk', 'bk-other-evidence');

        $this->actingAs($student)->post(route('student.complaints.store'), [
            'category' => 'lainnya',
            'title' => 'Pengaduan dengan bukti',
            'description' => 'Saya melampirkan bukti pendukung untuk ditinjau petugas.',
            'attachment' => UploadedFile::fake()->create('bukti.pdf', 120, 'application/pdf'),
        ])->assertRedirect();

        $complaint = FormalComplaint::firstOrFail();
        $this->assertNotNull($complaint->attachment_path);
        Storage::disk('local')->assertExists($complaint->attachment_path);

        $complaint->forceFill([
            'status' => 'escalated',
            'escalated_at' => now(),
            'escalation_note' => 'Membutuhkan tindak lanjut tim.',
        ])->save();

        $principal = $this->user('principal', 'principal-private-evidence');
        $teamMember = $this->staff('anti_bullying', 'team-private-evidence');
        $unassignedTeamMember = $this->staff('anti_bullying', 'team-unassigned-evidence');
        $assignment = $complaint->teamAssignments()->create([
            'staff_profile_id' => $teamMember->staffProfile->id,
            'assigned_by_user_id' => $principal->id,
            'assigned_at' => now(),
        ]);

        $admin = $this->user('admin', 'admin-private-evidence');
        DB::table('story_identity_settings')->insert([
            'id' => 1,
            'code_hash' => hash('sha256', 'feature-test-code'),
            'authorized_admin_user_id' => $admin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($other)->get(route('guru-bk.complaints.evidence', $complaint))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.complaints.evidence', $complaint))->assertOk();

        $otherAdmin = $this->user('admin', 'admin-not-designated-evidence');
        $this->actingAs($otherAdmin)->get(route('admin.complaints.evidence', $complaint))->assertForbidden();
        $this->actingAs($assigned)->get(route('guru-bk.complaints.evidence', $complaint))->assertOk();
        $this->actingAs($principal)->get(route('principal.complaints.evidence', $complaint))->assertOk();
        $this->actingAs($teamMember)->get(route('anti-bullying.complaints.evidence', $complaint))->assertOk();
        $this->actingAs($unassignedTeamMember)
            ->get(route('anti-bullying.complaints.evidence', $complaint))
            ->assertForbidden();

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'complaint.evidence_download_requested',
            'actor_user_id' => $admin->id,
            'subject_id' => $complaint->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'complaint.evidence_download_requested',
            'actor_user_id' => $assigned->id,
            'subject_id' => $complaint->id,
        ]);
    }


    public function test_student_sees_public_case_summary_but_never_internal_notes(): void
    {
        $student = $this->student('student-summary-private');
        $counselor = $this->staff('guru_bk', 'bk-summary-private');
        FormalComplaint::create([
            'student_id' => $student->student->id,
            'assigned_to_user_id' => $counselor->id,
            'reference_number' => 'NWR-TEST-SUMMARY',
            'category' => 'lainnya',
            'title' => 'Ringkasan tindak lanjut',
            'description' => 'Murid perlu melihat perkembangan tanpa membuka catatan internal petugas.',
            'status' => 'in_review',
            'public_summary' => 'Guru BK sedang melakukan tindak lanjut.',
            'internal_notes' => 'CATATAN INTERNAL RAHASIA PETUGAS',
            'escalation_note' => 'CATATAN ESKALASI RAHASIA KEPALA SEKOLAH',
            'assigned_at' => now(),
        ]);

        $otherStudent = $this->student('student-summary-other');
        $otherCounselor = $this->staff('guru_bk', 'bk-summary-other');
        FormalComplaint::create([
            'student_id' => $otherStudent->student->id,
            'assigned_to_user_id' => $otherCounselor->id,
            'reference_number' => 'NWR-OTHER-STUDENT-PRIVATE',
            'category' => 'lainnya',
            'title' => 'Pengaduan milik murid lain',
            'description' => 'Konten ini tidak boleh muncul pada akun murid lain.',
            'status' => 'in_review',
            'public_summary' => 'RINGKASAN MILIK MURID LAIN',
            'internal_notes' => 'CATATAN LAIN',
            'assigned_at' => now(),
        ]);

        $this->actingAs($student)->get(route('student.complaints.index'))
            ->assertOk()
            ->assertSee('Guru BK sedang melakukan tindak lanjut.')
            ->assertDontSee('CATATAN INTERNAL RAHASIA PETUGAS')
            ->assertDontSee('CATATAN ESKALASI RAHASIA KEPALA SEKOLAH')
            ->assertDontSee('NWR-OTHER-STUDENT-PRIVATE')
            ->assertDontSee('RINGKASAN MILIK MURID LAIN');
    }

    public function test_admin_can_monitor_all_complaints_and_team_progress_without_changing_assignments(): void
    {
        $student = $this->student('student-admin-monitor');
        $counselor = $this->staff('guru_bk', 'bk-admin-monitor-complaint');
        $teamMember = $this->staff('anti_bullying', 'team-admin-monitor');
        $principal = $this->user('principal', 'principal-admin-monitor');
        $admin = $this->user('admin', 'admin-monitor-complaint');
        $complaint = FormalComplaint::create([
            'student_id' => $student->student->id,
            'assigned_to_user_id' => $counselor->id,
            'reference_number' => 'NWR-ADMIN-MONITOR',
            'category' => 'lainnya',
            'title' => 'Pemantauan lintas petugas',
            'description' => 'ISI DESKRIPSI KASUS YANG TIDAK BOLEH MUNCUL DI RINGKASAN ADMIN',
            'internal_notes' => 'CATATAN INTERNAL RAHASIA TIDAK BOLEH MUNCUL DI RINGKASAN',
            'escalation_note' => 'CATATAN ESKALASI RAHASIA TIDAK BOLEH MUNCUL DI RINGKASAN',
            'status' => 'escalated',
            'assigned_at' => now(),
            'escalated_at' => now(),
        ]);
        FormalComplaintTeamAssignment::forceCreate([
            'formal_complaint_id' => $complaint->id,
            'staff_profile_id' => $teamMember->staffProfile->id,
            'assigned_by_user_id' => $principal->id,
            'assigned_at' => now(),
            'status' => 'in_progress',
            'progress_note' => 'Pendampingan awal telah dilakukan dan tindak lanjut dijadwalkan.',
            'last_updated_at' => now(),
            'ended_at' => null,
        ]);

        $this->actingAs($admin)->get(route('admin.complaints.monitoring'))
            ->assertOk()
            ->assertSee('NWR-ADMIN-MONITOR')
            ->assertSee('Lihat detail dan unduh arsip/bukti (mode pemantauan)')
            ->assertSee('Perkembangan Tim Anti-Bullying')
            ->assertSee('Pendampingan awal telah dilakukan')
            ->assertDontSee('ISI DESKRIPSI KASUS YANG TIDAK BOLEH MUNCUL DI RINGKASAN ADMIN')
            ->assertDontSee('CATATAN INTERNAL RAHASIA TIDAK BOLEH MUNCUL DI RINGKASAN')
            ->assertDontSee('CATATAN ESKALASI RAHASIA TIDAK BOLEH MUNCUL DI RINGKASAN');

        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $admin->id,
            'event' => 'complaint.admin_monitoring_viewed',
            'subject_type' => FormalComplaint::class,
            'subject_id' => null,
        ]);

        $this->actingAs($admin)->get(route('admin.complaints.show', $complaint))
            ->assertOk()
            ->assertSee('Mode pemantauan Admin');

        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $admin->id,
            'event' => 'complaint.detail_viewed',
            'subject_type' => FormalComplaint::class,
            'subject_id' => $complaint->id,
        ]);
        $this->actingAs($admin)->patch(route('admin.complaints.update', $complaint), [
            'status' => 'resolved',
            'public_summary' => 'Admin tidak boleh mengubah kasus yang ditugaskan kepada Guru BK.',
            'internal_notes' => 'Percobaan perubahan tanpa penugasan.',
        ])->assertForbidden();

        $this->actingAs($admin)->post(route('admin.complaints.escalate', $complaint), [
            'escalation_note' => 'Admin tidak boleh mengeskalasi kasus yang bukan penugasannya.',
        ])->assertForbidden();

        $this->assertSame('escalated', $complaint->fresh()->status);
        $this->assertSame($counselor->id, $complaint->fresh()->assigned_to_user_id);

        $this->actingAs($admin)->post(route('principal.complaints.team.assign', $complaint), [
            'staff_profile_ids' => [$teamMember->staffProfile->id],
        ])->assertForbidden();
    }

    public function test_principal_case_inbox_contains_only_escalated_complaints(): void
    {
        $student = $this->student('student-principal-inbox-filter');
        $counselor = $this->staff('guru_bk', 'bk-principal-inbox-filter');
        $principal = $this->user('principal', 'principal-inbox-filter');

        foreach ([
            ['NWR-PRINCIPAL-ESCALATED', 'escalated'],
            ['NWR-PRINCIPAL-SUBMITTED', 'submitted'],
            ['NWR-PRINCIPAL-IN-REVIEW', 'in_review'],
            ['NWR-PRINCIPAL-RESOLVED', 'resolved'],
        ] as [$reference, $status]) {
            FormalComplaint::create([
                'student_id' => $student->student->id,
                'assigned_to_user_id' => $counselor->id,
                'reference_number' => $reference,
                'category' => 'lainnya',
                'title' => 'Pengujian batas akses Kepala Sekolah '.$status,
                'description' => 'Kepala Sekolah hanya boleh melihat kasus yang sudah dieskalasikan.',
                'status' => $status,
                'assigned_at' => now(),
                'escalated_at' => $status === 'escalated' ? now() : null,
            ]);
        }

        $this->actingAs($principal)
            ->get(route('principal.complaints.index'))
            ->assertOk()
            ->assertSee('NWR-PRINCIPAL-ESCALATED')
            ->assertDontSee('NWR-PRINCIPAL-SUBMITTED')
            ->assertDontSee('NWR-PRINCIPAL-IN-REVIEW')
            ->assertDontSee('NWR-PRINCIPAL-RESOLVED');

        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $principal->id,
            'event' => 'complaint.principal_monitoring_viewed',
            'subject_type' => FormalComplaint::class,
            'subject_id' => null,
        ]);
        $principalViewLog = AuditLog::query()
            ->where('actor_user_id', $principal->id)
            ->where('event', 'complaint.principal_monitoring_viewed')
            ->firstOrFail();
        $this->assertSame(1, $principalViewLog->new_values['total_records']);
        $this->assertArrayNotHasKey('description', $principalViewLog->new_values);
    }

}
