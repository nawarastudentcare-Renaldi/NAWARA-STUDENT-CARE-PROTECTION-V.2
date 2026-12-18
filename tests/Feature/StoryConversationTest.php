<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\StaffProfile;
use App\Models\StoryConversation;
use App\Models\StoryMessage;
use App\Models\StoryIdentitySetting;
use App\Models\StoryIdentityDisclosureRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StoryConversationTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, string $username): User
    {
        return User::forceCreate([
            'name' => 'Nama '.$username,
            'username' => $username,
            'email' => $username.'@example.test',
            'role' => $role,
            'status' => 'approved',
            'password' => 'Password12345',
            'must_change_password' => false,
        ]);
    }


    private function approvedDisclosureRequest(StoryConversation $conversation, User $admin): StoryIdentityDisclosureRequest
    {
        $existing = StoryIdentityDisclosureRequest::query()
            ->where('story_conversation_id', $conversation->id)
            ->where('status', 'approved')
            ->where('reviewed_by_user_id', $admin->id)
            ->first();

        if ($existing) {
            return $existing;
        }

        return StoryIdentityDisclosureRequest::query()->forceCreate([
            'story_conversation_id' => $conversation->id,
            'requested_by_user_id' => $admin->id,
            'reviewed_by_user_id' => $admin->id,
            'status' => 'approved',
            'reason' => 'Permohonan resmi untuk kepentingan keselamatan murid.',
            'document_path' => 'story-identity-disclosure-requests/test.pdf',
            'document_original_name' => 'berita-acara.pdf',
            'reviewed_at' => now(),
        ]);
    }

    private function student(): User
    {
        $user = $this->user('student', 'murid-cerita');
        $user->student()->create([
            'nis' => 'NIS-CERITA-01',
            'gender' => 'P',
            'program' => 'bilingual',
            'enrollment_status' => 'active',
        ]);

        return $user;
    }

    private function counselor(string $username = 'bk-cerita'): User
    {
        $user = $this->user('guru_bk', $username);
        $user->staffProfile()->create(['employment_status' => 'active']);

        return $user;
    }


    private function notificationIdForEvent(int $userId, string $event): string
    {
        $notice = DB::table('notifications')
            ->where('notifiable_type', User::class)
            ->where('notifiable_id', $userId)
            ->get()
            ->first(fn ($item) => (json_decode($item->data, true)['event'] ?? null) === $event);

        return (string) ($notice?->id ?? '');
    }

    public function test_admin_utama_can_monitor_story_history_but_cannot_reply_as_substitute(): void
    {
        $student = $this->student();
        $counselor = $this->counselor('bk-admin-utama-readonly');
        $designatedAdmin = $this->user('admin', 'admin-utama-story-readonly');

        StoryIdentitySetting::query()->forceCreate([
            'id' => 1,
            'code_hash' => Hash::make('KodeRahasia-NAWARA-2026'),
            'authorized_admin_user_id' => $designatedAdmin->id,
            'changed_by_user_id' => $designatedAdmin->id,
        ]);

        $this->actingAs($student)->post(route('student.stories.store'), [
            'counselor_staff_profile_id' => $counselor->staffProfile->id,
            'is_anonymous' => '1',
            'message' => 'Riwayat cerita untuk pemantauan Admin Utama secara baca-saja.',
        ])->assertRedirect();

        $conversation = StoryConversation::query()->firstOrFail();
        $counselor->staffProfile()->update(['employment_status' => 'inactive']);

        $this->actingAs($designatedAdmin)
            ->get(route('admin.stories.show', $conversation))
            ->assertOk()
            ->assertSee('Riwayat cerita untuk pemantauan Admin Utama secara baca-saja.')
            ->assertDontSee('Kirim Balasan sebagai Admin Pengganti');

        $this->actingAs($designatedAdmin)
            ->post(route('admin.stories.substitute-reply', $conversation), [
                'message' => 'Admin Utama tidak boleh membalas atas nama petugas.',
            ])
            ->assertForbidden();
    }

    public function test_student_can_create_anonymous_story_and_choose_active_counselor(): void
    {
        $student = $this->student();
        $counselor = $this->counselor();

        $this->actingAs($student)->post(route('student.stories.store'), [
            'counselor_staff_profile_id' => $counselor->staffProfile->id,
            'is_anonymous' => '1',
            'message' => 'Saya ingin bercerita tentang sesuatu.',
        ])->assertRedirect();

        $conversation = StoryConversation::firstOrFail();
        $this->assertSame($student->student->id, $conversation->student_id);
        $this->assertSame($counselor->staffProfile->id, $conversation->counselor_staff_profile_id);
        $this->assertTrue($conversation->is_anonymous);
        $this->assertSame($student->id, $conversation->messages()->firstOrFail()->sender_user_id);
        $this->assertDatabaseHas('audit_logs', ['event' => 'story.created']);
        $storyNotice = DB::table('notifications')
            ->where('notifiable_type', User::class)
            ->where('notifiable_id', $counselor->id)
            ->first();
        $this->assertNotNull($storyNotice, 'Guru BK yang dipilih harus menerima notifikasi cerita baru.');
        $this->assertSame('story.created', json_decode($storyNotice->data, true)['event']);
        $this->assertDatabaseMissing('notifications', [
            'notifiable_type' => User::class,
            'notifiable_id' => $student->id,
        ]);
    }

    public function test_student_cannot_open_another_students_story(): void
    {
        $owner = $this->student();
        $counselor = $this->counselor();
        $conversation = StoryConversation::query()->forceCreate([
            'student_id' => $owner->student->id,
            'counselor_staff_profile_id' => $counselor->staffProfile->id,
            'is_anonymous' => true,
            'status' => 'waiting_response',
        ]);

        $otherStudent = $this->user('student', 'murid-lain');
        $otherStudent->student()->create([
            'nis' => 'NIS-CERITA-02',
            'gender' => 'L',
            'program' => 'regular',
            'enrollment_status' => 'active',
        ]);

        $this->actingAs($otherStudent)
            ->get(route('student.stories.show', $conversation))
            ->assertNotFound();
    }

    public function test_inactive_student_cannot_open_or_reply_to_existing_story(): void
    {
        $student = $this->student();
        $counselor = $this->counselor('bk-alumni-story');
        $conversation = StoryConversation::query()->forceCreate([
            'student_id' => $student->student->id,
            'counselor_staff_profile_id' => $counselor->staffProfile->id,
            'is_anonymous' => true,
            'status' => 'waiting_response',
        ]);

        $student->student->update(['enrollment_status' => 'alumni']);

        $this->actingAs($student)->get(route('student.stories.show', $conversation))
            ->assertNotFound();

        $this->actingAs($student)->post(route('student.stories.reply', $conversation), [
            'message' => 'Pesan setelah status murid menjadi alumni.',
        ])->assertNotFound();

        $this->assertDatabaseCount('story_messages', 0);
    }

    public function test_counselor_can_only_view_stories_assigned_to_their_profile(): void
    {
        $student = $this->student();
        $assigned = $this->counselor('bk-assigned');
        $other = $this->counselor('bk-other');
        $conversation = StoryConversation::query()->forceCreate([
            'student_id' => $student->student->id,
            'counselor_staff_profile_id' => $assigned->staffProfile->id,
            'is_anonymous' => true,
            'status' => 'waiting_response',
        ]);

        $this->actingAs($other)
            ->get(route('guru-bk.stories.show', $conversation))
            ->assertNotFound();

        $this->actingAs($assigned)
            ->get(route('guru-bk.stories.show', $conversation))
            ->assertOk()
            ->assertSee('Murid Anonim')
            ->assertDontSee($student->name);

        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $assigned->id,
            'event' => 'story.counselor_viewed',
            'subject_type' => StoryConversation::class,
            'subject_id' => $conversation->id,
        ]);
        $readLog = AuditLog::query()
            ->where('actor_user_id', $assigned->id)
            ->where('event', 'story.counselor_viewed')
            ->firstOrFail();
        $this->assertTrue($readLog->new_values['is_anonymous']);
        $this->assertArrayNotHasKey('student_id', $readLog->new_values);
    }



    public function test_student_and_assigned_counselor_can_exchange_messages(): void
    {
        $student = $this->student();
        $counselor = $this->counselor('bk-chat');
        $conversation = StoryConversation::query()->forceCreate([
            'student_id' => $student->student->id,
            'counselor_staff_profile_id' => $counselor->staffProfile->id,
            'is_anonymous' => true,
            'status' => 'waiting_response',
        ]);

        $this->actingAs($counselor)->post(route('guru-bk.stories.reply', $conversation), [
            'message' => 'Terima kasih sudah bercerita. Saya siap mendengarkan.',
        ])->assertRedirect();

        $this->assertDatabaseHas('story_messages', [
            'story_conversation_id' => $conversation->id,
            'sender_user_id' => $counselor->id,
        ]);
        $this->assertSame('waiting_student', $conversation->fresh()->status);
        $studentNotice = DB::table('notifications')
            ->where('notifiable_type', User::class)
            ->where('notifiable_id', $student->id)
            ->first();
        $this->assertNotNull($studentNotice, 'Murid harus menerima notifikasi balasan Guru BK.');
        $this->assertSame('story.counselor_replied', json_decode($studentNotice->data, true)['event']);

        $this->actingAs($student)->post(route('student.stories.reply', $conversation), [
            'message' => 'Terima kasih, Bu.',
        ])->assertRedirect();

        $this->assertDatabaseHas('story_messages', [
            'story_conversation_id' => $conversation->id,
            'sender_user_id' => $student->id,
            'message' => 'Terima kasih, Bu.',
        ]);
        $this->assertSame('waiting_response', $conversation->fresh()->status);
        $counselorNotice = DB::table('notifications')
            ->where('notifiable_type', User::class)
            ->where('notifiable_id', $counselor->id)
            ->where('id', '!=', $storyNoticeId = $this->notificationIdForEvent($counselor->id, 'story.created'))
            ->first();
        $this->assertNotNull($counselorNotice, 'Guru BK yang ditugaskan harus menerima notifikasi pesan lanjutan murid.');
        $this->assertSame('story.student_replied', json_decode($counselorNotice->data, true)['event']);
    }


    public function test_assigned_counselor_can_close_story_and_student_can_no_longer_reply(): void
    {
        $student = $this->student();
        $counselor = $this->counselor('bk-close');
        $conversation = StoryConversation::query()->forceCreate([
            'student_id' => $student->student->id,
            'counselor_staff_profile_id' => $counselor->staffProfile->id,
            'is_anonymous' => true,
            'status' => 'waiting_response',
        ]);

        $this->actingAs($counselor)->post(route('guru-bk.stories.close', $conversation), [
            'closing_note' => 'Percakapan selesai dan murid telah mendapat arahan.',
        ])->assertRedirect(route('guru-bk.stories.show', $conversation));

        $this->assertSame('closed', $conversation->fresh()->status);
        $this->assertNotNull($conversation->fresh()->closed_at);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'story.closed',
            'actor_user_id' => $counselor->id,
            'subject_id' => $conversation->id,
        ]);
        $closureAudit = AuditLog::query()
            ->where('event', 'story.closed')
            ->where('subject_id', $conversation->id)
            ->firstOrFail();
        $this->assertSame(true, $closureAudit->new_values['closing_note_recorded']);
        $this->assertArrayNotHasKey('closing_note', $closureAudit->new_values);
        $this->assertStringNotContainsString(
            'Percakapan selesai dan murid telah mendapat arahan.',
            json_encode($closureAudit->getAttributes())
        );

        $this->actingAs($student)->post(route('student.stories.reply', $conversation), [
            'message' => 'Saya ingin mengirim pesan lagi.',
        ])->assertForbidden();

        $this->actingAs($counselor)->post(route('guru-bk.stories.reply', $conversation), [
            'message' => 'Balasan setelah percakapan ditutup.',
        ])->assertForbidden();

        $this->assertDatabaseCount('story_messages', 0);
    }

    public function test_counselor_cannot_close_another_counselors_story(): void
    {
        $student = $this->student();
        $assigned = $this->counselor('bk-close-assigned');
        $other = $this->counselor('bk-close-other');
        $conversation = StoryConversation::query()->forceCreate([
            'student_id' => $student->student->id,
            'counselor_staff_profile_id' => $assigned->staffProfile->id,
            'is_anonymous' => true,
            'status' => 'waiting_response',
        ]);

        $this->actingAs($other)->post(route('guru-bk.stories.close', $conversation))
            ->assertNotFound();

        $this->assertNull($conversation->fresh()->closed_at);
    }

    public function test_admin_can_read_story_messages_without_automatically_revealing_anonymous_identity(): void
    {
        $student = $this->student();
        $counselor = $this->counselor('bk-admin-story-read');
        $admin = $this->user('admin', 'admin-story-read');
        $conversation = StoryConversation::query()->forceCreate([
            'student_id' => $student->student->id,
            'counselor_staff_profile_id' => $counselor->staffProfile->id,
            'is_anonymous' => true,
            'status' => 'waiting_response',
        ]);
        StoryMessage::query()->forceCreate([
            'story_conversation_id' => $conversation->id,
            'sender_user_id' => $student->id,
            'message' => 'ISI CERITA ANONIM YANG HANYA BOLEH DIBACA PETUGAS.',
        ]);
        StoryMessage::query()->forceCreate([
            'story_conversation_id' => $conversation->id,
            'sender_user_id' => $counselor->id,
            'message' => 'Saya siap membantu dan mendengarkan.',
        ]);

        $this->actingAs($admin)->get(route('admin.stories.show', $conversation))
            ->assertOk()
            ->assertSee('Pemantauan Admin')
            ->assertSee('Murid Anonim')
            ->assertSee('ISI CERITA ANONIM YANG HANYA BOLEH DIBACA PETUGAS.')
            ->assertSee('Saya siap membantu dan mendengarkan.')
            ->assertDontSee($student->name);

        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $admin->id,
            'event' => 'story.admin_viewed',
            'subject_id' => $conversation->id,
        ]);
        $this->assertDatabaseMissing('story_identity_access_logs', [
            'accessed_by_user_id' => $admin->id,
            'story_conversation_id' => $conversation->id,
        ]);
    }

    public function test_only_admin_can_reveal_anonymous_identity_and_access_is_audited(): void
    {
        $student = $this->student();
        $counselor = $this->counselor('bk-identity');
        $conversation = StoryConversation::query()->forceCreate([
            'student_id' => $student->student->id,
            'counselor_staff_profile_id' => $counselor->staffProfile->id,
            'is_anonymous' => true,
            'status' => 'waiting_response',
        ]);

        $this->actingAs($counselor)->post(route('admin.stories.identity.reveal', $conversation), [
            'reason' => 'Perlu pemeriksaan keselamatan murid.',
        ])->assertForbidden();

        $admin = $this->user('admin', 'admin-identity');
        StoryIdentitySetting::query()->forceCreate([
            'id' => 1,
            'code_hash' => Hash::make('KodeRahasia-Uji-2026'),
            'authorized_admin_user_id' => $admin->id,
            'changed_by_user_id' => $admin->id,
        ]);
        $this->actingAs($admin)->post(route('admin.stories.identity.reveal', $conversation), [
            'reason' => 'Perlu pemeriksaan keselamatan murid.',
            'disclosure_request_id' => $this->approvedDisclosureRequest($conversation, $admin)->id,
            'secret_code' => 'KodeRahasia-Uji-2026',
        ])->assertOk()->assertSee($student->name);

        $this->assertDatabaseHas('story_identity_access_logs', [
            'story_conversation_id' => $conversation->id,
            'accessed_by_user_id' => $admin->id,
            'reason' => 'Perlu pemeriksaan keselamatan murid.',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'story.identity_revealed',
            'actor_user_id' => $admin->id,
            'subject_id' => $conversation->id,
        ]);
    }

    public function test_anonymous_identity_reveal_requires_valid_secret_code_and_audits_failed_attempts(): void
    {
        $student = $this->student();
        $counselor = $this->counselor('bk-identity-invalid-code');
        $admin = $this->user('admin', 'admin-identity-invalid-code');
        $conversation = StoryConversation::query()->forceCreate([
            'student_id' => $student->student->id,
            'counselor_staff_profile_id' => $counselor->staffProfile->id,
            'is_anonymous' => true,
            'status' => 'waiting_response',
        ]);
        StoryIdentitySetting::query()->forceCreate([
            'id' => 1,
            'code_hash' => Hash::make('KodeRahasia-Benar-2026'),
            'authorized_admin_user_id' => $admin->id,
            'changed_by_user_id' => $admin->id,
        ]);

        $this->actingAs($admin)->post(route('admin.stories.identity.reveal', $conversation), [
            'reason' => 'Pemeriksaan keselamatan yang memerlukan identitas.',
            'disclosure_request_id' => $this->approvedDisclosureRequest($conversation, $admin)->id,
            'secret_code' => 'KodeRahasia-Salah-2026',
        ])->assertSessionHasErrors('secret_code');

        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $admin->id,
            'event' => 'story.identity_reveal_failed',
            'subject_id' => $conversation->id,
        ]);
        $this->assertDatabaseCount('story_identity_access_logs', 0);
    }

    public function test_inactive_admin_cannot_list_or_reveal_anonymous_identity(): void
    {
        $student = $this->student();
        $counselor = $this->counselor('bk-inactive-admin-identity');
        $conversation = StoryConversation::query()->forceCreate([
            'student_id' => $student->student->id,
            'counselor_staff_profile_id' => $counselor->staffProfile->id,
            'is_anonymous' => true,
            'status' => 'waiting_response',
        ]);
        $admin = $this->user('admin', 'admin-inactive-identity');
        $admin->forceFill(['status' => 'inactive'])->save();

        $this->actingAs($admin)->get(route('admin.stories.anonymous.index'))->assertUnauthorized();
        $this->actingAs($admin)->post(route('admin.stories.identity.reveal', $conversation), [
            'reason' => 'Pemeriksaan keselamatan yang memerlukan akses identitas.',
        ])->assertUnauthorized();

        $this->assertDatabaseCount('story_identity_access_logs', 0);
        $this->assertDatabaseMissing('audit_logs', [
            'event' => 'story.identity_revealed',
            'subject_id' => $conversation->id,
        ]);
    }

    public function test_admin_cannot_reveal_identity_without_a_specific_reason(): void
    {
        $student = $this->student();
        $counselor = $this->counselor('bk-identity-reason');
        $conversation = StoryConversation::query()->forceCreate([
            'student_id' => $student->student->id,
            'counselor_staff_profile_id' => $counselor->staffProfile->id,
            'is_anonymous' => true,
            'status' => 'waiting_response',
        ]);
        $admin = $this->user('admin', 'admin-no-reason');

        $this->actingAs($admin)->from(route('admin.stories.anonymous.index'))
            ->post(route('admin.stories.identity.reveal', $conversation), [
                'reason' => 'Urgent',
            ])->assertSessionHasErrors('reason');

        $this->assertDatabaseCount('story_identity_access_logs', 0);
    }

    public function test_inactive_counselor_cannot_view_reply_to_or_close_an_assigned_story(): void
    {
        $student = $this->student();
        $counselor = $this->counselor('bk-inactive-assigned');
        $conversation = StoryConversation::query()->forceCreate([
            'student_id' => $student->student->id,
            'counselor_staff_profile_id' => $counselor->staffProfile->id,
            'is_anonymous' => true,
            'status' => 'waiting_response',
        ]);

        $counselor->staffProfile->update(['employment_status' => 'inactive']);

        $this->actingAs($counselor)->get(route('guru-bk.stories.show', $conversation))
            ->assertForbidden();

        $this->actingAs($counselor)->post(route('guru-bk.stories.reply', $conversation), [
            'message' => 'Balasan oleh petugas yang sudah tidak aktif.',
        ])->assertForbidden();

        $this->actingAs($counselor)->post(route('guru-bk.stories.close', $conversation), [
            'closing_note' => 'Penutupan oleh petugas yang sudah tidak aktif.',
        ])->assertForbidden();

        $this->assertDatabaseCount('story_messages', 0);
        $this->assertNull($conversation->fresh()->closed_at);
    }

    public function test_inactive_counselor_cannot_be_selected_for_new_story(): void
    {
        $student = $this->student();
        $counselor = $this->user('guru_bk', 'bk-nonaktif');
        $counselor->staffProfile()->create(['employment_status' => 'inactive']);

        $this->actingAs($student)->from(route('student.stories.index'))
            ->post(route('student.stories.store'), [
                'counselor_staff_profile_id' => $counselor->staffProfile->id,
                'is_anonymous' => '0',
                'message' => 'Saya ingin menyampaikan cerita.',
            ])->assertNotFound();

        $this->assertDatabaseCount('story_conversations', 0);
    }
    public function test_admin_story_list_shows_metadata_without_revealing_anonymous_identity(): void
    {
        $student = $this->student();
        $counselor = $this->counselor('bk-admin-story-monitor');
        $conversation = StoryConversation::query()->forceCreate([
            'student_id' => $student->student->id,
            'counselor_staff_profile_id' => $counselor->staffProfile->id,
            'is_anonymous' => true,
            'status' => 'waiting_response',
        ]);
        $admin = $this->user('admin', 'admin-story-monitor');

        $this->actingAs($admin)->get(route('admin.stories.anonymous.index'))
            ->assertOk()
            ->assertSee('Ruang Cerita #'.$conversation->id)
            ->assertSee('Identitas dirahasiakan')
            ->assertDontSee($student->name);

        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $admin->id,
            'event' => 'story.admin_inbox_viewed',
            'subject_type' => StoryConversation::class,
            'subject_id' => null,
        ]);
        $inboxLog = AuditLog::query()
            ->where('actor_user_id', $admin->id)
            ->where('event', 'story.admin_inbox_viewed')
            ->firstOrFail();
        $this->assertSame(1, $inboxLog->new_values['total_records']);
        $this->assertArrayNotHasKey('student_id', $inboxLog->new_values);
    }

    public function test_unapproved_counselor_cannot_open_reply_to_or_close_assigned_story(): void
    {
        $student = $this->student();
        $counselor = $this->counselor('bk-pending-assigned');
        $conversation = StoryConversation::query()->forceCreate([
            'student_id' => $student->student->id,
            'counselor_staff_profile_id' => $counselor->staffProfile->id,
            'is_anonymous' => true,
            'status' => 'waiting_response',
        ]);
        $counselor->forceFill(['status' => 'pending'])->save();

        $this->actingAs($counselor)->get(route('guru-bk.stories.index'))
            ->assertUnauthorized();
        $this->actingAs($counselor)->get(route('guru-bk.stories.show', $conversation))
            ->assertUnauthorized();
        $this->actingAs($counselor)->post(route('guru-bk.stories.reply', $conversation), [
            'message' => 'Pesan dari akun yang belum disetujui.',
        ])->assertUnauthorized();
        $this->actingAs($counselor)->post(route('guru-bk.stories.close', $conversation), [
            'closing_note' => 'Penutupan dari akun yang belum disetujui.',
        ])->assertUnauthorized();

        $this->assertDatabaseCount('story_messages', 0);
        $this->assertNull($conversation->fresh()->closed_at);
    }



    public function test_admin_can_initialize_and_rotate_anonymous_identity_code_with_audit(): void
    {
        $admin = $this->user('admin', 'admin-identity-settings');
        config()->set('story_identity.code_hash', '');

        $this->actingAs($admin)->get(route('admin.story-identity-settings.edit'))
            ->assertOk()
            ->assertSee('Kode rahasia belum diatur');

        $this->actingAs($admin)->put(route('admin.story-identity-settings.update'), [
            'new_code' => 'KodeAwal-SangatAman-2026',
            'new_code_confirmation' => 'KodeAwal-SangatAman-2026',
        ])->assertRedirect(route('admin.story-identity-settings.edit'));

        $setting = StoryIdentitySetting::query()->findOrFail(1);
        $this->assertTrue(Hash::check('KodeAwal-SangatAman-2026', $setting->code_hash));
        $this->assertNotSame('KodeAwal-SangatAman-2026', $setting->code_hash);

        $this->actingAs($admin)->put(route('admin.story-identity-settings.update'), [
            'current_code' => 'KodeAwal-SangatAman-2026',
            'new_code' => 'KodePengganti-SangatAman-2026',
            'new_code_confirmation' => 'KodePengganti-SangatAman-2026',
        ])->assertRedirect(route('admin.story-identity-settings.edit'));

        $this->assertTrue(Hash::check('KodePengganti-SangatAman-2026', $setting->fresh()->code_hash));
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $admin->id,
            'event' => 'story.identity_code_initialized_or_changed',
            'subject_id' => 1,
        ]);
    }

    public function test_only_designated_admin_can_reveal_identity_or_manage_identity_code(): void
    {
        $student = $this->student();
        $counselor = $this->counselor('bk-designated-admin-only');
        $authorizedAdmin = $this->user('admin', 'admin-identity-authorized');
        $otherAdmin = $this->user('admin', 'admin-identity-other');
        $conversation = StoryConversation::query()->forceCreate([
            'student_id' => $student->student->id,
            'counselor_staff_profile_id' => $counselor->staffProfile->id,
            'is_anonymous' => true,
            'status' => 'waiting_response',
        ]);
        StoryIdentitySetting::query()->forceCreate([
            'id' => 1,
            'code_hash' => Hash::make('KodeKhusus-AdminTerpilih-2026'),
            'authorized_admin_user_id' => $authorizedAdmin->id,
            'changed_by_user_id' => $authorizedAdmin->id,
        ]);

        $this->actingAs($otherAdmin)
            ->get(route('admin.story-identity-settings.edit'))
            ->assertForbidden();

        $this->actingAs($otherAdmin)->post(route('admin.stories.identity.reveal', $conversation), [
            'reason' => 'Pemeriksaan keselamatan murid yang memerlukan identitas.',
            'disclosure_request_id' => $this->approvedDisclosureRequest($conversation, $authorizedAdmin)->id,
            'secret_code' => 'KodeKhusus-AdminTerpilih-2026',
        ])->assertForbidden();

        $this->assertDatabaseCount('story_identity_access_logs', 0);
    }

    public function test_admin_must_verify_current_identity_code_before_rotating_it(): void
    {
        $admin = $this->user('admin', 'admin-identity-settings-invalid');
        StoryIdentitySetting::query()->forceCreate([
            'id' => 1,
            'code_hash' => Hash::make('KodeSaatIni-SangatAman-2026'),
            'changed_by_user_id' => $admin->id,
        ]);

        $this->actingAs($admin)->put(route('admin.story-identity-settings.update'), [
            'current_code' => 'KodeYangSalah-SangatAman',
            'new_code' => 'KodeBaru-SangatAman-2026',
            'new_code_confirmation' => 'KodeBaru-SangatAman-2026',
        ])->assertSessionHasErrors('current_code');

        $this->assertTrue(Hash::check(
            'KodeSaatIni-SangatAman-2026',
            StoryIdentitySetting::query()->findOrFail(1)->code_hash
        ));
        $this->assertDatabaseMissing('audit_logs', [
            'event' => 'story.identity_code_initialized_or_changed',
        ]);
    }

    public function test_only_approved_admin_can_manage_anonymous_identity_code(): void
    {
        $counselor = $this->counselor('bk-identity-settings-access');

        $this->actingAs($counselor)->get(route('admin.story-identity-settings.edit'))
            ->assertForbidden();
        $this->actingAs($counselor)->put(route('admin.story-identity-settings.update'), [
            'new_code' => 'KodeBaru-SangatAman-2026',
            'new_code_confirmation' => 'KodeBaru-SangatAman-2026',
        ])->assertForbidden();

        $this->assertDatabaseCount('story_identity_settings', 0);
    }


    public function test_rotated_database_code_is_the_code_used_to_reveal_anonymous_identity(): void
    {
        $student = $this->student();
        $counselor = $this->counselor('bk-identity-rotated-code');
        $admin = $this->user('admin', 'admin-identity-rotated-code');
        $conversation = StoryConversation::query()->forceCreate([
            'student_id' => $student->student->id,
            'counselor_staff_profile_id' => $counselor->staffProfile->id,
            'is_anonymous' => true,
            'status' => 'waiting_response',
        ]);

        config()->set('story_identity.code_hash', '');
        StoryIdentitySetting::query()->forceCreate([
            'id' => 1,
            'code_hash' => Hash::make('KodeBaru-HasilRotasi-2026'),
            'authorized_admin_user_id' => $admin->id,
            'changed_by_user_id' => $admin->id,
        ]);

        $this->actingAs($admin)->post(route('admin.stories.identity.reveal', $conversation), [
            'reason' => 'Pemeriksaan keselamatan murid yang memerlukan identitas.',
            'disclosure_request_id' => $this->approvedDisclosureRequest($conversation, $admin)->id,
            'secret_code' => 'KodeLama-SudahTidakBerlaku-2026',
        ])->assertSessionHasErrors('secret_code');

        $this->assertDatabaseCount('story_identity_access_logs', 0);

        $this->actingAs($admin)->post(route('admin.stories.identity.reveal', $conversation), [
            'reason' => 'Pemeriksaan keselamatan murid yang memerlukan identitas.',
            'disclosure_request_id' => $this->approvedDisclosureRequest($conversation, $admin)->id,
            'secret_code' => 'KodeBaru-HasilRotasi-2026',
        ])->assertOk()->assertSee($student->name);

        $this->assertDatabaseHas('story_identity_access_logs', [
            'story_conversation_id' => $conversation->id,
            'accessed_by_user_id' => $admin->id,
        ]);
    }

    public function test_anonymous_identity_reveal_is_rate_limited_after_five_failed_attempts(): void
    {
        $student = $this->student();
        $counselor = $this->counselor('bk-identity-rate-limit');
        $admin = $this->user('admin', 'admin-identity-rate-limit');
        $conversation = StoryConversation::query()->forceCreate([
            'student_id' => $student->student->id,
            'counselor_staff_profile_id' => $counselor->staffProfile->id,
            'is_anonymous' => true,
            'status' => 'waiting_response',
        ]);
        StoryIdentitySetting::query()->forceCreate([
            'id' => 1,
            'code_hash' => Hash::make('KodeRahasia-Benar-2026'),
            'authorized_admin_user_id' => $admin->id,
            'changed_by_user_id' => $admin->id,
        ]);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->actingAs($admin)->post(route('admin.stories.identity.reveal', $conversation), [
                'reason' => 'Pemeriksaan keselamatan murid yang memerlukan identitas.',
                'disclosure_request_id' => $this->approvedDisclosureRequest($conversation, $admin)->id,
            'secret_code' => 'KodeRahasia-Salah-2026',
            ])->assertSessionHasErrors('secret_code');
        }

        $this->actingAs($admin)->post(route('admin.stories.identity.reveal', $conversation), [
            'reason' => 'Pemeriksaan keselamatan murid yang memerlukan identitas.',
            'disclosure_request_id' => $this->approvedDisclosureRequest($conversation, $admin)->id,
            'secret_code' => 'KodeRahasia-Benar-2026',
        ])->assertTooManyRequests();

        $this->assertDatabaseCount('story_identity_access_logs', 0);
        $this->assertSame(5, AuditLog::query()
            ->where('actor_user_id', $admin->id)
            ->where('event', 'story.identity_reveal_failed')
            ->where('subject_id', $conversation->id)
            ->count());
    }

    public function test_admin_substitute_reply_requires_inactive_assigned_counselor_and_is_audited(): void
    {
        $student = $this->student();
        $counselor = $this->counselor('bk-substitute-reply');
        $admin = $this->user('admin', 'admin-substitute-reply');
        $conversation = StoryConversation::query()->forceCreate([
            'student_id' => $student->student->id,
            'counselor_staff_profile_id' => $counselor->staffProfile->id,
            'is_anonymous' => true,
            'status' => 'waiting_response',
        ]);

        $this->actingAs($admin)->post(route('admin.stories.substitute-reply', $conversation), [
            'message' => 'Admin membantu sementara sebagai petugas pengganti.',
        ])->assertForbidden();

        $counselor->staffProfile->update(['employment_status' => 'inactive']);
        $this->actingAs($admin)->post(route('admin.stories.substitute-reply', $conversation), [
            'message' => 'Admin membantu sementara sebagai petugas pengganti.',
        ])->assertRedirect();

        $this->assertDatabaseHas('story_messages', [
            'story_conversation_id' => $conversation->id,
            'sender_user_id' => $admin->id,
            'message' => 'Admin membantu sementara sebagai petugas pengganti.',
        ]);
        $audit = AuditLog::query()->where('event', 'story.admin_substitute_replied')->firstOrFail();
        $this->assertSame($admin->id, $audit->actor_user_id);
        $this->assertTrue($audit->new_values['acting_as_substitute']);
        $this->assertArrayNotHasKey('message', $audit->new_values);
    }

    public function test_admin_cannot_close_story_while_assigned_counselor_is_active(): void
    {
        $student = $this->student();
        $counselor = $this->counselor('bk-substitute-close-active');
        $admin = $this->user('admin', 'admin-substitute-close-active');
        $conversation = StoryConversation::query()->forceCreate([
            'student_id' => $student->student->id,
            'counselor_staff_profile_id' => $counselor->staffProfile->id,
            'is_anonymous' => false,
            'status' => 'waiting_response',
        ]);

        $this->actingAs($admin)->post(route('admin.stories.substitute-close', $conversation), [
            'closing_note' => 'Tidak boleh ditutup oleh pengganti saat BK aktif.',
        ])->assertForbidden();

        $this->assertNull($conversation->fresh()->closed_at);
        $this->assertDatabaseMissing('audit_logs', [
            'event' => 'story.admin_substitute_closed',
            'subject_id' => $conversation->id,
        ]);
    }

    public function test_admin_substitute_close_is_audited_and_closed_story_cannot_be_replied_to(): void
    {
        $student = $this->student();
        $counselor = $this->counselor('bk-substitute-close');
        $admin = $this->user('admin', 'admin-substitute-close');
        $counselor->staffProfile->update(['employment_status' => 'inactive']);
        $conversation = StoryConversation::query()->forceCreate([
            'student_id' => $student->student->id,
            'counselor_staff_profile_id' => $counselor->staffProfile->id,
            'is_anonymous' => true,
            'status' => 'waiting_response',
        ]);

        $this->actingAs($admin)->post(route('admin.stories.substitute-close', $conversation), [
            'closing_note' => 'Catatan internal penutupan pengganti.',
        ])->assertRedirect();

        $audit = AuditLog::query()->where('event', 'story.admin_substitute_closed')->firstOrFail();
        $this->assertSame($admin->id, $audit->actor_user_id);
        $this->assertTrue($audit->new_values['acting_as_substitute']);
        $this->assertTrue($audit->new_values['closing_note_recorded']);
        $this->assertArrayNotHasKey('closing_note', $audit->new_values);
        $this->assertSame('waiting_response', $audit->old_values['status']);
        $this->assertNull($audit->old_values['closed_at']);
        $this->assertFalse($audit->old_values['closing_note_recorded']);
        $this->assertStringNotContainsString('Catatan internal penutupan pengganti.', json_encode($audit->getAttributes()));

        $this->actingAs($admin)->post(route('admin.stories.substitute-reply', $conversation), [
            'message' => 'Tidak boleh setelah ditutup.',
        ])->assertForbidden();
    }

    public function test_unapproved_admin_cannot_use_story_substitute_actions(): void
    {
        $student = $this->student();
        $counselor = $this->counselor('bk-substitute-unapproved');
        $admin = $this->user('admin', 'admin-substitute-unapproved');
        $admin->forceFill(['status' => 'pending'])->save();
        $counselor->staffProfile->update(['employment_status' => 'inactive']);
        $conversation = StoryConversation::query()->forceCreate([
            'student_id' => $student->student->id,
            'counselor_staff_profile_id' => $counselor->staffProfile->id,
            'is_anonymous' => true,
            'status' => 'waiting_response',
        ]);

        $this->actingAs($admin)->post(route('admin.stories.substitute-reply', $conversation), [
            'message' => 'Tidak berwenang.',
        ])->assertUnauthorized();
        $this->assertDatabaseCount('story_messages', 0);
    }

    public function test_admin_can_substitute_when_assigned_account_is_no_longer_a_counselor(): void
    {
        $student = $this->student();
        $counselor = $this->counselor('bk-substitute-role-change');
        $admin = $this->user('admin', 'admin-substitute-role-change');
        $counselor->forceFill(['role' => 'admin'])->save();
        $conversation = StoryConversation::query()->forceCreate([
            'student_id' => $student->student->id,
            'counselor_staff_profile_id' => $counselor->staffProfile->id,
            'is_anonymous' => true,
            'status' => 'waiting_response',
        ]);

        $this->actingAs($admin)->post(route('admin.stories.substitute-reply', $conversation), [
            'message' => 'Admin mengambil alih karena akun petugas bukan lagi Guru BK.',
        ])->assertRedirect();

        $this->assertDatabaseHas('story_messages', [
            'story_conversation_id' => $conversation->id,
            'sender_user_id' => $admin->id,
            'message' => 'Admin mengambil alih karena akun petugas bukan lagi Guru BK.',
        ]);
    }


    public function test_admin_can_open_visible_story_and_see_substitute_controls_when_assigned_account_changes_role(): void
    {
        $student = $this->student();
        $counselor = $this->counselor('bk-substitute-visible-story');
        $admin = $this->user('admin', 'admin-substitute-visible-story');
        $counselor->forceFill(['role' => 'admin'])->save();

        $conversation = StoryConversation::query()->forceCreate([
            'student_id' => $student->student->id,
            'counselor_staff_profile_id' => $counselor->staffProfile->id,
            'is_anonymous' => false,
            'status' => 'waiting_response',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.stories.anonymous.index'))
            ->assertOk()
            ->assertSee('Identitas terlihat')
            ->assertSee(route('admin.stories.show', $conversation));

        $this->actingAs($admin)
            ->get(route('admin.stories.show', $conversation))
            ->assertOk()
            ->assertSee('Kirim Balasan sebagai Admin Pengganti')
            ->assertSee('Tutup Percakapan sebagai Admin Pengganti');
    }



    public function test_designated_admin_can_download_anonymous_and_confidential_investigation_exports(): void
    {
        $student = $this->student();
        $counselor = $this->counselor('bk-export-investigation');
        $admin = $this->user('admin', 'admin-export-investigation');
        $conversation = StoryConversation::query()->forceCreate([
            'student_id' => $student->student->id,
            'counselor_staff_profile_id' => $counselor->staffProfile->id,
            'is_anonymous' => true,
            'status' => 'waiting_response',
        ]);
        StoryMessage::query()->forceCreate([
            'story_conversation_id' => $conversation->id,
            'sender_user_id' => $student->id,
            'message' => 'Pesan uji investigasi rahasia.',
        ]);
        StoryIdentitySetting::query()->forceCreate([
            'id' => 1,
            'code_hash' => Hash::make('KodeExport-UjiAman-2026'),
            'authorized_admin_user_id' => $admin->id,
            'changed_by_user_id' => $admin->id,
        ]);

        $anonymousExport = $this->actingAs($admin)->get(route('admin.stories.anonymous.download'));
        $anonymousExport->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('cache-control', 'must-revalidate, no-cache, no-store, private')
            ->assertHeader('x-content-type-options', 'nosniff');
        $anonymousContent = $anonymousExport->getContent();
        $this->assertStringStartsWith('%PDF-1.4', $anonymousContent);
        $this->assertStringContainsString('NAWARA', $anonymousContent);
        $this->assertStringContainsString('STUDENT CARE & PROTECTION', $anonymousContent);
        $this->assertStringContainsString('SMP ISLAM AL AZHAR 52 BENGKULU', $anonymousContent);
        $this->assertStringContainsString('LAPORAN RUANG CERITA', $anonymousContent);
        $this->assertStringContainsString('IDENTITAS MURID TIDAK DICANTUMKAN', $anonymousContent);
        $this->assertStringContainsString('All Rights Reserved.', $anonymousContent);
        $this->assertStringContainsString('Developed by M. Renaldi A.S.', $anonymousContent);
        $this->assertStringContainsString(
            'Identitas murid dan ID akun tidak disertakan.',
            $anonymousContent
        );
        $this->assertStringNotContainsString($student->name, $anonymousContent);
        $this->assertStringNotContainsString($student->username, $anonymousContent);
        $this->assertStringNotContainsString($student->email, $anonymousContent);
        $this->assertStringNotContainsString('NIS-CERITA-01', $anonymousContent);

        $investigationExport = $this->actingAs($admin)->get(route('admin.stories.anonymous.investigation-download'));
        $investigationExport->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('cache-control', 'must-revalidate, no-cache, no-store, private')
            ->assertHeader('x-content-type-options', 'nosniff');
        $investigationContent = $investigationExport->getContent();
        $this->assertStringStartsWith('%PDF-1.4', $investigationContent);

        if (env('NAWARA_PDF_ARTIFACTS')) {
            $directory = storage_path('app/ci-pdf-samples');
            if (! is_dir($directory)) {
                mkdir($directory, 0775, true);
            }

            file_put_contents($directory.'/04-investigasi-ruang-cerita-rahasia.pdf', $investigationContent);
        }
        $this->assertStringContainsString('NAWARA', $investigationContent);
        $this->assertStringContainsString('STUDENT CARE & PROTECTION', $investigationContent);
        $this->assertStringContainsString('SMP ISLAM AL AZHAR 52 BENGKULU', $investigationContent);
        $this->assertStringContainsString('LAPORAN INVESTIGASI', $investigationContent);
        $this->assertStringContainsString('RAHASIA - DOKUMEN INVESTIGASI KASUS', $investigationContent);
        $this->assertStringContainsString('All Rights Reserved.', $investigationContent);
        $this->assertStringContainsString('Developed by M. Renaldi A.S.', $investigationContent);
        $this->assertStringNotContainsString('KHUSUS ADMIN UTAMA', $investigationContent);
        $this->assertStringContainsString($student->name, $investigationContent);
        $this->assertStringContainsString($student->username, $investigationContent);
        $this->assertStringContainsString($student->email, $investigationContent);
        $this->assertStringContainsString('ID murid internal: ' . $conversation->student_id, $investigationContent);
        $this->assertStringContainsString('NIS-CERITA-01', $investigationContent);
        $this->assertStringContainsString('Murid \\(Identitas terhubung\\)', $investigationContent);
        $this->assertStringContainsString('Pesan uji investigasi rahasia.', $investigationContent);
        $this->assertStringNotContainsString('Bukti/media:', $anonymousContent);
        $this->assertStringNotContainsString('Bukti/media:', $investigationContent);

        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $admin->id,
            'event' => 'story.anonymous_data_exported',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $admin->id,
            'event' => 'story.anonymous_investigation_exported',
        ]);
    }

    public function test_disclosure_request_submission_and_review_are_audited_and_cannot_be_reprocessed(): void
    {
        Storage::fake('local');
        $adminUtama = $this->user('admin', 'admin-alur-utama');
        $schoolAdmin = $this->user('admin', 'admin-alur-sekolah');
        StoryIdentitySetting::query()->forceCreate([
            'id' => 1,
            'code_hash' => Hash::make('KodeAlur-UjiAman-2026'),
            'authorized_admin_user_id' => $adminUtama->id,
            'changed_by_user_id' => $adminUtama->id,
        ]);
        $conversation = StoryConversation::query()->forceCreate([
            'student_id' => $this->student()->student->id,
            'counselor_staff_profile_id' => $this->counselor()->staffProfile->id,
            'is_anonymous' => true,
            'status' => 'waiting_response',
        ]);

        $submission = $this->actingAs($schoolAdmin)->post(
            route('admin.stories.identity-requests.store', $conversation),
            [
                'reason' => 'Permohonan resmi untuk pemeriksaan dugaan kekerasan.',
                'document' => UploadedFile::fake()->createWithContent('berita-acara.pdf', '%PDF-1.4 dokumen resmi uji'),
            ]
        );
        $submission->assertRedirect(route('admin.stories.show', $conversation));

        $identityRequest = StoryIdentityDisclosureRequest::query()->firstOrFail();
        $this->assertSame('pending', $identityRequest->status);
        Storage::disk('local')->assertExists($identityRequest->document_path);
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $schoolAdmin->id,
            'event' => 'story.identity_disclosure_requested',
            'subject_id' => $identityRequest->id,
        ]);

        $reviewUrl = route('admin.stories.identity-requests.review', $identityRequest);
        $this->actingAs($schoolAdmin)->patch($reviewUrl, [
            'decision' => 'approved',
            'review_note' => 'Admin sekolah mencoba memutuskan permohonan.',
        ])->assertForbidden();

        $this->assertSame('pending', $identityRequest->fresh()->status);
        $this->assertSame(0, AuditLog::query()
            ->where('event', 'story.identity_disclosure_request_decided')
            ->where('subject_id', $identityRequest->id)
            ->count());

        $this->actingAs($adminUtama)->patch($reviewUrl, [
            'decision' => 'approved',
            'review_note' => 'Dokumen dan alasan permohonan telah diperiksa.',
        ])->assertRedirect(route('admin.stories.identity-requests.show', $identityRequest));

        $identityRequest->refresh();
        $this->assertSame('approved', $identityRequest->status);
        $this->assertSame($adminUtama->id, $identityRequest->reviewed_by_user_id);
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $adminUtama->id,
            'event' => 'story.identity_disclosure_request_decided',
            'subject_id' => $identityRequest->id,
        ]);

        $this->actingAs($adminUtama)->patch($reviewUrl, [
            'decision' => 'rejected',
            'review_note' => 'Percobaan mengubah keputusan yang sudah final.',
        ])->assertStatus(409);

        $this->assertSame('approved', $identityRequest->fresh()->status);
        $this->assertSame(1, AuditLog::query()
            ->where('event', 'story.identity_disclosure_request_decided')
            ->where('subject_id', $identityRequest->id)
            ->count());
    }

    public function test_only_designated_admin_can_download_request_document_and_access_is_audited(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('story-identity-disclosure-requests/berita-acara.pdf', '%PDF-1.4 dokumen uji');

        $adminUtama = $this->user('admin', 'admin-dokumen-utama');
        $schoolAdmin = $this->user('admin', 'admin-dokumen-sekolah');
        StoryIdentitySetting::query()->forceCreate([
            'id' => 1,
            'code_hash' => Hash::make('KodeDokumen-UjiAman-2026'),
            'authorized_admin_user_id' => $adminUtama->id,
            'changed_by_user_id' => $adminUtama->id,
        ]);
        $conversation = StoryConversation::query()->forceCreate([
            'student_id' => $this->student()->student->id,
            'counselor_staff_profile_id' => $this->counselor()->staffProfile->id,
            'is_anonymous' => true,
            'status' => 'waiting_response',
        ]);
        $identityRequest = StoryIdentityDisclosureRequest::query()->forceCreate([
            'story_conversation_id' => $conversation->id,
            'requested_by_user_id' => $schoolAdmin->id,
            'status' => 'pending',
            'reason' => 'Dokumen resmi untuk pemeriksaan dugaan pelanggaran.',
            'document_path' => 'story-identity-disclosure-requests/berita-acara.pdf',
            'document_original_name' => 'berita-acara.pdf',
        ]);

        $this->actingAs($schoolAdmin)
            ->get(route('admin.stories.identity-requests.document', $identityRequest))
            ->assertForbidden();

        $this->assertDatabaseMissing('audit_logs', [
            'actor_user_id' => $schoolAdmin->id,
            'event' => 'story.identity_disclosure_document_accessed',
        ]);

        $response = $this->actingAs($adminUtama)
            ->get(route('admin.stories.identity-requests.document', $identityRequest));

        $response->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('x-content-type-options', 'nosniff')
            ->assertHeader('cache-control', 'must-revalidate, no-cache, no-store, private')
            ->assertHeader('pragma', 'no-cache')
            ->assertHeader('expires', '0');

        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $adminUtama->id,
            'event' => 'story.identity_disclosure_document_accessed',
            'subject_id' => $identityRequest->id,
        ]);
    }

    public function test_school_admin_cannot_download_confidential_anonymous_investigation_export(): void
    {
        $adminUtama = $this->user('admin', 'admin-export-main');
        $schoolAdmin = $this->user('admin', 'admin-export-school');
        StoryIdentitySetting::query()->forceCreate([
            'id' => 1,
            'code_hash' => Hash::make('KodeExport-UjiAman-2026'),
            'authorized_admin_user_id' => $adminUtama->id,
            'changed_by_user_id' => $adminUtama->id,
        ]);

        // Mengetahui URL tidak memberi Admin sekolah hak mengunduh laporan apa pun.
        $this->actingAs($schoolAdmin)
            ->get(route('admin.stories.anonymous.investigation-download'))
            ->assertForbidden();

        $this->actingAs($schoolAdmin)
            ->get(route('admin.stories.anonymous.download'))
            ->assertForbidden();

        // Percobaan yang ditolak tidak boleh tercatat sebagai ekspor berhasil.
        $this->assertDatabaseMissing('audit_logs', [
            'actor_user_id' => $schoolAdmin->id,
            'event' => 'story.anonymous_investigation_exported',
        ]);
        $this->assertDatabaseMissing('audit_logs', [
            'actor_user_id' => $schoolAdmin->id,
            'event' => 'story.anonymous_data_exported',
        ]);
    }


    public function test_anonymous_exports_require_authentication_and_do_not_create_audit_entries(): void
    {
        auth()->logout();

        $this->get(route('admin.stories.anonymous.download'))->assertRedirect();
        $this->get(route('admin.stories.anonymous.investigation-download'))->assertRedirect();

        $this->assertDatabaseMissing('audit_logs', [
            'event' => 'story.anonymous_data_exported',
        ]);
        $this->assertDatabaseMissing('audit_logs', [
            'event' => 'story.anonymous_investigation_exported',
        ]);
    }


    public function test_anonymous_pdf_export_is_rate_limited_to_five_requests_per_minute(): void
    {
        $adminUtama = $this->user('admin', 'admin-export-rate-limit');
        StoryIdentitySetting::query()->forceCreate([
            'id' => 1,
            'code_hash' => Hash::make('KodeRateLimit-UjiAman-2026'),
            'authorized_admin_user_id' => $adminUtama->id,
            'changed_by_user_id' => $adminUtama->id,
        ]);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->actingAs($adminUtama)
                ->get(route('admin.stories.anonymous.download'))
                ->assertOk();
        }

        $this->actingAs($adminUtama)
            ->get(route('admin.stories.anonymous.download'))
            ->assertStatus(429);

        $this->assertSame(5, AuditLog::query()
            ->where('actor_user_id', $adminUtama->id)
            ->where('event', 'story.anonymous_data_exported')
            ->count());
    }



    public function test_confidential_investigation_pdf_export_is_rate_limited_to_three_requests_per_minute(): void
    {
        $adminUtama = $this->user('admin', 'admin-investigation-rate-limit');
        StoryIdentitySetting::query()->forceCreate([
            'id' => 1,
            'code_hash' => Hash::make('KodeInvestigasiRate-UjiAman-2026'),
            'authorized_admin_user_id' => $adminUtama->id,
            'changed_by_user_id' => $adminUtama->id,
        ]);

        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $this->actingAs($adminUtama)
                ->get(route('admin.stories.anonymous.investigation-download'))
                ->assertOk();
        }

        $this->actingAs($adminUtama)
            ->get(route('admin.stories.anonymous.investigation-download'))
            ->assertStatus(429);

        $this->assertSame(3, AuditLog::query()
            ->where('actor_user_id', $adminUtama->id)
            ->where('event', 'story.anonymous_investigation_exported')
            ->count());
    }


    public function test_shared_pdf_renderer_uses_white_navy_and_gold_visual_system(): void
    {
        $pdf = \App\Support\NawaraPdfReport::render(['Isi laporan umum.']);

        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringContainsString('1 1 1 rg 0 0 595 842 re f Q', $pdf); // White page background.
        $this->assertStringContainsString('0.06 0.15 0.31 rg', $pdf); // Navy header.
        $this->assertStringContainsString('0.85 0.70 0.27 rg', $pdf); // Gold accent.
        $this->assertStringContainsString('/LogoNawara Do', $pdf);
        $this->assertStringContainsString('/LogoSchool Do', $pdf);
        $this->assertSame(2, substr_count($pdf, '/Subtype /Image'));
        $this->assertSame(2, substr_count($pdf, '/Filter /DCTDecode'));
        $this->assertStringContainsString('% NAWARA-DOCUMENT-TYPE: NAWARA - INTERNAL', $pdf);

        $confidentialPdf = \App\Support\NawaraPdfReport::render(['Data investigasi.'], true);
        $this->assertStringContainsString('% NAWARA-DOCUMENT-TYPE: RAHASIA - DOKUMEN INVESTIGASI KASUS', $confidentialPdf);
        $this->assertStringNotContainsString('0.819 0.574 -0.574 0.819', $confidentialPdf);
    }


    public function test_pdf_confidentiality_is_identified_without_a_diagonal_watermark(): void
    {
        $longReport = array_fill(0, 85, 'Baris laporan untuk menguji dokumen beberapa halaman.');

        $anonymousPdf = \App\Support\NawaraPdfReport::render($longReport);
        $investigationPdf = \App\Support\NawaraPdfReport::render($longReport, true);

        $this->assertSame(1, substr_count($anonymousPdf, '/Count 3'));
        $this->assertSame(3, substr_count($anonymousPdf, '% NAWARA-DOCUMENT-TYPE: NAWARA - INTERNAL'));
        $this->assertSame(3, substr_count($investigationPdf, '% NAWARA-DOCUMENT-TYPE: RAHASIA - DOKUMEN INVESTIGASI KASUS'));
        $this->assertStringNotContainsString('0.819 0.574 -0.574 0.819', $anonymousPdf);
        $this->assertStringNotContainsString('0.819 0.574 -0.574 0.819', $investigationPdf);
    }

}
