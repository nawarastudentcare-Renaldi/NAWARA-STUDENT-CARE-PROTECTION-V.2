<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Student;
use App\Models\StudentSuspension;
use App\Models\StudentViolation;
use App\Models\SuspensionTask;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class StudentDisciplineController extends Controller
{
    private function authorizeStaff(Request $request): void
    {
        $user = $request->user();
        abort_unless($user && $user->status === 'approved' && in_array($user->role, ['admin', 'guru_bk'], true), 403);

        if ($user->role === 'guru_bk') {
            // Read the persisted employment status directly; do not trust a possibly
            // stale StaffProfile relation that may already be loaded on the session user.
            abort_unless(
                $user->staffProfile()->value('employment_status') === 'active',
                403,
                'Akses hanya tersedia bagi Guru BK dengan profil kepegawaian aktif.'
            );
        }
    }

    private function audit(Request $request, string $event, $subject, array $old = [], array $new = []): void
    {
        AuditLog::query()->forceCreate([
            'actor_user_id' => $request->user()->id,
            'event' => $event,
            'subject_type' => $subject::class,
            'subject_id' => $subject->id,
            'old_values' => $old,
            'new_values' => $new,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 1000),
            'created_at' => now(),
        ]);
    }

    private function pointsFor(Student $student): int
    {
        return (int) $student->violations()->where('status', 'active')->sum('points');
    }

    private function levelFor(int $points): array
    {
        return match (true) {
            $points >= 50 => ['label' => 'Merah', 'class' => 'red'],
            $points >= 30 => ['label' => 'Kuning', 'class' => 'yellow'],
            default => ['label' => 'Hijau', 'class' => 'green'],
        };
    }

    public function index(Request $request): View
    {
        $this->authorizeStaff($request);

        $students = Student::query()
            ->with(['user', 'classHistories' => fn ($query) => $query->where('status', 'active')->with('schoolClass')])
            ->withSum(['violations as active_violation_points' => fn ($query) => $query->where('status', 'active')], 'points')
            ->orderBy('id')
            ->paginate(25);

        $students->getCollection()->transform(function (Student $student) {
            $student->discipline_level = $this->levelFor((int) ($student->active_violation_points ?? 0));
            return $student;
        });

        return view('staff.discipline.index', compact('students'));
    }

    public function show(Request $request, Student $student): View
    {
        $this->authorizeStaff($request);

        $student->load(['user', 'classHistories' => fn ($query) => $query->where('status', 'active')->with('schoolClass')]);
        $student->load(['violations' => fn ($query) => $query->with('recorder')->latest('incident_date')->latest()]);
        $student->load(['suspensions' => fn ($query) => $query->with(['creator', 'tasks'])->latest()]);

        $points = $this->pointsFor($student);
        $level = $this->levelFor($points);

        return view('staff.discipline.show', compact('student', 'points', 'level'));
    }

    public function storeViolation(Request $request, Student $student): RedirectResponse
    {
        $this->authorizeStaff($request);
        abort_unless($student->enrollment_status === 'active', 422);

        $data = $request->validate([
            'incident_date' => ['required', 'date', 'before_or_equal:today'],
            'category' => ['required', 'string', 'max:80'],
            'description' => ['required', 'string', 'min:10', 'max:5000'],
            'points' => ['required', 'integer', 'min:1', 'max:50'],
        ]);

        DB::transaction(function () use ($request, $student, $data) {
            $lockedStudent = Student::query()->lockForUpdate()->findOrFail($student->id);
            abort_unless($lockedStudent->enrollment_status === 'active', 422);

            $violation = StudentViolation::query()->create([
                ...$data,
                'student_id' => $lockedStudent->id,
                'recorded_by_user_id' => $request->user()->id,
                'status' => 'active',
            ]);
            $this->audit($request, 'student.violation_recorded', $violation, [], [
                'student_id' => $student->id,
                'category' => $violation->category,
                'points' => $violation->points,
                'status' => 'active',
            ]);
        });

        return redirect()->route('staff.discipline.show', $student)->with('status', 'Catatan pelanggaran berhasil disimpan.');
    }

    public function revokeViolation(Request $request, Student $student, StudentViolation $violation): RedirectResponse
    {
        $this->authorizeStaff($request);
        abort_unless($violation->student_id === $student->id && $violation->status === 'active', 404);

        $data = $request->validate([
            'revocation_reason' => ['required', 'string', 'min:10', 'max:1000'],
        ]);

        DB::transaction(function () use ($request, $violation, $data) {
            $locked = StudentViolation::query()->lockForUpdate()->findOrFail($violation->id);
            abort_unless($locked->status === 'active', 409);
            $old = ['status' => $locked->status, 'points' => $locked->points];
            $locked->forceFill([
                'status' => 'revoked',
                'revoked_by_user_id' => $request->user()->id,
                'revocation_reason' => $data['revocation_reason'],
                'revoked_at' => now(),
            ])->save();
            $this->audit($request, 'student.violation_revoked', $locked, $old, [
                'status' => 'revoked',
                'revocation_reason' => $data['revocation_reason'],
            ]);
        });

        return redirect()->route('staff.discipline.show', $student)->with('status', 'Catatan pelanggaran dibatalkan dan poin aktif diperbarui.');
    }

    public function storeSuspension(Request $request, Student $student): RedirectResponse
    {
        $this->authorizeStaff($request);
        abort_unless($student->enrollment_status === 'active', 422);

        $data = $request->validate([
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
            'internal_reason' => ['required', 'string', 'min:10', 'max:3000'],
            'task_title' => ['required', 'string', 'max:160'],
            'task_instructions' => ['required', 'string', 'min:10', 'max:5000'],
            'task_due_date' => ['nullable', 'date', 'after_or_equal:starts_on', 'before_or_equal:ends_on'],
        ]);

        DB::transaction(function () use ($request, $student, $data) {
            $lockedStudent = Student::query()->lockForUpdate()->findOrFail($student->id);
            abort_unless($lockedStudent->enrollment_status === 'active', 422);

            $suspension = StudentSuspension::query()->create([
                'student_id' => $lockedStudent->id,
                'created_by_user_id' => $request->user()->id,
                'starts_on' => $data['starts_on'],
                'ends_on' => $data['ends_on'],
                'internal_reason' => $data['internal_reason'],
                'status' => 'active',
            ]);

            $task = SuspensionTask::query()->create([
                'student_suspension_id' => $suspension->id,
                'created_by_user_id' => $request->user()->id,
                'title' => $data['task_title'],
                'instructions' => $data['task_instructions'],
                'due_date' => $data['task_due_date'] ?? null,
                'status' => 'assigned',
            ]);

            $this->audit($request, 'student.suspension_created', $suspension, [], [
                'student_id' => $student->id,
                'starts_on' => $suspension->starts_on->toDateString(),
                'ends_on' => $suspension->ends_on->toDateString(),
                'task_id' => $task->id,
                'status' => 'active',
            ]);
        });

        return redirect()->route('staff.discipline.show', $student)->with('status', 'Skorsing dan tugas online berhasil dibuat.');
    }

    public function cancelSuspension(Request $request, Student $student, StudentSuspension $suspension): RedirectResponse
    {
        $this->authorizeStaff($request);
        abort_unless($suspension->student_id === $student->id && $suspension->status === 'active', 404);

        $data = $request->validate([
            'cancellation_reason' => ['required', 'string', 'min:10', 'max:1000'],
        ]);

        DB::transaction(function () use ($request, $suspension, $data) {
            $locked = StudentSuspension::query()->lockForUpdate()->findOrFail($suspension->id);
            abort_unless($locked->status === 'active', 409);
            $old = ['status' => $locked->status, 'ends_on' => $locked->ends_on->toDateString()];
            $locked->forceFill([
                'status' => 'cancelled',
                'cancelled_by_user_id' => $request->user()->id,
                'cancellation_reason' => $data['cancellation_reason'],
                'cancelled_at' => now(),
            ])->save();
            $this->audit($request, 'student.suspension_cancelled', $locked, $old, [
                'status' => 'cancelled',
                'cancellation_reason' => $data['cancellation_reason'],
            ]);
        });

        return redirect()->route('staff.discipline.show', $student)->with('status', 'Skorsing dibatalkan.');
    }

    public function studentTasks(Request $request): View
    {
        $student = $request->user()->student;
        abort_unless($request->user()->status === 'approved' && $student && $student->enrollment_status === 'active', 403);

        $tasks = SuspensionTask::query()
            ->whereHas('suspension', fn ($query) => $query->where('student_id', $student->id)
                ->where('status', 'active')
                ->whereDate('starts_on', '<=', today())
                ->whereDate('ends_on', '>=', today()))
            ->with('suspension')
            ->latest()
            ->get();

        return view('student.suspension-tasks.index', compact('tasks'));
    }

    public function submitTask(Request $request, SuspensionTask $task): RedirectResponse
    {
        $student = $request->user()->student;
        abort_unless($request->user()->status === 'approved' && $student && $student->enrollment_status === 'active', 403);
        $data = $request->validate([
            'student_response' => ['required', 'string', 'min:10', 'max:12000'],
        ]);

        DB::transaction(function () use ($request, $task, $student, $data) {
            $locked = SuspensionTask::query()->lockForUpdate()->findOrFail($task->id);
            abort_unless(
                $locked->suspension()->where('student_id', $student->id)
                    ->where('status', 'active')
                    ->whereDate('starts_on', '<=', today())
                    ->whereDate('ends_on', '>=', today())
                    ->exists(),
                404
            );
            abort_unless(
                $locked->status !== 'reviewed' && (!$locked->due_date || $locked->due_date->endOfDay()->isFuture()),
                403
            );

            $old = ['status' => $locked->status];
            $locked->forceFill([
                'student_response' => $data['student_response'],
                'submitted_at' => now(),
                'status' => 'submitted',
                'reviewed_by_user_id' => null,
                'review_feedback' => null,
                'reviewed_at' => null,
            ])->save();

            $this->audit($request, 'student.suspension_task_submitted', $locked, $old, ['status' => 'submitted']);
        });

        return redirect()->route('student.suspension-tasks.index')->with('status', 'Jawaban tugas berhasil dikirim.');
    }

    public function reviewTask(Request $request, StudentSuspension $suspension, SuspensionTask $task): RedirectResponse
    {
        $this->authorizeStaff($request);
        $data = $request->validate([
            'review_feedback' => ['required', 'string', 'min:3', 'max:3000'],
        ]);

        DB::transaction(function () use ($request, $suspension, $task, $data) {
            $locked = SuspensionTask::query()->lockForUpdate()->findOrFail($task->id);
            abort_unless(
                $locked->student_suspension_id === $suspension->id && $locked->status === 'submitted',
                404
            );

            $old = ['status' => $locked->status];
            $locked->forceFill([
                'reviewed_by_user_id' => $request->user()->id,
                'review_feedback' => $data['review_feedback'],
                'reviewed_at' => now(),
                'status' => 'reviewed',
            ])->save();

            $this->audit($request, 'student.suspension_task_reviewed', $locked, $old, ['status' => 'reviewed']);
        });

        return redirect()->route('staff.discipline.show', $suspension->student_id)->with('status', 'Tugas murid berhasil diperiksa.');
    }
}
