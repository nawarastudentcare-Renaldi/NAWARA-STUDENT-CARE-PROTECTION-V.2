<?php

namespace App\\Http\\Controllers;

use App\\Models\\AuditLog;
use App\\Models\\OfficialReport;
use App\\Models\\ReportApproval;
use Illuminate\\Http\\RedirectResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;

class ReportApprovalController extends Controller
{
    public function approve(Request $request, OfficialReport $officialReport): RedirectResponse
    {
        $user = $request->user();

        abort_unless($user && $user->status === 'approved', 403);
        abort_unless(in_array($user->role, ['guru_bk', 'principal'], true), 403);

        if ($user->role === 'guru_bk') {
            abort_unless(
                $user->staffProfile()
                    ->where('employment_status', 'active')
                    ->exists(),
                403
            );
        }

        DB::transaction(function () use ($request, $user, $officialReport): void {
            $report = OfficialReport::query()
                ->lockForUpdate()
                ->findOrFail($officialReport->getKey());

            $existingApproval = ReportApproval::query()
                ->where('official_report_id', $report->id)
                ->where('signer_role', $user->role)
                ->exists();

            abort_if($existingApproval, 409, 'Persetujuan untuk jabatan ini sudah tercatat.');

            if ($user->role === 'guru_bk') {
                abort_unless($report->status === 'pending_approval', 409);
                $nextStatus = 'awaiting_principal';
            } else {
                abort_unless($report->status === 'awaiting_principal', 409);
                $counselorApproved = ReportApproval::query()
                    ->where('official_report_id', $report->id)
                    ->where('signer_role', 'guru_bk')
                    ->where('report_hash', $report->report_hash)
                    ->exists();

                abort_unless($counselorApproved, 409);
                $nextStatus = 'approved';
            }

            ReportApproval::create([
                'official_report_id' => $report->id,
                'signer_user_id' => $user->id,
                'signer_role' => $user->role,
                'report_hash' => $report->report_hash,
                'signed_at' => now(),
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 2000),
            ]);

            $previousStatus = $report->status;
            $report->update(['status' => $nextStatus]);

            AuditLog::create([
                'actor_user_id' => $user->id,
                'event' => 'official_report.approved',
                'subject_type' => OfficialReport::class,
                'subject_id' => $report->id,
                'old_values' => ['status' => $previousStatus],
                'new_values' => [
                    'status' => $nextStatus,
                    'signer_role' => $user->role,
                    'report_hash' => $report->report_hash,
                ],
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 2000),
                'created_at' => now(),
            ]);
        });

        return back()->with('success', 'Persetujuan laporan berhasil dicatat.');
    }
}
