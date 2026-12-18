<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ConsultationRequest;
use App\Models\AntiBullyingDeclarationVersion;
use App\Models\AuditLog;
use App\Models\FormalComplaint;
use App\Models\OfficialReport;
use App\Models\StoryConversation;
use App\Models\StudentSuspension;
use App\Models\StudentViolation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    private function filters(Request $request): array
    {
        return $request->validate([
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
        ]);
    }

    private function summary(array $filters): array
    {
        $apply = fn ($query) => $query
            ->when($filters['date_from'] ?? null, fn ($q, $date) => $q->whereDate('created_at', '>=', $date))
            ->when($filters['date_to'] ?? null, fn ($q, $date) => $q->whereDate('created_at', '<=', $date));

        $complaints = FormalComplaint::query();
        $apply($complaints);
        $complaintStatuses = (clone $complaints)->select('status', DB::raw('COUNT(*) as total'))->groupBy('status')->pluck('total', 'status')->all();

        $consultations = ConsultationRequest::query();
        $apply($consultations);
        $consultationStatuses = (clone $consultations)->select('status', DB::raw('COUNT(*) as total'))->groupBy('status')->pluck('total', 'status')->all();

        $stories = StoryConversation::query();
        $apply($stories);
        $storyStatuses = (clone $stories)->select('status', DB::raw('COUNT(*) as total'))->groupBy('status')->pluck('total', 'status')->all();

        $violations = StudentViolation::query()->where('status', 'verified')
            ->when($filters['date_from'] ?? null, fn ($q, $date) => $q->whereDate('incident_date', '>=', $date))
            ->when($filters['date_to'] ?? null, fn ($q, $date) => $q->whereDate('incident_date', '<=', $date));

        // This metric describes suspensions active today, not suspensions created inside the selected report period.
        $suspensions = StudentSuspension::query()->where('status', 'active');

        return [
            'complaint_total' => (clone $complaints)->count(),
            'complaint_statuses' => $complaintStatuses,
            'consultation_total' => (clone $consultations)->count(),
            'consultation_statuses' => $consultationStatuses,
            'story_total' => (clone $stories)->count(),
            'story_statuses' => $storyStatuses,
            'declaration_participants' => DB::table('anti_bullying_declarations')
                ->where('declaration_version', AntiBullyingDeclarationVersion::query()->where('status', 'published')->latest('published_at')->value('version'))
                ->distinct('user_id')->count('user_id'),
            'violation_records' => (clone $violations)->count(),
            'verified_violation_points' => (int) (clone $violations)->sum('points'),
            'active_suspensions' => (clone $suspensions)->whereDate('starts_on', '<=', now()->toDateString())->whereDate('ends_on', '>=', now()->toDateString())->count(),
        ];
    }

    private function authorizeReportAccess(Request $request): void
    {
        $user = $request->user();
        abort_unless($user && $user->status === 'approved', 403);

        if (in_array($user->role, ['admin', 'principal'], true)) {
            return;
        }

        abort_unless(
            $user->role === 'guru_bk'
                && $user->staffProfile()->where('employment_status', 'active')->exists(),
            403
        );
    }

    public function index(Request $request): View
    {
        $this->authorizeReportAccess($request);
        $filters = $this->filters($request);
        $summary = $this->summary($filters);

        $officialReports = OfficialReport::query()
            ->where('status', '!=', 'issued')
            ->with(['issuer', 'approvals.signer'])
            ->latest('issued_at')
            ->paginate(15);

        return view('admin.reports.index', compact('filters', 'summary', 'officialReports'));
    }


    public function approvalIndex(Request $request): View
    {
        $user = $request->user();
        abort_unless($user && $user->status === 'approved', 401);
        abort_unless($user->role === 'principal', 403);

        $officialReports = OfficialReport::query()
            ->whereIn('status', ['awaiting_principal', 'approved'])
            ->with(['issuer', 'approvals.signer'])
            ->latest('issued_at')
            ->paginate(20);

        return view('admin.reports.approvals', compact('officialReports'));
    }

    public function print(Request $request)
    {
        $this->authorizeReportAccess($request);
        $filters = $this->filters($request);
        $summary = $this->summary($filters);
        $issuedAt = now();

        // Include a per-document nonce so two identical reports generated in
        // the same second still receive distinct immutable verification records.
        $reportHash = hash('sha256', json_encode([
            'filters' => $filters,
            'summary' => $summary,
            'issued_at' => $issuedAt->toIso8601String(),
            'document_nonce' => bin2hex(random_bytes(16)),
        ], JSON_THROW_ON_ERROR));
        $verificationUrl = URL::to('/v/' . $reportHash);
        $reportNumber = 'NWR-' . strtoupper(substr($reportHash, 0, 12));

        // Each generated PDF becomes a distinct official record that can enter
        // the two-stage approval workflow; the original snapshot is immutable.
        $officialReport = OfficialReport::create([
            'report_number' => $reportNumber,
            'report_hash' => $reportHash,
            'filters' => $filters,
            'summary' => $summary,
            'issued_by_user_id' => $request->user()->id,
            'issued_at' => $issuedAt,
            'status' => 'pending_approval',
        ]);

        $lines = [
            'Nomor dokumen: ' . $reportNumber,
            'Periode laporan: ' . ($filters['date_from'] ?? 'Semua tanggal') . ' s.d. ' . ($filters['date_to'] ?? 'Semua tanggal'),
            'Tanggal diterbitkan: ' . $issuedAt->format('d-m-Y H:i:s'),
            'Status pengesahan: Menunggu persetujuan Guru BK dan Kepala Sekolah',
            '', 'RINGKASAN UTAMA',
            'Pengaduan formal: ' . $summary['complaint_total'],
            'Konsultasi BK: ' . $summary['consultation_total'],
            'Ruang Cerita (jumlah percakapan): ' . $summary['story_total'],
            'Murid yang menyatakan Deklarasi Anti-Bullying: ' . $summary['declaration_participants'],
            'Skorsing yang sedang berlangsung: ' . $summary['active_suspensions'],
            'Pelanggaran terverifikasi pada periode: ' . $summary['violation_records'],
            'Total poin pelanggaran terverifikasi pada periode: ' . $summary['verified_violation_points'],
            '', 'RINCIAN STATUS PENGADUAN FORMAL',
        ];
        if ($summary['complaint_statuses'] === []) {
            $lines[] = 'Tidak ada pengaduan pada periode ini.';
        } else {
            foreach ($summary['complaint_statuses'] as $status => $total) {
                $lines[] = str_replace('_', ' ', ucfirst($status)) . ': ' . $total;
            }
        }
        $lines[] = ''; $lines[] = 'RINCIAN STATUS KONSULTASI BK';
        if ($summary['consultation_statuses'] === []) {
            $lines[] = 'Tidak ada konsultasi BK pada periode ini.';
        } else {
            foreach ($summary['consultation_statuses'] as $status => $total) {
                $lines[] = ucfirst($status) . ': ' . $total;
            }
        }
        $lines[] = ''; $lines[] = 'RINCIAN STATUS RUANG CERITA';
        if ($summary['story_statuses'] === []) {
            $lines[] = 'Tidak ada percakapan Ruang Cerita pada periode ini.';
        } else {
            foreach ($summary['story_statuses'] as $status => $total) {
                $lines[] = str_replace('_', ' ', ucfirst($status)) . ': ' . $total;
            }
        }
        $lines[] = '';
        $lines[] = 'CATATAN PRIVASI: Dokumen ini hanya berisi rekapitulasi agregat. Identitas murid, isi cerita, uraian kasus, bukti, dan catatan internal tidak disertakan.';
        $lines[] = ''; $lines[] = 'VERIFIKASI DOKUMEN';
        $lines[] = 'Periksa keaslian dokumen melalui tautan verifikasi resmi NAWARA:';
        $lines[] = $verificationUrl;
        $lines[] = 'Hash SHA-256 data laporan: ' . $reportHash;
        $lines[] = 'Hash ini memverifikasi snapshot data laporan, bukan byte PDF setelah diunduh.';
        $pdf = \App\Support\NawaraPdfReport::render($lines, false, 'LAPORAN & REKAPITULASI', 'DOKUMEN INTERNAL - REKAPITULASI AGREGAT', $verificationUrl);

        AuditLog::create([
            'actor_user_id' => $request->user()->id,
            'event' => 'report.aggregate_pdf_downloaded',
            'subject_type' => OfficialReport::class,
            'subject_id' => $officialReport->id,
            'old_values' => [],
            'new_values' => [
                'format' => 'pdf',
                'report_type' => 'aggregate_school_summary',
                'date_from' => $filters['date_from'] ?? null,
                'date_to' => $filters['date_to'] ?? null,
                'complaint_total' => $summary['complaint_total'],
                'actor_role' => $request->user()->role,
                'contains_student_identity' => false,
            ],
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 1000),
            'created_at' => $issuedAt,
        ]);
        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="nawara-laporan-rekapitulasi-' . $issuedAt->format('Ymd-His') . '.pdf"',
            'Cache-Control' => 'private, no-store, no-cache, must-revalidate', 'Pragma' => 'no-cache', 'Expires' => '0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function downloadOfficial(Request $request, OfficialReport $officialReport)
    {
        $user = $request->user();
        abort_unless($user && $user->status === 'approved', 401);

        if ($user->role === 'guru_bk') {
            abort_unless($user->staffProfile()->where('employment_status', 'active')->exists(), 403);
        } else {
            abort_unless(in_array($user->role, ['admin', 'principal'], true), 403);
        }

        $report = OfficialReport::query()
            ->with(['issuer', 'approvals.signer'])
            ->findOrFail($officialReport->getKey());

        $verificationUrl = URL::to('/v/' . $report->report_hash);

        if (($report->summary['report_type'] ?? null) === 'student_discipline') {
            abort_unless(in_array($user->role, ['admin', 'guru_bk'], true), 403);

            if ($user->role === 'admin') {
                $designatedAdminId = \App\Models\StoryIdentitySetting::query()->whereKey(1)->value('authorized_admin_user_id');
                $isDesignatedAdmin = $designatedAdminId !== null
                    && (int) $designatedAdminId === (int) $user->id;

                if (! $isDesignatedAdmin) {
                    $activeCounselorExists = \App\Models\StaffProfile::query()
                        ->where('employment_status', 'active')
                        ->whereHas('user', fn ($query) => $query
                            ->where('role', 'guru_bk')
                            ->where('status', 'approved'))
                        ->exists();

                    abort_unless(
                        ! $activeCounselorExists,
                        403,
                        'Admin hanya dapat mengakses PDF pembinaan sebagai pengganti Guru BK ketika tidak ada Guru BK aktif.'
                    );
                }
            }

            $pdf = \App\Support\StudentDisciplinePdfReport::render($report, $verificationUrl);
            AuditLog::create([
                'actor_user_id' => $user->id,
                'event' => 'student.red_category_pdf_downloaded',
                'subject_type' => OfficialReport::class,
                'subject_id' => $report->id,
                'old_values' => [],
                'new_values' => [
                    'report_number' => $report->report_number,
                    'student_id' => $report->filters['student_id'] ?? null,
                    'total_points' => $report->summary['total_points'] ?? 0,
                    'format' => 'pdf',
                    'redownload' => true,
                ],
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 1000),
                'created_at' => now(),
            ]);

            $safeNis = preg_replace('/[^A-Za-z0-9_-]/', '-', (string) ($report->summary['student']['nis'] ?? 'murid')) ?: 'murid';

            return response($pdf, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="NAWARA-pembinaan-merah-' . $safeNis . '.pdf"',
                'Cache-Control' => 'private, no-store, no-cache, must-revalidate',
                'Pragma' => 'no-cache',
                'Expires' => '0',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        // Require both approvals to attest to the exact report fingerprint being downloaded.
        $matchingApprovals = $report->approvals->filter(fn ($approval) => hash_equals((string) $report->report_hash, (string) $approval->report_hash));
        $approvalByRole = $matchingApprovals->keyBy('signer_role');
        abort_unless(
            $report->status === 'approved'
                && $approvalByRole->has('guru_bk')
                && $approvalByRole->has('principal'),
            403,
            'PDF resmi hanya tersedia setelah persetujuan Guru BK dan Kepala Sekolah lengkap untuk hash laporan yang sama.'
        );
        $lines = [
            'Nomor dokumen: ' . $report->report_number,
            'Diterbitkan oleh: ' . ($report->issuer?->name ?? 'Akun tidak tersedia'),
            'Tanggal diterbitkan: ' . $report->issued_at?->format('d-m-Y H:i:s'),
            'Periode laporan: ' . ($report->filters['date_from'] ?? 'Semua tanggal') . ' s.d. ' . ($report->filters['date_to'] ?? 'Semua tanggal'),
            'Status pengesahan: ' . match ($report->status) {
                'approved' => 'DISETUJUI LENGKAP',
                'awaiting_principal' => 'MENUNGGU PERSETUJUAN KEPALA SEKOLAH',
                default => 'MENUNGGU PERSETUJUAN GURU BK',
            },
            '',
            'PENGESAHAN DIGITAL',
            'Persetujuan dilakukan melalui akun resmi masing-masing pejabat. Tidak menggunakan gambar tanda tangan atau coretan manual.',
        ];

        foreach ([
            'guru_bk' => 'Guru Bimbingan dan Konseling',
            'principal' => 'Kepala Sekolah',
        ] as $role => $label) {
            $approval = $approvalByRole->get($role);

            $lines[] = $label . ': ' . ($approval
                ? ($approval->signer?->name ?? 'Akun tidak tersedia') . ' — DISETUJUI'
                : 'Belum disetujui');
            if ($approval) {
                $lines[] = 'Waktu persetujuan: ' . $approval->signed_at?->format('d-m-Y H:i:s');
                $lines[] = 'Jabatan akun: ' . ($role === 'guru_bk' ? 'Guru BK' : 'Kepala Sekolah');
            }
        }

        $summary = $report->summary;
        $lines = array_merge($lines, [
            '',
            'RINGKASAN UTAMA',
            'Pengaduan formal: ' . ($summary['complaint_total'] ?? 0),
            'Konsultasi BK: ' . ($summary['consultation_total'] ?? 0),
            'Ruang Cerita: ' . ($summary['story_total'] ?? 0),
            'Murid yang menyatakan Deklarasi Anti-Bullying: ' . ($summary['declaration_participants'] ?? 0),
            'Skorsing yang sedang berlangsung: ' . ($summary['active_suspensions'] ?? 0),
            'Pelanggaran terverifikasi pada periode: ' . ($summary['violation_records'] ?? 0),
            'Total poin pelanggaran terverifikasi pada periode: ' . ($summary['verified_violation_points'] ?? 0),
            '',
            'CATATAN PRIVASI: Dokumen ini memuat rekapitulasi agregat tanpa identitas murid, isi cerita, uraian pengaduan, bukti, atau catatan internal.',
            '',
            'VERIFIKASI DOKUMEN',
            'Pindai QR Code untuk membuka halaman verifikasi resmi NAWARA.',
            $verificationUrl,
            'Hash SHA-256 data laporan: ' . $report->report_hash,
            'Hash ini memverifikasi snapshot data laporan, bukan byte PDF setelah diunduh.',
        ]);

        $pdf = \App\Support\NawaraPdfReport::render(
            $lines,
            false,
            'LAPORAN & REKAPITULASI',
            'DOKUMEN RESMI - PENGESAHAN DIGITAL',
            $verificationUrl
        );

        AuditLog::create([
            'actor_user_id' => $user->id,
            'event' => 'report.official_pdf_downloaded',
            'subject_type' => OfficialReport::class,
            'subject_id' => $report->id,
            'old_values' => [],
            'new_values' => [
                'report_number' => $report->report_number,
                'status' => $report->status,
                'approval_roles' => $report->approvals->pluck('signer_role')->values()->all(),
                'format' => 'pdf',
            ],
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 1000),
            'created_at' => now(),
        ]);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $report->report_number . '-resmi.pdf"',
            'Cache-Control' => 'private, no-store, no-cache, must-revalidate',
            'Pragma' => 'no-cache',
            'Expires' => '0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function verify(Request $request, string $hash): View
    {
        abort_unless(preg_match('/^[a-f0-9]{64}$/', $hash) === 1, 404);

        $metadata = $request->validate([
            'issued_at' => ['required', 'integer', 'min:1'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
        ]);

        $report = OfficialReport::query()
            ->with(['approvals.signer'])
            ->where('report_hash', $hash)
            ->firstOrFail();

        abort_unless(
            $report->issued_at
                && $report->issued_at->timestamp === (int) $metadata['issued_at']
                && ($report->filters['date_from'] ?? null) === ($metadata['date_from'] ?? null)
                && ($report->filters['date_to'] ?? null) === ($metadata['date_to'] ?? null),
            404
        );

        return $this->verificationView($report);
    }

    public function verifyPublic(Request $request, string $hash): View
    {
        abort_unless(preg_match('/^[a-f0-9]{64}$/', $hash) === 1, 404);

        $report = OfficialReport::query()
            ->with(['approvals.signer'])
            ->where('report_hash', $hash)
            ->firstOrFail();

        return $this->verificationView($report);
    }

    private function verificationView(OfficialReport $report): View
    {
        $report->loadMissing(['approvals.signer']);
        $approvals = $report->approvals
            ->filter(fn ($approval) => hash_equals((string) $report->report_hash, (string) $approval->report_hash))
            ->filter(fn ($approval) => in_array($approval->signer_role, ['guru_bk', 'principal'], true))
            ->values();
        $hasCompleteApproval = $approvals->contains('signer_role', 'guru_bk')
            && $approvals->contains('signer_role', 'principal');

        return view('reports.verify', [
            'report' => $report,
            'reportNumber' => $report->report_number,
            'issuedAt' => $report->issued_at,
            'dateFrom' => $report->filters['date_from'] ?? null,
            'dateTo' => $report->filters['date_to'] ?? null,
            'fingerprint' => $report->report_hash,
            'approvals' => $approvals,
            'hasCompleteApproval' => $hasCompleteApproval,
        ]);
    }

    public function export(Request $request)
    {
        // Legacy export endpoint now delivers the agreed standard PDF format only.
        return $this->print($request);
    }
}
