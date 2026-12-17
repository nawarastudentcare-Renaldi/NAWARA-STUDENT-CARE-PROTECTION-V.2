<?php

namespace Tests\Feature;

use App\Models\AntiBullyingLesson;
use App\Models\AntiBullyingQuizAttempt;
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

    public function test_student_can_read_published_education_and_child_safe_malang_case_summary_but_not_drafts(): void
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
            ->assertSee('Belajar dari Kasus Perundungan di Malang')
            ->assertSee('Pertanyaan refleksi')
            ->assertSee('CNN Indonesia')
            ->assertDontSee('Materi Draf Rahasia');
    }

    public function test_student_quiz_is_scored_on_server_and_saved_for_admin_monitoring(): void
    {
        $student = $this->user('student', 'murid-kuis-test');
        $student->student()->create([
            'nis' => 'NIS-KUIS-TEST',
            'gender' => 'L',
            'program' => 'bilingual',
            'enrollment_status' => 'active',
        ]);

        $this->actingAs($student)->get(route('student.anti-bullying-education.quiz'))
            ->assertOk()
            ->assertSee('Kuis Pemahaman Anti-Bullying');

        $this->actingAs($student)->post(route('student.anti-bullying-education.quiz.submit'), [
            'answers' => [1 => 2, 2 => 1, 3 => 2, 4 => 2, 5 => 0],
        ])->assertRedirect(route('student.anti-bullying-education.quiz'));

        $this->assertDatabaseHas('anti_bullying_quiz_attempts', [
            'user_id' => $student->id,
            'score' => 5,
            'total_questions' => 5,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $student->id,
            'event' => 'anti_bullying.quiz_completed',
        ]);

        $admin = $this->user('admin', 'admin-kuis-monitor');
        $this->actingAs($admin)->get(route('admin.anti-bullying-education.quiz-results'))
            ->assertOk()
            ->assertSee('Nama murid-kuis-test')
            ->assertSee('5/5');
    }

    public function test_inactive_student_cannot_access_education_or_submit_quiz(): void
    {
        $student = $this->user('student', 'murid-alumni-edukasi');
        $student->student()->create([
            'nis' => 'NIS-ALUMNI-EDUKASI',
            'gender' => 'P',
            'program' => 'regular',
            'enrollment_status' => 'alumni',
        ]);

        $this->actingAs($student)->get(route('student.anti-bullying-education.index'))->assertForbidden();
        $this->get(route('student.anti-bullying-education.quiz'))->assertForbidden();
        $this->post(route('student.anti-bullying-education.quiz.submit'), [
            'answers' => [1 => 2, 2 => 1, 3 => 2, 4 => 2, 5 => 0],
        ])->assertForbidden();

        $this->assertDatabaseCount('anti_bullying_quiz_attempts', 0);
    }

    public function test_incomplete_quiz_submission_is_rejected(): void
    {
        $student = $this->user('student', 'murid-kuis-invalid');
        $student->student()->create([
            'nis' => 'NIS-KUIS-INVALID',
            'gender' => 'P',
            'program' => 'regular',
            'enrollment_status' => 'active',
        ]);

        $this->actingAs($student)->post(route('student.anti-bullying-education.quiz.submit'), [
            'answers' => [1 => 2, 2 => 1],
        ])->assertSessionHasErrors();
        $this->assertDatabaseCount('anti_bullying_quiz_attempts', 0);
    }

    public function test_guru_bk_cannot_open_admin_quiz_results(): void
    {
        $bk = $this->user('guru_bk', 'bk-kuis-forbidden');
        $this->actingAs($bk)->get(route('admin.anti-bullying-education.quiz-results'))
            ->assertForbidden();
    }

    public function test_guru_bk_can_manage_anti_bullying_lessons_and_view_quiz_results(): void
    {
        $bk = $this->user('guru_bk', 'bk-edukasi-manager');
        $bk->staffProfile()->create(['gender' => 'L', 'employment_status' => 'active']);

        $this->actingAs($bk)->get(route('guru-bk.anti-bullying-education.index'))
            ->assertOk()
            ->assertSee('Tambah Materi')
            ->assertSee('Lihat Hasil Kuis Murid');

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

        $this->get(route('guru-bk.anti-bullying-education.quiz-results'))->assertOk();
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $bk->id,
            'event' => 'anti_bullying.lesson_status_changed',
            'subject_id' => $lesson->id,
        ]);
    }
    public function test_guru_bk_without_active_staff_profile_cannot_manage_education_or_view_quiz_results(): void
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
            $this->get(route('guru-bk.anti-bullying-education.quiz-results'))->assertForbidden();
        }

        $this->assertDatabaseMissing('anti_bullying_lessons', ['title' => 'Materi Tidak Sah']);
        $this->assertSame('Materi Uji Akses', $lesson->fresh()->title);
        $this->assertSame('draft', $lesson->fresh()->status);
    }

    public function test_assessment_average_uses_latest_attempt_per_student(): void
    {
        $student = $this->user('student', 'murid-latest-score');
        $student->student()->create([
            'nis' => 'NIS-LATEST-SCORE',
            'gender' => 'L',
            'program' => 'regular',
            'enrollment_status' => 'active',
        ]);

        AntiBullyingQuizAttempt::create([
            'user_id' => $student->id,
            'score' => 1,
            'total_questions' => 5,
            'answers' => [],
            'completed_at' => now()->subMinute(),
        ]);
        AntiBullyingQuizAttempt::create([
            'user_id' => $student->id,
            'score' => 5,
            'total_questions' => 5,
            'answers' => [],
            'completed_at' => now(),
        ]);

        $admin = $this->user('admin', 'admin-latest-score');
        $this->actingAs($admin)->get(route('admin.anti-bullying-education.quiz-results'))
            ->assertOk()
            ->assertSee('100.0%')
            ->assertSee('Belum ditempatkan');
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

}
