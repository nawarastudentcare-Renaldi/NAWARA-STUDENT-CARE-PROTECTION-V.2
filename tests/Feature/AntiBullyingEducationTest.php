<?php

namespace Tests\Feature;

use App\Models\AntiBullyingLesson;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        ])->assertRedirect(route('admin.anti-bullying-education.index'));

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

    public function test_student_can_read_published_education_and_malang_case_summary_but_not_drafts(): void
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
            ->assertSee('Belajar dari pemberitaan di Malang')
            ->assertDontSee('Materi Draf Rahasia');
    }

    public function test_guru_bk_can_view_education_but_cannot_manage_material(): void
    {
        $bk = $this->user('guru_bk', 'bk-edukasi-viewer');

        $this->actingAs($bk)->get(route('guru-bk.anti-bullying-education.index'))
            ->assertOk()
            ->assertDontSee('Tambah Materi');

        $this->actingAs($bk)->get(route('admin.anti-bullying-education.create'))
            ->assertForbidden();
    }
}
