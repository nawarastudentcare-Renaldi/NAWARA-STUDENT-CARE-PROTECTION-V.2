<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ConsultationRequest;
use App\Models\AntiBullyingDeclarationVersion;
use App\Models\AuditLog;
use App\Models\FormalComplaint;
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

        $violations = StudentViolation::query()->where('status', 'active')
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
            'active_violation_points' => (int) (clone $violations)->sum('points'),
            'active_suspensions' => (clone $suspensions)->whereDate('starts_on', '<=', now()->toDateString())->whereDate('ends_on', '>=', now()->toDateString())->count(),
        ];
    }

    private function authorizeReportAccess(Request $request): void
    {
        $user = $request->user();
        abort_unless($user && $user->status === 'approved', 403);

        if ($user->role === 'admin') {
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

        return view('admin.reports.index', compact('filters', 'summary'));
    }


    public function print(Request $request)
    {
        $this->authorizeReportAccess($request);
        $filters = $this->filters($request);
        $summary = $this->summary($filters);
        $issuedAt = now();

        AuditLog::create([
            'actor_user_id' => $request->user()->id,
            'event' => 'report.aggregate_pdf_downloaded',
            'subject_type' => FormalComplaint::class,
            'subject_id' => null,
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
        $reportHash = hash('sha256', json_encode(['filters' => $filters, 'summary' => $summary, 'issued_at' => $issuedAt->toIso8601String()], JSON_THROW_ON_ERROR));
        $verificationUrl = URL::signedRoute('reports.verify', ['hash' => $reportHash, 'date_from' => $filters['date_from'] ?? null, 'date_to' => $filters['date_to'] ?? null, 'issued_at' => $issuedAt->timestamp]);
        $reportNumber = 'NWR-' . strtoupper(substr($reportHash, 0, 12));
        $lines = [
            'Nomor dokumen: ' . $reportNumber,
            'Periode laporan: ' . ($filters['date_from'] ?? 'Semua tanggal') . ' s.d. ' . ($filters['date_to'] ?? 'Semua tanggal'),
            'Tanggal diterbitkan: ' . $issuedAt->format('d-m-Y H:i:s'),
            '', 'RINGKASAN UTAMA',
            'Pengaduan formal: ' . $summary['complaint_total'],
            'Konsultasi BK: ' . $summary['consultation_total'],
            'Ruang Cerita (jumlah percakapan): ' . $summary['story_total'],
            'Murid yang menyatakan Deklarasi Anti-Bullying: ' . $summary['declaration_participants'],
            'Skorsing yang sedang berlangsung: ' . $summary['active_suspensions'],
            'Catatan pelanggaran aktif pada periode: ' . $summary['violation_records'],
            'Total poin pelanggaran aktif pada periode: ' . $summary['active_violation_points'],
            '', 'RINCIAN STATUS PENGADUAN FORMAL',
        ];
        foreach ($summary['complaint_statuses'] as $status => $total) { $lines[] = str_replace('_', ' ', ucfirst($status)) . ': ' . $total; }
        $lines[] = ''; $lines[] = 'RINCIAN STATUS KONSULTASI BK';
        foreach ($summary['consultation_statuses'] as $status => $total) { $lines[] = ucfirst($status) . ': ' . $total; }
        $lines[] = ''; $lines[] = 'RINCIAN STATUS RUANG CERITA';
        foreach ($summary['story_statuses'] as $status => $total) { $lines[] = str_replace('_', ' ', ucfirst($status)) . ': ' . $total; }
        $lines[] = '';
        $lines[] = 'CATATAN PRIVASI: Dokumen ini hanya berisi rekapitulasi agregat. Identitas murid, isi cerita, uraian kasus, bukti, dan catatan internal tidak disertakan.';
        $lines[] = ''; $lines[] = 'VERIFIKASI DOKUMEN';
        $lines[] = 'Periksa keaslian dokumen melalui tautan verifikasi resmi NAWARA:';
        $lines[] = $verificationUrl;
        $lines[] = 'Sidik digital data rekapitulasi (SHA-256): ' . $reportHash;
        return response(\App\Support\NawaraPdfReport::render($lines, false, 'LAPORAN & REKAPITULASI', 'DOKUMEN INTERNAL - REKAPITULASI AGREGAT'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="nawara-laporan-rekapitulasi-' . $issuedAt->format('Ymd-His') . '.pdf"',
            'Cache-Control' => 'private, no-store, no-cache, must-revalidate', 'Pragma' => 'no-cache', 'Expires' => '0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function verify(Request $request, string $hash): View
    {
        abort_unless(preg_match('/^[a-f0-9]{64}$/', $hash) === 1, 404);
        return view('reports.verify', ['reportNumber' => 'NWR-' . strtoupper(substr($hash, 0, 12)), 'issuedAt' => $request->query('issued_at') ? now()->setTimestamp((int) $request->query('issued_at')) : null, 'dateFrom' => $request->query('date_from'), 'dateTo' => $request->query('date_to'), 'fingerprint' => $hash]);
    }

    public function export(Request $request): StreamedResponse
    {
        $this->authorizeReportAccess($request);
        $filters = $this->filters($request);
        $summary = $this->summary($filters);
        $issuedAt = now();

        AuditLog::create([
            'actor_user_id' => $request->user()->id,
            'event' => 'report.aggregate_csv_downloaded',
            'subject_type' => FormalComplaint::class,
            'subject_id' => null,
            'old_values' => [],
            'new_values' => [
                'format' => 'csv',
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

        return response()->streamDownload(function () use ($summary, $filters) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Laporan & Rekapitulasi NAWARA', 'Jumlah / Keterangan'], ';');
            fputcsv($out, ['Periode mulai', $filters['date_from'] ?? 'Semua tanggal'], ';');
            fputcsv($out, ['Periode akhir', $filters['date_to'] ?? 'Semua tanggal'], ';');
            fputcsv($out, ['Tanggal ekspor', now()->format('d-m-Y H:i:s')], ';');
            fputcsv($out, ['Pengaduan formal', $summary['complaint_total']], ';');
            foreach ($summary['complaint_statuses'] as $status => $total) {
                fputcsv($out, ['  Status pengaduan - ' . str_replace('_', ' ', ucfirst($status)), $total], ';');
            }
            fputcsv($out, ['Konsultasi BK', $summary['consultation_total']], ';');
            foreach ($summary['consultation_statuses'] as $status => $total) {
                fputcsv($out, ['  Status konsultasi - ' . ucfirst($status), $total], ';');
            }
            fputcsv($out, ['Ruang Cerita (jumlah percakapan)', $summary['story_total']], ';');
            foreach ($summary['story_statuses'] as $status => $total) {
                fputcsv($out, ['  Status Ruang Cerita - ' . str_replace('_', ' ', ucfirst($status)), $total], ';');
            }
            fputcsv($out, ['Murid yang menyatakan Deklarasi Anti-Bullying', $summary['declaration_participants']], ';');
            fputcsv($out, ['Catatan pelanggaran aktif pada periode', $summary['violation_records']], ';');
            fputcsv($out, ['Total poin pelanggaran aktif pada periode', $summary['active_violation_points']], ';');
            fputcsv($out, ['Skorsing yang sedang berlangsung saat ekspor', $summary['active_suspensions']], ';');
            fputcsv($out, [], ';');
            fputcsv($out, ['Catatan privasi', 'Ekspor hanya berisi rekapitulasi. Isi cerita, identitas anonim, uraian kasus, identitas murid, dan catatan internal tidak disertakan.'], ';');
            fclose($out);
        }, 'laporan-ringkasan-nawara-' . now()->format('Ymd-His') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
