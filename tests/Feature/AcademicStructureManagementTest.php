<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\SchoolClass;
use App\Models\StudentClassHistory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AcademicStructureManagementTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::forceCreate([
            'name' => 'Admin Uji', 'username' => 'admin-uji', 'email' => 'admin-uji@example.test',
            'role' => 'admin', 'status' => 'approved', 'password' => 'Password12345',
            'must_change_password' => false,
        ]);
    }

    public function test_admin_can_create_academic_year_and_audit_it(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.academic-years.store'), [
            'name' => '2027/2028', 'start_date' => '2027-07-01', 'end_date' => '2028-06-30',
        ])->assertRedirect();

        $year = AcademicYear::where('name', '2027/2028')->firstOrFail();
        $this->assertSame('planned', $year->status);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'academic_year.created', 'subject_id' => $year->id, 'actor_user_id' => $admin->id,
        ]);
    }

    public function test_activating_new_year_closes_previous_active_year(): void
    {
        $admin = $this->admin();
        $old = AcademicYear::forceCreate([
            'name' => '2026/2027', 'start_date' => '2026-07-01', 'end_date' => '2027-06-30', 'status' => 'active',
        ]);
        $new = AcademicYear::forceCreate([
            'name' => '2027/2028', 'start_date' => '2027-07-01', 'end_date' => '2028-06-30', 'status' => 'planned',
        ]);

        $this->actingAs($admin)->patch(route('admin.academic-years.activate', $new))->assertRedirect();

        $this->assertSame('closed', $old->fresh()->status);
        $this->assertSame('active', $new->fresh()->status);
    }

    public function test_activating_new_year_archives_previous_class_history_without_deleting_it(): void
    {
        $admin = $this->admin();
        $old = AcademicYear::forceCreate([
            'name' => '2026/2027', 'start_date' => '2026-07-01', 'end_date' => '2027-06-30', 'status' => 'active',
        ]);
        $new = AcademicYear::forceCreate([
            'name' => '2027/2028', 'start_date' => '2027-07-01', 'end_date' => '2028-06-30', 'status' => 'planned',
        ]);
        $studentUser = User::forceCreate([
            'name' => 'Murid Arsip', 'username' => 'murid-arsip', 'email' => 'murid-arsip@example.test',
            'role' => 'student', 'status' => 'approved', 'password' => 'Password12345',
            'must_change_password' => false,
        ]);
        $student = $studentUser->student()->create([
            'nis' => 'NIS-ARSIP-01', 'gender' => 'L', 'program' => 'regular', 'enrollment_status' => 'active',
        ]);
        $class = SchoolClass::forceCreate([
            'academic_year_id' => $old->id, 'name' => 'VII Regular 1', 'grade_level' => 'VII',
            'program' => 'regular', 'capacity' => 40, 'status' => 'active',
        ]);
        $history = $student->classHistories()->create([
            'school_class_id' => $class->id, 'start_date' => '2026-07-01',
            'placement_method' => 'manual', 'status' => 'active',
        ]);

        $this->actingAs($admin)->patch(route('admin.academic-years.activate', $new))->assertRedirect();

        $this->assertDatabaseHas('student_class_histories', [
            'id' => $history->id, 'student_id' => $student->id, 'school_class_id' => $class->id,
            'status' => 'completed', 'end_date' => '2027-06-30 00:00:00',
        ]);
        $this->assertDatabaseCount('student_class_histories', 1);
        $this->assertSame('closed', $old->fresh()->status);
        $this->assertSame('active', $new->fresh()->status);
    }

    public function test_admin_can_create_class_with_capacity_not_above_40(): void
    {
        $admin = $this->admin();
        $year = AcademicYear::forceCreate([
            'name' => '2026/2027', 'start_date' => '2026-07-01', 'end_date' => '2027-06-30', 'status' => 'active',
        ]);

        $this->actingAs($admin)->post(route('admin.classes.store'), [
            'academic_year_id' => $year->id, 'name' => 'VII Bilingual 1',
            'grade_level' => 'VII', 'program' => 'bilingual', 'capacity' => 40,
        ])->assertRedirect();

        $class = SchoolClass::where('name', 'VII Bilingual 1')->firstOrFail();
        $this->assertSame(40, $class->capacity);
        $this->assertDatabaseHas('audit_logs', ['event' => 'school_class.created', 'subject_id' => $class->id]);
    }

    public function test_admin_cannot_create_class_with_capacity_above_40(): void
    {
        $admin = $this->admin();
        $year = AcademicYear::forceCreate([
            'name' => '2026/2027', 'start_date' => '2026-07-01', 'end_date' => '2027-06-30', 'status' => 'active',
        ]);

        $this->actingAs($admin)->from(route('admin.academic-structure.index'))
            ->post(route('admin.classes.store'), [
                'academic_year_id' => $year->id, 'name' => 'VII Bilingual 1',
                'grade_level' => 'VII', 'program' => 'bilingual', 'capacity' => 41,
            ])->assertSessionHasErrors('capacity');

        $this->assertDatabaseMissing('school_classes', ['name' => 'VII Bilingual 1']);
    }

    public function test_fourth_bilingual_class_for_same_grade_is_rejected(): void
    {
        $admin = $this->admin();
        $year = AcademicYear::forceCreate([
            'name' => '2026/2027', 'start_date' => '2026-07-01', 'end_date' => '2027-06-30', 'status' => 'active',
        ]);

        foreach ([1, 2, 3] as $number) {
            SchoolClass::forceCreate([
                'academic_year_id' => $year->id, 'name' => 'VII Bilingual '.$number,
                'grade_level' => 'VII', 'program' => 'bilingual', 'capacity' => 40, 'status' => 'active',
            ]);
        }

        $this->actingAs($admin)->from(route('admin.academic-structure.index'))
            ->post(route('admin.classes.store'), [
                'academic_year_id' => $year->id, 'name' => 'VII Bilingual 4',
                'grade_level' => 'VII', 'program' => 'bilingual', 'capacity' => 40,
            ])->assertSessionHasErrors('program');

        $this->assertDatabaseMissing('school_classes', ['name' => 'VII Bilingual 4']);
    }

    public function test_guru_bk_cannot_manage_academic_structure(): void
    {
        $bk = User::forceCreate([
            'name' => 'BK Uji', 'username' => 'bk-uji', 'email' => 'bk-uji@example.test',
            'role' => 'guru_bk', 'status' => 'approved', 'password' => 'Password12345',
            'must_change_password' => false,
        ]);

        $this->actingAs($bk)->get(route('admin.academic-structure.index'))->assertForbidden();
    }
}
