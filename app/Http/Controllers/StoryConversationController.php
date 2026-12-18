<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\StaffProfile;
use App\Models\StoryConversation;
use App\Models\StoryMessage;
use App\Models\StoryIdentityAccessLog;
use App\Models\StoryIdentitySetting;
use App\Models\StoryIdentityDisclosureRequest;
use App\Models\User;
use App\Support\InAppNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StoryConversationController extends Controller
{
    public function studentIndex(Request $request): View
    {
        $student = $request->user()->student;
        abort_unless($student && $student->enrollment_status === 'active', 403);

        $conversations = StoryConversation::query()
            ->where('student_id', $student->id)
            ->with(['counselor.user', 'messages' => fn ($query) => $query->latest()->limit(1)])
            ->latest()
            ->paginate(10);

        $counselors = User::query()
            ->where('role', 'guru_bk')
            ->where('status', 'approved')
            ->whereHas('staffProfile', fn ($query) => $query->where('employment_status', 'active'))
            ->with('staffProfile')
            ->orderBy('name')
            ->get();

        return view('student.stories.index', compact('conversations', 'counselors'));
    }

    public function studentStore(Request $request): RedirectResponse
    {
        $student = $request->user()->student;
        abort_unless($student && $student->enrollment_status === 'active', 403);

        $data = $request->validate([
            'counselor_staff_profile_id' => ['required', 'integer', 'exists:staff_profiles,id'],
            'is_anonymous' => ['required', 'boolean'],
            'message' => ['required', 'string', 'min:5', 'max:10000'],
        ]);

        $counselor = StaffProfile::query()
            ->whereKey($data['counselor_staff_profile_id'])
            ->where('employment_status', 'active')
            ->whereHas('user', fn ($query) => $query->where('role', 'guru_bk')->where('status', 'approved'))
            ->firstOrFail();

        $conversation = DB::transaction(function () use ($request, $student, $counselor, $data) {
            // Lock the account first, matching account deactivation and assignment flows.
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

            $conversation = StoryConversation::query()->forceCreate([
                'student_id' => $student->id,
                'counselor_staff_profile_id' => $lockedCounselor->id,
                'is_anonymous' => (bool) $data['is_anonymous'],
                'status' => 'waiting_response',
            ]);

            StoryMessage::query()->forceCreate([
                'story_conversation_id' => $conversation->id,
                'sender_user_id' => $request->user()->id,
                'message' => $data['message'],
            ]);

            AuditLog::create([
                'actor_user_id' => $request->user()->id,
                'event' => 'story.created',
                'subject_type' => StoryConversation::class,
                'subject_id' => $conversation->id,
                'old_values' => [],
                'new_values' => [
                    'is_anonymous' => (bool) $data['is_anonymous'],
                    'counselor_staff_profile_id' => $lockedCounselor->id,
                ],
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'created_at' => now(),
            ]);

            return $conversation;
        });

        InAppNotification::send(
            $counselor->user,
            'Cerita baru masuk',
            'Ada cerita baru yang ditujukan kepada Anda. Silakan buka Ruang Cerita untuk meninjau pesan.',
            route('guru-bk.stories.index'),
            'story.created'
        );

        return redirect()->route('student.stories.show', $conversation)
            ->with('success', 'Cerita berhasil dikirim. Guru BK pilihanmu akan menerima cerita ini.');
    }

    public function studentShow(Request $request, StoryConversation $conversation): View
    {
        $student = $request->user()->student;
        abort_unless($student && $student->enrollment_status === 'active' && $conversation->student_id === $student->id, 404);

        // Message views use sender_user_id for labels; avoid loading sender accounts,
        // which would unnecessarily expose anonymous student identities in memory.
        $conversation->load(['counselor.user', 'messages']);
        return view('student.stories.show', compact('conversation'));
    }

    public function studentReply(Request $request, StoryConversation $conversation): RedirectResponse
    {
        $student = $request->user()->student;
        abort_unless($student && $student->enrollment_status === 'active' && $conversation->student_id === $student->id, 404);

        $data = $request->validate(['message' => ['required', 'string', 'min:1', 'max:10000']]);

        DB::transaction(function () use ($request, $conversation, $data) {
            $actor = User::query()->with('student')->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless(
                $actor->role === 'student'
                && $actor->status === 'approved'
                && $actor->student
                && $actor->student->enrollment_status === 'active',
                403
            );

            $locked = StoryConversation::query()->lockForUpdate()->findOrFail($conversation->id);
            abort_unless($locked->student_id === $actor->student->id, 404);
            abort_if($locked->closed_at, 403, 'Percakapan ini sudah ditutup.');

            StoryMessage::query()->forceCreate([
                'story_conversation_id' => $locked->id,
                'sender_user_id' => $request->user()->id,
                'message' => $data['message'],
            ]);
            $locked->forceFill(['status' => 'waiting_response'])->save();
        });

        $conversation->loadMissing('counselor.user');
        InAppNotification::send(
            $conversation->counselor?->user,
            'Pesan baru di Ruang Cerita',
            'Murid mengirim pesan lanjutan di percakapan yang ditugaskan kepada Anda.',
            route('guru-bk.stories.show', $conversation),
            'story.student_replied'
        );

        return back()->with('success', 'Pesan berhasil dikirim.');
    }



    public function adminAnonymousIndex(Request $request): View
    {
        abort_unless($request->user()->status === 'approved', 401);
        abort_unless($request->user()->role === 'admin', 403);
        $conversations = StoryConversation::query()
            ->with('counselor.user')
            ->latest()
            ->paginate(15);

        // Do not even load the student relation for anonymous stories.
        $conversations->getCollection()->each(function (StoryConversation $conversation) {
            if (! $conversation->is_anonymous) {
                $conversation->load('student.user');
            }
        });

        AuditLog::create([
            'actor_user_id' => $request->user()->id,
            'event' => 'story.admin_inbox_viewed',
            'subject_type' => StoryConversation::class,
            'subject_id' => null,
            'old_values' => [],
            'new_values' => [
                'page' => $conversations->currentPage(),
                'per_page' => $conversations->perPage(),
                'total_records' => $conversations->total(),
            ],
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 1000),
            'created_at' => now(),
        ]);

        $designatedAdminId = StoryIdentitySetting::query()->whereKey(1)->value('authorized_admin_user_id');
        $isDesignatedAdmin = (int) $designatedAdminId === (int) $request->user()->id;

        return view('admin.stories.anonymous-index', compact('conversations', 'isDesignatedAdmin'));
    }

    public function downloadAnonymousData(Request $request)
    {
        $conversations = DB::transaction(function () use ($request) {
            $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($actor->status === 'approved', 401);
            abort_unless($actor->role === 'admin', 403);

            $setting = StoryIdentitySetting::query()->whereKey(1)->lockForUpdate()->first();
            abort_unless(
                $setting && (int) $setting->authorized_admin_user_id === (int) $actor->id,
                403,
                'Hanya Admin Utama yang dapat mengunduh data Ruang Cerita anonim.'
            );

            $conversations = StoryConversation::query()->where('is_anonymous', true)
                ->with(['student:id,user_id', 'counselor.user', 'messages' => fn ($query) => $query->orderBy('created_at')->orderBy('id')])
                ->orderBy('created_at')->get();

            AuditLog::create([
                'actor_user_id' => $actor->id, 'event' => 'story.anonymous_data_exported',
                'subject_type' => StoryConversation::class, 'subject_id' => null,
                'old_values' => [], 'new_values' => [
                    'conversation_count' => $conversations->count(),
                    'message_count' => $conversations->sum(fn ($item) => $item->messages->count()), 'format' => 'pdf',
                ],
                'ip_address' => $request->ip(), 'user_agent' => substr((string) $request->userAgent(), 0, 1000),
                'created_at' => now(),
            ]);

            return $conversations;
        });

        $lines = [
            'LAPORAN RUANG CERITA ANONIM', 'Dibuat: ' . now()->format('d-m-Y H:i:s'),
            'Jumlah percakapan: ' . $conversations->count(),
            'CATATAN PRIVASI: Identitas murid dan ID akun tidak disertakan. Isi pesan dapat memuat informasi pengenal diri; tinjau dan samarkan sebelum dokumen dibagikan. Bukti/media tidak disertakan.',
            str_repeat('-', 88),
        ];
        foreach ($conversations as $conversation) {
            $lines[] = 'Percakapan #' . $conversation->id . ' | ' . $conversation->created_at?->format('d-m-Y H:i:s') . ' | Status: ' . str_replace('_', ' ', $conversation->status);
            $lines[] = 'Guru BK penerima: ' . ($conversation->counselor?->user?->name ?? 'Petugas tidak tersedia');
            foreach ($conversation->messages as $message) {
                $sender = (int) $message->sender_user_id === (int) $conversation->student?->user_id
                    ? 'Murid (Anonim)' : (($conversation->counselor?->user?->id === $message->sender_user_id) ? 'Guru BK' : 'Petugas NAWARA');
                $lines[] = '[' . $message->created_at?->format('d-m-Y H:i:s') . '] ' . $sender . ': ' . $message->message;
            }
            if ($conversation->messages->isEmpty()) $lines[] = 'Belum ada pesan.';
            $lines[] = str_repeat('-', 88);
        }

        return response(\App\Support\NawaraPdfReport::render($lines), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="nawara-ruang-cerita-anonim-' . now()->format('Ymd-His') . '.pdf"',
            'Cache-Control' => 'private, no-store, no-cache, must-revalidate', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function downloadAnonymousInvestigationData(Request $request)
    {
        // Lock the actor and designation setting together so a concurrent account
        // change or Admin Utama reassignment cannot race the sensitive export.
        $conversations = DB::transaction(function () use ($request) {
            $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($actor->status === 'approved', 401);
            abort_unless($actor->role === 'admin', 403);

            $setting = StoryIdentitySetting::query()->whereKey(1)->lockForUpdate()->first();
            abort_unless(
                $setting && (int) $setting->authorized_admin_user_id === (int) $actor->id,
                403,
                'Hanya Admin Utama yang dapat mengunduh data investigasi identitas anonim.'
            );

            $conversations = StoryConversation::query()->where('is_anonymous', true)
                ->with(['student.user', 'counselor.user', 'messages' => fn ($query) => $query->orderBy('created_at')->orderBy('id')])
                ->orderBy('created_at')->get();

            AuditLog::create([
                'actor_user_id' => $actor->id, 'event' => 'story.anonymous_investigation_exported',
                'subject_type' => StoryConversation::class, 'subject_id' => null,
                'old_values' => [], 'new_values' => [
                    'conversation_count' => $conversations->count(),
                    'message_count' => $conversations->sum(fn ($item) => $item->messages->count()),
                    'format' => 'pdf', 'contains_student_identity' => true, 'confidential' => true,
                ],
                'ip_address' => $request->ip(), 'user_agent' => substr((string) $request->userAgent(), 0, 1000),
                'created_at' => now(),
            ]);

            return $conversations;
        });

        $lines = [
            'RAHASIA - DOKUMEN INVESTIGASI KASUS',
            'Berisi identitas murid dan data sensitif. Dilarang membagikan tanpa prosedur dan persetujuan resmi.',
            'Dibuat: ' . now()->format('d-m-Y H:i:s'), 'Jumlah percakapan: ' . $conversations->count(),
            str_repeat('=', 88),
        ];
        foreach ($conversations as $conversation) {
            $student = $conversation->student;
            $user = $student?->user;
            $lines[] = 'INVESTIGASI PERCAKAPAN #' . $conversation->id;
            $lines[] = 'ID murid internal: ' . ($student?->id ?? '-');
            $lines[] = 'NIS: ' . ($student?->nis ?? '-');
            $lines[] = 'Nama murid: ' . ($user?->name ?? 'Data tidak tersedia');
            $lines[] = 'Username akun: ' . ($user?->username ?? '-');
            $lines[] = 'Email akun: ' . ($user?->email ?? '-');
            $lines[] = 'Tanggal: ' . $conversation->created_at?->format('d-m-Y H:i:s') . ' | Status: ' . str_replace('_', ' ', $conversation->status);
            $lines[] = 'Guru BK penerima: ' . ($conversation->counselor?->user?->name ?? 'Petugas tidak tersedia');
            foreach ($conversation->messages as $message) {
                $sender = (int) $message->sender_user_id === (int) $user?->id
                    ? 'Murid (Identitas terhubung)' : (($conversation->counselor?->user?->id === $message->sender_user_id) ? 'Guru BK' : 'Petugas NAWARA');
                $lines[] = '[' . $message->created_at?->format('d-m-Y H:i:s') . '] ' . $sender . ': ' . $message->message;
            }
            if ($conversation->messages->isEmpty()) $lines[] = 'Belum ada pesan.';
            $lines[] = str_repeat('=', 88);
        }

        return response(\App\Support\NawaraPdfReport::render($lines, true), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="nawara-investigasi-rahasia-' . now()->format('Ymd-His') . '.pdf"',
            'Cache-Control' => 'private, no-store, no-cache, must-revalidate', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function adminShow(Request $request, StoryConversation $conversation): View
    {
        abort_unless($request->user()->status === 'approved', 401);
        abort_unless($request->user()->role === 'admin', 403);
        // Message views use sender_user_id for labels; avoid loading sender accounts,
        // which would unnecessarily expose anonymous student identities in memory.
        $conversation->load(['counselor.user', 'messages']);
        if ($conversation->is_anonymous) {
            // Only load the student foreign key needed to label messages. Never
            // hydrate the anonymous student's user account on the monitoring page.
            $conversation->load(['student:id,user_id']);
        } else {
            $conversation->load('student.user');
            $conversation->load('messages.sender');
        }

        AuditLog::create([
            'actor_user_id' => $request->user()->id,
            'event' => 'story.admin_viewed',
            'subject_type' => StoryConversation::class,
            'subject_id' => $conversation->id,
            'old_values' => [],
            'new_values' => ['is_anonymous' => (bool) $conversation->is_anonymous],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'created_at' => now(),
        ]);

        $designatedAdminId = StoryIdentitySetting::query()->whereKey(1)->value('authorized_admin_user_id');
        $isDesignatedAdmin = (int) $designatedAdminId === (int) $request->user()->id;
        $approvedDisclosureRequests = $isDesignatedAdmin
            ? $conversation->identityDisclosureRequests()->where('status', 'approved')->latest()->get()
            : collect();

        return view('admin.stories.show', compact('conversation', 'isDesignatedAdmin', 'approvedDisclosureRequests'));
    }

    public function revealAnonymousIdentity(Request $request, StoryConversation $conversation): View
    {
        abort_unless($request->user()->status === 'approved', 401);
        abort_unless($request->user()->role === 'admin', 403);
        abort_unless($conversation->is_anonymous, 422, 'Cerita ini tidak menggunakan mode anonim.');
        $designatedAdminId = StoryIdentitySetting::query()->whereKey(1)->value('authorized_admin_user_id');
        abort_if(
            $designatedAdminId !== null && (int) $designatedAdminId !== (int) $request->user()->id,
            403,
            'Hanya Admin Utama yang dapat membuka identitas anonim.'
        );

        $data = $request->validate([
            'reason' => ['required', 'string', 'min:15', 'max:1000'],
            'secret_code' => ['required', 'string', 'min:8', 'max:255'],
            'disclosure_request_id' => ['required', 'integer'],
        ]);

        $limiterKey = 'story-identity-reveal:'.$request->user()->id.':'.hash('sha256', (string) $request->ip());
        if (RateLimiter::tooManyAttempts($limiterKey, 5)) {
            abort(429, 'Batas percobaan pembukaan identitas tercapai. Silakan coba kembali setelah masa pembatasan berakhir.');
        }

        // Lock the setting while checking the code and recording access. A concurrent
        // rotation cannot slip between verification and identity disclosure.
        $student = DB::transaction(function () use ($request, $conversation, $data) {
            $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($actor->status === 'approved', 401);
            abort_unless($actor->role === 'admin', 403);

            $setting = StoryIdentitySetting::query()->whereKey(1)->lockForUpdate()->first();
            abort_unless(
                $setting
                && $setting->authorized_admin_user_id === $actor->id,
                403,
                'Hanya Admin yang ditunjuk yang dapat membuka identitas anonim.'
            );
            $codeHash = (string) $setting->code_hash;

            if ($codeHash === '' || ! Hash::check($data['secret_code'], $codeHash)) {
                return null;
            }

            $locked = StoryConversation::query()->lockForUpdate()->findOrFail($conversation->id);
            abort_unless($locked->is_anonymous, 422, 'Cerita ini tidak menggunakan mode anonim.');

            $approvedRequest = StoryIdentityDisclosureRequest::query()
                ->whereKey($data['disclosure_request_id'])
                ->where('story_conversation_id', $locked->id)
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless(
                $approvedRequest->status === 'approved'
                && (int) $approvedRequest->reviewed_by_user_id === (int) $actor->id,
                403,
                'Identitas hanya dapat dibuka berdasarkan permohonan yang telah disetujui Admin Utama.'
            );

            StoryIdentityAccessLog::query()->forceCreate([
                'story_conversation_id' => $locked->id,
                'accessed_by_user_id' => $actor->id,
                'reason' => $data['reason'],
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 1000),
                'accessed_at' => now(),
            ]);

            AuditLog::create([
                'actor_user_id' => $actor->id,
                'event' => 'story.identity_revealed',
                'subject_type' => StoryConversation::class,
                'subject_id' => $locked->id,
                'old_values' => ['is_anonymous' => true],
                'new_values' => ['reason' => $data['reason'], 'student_id' => $locked->student_id, 'disclosure_request_id' => $approvedRequest->id],
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 1000),
                'created_at' => now(),
            ]);

            return $locked->student()->with('user')->firstOrFail();
        });

        if (! $student) {
            RateLimiter::hit($limiterKey, 900);

            AuditLog::create([
                'actor_user_id' => $request->user()->id,
                'event' => 'story.identity_reveal_failed',
                'subject_type' => StoryConversation::class,
                'subject_id' => $conversation->id,
                'old_values' => [],
                'new_values' => ['reason_provided' => true, 'attempts_remaining' => RateLimiter::remaining($limiterKey, 5)],
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 1000),
                'created_at' => now(),
            ]);

            throw ValidationException::withMessages([
                'secret_code' => 'Kode rahasia tidak valid.',
            ]);
        }

        RateLimiter::clear($limiterKey);

        return view('admin.stories.identity-revealed', [
            'conversation' => $conversation,
            'student' => $student,
            'reason' => $data['reason'],
        ]);
    }

    /**
     * Admin substitute access is limited to conversations whose assigned
     * counselor account or employment profile is no longer active.
     */
    private function authorizeAdminSubstitute(Request $request, StoryConversation $conversation): void
    {
        abort_unless($request->user()->status === 'approved', 401);
        abort_unless($request->user()->role === 'admin', 403);

        $designatedAdminId = StoryIdentitySetting::query()->whereKey(1)->value('authorized_admin_user_id');
        abort_unless(
            (int) $designatedAdminId !== (int) $request->user()->id,
            403,
            'Admin Utama memiliki kewenangan pemantauan baca-saja dan tidak membalas percakapan sebagai petugas pengganti.'
        );

        $assigned = StaffProfile::query()->with('user')->findOrFail($conversation->counselor_staff_profile_id);
        abort_unless(
            $assigned->employment_status !== 'active'
            || ! $assigned->user
            || $assigned->user->role !== 'guru_bk'
            || $assigned->user->status !== 'approved',
            403,
            'Admin hanya dapat bertugas sebagai pengganti ketika Guru BK yang ditugaskan tidak tersedia.'
        );
    }

    public function adminSubstituteReply(Request $request, StoryConversation $conversation): RedirectResponse
    {
        $this->authorizeAdminSubstitute($request, $conversation);
        $data = $request->validate(['message' => ['required', 'string', 'min:1', 'max:10000']]);

        DB::transaction(function () use ($request, $conversation, $data) {
            $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($actor->status === 'approved', 401);
            abort_unless($actor->role === 'admin', 403);
            $setting = StoryIdentitySetting::query()->whereKey(1)->lockForUpdate()->first();
            abort_unless(
                ! $setting || (int) $setting->authorized_admin_user_id !== (int) $actor->id,
                403,
                'Admin Utama hanya memiliki akses pemantauan baca-saja.'
            );
            $locked = StoryConversation::query()->lockForUpdate()->findOrFail($conversation->id);
            $assignedProfile = StaffProfile::query()->findOrFail($locked->counselor_staff_profile_id);
            $assignedUser = User::query()->lockForUpdate()->find($assignedProfile->user_id);
            $assigned = StaffProfile::query()
                ->whereKey($assignedProfile->id)
                ->where('user_id', $assignedProfile->user_id)
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless(
                $assigned->employment_status !== 'active'
                || ! $assignedUser
                || $assignedUser->role !== 'guru_bk'
                || $assignedUser->status !== 'approved',
                403,
                'Guru BK yang ditugaskan masih tersedia.'
            );
            abort_if($locked->closed_at, 403, 'Percakapan ini sudah ditutup.');

            $locked->messages()->forceCreate([
                'sender_user_id' => $actor->id,
                'message' => $data['message'],
            ]);
            $locked->forceFill(['status' => 'waiting_student'])->save();

            AuditLog::create([
                'actor_user_id' => $actor->id,
                'event' => 'story.admin_substitute_replied',
                'subject_type' => StoryConversation::class,
                'subject_id' => $locked->id,
                'old_values' => [],
                'new_values' => ['message_recorded' => true, 'acting_as_substitute' => true],
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 1000),
                'created_at' => now(),
            ]);
        });

        $conversation->loadMissing('student.user');
        InAppNotification::send(
            $conversation->student?->user,
            'Balasan NAWARA tersedia',
            'Admin sedang membantu sebagai petugas pengganti Guru BK dan telah membalas Ruang Cerita Anda.',
            route('student.stories.show', $conversation),
            'story.admin_substitute_replied'
        );

        return back()->with('success', 'Balasan sebagai Admin pengganti berhasil dikirim.');
    }

    public function adminSubstituteClose(Request $request, StoryConversation $conversation): RedirectResponse
    {
        $this->authorizeAdminSubstitute($request, $conversation);
        $data = $request->validate(['closing_note' => ['nullable', 'string', 'max:2000']]);

        DB::transaction(function () use ($request, $conversation, $data) {
            $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($actor->status === 'approved', 401);
            abort_unless($actor->role === 'admin', 403);
            $setting = StoryIdentitySetting::query()->whereKey(1)->lockForUpdate()->first();
            abort_unless(
                ! $setting || (int) $setting->authorized_admin_user_id !== (int) $actor->id,
                403,
                'Admin Utama hanya memiliki akses pemantauan baca-saja.'
            );
            $locked = StoryConversation::query()->lockForUpdate()->findOrFail($conversation->id);
            $assignedProfile = StaffProfile::query()->findOrFail($locked->counselor_staff_profile_id);
            $assignedUser = User::query()->lockForUpdate()->find($assignedProfile->user_id);
            $assigned = StaffProfile::query()
                ->whereKey($assignedProfile->id)
                ->where('user_id', $assignedProfile->user_id)
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless(
                $assigned->employment_status !== 'active'
                || ! $assignedUser
                || $assignedUser->role !== 'guru_bk'
                || $assignedUser->status !== 'approved',
                403,
                'Guru BK yang ditugaskan masih tersedia.'
            );
            abort_if($locked->closed_at, 409, 'Percakapan sudah ditutup.');

            $oldValues = [
                'status' => $locked->status,
                'closed_at' => $locked->closed_at?->toISOString(),
                'closing_note_recorded' => filled($locked->closing_note),
            ];

            $locked->forceFill([
                'status' => 'closed',
                'closed_at' => now(),
                'closing_note' => $data['closing_note'] ?? null,
            ])->save();

            AuditLog::create([
                'actor_user_id' => $actor->id,
                'event' => 'story.admin_substitute_closed',
                'subject_type' => StoryConversation::class,
                'subject_id' => $locked->id,
                'old_values' => $oldValues,
                'new_values' => ['status' => 'closed', 'closing_note_recorded' => filled($locked->closing_note), 'acting_as_substitute' => true],
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 1000),
                'created_at' => now(),
            ]);
        });

        $conversation->loadMissing('student.user');
        InAppNotification::send(
            $conversation->student?->user,
            'Ruang Cerita ditutup',
            'Admin telah menutup percakapan sebagai petugas pengganti Guru BK. Riwayat tetap dapat Anda lihat.',
            route('student.stories.show', $conversation),
            'story.admin_substitute_closed'
        );

        return back()->with('success', 'Percakapan berhasil ditutup oleh Admin sebagai petugas pengganti.');
    }

    public function counselorIndex(Request $request): View
    {
        $profile = $request->user()->staffProfile;
        abort_unless($request->user()->role === 'guru_bk' && $request->user()->status === 'approved' && $profile && $profile->employment_status === 'active', 403);

        $conversations = StoryConversation::query()
            ->where('counselor_staff_profile_id', $profile->id)
            ->with(['messages' => fn ($query) => $query->latest()->limit(1)])
            ->latest()
            ->paginate(15);

        return view('guru-bk.stories.index', compact('conversations'));
    }

    public function counselorShow(Request $request, StoryConversation $conversation): View
    {
        $profile = $request->user()->staffProfile;
        abort_unless(
            $request->user()->role === 'guru_bk'
            && $request->user()->status === 'approved'
            && $profile
            && $profile->employment_status === 'active'
            && $conversation->counselor_staff_profile_id === $profile->id,
            404
        );

        // The counselor view labels messages using sender_user_id and the
        // conversation's anonymity setting; sender account records are unnecessary.
        $conversation->load('messages');
        if (! $conversation->is_anonymous) {
            $conversation->load('student.user');
        }

        AuditLog::create([
            'actor_user_id' => $request->user()->id,
            'event' => 'story.counselor_viewed',
            'subject_type' => StoryConversation::class,
            'subject_id' => $conversation->id,
            'old_values' => [],
            'new_values' => ['is_anonymous' => (bool) $conversation->is_anonymous],
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 1000),
            'created_at' => now(),
        ]);

        return view('guru-bk.stories.show', compact('conversation'));
    }

    public function counselorClose(Request $request, StoryConversation $conversation): RedirectResponse
    {
        $profile = $request->user()->staffProfile;
        abort_unless(
            $request->user()->role === 'guru_bk'
            && $request->user()->status === 'approved'
            && $profile
            && $profile->employment_status === 'active'
            && $conversation->counselor_staff_profile_id === $profile->id,
            404
        );

        $data = $request->validate([
            'closing_note' => ['nullable', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($request, $conversation, $data, $profile) {
            $actor = User::query()->with('staffProfile')->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($actor->role === 'guru_bk' && $actor->status === 'approved'
                && $actor->staffProfile?->employment_status === 'active'
                && $actor->staffProfile->id === $profile->id, 403);

            $locked = StoryConversation::query()->lockForUpdate()->findOrFail($conversation->id);
            abort_unless($locked->counselor_staff_profile_id === $actor->staffProfile->id, 404);
            abort_if($locked->closed_at, 409, 'Percakapan sudah ditutup.');

            $oldValues = [
                'status' => $locked->status,
                'closed_at' => $locked->closed_at?->toISOString(),
                'closing_note_recorded' => filled($locked->closing_note),
            ];

            $locked->forceFill([
                'status' => 'closed',
                'closed_at' => now(),
                'closing_note' => $data['closing_note'] ?? null,
            ])->save();

            AuditLog::create([
                'actor_user_id' => $request->user()->id,
                'event' => 'story.closed',
                'subject_type' => StoryConversation::class,
                'subject_id' => $locked->id,
                'old_values' => $oldValues,
                'new_values' => [
                    'status' => 'closed',
                    'closed_at' => $locked->closed_at?->toISOString(),
                    'closing_note_recorded' => filled($locked->closing_note),
                ],
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'created_at' => now(),
            ]);
        });

        $conversation->loadMissing('student.user');
        InAppNotification::send(
            $conversation->student?->user,
            'Ruang Cerita ditutup',
            'Guru BK telah menutup percakapan Ruang Cerita. Anda tetap dapat melihat riwayat percakapan.',
            route('student.stories.show', $conversation),
            'story.closed'
        );

        return redirect()->route('guru-bk.stories.show', $conversation)
            ->with('success', 'Percakapan berhasil ditutup.');
    }

    public function counselorReply(Request $request, StoryConversation $conversation): RedirectResponse
    {
        $profile = $request->user()->staffProfile;
        abort_unless(
            $request->user()->role === 'guru_bk'
            && $request->user()->status === 'approved'
            && $profile
            && $profile->employment_status === 'active'
            && $conversation->counselor_staff_profile_id === $profile->id,
            404
        );
        $data = $request->validate(['message' => ['required', 'string', 'min:1', 'max:10000']]);

        DB::transaction(function () use ($request, $conversation, $profile, $data) {
            $actor = User::query()->with('staffProfile')->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($actor->role === 'guru_bk' && $actor->status === 'approved'
                && $actor->staffProfile?->employment_status === 'active'
                && $actor->staffProfile->id === $profile->id, 403);

            $locked = StoryConversation::query()->lockForUpdate()->findOrFail($conversation->id);
            abort_unless($locked->counselor_staff_profile_id === $actor->staffProfile->id, 404);
            abort_if($locked->closed_at, 403, 'Percakapan ini sudah ditutup.');

            $locked->messages()->forceCreate([
                'sender_user_id' => $request->user()->id,
                'message' => $data['message'],
            ]);
            $locked->forceFill(['status' => 'waiting_student'])->save();
        });

        $conversation->loadMissing('student.user');
        InAppNotification::send(
            $conversation->student?->user,
            'Balasan Guru BK tersedia',
            'Guru BK telah membalas pesan Anda di Ruang Cerita.',
            route('student.stories.show', $conversation),
            'story.counselor_replied'
        );

        return back()->with('success', 'Balasan berhasil dikirim.');
    }
}
