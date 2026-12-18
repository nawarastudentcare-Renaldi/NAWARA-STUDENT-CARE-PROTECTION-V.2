<?php

namespace App\\Http\\Controllers;

use App\\Models\\AuditLog;
use App\\Models\\OfficialReport;
use App\\Models\\ReportApproval;
use Illuminate\\Http\\RedirectResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Validation\\ValidationException;

class ReportApprovalController extends Controller
{
    public function approve(Request $request, OfficialReport $officialReport): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user && $user->status === 'approved', 403);

        $role = $user->role;
        abort_unless(in_array($role, ['guru_bk', 'principal'], true), 403);

        if ($role === 'guru_bk') {
            abort_unless(
                $user->staffProfile()->where('employment_status', 'active')->exists(),
                403
            );
        }

        DB::transaction(function () use ($request, $user, $role, $officialReport): void {
            $report = OfficialReport::query()->lockForUpdate()->findOrFail($officialReport->id);

            if (! in_array($report->status, ['pending_approval', 'awaiting_principal'], true)) {
                throw ValidationException::withMessages([
                    'report' => 'Laporan ini tidak lagi menerima persetujuan.',
                ]);
            }

            $counselorApproval = $report->approvals()
                ->where('signer_role', 'guru_bk')
                ->first();

            if ($role === 'guru_bk') {
                if ($counselorApproval || $report->approvals()->exists()) {
                    throw ValidationException::withMessages([
                        'report' => 'Persetujuan Guru BK sudah tercatat atau tahap persetujuan telah berubah.',
                    ]);
                }

                $nextStatus = 'awaiting_principal';
            } else {
                if (! $counselorApproval || $report->status !== 'awaiting_principal') {
                    throw ValidationException::withMessages([
                        'report' => 'Laporan harus disetujui Guru BK sebelum disahkan Kepala Sekolah.',
                    ]);
                }

                $nextStatus = 'approved';
            }

            ReportApproval::create([
                'official_report_id' => $report->id,
                'signer_user_id' => $user->id,
                'signer_role' => $role,
                'report_hash' => $report->report_hash,
                'signed_at' => now(),
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 1000),
            ]);

            $report->forceFill(['status' => $nextStatus])->save();

            AuditLog::create([
                'actor_user_id' => $user->id,
                'event' => 'report.official_approval_recorded',
                'subject_type' => OfficialReport::class,
                'subject_id' => $report->id,
                'old_values' => ['status' => $role === 'guru_bk' ? 'pending_approval' : 'awaiting_principal'],
                'new_values' => [
                    'status' => $nextStatus,
                    'signer_role' => $role,
                    'report_hash' => $report->report_hash,
                    'signed_at' => now()->toIso8601String(),
                ],
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 1000),
                'created_at' => now(),
            ]);
        });

        return back()->with('status', 'Persetujuan digital berhasil dicatat.');
    }
}
