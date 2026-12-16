<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentClassHistory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ClassCapacityTest extends TestCase
{
    use RefreshDatabase;

    private function makeClass(int $capacity = 40): SchoolClass
    {
        $year = AcademicYear::create([
            'name' => '2026/2027',
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
        ]);

        return $year->schoolClasses()->create([
            'name' => 'VII Bilingual 1',
            'grade_level' => 'VII',
            'program' => 'bilingual',
            'capacity' => $capacity,
        ]);
    }

    public function test_new_classes_default_to_capacity_of_40(): void
    {
        $year = AcademicYear::create([
            'name' => '2026/2027',
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
        ]);

        $class = $year->schoolClasses()->create([
            'name' => 'VII Bilingual 1',
            'grade_level' => 'VII',
            'program' => 'bilingual',
        ]);

        $this->assertSame(40, $class->capacity);
        $this->assertSame(40, SchoolClass::MAX_CAPACITY);
    }

    public function test_class_capacity_cannot_exceed_40(): void
    {
        $this->expectException(ValidationException::class);

        $this->makeClass(41);
    }

    public function test_capacity_check_counts_only_active_class_histories_of_active_students(): void
    {
        $class = $this->makeClass(1);

        $user = User::forceCreate([
            'name' => 'Murid Satu',
            'username' => 'murid-satu',
            'email' => 'murid-satu@example.test',
            'role' => 'student',
            'status' => 'approved',
            'password' => 'Password12345',
            'must_change_password' => false,
        ]);

        $student = $user->student()->create([
            'nis' => 'NIS-001',
            'gender' => 'L',
            'program' => 'bilingual',
            'enrollment_status' => 'active',
        ]);

        $student->classHistories()->create([
            'school_class_id' => $class->id,
            'start_date' => '2026-07-01',
            'placement_method' => 'manual',
            'status' => 'active',
        ]);

        $this->assertSame(1, $class->activeStudentCount());
        $this->assertFalse($class->hasCapacityFor());
        $this->assertTrue($class->hasCapacityFor(0) === false);
    }
}
