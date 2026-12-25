<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\OfficialReport;
use App\Models\Student;
use App\Models\StudentParentSummons;
use App\Models\StaffProfile;
use App\Models\StoryIdentitySetting;
use App\Models\StudentSuspension;
use App\Models\StudentViolation;
use App\Models\User;
use App\Models\SuspensionTask;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StudentDisciplineController extends Controller
{
    private function isDesignatedAdmin(User $user): bool
    {
        if ($user->role !== 'admin') {
            return false;
        }

        $designatedAdminId = StoryIdentitySetting::query()->whereKey(1)->value('authorized_admin_user_id');

        return $designatedAdminId !== null && (int) $designatedAdminId === (int) $user->id;
    }

    private function authorizeStaff(Request $request, bool $readOnly = false): void
    {
        $user = $request->user();
        abort_unless($user && $user->status === 'approved' && in_array($user->role, ['admin', 'guru_bk'], true), 403);

        if ($user->role === 'guru_bk') {
            abort_unless(
                $user->staffProfile()->value('employment_status') === 'active',
                403,
                'Akses hanya tersedia bagi Guru BK dengan profil kepegawaian aktif.'
            );

            return;
        }

        if ($this->isDesignatedAdmin($user)) {
            abort_unless(
                $readOnly,
                403,
                'Admin Utama memiliki akses pemantauan baca-saja dan tidak menjalankan fungsi Guru BK pengganti.'
            );

            return;
        }

        $activeCounselorExists = StaffProfile::query()
            ->where('employment_status', 'active')
            ->whereHas('user', fn ($query) => $query
                ->where('role', 'guru_bk')
                ->where('status', 'approved'))
            ->exists();

        abort_unless(
            ! $activeCounselorExists,
            403,
            'Admin hanya dapat menjalankan fungsi Guru BK sebagai pengganti ketika tidak ada Guru BK aktif.'
        );
    }

    private function authorizeStaffForWrite(Request $request): User
    {
        $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
        abort_unless(
            $actor->status === 'approved' && in_array($actor->role, ['admin', 'guru_bk'], true),
            403
        );

        if ($actor->role === 'guru_bk') {
            $profile = StaffProfile::query()
                ->where('user_id', $actor->id)
                ->lockForUpdate()
                ->first();
            abort_unless($profile?->employment_status === 'active', 403);

            return $actor;
        }

        $setting = \App\Models\StoryIdentitySetting::query()->whereKey(1)->lockForUpdate()->first();
        abort_unless(
            ! $setting || (int) $setting->authorized_admin_user_id !== (int) $actor->id,
            403,
            'Admin Utama hanya memiliki akses pemantauan baca-saja.'
        );

        $activeCounselorExists = StaffProfile::query()
            ->where('employment_status', 'active')
            ->whereHas('user', fn ($query) => $query
                ->where('role', 'guru_bk')
                ->where('status', 'approved'))
            ->lockForUpdate()
            ->exists();
        abort_unless(! $activeCounselorExists, 403);

        return $actor;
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
        return (int) $student->violations()->where('status', 'verified')->sum('points');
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
        $this->authorizeStaff($request, true);

        $students = Student::query()
            ->with(['user', 'classHistories' => fn ($query) => $query->where('status', 'active')->with('schoolClass')])
            ->withSum(['violations as verified_violation_points' => fn ($query) => $query->where('status', 'verified')], 'points')
            ->orderBy('id')
            ->paginate(25);

        $students->getCollection()->transform(function (Student $student) {
            $student->discipline_level = $this->levelFor((int) ($student->verified_violation_points ?? 0));
            return $student;
        });

        $isAdminUtamaReadOnly = $this->isDesignatedAdmin($request->user());

        return view('staff.discipline.index', compact('students', 'isAdminUtamaReadOnly'));
    }

    public function show(Request $request, Student $student): View
    {
        $this->authorizeStaff($request, true);

        $student->load(['user', 'classHistories' => fn ($query) => $query->where('status', 'active')->with('schoolClass')]);
        $student->load(['violations' => fn ($query) => $query->with(['recorder', 'verifier', 'catalog'])->latest('incident_date')->latest()]);
        $student->load(['suspensions' => fn ($query) => $query->with(['creator', 'tasks'])->latest()]);
        $student->load(['parentSummons' => fn ($query) => $query->with('recorder')->latest('summons_date')->latest()]);

        $points = $this->pointsFor($student);
        $level = $this->levelFor($points);

        $catalog = \App\Models\ViolationCatalog::query()
            ->where('is_active', true)
            ->orderBy('category')
            ->get();

        $isAdminUtamaReadOnly = $this->isDesignatedAdmin($request->user());

        return view('staff.discipline.show', compact('student', 'points', 'level', 'catalog', 'isAdminUtamaReadOnly'));
    }

    public function storeParentSummons(Request $request, Student $student): RedirectResponse
    {
        $this->authorizeStaff($request);
        abort_unless($student->enrollment_status === 'active', 422);

        $data = $request->validate([
            'summons_date' => ['required', 'date'],
            'purpose' => ['required', 'string', 'min:10', 'max:500'],
            'meeting_outcome' => ['nullable', 'string', 'min:3', 'max:3000'],
            'follow_up' => ['nullable', 'string', 'min:3', 'max:3000'],
        ]);

        DB::transaction(function () use ($request, $student, $data) {
            $this->authorizeStaffForWrite($request);

            $lockedStudent = Student::query()->lockForUpdate()->findOrFail($student->id);
            abort_unless($lockedStudent->enrollment_status === 'active', 422);

            $summons = $lockedStudent->parentSummons()->create([
                ...$data,
                'recorded_by_user_id' => $request->user()->id,
            ]);

            $this->audit($request, 'student.parent_summons_recorded', $summons, [], [
                'student_id' => $lockedStudent->id,
                'summons_date' => $summons->summons_date->toDateString(),
                'purpose' => $summons->purpose,
                'has_meeting_outcome' => filled($summons->meeting_outcome),
                'has_follow_up' => filled($summons->follow_up),
            ]);
        });

        return redirect()->route('staff.discipline.show', $student)
            ->with('status', 'Catatan pemanggilan orang tua/wali berhasil disimpan.');
    }

    public function downloadRedCategoryReport(Request $request, Student $student)
    {
        $this->authorizeStaff($request, true);

        $student->load([
            'user',
            'classHistories' => fn ($query) => $query->where('status', 'active')->with('schoolClass'),
            'violations' => fn ($query) => $query->where('status', 'verified')->with('recorder')->latest('incident_date')->latest(),
            'parentSummons' => fn ($query) => $query->with('recorder')->latest('summons_date')->latest(),
        ]);

        $points = $this->pointsFor($student);
        abort_unless($student->enrollment_status === 'active' && $points >= 50, 404);

        $issuedAt = now();
        $violations = $student->violations->map(fn (StudentViolation $violation) => [
            'incident_date' => $violation->incident_date?->format('d-m-Y'),
            'category' => $violation->category,
            'description' => $violation->description,
            'points' => (int) $violation->points,
            'recorder' => $violation->recorder?->name ?? 'Petugas NAWARA',
        ])->values()->all();

        $parentSummons = $student->parentSummons->map(fn (StudentParentSummons $summons) => [
            'summons_date' => $summons->summons_date?->format('d-m-Y'),
            'purpose' => $summons->purpose,
            'meeting_outcome' => $summons->meeting_outcome,
            'follow_up' => $summons->follow_up,
            'recorder' => $summons->recorder?->name ?? 'Petugas NAWARA',
        ])->values()->all();

        $summary = [
            'report_type' => 'student_discipline',
            'student' => [
                'name' => $student->user?->name ?? 'Akun tidak tersedia',
                'nis' => $student->nis,
                'class' => $student->classHistories->first()?->schoolClass?->name ?? 'Belum ditempatkan',
                'program' => $student->program,
            ],
            'total_points' => $points,
            'violations' => $violations,
            'parent_summons' => $parentSummons,
            'issued_by' => [
                'name' => $request->user()->name,
                'role_label' => $request->user()->role === 'admin' ? 'Admin' : 'Guru BK',
            ],
        ];

        $reportHash = hash('sha256', json_encode([
            'report_type' => 'student_discipline',
            'student_id' => $student->id,
            'summary' => $summary,
            'issued_at' => $issuedAt->toIso8601String(),
            'document_nonce' => bin2hex(random_bytes(16)),
        ], JSON_THROW_ON_ERROR));
        $reportNumber = 'NWR-' . strtoupper(substr($reportHash, 0, 12));

        $report = OfficialReport::create([
            'report_number' => $reportNumber,
            'report_hash' => $reportHash,
            'filters' => [
                'report_type' => 'student_discipline',
                'student_id' => $student->id,
            ],
            'summary' => $summary,
            'issued_by_user_id' => $request->user()->id,
            'issued_at' => $issuedAt,
            'status' => 'issued',
        ]);

        $verificationUrl = URL::to('/v/' . $reportHash);
        $pdf = \App\Support\StudentDisciplinePdfReport::render($report, $verificationUrl);

        AuditLog::create([
            'actor_user_id' => $request->user()->id,
            'event' => 'student.red_category_pdf_downloaded',
            'subject_type' => OfficialReport::class,
            'subject_id' => $report->id,
            'old_values' => [],
            'new_values' => [
                'report_number' => $reportNumber,
                'student_id' => $student->id,
                'total_points' => $points,
                'parent_summons_count' => count($parentSummons),
                'format' => 'pdf',
            ],
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 1000),
            'created_at' => $issuedAt,
        ]);

        $safeNis = preg_replace('/[^A-Za-z0-9_-]/', '-', (string) $student->nis) ?: 'murid';

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="NAWARA-pembinaan-merah-' . $safeNis . '.pdf"',
            'Cache-Control' => 'private, no-store, no-cache, must-revalidate',
            'Pragma' => 'no-cache',
            'Expires' => '0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function storeViolation(Request $request, Student $student): RedirectResponse
    {
        $this->authorizeStaff($request);
        abort_unless($student->enrollment_status === 'active', 422);

        $data = $request->validate([
            'incident_date' => ['required', 'date', 'before_or_equal:today'],
            'violation_catalog_id' => ['required', 'integer', 'exists:violation_catalog,id'],
            'description' => ['required', 'string', 'min:10', 'max:5000'],
        ]);

        DB::transaction(function () use ($request, $student, $data) {
            $this->authorizeStaffForWrite($request);

            $lockedStudent = Student::query()->lockForUpdate()->findOrFail($student->id);
            abort_unless($lockedStudent->enrollment_status === 'active', 422);

            $catalog = \App\Models\ViolationCatalog::query()
                ->lockForUpdate()
                ->whereKey($data['violation_catalog_id'])
                ->where('is_active', true)
                ->firstOrFail();

            $violation = StudentViolation::query()->create([
                'student_id' => $lockedStudent->id,
                'recorded_by_user_id' => $request->user()->id,
                'violation_catalog_id' => $catalog->id,
                'incident_date' => $data['incident_date'],
                'category' => $catalog->category,
                'description' => $data['description'],
                'points' => $catalog->points,
                'status' => 'pending_verification',
            ]);
            $this->audit($request, 'student.violation_recorded', $violation, [], [
                'student_id' => $student->id,
                'violation_catalog_id' => $catalog->id,
                'category' => $violation->category,
                'catalog_points' => $violation->points,
                'counted_points' => 0,
                'status' => 'pending_verification',
            ]);
        });

        return redirect()->route('staff.discipline.show', $student)->with('status', 'Catatan pelanggaran berhasil disimpan.');
    }

    public function revokeViolation(Request $request, Student $student, StudentViolation $violation): RedirectResponse
    {
        $this->authorizeStaff($request);
        abort_unless($violation->student_id === $student->id && in_array($violation->status, ['verified', 'active'], true), 404);

        $data = $request->validate([
            'revocation_reason' => ['required', 'string', 'min:10', 'max:1000'],
        ]);

        DB::transaction(function () use ($request, $violation, $data) {
            $this->authorizeStaffForWrite($request);

            $locked = StudentViolation::query()->lockForUpdate()->findOrFail($violation->id);
            abort_unless(in_array($locked->status, ['verified', 'active'], true), 409);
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

    public function verifyViolation(Request $request, Student $student, StudentViolation $violation): RedirectResponse
    {
        $this->authorizeStaff($request);
        abort_unless($violation->student_id === $student->id && $violation->status === 'pending_verification', 404);

        $data = $request->validate([
            'decision' => ['required', Rule::in(['verified', 'unproven'])],
            'verification_note' => ['required', 'string', 'min:10', 'max:1500'],
        ]);

        DB::transaction(function () use ($request, $student, $violation, $data) {
            $this->authorizeStaffForWrite($request);

            $lockedStudent = Student::query()->lockForUpdate()->findOrFail($student->id);
            abort_unless($lockedStudent->enrollment_status === 'active', 422);

            $locked = StudentViolation::query()->lockForUpdate()->findOrFail($violation->id);
            abort_unless(
                $locked->student_id === $lockedStudent->id && $locked->status === 'pending_verification',
                409,
                'Catatan ini sudah diverifikasi atau diproses.'
            );

            $old = ['status' => $locked->status, 'counted_points' => 0];
            $locked->forceFill([
                'status' => $data['decision'],
                'verified_by_user_id' => $request->user()->id,
                'verified_at' => now(),
                'verification_note' => $data['verification_note'],
            ])->save();

            $this->audit($request, 'student.violation_verified', $locked, $old, [
                'status' => $locked->status,
                'counted_points' => $locked->status === 'verified' ? $locked->points : 0,
                'verification_note' => $locked->verification_note,
            ]);
        });

        return redirect()->route('staff.discipline.show', $student)
            ->with('status', $data['decision'] === 'verified'
                ? 'Pelanggaran terverifikasi dan poin ditambahkan.'
                : 'Pelanggaran dinyatakan tidak terbukti dan tidak menambah poin.');
    }

    public function studentViolationSummary(Request $request): View
    {
        $user = $request->user();
        $student = $user?->student;
        abort_unless($user && $user->status === 'approved' && $student && $student->enrollment_status === 'active', 403);

        $points = $this->pointsFor($student);
        $level = $this->levelFor($points);
        $pendingViolations = $student->violations()
            ->where('status', 'pending_verification')
            ->latest('incident_date')
            ->get(['id', 'incident_date', 'category', 'student_response', 'student_responded_at']);

        return view('student.discipline.summary', compact('points', 'level', 'pendingViolations'));
    }

    public function respondToViolation(Request $request, StudentViolation $violation): RedirectResponse
    {
        $user = $request->user();
        $student = $user?->student;
        abort_unless($user && $user->status === 'approved' && $student && $student->enrollment_status === 'active', 403);
        abort_unless($violation->student_id === $student->id && $violation->status === 'pending_verification', 404);
        abort_unless(blank($violation->student_response), 409, 'Tanggapan untuk laporan ini sudah dikirim.');

        $data = $request->validate([
            'student_response' => ['required', 'string', 'min:10', 'max:3000'],
        ]);

        DB::transaction(function () use ($request, $student, $violation, $data) {
            $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($actor->status === 'approved' && $actor->role === 'student', 403);

            $lockedStudent = Student::query()->lockForUpdate()->findOrFail($student->id);
            abort_unless(
                $lockedStudent->user_id === $actor->id
                && $lockedStudent->enrollment_status === 'active',
                403
            );

            $locked = StudentViolation::query()->lockForUpdate()->findOrFail($violation->id);
            abort_unless(
                $locked->student_id === $lockedStudent->id
                && $locked->status === 'pending_verification'
                && blank($locked->student_response),
                409
            );

            $old = ['has_student_response' => filled($locked->student_response)];
            $locked->forceFill([
                'student_response' => $data['student_response'],
                'student_responded_at' => now(),
            ])->save();

            $this->audit($request, 'student.violation_response_submitted', $locked, $old, [
                'has_student_response' => true,
                'response_length' => mb_strlen($data['student_response']),
            ]);
        });

        return redirect()->route('student.discipline.summary')
            ->with('status', 'Tanggapan Anda berhasil dikirim kepada Guru BK.');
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
            $this->authorizeStaffForWrite($request);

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
            $this->authorizeStaffForWrite($request);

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
            $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($actor->status === 'approved' && $actor->role === 'student', 403);

            $lockedStudent = Student::query()->lockForUpdate()->findOrFail($student->id);
            abort_unless(
                $lockedStudent->user_id === $actor->id
                && $lockedStudent->enrollment_status === 'active',
                403
            );

            $locked = SuspensionTask::query()->lockForUpdate()->findOrFail($task->id);
            abort_unless(
                $locked->suspension()->where('student_id', $lockedStudent->id)
                    ->where('status', 'active')
                    ->whereDate('starts_on', '<=', today())
                    ->whereDate('ends_on', '>=', today())
                    ->exists(),
                404
            );
            abort_unless(
                $locked->status === 'assigned',
                409,
                'Tugas sudah dikirim atau diperiksa; jawaban tidak dapat ditimpa.'
            );
            abort_unless(
                ! $locked->due_date || $locked->due_date->endOfDay()->isFuture(),
                403,
                'Batas waktu pengumpulan tugas telah lewat.'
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
            $this->authorizeStaffForWrite($request);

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
