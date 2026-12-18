<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentRegistrationApprovalTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role, string $username): User
    {
        return User::forceCreate([
            'name' => ucfirst($role).' Uji',
            'username' => $username,
            'email' => null,
            'role' => $role,
            'status' => 'approved',
            'password' => 'Password12345',
            'must_change_password' => false,
        ]);
    }

    private function makePendingStudent(string $suffix = '001'): Student
    {
        $user = User::forceCreate([
            'name' => 'Pendaftar '.$suffix,
            'username' => 'pendaftar_'.$suffix,
            'email' => null,
            'role' => 'student',
            'status' => 'pending',
            'password' => 'Password12345',
            'must_change_password' => false,
        ]);

        return $user->student()->create([
            'nis' => 'NIS-PENDING-'.$suffix,
            'gender' => 'L',
            'program' => 'regular',
            'enrollment_status' => 'active',
        ]);
    }

    public function test_admin_can_review_and_approve_pending_student_registration_with_audit(): void
    {
        $admin = $this->makeUser('admin', 'admin_review');
        $student = $this->makePendingStudent();

        $this->actingAs($admin)
            ->get(route('admin.students.pending-registrations'))
            ->assertOk()
            ->assertSee('Pendaftar 001')
            ->assertSee('NIS-PENDING-001');

        $this->actingAs($admin)
            ->post(route('admin.students.registrations.approve', $student))
            ->assertRedirect(route('admin.students.pending-registrations'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('users', [
            'id' => $student->user_id,
            'role' => 'student',
            'status' => 'approved',
        ]);
        $this->assertDatabaseHas('notifications', [
            'notifiable_type' => User::class,
            'notifiable_id' => $student->user_id,
            'type' => 'nawara.system',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $admin->id,
            'event' => 'student.self_registration_approved',
            'subject_type' => Student::class,
            'subject_id' => $student->id,
        ]);

        $this->post('/login', [
            'username' => 'pendaftar_001',
            'password' => 'Password12345',
        ])->assertRedirect('/dashboard');
    }

    public function test_guru_bk_cannot_view_or_approve_pending_registrations(): void
    {
        $bk = $this->makeUser('guru_bk', 'bk_review');
        $student = $this->makePendingStudent('002');

        $this->actingAs($bk)
            ->get(route('admin.students.pending-registrations'))
            ->assertForbidden();

        $this->post(route('admin.students.registrations.approve', $student))
            ->assertForbidden();

        $this->assertDatabaseHas('users', ['id' => $student->user_id, 'status' => 'pending']);
        $this->assertDatabaseMissing('audit_logs', [
            'event' => 'student.self_registration_approved',
            'subject_id' => $student->id,
        ]);
    }

    public function test_admin_can_reject_pending_registration_and_rejection_is_audited(): void
    {
        $admin = $this->makeUser('admin', 'admin_reject');
        $student = $this->makePendingStudent('003');

        $this->actingAs($admin)
            ->post(route('admin.students.registrations.reject', $student))
            ->assertRedirect(route('admin.students.pending-registrations'));

        $this->assertDatabaseHas('users', [
            'id' => $student->user_id,
            'role' => 'student',
            'status' => 'rejected',
        ]);
        $this->assertDatabaseHas('notifications', [
            'notifiable_type' => User::class,
            'notifiable_id' => $student->user_id,
            'type' => 'nawara.system',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $admin->id,
            'event' => 'student.self_registration_rejected',
            'subject_type' => Student::class,
            'subject_id' => $student->id,
        ]);

        auth()->logout();
        $this->from('/login')->post('/login', [
            'username' => 'pendaftar_003',
            'password' => 'Password12345',
        ])->assertRedirect('/login')
          ->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_student_cannot_approve_or_reject_another_student_registration(): void
    {
        $studentUser = $this->makeUser('student', 'student_intruder');
        $pending = $this->makePendingStudent('004');

        $this->actingAs($studentUser)
            ->get(route('admin.students.pending-registrations'))
            ->assertForbidden();

        $this->post(route('admin.students.registrations.approve', $pending))
            ->assertForbidden();

        $this->post(route('admin.students.registrations.reject', $pending))
            ->assertForbidden();

        $this->assertDatabaseHas('users', ['id' => $pending->user_id, 'status' => 'pending']);
    }
}
