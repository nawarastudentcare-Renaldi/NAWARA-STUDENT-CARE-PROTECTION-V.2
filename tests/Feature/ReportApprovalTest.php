<?php

namespace Tests\Feature;

use App\Models\OfficialReport;
use App\Models\ReportApproval;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
            ->assertSessionHasErrors();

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
            ->assertForbidden();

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
}
