<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ConsultationRequest;
use App\Models\StaffProfile;
use App\Models\User;
use App\Support\InAppNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ConsultationController extends Controller
{
    public function studentIndex(Request $request): View
    {
        $actor = $request->user();
        abort_unless($actor->role === 'student' && $actor->status === 'approved', 403);

        $student = $actor->student;
        abort_unless(
            $student && $student->user_id === $actor->id && $student->enrollment_status === 'active',
            403,
            'Riwayat konsultasi hanya tersedia bagi murid dengan akun dan pendaftaran aktif.'
        );

        $requests = ConsultationRequest::query()
            ->where('student_id', $student->id)
            ->with('counselor.user')
            ->latest()
            ->paginate(10);

        AuditLog::create([
            'actor_user_id' => $request->user()->id,
            'event' => 'consultation.student_inbox_viewed',
            'subject_type' => ConsultationRequest::class,
            'subject_id' => null,
            'old_values' => null,
            'new_values' => [
                'page' => $requests->currentPage(),
                'per_page' => $requests->perPage(),
                'total_records' => $requests->total(),
            ],
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 1000),
            'created_at' => now(),
        ]);

        $counselors = User::query()
            ->where('role', 'guru_bk')
            ->where('status', 'approved')
            ->whereHas('staffProfile', fn ($q) => $q->where('employment_status', 'active'))
            ->with('staffProfile')
            ->orderBy('name')
            ->get();

        return view('student.consultations.index', compact('requests', 'counselors'));
    }

    public function studentStore(Request $request): RedirectResponse
    {
        $student = $request->user()->student;
        abort_unless($student && $student->enrollment_status === 'active', 403);

        $data = $request->validate([
            'counselor_staff_profile_id' => ['required', 'integer', 'exists:staff_profiles,id'],
            'topic' => ['required', 'string', 'min:3', 'max:150'],
            'details' => ['required', 'string', 'min:10', 'max:5000'],
            'preferred_at' => ['nullable', 'date', 'after:now'],
        ]);

        $counselor = StaffProfile::query()
            ->whereKey($data['counselor_staff_profile_id'])
            ->where('employment_status', 'active')
            ->whereHas('user', fn ($q) => $q->where('role', 'guru_bk')->where('status', 'approved'))
            ->firstOrFail();

        $consultation = DB::transaction(function () use ($request, $student, $counselor, $data) {
            // Match the alumni transition lock order (Student -> student User)
            // and recheck enrollment inside the transaction before accepting a request.
            $lockedStudent = \App\Models\Student::query()
                ->whereKey($student->id)
                ->lockForUpdate()
                ->firstOrFail();
            $studentActor = User::query()
                ->whereKey($request->user()->id)
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless(
                $lockedStudent->user_id === $studentActor->id
                    && $studentActor->role === 'student'
                    && $studentActor->status === 'approved'
                    && $lockedStudent->enrollment_status === 'active',
                403,
                'Permohonan konsultasi hanya dapat dikirim oleh murid dengan akun dan status pendaftaran aktif.'
            );

            // Serialize with counselor account deactivation and employment changes.
            $lockedUser = User::query()
                ->whereKey($counselor->user_id)
                ->where('role', 'guru_bk')
                ->where('status', 'approved')
                ->lockForUpdate()
                ->firstOrFail();

            $lockedCounselor = StaffProfile::query()
                ->whereKey($counselor->id)
                ->where('user_id', $lockedUser->id)
                ->where('employment_status', 'active')
                ->lockForUpdate()
                ->firstOrFail();

            $consultation = ConsultationRequest::create([
                'student_id' => $student->id,
                'counselor_staff_profile_id' => $lockedCounselor->id,
                'topic' => $data['topic'],
                'details' => $data['details'],
                'preferred_at' => $data['preferred_at'] ?? null,
                'status' => 'pending',
            ]);

            AuditLog::create([
                'actor_user_id' => $request->user()->id,
                'event' => 'consultation.requested',
                'subject_type' => ConsultationRequest::class,
                'subject_id' => $consultation->id,
                'old_values' => [],
                'new_values' => [
                    'counselor_staff_profile_id' => $lockedCounselor->id,
                    'topic_recorded' => true,
                    'status' => 'pending',
                ],
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 1000),
                'created_at' => now(),
            ]);

            return $consultation;
        });

        InAppNotification::send(
            $counselor->user,
            'Permohonan konsultasi baru',
            'Ada permohonan konsultasi baru dari murid. Silakan tinjau dan berikan keputusan.',
            route('guru-bk.consultations.index'),
            'consultation.requested'
        );

        return redirect()->route('student.consultations.index')
            ->with('success', 'Permohonan konsultasi berhasil dikirim.');
    }


    public function adminIndex(Request $request): View
    {
        abort_unless($request->user()->role === 'admin' && $request->user()->status === 'approved', 403);

        $requests = ConsultationRequest::query()
            ->with(['student.user', 'counselor.user'])
            ->latest()
            ->paginate(20);

        AuditLog::create([
            'actor_user_id' => $request->user()->id,
            'event' => 'consultation.admin_monitoring_viewed',
            'subject_type' => ConsultationRequest::class,
            'subject_id' => null,
            'old_values' => null,
            'new_values' => [
                'page' => $requests->currentPage(),
                'per_page' => $requests->perPage(),
                'total_records' => $requests->total(),
            ],
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 1000),
            'created_at' => now(),
        ]);

        return view('admin.consultations.index', compact('requests'));
    }

    public function counselorIndex(Request $request): View
    {
        $actor = $request->user();
        abort_unless($actor->role === 'guru_bk' && $actor->status === 'approved', 403);

        // Resolve the profile from the authenticated account and verify the
        // persisted employment state rather than relying on a cached relation.
        $profile = StaffProfile::query()
            ->where('user_id', $actor->id)
            ->where('employment_status', 'active')
            ->first();

        abort_unless($profile, 403, 'Kotak konsultasi hanya tersedia bagi Guru BK dengan profil kepegawaian aktif.');

        $requests = ConsultationRequest::query()
            ->where('counselor_staff_profile_id', $profile->id)
            ->with('student.user')
            ->latest()
            ->paginate(15);

        AuditLog::create([
            'actor_user_id' => $request->user()->id,
            'event' => 'consultation.counselor_inbox_viewed',
            'subject_type' => ConsultationRequest::class,
            'subject_id' => null,
            'old_values' => null,
            'new_values' => [
                'page' => $requests->currentPage(),
                'per_page' => $requests->perPage(),
                'total_records' => $requests->total(),
            ],
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 1000),
            'created_at' => now(),
        ]);

        return view('guru-bk.consultations.index', compact('requests'));
    }

    public function counselorRespond(Request $request, ConsultationRequest $consultation): RedirectResponse
    {
        $profile = $request->user()->staffProfile;
        abort_unless($request->user()->role === 'guru_bk' && $request->user()->status === 'approved' && $profile
            && $profile->employment_status === 'active'
            && $consultation->counselor_staff_profile_id === $profile->id, 404);

        $data = $request->validate([
            'decision' => ['required', 'in:accepted,rejected'],
            'response_note' => ['required', 'string', 'min:5', 'max:2000'],
        ]);

        DB::transaction(function () use ($request, $consultation, $data) {
            // Lock User before StaffProfile, matching personnel deactivation and
            // account-management flows so a response cannot race with offboarding.
            $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($actor->role === 'guru_bk' && $actor->status === 'approved', 403);

            $profile = StaffProfile::query()
                ->where('user_id', $actor->id)
                ->where('employment_status', 'active')
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless($consultation->counselor_staff_profile_id === $profile->id, 403);

            $locked = ConsultationRequest::query()->lockForUpdate()->findOrFail($consultation->id);
            abort_unless($locked->counselor_staff_profile_id === $profile->id, 403);
            abort_unless($locked->status === 'pending', 409, 'Permohonan ini sudah ditanggapi.');

            $oldStatus = $locked->status;
            $locked->update([
                'status' => $data['decision'],
                'response_note' => $data['response_note'],
                'responded_at' => now(),
            ]);

            AuditLog::create([
                'actor_user_id' => $request->user()->id,
                'event' => 'consultation.responded',
                'subject_type' => ConsultationRequest::class,
                'subject_id' => $locked->id,
                'old_values' => ['status' => $oldStatus],
                'new_values' => [
                    'status' => $locked->status,
                    'response_note_changed' => true,
                ],
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'created_at' => now(),
            ]);

            // Keep the student notification in the same transaction as the
            // response and audit so all three changes commit or roll back together.
            $locked->loadMissing('student.user');
            InAppNotification::send(
                $locked->student?->user,
                'Tanggapan konsultasi tersedia',
                'Guru BK telah memberikan tanggapan atas permohonan konsultasi Anda.',
                route('student.consultations.index'),
                'consultation.responded'
            );
        });

        return back()->with('success', 'Tanggapan konsultasi berhasil disimpan.');
    }

    public function adminSubstituteRespond(Request $request, ConsultationRequest $consultation): RedirectResponse
    {
        abort_unless($request->user()->role === 'admin' && $request->user()->status === 'approved', 403);

        $data = $request->validate([
            'decision' => ['required', 'in:accepted,rejected'],
            'response_note' => ['required', 'string', 'min:5', 'max:2000'],
        ]);

        DB::transaction(function () use ($request, $consultation, $data) {
            $admin = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($admin->role === 'admin' && $admin->status === 'approved', 403);

            $assignedProfile = StaffProfile::query()->findOrFail($consultation->counselor_staff_profile_id);
            $assignedUser = User::query()->lockForUpdate()->findOrFail($assignedProfile->user_id);
            $lockedProfile = StaffProfile::query()
                ->whereKey($assignedProfile->id)
                ->where('user_id', $assignedUser->id)
                ->lockForUpdate()
                ->firstOrFail();

            // A consultation may only be substituted for its originally assigned
            // Guru BK; a changed account role indicates inconsistent assignment data.
            abort_unless($assignedUser->role === 'guru_bk', 409, 'Penugasan Guru BK tidak valid.');

            abort_if(
                $assignedUser->status === 'approved'
                    && $lockedProfile->employment_status === 'active',
                409,
                'Guru BK yang ditugaskan masih aktif. Admin hanya dapat bertindak sebagai pengganti saat Guru BK tidak tersedia.'
            );

            $locked = ConsultationRequest::query()->lockForUpdate()->findOrFail($consultation->id);
            abort_unless($locked->counselor_staff_profile_id === $lockedProfile->id, 409);
            abort_unless($locked->status === 'pending', 409, 'Permohonan ini sudah ditanggapi.');

            $oldStatus = $locked->status;
            $locked->update([
                'status' => $data['decision'],
                'response_note' => $data['response_note'],
                'responded_at' => now(),
            ]);

            AuditLog::create([
                'actor_user_id' => $admin->id,
                'event' => 'consultation.admin_substitute_responded',
                'subject_type' => ConsultationRequest::class,
                'subject_id' => $locked->id,
                'old_values' => ['status' => $oldStatus],
                'new_values' => [
                    'status' => $locked->status,
                    'response_note_changed' => true,
                    'acting_as_substitute' => true,
                    'assigned_counselor_user_id' => $assignedUser->id,
                ],
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 1000),
                'created_at' => now(),
            ]);

            // The substitute response, its audit trail, and the student
            // notification must remain atomic.
            $locked->loadMissing('student.user');
            InAppNotification::send(
                $locked->student?->user,
                'Tanggapan konsultasi tersedia',
                'Petugas sekolah telah memberikan tanggapan atas permohonan konsultasi Anda.',
                route('student.consultations.index'),
                'consultation.responded'
            );
        });

        return back()->with('success', 'Tanggapan konsultasi sebagai petugas pengganti berhasil disimpan.');
    }

}
