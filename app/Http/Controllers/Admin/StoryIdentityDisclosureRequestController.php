<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\StoryConversation;
use App\Models\StoryIdentityDisclosureRequest;
use App\Models\StoryIdentitySetting;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class StoryIdentityDisclosureRequestController extends Controller
{
    public function create(Request $request, StoryConversation $conversation): View
    {
        $this->authorizeSchoolAdmin($request);

        abort_unless($conversation->is_anonymous, 404);

        return view('admin.stories.identity-request-create', compact('conversation'));
    }

    public function store(Request $request, StoryConversation $conversation): RedirectResponse
    {
        $this->authorizeSchoolAdmin($request);

        abort_unless($conversation->is_anonymous, 404);

        $data = $request->validate([
            'reason' => ['required', 'string', 'min:15', 'max:2000'],
            'document' => ['required', 'file', 'mimes:pdf', 'max:10240'],
        ]);

        $file = $request->file('document');
        $path = $file->store('story-identity-disclosure-requests', 'local');

        try {
            $disclosureRequest = StoryIdentityDisclosureRequest::query()->forceCreate([
                'story_conversation_id' => $conversation->id,
                'requested_by_user_id' => $request->user()->id,
                'status' => 'pending',
                'reason' => $data['reason'],
                'document_path' => $path,
                'document_original_name' => substr($file->getClientOriginalName(), 0, 255),
            ]);
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        AuditLog::create([
            'actor_user_id' => $request->user()->id,
            'event' => 'story.identity_disclosure_requested',
            'subject_type' => StoryIdentityDisclosureRequest::class,
            'subject_id' => $disclosureRequest->id,
            'old_values' => [],
            'new_values' => [
                'conversation_id' => $conversation->id,
                'status' => 'pending',
            ],
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 1000),
            'created_at' => now(),
        ]);

        return redirect()->route('admin.stories.show', $conversation)
            ->with('success', 'Permohonan pembukaan identitas berhasil dikirim kepada Admin Utama.');
    }


    public function index(Request $request): View
    {
        $this->authorizeDesignatedAdmin($request);

        $requests = StoryIdentityDisclosureRequest::query()
            ->with(['requestedBy:id,name,username', 'conversation:id,status,created_at'])
            ->latest()
            ->paginate(20);

        return view('admin.stories.identity-requests-index', compact('requests'));
    }

    public function show(Request $request, StoryIdentityDisclosureRequest $identityRequest): View
    {
        $this->authorizeDesignatedAdmin($request);

        $identityRequest->load([
            'requestedBy:id,name,username',
            'reviewedBy:id,name,username',
            'conversation:id,status,is_anonymous,created_at',
        ]);

        AuditLog::create([
            'actor_user_id' => $request->user()->id,
            'event' => 'story.identity_disclosure_request_reviewed_view',
            'subject_type' => StoryIdentityDisclosureRequest::class,
            'subject_id' => $identityRequest->id,
            'old_values' => [],
            'new_values' => ['status' => $identityRequest->status],
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 1000),
            'created_at' => now(),
        ]);

        return view('admin.stories.identity-request-show', compact('identityRequest'));
    }

    public function document(Request $request, StoryIdentityDisclosureRequest $identityRequest)
    {
        // Revalidate the designated Admin while holding the same locks used by
        // role/assignment changes, so a stale preflight check cannot disclose a
        // confidential investigation document after the designation changes.
        $documentPath = DB::transaction(function () use ($request, $identityRequest) {
            $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($actor->role === 'admin' && $actor->status === 'approved', 403);

            $setting = StoryIdentitySetting::query()->whereKey(1)->lockForUpdate()->first();
            abort_unless(
                $setting && (int) $setting->authorized_admin_user_id === (int) $actor->id,
                403,
                'Hanya Admin Utama yang dapat mengunduh dokumen investigasi identitas anonim.'
            );

            $lockedRequest = StoryIdentityDisclosureRequest::query()
                ->lockForUpdate()
                ->findOrFail($identityRequest->id);
            abort_unless(Storage::disk('local')->exists($lockedRequest->document_path), 404);

            AuditLog::create([
                'actor_user_id' => $actor->id,
                'event' => 'story.identity_disclosure_document_accessed',
                'subject_type' => StoryIdentityDisclosureRequest::class,
                'subject_id' => $lockedRequest->id,
                'old_values' => [],
                'new_values' => ['confidential' => true, 'format' => 'pdf'],
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 1000),
                'created_at' => now(),
            ]);

            return [
                'path' => $lockedRequest->document_path,
                'name' => basename($lockedRequest->document_original_name),
            ];
        });

        return Storage::disk('local')->download(
            $documentPath['path'],
            $documentPath['name'],
            [
                'Content-Type' => 'application/pdf',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store, no-cache, must-revalidate',
                'Pragma' => 'no-cache',
                'Expires' => '0',
            ]
        );
    }

    public function review(Request $request, StoryIdentityDisclosureRequest $identityRequest): RedirectResponse
    {
        $this->authorizeDesignatedAdmin($request);

        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected,needs_info'],
            'review_note' => ['required', 'string', 'min:10', 'max:2000'],
        ]);

        DB::transaction(function () use ($request, $identityRequest, $data) {
            $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($actor->role === 'admin' && $actor->status === 'approved', 403);

            $setting = StoryIdentitySetting::query()->whereKey(1)->lockForUpdate()->first();
            abort_unless(
                $setting && (int) $setting->authorized_admin_user_id === (int) $actor->id,
                403,
                'Hanya Admin Utama yang dapat memutuskan permohonan.'
            );

            $locked = StoryIdentityDisclosureRequest::query()->lockForUpdate()->findOrFail($identityRequest->id);
            abort_unless($locked->status === 'pending', 409, 'Permohonan ini sudah diproses.');

            $locked->forceFill([
                'status' => $data['decision'],
                'review_note' => $data['review_note'],
                'reviewed_by_user_id' => $actor->id,
                'reviewed_at' => now(),
            ])->save();

            AuditLog::create([
                'actor_user_id' => $actor->id,
                'event' => 'story.identity_disclosure_request_decided',
                'subject_type' => StoryIdentityDisclosureRequest::class,
                'subject_id' => $locked->id,
                'old_values' => ['status' => 'pending'],
                'new_values' => ['status' => $locked->status],
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 1000),
                'created_at' => now(),
            ]);
        });

        return redirect()->route('admin.stories.identity-requests.show', $identityRequest)
            ->with('success', 'Keputusan permohonan berhasil dicatat.');
    }

    private function authorizeDesignatedAdmin(Request $request): void
    {
        $setting = StoryIdentitySetting::query()->find(1);

        abort_unless(
            $request->user()?->role === 'admin'
            && $request->user()?->status === 'approved'
            && $setting
            && (int) $setting->authorized_admin_user_id === (int) $request->user()->id,
            403,
            'Halaman ini hanya dapat diakses Admin Utama.'
        );
    }

    private function authorizeSchoolAdmin(Request $request): void
    {
        abort_unless(
            $request->user()?->role === 'admin'
            && $request->user()?->status === 'approved',
            403
        );

        $designatedAdminId = StoryIdentitySetting::query()
            ->whereKey(1)
            ->value('authorized_admin_user_id');

        abort_if(
            $designatedAdminId === null || (int) $designatedAdminId === (int) $request->user()->id,
            403,
            'Hanya Admin sekolah yang dapat mengajukan permohonan kepada Admin Utama.'
        );
    }
}
