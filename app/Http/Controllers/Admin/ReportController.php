<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AntiBullyingQuizAttempt;
use App\Models\ConsultationRequest;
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

        // Quiz attempts are reported by completion time, which is the meaningful event date.
        $quiz = AntiBullyingQuizAttempt::query()
            ->when($filters['date_from'] ?? null, fn ($q, $date) => $q->whereDate('completed_at', '>=', $date))
            ->when($filters['date_to'] ?? null, fn ($q, $date) => $q->whereDate('completed_at', '<=', $date));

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
            'quiz_attempts' => (clone $quiz)->count(),
            'quiz_average' => round((float) ((clone $quiz)->avg('score') ?? 0), 1),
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


    public function print(Request $request): View
    {
        $this->authorizeReportAccess($request);
        $filters = $this->filters($request);
        $summary = $this->summary($filters);

        $issuedAt = now();
        $reportHash = hash('sha256', json_encode(['filters' => $filters, 'summary' => $summary, 'issued_at' => $issuedAt->toIso8601String()], JSON_THROW_ON_ERROR));
        $verificationUrl = URL::signedRoute('reports.verify', ['hash' => $reportHash, 'date_from' => $filters['date_from'] ?? null, 'date_to' => $filters['date_to'] ?? null, 'issued_at' => $issuedAt->timestamp]);
        $reportNumber = 'NWR-' . strtoupper(substr($reportHash, 0, 12));
        return view('admin.reports.print', compact('filters', 'summary', 'verificationUrl', 'reportNumber', 'issuedAt'));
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
            fputcsv($out, ['Percobaan kuis edukasi anti-bullying', $summary['quiz_attempts']], ';');
            fputcsv($out, ['Rata-rata skor kuis', $summary['quiz_average']], ';');
            fputcsv($out, ['Catatan pelanggaran aktif pada periode', $summary['violation_records']], ';');
            fputcsv($out, ['Total poin pelanggaran aktif pada periode', $summary['active_violation_points']], ';');
            fputcsv($out, ['Skorsing yang sedang berlangsung saat ekspor', $summary['active_suspensions']], ';');
            fputcsv($out, [], ';');
            fputcsv($out, ['Catatan privasi', 'Ekspor hanya berisi rekapitulasi. Isi cerita, identitas anonim, uraian kasus, identitas murid, dan catatan internal tidak disertakan.'], ';');
            fclose($out);
        }, 'laporan-ringkasan-nawara-' . now()->format('Ymd-His') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
