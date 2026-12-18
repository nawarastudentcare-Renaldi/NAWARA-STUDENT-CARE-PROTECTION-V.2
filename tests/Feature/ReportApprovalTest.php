<?php

namespace Tests\Feature;

use App\Models\OfficialReport;
use App\Models\ReportApproval;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class ReportApprovalTest extends TestCase
{
    use RefreshDatabase;

    private function account(string $role, string $username, string $status = 'approved'): User
    {
        return User::forceCreate([
            'name' => 'Akun '.$username,
            'username' => $username,
            'email' => $username.'@example.test',
            'role' => $role,
            'status' => $status,
            'password' => 'Password12345',
            'must_change_password' => false,
        ]);
    }

    private function report(User $issuer): OfficialReport
    {
        return OfficialReport::create([
            'report_number' => 'NWR-TEST-'.strtoupper(substr(bin2hex(random_bytes(8)), 0, 12)),
            'report_hash' => hash('sha256', 'laporan-uji-'.bin2hex(random_bytes(16))),
            'filters' => [],
            'summary' => ['total' => 1],
            'issued_by_user_id' => $issuer->id,
            'issued_at' => now(),
            'status' => 'pending_approval',
        ]);
    }

    public function test_guru_bk_must_approve_before_principal_and_both_approvals_are_audited(): void
    {
        $issuer = $this->account('admin', 'issuer-approval');
        $counselor = $this->account('guru_bk', 'bk-approval');
        $counselor->staffProfile()->create(['employment_status' => 'active']);
        $principal = $this->account('principal', 'principal-approval');
        $report = $this->report($issuer);

        $this->actingAs($principal)
            ->post(route('reports.approvals.store', $report))
            ->assertConflict();

        $this->assertDatabaseCount('report_approvals', 0);

        $this->actingAs($counselor)
            ->post(route('reports.approvals.store', $report))
            ->assertRedirect();

        $this->assertDatabaseHas('official_reports', [
            'id' => $report->id,
            'status' => 'awaiting_principal',
        ]);

        $this->actingAs($principal)
            ->post(route('reports.approvals.store', $report))
            ->assertRedirect();

        $this->assertDatabaseHas('official_reports', [
            'id' => $report->id,
            'status' => 'approved',
        ]);
        $this->assertDatabaseCount('report_approvals', 2);
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $counselor->id,
            'event' => 'official_report.approved',
            'subject_id' => $report->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $principal->id,
            'event' => 'official_report.approved',
            'subject_id' => $report->id,
        ]);
    }

    public function test_inactive_counselor_and_unapproved_accounts_cannot_approve(): void
    {
        $issuer = $this->account('admin', 'issuer-approval-denied');
        $inactive = $this->account('guru_bk', 'bk-approval-inactive');
        $inactive->staffProfile()->create(['employment_status' => 'inactive']);
        $pending = $this->account('principal', 'principal-approval-pending', 'pending');
        $report = $this->report($issuer);

        $this->actingAs($inactive)
            ->post(route('reports.approvals.store', $report))
            ->assertForbidden();

        $this->actingAs($pending)
            ->post(route('reports.approvals.store', $report))
            ->assertUnauthorized();

        $this->assertDatabaseCount('report_approvals', 0);
        $this->assertDatabaseHas('official_reports', [
            'id' => $report->id,
            'status' => 'pending_approval',
        ]);
    }

    public function test_duplicate_approval_is_rejected_without_changing_final_status(): void
    {
        $issuer = $this->account('admin', 'issuer-approval-duplicate');
        $counselor = $this->account('guru_bk', 'bk-approval-duplicate');
        $counselor->staffProfile()->create(['employment_status' => 'active']);
        $report = $this->report($issuer);

        $this->actingAs($counselor)
            ->post(route('reports.approvals.store', $report))
            ->assertRedirect();

        $this->actingAs($counselor)
            ->post(route('reports.approvals.store', $report))
            ->assertConflict();

        $this->assertDatabaseCount('report_approvals', 1);
        $this->assertDatabaseHas('official_reports', [
            'id' => $report->id,
            'status' => 'awaiting_principal',
        ]);
    }

    public function test_signed_verification_page_matches_persisted_report_and_displays_approvers(): void
    {
        $issuer = $this->account('admin', 'issuer-verify');
        $counselor = $this->account('guru_bk', 'bk-verify');
        $counselor->update(['name' => 'Guru BK Penguji']);
        $counselor->staffProfile()->create(['employment_status' => 'active']);
        $principal = $this->account('principal', 'principal-verify');
        $principal->update(['name' => 'Kepala Sekolah Penguji']);
        $report = $this->report($issuer);
        $report->update(['filters' => ['date_from' => '2026-01-01', 'date_to' => '2026-12-31']]);

        $this->actingAs($counselor)->post(route('reports.approvals.store', $report))->assertRedirect();
        $this->actingAs($principal)->post(route('reports.approvals.store', $report))->assertRedirect();

        $url = URL::signedRoute('reports.verify', [
            'hash' => $report->report_hash,
            'date_from' => '2026-01-01',
            'date_to' => '2026-12-31',
            'issued_at' => $report->fresh()->issued_at->timestamp,
        ]);

        $this->get($url)
            ->assertOk()
            ->assertSee('LAPORAN DISETUJUI')
            ->assertSee('Guru BK Penguji')
            ->assertSee('Kepala Sekolah Penguji')
            ->assertSee($report->report_number)
            ->assertSee($report->report_hash);
    }

    public function test_signed_verification_rejects_metadata_that_does_not_match_report_record(): void
    {
        $issuer = $this->account('admin', 'issuer-verify-mismatch');
        $report = $this->report($issuer);

        $url = URL::signedRoute('reports.verify', [
            'hash' => $report->report_hash,
            'issued_at' => $report->issued_at->timestamp + 60,
        ]);

        $this->get($url)->assertNotFound();
    }


    public function test_final_official_pdf_contains_digital_approvals_and_verification_qr(): void
    {
        $issuer = $this->account('admin', 'issuer-final-pdf');
        $counselor = $this->account('guru_bk', 'bk-final-pdf');
        $counselor->update(['name' => 'Guru BK Penanda Tangan']);
        $counselor->staffProfile()->create(['employment_status' => 'active']);
        $principal = $this->account('principal', 'principal-final-pdf');
        $principal->update(['name' => 'Kepala Sekolah Penanda Tangan']);
        $report = $this->report($issuer);
        $report->update(['summary' => ['total' => 1, 'violation_records' => 1, 'verified_violation_points' => 12]]);

        $this->actingAs($counselor)
            ->post(route('reports.approvals.store', $report))
            ->assertRedirect();
        $this->actingAs($principal)
            ->post(route('reports.approvals.store', $report))
            ->assertRedirect();

        $pdf = $this->actingAs($principal)
            ->get(route('admin.reports.download', $report->fresh()));

        $pdf->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-1.4', $pdf->getContent());
        foreach ([
            'DISETUJUI LENGKAP',
            'Guru BK Penanda Tangan',
            'Kepala Sekolah Penanda Tangan',
            'SCAN UNTUK VERIFIKASI',
            '/v/' . $report->report_hash,
            'Hash SHA-256 data laporan: ' . $report->report_hash,
            'Pelanggaran terverifikasi pada periode: 1',
            'Total poin pelanggaran terverifikasi pada periode: 12',
        ] as $expected) {
            $this->assertStringContainsString($expected, $pdf->getContent());
        }

        $this->assertStringNotContainsString('( ................................ )', $pdf->getContent());

        if (env('NAWARA_PDF_ARTIFACTS')) {
            $directory = storage_path('app/ci-pdf-samples');
            if (! is_dir($directory)) {
                mkdir($directory, 0775, true);
            }

            file_put_contents($directory.'/03-rekap-resmi-disetujui.pdf', $pdf->getContent());
        }
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $principal->id,
            'event' => 'report.official_pdf_downloaded',
            'subject_id' => $report->id,
        ]);
    }

    public function test_principal_has_separate_approval_inbox_and_can_download_final_pdf(): void
    {
        $issuer = $this->account('admin', 'issuer-principal-inbox');
        $counselor = $this->account('guru_bk', 'bk-principal-inbox');
        $counselor->staffProfile()->create(['employment_status' => 'active']);
        $principal = $this->account('principal', 'principal-inbox');
        $report = $this->report($issuer);

        $this->actingAs($counselor)
            ->post(route('reports.approvals.store', $report))
            ->assertRedirect();

        $this->actingAs($principal)
            ->get(route('reports.approvals.index'))
            ->assertOk()
            ->assertSee($report->report_number);

        $this->actingAs($principal)
            ->get(route('admin.reports.index'))
            ->assertForbidden();

        $this->actingAs($principal)
            ->post(route('reports.approvals.store', $report))
            ->assertRedirect();

        $pdf = $this->actingAs($principal)
            ->get(route('admin.reports.download', $report->fresh()));

        $pdf->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString('Guru BK', $pdf->getContent());
        $this->assertStringContainsString('Kepala Sekolah', $pdf->getContent());
        $this->assertStringContainsString('/v/' . $report->report_hash, $pdf->getContent());
    }

    public function test_report_hash_is_exactly_sixty_four_lowercase_sha256_characters_and_verification_page_exposes_full_fingerprint(): void
    {
        $issuer = $this->account('admin', 'issuer-hash-format');
        $report = $this->report($issuer);

        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $report->report_hash);

        $this->get(route('reports.verify.public', $report->report_hash))
            ->assertOk()
            ->assertSee($report->report_hash)
            ->assertSee('SHA-256');
    }

    public function test_official_aggregate_pdf_download_is_private_audited_and_role_restricted(): void
    {
        $issuer = $this->account('admin', 'issuer-download-security');
        $report = $this->report($issuer);
        $counselor = $this->account('guru_bk', 'bk-download-security');
        $principal = $this->account('principal', 'principal-download-security');
        foreach ([[$counselor, 'guru_bk'], [$principal, 'principal']] as [$signer, $role]) {
            ReportApproval::create([
                'official_report_id' => $report->id,
                'signer_user_id' => $signer->id,
                'signer_role' => $role,
                'report_hash' => $report->report_hash,
                'signed_at' => now(),
                'ip_address' => '127.0.0.1',
                'user_agent' => 'test',
            ]);
        }
        $report->update(['status' => 'approved']);

        $student = $this->account('student', 'student-download-security');
        $this->actingAs($student)
            ->get(route('admin.reports.download', $report))
            ->assertForbidden();

        $inactiveCounselor = $this->account('guru_bk', 'inactive-download-security');
        $inactiveCounselor->staffProfile()->create(['employment_status' => 'inactive']);
        $this->actingAs($inactiveCounselor)
            ->get(route('admin.reports.download', $report))
            ->assertForbidden();

        $download = $this->actingAs($issuer)
            ->get(route('admin.reports.download', $report));

        $download->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('pragma', 'no-cache')
            ->assertHeader('x-content-type-options', 'nosniff');
        $this->assertStringContainsString('private', $download->headers->get('cache-control'));
        $this->assertStringContainsString('no-store', $download->headers->get('cache-control'));
        $this->assertStringContainsString('no-cache', $download->headers->get('cache-control'));

        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $issuer->id,
            'event' => 'report.official_pdf_downloaded',
            'subject_id' => $report->id,
        ]);
        $this->assertDatabaseCount('audit_logs', 1);
    }

    public function test_official_aggregate_pdf_is_blocked_until_both_approvals_are_complete(): void
    {
        $issuer = $this->account('admin', 'issuer-download-pending');
        $report = $this->report($issuer);

        $this->actingAs($issuer)
            ->get(route('admin.reports.download', $report))
            ->assertForbidden();

        $this->assertDatabaseHas('official_reports', [
            'id' => $report->id,
            'status' => 'pending_approval',
        ]);
    }

    public function test_public_qr_verification_route_uses_persisted_report_record(): void
    {
        $issuer = $this->account('admin', 'issuer-public-verify');
        $report = $this->report($issuer);

        $this->get(route('reports.verify.public', $report->report_hash))
            ->assertOk()
            ->assertSee($report->report_number)
            ->assertSee($report->report_hash)
            ->assertSee('LAPORAN BELUM DISETUJUI LENGKAP');
    }


    public function test_admin_cannot_approve_official_reports_even_when_admin_is_report_issuer(): void
    {
        $admin = $this->account('admin', 'admin-approval-forbidden');
        $report = $this->report($admin);

        $this->actingAs($admin)
            ->post(route('reports.approvals.store', $report))
            ->assertForbidden();

        $this->assertDatabaseCount('report_approvals', 0);
        $this->assertDatabaseHas('official_reports', [
            'id' => $report->id,
            'status' => 'pending_approval',
        ]);
    }
    public function test_approval_must_match_current_report_hash_for_download_and_public_verification(): void
    {
        $issuer = $this->account('admin', 'issuer-hash-binding');
        $counselor = $this->account('guru_bk', 'bk-hash-binding');
        $counselor->staffProfile()->create(['employment_status' => 'active']);
        $principal = $this->account('principal', 'principal-hash-binding');
        $report = $this->report($issuer);

        $this->actingAs($counselor)
            ->post(route('reports.approvals.store', $report))
            ->assertRedirect();
        $this->actingAs($principal)
            ->post(route('reports.approvals.store', $report))
            ->assertRedirect();

        $report->update(['report_hash' => hash('sha256', 'snapshot-yang-berubah')]);

        $this->actingAs($principal)
            ->get(route('admin.reports.download', $report->fresh()))
            ->assertForbidden();

        $this->get(route('reports.verify.public', $report->fresh()->report_hash))
            ->assertOk()
            ->assertSee('LAPORAN BELUM DISETUJUI LENGKAP')
            ->assertDontSee('Guru BK Penguji')
            ->assertSee('Belum ada persetujuan tercatat.');
    }

}
