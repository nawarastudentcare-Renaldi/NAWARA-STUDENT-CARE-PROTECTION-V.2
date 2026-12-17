<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentClassHistory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class AdminStudentManagementTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role): User
    {
        $user = User::forceCreate([
            'name' => 'Pengguna Uji',
            'username' => 'uji-' . $role . '-' . (User::count() + 1),
            'email' => $role . '-' . (User::count() + 1) . '@example.test',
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

    private function makeClass(string $program = 'bilingual', int $capacity = 40, string $nameSuffix = ''): SchoolClass
    {
        $year = AcademicYear::query()->where('name', '2026/2027')->first();

        if (! $year) {
            $year = AcademicYear::forceCreate([
                'name' => '2026/2027',
                'start_date' => '2026-07-01',
                'end_date' => '2027-06-30',
                'status' => 'active',
            ]);
        }

        return SchoolClass::forceCreate([
            'academic_year_id' => $year->id,
            'name' => 'VII ' . strtoupper(substr($program, 0, 1)) . $nameSuffix,
            'grade_level' => 'VII',
            'program' => $program,
            'capacity' => $capacity,
            'status' => 'active',
        ]);
    }

    public function test_admin_can_create_student_account_and_class_placement(): void
    {
        $admin = $this->makeUser('admin');
        $class = $this->makeClass();

        $this->actingAs($admin)
            ->post(route('admin.students.store'), [
                'name' => 'Murid Baru',
                'username' => 'murid_baru01',
                'nis' => 'NIS-001',
                'gender' => 'P',
                'date_of_birth' => '2013-05-10',
                'program' => 'bilingual',
                'school_class_id' => $class->id,
                'initial_password' => 'PasswordMurid123',
            ])
            ->assertRedirect(route('admin.students.index'));

        $user = User::where('username', 'murid_baru01')->firstOrFail();
        $student = Student::where('nis', 'NIS-001')->firstOrFail();

        $this->assertSame('student', $user->role);
        $this->assertSame('approved', $user->status);
        $this->assertTrue($user->must_change_password);
        $this->assertTrue(Hash::check('PasswordMurid123', $user->password));
        $this->assertSame($class->id, $student->classHistories()->where('status', 'active')->firstOrFail()->school_class_id);

        $audit = AuditLog::where('event', 'student.created')->firstOrFail();
        $this->assertSame($admin->id, $audit->actor_user_id);
        $this->assertArrayNotHasKey('password', $audit->new_values);
        $this->assertArrayNotHasKey('initial_password', $audit->new_values);
    }

    public function test_guru_bk_without_active_staff_profile_cannot_access_student_management_or_import_credentials(): void
    {
        $inactive = $this->makeUser('guru_bk');
        $inactive->staffProfile()->update(['employment_status' => 'inactive']);

        $this->actingAs($inactive)->get(route('admin.students.index'))->assertForbidden();
        $this->get(route('admin.students.create'))->assertForbidden();
        $this->get(route('admin.students.import'))->assertForbidden();
        $this->get(route('admin.students.import.credentials'))->assertForbidden();

        $missing = $this->makeUser('guru_bk');
        $missing->staffProfile()->delete();

        $this->actingAs($missing)->get(route('admin.students.index'))->assertForbidden();
        $this->get(route('admin.students.import'))->assertForbidden();
    }

    public function test_guru_bk_can_access_student_list_and_create_student_accounts(): void
    {
        $bk = $this->makeUser('guru_bk');
        $class = $this->makeClass();

        $this->actingAs($bk)->get(route('admin.students.index'))
            ->assertOk()
            ->assertSee('Impor Excel')
            ->assertSee('Tambah Murid')
            ->assertSee(route('admin.students.import'), false)
            ->assertSee(route('admin.students.create'), false);

        $this->post(route('admin.students.store'), [
            'name' => 'Murid Dibuat BK',
            'username' => 'murid_dibuat_bk',
            'nis' => 'NIS-BK-CREATE',
            'gender' => 'L',
            'program' => 'bilingual',
            'school_class_id' => $class->id,
            'initial_password' => 'PasswordMurid123',
        ])->assertRedirect(route('admin.students.index'));

        $this->assertDatabaseHas('students', [
            'nis' => 'NIS-BK-CREATE',
            'enrollment_status' => 'active',
        ]);
    }

    public function test_guru_bk_can_open_student_import_tools(): void
    {
        $bk = $this->makeUser('guru_bk');

        $this->actingAs($bk)
            ->get(route('admin.students.import'))
            ->assertOk()
            ->assertSee('Impor');

        $this->get(route('admin.students.import.template'))
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }

    public function test_guru_bk_can_place_and_transfer_students_with_audit(): void
    {
        $bk = $this->makeUser('guru_bk');
        $oldClass = $this->makeClass('bilingual');
        $targetClass = $this->makeClass('bilingual', 40, ' Tujuan');

        $studentUser = $this->makeUser('student');
        $student = $studentUser->student()->create([
            'nis' => 'NIS-BK-PLACEMENT',
            'gender' => 'P',
            'program' => 'bilingual',
            'enrollment_status' => 'active',
        ]);
        $oldHistory = $student->classHistories()->create([
            'school_class_id' => $oldClass->id,
            'start_date' => '2026-07-01',
            'placement_method' => 'manual',
            'status' => 'active',
        ]);

        $this->actingAs($bk)
            ->get(route('admin.students.placement', $student))
            ->assertOk();

        $this->post(route('admin.students.placement.store', $student), [
            'school_class_id' => $targetClass->id,
            'reason' => 'Penyesuaian pembinaan oleh Guru BK.',
        ])->assertRedirect(route('admin.students.index'));

        $this->assertDatabaseHas('student_class_histories', [
            'id' => $oldHistory->id,
            'status' => 'inactive',
        ]);
        $newHistory = $student->classHistories()->where('status', 'active')->firstOrFail();
        $this->assertSame($targetClass->id, $newHistory->school_class_id);
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $bk->id,
            'event' => 'student.class_transferred',
            'subject_id' => $student->id,
        ]);
    }


    public function test_student_program_must_match_selected_class_program(): void
    {
        $admin = $this->makeUser('admin');
        $class = $this->makeClass('regular');

        $this->actingAs($admin)
            ->from(route('admin.students.create'))
            ->post(route('admin.students.store'), [
                'name' => 'Murid Bilingual',
                'username' => 'murid_bilingual',
                'nis' => 'NIS-002',
                'gender' => 'L',
                'program' => 'bilingual',
                'school_class_id' => $class->id,
                'initial_password' => 'PasswordMurid123',
            ])
            ->assertStatus(422);

        $this->assertDatabaseMissing('users', ['username' => 'murid_bilingual']);
    }

    public function test_student_cannot_be_added_when_class_is_full(): void
    {
        $admin = $this->makeUser('admin');
        $class = $this->makeClass('bilingual', 1);
        $existingUser = $this->makeUser('student');
        $existingStudent = $existingUser->student()->create([
            'nis' => 'NIS-EXIST',
            'gender' => 'L',
            'program' => 'bilingual',
            'enrollment_status' => 'active',
        ]);
        $existingStudent->classHistories()->create([
            'school_class_id' => $class->id,
            'start_date' => '2026-07-01',
            'placement_method' => 'manual',
            'status' => 'active',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.students.store'), [
                'name' => 'Murid Kedua',
                'username' => 'murid_kedua',
                'nis' => 'NIS-003',
                'gender' => 'P',
                'program' => 'bilingual',
                'school_class_id' => $class->id,
                'initial_password' => 'PasswordMurid123',
            ])
            ->assertStatus(422);

        $this->assertDatabaseMissing('users', ['username' => 'murid_kedua']);
    }

    public function test_admin_can_preview_and_confirm_csv_import_with_one_time_credentials(): void
    {
        $admin = $this->makeUser('admin');
        $this->makeClass('bilingual', 40);

        $csv = "nama;nis;username;jenis_kelamin;tanggal_lahir;program;kelas;tahun_ajaran\n"
            . "Murid Impor;NIS-CSV-01;murid_csv01;L;2013-05-10;bilingual;VII B;2026/2027\n";

        $response = $this->actingAs($admin)
            ->post(route('admin.students.import.preview'), [
                'file' => UploadedFile::fake()->createWithContent('murid.csv', $csv),
            ]);

        $response->assertOk()->assertViewHas('validCount', 1)->assertViewHas('invalidCount', 0);
        $this->assertDatabaseMissing('students', ['nis' => 'NIS-CSV-01']);

        $this->post(route('admin.students.import.confirm'))
            ->assertRedirect(route('admin.students.import.credentials'));

        $student = Student::where('nis', 'NIS-CSV-01')->firstOrFail();
        $user = $student->user;

        $this->assertSame('approved', $user->status);
        $this->assertTrue($user->must_change_password);
        $this->assertSame('import', $student->classHistories()->firstOrFail()->placement_method);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'student.imported',
            'subject_id' => $student->id,
        ]);

        $this->get(route('admin.students.import.credentials'))
            ->assertOk()
            ->assertSee('murid_csv01')
            ->assertSee('Kata Sandi Awal');

        $this->get(route('admin.students.import.credentials'))->assertNotFound();
    }

    public function test_import_preview_and_credentials_are_bound_to_the_staff_account_that_created_them(): void
    {
        $admin = $this->makeUser('admin');
        $otherBk = $this->makeUser('guru_bk');
        $this->makeClass('bilingual', 40);

        $csv = "nama;nis;username;jenis_kelamin;tanggal_lahir;program;kelas;tahun_ajaran\n"
            . "Murid Rahasia;NIS-SESSION-01;murid_session01;L;;bilingual;VII B;2026/2027\n";

        $this->actingAs($admin)
            ->post(route('admin.students.import.preview'), [
                'file' => UploadedFile::fake()->createWithContent('murid.csv', $csv),
            ])->assertOk();

        $this->actingAs($otherBk)
            ->post(route('admin.students.import.confirm'))
            ->assertRedirect(route('admin.students.import'));

        $this->assertDatabaseMissing('students', ['nis' => 'NIS-SESSION-01']);

        $this->withSession(['student_import_credentials' => [
            'user_id' => $admin->id,
            'created_at' => now()->timestamp,
            'items' => [['name' => 'Murid Rahasia', 'nis' => 'NIS-SESSION-01', 'username' => 'murid_session01', 'password' => encrypt('secret')]],
        ]])->get(route('admin.students.import.credentials'))->assertNotFound();
    }

    public function test_import_preview_accepts_the_full_limit_of_500_student_rows(): void
    {
        $admin = $this->makeUser('admin');
        $this->makeClass('bilingual', 40);

        $csv = "nama;nis;username;jenis_kelamin;tanggal_lahir;program;kelas;tahun_ajaran\n";
        for ($index = 1; $index <= 500; $index++) {
            $csv .= "Murid {$index};NIS-FULL-LIMIT-{$index};murid_full_limit_{$index};L;;bilingual;VII B;2026/2027\n";
        }

        $this->actingAs($admin)
            ->post(route('admin.students.import.preview'), [
                'file' => UploadedFile::fake()->createWithContent('murid-500.csv', $csv),
            ])
            ->assertOk()
            ->assertViewHas('preview', fn ($preview) => count($preview) === 500);
    }

    public function test_import_preview_rejects_more_than_500_rows(): void
    {
        $admin = $this->makeUser('admin');
        $this->makeClass('bilingual', 40);

        $csv = "nama;nis;username;jenis_kelamin;tanggal_lahir;program;kelas;tahun_ajaran\n";
        for ($index = 1; $index <= 501; $index++) {
            $csv .= "Murid {$index};NIS-LIMIT-{$index};murid_limit_{$index};L;;bilingual;VII B;2026/2027\n";
        }

        $this->actingAs($admin)
            ->from(route('admin.students.import'))
            ->post(route('admin.students.import.preview'), [
                'file' => UploadedFile::fake()->createWithContent('murid.csv', $csv),
            ])
            ->assertRedirect(route('admin.students.import'))
            ->assertSessionHasErrors('file');

        $this->assertDatabaseCount('students', 0);
    }

    public function test_import_preview_rejects_duplicate_column_headers(): void
    {
        $admin = $this->makeUser('admin');
        $csv = "nama;nis;username;jenis_kelamin;tanggal_lahir;program;kelas;tahun_ajaran;nis\n"
            . "Murid;NIS-HEADER-01;murid_header01;L;;bilingual;VII B;2026/2027;NIS-OTHER\n";

        $this->actingAs($admin)
            ->from(route('admin.students.import'))
            ->post(route('admin.students.import.preview'), [
                'file' => UploadedFile::fake()->createWithContent('murid.csv', $csv),
            ])
            ->assertRedirect(route('admin.students.import'))
            ->assertSessionHasErrors('file');

        $this->assertDatabaseCount('students', 0);
    }

    public function test_import_preview_rejects_duplicate_nis_inside_file(): void
    {
        $admin = $this->makeUser('admin');
        $this->makeClass('bilingual', 40);

        $csv = "nama;nis;username;jenis_kelamin;tanggal_lahir;program;kelas;tahun_ajaran\n"
            . "Murid Satu;NIS-DUP-01;murid_satu;L;;bilingual;VII B;2026/2027\n"
            . "Murid Dua;NIS-DUP-01;murid_dua;P;;bilingual;VII B;2026/2027\n";

        $this->actingAs($admin)
            ->post(route('admin.students.import.preview'), [
                'file' => UploadedFile::fake()->createWithContent('murid.csv', $csv),
            ])
            ->assertOk()
            ->assertViewHas('invalidCount', 1);

        $this->assertDatabaseCount('students', 0);
    }


    public function test_import_preview_rejects_impossible_calendar_dates(): void
    {
        $admin = $this->makeUser('admin');
        $this->makeClass('bilingual', 40);

        $csv = "nama;nis;username;jenis_kelamin;tanggal_lahir;program;kelas;tahun_ajaran\n"
            . "Murid Tanggal;NIS-DATE-01;murid_date01;L;2020-02-30;bilingual;VII B;2026/2027\n";

        $this->actingAs($admin)
            ->post(route('admin.students.import.preview'), [
                'file' => UploadedFile::fake()->createWithContent('tanggal.csv', $csv),
            ])
            ->assertOk()
            ->assertViewHas('validCount', 0)
            ->assertViewHas('invalidCount', 1);
    }

    public function test_import_preview_rejects_nonempty_columns_beyond_the_template(): void
    {
        $admin = $this->makeUser('admin');
        $this->makeClass('bilingual', 40);

        $csv = "nama;nis;username;jenis_kelamin;tanggal_lahir;program;kelas;tahun_ajaran\n"
            . "Murid Ekstra;NIS-EXTRA-01;murid_extra01;L;;bilingual;VII B;2026/2027;DATA-TAK-DIKENAL\n";

        $this->actingAs($admin)
            ->post(route('admin.students.import.preview'), [
                'file' => UploadedFile::fake()->createWithContent('kolom-ekstra.csv', $csv),
            ])
            ->assertOk()
            ->assertViewHas('validCount', 0)
            ->assertViewHas('invalidCount', 1);
    }

    public function test_invalid_import_row_does_not_consume_the_remaining_class_capacity(): void
    {
        $admin = $this->makeUser('admin');
        $this->makeClass('bilingual', 1);

        $csv = "nama;nis;username;jenis_kelamin;tanggal_lahir;program;kelas;tahun_ajaran\n"
            . "Murid Tidak Valid;NIS-CAP-INVALID;username tidak valid;L;;bilingual;VII B;2026/2027\n"
            . "Murid Valid;NIS-CAP-VALID;murid_cap_valid;P;;bilingual;VII B;2026/2027\n";

        $this->actingAs($admin)
            ->post(route('admin.students.import.preview'), [
                'file' => UploadedFile::fake()->createWithContent('kapasitas.csv', $csv),
            ])
            ->assertOk()
            ->assertViewHas('validCount', 1)
            ->assertViewHas('invalidCount', 1);
    }

    public function test_import_confirmation_rechecks_class_capacity_after_preview(): void
    {
        $admin = $this->makeUser('admin');
        $class = $this->makeClass('bilingual', 1);

        $csv = "nama;nis;username;jenis_kelamin;tanggal_lahir;program;kelas;tahun_ajaran\n"
            . "Murid Impor;NIS-CAP-RACE;murid_cap_race;L;;bilingual;VII B;2026/2027\n";

        $this->actingAs($admin)
            ->post(route('admin.students.import.preview'), [
                'file' => UploadedFile::fake()->createWithContent('kapasitas-berubah.csv', $csv),
            ])
            ->assertOk()
            ->assertViewHas('validCount', 1);

        $existingUser = $this->makeUser('student');
        $existingStudent = $existingUser->student()->create([
            'nis' => 'NIS-CAP-EXISTING',
            'gender' => 'L',
            'program' => 'bilingual',
            'enrollment_status' => 'active',
        ]);
        $existingStudent->classHistories()->create([
            'school_class_id' => $class->id,
            'start_date' => now()->toDateString(),
            'placement_method' => 'manual',
            'status' => 'active',
        ]);

        $this->from(route('admin.students.import'))
            ->post(route('admin.students.import.confirm'))
            ->assertRedirect(route('admin.students.import'))
            ->assertSessionHasErrors('file');

        $this->assertDatabaseMissing('students', ['nis' => 'NIS-CAP-RACE']);
    }

    public function test_student_records_have_explicit_one_year_alumni_retention_fields(): void
    {
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasColumns('students', [
            'alumni_at',
            'alumni_retention_expires_at',
            'alumni_archived_at',
        ]));

        $casts = (new Student())->getCasts();
        $this->assertSame('datetime', $casts['alumni_at']);
        $this->assertSame('datetime', $casts['alumni_retention_expires_at']);
        $this->assertSame('datetime', $casts['alumni_archived_at']);
    }


    public function test_guru_bk_can_mark_student_as_alumni_and_preserve_history(): void
    {
        $bk = $this->makeUser('guru_bk');
        $studentUser = User::forceCreate([
            'name' => 'Murid Lulus',
            'username' => 'murid-lulus',
            'email' => 'murid-lulus@example.test',
            'role' => 'student',
            'status' => 'approved',
            'password' => 'Password12345',
            'must_change_password' => false,
        ]);
        $student = $studentUser->student()->create([
            'nis' => 'NIS-LULUS-01',
            'gender' => 'L',
            'program' => 'bilingual',
            'enrollment_status' => 'active',
        ]);
        $class = $this->makeClass();
        $history = $student->classHistories()->create([
            'school_class_id' => $class->id,
            'start_date' => '2026-07-01',
            'placement_method' => 'manual',
            'status' => 'active',
        ]);

        $this->actingAs($bk)
            ->post(route('admin.students.alumni', $student))
            ->assertRedirect(route('admin.students.index'))
            ->assertSessionHas('success');

        $student->refresh();
        $studentUser->refresh();
        $history->refresh();

        $this->assertSame('alumni', $student->enrollment_status);
        $this->assertNotNull($student->alumni_at);
        $this->assertTrue($student->alumni_retention_expires_at->equalTo($student->alumni_at->copy()->addYear()));
        $this->assertSame('inactive', $studentUser->status);
        $this->assertSame('inactive', $history->status);
        $this->assertSame('2026-07-01', $history->start_date->toDateString());
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $bk->id,
            'event' => 'student.marked_as_alumni',
            'subject_id' => $student->id,
        ]);
    }

    public function test_admin_cannot_mark_student_as_alumni(): void
    {
        $admin = $this->makeUser('admin');
        $studentUser = $this->makeUser('student');
        $student = $studentUser->student()->create([
            'nis' => 'NIS-ADMIN-ALUMNI-READONLY',
            'gender' => 'L',
            'program' => 'bilingual',
            'enrollment_status' => 'active',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.students.alumni', $student))
            ->assertForbidden();
    }


    public function test_admin_can_monitor_but_cannot_change_student_class_placement(): void
    {
        $admin = $this->makeUser('admin');
        $studentUser = $this->makeUser('student');
        $student = $studentUser->student()->create([
            'nis' => 'NIS-ADMIN-READONLY',
            'gender' => 'L',
            'program' => 'bilingual',
            'enrollment_status' => 'active',
        ]);
        $target = $this->makeClass();

        $this->actingAs($admin)
            ->get(route('admin.students.index'))
            ->assertOk();

        $this->post(route('admin.students.placement.store', $student), [
            'school_class_id' => $target->id,
        ])->assertForbidden();
    }


    public function test_guru_bk_can_filter_alumni_and_admin_can_monitor_alumni_list(): void
    {
        $bk = $this->makeUser('guru_bk');
        $activeUser = $this->makeUser('student');
        $activeUser->student()->create([
            'nis' => 'NIS-AKTIF-FILTER',
            'gender' => 'L',
            'program' => 'bilingual',
            'enrollment_status' => 'active',
        ]);
        $alumniUser = User::forceCreate([
            'name' => 'Alumni Terdata',
            'username' => 'alumni-terdata',
            'email' => 'alumni-terdata@example.test',
            'role' => 'student',
            'status' => 'inactive',
            'password' => 'Password12345',
            'must_change_password' => false,
        ]);
        $alumniUser->student()->create([
            'nis' => 'NIS-ALUMNI-FILTER',
            'gender' => 'P',
            'program' => 'regular',
            'enrollment_status' => 'alumni',
        ]);

        $this->actingAs($bk)
            ->get(route('admin.students.index', ['status' => 'alumni']))
            ->assertOk()
            ->assertSee('Alumni Terdata')
            ->assertDontSee('NIS-AKTIF-FILTER');

        $admin = $this->makeUser('admin');
        $this->actingAs($admin)
            ->get(route('admin.students.index', ['status' => 'alumni']))
            ->assertOk()
            ->assertSee('Alumni Terdata');
    }


    public function test_expired_alumni_are_archived_without_deleting_student_or_class_history(): void
    {
        $studentUser = $this->makeUser('student');
        $student = $studentUser->student()->create([
            'nis' => 'NIS-ALUMNI-EXPIRED',
            'gender' => 'L',
            'program' => 'bilingual',
            'enrollment_status' => 'alumni',
        ]);
        $student->forceFill([
            'alumni_at' => now()->subYears(2),
            'alumni_retention_expires_at' => now()->subYear(),
        ])->save();
        $class = $this->makeClass();
        $history = $student->classHistories()->create([
            'school_class_id' => $class->id,
            'start_date' => '2025-07-01',
            'end_date' => '2026-06-30',
            'placement_method' => 'manual',
            'status' => 'inactive',
        ]);

        $this->artisan('nawara:archive-expired-alumni')->assertExitCode(0);

        $student->refresh();
        $this->assertSame('archived', $student->enrollment_status);
        $this->assertNotNull($student->alumni_archived_at);
        $this->assertDatabaseHas('students', ['id' => $student->id, 'nis' => 'NIS-ALUMNI-EXPIRED']);
        $this->assertDatabaseHas('student_class_histories', ['id' => $history->id]);
        $this->assertDatabaseHas('users', ['id' => $studentUser->id, 'status' => 'inactive']);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'student.alumni_archived',
            'subject_type' => Student::class,
            'subject_id' => $student->id,
        ]);
    }

    public function test_alumni_with_unexpired_retention_are_not_archived(): void
    {
        $studentUser = $this->makeUser('student');
        $student = $studentUser->student()->create([
            'nis' => 'NIS-ALUMNI-RECENT',
            'gender' => 'P',
            'program' => 'regular',
            'enrollment_status' => 'alumni',
        ]);
        $student->forceFill([
            'alumni_at' => now()->subMonths(6),
            'alumni_retention_expires_at' => now()->addMonths(6),
        ])->save();

        $this->artisan('nawara:archive-expired-alumni')->assertExitCode(0);

        $this->assertSame('alumni', $student->fresh()->enrollment_status);
        $this->assertNull($student->fresh()->alumni_archived_at);
    }



    public function test_guru_bk_can_update_student_personal_data_with_audit_without_changing_account_permissions(): void
    {
        $bk = $this->makeUser('guru_bk');
        $studentUser = $this->makeUser('student');
        $studentUser->forceFill(['username' => 'akun_tetap'])->save();
        $student = $studentUser->student()->create([
            'nis' => 'NIS-BK-EDIT-OLD',
            'gender' => 'L',
            'date_of_birth' => '2013-01-10',
            'program' => 'bilingual',
            'enrollment_status' => 'active',
        ]);

        $this->actingAs($bk)
            ->get(route('admin.students.edit', $student))
            ->assertOk()
            ->assertSee('Edit Data Pribadi Murid');

        $this->put(route('admin.students.update', $student), [
            'name' => 'Nama Setelah Diperbarui',
            'nis' => 'NIS-BK-EDIT-NEW',
            'gender' => 'P',
            'date_of_birth' => '2013-02-12',
            'role' => 'admin',
            'status' => 'inactive',
            'program' => 'regular',
            'username' => 'username_baru',
        ])->assertRedirect(route('admin.students.index'));

        $student->refresh();
        $studentUser->refresh();

        $this->assertSame('Nama Setelah Diperbarui', $studentUser->name);
        $this->assertSame('akun_tetap', $studentUser->username);
        $this->assertSame('student', $studentUser->role);
        $this->assertSame('approved', $studentUser->status);
        $this->assertSame('NIS-BK-EDIT-NEW', $student->nis);
        $this->assertSame('P', $student->gender);
        $this->assertSame('bilingual', $student->program);
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $bk->id,
            'event' => 'student.profile_updated',
            'subject_type' => Student::class,
            'subject_id' => $student->id,
        ]);
    }

    public function test_student_cannot_edit_student_management_profile(): void
    {
        $studentUser = $this->makeUser('student');
        $student = $studentUser->student()->create([
            'nis' => 'NIS-SELF-EDIT',
            'gender' => 'L',
            'program' => 'regular',
            'enrollment_status' => 'active',
        ]);

        $this->actingAs($studentUser)
            ->get(route('admin.students.edit', $student))
            ->assertForbidden();

        $this->put(route('admin.students.update', $student), [
            'name' => 'Perubahan Tidak Sah',
            'nis' => 'NIS-SELF-EDIT',
            'gender' => 'L',
        ])->assertForbidden();

        $this->assertSame('Pengguna Uji', $studentUser->fresh()->name);
    }


    public function test_student_profile_update_rejects_duplicate_nis_and_future_birth_date_without_writing_audit(): void
    {
        $admin = $this->makeUser('admin');
        $firstUser = $this->makeUser('student');
        $first = $firstUser->student()->create([
            'nis' => 'NIS-VALIDATION-ONE',
            'gender' => 'L',
            'program' => 'regular',
            'enrollment_status' => 'active',
        ]);
        $secondUser = User::forceCreate([
            'name' => 'Murid Kedua',
            'username' => 'murid-kedua',
            'email' => 'murid-kedua@example.test',
            'role' => 'student',
            'status' => 'approved',
            'password' => 'Password12345',
            'must_change_password' => false,
        ]);
        $second = $secondUser->student()->create([
            'nis' => 'NIS-VALIDATION-TWO',
            'gender' => 'P',
            'program' => 'regular',
            'enrollment_status' => 'active',
        ]);

        $this->actingAs($admin)
            ->from(route('admin.students.edit', $first))
            ->put(route('admin.students.update', $first), [
                'name' => 'Nama Tidak Boleh Tersimpan',
                'nis' => $second->nis,
                'gender' => 'P',
                'date_of_birth' => now()->addDay()->toDateString(),
            ])
            ->assertSessionHasErrors(['nis', 'date_of_birth']);

        $this->assertSame('Pengguna Uji', $firstUser->fresh()->name);
        $this->assertSame('NIS-VALIDATION-ONE', $first->fresh()->nis);
        $this->assertDatabaseMissing('audit_logs', [
            'event' => 'student.profile_updated',
            'subject_type' => Student::class,
            'subject_id' => $first->id,
        ]);
    }

}
