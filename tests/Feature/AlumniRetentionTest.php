<?php

namespace Tests\\Feature;

use App\\Models\\AuditLog;
use App\\Models\\Student;
use App\\Models\\User;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Tests\\TestCase;

class AlumniRetentionTest extends TestCase
{
    use RefreshDatabase;

    private function makeAlumni(string $suffix, string $expiry): array
    {
        $user = User::forceCreate([
            'name' => 'Alumni ' . $suffix,
            'username' => 'alumni-' . $suffix,
            'email' => 'alumni-' . $suffix . '@example.test',
            'role' => 'student',
            'status' => 'approved',
            'password' => 'Password12345',
            'must_change_password' => false,
        ]);

        $student = Student::forceCreate([
            'user_id' => $user->id,
            'nis' => 'NIS-ALUMNI-' . strtoupper($suffix),
            'gender' => 'L',
            'program' => 'bilingual',
            'enrollment_status' => 'alumni',
            'alumni_at' => now()->subYear(),
            'alumni_retention_expires_at' => $expiry,
        ]);

        return [$user, $student];
    }

    public function test_expired_alumni_account_is_deactivated_and_student_record_is_preserved(): void
    {
        [$user, $student] = $this->makeAlumni('expired', now()->subMinute()->toDateTimeString());
        [$futureUser, $futureStudent] = $this->makeAlumni('future', now()->addDay()->toDateTimeString());

        $this->artisan('nawara:archive-expired-alumni')->assertExitCode(0);

        $this->assertSame('inactive', $user->fresh()->status);
        $this->assertSame('archived', $student->fresh()->enrollment_status);
        $this->assertNotNull($student->fresh()->alumni_archived_at);
        $this->assertSame('approved', $futureUser->fresh()->status);
        $this->assertSame('alumni', $futureStudent->fresh()->enrollment_status);
        $this->assertNull($futureStudent->fresh()->alumni_archived_at);

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'student.alumni_archived',
            'actor_user_id' => null,
            'subject_type' => Student::class,
            'subject_id' => $student->id,
        ]);

        $this->artisan('nawara:archive-expired-alumni')->assertExitCode(0);
        $this->assertSame(1, AuditLog::where('event', 'student.alumni_archived')->count());
        $this->assertDatabaseHas('students', ['id' => $student->id, 'user_id' => $user->id]);
    }
}
