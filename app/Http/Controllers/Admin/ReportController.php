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

        $quiz = AntiBullyingQuizAttempt::query();
        $apply($quiz);

        $violations = StudentViolation::query()->where('status', 'active')
            ->when($filters['date_from'] ?? null, fn ($q, $date) => $q->whereDate('incident_date', '>=', $date))
            ->when($filters['date_to'] ?? null, fn ($q, $date) => $q->whereDate('incident_date', '<=', $date));

        $suspensions = StudentSuspension::query()->where('status', 'active');
        $apply($suspensions);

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

    public function index(Request $request): View
    {
        abort_unless(in_array($request->user()->role, ['admin', 'guru_bk'], true) && $request->user()->status === 'approved', 403);
        $filters = $this->filters($request);
        $summary = $this->summary($filters);

        return view('admin.reports.index', compact('filters', 'summary'));
    }


    public function print(Request $request): View
    {
        abort_unless(in_array($request->user()->role, ['admin', 'guru_bk'], true) && $request->user()->status === 'approved', 403);
        $filters = $this->filters($request);
        $summary = $this->summary($filters);

        return view('admin.reports.print', compact('filters', 'summary'));
    }

    public function export(Request $request): StreamedResponse
    {
        abort_unless(in_array($request->user()->role, ['admin', 'guru_bk'], true) && $request->user()->status === 'approved', 403);
        $filters = $this->filters($request);
        $summary = $this->summary($filters);

        return response()->streamDownload(function () use ($summary, $filters) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Laporan NAWARA', 'Nilai'], ';');
            fputcsv($out, ['Periode mulai', $filters['date_from'] ?? 'Semua'], ';');
            fputcsv($out, ['Periode akhir', $filters['date_to'] ?? 'Semua'], ';');
            foreach ($summary as $key => $value) {
                fputcsv($out, [$key, is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : $value], ';');
            }
            fclose($out);
        }, 'laporan-ringkasan-nawara-' . now()->format('Ymd-His') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
