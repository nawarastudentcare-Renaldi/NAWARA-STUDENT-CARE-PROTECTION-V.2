<?php

namespace Tests\Feature;

use App\Models\AntiBullyingLesson;
use App\Models\AntiBullyingDeclaration;
use App\Models\AntiBullyingDeclarationVersion;
use App\Models\AcademicYear;
use App\Models\SchoolClass;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AntiBullyingEducationTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, string $username): User
    {
        $user = User::forceCreate([
            'name' => 'Nama '.$username,
            'username' => $username,
            'email' => $username.'@example.test',
            'role' => $role,
            'status' => 'approved',
            'password' => 'Password12345',
            'must_change_password' => false,
        ]);

        if ($role === 'guru_bk') {
            $user->staffProfile()->create(['employment_status' => 'active']);
        }

        return $user;
    }

    public function test_admin_can_create_and_publish_anti_bullying_material(): void
    {
        $admin = $this->user('admin', 'admin-edukasi-test');

        $this->actingAs($admin)->post(route('admin.anti-bullying-education.store'), [
            'title' => 'Dampak Perundungan',
            'category' => 'dampak',
            'target_grade' => 'all',
            'content' => 'Perundungan dapat membuat korban merasa takut, kehilangan rasa aman, dan kesulitan mengikuti kegiatan belajar.',
         ] )->assertRedirect(route('admin.anti-bullying-education.index'));

        $lesson = AntiBullyingLesson::firstOrFail();
        $this->assertSame('draft', $lesson->status);

        $this->actingAs($admin)->patch(route('admin.anti-bullying-education.status', $lesson))
            ->assertRedirect();

        $this->assertSame('published', $lesson->fresh()->status);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'anti_bullying.lesson_status_changed',
            'actor_user_id' => $admin->id,
            'subject_id' => $lesson->id,
        ]);
    }

    public function test_anti_bullying_material_rejects_svg_uploads(): void
    {
        Storage::fake('public');
        $admin = $this->user('admin', 'admin-reject-svg-poster');

        $this->actingAs($admin)->post(route('admin.anti-bullying-education.store'), [
            'title' => 'Materi dengan poster tidak aman',
            'category' => 'dasar',
            'target_grade' => 'all',
            'content' => 'Materi edukasi untuk menguji penolakan berkas SVG yang dapat memuat skrip.',
            'image' => UploadedFile::fake()->create('poster.svg', 10, 'image/svg+xml'),
        ])->assertSessionHasErrors('image');

        $this->assertDatabaseMissing('anti_bullying_lessons', [
            'title' => 'Materi dengan poster tidak aman',
        ]);
        $this->assertSame([], Storage::disk('public')->allFiles('anti-bullying-lessons'));
    }

    public function test_student_can_read_published_education_and_declaration_but_not_drafts(): void
    {
        $student = $this->user('student', 'murid-edukasi-test');
        $student->student()->create([
            'nis' => 'NIS-EDUKASI-TEST',
            'gender' => 'P',
            'program' => 'bilingual',
            'enrollment_status' => 'active',
        ]);
        $admin = $this->user('admin', 'admin-edukasi-publish');

        AntiBullyingLesson::create([
            'title' => 'Belajar Menjadi Saksi',
            'category' => 'saksi',
            'target_grade' => 'all',
            'content' => 'Jika melihat perundungan, jangan ikut menertawakan atau menyebarkan rekaman.',
            'status' => 'published',
            'created_by_user_id' => $admin->id,
        ]);
        AntiBullyingLesson::create([
            'title' => 'Materi Draf Rahasia',
            'category' => 'dasar',
            'target_grade' => 'all',
            'content' => 'Materi yang belum diterbitkan tidak boleh terlihat murid.',
            'status' => 'draft',
            'created_by_user_id' => $admin->id,
        ]);

        $this->actingAs($student)->get(route('student.anti-bullying-education.index'))
            ->assertOk()
            ->assertSee('Belajar Menjadi Saksi')
            ->assertSee('SAHABAT ANTI-BULLYING NAWARA')
            ->assertSee('Saya Berkomitmen')
            ->assertDontSee('Kuis Pemahaman Anti-Bullying')
            ->assertDontSee('Materi Draf Rahasia');
    }

    public function test_student_education_material_escapes_untrusted_html_content(): void
    {
        $student = $this->user('student', 'murid-edukasi-xss');
        $student->student()->create([
            'nis' => 'NIS-EDUKASI-XSS',
            'gender' => 'P',
            'program' => 'regular',
            'enrollment_status' => 'active',
        ]);
        $admin = $this->user('admin', 'admin-edukasi-xss');

        AntiBullyingLesson::create([
            'title' => 'Materi Uji Keamanan HTML',
            'category' => 'dasar',
            'target_grade' => 'all',
            'content' => 'Materi pengujian keamanan tampilan. <script>alert("xss")</script>',
            'status' => 'published',
            'created_by_user_id' => $admin->id,
        ]);

        $this->actingAs($student)->get(route('student.anti-bullying-education.index'))
            ->assertOk()
            ->assertSee('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert("xss")</script>', false);
    }

    public function test_student_can_accept_declaration_once_and_admin_can_monitor_it(): void
    {
        $student = $this->user('student', 'murid-deklarasi-test');
        $student->student()->create([
            'nis' => 'NIS-DEKLARASI-TEST',
            'gender' => 'L',
            'program' => 'bilingual',
            'enrollment_status' => 'active',
        ]);

        $this->actingAs($student)->post(route('student.anti-bullying-education.declaration.accept'), [
            'commitment' => '1',
        ])->assertRedirect(route('student.anti-bullying-education.index'));

        $this->assertDatabaseCount('anti_bullying_declarations', 1);
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $student->id,
            'event' => 'anti_bullying.declaration_accepted',
        ]);

        $this->post(route('student.anti-bullying-education.declaration.accept'), [
            'commitment' => '1',
        ])->assertRedirect();

        $this->assertDatabaseCount('anti_bullying_declarations', 1);
        $this->assertSame(
            1,
            \App\Models\AuditLog::query()
                ->where('actor_user_id', $student->id)
                ->where('event', 'anti_bullying.declaration_accepted')
                ->count()
        );

        $admin = $this->user('admin', 'admin-deklarasi-monitor');
        $this->actingAs($admin)->get(route('admin.anti-bullying-education.declaration-results'))
            ->assertOk()
            ->assertSee('Nama murid-deklarasi-test')
            ->assertSee('2026.1');
    }


    public function test_student_declaration_acceptance_record_cannot_be_modified_or_deleted(): void
    {
        $student = $this->user('student', 'murid-deklarasi-immutable-record');
        $student->student()->create([
            'nis' => 'NIS-DEKLARASI-IMMUTABLE',
            'gender' => 'P',
            'program' => 'regular',
            'enrollment_status' => 'active',
        ]);

        $this->actingAs($student)->post(route('student.anti-bullying-education.declaration.accept'), [
            'commitment' => '1',
        ])->assertRedirect();

        $record = AntiBullyingDeclaration::where('user_id', $student->id)->firstOrFail();
        $originalText = $record->declaration_text;

        try {
            $record->update(['declaration_text' => 'Teks yang dimanipulasi.']);
            $this->fail('Catatan komitmen seharusnya tidak dapat diubah.');
        } catch (\LogicException $exception) {
            $this->assertSame('Catatan komitmen deklarasi tidak dapat diubah.', $exception->getMessage());
        }

        $record->refresh();

        try {
            $record->delete();
            $this->fail('Catatan komitmen seharusnya tidak dapat dihapus.');
        } catch (\LogicException $exception) {
            $this->assertSame('Catatan komitmen deklarasi tidak dapat dihapus.', $exception->getMessage());
        }

        $this->assertDatabaseHas('anti_bullying_declarations', [
            'id' => $record->id,
            'declaration_text' => $originalText,
        ]);
    }

    public function test_inactive_student_cannot_access_education_or_accept_declaration(): void
    {
        $student = $this->user('student', 'murid-alumni-edukasi');
        $student->student()->create([
            'nis' => 'NIS-ALUMNI-EDUKASI',
            'gender' => 'P',
            'program' => 'regular',
            'enrollment_status' => 'alumni',
        ]);

        $this->actingAs($student)->get(route('student.anti-bullying-education.index'))->assertForbidden();
        $this->post(route('student.anti-bullying-education.declaration.accept'), [
            'commitment' => '1',
        ])->assertForbidden();

        $this->assertDatabaseCount('anti_bullying_declarations', 0);
    }

    public function test_declaration_requires_explicit_student_confirmation(): void
    {
        $student = $this->user('student', 'murid-deklarasi-invalid');
        $student->student()->create([
            'nis' => 'NIS-DEKLARASI-INVALID',
            'gender' => 'P',
            'program' => 'regular',
            'enrollment_status' => 'active',
        ]);

        $this->actingAs($student)->post(route('student.anti-bullying-education.declaration.accept'), [])
            ->assertSessionHasErrors('commitment');
        $this->assertDatabaseCount('anti_bullying_declarations', 0);
    }

    public function test_declaration_results_preserve_participation_of_inactive_students_and_class_snapshot(): void
    {
        $student = $this->user('student', 'murid-deklarasi-nonaktif');
        $student->student()->create([
            'nis' => 'NIS-DEKLARASI-NONAKTIF',
            'gender' => 'L',
            'program' => 'regular',
            'enrollment_status' => 'active',
        ]);

        AntiBullyingDeclaration::create([
            'user_id' => $student->id,
            'declaration_version' => '2026.1',
            'declaration_text' => 'Saya berkomitmen menjaga lingkungan sekolah aman.',
            'class_name' => 'VII-A',
            'accepted_at' => now(),
        ]);

        $student->update(['status' => 'inactive']);
        $admin = $this->user('admin', 'admin-rekap-deklarasi-nonaktif');

        $this->actingAs($admin)
            ->get(route('admin.anti-bullying-education.declaration-results', ['version' => '2026.1']))
            ->assertOk()
            ->assertSee('Nama murid-deklarasi-nonaktif')
            ->assertSee('VII-A')
            ->assertSee('1');
    }

    public function test_guru_bk_cannot_access_admin_declaration_results(): void
    {
        $bk = $this->user('guru_bk', 'bk-deklarasi-forbidden');
        $this->actingAs($bk)->get(route('admin.anti-bullying-education.declaration-results'))
            ->assertForbidden();
    }

    public function test_inactive_guru_bk_cannot_manage_anti_bullying_materials(): void
    {
        $bk = $this->user('guru_bk', 'bk-inactive-education');
        $bk->staffProfile()->create(['gender' => 'L', 'employment_status' => 'inactive']);

        $this->actingAs($bk)->get(route('guru-bk.anti-bullying-education.index'))
            ->assertForbidden();

        $this->post(route('guru-bk.anti-bullying-education.store'), [
            'title' => 'Materi dari petugas nonaktif',
            'category' => 'pencegahan',
            'target_grade' => 'all',
            'content' => 'Materi ini tidak boleh dibuat oleh akun Guru BK dengan status kepegawaian nonaktif.',
        ])->assertForbidden();

        $this->assertDatabaseMissing('anti_bullying_lessons', [
            'title' => 'Materi dari petugas nonaktif',
        ]);
    }

    public function test_guru_bk_can_manage_anti_bullying_lessons_and_view_declaration_results(): void
    {
        $bk = $this->user('guru_bk', 'bk-edukasi-manager');
        $bk->staffProfile()->create(['gender' => 'L', 'employment_status' => 'active']);

        $this->actingAs($bk)->get(route('guru-bk.anti-bullying-education.index'))
            ->assertOk()
            ->assertSee('Tambah Materi')
            ->assertSee('Lihat Rekap Deklarasi');

        $this->get(route('guru-bk.anti-bullying-education.create'))->assertOk();

        $this->post(route('guru-bk.anti-bullying-education.store'), [
            'title' => 'Materi Peran Guru BK',
            'category' => 'pencegahan',
            'target_grade' => 'all',
            'content' => 'Guru BK membantu murid mengenali perundungan, mencari bantuan, dan membangun lingkungan sekolah yang aman.',
         ] )->assertRedirect(route('guru-bk.anti-bullying-education.index'));

        $lesson = AntiBullyingLesson::where('title', 'Materi Peran Guru BK')->firstOrFail();
        $this->assertSame($bk->id, $lesson->created_by_user_id);

        $this->put(route('guru-bk.anti-bullying-education.update', $lesson), [
            'title' => 'Materi Peran Guru BK Diperbarui',
            'category' => 'dampak',
            'target_grade' => 'VII',
            'content' => 'Guru BK membantu murid memahami dampak perundungan dan cara memperoleh dukungan yang tepat.',
        ])->assertRedirect(route('guru-bk.anti-bullying-education.index'));

        $lesson->refresh();
        $this->assertSame('Materi Peran Guru BK Diperbarui', $lesson->title);

        $this->patch(route('guru-bk.anti-bullying-education.status', $lesson))
            ->assertRedirect();
        $this->assertSame('published', $lesson->fresh()->status);

        $this->get(route('guru-bk.anti-bullying-education.declaration-results'))->assertOk();
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $bk->id,
            'event' => 'anti_bullying.lesson_status_changed',
            'subject_id' => $lesson->id,
        ]);
    }
    public function test_guru_bk_without_active_staff_profile_cannot_manage_education_or_view_declaration_results(): void
    {
        $bkWithoutProfile = $this->user('guru_bk', 'bk-edukasi-no-profile');
        $bkInactive = $this->user('guru_bk', 'bk-edukasi-inactive');
        $bkInactive->staffProfile()->create(['gender' => 'L', 'employment_status' => 'leave']);
        $admin = $this->user('admin', 'admin-edukasi-access');
        $lesson = AntiBullyingLesson::create([
            'title' => 'Materi Uji Akses',
            'category' => 'dasar',
            'target_grade' => 'all',
            'content' => 'Materi pengujian hak akses pengelolaan edukasi anti-bullying.',
            'status' => 'draft',
            'created_by_user_id' => $admin->id,
        ]);

        foreach ([$bkWithoutProfile, $bkInactive] as $bk) {
            $this->actingAs($bk)->get(route('guru-bk.anti-bullying-education.index'))->assertForbidden();
            $this->get(route('guru-bk.anti-bullying-education.create'))->assertForbidden();
            $this->get(route('guru-bk.anti-bullying-education.edit', $lesson))->assertForbidden();
            $this->post(route('guru-bk.anti-bullying-education.store'), [
                'title' => 'Materi Tidak Sah',
                'category' => 'dasar',
                'target_grade' => 'all',
                'content' => 'Materi ini tidak boleh dibuat oleh Guru BK yang tidak aktif.',
            ])->assertForbidden();
            $this->put(route('guru-bk.anti-bullying-education.update', $lesson), [
                'title' => 'Materi Diubah Tanpa Izin',
                'category' => 'dasar',
                'target_grade' => 'all',
                'content' => 'Materi ini tidak boleh diubah oleh Guru BK yang tidak aktif.',
            ])->assertForbidden();
            $this->patch(route('guru-bk.anti-bullying-education.status', $lesson))->assertForbidden();
            $this->get(route('guru-bk.anti-bullying-education.declaration-results'))->assertForbidden();
        }

        $this->assertDatabaseMissing('anti_bullying_lessons', ['title' => 'Materi Tidak Sah']);
        $this->assertSame('Materi Uji Akses', $lesson->fresh()->title);
        $this->assertSame('draft', $lesson->fresh()->status);
    }

    public function test_admin_can_upload_a_small_static_poster_but_video_is_rejected(): void
    {
        Storage::fake('public');
        $admin = $this->user('admin', 'admin-poster-test');

        $this->actingAs($admin)->post(route('admin.anti-bullying-education.store'), [
            'title' => 'Poster Mengenal Perundungan',
            'category' => 'dasar',
            'target_grade' => 'all',
            'content' => 'Materi ini menjelaskan pengertian perundungan dan cara mengenalinya secara aman.',
            'image' => UploadedFile::fake()->createWithContent('poster.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/p9sAAAAASUVORK5CYII=')),
        ])->assertRedirect(route('admin.anti-bullying-education.index'));

        $lesson = AntiBullyingLesson::where('title', 'Poster Mengenal Perundungan')->firstOrFail();
        $this->assertNotNull($lesson->image_path);
        Storage::disk('public')->assertExists($lesson->image_path);

        $this->from(route('admin.anti-bullying-education.create'))
            ->post(route('admin.anti-bullying-education.store'), [
                'title' => 'Video Tidak Didukung',
                'category' => 'dasar',
                'target_grade' => 'all',
                'content' => 'Materi video sengaja tidak diizinkan untuk menjaga aplikasi tetap ringan.',
                'image' => UploadedFile::fake()->create('materi.mp4', 500, 'video/mp4'),
            ])->assertSessionHasErrors('image');

        $this->assertDatabaseMissing('anti_bullying_lessons', ['title' => 'Video Tidak Didukung']);
    }

    public function test_student_only_sees_published_material_for_their_grade_or_all_grades(): void
    {
        $studentUser = $this->user('student', 'murid-kelas-vii');
        $student = $studentUser->student()->create([
            'nis' => 'NIS-KELAS-VII',
            'gender' => 'L',
            'program' => 'regular',
            'enrollment_status' => 'active',
        ]);
        $year = AcademicYear::forceCreate([
            'name' => '2026/2027',
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
            'status' => 'active',
        ]);
        $class = SchoolClass::forceCreate([
            'academic_year_id' => $year->id,
            'name' => 'VII Reguler 1',
            'grade_level' => 'VII',
            'program' => 'regular',
            'capacity' => 40,
            'status' => 'active',
        ]);
        $student->classHistories()->create([
            'school_class_id' => $class->id,
            'start_date' => '2026-07-01',
            'placement_method' => 'manual',
            'status' => 'active',
        ]);

        $admin = $this->user('admin', 'admin-grade-filter');
        foreach ([
            ['title' => 'Materi Kelas VII', 'target_grade' => 'VII'],
            ['title' => 'Materi Kelas VIII', 'target_grade' => 'VIII'],
            ['title' => 'Materi Semua Kelas', 'target_grade' => 'all'],
        ] as $item) {
            AntiBullyingLesson::create($item + [
                'category' => 'dasar',
                'content' => 'Materi edukasi yang sesuai dengan sasaran tingkat kelas murid.',
                'status' => 'published',
                'created_by_user_id' => $admin->id,
            ]);
        }

        $this->actingAs($studentUser)->get(route('student.anti-bullying-education.index'))
            ->assertOk()
            ->assertSee('Materi Kelas VII')
            ->assertSee('Materi Semua Kelas')
            ->assertDontSee('Materi Kelas VIII');
    }


    public function test_admin_can_publish_a_new_immutable_declaration_version_and_students_must_accept_it_again(): void
    {
        $admin = $this->user('admin', 'admin-deklarasi-versioning');
        $student = $this->user('student', 'murid-deklarasi-versioning');
        $student->student()->create([
            'nis' => 'NIS-DEKLARASI-VERSIONING',
            'gender' => 'P',
            'program' => 'regular',
            'enrollment_status' => 'active',
        ]);

        $this->actingAs($student)->post(route('student.anti-bullying-education.declaration.accept'), [
            'commitment' => '1',
        ])->assertRedirect();

        $this->actingAs($admin)->post(route('admin.anti-bullying-education.declaration-version.store'), [
            'version' => '2026.2',
            'title' => 'Deklarasi Sahabat Anti-Bullying NAWARA',
            'items' => [
                'Menghormati setiap teman tanpa membeda-bedakan.',
                'Tidak melakukan perundungan dalam bentuk apa pun.',
                'Mencari bantuan orang dewasa tepercaya saat diperlukan.',
            ],
        ])->assertRedirect();

        $draft = AntiBullyingDeclarationVersion::where('version', '2026.2')->firstOrFail();
        $this->assertSame('draft', $draft->status);

        $this->actingAs($admin)->patch(route('admin.anti-bullying-education.declaration-version.publish', $draft))
            ->assertRedirect();

        $this->assertDatabaseHas('anti_bullying_declaration_versions', ['version' => '2026.1', 'status' => 'archived']);
        $this->assertDatabaseHas('anti_bullying_declaration_versions', ['version' => '2026.2', 'status' => 'published']);
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $admin->id,
            'event' => 'anti_bullying.declaration_version_archived',
            'subject_id' => AntiBullyingDeclarationVersion::where('version', '2026.1')->value('id'),
            'old_values->status' => 'published',
            'new_values->status' => 'archived',
        ]);

        $this->actingAs($student)->get(route('student.anti-bullying-education.index'))
            ->assertOk()
            ->assertSee('Versi 2026.2')
            ->assertSee('Mencari bantuan orang dewasa tepercaya saat diperlukan.');

        $this->post(route('student.anti-bullying-education.declaration.accept'), [
            'commitment' => '1',
        ])->assertRedirect();

        $this->assertDatabaseCount('anti_bullying_declarations', 2);
        $this->assertDatabaseHas('anti_bullying_declarations', [
            'user_id' => $student->id,
            'declaration_version' => '2026.1',
        ]);
        $this->assertDatabaseHas('anti_bullying_declarations', [
            'user_id' => $student->id,
            'declaration_version' => '2026.2',
        ]);
    }

    public function test_declaration_results_only_allow_published_or_archived_versions_and_audit_views(): void
    {
        $admin = $this->user('admin', 'admin-hasil-deklarasi-audit');
        $draft = AntiBullyingDeclarationVersion::create([
            'version' => '2027.9',
            'title' => 'Draf yang Tidak Boleh Muncul di Rekap',
            'items' => ['Menghargai teman dengan baik.', 'Menolak segala bentuk perundungan.', 'Meminta bantuan orang dewasa tepercaya.'],
            'status' => 'draft',
            'created_by_user_id' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.anti-bullying-education.declaration-results', ['version' => $draft->version]))
            ->assertNotFound();

        $this->get(route('admin.anti-bullying-education.declaration-results', ['version' => 'tidak-ada']))
            ->assertNotFound();

        // Array-shaped query input must be rejected cleanly, not trigger a server error.
        $this->get(route('admin.anti-bullying-education.declaration-results').'?version%5B%5D=2026.1')
            ->assertNotFound();

        $this->get(route('admin.anti-bullying-education.declaration-results', ['version' => '2026.1']))
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $admin->id,
            'event' => 'anti_bullying.declaration_results_viewed',
            'subject_id' => AntiBullyingDeclarationVersion::where('version', '2026.1')->value('id'),
        ]);
    }

    public function test_published_and_archived_declaration_content_cannot_be_changed_or_deleted(): void
    {
        $admin = $this->user('admin', 'admin-deklarasi-immutable');
        $published = AntiBullyingDeclarationVersion::where('version', '2026.1')->firstOrFail();

        try {
            $published->update(['title' => 'Judul yang Diubah']);
            $this->fail('Versi terbit seharusnya tidak dapat diubah.');
        } catch (\LogicException $exception) {
            $this->assertSame('Isi deklarasi yang telah diterbitkan tidak dapat diubah.', $exception->getMessage());
        }
        $published->refresh();

        try {
            $published->delete();
            $this->fail('Versi terbit seharusnya tidak dapat dihapus.');
        } catch (\LogicException $exception) {
            $this->assertSame('Versi deklarasi yang telah diterbitkan tidak dapat dihapus.', $exception->getMessage());
        }
        $published->refresh();

        try {
            $published->update(['status' => 'draft']);
            $this->fail('Status versi terbit seharusnya tidak dapat dikembalikan menjadi draf.');
        } catch (\LogicException $exception) {
            $this->assertSame('Isi deklarasi yang telah diterbitkan tidak dapat diubah.', $exception->getMessage());
        }

        $draft = AntiBullyingDeclarationVersion::create([
            'version' => '2027.8',
            'title' => 'Deklarasi Uji Arsip',
            'items' => ['Menghargai teman dengan baik.', 'Menolak segala bentuk perundungan.', 'Meminta bantuan orang dewasa tepercaya.'],
            'status' => 'draft',
            'created_by_user_id' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.anti-bullying-education.declaration-version.publish', $draft))
            ->assertRedirect();

        $archived = $published->fresh();
        $this->assertSame('archived', $archived->status);

        try {
            $archived->update(['title' => 'Judul Arsip Diubah']);
            $this->fail('Versi arsip seharusnya tidak dapat diubah.');
        } catch (\LogicException $exception) {
            $this->assertSame('Isi deklarasi yang telah diterbitkan tidak dapat diubah.', $exception->getMessage());
        }
        $archived->refresh();

        try {
            $archived->delete();
            $this->fail('Versi arsip seharusnya tidak dapat dihapus.');
        } catch (\LogicException $exception) {
            $this->assertSame('Versi deklarasi yang telah diterbitkan tidak dapat dihapus.', $exception->getMessage());
        }
        $archived->refresh();

        try {
            $archived->update(['status' => 'draft']);
            $this->fail('Status versi arsip seharusnya tidak dapat dikembalikan menjadi draf.');
        } catch (\LogicException $exception) {
            $this->assertSame('Isi deklarasi yang telah diterbitkan tidak dapat diubah.', $exception->getMessage());
        }

        $this->assertDatabaseHas('anti_bullying_declaration_versions', [
            'version' => '2026.1',
            'title' => 'Deklarasi Sahabat Anti-Bullying NAWARA',
            'status' => 'archived',
        ]);
    }

    public function test_published_declaration_version_cannot_be_published_again(): void
    {
        $admin = $this->user('admin', 'admin-deklarasi-double-publish');
        $version = AntiBullyingDeclarationVersion::where('version', '2026.1')->firstOrFail();

        $this->actingAs($admin)
            ->patch(route('admin.anti-bullying-education.declaration-version.publish', $version))
            ->assertUnprocessable();

        $this->assertDatabaseHas('anti_bullying_declaration_versions', [
            'version' => '2026.1',
            'status' => 'published',
        ]);
    }


    public function test_only_admin_and_active_guru_bk_can_create_or_publish_declaration_versions(): void
    {
        $student = $this->user('student', 'murid-versi-tidak-berwenang');
        $student->student()->create([
            'nis' => 'NIS-VERSI-TIDAK-BERWENANG',
            'gender' => 'L',
            'program' => 'regular',
            'enrollment_status' => 'active',
        ]);
        $admin = $this->user('admin', 'admin-versi-hak-akses');
        $draft = AntiBullyingDeclarationVersion::create([
            'version' => '2027.1',
            'title' => 'Draf Uji Hak Akses',
            'items' => ['Menghargai teman dengan baik.', 'Menolak segala bentuk perundungan.', 'Meminta bantuan orang dewasa tepercaya.'],
            'status' => 'draft',
            'created_by_user_id' => $admin->id,
        ]);
        $inactiveBk = $this->user('guru_bk', 'bk-versi-nonaktif');
        $inactiveBk->staffProfile()->create(['gender' => 'P', 'employment_status' => 'leave']);

        foreach ([$student, $inactiveBk] as $unauthorized) {
            $this->actingAs($unauthorized)->post(route('admin.anti-bullying-education.declaration-version.store'), [
                'version' => '2027.2',
                'title' => 'Versi Tidak Sah',
                'items' => ['Menghargai teman dengan baik.', 'Menolak segala bentuk perundungan.', 'Meminta bantuan orang dewasa tepercaya.'],
            ])->assertForbidden();

            $this->patch(route('admin.anti-bullying-education.declaration-version.publish', $draft))
                ->assertForbidden();
        }

        $this->assertDatabaseMissing('anti_bullying_declaration_versions', ['version' => '2027.2']);
        $this->assertSame('draft', $draft->fresh()->status);
    }

    public function test_active_guru_bk_can_create_and_publish_declaration_version_with_audit_attribution(): void
    {
        $bk = $this->user('guru_bk', 'bk-publikasi-deklarasi-sah');
        $bk->staffProfile()->create(['gender' => 'P', 'employment_status' => 'active']);

        $this->actingAs($bk)->post(route('guru-bk.anti-bullying-education.declaration-version.store'), [
            'version' => '2027.3',
            'title' => 'Deklarasi Sahabat Anti-Bullying NAWARA',
            'items' => [
                'Menghormati setiap teman tanpa membeda-bedakan.',
                'Tidak melakukan perundungan dalam bentuk apa pun.',
                'Mencari bantuan orang dewasa tepercaya saat diperlukan.',
            ],
        ])->assertRedirect();

        $draft = AntiBullyingDeclarationVersion::where('version', '2027.3')->firstOrFail();
        $this->assertSame($bk->id, $draft->created_by_user_id);

        $this->patch(route('guru-bk.anti-bullying-education.declaration-version.publish', $draft))
            ->assertRedirect();

        $this->assertSame('published', $draft->fresh()->status);
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $bk->id,
            'event' => 'anti_bullying.declaration_version_drafted',
            'subject_id' => $draft->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $bk->id,
            'event' => 'anti_bullying.declaration_version_published',
            'subject_id' => $draft->id,
        ]);
    }

    public function test_declaration_draft_rejects_invalid_version_and_too_few_commitments(): void
    {
        $admin = $this->user('admin', 'admin-versi-validasi');

        $this->actingAs($admin)->post(route('admin.anti-bullying-education.declaration-version.store'), [
            'version' => 'versi-baru',
            'title' => 'Deklarasi Tidak Valid',
            'items' => ['Satu komitmen saja.'],
        ])->assertSessionHasErrors(['version', 'items']);

        $this->assertDatabaseCount('anti_bullying_declaration_versions', 1);
        $this->assertDatabaseMissing('anti_bullying_declaration_versions', ['version' => 'versi-baru']);
    }


    public function test_editing_published_lesson_returns_it_to_draft_until_reviewed_again(): void
    {
        $admin = $this->user('admin', 'admin-edit-published-lesson');
        $lesson = AntiBullyingLesson::create([
            'title' => 'Materi Terbit Sebelum Revisi',
            'category' => 'dasar',
            'target_grade' => 'all',
            'content' => 'Materi yang sudah diterbitkan dan akan diperbarui setelah peninjauan.',
            'status' => 'published',
            'created_by_user_id' => $admin->id,
        ]);

        $this->actingAs($admin)->put(route('admin.anti-bullying-education.update', $lesson), [
            'title' => 'Materi Revisi Menunggu Pemeriksaan',
            'category' => 'pencegahan',
            'target_grade' => 'VII',
            'content' => 'Materi revisi harus diperiksa kembali sebelum dapat dibaca oleh murid.',
        ])->assertRedirect(route('admin.anti-bullying-education.index'));

        $lesson->refresh();
        $this->assertSame('draft', $lesson->status);
        $this->assertSame('Materi Revisi Menunggu Pemeriksaan', $lesson->title);

        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $admin->id,
            'event' => 'anti_bullying.lesson_updated',
            'subject_id' => $lesson->id,
            'old_values->status' => 'published',
            'new_values->status' => 'draft',
        ]);
    }



    public function test_lesson_update_audit_does_not_store_full_educational_content_or_image_path(): void
    {
        $admin = $this->user('admin', 'admin-audit-materi-minimal');
        $lesson = AntiBullyingLesson::create([
            'title' => 'Materi Audit Minimal',
            'category' => 'dasar',
            'target_grade' => 'all',
            'content' => 'Konten lama yang tidak boleh disalin seluruhnya ke metadata audit.',
            'status' => 'published',
            'created_by_user_id' => $admin->id,
            'image_path' => 'anti-bullying-lessons/private-random-poster.jpg',
        ]);

        $this->actingAs($admin)->put(route('admin.anti-bullying-education.update', $lesson), [
            'title' => 'Materi Audit Minimal Diperbarui',
            'category' => 'pencegahan',
            'target_grade' => 'VII',
            'content' => 'Konten baru juga tidak boleh disimpan utuh di metadata audit.',
        ])->assertRedirect();

        $audit = \App\Models\AuditLog::query()
            ->where('event', 'anti_bullying.lesson_updated')
            ->where('subject_id', $lesson->id)
            ->latest('id')
            ->firstOrFail();

        $this->assertArrayNotHasKey('content', $audit->old_values ?? []);
        $this->assertArrayNotHasKey('content', $audit->new_values ?? []);
        $this->assertArrayNotHasKey('image_path', $audit->old_values ?? []);
        $this->assertArrayNotHasKey('image_path', $audit->new_values ?? []);
        $this->assertTrue($audit->new_values['content_changed']);
        $this->assertFalse($audit->new_values['image_changed']);
    }



    public function test_lesson_publication_transitions_are_audited_in_both_directions(): void
    {
        $admin = $this->user('admin', 'admin-lesson-transition-audit');
        $lesson = AntiBullyingLesson::create([
            'title' => 'Materi Transisi',
            'category' => 'dasar',
            'target_grade' => 'all',
            'content' => 'Materi edukasi untuk pengujian transisi publikasi.',
            'status' => 'published',
            'created_by_user_id' => $admin->id,
        ]);

        $this->actingAs($admin)->patch(route('admin.anti-bullying-education.status', $lesson))
            ->assertRedirect();
        $this->assertSame('draft', $lesson->fresh()->status);

        $this->patch(route('admin.anti-bullying-education.status', $lesson))
            ->assertRedirect();
        $this->assertSame('published', $lesson->fresh()->status);

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'anti_bullying.lesson_status_changed',
            'subject_id' => $lesson->id,
            'old_values->status' => 'published',
            'new_values->status' => 'draft',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'anti_bullying.lesson_status_changed',
            'subject_id' => $lesson->id,
            'old_values->status' => 'draft',
            'new_values->status' => 'published',
        ]);
    }



    public function test_replacing_a_lesson_poster_removes_the_old_public_file_after_success(): void
    {
        Storage::fake('public');
        $admin = $this->user('admin', 'admin-poster-replacement');
        $oldPath = 'anti-bullying-lessons/old-poster.png';
        Storage::disk('public')->put($oldPath, 'old poster bytes');

        $lesson = AntiBullyingLesson::create([
            'title' => 'Materi Poster Lama',
            'category' => 'dasar',
            'target_grade' => 'all',
            'content' => 'Materi pengujian penggantian poster lama dengan poster baru.',
            'status' => 'published',
            'created_by_user_id' => $admin->id,
            'image_path' => $oldPath,
        ]);

        $this->actingAs($admin)->put(route('admin.anti-bullying-education.update', $lesson), [
            'title' => 'Materi Poster Baru',
            'category' => 'dasar',
            'target_grade' => 'all',
            'content' => 'Materi pengujian penggantian poster lama dengan poster baru.',
            'image' => UploadedFile::fake()->image('poster-baru.png', 32, 32),
        ])->assertRedirect();

        $lesson->refresh();
        $this->assertNotSame($oldPath, $lesson->image_path);
        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertExists($lesson->image_path);
        $this->assertSame('draft', $lesson->status);
    }



    public function test_student_account_deletion_cannot_erase_accepted_declaration_history(): void
    {
        $student = $this->user('student', 'murid-riwayat-deklarasi-terlindungi');
        $student->student()->create([
            'nis' => 'NIS-RIWAYAT-DEKLARASI',
            'gender' => 'L',
            'program' => 'regular',
            'enrollment_status' => 'active',
        ]);

        $this->actingAs($student)->post(route('student.anti-bullying-education.declaration.accept'), [
            'commitment' => '1',
        ])->assertRedirect();

        try {
            \Illuminate\Support\Facades\DB::table('users')->where('id', $student->id)->delete();
            $this->fail('Akun dengan riwayat deklarasi tidak boleh menghapus catatan komitmennya.');
        } catch (\Illuminate\Database\QueryException $exception) {
            $this->assertDatabaseHas('anti_bullying_declarations', [
                'user_id' => $student->id,
                'declaration_version' => '2026.1',
            ]);
        }
    }

    public function test_declaration_results_do_not_mix_archived_history_when_no_version_is_published(): void
    {
        $admin = $this->user('admin', 'admin-riwayat-tanpa-versi-aktif');
        $student = $this->user('student', 'murid-riwayat-tanpa-versi-aktif');

        $version = AntiBullyingDeclarationVersion::where('version', '2026.1')->firstOrFail();
        $version->status = 'archived';
        $version->save();

        AntiBullyingDeclaration::create([
            'user_id' => $student->id,
            'declaration_version' => '2026.1',
            'declaration_text' => 'Saya berkomitmen menjaga lingkungan sekolah.',
            'class_name' => 'VII-A',
            'accepted_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.anti-bullying-education.declaration-results'))
            ->assertOk()
            ->assertSee('Belum diterbitkan')
            ->assertSee('>0</div>', false)
            ->assertDontSee('Nama '.$student->username)
            ->assertDontSee('VII-A');
    }

    public function test_declaration_results_pagination_preserves_selected_version_filter(): void
    {
        $admin = $this->user('admin', 'admin-rekap-paginasi-versi');
        $version = AntiBullyingDeclarationVersion::where('version', '2026.1')->firstOrFail();

        for ($index = 1; $index <= 26; $index++) {
            $student = $this->user('student', 'murid-rekap-paginasi-'.$index);

            AntiBullyingDeclaration::create([
                'user_id' => $student->id,
                'declaration_version' => $version->version,
                'declaration_text' => 'Saya berkomitmen menjaga lingkungan sekolah aman.',
                'class_name' => 'VII-A',
                'accepted_at' => now()->subMinutes($index),
            ]);
        }

        $this->actingAs($admin)
            ->get(route('admin.anti-bullying-education.declaration-results', ['version' => '2026.1']))
            ->assertOk()
            ->assertSee('version=2026.1&amp;page=2', false)
            ->assertSee('26');
    }


    public function test_updating_lesson_without_new_poster_preserves_existing_poster(): void
    {
        Storage::fake('public');
        $admin = $this->user('admin', 'admin-preserve-existing-poster');
        $posterPath = 'anti-bullying-lessons/existing-poster.png';
        Storage::disk('public')->put($posterPath, 'existing poster bytes');

        $lesson = AntiBullyingLesson::create([
            'title' => 'Materi dengan Poster',
            'category' => 'dasar',
            'target_grade' => 'all',
            'content' => 'Materi ini memiliki poster yang harus tetap tersedia setelah revisi teks.',
            'status' => 'published',
            'created_by_user_id' => $admin->id,
            'image_path' => $posterPath,
        ]);

        $this->actingAs($admin)->put(route('admin.anti-bullying-education.update', $lesson), [
            'title' => 'Materi dengan Poster Diperbarui',
            'category' => 'pencegahan',
            'target_grade' => 'VII',
            'content' => 'Revisi materi tanpa mengganti poster harus mempertahankan berkas gambar yang sudah ada.',
        ])->assertRedirect(route('admin.anti-bullying-education.index'));

        $lesson->refresh();
        $this->assertSame($posterPath, $lesson->image_path);
        Storage::disk('public')->assertExists($posterPath);
        $this->assertSame('draft', $lesson->status);
    }


    public function test_rejected_poster_replacement_keeps_existing_poster_and_lesson_unchanged(): void
    {
        Storage::fake('public');
        $admin = $this->user('admin', 'admin-invalid-poster-replacement');
        $posterPath = 'anti-bullying-lessons/approved-poster.png';
        Storage::disk('public')->put($posterPath, 'approved poster bytes');

        $lesson = AntiBullyingLesson::create([
            'title' => 'Materi Tetap Aman',
            'category' => 'dasar',
            'target_grade' => 'all',
            'content' => 'Materi yang sudah ada tidak boleh berubah ketika poster pengganti ditolak.',
            'status' => 'published',
            'created_by_user_id' => $admin->id,
            'image_path' => $posterPath,
        ]);

        $this->actingAs($admin)->put(route('admin.anti-bullying-education.update', $lesson), [
            'title' => 'Judul yang Tidak Boleh Tersimpan',
            'category' => 'dasar',
            'target_grade' => 'all',
            'content' => 'Perubahan ini harus ditolak bersama berkas poster yang tidak didukung.',
            'image' => UploadedFile::fake()->create('poster.svg', 10, 'image/svg+xml'),
        ])->assertSessionHasErrors('image');

        $lesson->refresh();
        $this->assertSame('Materi Tetap Aman', $lesson->title);
        $this->assertSame('published', $lesson->status);
        $this->assertSame($posterPath, $lesson->image_path);
        Storage::disk('public')->assertExists($posterPath);
        $this->assertDatabaseMissing('audit_logs', [
            'event' => 'anti_bullying.lesson_updated',
            'subject_id' => $lesson->id,
        ]);
    }

}
