<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\FormalComplaint;
use App\Models\FormalComplaintMessage;
use App\Models\FormalComplaintTeamAssignment;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\StoryIdentitySetting;
use App\Models\User;
use App\Support\InAppNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class FormalComplaintController extends Controller
{
    public function studentIndex(Request $request): View
    {
        $actor = $request->user();
        abort_unless(
            $actor->role === UserRole::Student->value && $actor->status === 'approved',
            403
        );

        $student = $actor->student;
        abort_unless(
            $student
            && $student->user_id === $actor->id
            && $student->enrollment_status === 'active',
            403
        );

        return view('student.complaints.index', [
            'complaints' => FormalComplaint::query()
                ->where('student_id', $student->id)
                ->with('messages.sender')
                ->latest()
                ->paginate(10),
        ]);
    }

    public function studentStore(Request $request): RedirectResponse
    {
        abort_unless(
            $request->user()->role === UserRole::Student->value
            && $request->user()->status === 'approved',
            403
        );

        $student = $request->user()->student;
        abort_unless($student && $student->enrollment_status === 'active', 403);

        $data = $request->validate([
            'category' => ['required', 'string', Rule::in(['perundungan_fisik', 'perundungan_verbal', 'perundungan_sosial', 'perundungan_digital', 'kekerasan', 'lainnya'])],
            'title' => ['required', 'string', 'max:180'],
            'description' => ['required', 'string', 'min:20', 'max:10000'],
            'attachment' => ['nullable', 'file', 'max:10240', 'mimes:jpg,jpeg,png,pdf,doc,docx'],
        ]);

        $evidence = $data['attachment'] ?? null;
        $attachmentPath = null;
        if ($evidence) {
            $extension = $evidence->guessExtension() ?: 'bin';
            $filename = (string) Str::uuid() . '.' . $extension;
            $attachmentPath = Storage::disk('local')->putFileAs(
                'formal-complaints/' . $student->id,
                $evidence,
                $filename
            );
            abort_if(!$attachmentPath, 500, 'Bukti pengaduan gagal disimpan.');
        }

        try {
            $complaint = DB::transaction(function () use ($request, $student, $data, $evidence, $attachmentPath) {
                // Recheck and lock the submitting account and student record so a
                // concurrent deactivation or role change cannot submit a complaint.
                $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
                abort_unless(
                    $actor->role === UserRole::Student->value && $actor->status === 'approved',
                    403
                );

                $lockedStudent = Student::query()->lockForUpdate()->findOrFail($student->id);
                abort_unless(
                    $lockedStudent->user_id === $actor->id
                    && $lockedStudent->enrollment_status === 'active',
                    403
                );

                // Assign to the least-loaded active BK. Admin is used only as fallback when no BK is active.
                // Keep account locks before staff-profile locks for a consistent lock order.
                $eligibleUsers = User::query()
                    ->where('role', UserRole::GuruBK->value)
                    ->where('status', 'approved')
                    ->whereHas('staffProfile', fn ($q) => $q->where('employment_status', 'active'))
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->pluck('id');

                if ($eligibleUsers->isNotEmpty()) {
                    $activeProfileUserIds = StaffProfile::query()
                        ->whereIn('user_id', $eligibleUsers)
                        ->where('employment_status', 'active')
                        ->orderBy('user_id')
                        ->lockForUpdate()
                        ->pluck('user_id');

                    $eligibleUsers = $eligibleUsers
                        ->intersect($activeProfileUserIds)
                        ->values();
                }

                if ($eligibleUsers->isEmpty()) {
                    $designatedAdminId = StoryIdentitySetting::query()->whereKey(1)->value('authorized_admin_user_id');
                    $eligibleUsers = User::query()
                        ->where('role', UserRole::Admin->value)
                        ->where('status', 'approved')
                        ->when($designatedAdminId !== null, fn ($query) => $query->where('id', '!=', $designatedAdminId))
                        ->orderBy('id')
                        ->limit(1)
                        ->lockForUpdate()
                        ->pluck('id');
                }

                abort_if($eligibleUsers->isEmpty(), 503, 'Pengaduan belum dapat dikirim karena petugas penanganan belum tersedia.');

                $workloads = FormalComplaint::query()
                    ->select('assigned_to_user_id', DB::raw('COUNT(*) as total'))
                    ->whereIn('status', ['submitted', 'in_review', 'waiting_student'])
                    ->whereIn('assigned_to_user_id', $eligibleUsers)
                    ->groupBy('assigned_to_user_id')
                    ->pluck('total', 'assigned_to_user_id');

                $selectedUserId = $eligibleUsers->sort(function ($a, $b) use ($workloads) {
                    $count = ($workloads[$a] ?? 0) <=> ($workloads[$b] ?? 0);
                    return $count !== 0 ? $count : ($a <=> $b);
                })->first();

                $complaint = FormalComplaint::create([
                    'student_id' => $lockedStudent->id,
                    'assigned_to_user_id' => $selectedUserId,
                    'reference_number' => 'NWR-' . now()->format('ymd') . '-' . strtoupper(bin2hex(random_bytes(4))),
                    'category' => $data['category'],
                    'title' => $data['title'],
                    'description' => $data['description'],
                    'attachment_path' => $attachmentPath,
                    'attachment_mime' => $evidence?->getMimeType(),
                    'attachment_size' => $evidence?->getSize(),
                    'status' => 'submitted',
                    'assigned_at' => now(),
                    'retention_expires_at' => null,
                ]);

                $this->audit($request, $complaint, 'complaint.submitted', null, [
                    'reference_number' => $complaint->reference_number,
                    'assigned_to_user_id' => $selectedUserId,
                    'has_attachment' => $attachmentPath !== null,
                    'status' => 'submitted',
                ]);

                return $complaint;
            });
        } catch (\Throwable $exception) {
            if ($attachmentPath) {
                Storage::disk('local')->delete($attachmentPath);
            }
            throw $exception;
        }

        InAppNotification::send(
            $complaint->assignee,
            'Pengaduan baru ditugaskan',
            'Ada pengaduan formal baru yang ditugaskan kepada Anda. Silakan tinjau melalui ruang kerja pengaduan.',
            $complaint->assignee?->role === UserRole::Admin->value ? route('admin.complaints.show', $complaint) : route('guru-bk.complaints.show', $complaint),
            'complaint.assigned'
        );

        return redirect()->route('student.complaints.index')
            ->with('success', 'Pengaduan berhasil dikirim. Nomor pengaduan: ' . $complaint->reference_number);
    }

    public function studentReply(Request $request, FormalComplaint $complaint): RedirectResponse
    {
        $actor = $request->user();
        abort_unless(
            $actor->role === UserRole::Student->value && $actor->status === 'approved',
            403
        );

        $student = $actor->student;
        abort_unless(
            $student
            && $student->user_id === $actor->id
            && $student->enrollment_status === 'active',
            403
        );
        abort_unless($complaint->student_id === $student->id, 404);

        $data = $request->validate([
            'message' => ['required', 'string', 'min:2', 'max:5000', 'regex:/\\S/'],
        ]);

        $message = DB::transaction(function () use ($request, $complaint, $student, $data) {
            // Recheck account and enrollment under lock so a deactivated student
            // cannot submit a reply through a request racing with deactivation.
            $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless(
                $actor->status === 'approved' && $actor->role === UserRole::Student->value,
                403
            );

            $lockedStudent = Student::query()->lockForUpdate()->findOrFail($student->id);
            abort_unless($lockedStudent->user_id === $actor->id
                && $lockedStudent->enrollment_status === 'active', 403);

            $locked = FormalComplaint::query()->lockForUpdate()->findOrFail($complaint->id);
            abort_unless($locked->student_id === $lockedStudent->id, 404);
            abort_unless($locked->status === 'waiting_student', 409, 'Petugas belum meminta informasi tambahan atau pengaduan sudah diproses.');

            $created = FormalComplaintMessage::create([
                'formal_complaint_id' => $locked->id,
                'sender_user_id' => $actor->id,
                'message' => trim($data['message']),
            ]);

            $oldStatus = $locked->status;
            $locked->status = 'in_review';
            $locked->save();

            $this->audit($request, $locked, 'complaint.student_replied',
                ['status' => $oldStatus],
                ['status' => $locked->status, 'message_id' => $created->id, 'message_length' => mb_strlen($created->message)]);

            return $created;
        });

        $complaint->loadMissing('assignee');
        $assignee = $complaint->assignee;
        if ($assignee) {
            $targetRoute = $assignee->role === UserRole::Admin->value
                ? route('admin.complaints.show', $complaint)
                : route('guru-bk.complaints.show', $complaint);

            InAppNotification::send(
                $assignee,
                'Informasi tambahan dari murid',
                'Murid telah mengirim informasi tambahan untuk pengaduan ' . $complaint->reference_number . '. Silakan buka detail pengaduan untuk meninjau pesan.',
                $targetRoute,
                'complaint.student_replied'
            );
        }

        return redirect()->route('student.complaints.index')
            ->with('success', 'Informasi tambahan berhasil dikirim kepada petugas.');
    }

    public function counselorIndex(Request $request): View
    {
        $this->authorizeCaseHandler($request);

        return view('guru-bk.complaints.index', [
            'complaints' => FormalComplaint::query()
                ->where('assigned_to_user_id', $request->user()->id)
                ->whereIn('status', ['submitted', 'in_review', 'waiting_student'])
                ->with('student.user')
                ->latest()
                ->paginate(15),
        ]);
    }

    public function counselorShow(Request $request, FormalComplaint $complaint): View
    {
        $this->authorizeCaseHandler($request);
        $isSuperAdmin = $request->user()->role === UserRole::Admin->value
            && (int) StoryIdentitySetting::query()->value('authorized_admin_user_id') === (int) $request->user()->id;
        $isAdminReadOnly = $isSuperAdmin
            || $request->user()->role === UserRole::Admin->value
                && $complaint->assigned_to_user_id !== $request->user()->id;
        if ($request->user()->role === UserRole::GuruBK->value || $request->user()->role === UserRole::Admin->value && !$isAdminReadOnly) {
            abort_unless($complaint->assigned_to_user_id === $request->user()->id, 403);
        }

        if ($request->user()->role === UserRole::AntiBullying->value) {
            $profile = StaffProfile::query()
                ->where('user_id', $request->user()->id)
                ->where('employment_status', 'active')
                ->first();

            abort_unless(
                $request->user()->status === 'approved'
                    && $profile
                    && $complaint->status === 'escalated'
                    && FormalComplaintTeamAssignment::query()
                        ->where('formal_complaint_id', $complaint->id)
                        ->where('staff_profile_id', $profile->id)
                        ->whereNull('ended_at')
                        ->exists(),
                403
            );
        }

        $this->audit($request, $complaint, 'complaint.detail_viewed', null, [
            'reference_number' => $complaint->reference_number,
            'actor_role' => $request->user()->role,
            'read_only_monitoring' => $isAdminReadOnly,
        ]);

        $complaint->load('student.user', 'teamAssignments.staffProfile.user');

        // Unassigned Admin monitoring is read-only and must not expose the
        // private student-handler conversation history.
        $complaint->setRelation(
            'messages',
            ($isAdminReadOnly && !$isSuperAdmin)
                ? collect()
                : $complaint->messages()->with('sender')->get()
        );

        return view('guru-bk.complaints.show', [
            'complaint' => $complaint,
            'isAdminReadOnly' => $isAdminReadOnly,
            'isSuperAdmin' => $isSuperAdmin,
        ]);
    }

    public function counselorReply(Request $request, FormalComplaint $complaint): RedirectResponse
    {
        $this->authorizeCaseHandler($request);
        abort_unless(! $this->isDesignatedAdmin($request->user()), 403, 'Admin Utama hanya memiliki akses pemantauan baca-saja.');
        abort_unless($complaint->assigned_to_user_id === $request->user()->id, 403);

        $data = $request->validate([
            'message' => ['required', 'string', 'min:2', 'max:5000', 'regex:/\\S/'],
        ]);

        DB::transaction(function () use ($request, $complaint, $data) {
            $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($actor->status === 'approved', 403);

            if ($actor->role === UserRole::GuruBK->value) {
                // Lock the staff profile too, preventing a concurrent deactivation
                // from racing with an outgoing complaint reply.
                $staffProfile = StaffProfile::query()
                    ->where('user_id', $actor->id)
                    ->lockForUpdate()
                    ->first();

                abort_unless($staffProfile?->employment_status === 'active', 403);
            } else {
                abort_unless($actor->role === UserRole::Admin->value, 403);
            }

            $locked = FormalComplaint::query()->lockForUpdate()->findOrFail($complaint->id);
            abort_unless($locked->assigned_to_user_id === $actor->id, 403);
            abort_unless(in_array($locked->status, ['in_review', 'waiting_student'], true), 409,
                'Percakapan tidak dapat dilanjutkan karena pengaduan sudah dieskalasikan atau diselesaikan.');

            $created = FormalComplaintMessage::create([
                'formal_complaint_id' => $locked->id,
                'sender_user_id' => $actor->id,
                'message' => trim($data['message']),
            ]);

            $oldStatus = $locked->status;
            if ($locked->status === 'waiting_student') {
                $locked->status = 'in_review';
                $locked->save();
            }

            $this->audit($request, $locked, 'complaint.handler_replied',
                ['status' => $oldStatus],
                ['status' => $locked->status, 'message_id' => $created->id, 'message_length' => mb_strlen($created->message)]);

            // Persist the student notification atomically with the reply and audit.
            $locked->loadMissing('student.user');
            InAppNotification::send(
                $locked->student?->user,
                'Pesan baru dari petugas',
                'Petugas penanganan mengirim pesan pada pengaduan ' . $locked->reference_number . '. Silakan buka Riwayat Pengaduan Saya untuk membaca tanggapan.',
                route('student.complaints.index'),
                'complaint.handler_replied'
            );
        });

        return back()->with('success', 'Pesan berhasil dikirim kepada murid.');
    }

    public function counselorUpdate(Request $request, FormalComplaint $complaint): RedirectResponse
    {
        $this->authorizeCaseHandler($request);
        abort_unless(! $this->isDesignatedAdmin($request->user()), 403, 'Admin Utama hanya memiliki akses pemantauan baca-saja.');
        abort_unless($complaint->assigned_to_user_id === $request->user()->id, 403);

        $data = $request->validate([
            'status' => ['required', Rule::in(['in_review', 'waiting_student', 'resolved'])],
            'public_summary' => ['required_if:status,resolved', 'nullable', 'string', 'min:10', 'max:5000'],
            'internal_notes' => ['nullable', 'string', 'max:10000'],
        ]);

        DB::transaction(function () use ($request, $complaint, $data) {
            $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($actor->status === 'approved', 403);
            if ($actor->role === UserRole::GuruBK->value) {
                $profile = StaffProfile::query()
                    ->where('user_id', $actor->id)
                    ->lockForUpdate()
                    ->first();
                abort_unless($profile?->employment_status === 'active', 403);
            } else {
                abort_unless($actor->role === UserRole::Admin->value, 403);
            }

            $locked = FormalComplaint::query()->lockForUpdate()->findOrFail($complaint->id);
            abort_unless($locked->assigned_to_user_id === $actor->id, 403);
            abort_if($locked->status === 'escalated', 409);
            $old = $locked->only(['status', 'public_summary', 'internal_notes', 'resolved_at', 'retention_expires_at', 'retention_reminder_sent_at']);
            $locked->fill($data);
            $locked->resolved_at = $data['status'] === 'resolved' ? now() : null;
            $locked->retention_expires_at = $data['status'] === 'resolved' ? now()->addMonths(6) : null;
            $locked->retention_reminder_sent_at = null;
            $locked->save();
            $this->audit($request, $locked, 'complaint.updated', $old,
                $locked->only(['status', 'public_summary', 'internal_notes', 'resolved_at', 'retention_expires_at', 'retention_reminder_sent_at']));

            $notification = match ($data['status']) {
                'waiting_student' => [
                    'title' => 'Tanggapan Anda diperlukan',
                    'message' => 'Petugas membutuhkan informasi tambahan untuk melanjutkan pengaduan Anda. Silakan buka Riwayat Pengaduan Saya dan periksa perkembangan pengaduan ' . $locked->reference_number . '.',
                    'type' => 'complaint.waiting_student',
                ],
                'resolved' => [
                    'title' => 'Pengaduan telah diselesaikan',
                    'message' => 'Petugas sekolah telah menyelesaikan penanganan pengaduan ' . $locked->reference_number . '. Silakan buka Riwayat Pengaduan Saya untuk membaca ringkasan hasil tindak lanjut.',
                    'type' => 'complaint.resolved',
                ],
                default => [
                    'title' => 'Pembaruan pengaduan',
                    'message' => 'Perkembangan pengaduan ' . $locked->reference_number . ' telah diperbarui. Silakan buka Riwayat Pengaduan Saya untuk melihat informasi terbaru.',
                    'type' => 'complaint.updated',
                ],
            };

            $locked->loadMissing('student.user');
            InAppNotification::send(
                $locked->student?->user,
                $notification['title'],
                $notification['message'],
                route('student.complaints.index'),
                $notification['type']
            );
        });

        return back()->with('success', 'Perkembangan pengaduan berhasil disimpan.');
    }

    public function counselorEscalate(Request $request, FormalComplaint $complaint): RedirectResponse
    {
        $this->authorizeCaseHandler($request);
        abort_unless(! $this->isDesignatedAdmin($request->user()), 403, 'Admin Utama hanya memiliki akses pemantauan baca-saja.');
        abort_unless($complaint->assigned_to_user_id === $request->user()->id, 403);

        $data = $request->validate([
            'escalation_note' => ['required', 'string', 'min:20', 'max:5000'],
        ]);

        DB::transaction(function () use ($request, $complaint, $data) {
            $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($actor->status === 'approved', 403);

            if ($actor->role === UserRole::GuruBK->value) {
                $profile = StaffProfile::query()
                    ->where('user_id', $actor->id)
                    ->lockForUpdate()
                    ->first();
                abort_unless($profile?->employment_status === 'active', 403);
            } else {
                abort_unless($actor->role === UserRole::Admin->value, 403);
            }

            $locked = FormalComplaint::query()->lockForUpdate()->findOrFail($complaint->id);
            abort_unless($locked->assigned_to_user_id === $actor->id, 403);
            abort_if(in_array($locked->status, ['resolved', 'escalated'], true), 409);
            $old = $locked->only(['status', 'escalated_at', 'escalation_note']);
            $locked->forceFill([
                'status' => 'escalated',
                'escalated_at' => now(),
                'escalation_note' => $data['escalation_note'],
            ])->save();
            $this->audit($request, $locked, 'complaint.escalated', $old,
                $locked->only(['status', 'escalated_at', 'escalation_note']));

            // Keep escalation alerts consistent with the status change and audit.
            User::query()
                ->where('role', UserRole::Principal->value)
                ->where('status', 'approved')
                ->orderBy('id')
                ->get()
                ->each(fn (User $principal) => InAppNotification::send(
                    $principal,
                    'Kasus baru dieskalasikan',
                    'Ada pengaduan yang memerlukan tindak lanjut Kepala Sekolah.',
                    route('principal.complaints.index'),
                    'complaint.escalated'
                ));

            $locked->loadMissing('student.user');
            InAppNotification::send(
                $locked->student?->user,
                'Pengaduan diteruskan',
                'Pengaduan Anda diteruskan untuk tindak lanjut lebih lanjut.',
                route('student.complaints.index'),
                'complaint.escalated'
            );
        });

        return redirect()->route($request->user()->role === UserRole::Admin->value ? 'admin.complaints.index' : 'guru-bk.complaints.index')
            ->with('success', 'Pengaduan telah dieskalasikan kepada Kepala Sekolah.');
    }

    public function downloadEvidence(Request $request, FormalComplaint $complaint)
    {
        $actorId = $request->user()->id;

        return DB::transaction(function () use ($request, $complaint, $actorId) {
            $user = User::query()->lockForUpdate()->findOrFail($actorId);
            abort_unless($user->status === 'approved', 404);

            $lockedComplaint = FormalComplaint::query()
                ->lockForUpdate()
                ->findOrFail($complaint->id);
            abort_unless($lockedComplaint->attachment_path, 404);

            if (in_array($user->role, [UserRole::Admin->value, UserRole::GuruBK->value], true)) {
                abort_unless(
                    $user->role === UserRole::Admin->value
                    || $user->role === UserRole::GuruBK->value,
                    403
                );

                if ($user->role === UserRole::GuruBK->value) {
                    $profile = StaffProfile::query()
                        ->where('user_id', $user->id)
                        ->lockForUpdate()
                        ->first();
                    abort_unless(
                        $profile?->employment_status === 'active'
                        && $lockedComplaint->assigned_to_user_id === $user->id,
                        403
                    );
                } else {
                    $isSuperAdmin = (int) StoryIdentitySetting::query()
                        ->lockForUpdate()
                        ->value('authorized_admin_user_id') === (int) $user->id;

                    // A resolved case may be reviewed by any approved Admin.
                    // Active confidential evidence requires Admin Utama or the assigned handler.
                    abort_unless(
                        $isSuperAdmin
                        || $lockedComplaint->assigned_to_user_id === $user->id
                        || $lockedComplaint->status === 'resolved',
                        403
                    );
                }
            } elseif ($user->role === UserRole::Principal->value) {
                abort_unless($lockedComplaint->status === 'escalated', 403);
            } elseif ($user->role === UserRole::AntiBullying->value) {
                $profile = StaffProfile::query()
                    ->where('user_id', $user->id)
                    ->lockForUpdate()
                    ->first();
                $activeAssignment = $profile
                    ? FormalComplaintTeamAssignment::query()
                        ->where('formal_complaint_id', $lockedComplaint->id)
                        ->where('staff_profile_id', $profile->id)
                        ->whereNull('ended_at')
                        ->lockForUpdate()
                        ->first()
                    : null;

                abort_unless(
                    $profile?->employment_status === 'active'
                    && $lockedComplaint->status === 'escalated'
                    && $activeAssignment,
                    403
                );
            } else {
                abort(403);
            }

            abort_unless(
                Storage::disk('local')->exists($lockedComplaint->attachment_path),
                404
            );

            $this->audit($request, $lockedComplaint, 'complaint.evidence_download_requested', null, [
                'reference_number' => $lockedComplaint->reference_number,
                'actor_role' => $user->role,
            ]);

            $extension = pathinfo($lockedComplaint->attachment_path, PATHINFO_EXTENSION);
            return Storage::disk('local')->download(
                $lockedComplaint->attachment_path,
                'Bukti-' . $lockedComplaint->reference_number . '.' . $extension
            );
        });
    }

    public function downloadCaseArchive(Request $request, FormalComplaint $complaint)
    {
        $actorId = $request->user()->id;

        $archive = DB::transaction(function () use ($request, $complaint, $actorId) {
            $actor = User::query()->lockForUpdate()->findOrFail($actorId);
            abort_unless($actor->status === 'approved', 403);

            if ($actor->role === UserRole::GuruBK->value) {
                $profile = StaffProfile::query()
                    ->where('user_id', $actor->id)
                    ->lockForUpdate()
                    ->first();
                abort_unless($profile?->employment_status === 'active', 403);
            } elseif ($actor->role !== UserRole::Admin->value) {
                abort(403);
            }

            $lockedComplaint = FormalComplaint::query()
                ->lockForUpdate()
                ->findOrFail($complaint->id);

            if ($actor->role === UserRole::GuruBK->value) {
                abort_unless($lockedComplaint->assigned_to_user_id === $actor->id, 403);
            } else {
                $setting = StoryIdentitySetting::query()->lockForUpdate()->first();
                $isSuperAdmin = $setting
                    && (int) $setting->authorized_admin_user_id === (int) $actor->id;
                abort_unless(
                    $isSuperAdmin
                    || $lockedComplaint->assigned_to_user_id === $actor->id
                    || $lockedComplaint->status === 'resolved',
                    403
                );
            }

            $this->audit($request, $lockedComplaint, 'complaint.archive_download_requested', null, [
                'reference_number' => $lockedComplaint->reference_number,
                'actor_role' => $actor->role,
                'format' => 'pdf',
                'confidential' => true,
            ]);

            $lines = [
                    'Nomor Pengaduan: ' . $lockedComplaint->reference_number,
                    'Tanggal dibuat: ' . $lockedComplaint->created_at?->format('d-m-Y H:i:s'),
                    'Status: ' . str_replace('_', ' ', ucfirst($lockedComplaint->status)),
                    'Kategori: ' . $lockedComplaint->category,
                    '',
                    'IDENTITAS DAN URAIAN PENGADUAN',
                    'Judul: ' . $lockedComplaint->title,
                    'Deskripsi: ' . $lockedComplaint->description,
                    '',
                    'TINDAK LANJUT PENANGANAN',
                    'Ringkasan untuk murid: ' . ($lockedComplaint->public_summary ?: 'Belum tersedia'),
                    'Catatan internal: ' . ($lockedComplaint->internal_notes ?: 'Tidak ada'),
                    'Catatan eskalasi: ' . ($lockedComplaint->escalation_note ?: 'Tidak ada'),
                    'Tanggal penyelesaian: ' . ($lockedComplaint->resolved_at?->format('d-m-Y H:i:s') ?? 'Belum diselesaikan'),
                    '',
                    'CATATAN PRIVASI: Dokumen ini memuat informasi penanganan pengaduan dan hanya boleh digunakan oleh petugas yang memiliki kewenangan sesuai penugasan serta kebijakan perlindungan data sekolah.',
                ];

            return [
                'reference_number' => $lockedComplaint->reference_number,
                'pdf' => \App\Support\NawaraPdfReport::render(
                    $lines,
                    true,
                    'ARSIP PENANGANAN PENGADUAN',
                    'RAHASIA - DOKUMEN INVESTIGASI KASUS'
                ),
            ];
        });

        $pdf = $archive['pdf'];

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="NAWARA-' . $archive['reference_number'] . '.pdf"',
            'Cache-Control' => 'private, no-store, no-cache, must-revalidate',
            'Pragma' => 'no-cache',
            'Expires' => '0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function adminIndex(Request $request): View
    {
        abort_unless($request->user()->role === UserRole::Admin->value && $request->user()->status === 'approved', 403);

        return view('guru-bk.complaints.index', [
            'complaints' => FormalComplaint::query()
                ->where('assigned_to_user_id', $request->user()->id)
                ->whereIn('status', ['submitted', 'in_review', 'waiting_student'])
                ->with('student.user')
                ->latest()
                ->paginate(15),
        ]);
    }


    public function adminMonitoringIndex(Request $request): View
    {
        abort_unless($request->user()->role === UserRole::Admin->value && $request->user()->status === 'approved', 403);

        $complaints = FormalComplaint::query()
            ->with(['student.user', 'assignee', 'teamAssignments.staffProfile.user'])
            ->latest()
            ->paginate(20);

        AuditLog::create([
            'actor_user_id' => $request->user()->id,
            'event' => 'complaint.admin_monitoring_viewed',
            'subject_type' => FormalComplaint::class,
            'subject_id' => null,
            'old_values' => null,
            'new_values' => [
                'page' => $complaints->currentPage(),
                'per_page' => $complaints->perPage(),
                'total_records' => $complaints->total(),
            ],
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 1000),
            'created_at' => now(),
        ]);

        return view('admin.complaints.monitoring', compact('complaints'));
    }

    private function isDesignatedAdmin(?User $user): bool
    {
        if (! $user || $user->role !== UserRole::Admin->value) {
            return false;
        }

        $designatedAdminId = StoryIdentitySetting::query()->whereKey(1)->value('authorized_admin_user_id');

        return $designatedAdminId !== null && (int) $designatedAdminId === (int) $user->id;
    }

    private function authorizeCaseHandler(Request $request): void
    {
        $user = $request->user();
        abort_unless($user && $user->status === 'approved', 403);

        if ($user->role === UserRole::Admin->value) {
            return;
        }

        abort_unless($user->role === UserRole::GuruBK->value, 403);

        // Read the persisted profile directly; do not authorize using a
        // potentially stale, previously loaded Eloquent relationship.
        $activeProfileExists = StaffProfile::query()
            ->where('user_id', $user->id)
            ->where('employment_status', 'active')
            ->exists();

        abort_unless(
            $activeProfileExists,
            403,
            'Akses penanganan pengaduan hanya tersedia bagi Guru BK dengan profil kepegawaian aktif.'
        );
    }

    public function antiBullyingUpdate(Request $request, FormalComplaintTeamAssignment $assignment): RedirectResponse
    {
        $profile = $request->user()->staffProfile;
        abort_unless(
            $request->user()->role === UserRole::AntiBullying->value
            && $request->user()->status === 'approved'
            && $profile
            && $profile->employment_status === 'active',
            403
        );
        abort_unless($assignment->staff_profile_id === $profile->id && $assignment->ended_at === null, 403);
        abort_unless($assignment->complaint()->where('status', 'escalated')->exists(), 403);

        $data = $request->validate([
            'status' => ['required', Rule::in(['in_progress', 'completed'])],
            'progress_note' => ['required', 'string', 'min:10', 'max:5000'],
        ]);

        $becameCompleted = DB::transaction(function () use ($request, $assignment, $data) {
            $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless(
                $actor->role === UserRole::AntiBullying->value
                && $actor->status === 'approved',
                403
            );

            // Lock the staff profile after the account, matching the
            // deactivation and assignment flows' User -> StaffProfile order.
            $profile = StaffProfile::query()
                ->where('user_id', $actor->id)
                ->lockForUpdate()
                ->first();
            abort_unless($profile?->employment_status === 'active', 403);

            $locked = FormalComplaintTeamAssignment::query()->lockForUpdate()->findOrFail($assignment->id);
            $complaint = FormalComplaint::query()->lockForUpdate()->findOrFail($locked->formal_complaint_id);
            abort_unless(
                $locked->staff_profile_id === $profile->id
                && $locked->ended_at === null
                && $complaint->status === 'escalated',
                403
            );
            $old = $locked->only(['status', 'progress_note']);
            $locked->forceFill([
                'status' => $data['status'],
                'progress_note' => $data['progress_note'],
                'last_updated_at' => now(),
            ])->save();
            $this->audit($request, $complaint, 'complaint.anti_bullying_progress_updated', $old,
                $locked->only(['status', 'progress_note']));

            // Notifications share the transaction with the assignment progress and audit.
            $complaint->loadMissing('assignee', 'student.user');
            User::query()
                ->where('role', UserRole::Principal->value)
                ->where('status', 'approved')
                ->orderBy('id')
                ->get()
                ->each(fn (User $principal) => InAppNotification::send(
                    $principal,
                    'Perkembangan Tim Anti-Bullying',
                    'Tim Anti-Bullying memperbarui perkembangan pada kasus yang sedang ditangani.',
                    route('principal.complaints.index'),
                    'complaint.team_progress_updated'
                ));

            $assignee = $complaint->assignee;
            InAppNotification::send(
                $assignee,
                'Pembaruan penanganan kasus',
                'Tim Anti-Bullying memperbarui perkembangan pada pengaduan yang menjadi tanggung jawab Anda.',
                $assignee?->role === UserRole::Admin->value
                    ? route('admin.complaints.show', $complaint)
                    : route('guru-bk.complaints.show', $complaint),
                'complaint.team_progress_updated'
            );

            $allActiveMembersCompleted = $complaint->teamAssignments()
                ->whereNull('ended_at')
                ->exists()
                && !$complaint->teamAssignments()
                    ->whereNull('ended_at')
                    ->where('status', '!=', 'completed')
                    ->exists();

            if ($old['status'] !== 'completed' && $locked->status === 'completed' && $allActiveMembersCompleted) {
                InAppNotification::send(
                    $complaint->student?->user,
                    'Pembaruan tindak lanjut pengaduan',
                    'Tahap penanganan oleh Tim Anti-Bullying telah selesai. Petugas sekolah akan mengoordinasikan tindak lanjut berikutnya.',
                    route('student.complaints.index'),
                    'complaint.team_review_completed'
                );
            }
        });

        return back()->with('success', 'Perkembangan Tim Anti-Bullying berhasil disimpan.');
    }

    public function principalIndex(Request $request): View
    {
        abort_unless(
            $request->user()->role === UserRole::Principal->value
            && $request->user()->status === 'approved',
            403
        );

        $complaints = FormalComplaint::query()
            ->where('status', 'escalated')
            ->with('student.user', 'assignee', 'assigner', 'teamAssignments.staffProfile.user')
            ->latest('escalated_at')
            ->paginate(15);

        $eligibleHandlers = User::query()
            ->where('role', UserRole::GuruBK->value)
            ->where('status', 'approved')
            ->whereHas('staffProfile', fn ($query) => $query->where('employment_status', 'active'))
            ->orderBy('name')
            ->get();

        if ($eligibleHandlers->isEmpty()) {
            $designatedAdminId = StoryIdentitySetting::query()->whereKey(1)->value('authorized_admin_user_id');
            $eligibleHandlers = User::query()
                ->where('role', UserRole::Admin->value)
                ->where('status', 'approved')
                ->when($designatedAdminId !== null, fn ($query) => $query->where('id', '!=', $designatedAdminId))
                ->orderBy('name')
                ->get();
        }

        AuditLog::create([
            'actor_user_id' => $request->user()->id,
            'event' => 'complaint.principal_monitoring_viewed',
            'subject_type' => FormalComplaint::class,
            'subject_id' => null,
            'old_values' => [],
            'new_values' => ['page' => $complaints->currentPage(), 'per_page' => $complaints->perPage(), 'total_records' => $complaints->total()],
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 1000),
            'created_at' => now(),
        ]);

        return view('principal.complaints.index', compact('complaints', 'eligibleHandlers'));
    }

    public function principalAssignCounselor(Request $request, FormalComplaint $complaint): RedirectResponse
    {
        abort_unless(
            $request->user()->role === UserRole::Principal->value
            && $request->user()->status === 'approved'
            && $complaint->status === 'escalated'
            && $complaint->escalated_at !== null,
            403
        );

        $data = $request->validate([
            'assigned_to_user_id' => ['required', 'integer', 'exists:users,id'],
            'assignment_reason' => ['required', 'string', 'min:10', 'max:1500'],
        ]);

        DB::transaction(function () use ($request, $complaint, $data) {
            $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless(
                $actor->role === UserRole::Principal->value && $actor->status === 'approved',
                403
            );

            $locked = FormalComplaint::query()->lockForUpdate()->findOrFail($complaint->id);
            abort_unless($locked->status === 'escalated' && $locked->escalated_at !== null, 403);

            $target = User::query()->lockForUpdate()->findOrFail($data['assigned_to_user_id']);
            abort_unless($target->status === 'approved', 422);

            if ($target->role === UserRole::GuruBK->value) {
                $profile = StaffProfile::query()
                    ->where('user_id', $target->id)
                    ->lockForUpdate()
                    ->first();
                abort_unless($profile?->employment_status === 'active', 422);
            } elseif ($target->role === UserRole::Admin->value) {
                $designatedAdminId = StoryIdentitySetting::query()->whereKey(1)->value('authorized_admin_user_id');
                abort_unless(
                    (int) $designatedAdminId !== (int) $target->id,
                    422,
                    'Admin Utama memiliki kewenangan pemantauan baca-saja dan tidak dapat ditetapkan sebagai petugas pengganti.'
                );

                $activeCounselorExists = StaffProfile::query()
                    ->where('employment_status', 'active')
                    ->whereHas('user', fn ($query) => $query
                        ->where('role', UserRole::GuruBK->value)
                        ->where('status', 'approved'))
                    ->exists();

                abort_unless(
                    ! $activeCounselorExists,
                    422,
                    'Admin hanya dapat ditetapkan sebagai petugas pengganti jika tidak ada Guru BK aktif.'
                );
            } else {
                abort(422, 'Penanggung jawab harus Guru BK aktif atau Admin pengganti yang memenuhi syarat.');
            }

            $old = $locked->only([
                'assigned_to_user_id',
                'assigned_by_user_id',
                'assigned_at',
                'assignment_reason',
            ]);

            $locked->forceFill([
                'assigned_to_user_id' => $target->id,
                'assigned_by_user_id' => $actor->id,
                'assigned_at' => now(),
                'assignment_reason' => $data['assignment_reason'],
            ])->save();

            $this->audit($request, $locked, 'complaint.counselor_assignment_changed', $old, [
                'assigned_to_user_id' => $target->id,
                'assigned_by_user_id' => $actor->id,
                'assignment_reason' => $data['assignment_reason'],
                'assignee_role' => $target->role,
            ]);

            InAppNotification::send(
                $target,
                'Penugasan pengaduan formal',
                'Anda ditetapkan sebagai penanggung jawab pengaduan ' . $locked->reference_number . '.',
                '/notifikasi',
                'complaint.counselor_assigned'
            );
        });

        return redirect()->route('principal.complaints.index')
            ->with('success', 'Penanggung jawab Guru BK berhasil ditetapkan atau diperbarui.');
    }

    public function principalAssignTeam(Request $request, FormalComplaint $complaint): RedirectResponse
    {
        abort_unless(
            $request->user()->role === UserRole::Principal->value
            && $request->user()->status === 'approved'
            && $complaint->status === 'escalated'
            && $complaint->escalated_at !== null,
            403
        );
        $data = $request->validate([
            'staff_profile_ids' => ['required', 'array', 'min:1'],
            'staff_profile_ids.*' => ['required', 'integer', 'distinct', 'exists:staff_profiles,id'],
        ]);

        DB::transaction(function () use ($request, $complaint, $data) {
            $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless(
                $actor->role === UserRole::Principal->value
                && $actor->status === 'approved',
                403
            );

            // Lock selected accounts before their profiles, matching the
            // deactivation flow's User -> StaffProfile order. This prevents a
            // team member from being disabled between eligibility checks and
            // the creation of an active case assignment.
            $selectedUsers = StaffProfile::query()
                ->whereIn('id', $data['staff_profile_ids'])
                ->orderBy('user_id')
                ->pluck('user_id');

            $lockedUsers = User::query()
                ->whereIn('id', $selectedUsers)
                ->where('role', UserRole::AntiBullying->value)
                ->where('status', 'approved')
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('id');

            $profiles = StaffProfile::query()
                ->whereIn('id', $data['staff_profile_ids'])
                ->whereIn('user_id', $lockedUsers)
                ->where('employment_status', 'active')
                ->orderBy('user_id')
                ->lockForUpdate()
                ->get();

            abort_unless($profiles->count() === count($data['staff_profile_ids']), 422);

            $locked = FormalComplaint::query()->lockForUpdate()->findOrFail($complaint->id);
            abort_unless($locked->status === 'escalated' && $locked->escalated_at !== null, 403);

            $activeAssignments = FormalComplaintTeamAssignment::query()
                ->where('formal_complaint_id', $locked->id)
                ->whereNull('ended_at')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            $oldIds = $activeAssignments->pluck('staff_profile_id')->all();

            foreach ($activeAssignments as $activeAssignment) {
                $activeAssignment->forceFill([
                    'ended_at' => now(),
                ])->save();
            }

            foreach ($profiles as $profile) {
                FormalComplaintTeamAssignment::create([
                    'formal_complaint_id' => $locked->id,
                    'staff_profile_id' => $profile->id,
                    'assigned_by_user_id' => $request->user()->id,
                    'assigned_at' => now(),
                ]);
            }

            $this->audit($request, $locked, 'complaint.anti_bullying_team_changed',
                ['staff_profile_ids' => $oldIds],
                ['staff_profile_ids' => $profiles->pluck('id')->all()]);

            // Assignment, audit, and recipient alerts commit or roll back together.
            foreach ($profiles as $profile) {
                InAppNotification::send(
                    $profile->user,
                    'Penugasan kasus baru',
                    'Kepala Sekolah menetapkan kasus untuk ditindaklanjuti oleh Tim Anti-Bullying.',
                    route('anti-bullying.complaints.index'),
                    'complaint.team_assigned'
                );
            }

            $locked->loadMissing('student.user');
            InAppNotification::send(
                $locked->student?->user,
                'Tindak lanjut pengaduan',
                'Tim pendamping telah ditetapkan untuk menindaklanjuti pengaduan Anda.',
                route('student.complaints.index'),
                'complaint.team_assigned'
            );
        });

        return back()->with('success', 'Tim Anti-Bullying berhasil ditetapkan.');
    }

    public function antiBullyingIndex(Request $request): View
    {
        $profile = $request->user()->staffProfile;
        abort_unless(
            $request->user()->role === UserRole::AntiBullying->value
            && $request->user()->status === 'approved'
            && $profile
            && $profile->employment_status === 'active',
            403
        );

        $complaints = FormalComplaint::query()
            ->whereHas('teamAssignments', fn ($q) => $q
                ->where('staff_profile_id', $profile->id)
                ->whereNull('ended_at'))
            ->where('status', 'escalated')
            ->with('student.user', 'assignee', 'teamAssignments')
            ->latest('escalated_at')
            ->paginate(15);

        AuditLog::create([
            'actor_user_id' => $request->user()->id,
            'event' => 'complaint.anti_bullying_assigned_inbox_viewed',
            'subject_type' => FormalComplaint::class,
            'subject_id' => null,
            'old_values' => [],
            'new_values' => ['page' => $complaints->currentPage(), 'per_page' => $complaints->perPage(), 'total_records' => $complaints->total()],
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 1000),
            'created_at' => now(),
        ]);

        return view('anti-bullying.complaints.index', compact('complaints'));
    }

    private function audit(Request $request, FormalComplaint $complaint, string $event, ?array $old, ?array $new): void
    {
        AuditLog::create([
            'actor_user_id' => $request->user()->id,
            'event' => $event,
            'subject_type' => FormalComplaint::class,
            'subject_id' => $complaint->id,
            'old_values' => $old,
            'new_values' => $new,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 1000),
            'created_at' => now(),
        ]);
    }
}
