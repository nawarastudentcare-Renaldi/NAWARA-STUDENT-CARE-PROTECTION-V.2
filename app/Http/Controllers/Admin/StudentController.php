<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StudentController extends Controller
{
    public function index(): View
    {
        $students = Student::query()
            ->with(['user', 'classHistories' => fn ($query) => $query->where('status', 'active')->with('schoolClass.academicYear')])
            ->orderByDesc('id')
            ->paginate(20);

        return view('admin.students.index', compact('students'));
    }

    public function create(): View
    {
        $classes = SchoolClass::query()
            ->with('academicYear')
            ->where('status', 'active')
            ->orderBy('grade_level')
            ->orderBy('name')
            ->get()
            ->map(function (SchoolClass $class): SchoolClass {
                $class->setAttribute('active_student_count', $class->activeStudentCount());
                return $class;
            });

        return view('admin.students.create', compact('classes'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:50', 'alpha_dash', 'unique:users,username'],
            'nis' => ['required', 'string', 'max:30', 'unique:students,nis'],
            'gender' => ['required', Rule::in(['L', 'P'])],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'program' => ['required', Rule::in(['bilingual', 'regular'])],
            'school_class_id' => ['required', 'integer', 'exists:school_classes,id'],
            'initial_password' => ['required', 'string', 'min:8', 'max:100'],
        ]);

        DB::transaction(function () use ($request, $validated): void {
            $class = SchoolClass::query()->lockForUpdate()->findOrFail($validated['school_class_id']);

            if ($class->status !== 'active') {
                abort(422, 'Kelas yang dipilih tidak aktif.');
            }

            if ($class->program !== $validated['program']) {
                abort(422, 'Program murid harus sama dengan program kelas.');
            }

            if ($class->capacity > SchoolClass::MAX_CAPACITY || $class->activeStudentCount() >= min((int) $class->capacity, SchoolClass::MAX_CAPACITY)) {
                abort(422, 'Kelas sudah mencapai batas maksimum 40 murid.');
            }

            $user = new User();
            $user->forceFill([
                'name' => $validated['name'],
                'username' => $validated['username'],
                'role' => UserRole::Student->value,
                'status' => 'approved',
                'password' => $validated['initial_password'],
                'must_change_password' => true,
            ]);
            $user->save();

            $student = $user->student()->create([
                'nis' => $validated['nis'],
                'gender' => $validated['gender'],
                'date_of_birth' => $validated['date_of_birth'] ?? null,
                'program' => $validated['program'],
                'enrollment_status' => 'active',
            ]);

            $student->classHistories()->create([
                'school_class_id' => $class->id,
                'start_date' => now()->toDateString(),
                'placement_method' => 'manual',
                'status' => 'active',
            ]);

            AuditLog::create([
                'actor_user_id' => $request->user()->id,
                'event' => 'student.created',
                'subject_type' => Student::class,
                'subject_id' => $student->id,
                'new_values' => [
                    'name' => $user->name,
                    'username' => $user->username,
                    'nis' => $student->nis,
                    'program' => $student->program,
                    'school_class_id' => $class->id,
                    'placement_method' => 'manual',
                    'account_status' => 'approved',
                    'must_change_password' => true,
                ],
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 2000),
            ]);
        });

        return redirect()->route('admin.students.index')
            ->with('success', 'Data murid dan akun berhasil dibuat. Akun aktif dan wajib mengganti kata sandi saat login pertama.');
    }
}
