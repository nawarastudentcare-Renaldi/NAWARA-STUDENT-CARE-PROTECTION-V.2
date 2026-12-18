<?php

namespace Tests\Feature;

use App\Models\AntiBullyingDeclaration;
use App\Models\AntiBullyingDeclarationVersion;
use App\Models\FormalComplaint;
use App\Models\OfficialReport;
use App\Models\StudentSuspension;
use App\Models\StudentViolation;
use App\Models\User;
use App\Support\NawaraPdfReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReportsAndNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private function account(string $role, string $username): User
    {
        return User::forceCreate([
            'name' => 'Akun '.$username,
            'username' => $username,
            'email' => $username.'@example.test',
            'role' => $role,
            'status' => 'approved',
            'password' => 'Password12345',
            'must_change_password' => false,
        ]);
    }

    public function test_admin_can_open_aggregate_report_and_export_standard_pdf(): void
    {
        $admin = $this->account('admin', 'admin-report');

        $this->actingAs($admin)->get(route('admin.reports.index'))
            ->assertOk()
            ->assertSee('Laporan')
            ->assertSee('Rekapitulasi NAWARA')
            ->assertSee('Ruang Cerita')
            ->assertSee('Total poin terverifikasi');

        $export = $this->actingAs($admin)->get(route('admin.reports.export'));
        $export->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-1.4', $export->getContent());
        $this->assertStringContainsString('LAPORAN & REKAPITULASI', $export->getContent());
        $this->assertStringContainsString('CATATAN PRIVASI:', $export->getContent());
        $this->assertStringNotContainsString('description', $export->getContent());
    }

    public function test_aggregate_pdf_excludes_complaint_identity_and_confidential_case_content(): void
    {
        $admin = $this->account('admin', 'admin-report-privacy');
        $studentUser = $this->account('student', 'student-report-privacy');
        $student = $studentUser->student()->create([
            'nis' => 'NIS-PRIVATE-REPORT-001',
            'gender' => 'P',
            'program' => 'bilingual',
            'enrollment_status' => 'active',
        ]);

        FormalComplaint::create([
            'student_id' => $student->id,
            'assigned_to_user_id' => $admin->id,
            'reference_number' => 'NWR-PRIVATE-REPORT-001',
            'category' => 'lainnya',
            'title' => 'JUDUL KASUS SANGAT RAHASIA',
            'description' => 'URAIAN KASUS YANG TIDAK BOLEH MASUK PDF AGREGAT',
            'status' => 'submitted',
        ]);

        $pdf = $this->actingAs($admin)->get(route('admin.reports.print'));
        $pdf->assertOk()->assertHeader('content-type', 'application/pdf');

        foreach ([
            'JUDUL KASUS SANGAT RAHASIA',
            'URAIAN KASUS YANG TIDAK BOLEH MASUK PDF AGREGAT',
            'NWR-PRIVATE-REPORT-001',
            'NIS-PRIVATE-REPORT-001',
            $studentUser->name,
        ] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, $pdf->getContent());
        }

        $this->assertStringContainsString('Pengaduan formal: 1', $pdf->getContent());
        $report = OfficialReport::query()->latest('id')->firstOrFail();
        $this->assertStringContainsString('Hash SHA-256 data laporan: ' . $report->report_hash, $pdf->getContent());
        $this->assertStringContainsString('Hash ini memverifikasi snapshot data laporan, bukan byte PDF setelah diunduh.', $pdf->getContent());
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $admin->id,
            'event' => 'report.aggregate_pdf_downloaded',
        ]);
    }

    public function test_global_report_counts_only_participants_of_the_current_published_declaration_version(): void
    {
        $admin = $this->account('admin', 'admin-report-declaration-version');
        $student = $this->account('student', 'student-report-declaration-version');

        AntiBullyingDeclarationVersion::create([
            'version' => '2098.1',
            'title' => 'Deklarasi Lama',
            'items' => ['Menghargai setiap teman.', 'Menolak perundungan.', 'Mencari bantuan dengan aman.'],
            'status' => 'archived',
            'created_by_user_id' => $admin->id,
            'published_at' => now()->subMonth(),
        ]);
        AntiBullyingDeclarationVersion::create([
            'version' => '2099.1',
            'title' => 'Deklarasi Aktif',
            'items' => ['Menghargai setiap teman.', 'Menolak perundungan.', 'Mencari bantuan dengan aman.'],
            'status' => 'published',
            'created_by_user_id' => $admin->id,
            'published_at' => now(),
        ]);

        AntiBullyingDeclaration::create([
            'user_id' => $student->id,
            'declaration_version' => '2098.1',
            'declaration_text' => 'Deklarasi lama.',
            'class_name' => 'VII-A',
            'accepted_at' => now()->subMonth(),
        ]);
        AntiBullyingDeclaration::create([
            'user_id' => $student->id,
            'declaration_version' => '2099.1',
            'declaration_text' => 'Deklarasi aktif.',
            'class_name' => 'VII-A',
            'accepted_at' => now(),
        ]);

        $this->actingAs($admin)->get(route('admin.reports.index'))
            ->assertOk()
            ->assertSee('Deklarasi Anti-Bullying<strong>1</strong>', false);

        $exportedPdf = $this->actingAs($admin)->get(route('admin.reports.export'));
        $exportedPdf->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString('Murid yang menyatakan Deklarasi Anti-Bullying: 1', $exportedPdf->getContent());

        $pdf = $this->actingAs($admin)->get(route('admin.reports.print'));
        $pdf->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-1.4', $pdf->getContent());
        $this->assertStringContainsString('LAPORAN & REKAPITULASI', $pdf->getContent());
        $this->assertStringContainsString('DOKUMEN INTERNAL - REKAPITULASI AGREGAT', $pdf->getContent());
        $this->assertStringContainsString('Murid yang menyatakan Deklarasi Anti-Bullying: 1', $pdf->getContent());
        $this->assertStringContainsString('NAWARA - INTERNAL', $pdf->getContent());
    }

    public function test_current_active_suspensions_are_not_hidden_by_an_unrelated_report_creation_period(): void
    {
        $admin = $this->account('admin', 'admin-report-suspension-period');
        $studentUser = $this->account('student', 'student-report-suspension-period');
        $student = $studentUser->student()->create([
            'nis' => 'NIS-REPORT-SUSPENSION-PERIOD',
            'gender' => 'P',
            'program' => 'bilingual',
            'enrollment_status' => 'active',
        ]);

        $suspension = StudentSuspension::create([
            'student_id' => $student->id,
            'created_by_user_id' => $admin->id,
            'starts_on' => now()->toDateString(),
            'ends_on' => now()->addDays(3)->toDateString(),
            'internal_reason' => 'Alasan internal untuk uji rekap skorsing aktif.',
            'status' => 'active',
        ]);
        StudentSuspension::query()->whereKey($suspension->id)->update([
            'created_at' => now()->subMonths(2),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.reports.index', [
                'date_from' => now()->toDateString(),
                'date_to' => now()->toDateString(),
            ]))
            ->assertOk()
            ->assertSee('Skorsing berlangsung<strong>1</strong>', false);
    }

    public function test_report_verification_accepts_only_valid_signed_links_and_exposes_no_student_data(): void
    {
        $hash = str_repeat('a', 64);
        $issuer = $this->account('admin', 'admin-report-verification');
        $issuedAt = now();

        OfficialReport::create([
            'report_number' => 'NWR-' . strtoupper(substr($hash, 0, 12)),
            'report_hash' => $hash,
            'filters' => [
                'date_from' => '2026-01-01',
                'date_to' => '2026-01-31',
            ],
            'summary' => ['complaint_total' => 0],
            'issued_by_user_id' => $issuer->id,
            'issued_at' => $issuedAt,
            'status' => 'pending_approval',
        ]);

        $url = URL::signedRoute('reports.verify', [
            'hash' => $hash,
            'date_from' => '2026-01-01',
            'date_to' => '2026-01-31',
            'issued_at' => $issuedAt->timestamp,
        ]);

        $this->get($url)
            ->assertOk()
            ->assertSee('LAPORAN BELUM DISETUJUI LENGKAP')
            ->assertSee('NWR-' . strtoupper(substr($hash, 0, 12)))
            ->assertSee($hash)
            ->assertDontSee('Identitas murid');

        $tampered = str_replace($hash, str_repeat('b', 64), $url);
        $this->get($tampered)->assertForbidden();
    }

    public function test_non_admin_cannot_open_global_report(): void
    {
        $student = $this->account('student', 'student-report');
        $this->actingAs($student)->get(route('admin.reports.index'))->assertForbidden();
    }


    public function test_guru_bk_can_access_global_report_and_filter_violations_by_incident_date(): void
    {
        $counselor = $this->account('guru_bk', 'bk-report-period');
        $counselor->staffProfile()->create(['employment_status' => 'active']);

        $studentUser = $this->account('student', 'student-report-period');
        $student = $studentUser->student()->create([
            'nis' => 'NIS-REPORT-PERIOD',
            'gender' => 'P',
            'program' => 'bilingual',
            'enrollment_status' => 'active',
        ]);

        StudentViolation::create([
            'student_id' => $student->id,
            'recorded_by_user_id' => $counselor->id,
            'incident_date' => '2026-01-10',
            'category' => 'Kedisiplinan',
            'description' => 'Pelanggaran untuk menguji filter berdasarkan tanggal kejadian.',
            'points' => 7,
            'status' => 'verified',
            'verified_by_user_id' => $counselor->id,
            'verified_at' => now(),
        ]);
        StudentViolation::create([
            'student_id' => $student->id,
            'recorded_by_user_id' => $counselor->id,
            'incident_date' => '2026-02-10',
            'category' => 'Ketertiban',
            'description' => 'Pelanggaran di luar periode laporan yang dipilih.',
            'points' => 4,
            'status' => 'verified',
            'verified_by_user_id' => $counselor->id,
            'verified_at' => now(),
        ]);

        $this->actingAs($counselor)
            ->get(route('admin.reports.index', ['date_from' => '2026-01-01', 'date_to' => '2026-01-31']))
            ->assertOk()
            ->assertSee('Pelanggaran terverifikasi')
            ->assertSee('Total poin terverifikasi 7');

        $pdf = $this->actingAs($counselor)
            ->get(route('admin.reports.print', ['date_from' => '2026-01-01', 'date_to' => '2026-01-31']));

        $pdf->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString('Pelanggaran terverifikasi pada periode: 1', $pdf->getContent());
        $this->assertStringContainsString('Total poin pelanggaran terverifikasi pada periode: 7', $pdf->getContent());

        if (env('NAWARA_PDF_ARTIFACTS')) {
            $directory = storage_path('app/ci-pdf-samples');
            if (! is_dir($directory)) {
                mkdir($directory, 0775, true);
            }

            file_put_contents($directory.'/01-rekap-agregat.pdf', $pdf->getContent());
        }
    }

    public function test_notification_inbox_only_shows_the_authenticated_users_notifications(): void
    {
        $first = $this->account('student', 'student-notification-a');
        $second = $this->account('student', 'student-notification-b');

        foreach ([$first, $second] as $user) {
            DB::table('notifications')->insert([
                'id' => (string) Str::uuid(),
                'type' => 'nawara.system',
                'notifiable_type' => User::class,
                'notifiable_id' => $user->id,
                'data' => json_encode([
                    'title' => $user->username === $first->username ? 'Notifikasi milik pertama' : 'Notifikasi privat milik kedua',
                    'message' => 'Informasi khusus untuk akun penerima.',
                    'url' => '/notifikasi',
                ]),
                'read_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->actingAs($first)->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('Notifikasi milik pertama')
            ->assertDontSee('Notifikasi privat milik kedua');
    }

    public function test_user_can_only_mark_their_own_notification_as_read(): void
    {
        $first = $this->account('student', 'student-read-a');
        $second = $this->account('student', 'student-read-b');
        $id = (string) Str::uuid();

        DB::table('notifications')->insert([
            'id' => $id,
            'type' => 'nawara.system',
            'notifiable_type' => User::class,
            'notifiable_id' => $second->id,
            'data' => json_encode(['title' => 'Privat', 'message' => 'Pesan', 'url' => '/notifikasi']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($first)->post(route('notifications.read', $id))->assertNotFound();
        $this->assertDatabaseHas('notifications', ['id' => $id, 'read_at' => null]);

        $this->actingAs($second)->post(route('notifications.read', $id))->assertRedirect('/notifikasi');
        $this->assertDatabaseMissing('notifications', ['id' => $id, 'read_at' => null]);
    }

    public function test_notification_redirect_rejects_external_and_protocol_relative_urls(): void
    {
        $user = $this->account('student', 'student-notification-url');

        foreach (['https://example.com/phishing', '//example.com/phishing', '/\\\\example.com/phishing', "/\\\\example.com/phishing", "/\\r\\nLocation: https://example.com"] as $index => $url) {
            $id = (string) Str::uuid();

            DB::table('notifications')->insert([
                'id' => $id,
                'type' => 'nawara.system',
                'notifiable_type' => User::class,
                'notifiable_id' => $user->id,
                'data' => json_encode(['title' => 'Uji tautan', 'message' => 'Pesan', 'url' => $url]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->actingAs($user)
                ->post(route('notifications.read', $id))
                ->assertRedirect(route('notifications.index'));
        }
    }

    public function test_admin_can_open_print_ready_report_and_non_admin_cannot(): void
    {
        $admin = $this->account('admin', 'admin-print-report');

        $pdf = $this->actingAs($admin)->get(route('admin.reports.print'));
        $pdf->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('x-content-type-options', 'nosniff');
        $cacheControl = $pdf->headers->get('cache-control');
        foreach (['private', 'no-store', 'no-cache', 'must-revalidate'] as $directive) {
            $this->assertStringContainsString($directive, $cacheControl);
        }
        $this->assertStringStartsWith('%PDF-1.4', $pdf->getContent());
        foreach (['LAPORAN & REKAPITULASI', 'SMP ISLAM AL AZHAR 52 BENGKULU', 'All Rights Reserved.', 'Developed by M. Renaldi A.S.', 'VERIFIKASI DOKUMEN', 'NAWARA - INTERNAL'] as $expected) {
            $this->assertStringContainsString($expected, $pdf->getContent());
        }

        $officialReport = OfficialReport::query()->latest('id')->firstOrFail();
        $this->assertStringContainsString('SCAN UNTUK VERIFIKASI', $pdf->getContent());
        $this->assertStringContainsString('/Subtype /Image', $pdf->getContent());
        $this->assertStringContainsString('/LogoNawara', $pdf->getContent());
        $this->assertStringContainsString('/LogoSchool', $pdf->getContent());
        $this->assertStringContainsString('/v/' . $officialReport->report_hash, $pdf->getContent());
        $this->get(route('reports.verify.public', $officialReport->report_hash))
            ->assertOk()
            ->assertSee($officialReport->report_number);

        $bk = $this->account('guru_bk', 'bk-print-report');
        $bk->staffProfile()->create(['employment_status' => 'active']);

        $this->actingAs($bk)
            ->get(route('admin.reports.index', ['date_from' => '2026-01-01', 'date_to' => '2026-12-31']))
            ->assertOk()
            ->assertSee('Filter Periode')
            ->assertSee('2026-01-01');

        $bkPdf = $this->actingAs($bk)->get(route('admin.reports.print', ['date_from' => '2026-01-01', 'date_to' => '2026-12-31']));
        $bkPdf->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString('2026-01-01', $bkPdf->getContent());
        $this->assertStringContainsString('CATATAN PRIVASI:', $bkPdf->getContent());

        $bkExport = $this->actingAs($bk)
            ->get(route('admin.reports.export', ['date_from' => '2026-01-01', 'date_to' => '2026-12-31']));
        $bkExport->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-1.4', $bkExport->getContent());

        $student = $this->account('student', 'student-print-report');
        $this->actingAs($student)->get(route('admin.reports.print'))->assertForbidden();
        $this->actingAs($student)->get(route('admin.reports.export'))->assertForbidden();
    }


    public function test_reports_require_an_active_approved_counselor_profile_and_reject_other_staff_roles(): void
    {
        $inactiveCounselor = $this->account('guru_bk', 'bk-report-inactive');
        $inactiveCounselor->staffProfile()->create(['employment_status' => 'inactive']);

        $pendingCounselor = $this->account('guru_bk', 'bk-report-pending');
        $pendingCounselor->status = 'pending';
        $pendingCounselor->save();
        $pendingCounselor->staffProfile()->create(['employment_status' => 'active']);

        $principal = $this->account('principal', 'principal-report-denied');
        $antiBullying = $this->account('anti_bullying', 'team-report-denied');

        foreach ([$inactiveCounselor, $pendingCounselor, $principal, $antiBullying] as $user) {
            $expectedStatus = $user->status === 'approved' ? 403 : 401;
            $this->actingAs($user)->get(route('admin.reports.index'))->assertStatus($expectedStatus);
            $this->actingAs($user)->get(route('admin.reports.print'))->assertStatus($expectedStatus);
            $this->actingAs($user)->get(route('admin.reports.export'))->assertStatus($expectedStatus);
        }

        $activeCounselor = $this->account('guru_bk', 'bk-report-active-profile');
        $activeCounselor->staffProfile()->create(['employment_status' => 'active']);

        $this->actingAs($activeCounselor)->get(route('admin.reports.index'))->assertOk();
        $this->actingAs($activeCounselor)->get(route('admin.reports.print'))->assertOk();
        $this->actingAs($activeCounselor)->get(route('admin.reports.export'))->assertOk();
    }


    public function test_mark_all_read_only_updates_notifications_owned_by_the_authenticated_user(): void
    {
        $first = $this->account('student', 'student-read-all-first');
        $second = $this->account('student', 'student-read-all-second');
        $firstId = (string) Str::uuid();
        $secondId = (string) Str::uuid();

        foreach ([[$firstId, $first], [$secondId, $second]] as [$id, $user]) {
            DB::table('notifications')->insert([
                'id' => $id,
                'type' => 'nawara.system',
                'notifiable_type' => User::class,
                'notifiable_id' => $user->id,
                'data' => json_encode(['title' => 'Privat', 'message' => 'Pesan', 'url' => '/notifikasi']),
                'read_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->actingAs($first)->post(route('notifications.read-all'))->assertRedirect();

        $this->assertDatabaseMissing('notifications', ['id' => $firstId, 'read_at' => null]);
        $this->assertDatabaseHas('notifications', ['id' => $secondId, 'read_at' => null]);
    }

    public function test_inactive_account_cannot_open_or_change_notifications(): void
    {
        $user = $this->account('student', 'student-notification-inactive');
        $id = (string) Str::uuid();

        DB::table('notifications')->insert([
            'id' => $id,
            'type' => 'nawara.system',
            'notifiable_type' => User::class,
            'notifiable_id' => $user->id,
            'data' => json_encode(['title' => 'Privat', 'message' => 'Pesan', 'url' => '/notifikasi']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user->forceFill(['status' => 'inactive'])->save();

        $this->actingAs($user)->get(route('notifications.index'))->assertUnauthorized();
        $this->actingAs($user)->post(route('notifications.read', $id))->assertUnauthorized();
        $this->actingAs($user)->post(route('notifications.read-all'))->assertUnauthorized();

        $this->assertDatabaseHas('notifications', ['id' => $id, 'read_at' => null]);
    }



    public function test_audit_log_is_restricted_to_the_designated_approved_admin(): void
    {
        $admin = $this->account('admin', 'admin-audit-access');

        DB::table('story_identity_settings')->insert([
            'id' => 1,
            'code_hash' => hash('sha256', 'feature-test-code'),
            'authorized_admin_user_id' => $admin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.audit-logs.index'))
            ->assertOk()
            ->assertSee('Riwayat Audit NAWARA');

        $otherAdmin = $this->account('admin', 'admin-audit-not-designated');
        $this->actingAs($otherAdmin)
            ->get(route('admin.audit-logs.index'))
            ->assertForbidden();

        foreach ([
            $this->account('guru_bk', 'bk-audit-denied'),
            $this->account('student', 'student-audit-denied'),
            $this->account('principal', 'principal-audit-denied'),
            $this->account('anti_bullying', 'team-audit-denied'),
        ] as $user) {
            $response = $this->actingAs($user)->get(route('admin.audit-logs.index'));
            $this->assertContains($response->getStatusCode(), [401, 403]);
        }

        $admin->forceFill(['status' => 'inactive'])->save();

        $response = $this->actingAs($admin)->get(route('admin.audit-logs.index'));
        $this->assertContains($response->getStatusCode(), [401, 403]);
    }


    public function test_notification_title_and_message_are_rendered_as_escaped_text(): void
    {
        $user = $this->account('student', 'student-notification-xss');
        $id = (string) Str::uuid();
        $payload = '<script>alert("nawara")</script>';

        DB::table('notifications')->insert([
            'id' => $id,
            'type' => 'nawara.system',
            'notifiable_type' => User::class,
            'notifiable_id' => $user->id,
            'data' => json_encode([
                'title' => $payload,
                'message' => $payload,
                'url' => '/notifikasi',
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee(e($payload), false)
            ->assertDontSee($payload, false);
    }


    public function test_nawara_pdf_report_splits_long_content_into_a4_pages_with_consistent_headers_and_footers(): void
    {
        $lines = array_map(
            fn (int $index): string => 'Baris percakapan uji halaman ' . ($index + 1),
            range(1, 100)
        );

        $pdf = NawaraPdfReport::render($lines, true);

        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringContainsString('/Count 4', $pdf);
        $this->assertSame(4, substr_count($pdf, 'SMP ISLAM AL AZHAR 52 BENGKULU'));
        $this->assertStringContainsString('Halaman 1 dari 4', $pdf);
        $this->assertStringContainsString('Halaman 2 dari 4', $pdf);
        $this->assertStringContainsString('Halaman 3 dari 4', $pdf);
        $this->assertStringContainsString('Halaman 4 dari 4', $pdf);
        $this->assertStringContainsString('RAHASIA - DOKUMEN INVESTIGASI KASUS', $pdf);
        $this->assertStringContainsString('Baris percakapan uji halaman 100', $pdf);
    }


    public function test_nawara_pdf_report_preserves_unicode_boundaries_and_escapes_pdf_text_delimiters(): void
    {
        $longUnicodeLine = str_repeat('Percakapan murid: äöü éñ — ', 8);
        $pdf = NawaraPdfReport::render([
            'Nama: Dwi (Murid) \\ akun',
            $longUnicodeLine,
            'Akhir pesan: selesai.',
        ]);

        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringContainsString('Dwi \\(Murid\\) \\\\ akun', $pdf);
        $this->assertStringContainsString('Percakapan murid:', $pdf);
        $this->assertStringContainsString('Akhir pesan: selesai.', $pdf);
        $this->assertStringContainsString('/Count 1', $pdf);
    }


}
