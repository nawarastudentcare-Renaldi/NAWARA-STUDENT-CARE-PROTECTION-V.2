<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class StudentSelfRegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_can_self_register_but_account_remains_pending(): void
    {
        $this->get(route('student.register'))
            ->assertOk()
            ->assertSee('Pendaftaran Akun Murid');

        $this->post(route('student.register.store'), [
            'name' => 'Murid Pendaftar',
            'username' => 'murid_daftar',
            'nis' => 'NIS-DAFTAR-001',
            'gender' => 'P',
            'date_of_birth' => '2013-04-12',
            'program' => 'regular',
            'password' => 'Password12345',
            'password_confirmation' => 'Password12345',
            'role' => 'admin',
            'status' => 'approved',
        ])->assertRedirect(route('login'))
            ->assertSessionHas('status');

        $user = User::where('username', 'murid_daftar')->firstOrFail();
        $student = Student::where('nis', 'NIS-DAFTAR-001')->firstOrFail();

        $this->assertSame('student', $user->role);
        $this->assertSame('pending', $user->status);
        $this->assertTrue(Hash::check('Password12345', $user->password));
        $this->assertSame($user->id, $student->user_id);
        $this->assertSame('active', $student->enrollment_status);
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $user->id,
            'event' => 'student.self_registered',
            'subject_type' => User::class,
            'subject_id' => $user->id,
        ]);

        $this->from('/login')->post('/login', [
            'username' => 'murid_daftar',
            'password' => 'Password12345',
        ])->assertRedirect('/login');

        $this->assertGuest();
    }

    public function test_self_registration_rejects_duplicate_username_and_nis(): void
    {
        $existing = User::forceCreate([
            'name' => 'Murid Lama',
            'username' => 'murid_lama',
            'email' => null,
            'role' => 'student',
            'status' => 'approved',
            'password' => 'Password12345',
            'must_change_password' => false,
        ]);
        $existing->student()->create([
            'nis' => 'NIS-LAMA-001',
            'gender' => 'L',
            'program' => 'regular',
            'enrollment_status' => 'active',
        ]);

        $this->from(route('student.register'))
            ->post(route('student.register.store'), [
                'name' => 'Pendaftar Ganda',
                'username' => 'murid_lama',
                'nis' => 'NIS-LAMA-001',
                'gender' => 'L',
                'program' => 'regular',
                'password' => 'Password12345',
                'password_confirmation' => 'Password12345',
            ])
            ->assertSessionHasErrors(['username', 'nis']);

        $this->assertDatabaseMissing('users', ['name' => 'Pendaftar Ganda']);
    }
}
