<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\SchoolClass;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AcademicStructureController extends Controller
{
    public function index(): View
    {
        $years = AcademicYear::query()->withCount('schoolClasses')->orderByDesc('start_date')->get();
        $classes = SchoolClass::query()->with('academicYear')->withCount([
            'studentClassHistories as active_students_count' => fn ($query) => $query->where('status', 'active')
                ->whereHas('student', fn ($student) => $student->where('enrollment_status', 'active')),
        ])->orderByDesc('academic_year_id')->orderBy('grade_level')->orderBy('program')->orderBy('name')->get();

        $activeYear = $years->firstWhere('status', 'active');
        $structure = [];
        foreach (['VII', 'VIII', 'IX'] as $grade) {
            $gradeClasses = $classes->filter(fn (SchoolClass $class) => $activeYear && (int) $class->academic_year_id === (int) $activeYear->id && $class->grade_level === $grade);
            $structure[$grade] = [
                'bilingual' => $gradeClasses->where('program', 'bilingual')->count(),
                'regular' => $gradeClasses->where('program', 'regular')->count(),
            ];
        }

        return view('admin.academic-structure.index', compact('years', 'classes', 'structure', 'activeYear'));
    }

    public function storeYear(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:20', 'unique:academic_years,name'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
        ]);

        $year = new AcademicYear();
        $year->forceFill($data + ['status' => 'planned']);
        $year->save();

        $this->audit($request, 'academic_year.created', $year, [], [
            'name' => $year->name, 'start_date' => $year->start_date->toDateString(),
            'end_date' => $year->end_date->toDateString(), 'status' => $year->status,
        ]);

        return back()->with('success', 'Tahun ajaran berhasil ditambahkan.');
    }

    public function activateYear(Request $request, AcademicYear $academicYear): RedirectResponse
    {
        DB::transaction(function () use ($request, $academicYear): void {
            // Lock the target and active year rows in a stable order; placements lock the same year first.
            $lockedYears = AcademicYear::query()
                ->where(function ($query) use ($academicYear): void {
                    $query->where('status', 'active')->orWhereKey($academicYear->id);
                })
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $targetYear = $lockedYears->get($academicYear->id);
            abort_unless($targetYear, 404);
            if ($targetYear->status === 'closed') {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'academic_year' => 'Tahun ajaran yang sudah ditutup tidak dapat diaktifkan kembali.',
                ]);
            }

            $previousYears = $lockedYears->filter(
                fn (AcademicYear $year) => (int) $year->id !== (int) $targetYear->id && $year->status === 'active'
            );

            if ($previousYears->isNotEmpty()) {
                $previousClassIds = SchoolClass::query()
                    ->whereIn('academic_year_id', $previousYears->keys())
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->pluck('id');

                $histories = \App\Models\StudentClassHistory::query()
                    ->whereIn('school_class_id', $previousClassIds)
                    ->where('status', 'active')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                $classesById = SchoolClass::query()->whereIn('id', $previousClassIds)->get()->keyBy('id');
                $completedByYear = [];
                foreach ($histories as $history) {
                    $yearId = $classesById->get($history->school_class_id)?->academic_year_id;
                    $previousYear = $previousYears->get($yearId);
                    $history->forceFill([
                        'status' => 'completed',
                        'end_date' => $previousYear?->end_date?->toDateString() ?? now()->toDateString(),
                    ])->save();
                    if ($yearId) {
                        $completedByYear[$yearId] = ($completedByYear[$yearId] ?? 0) + 1;
                    }
                }

                foreach ($previousYears as $previousYear) {
                    $previousYear->forceFill(['status' => 'closed'])->save();
                    $this->audit($request, 'academic_year.closed', $previousYear,
                        ['status' => 'active'],
                        ['status' => 'closed', 'completed_student_histories' => $completedByYear[$previousYear->id] ?? 0]);
                }
            }

            $before = $targetYear->status;
            $targetYear->forceFill(['status' => 'active'])->save();
            $this->audit($request, 'academic_year.activated', $targetYear, ['status' => $before], ['status' => 'active']);
        });

        return back()->with('success', 'Tahun ajaran aktif berhasil diperbarui.');
    }

    public function storeClass(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'academic_year_id' => ['required', 'integer', 'exists:academic_years,id'],
            'name' => ['required', 'string', 'max:50'],
            'grade_level' => ['required', Rule::in(['VII', 'VIII', 'IX'])],
            'program' => ['required', Rule::in(['bilingual', 'regular'])],
            'capacity' => ['required', 'integer', 'min:1', 'max:40'],
        ]);

        DB::transaction(function () use ($request, $data): void {
            // Lock the year row so concurrent class creation cannot bypass track quotas or duplicate names.
            $year = AcademicYear::query()->lockForUpdate()->findOrFail($data['academic_year_id']);
            if ($year->status === 'closed') {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'academic_year_id' => 'Tidak dapat menambahkan kelas pada tahun ajaran yang sudah ditutup.',
                ]);
            }

            $quota = $data['program'] === 'bilingual' ? 3 : 1;
            $existingTrackClasses = SchoolClass::query()
                ->where('academic_year_id', $year->id)
                ->where('grade_level', $data['grade_level'])
                ->where('program', $data['program'])
                ->count();

            if ($existingTrackClasses >= $quota) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'program' => 'Struktur tingkat '.$data['grade_level'].' sudah mencapai batas '.$quota.' kelas untuk program ini.',
                ]);
            }

            $exists = SchoolClass::query()->where('academic_year_id', $year->id)
                ->where('name', $data['name'])->exists();
            if ($exists) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'name' => 'Nama kelas sudah digunakan pada tahun ajaran ini.',
                ]);
            }

            $class = new SchoolClass();
            $class->forceFill($data + ['status' => 'active']);
            $class->save();

            $this->audit($request, 'school_class.created', $class, [], [
                'academic_year_id' => $class->academic_year_id, 'name' => $class->name,
                'grade_level' => $class->grade_level, 'program' => $class->program,
                'capacity' => $class->capacity, 'status' => $class->status,
            ]);
        });

        return back()->with('success', 'Kelas berhasil ditambahkan.');
    }

    public function updateClass(Request $request, SchoolClass $schoolClass): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:50'],
            'capacity' => ['required', 'integer', 'min:1', 'max:40'],
        ]);

        DB::transaction(function () use ($request, $schoolClass, $data): void {
            // Serialize capacity changes with student placement transactions on this class.
            $lockedClass = SchoolClass::query()->lockForUpdate()->findOrFail($schoolClass->id);
            $activeCount = $lockedClass->activeStudentCount();

            if ($data['capacity'] < $activeCount) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'capacity' => 'Kapasitas tidak boleh lebih kecil daripada jumlah murid aktif saat ini ('.$activeCount.').',
                ]);
            }

            $duplicateName = SchoolClass::query()
                ->where('academic_year_id', $lockedClass->academic_year_id)
                ->where('name', $data['name'])
                ->whereKeyNot($lockedClass->id)
                ->exists();
            if ($duplicateName) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'name' => 'Nama kelas sudah digunakan pada tahun ajaran ini.',
                ]);
            }

            $before = ['name' => $lockedClass->name, 'capacity' => $lockedClass->capacity];
            $lockedClass->update($data);
            $this->audit($request, 'school_class.updated', $lockedClass, $before, $data);
        });

        return back()->with('success', 'Data kelas berhasil diperbarui.');
    }

    public function toggleClassStatus(Request $request, SchoolClass $schoolClass): RedirectResponse
    {
        DB::transaction(function () use ($request, $schoolClass): void {
            // Re-read under lock so placement cannot race with class deactivation.
            $lockedClass = SchoolClass::query()->lockForUpdate()->findOrFail($schoolClass->id);
            $before = $lockedClass->status;
            $next = $before === 'active' ? 'inactive' : 'active';

            if ($next === 'inactive' && $lockedClass->activeStudentCount() > 0) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'class' => 'Kelas masih memiliki murid aktif. Pindahkan murid terlebih dahulu.',
                ]);
            }
            if ($next === 'active' && $lockedClass->academicYear?->status === 'closed') {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'class' => 'Kelas pada tahun ajaran tertutup tidak dapat diaktifkan kembali.',
                ]);
            }

            $lockedClass->forceFill(['status' => $next])->save();
            $this->audit($request, 'school_class.status_changed', $lockedClass, ['status' => $before], ['status' => $next]);
        });

        return back()->with('success', 'Status kelas berhasil diperbarui.');
    }

    private function audit(Request $request, string $event, $subject, array $old, array $new): void
    {
        AuditLog::create([
            'actor_user_id' => $request->user()->id,
            'event' => $event,
            'subject_type' => $subject::class,
            'subject_id' => $subject->id,
            'old_values' => $old,
            'new_values' => $new,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 2000),
        ]);
    }
}
