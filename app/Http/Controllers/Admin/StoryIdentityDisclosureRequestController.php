<?php

namespace App\\Http\\Controllers\\Admin;

use App\\Http\\Controllers\\Controller;
use App\\Models\\AuditLog;
use App\\Models\\StoryConversation;
use App\\Models\\StoryIdentityDisclosureRequest;
use App\\Models\\StoryIdentitySetting;
use Illuminate\\Http\\RedirectResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\Storage;
use Illuminate\\View\\View;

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
        } catch (\\Throwable $exception) {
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
