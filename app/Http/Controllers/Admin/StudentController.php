<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StudentController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorizeAccess($request);
        $status = $request->validate(['status' => ['nullable', 'in:all,active,alumni,archived']])['status'] ?? 'active';
        $retentionExpiredCount = Student::query()
            ->where('enrollment_status', 'alumni')
            ->whereNotNull('alumni_retention_expires_at')
            ->where('alumni_retention_expires_at', '<=', now())
            ->whereNull('alumni_archived_at')
            ->count();
        $retentionExpiringCount = Student::query()
            ->where('enrollment_status', 'alumni')
            ->whereNotNull('alumni_retention_expires_at')
            ->where('alumni_retention_expires_at', '>', now())
            ->where('alumni_retention_expires_at', '<=', now()->addDays(30))
            ->whereNull('alumni_archived_at')
            ->count();

        $students = Student::query()
            ->when($status !== 'all', fn ($query) => $query->where('enrollment_status', $status))
            ->with(['user', 'classHistories' => fn ($query) => $query->where('status', 'active')->with('schoolClass.academicYear')])
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.students.index', compact('students', 'status', 'retentionExpiredCount', 'retentionExpiringCount'));
    }


    public function markAsAlumni(Request $request, Student $student): RedirectResponse
    {
        $this->authorizeAccess($request);
        abort_unless($request->user()->role === UserRole::GuruBK->value, 403);

        DB::transaction(function () use ($request, $student): void {
            $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($actor->role === UserRole::GuruBK->value && $actor->status === 'approved', 403);

            $profile = \App\Models\StaffProfile::query()
                ->where('user_id', $actor->id)
                ->lockForUpdate()
                ->first();
            abort_unless($profile?->employment_status === 'active', 403);

            $student = Student::query()->lockForUpdate()->findOrFail($student->id);
            $studentUser = User::query()->lockForUpdate()->findOrFail($student->user_id);
            abort_unless(
                $studentUser->role === UserRole::Student->value
                && $studentUser->status === 'approved',
                422,
                'Akun murid tidak lagi berstatus aktif dan disetujui.'
            );

            if ($student->enrollment_status !== 'active') {
                abort(422, 'Hanya murid aktif yang dapat diproses menjadi alumni.');
            }

            $activeHistory = $student->classHistories()
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            $before = [
                'enrollment_status' => $student->enrollment_status,
                'user_status' => $studentUser->status,
                'active_class_history_id' => $activeHistory?->id,
            ];

            if ($activeHistory) {
                $activeHistory->update([
                    'status' => 'inactive',
                    'end_date' => now()->toDateString(),
                ]);
            }

            $now = now();
            $student->forceFill([
                'enrollment_status' => 'alumni',
                'alumni_at' => $now,
                'alumni_retention_expires_at' => $now->copy()->addYear(),
            ])->save();

            $studentUser->forceFill(['status' => 'inactive'])->save();
            DB::table('sessions')->where('user_id', $studentUser->id)->delete();

            AuditLog::create([
                'actor_user_id' => $actor->id,
                'event' => 'student.marked_as_alumni',
                'subject_type' => Student::class,
                'subject_id' => $student->id,
                'old_values' => $before,
                'new_values' => [
                    'enrollment_status' => 'alumni',
                    'user_status' => 'inactive',
                    'alumni_at' => $now->toIso8601String(),
                    'alumni_retention_expires_at' => $now->copy()->addYear()->toIso8601String(),
                    'active_class_history_closed' => (bool) $activeHistory,
                ],
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 2000),
            ]);
        });

        return redirect()->route('admin.students.index')
            ->with('success', 'Status alumni berhasil diperbarui dan dicatat dalam audit.');
    }

    public function create(Request $request): View
    {
        $this->authorizeAccess($request);
        $classes = SchoolClass::query()
            ->with('academicYear')
            ->where('status', 'active')
            ->whereHas('academicYear', fn ($query) => $query->where('status', 'active'))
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
        $this->authorizeAccess($request);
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
            $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless(
                in_array($actor->role, [UserRole::Admin->value, UserRole::GuruBK->value], true)
                && $actor->status === 'approved',
                403
            );

            if ($actor->role === UserRole::GuruBK->value) {
                $profile = \App\Models\StaffProfile::query()
                    ->where('user_id', $actor->id)
                    ->lockForUpdate()
                    ->first();
                abort_unless($profile?->employment_status === 'active', 403);
            }

            $class = SchoolClass::query()->lockForUpdate()->findOrFail($validated['school_class_id']);

            if ($class->status !== 'active' || $class->academicYear?->status !== 'active') {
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
                'actor_user_id' => $actor->id,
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


    public function edit(Request $request, Student $student): View
    {
        $this->authorizeAccess($request);
        $student->load('user');
        $isArchived = $student->enrollment_status === 'archived';

        return view('admin.students.edit', compact('student', 'isArchived'));
    }

    public function update(Request $request, Student $student): RedirectResponse
    {
        $this->authorizeAccess($request);
        $student->load('user');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'nis' => ['required', 'string', 'max:30', Rule::unique('students', 'nis')->ignore($student->id)],
            'gender' => ['required', Rule::in(['L', 'P'])],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
        ]);

        DB::transaction(function () use ($request, $student, $validated): void {
            $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless(
                in_array($actor->role, [UserRole::Admin->value, UserRole::GuruBK->value], true)
                && $actor->status === 'approved',
                403
            );

            if ($actor->role === UserRole::GuruBK->value) {
                $profile = \App\Models\StaffProfile::query()
                    ->where('user_id', $actor->id)
                    ->lockForUpdate()
                    ->first();
                abort_unless($profile?->employment_status === 'active', 403);
            }

            $lockedStudent = Student::query()->lockForUpdate()->findOrFail($student->id);
            abort_unless(
                $lockedStudent->enrollment_status !== 'archived',
                422,
                'Data alumni yang telah diarsipkan bersifat read-only dan tidak dapat diubah melalui pengelolaan murid aktif.'
            );
            $lockedUser = User::query()->lockForUpdate()->findOrFail($lockedStudent->user_id);

            $before = [
                'name' => $lockedUser->name,
                'nis' => $lockedStudent->nis,
                'gender' => $lockedStudent->gender,
                'date_of_birth' => $lockedStudent->date_of_birth?->toDateString(),
            ];

            $lockedUser->forceFill(['name' => $validated['name']])->save();
            $lockedStudent->forceFill([
                'nis' => $validated['nis'],
                'gender' => $validated['gender'],
                'date_of_birth' => $validated['date_of_birth'] ?? null,
            ])->save();

            $after = [
                'name' => $lockedUser->name,
                'nis' => $lockedStudent->nis,
                'gender' => $lockedStudent->gender,
                'date_of_birth' => $lockedStudent->date_of_birth?->toDateString(),
            ];

            AuditLog::create([
                'actor_user_id' => $actor->id,
                'event' => 'student.profile_updated',
                'subject_type' => Student::class,
                'subject_id' => $lockedStudent->id,
                'old_values' => $before,
                'new_values' => $after,
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 2000),
            ]);
        });

        return redirect()->route('admin.students.index')
            ->with('success', 'Data pribadi murid berhasil diperbarui dan dicatat dalam audit. Username, program, penempatan kelas, dan status akun tidak diubah.');
    }

    public function placementForm(Request $request, Student $student): View
    {
        $this->authorizeAccess($request);
        abort_unless($student->enrollment_status === 'active', 404);
        $student->load(['user', 'classHistories' => fn ($query) => $query->where('status', 'active')->with('schoolClass')]);
        $currentHistory = $student->classHistories->first();
        $classes = SchoolClass::query()->with('academicYear')
            ->where('status', 'active')->where('program', $student->program)
            ->whereHas('academicYear', fn ($query) => $query->where('status', 'active'))
            ->orderBy('grade_level')->orderBy('name')->get()
            ->map(function (SchoolClass $class): SchoolClass {
                $class->setAttribute('active_student_count', $class->activeStudentCount());
                return $class;
            });

        return view('admin.students.placement', compact('student', 'currentHistory', 'classes') + ['isCounselor' => auth()->user()->role === 'guru_bk']);
    }

    public function storePlacement(Request $request, Student $student): RedirectResponse
    {
        $this->authorizeAccess($request);
        abort_unless($request->user()->role === 'guru_bk', 403);
        $validated = $request->validate([
            'school_class_id' => ['required', 'integer', 'exists:school_classes,id'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($request, $student, $validated): void {
            $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($actor->role === UserRole::GuruBK->value && $actor->status === 'approved', 403);

            $profile = \App\Models\StaffProfile::query()
                ->where('user_id', $actor->id)
                ->lockForUpdate()
                ->first();
            abort_unless($profile?->employment_status === 'active', 403);

            $student = Student::query()->lockForUpdate()->findOrFail($student->id);
            $targetYearId = SchoolClass::query()->whereKey($validated['school_class_id'])->value('academic_year_id');
            abort_unless($targetYearId, 404);
            $targetYear = \App\Models\AcademicYear::query()->lockForUpdate()->findOrFail($targetYearId);
            $target = SchoolClass::query()->lockForUpdate()->findOrFail($validated['school_class_id']);
            abort_unless((int) $target->academic_year_id === (int) $targetYear->id, 409);
            $current = $student->classHistories()->where('status', 'active')->lockForUpdate()->first();

            if ($student->enrollment_status !== 'active') {
                abort(422, 'Hanya murid aktif yang dapat ditempatkan atau dipindahkan.');
            }
            if ($target->status !== 'active' || $target->academicYear?->status !== 'active' || $target->program !== $student->program) {
                abort(422, 'Kelas tujuan tidak aktif atau berbeda jalur program. Jalur program murid tidak dapat diubah.');
            }
            if ($current && (int) $current->school_class_id === (int) $target->id) {
                abort(422, 'Murid sudah berada di kelas tersebut.');
            }
            if ($target->capacity > SchoolClass::MAX_CAPACITY || $target->activeStudentCount() >= min((int) $target->capacity, SchoolClass::MAX_CAPACITY)) {
                abort(422, 'Kelas tujuan sudah mencapai kapasitas maksimum 40 murid.');
            }

            $oldValues = [
                'school_class_id' => $current?->school_class_id,
                'reason' => $current?->reason,
                'status' => $current?->status,
            ];
            if ($current) {
                $current->update(['status' => 'inactive', 'end_date' => now()->toDateString()]);
            }

            $history = $student->classHistories()->create([
                'school_class_id' => $target->id,
                'start_date' => now()->toDateString(),
                'placement_method' => 'manual',
                'status' => 'active',
                'reason' => $validated['reason'] ?? null,
            ]);

            AuditLog::create([
                'actor_user_id' => $request->user()->id,
                'event' => $current ? 'student.class_transferred' : 'student.class_placed',
                'subject_type' => Student::class,
                'subject_id' => $student->id,
                'old_values' => $oldValues,
                'new_values' => [
                    'school_class_id' => $target->id,
                    'history_id' => $history->id,
                    'reason' => $history->reason,
                    'status' => 'active',
                ],
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 2000),
            ]);
        });

        return redirect()->route('admin.students.index')->with('success', 'Penempatan atau mutasi kelas berhasil disimpan dan dicatat dalam audit.');
    }

    public function updatePlacementReason(Request $request, Student $student, \App\Models\StudentClassHistory $history): RedirectResponse
    {
        $this->authorizeAccess($request);
        abort_unless($request->user()->role === UserRole::GuruBK->value, 403);
        $validated = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);

        DB::transaction(function () use ($request, $student, $history, $validated): void {
            $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($actor->role === UserRole::GuruBK->value && $actor->status === 'approved', 403);

            $profile = \App\Models\StaffProfile::query()
                ->where('user_id', $actor->id)
                ->lockForUpdate()
                ->first();
            abort_unless($profile?->employment_status === 'active', 403);

            $lockedStudent = Student::query()->lockForUpdate()->findOrFail($student->id);
            $lockedHistory = \App\Models\StudentClassHistory::query()
                ->lockForUpdate()
                ->findOrFail($history->id);
            abort_unless(
                (int) $lockedHistory->student_id === (int) $lockedStudent->id
                && $lockedHistory->status === 'active'
                && $lockedStudent->enrollment_status === 'active',
                404
            );

            $before = $lockedHistory->reason;
            $lockedHistory->update(['reason' => $validated['reason'] ?? null]);

            AuditLog::create([
                'actor_user_id' => $actor->id,
                'event' => 'student.class_reason_updated',
                'subject_type' => Student::class,
                'subject_id' => $lockedStudent->id,
                'old_values' => ['history_id' => $lockedHistory->id, 'reason' => $before],
                'new_values' => ['history_id' => $lockedHistory->id, 'reason' => $lockedHistory->reason],
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 2000),
            ]);
        });

        return redirect()->route('admin.students.placement', $student)->with('success', 'Catatan internal penempatan berhasil diperbarui.');
    }

    public function importForm(Request $request): View
    {
        $this->authorizeAccess($request);
        return view('admin.students.import');
    }

    public function downloadTemplate(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $this->authorizeAccess($request);
        $headers = ['nama', 'nis', 'username', 'jenis_kelamin', 'tanggal_lahir', 'program', 'kelas', 'tahun_ajaran'];
        $sample = ['Ahmad Contoh', '2026001', 'ahmad_2026', 'L', '2013-05-10', 'bilingual', 'VII Bilingual 1', '2026/2027'];

        return response()->streamDownload(function () use ($headers, $sample): void {
            $output = fopen('php://output', 'w');
            fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
            fputcsv($output, $headers, ';');
            fputcsv($output, $sample, ';');
            fclose($output);
        }, 'template-impor-murid.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function previewImport(Request $request): View|RedirectResponse
    {
        $this->authorizeAccess($request);
        $request->session()->forget(['student_import_preview', 'student_import_credentials']);
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,csv,txt', 'max:5120'],
        ]);

        try {
            $rows = $this->readImportFile($request->file('file')->getRealPath(), $request->file('file')->getClientOriginalExtension());
        } catch (\Throwable $exception) {
            return back()->withErrors(['file' => 'Berkas tidak dapat dibaca. Pastikan menggunakan template NAWARA dan format XLSX atau CSV.']);
        }

        if (count($rows) < 2) {
            return back()->withErrors(['file' => 'Berkas belum memiliki baris data murid.']);
        }

        if (count($rows) > 501) {
            return back()->withErrors(['file' => 'Impor dibatasi maksimal 500 baris murid per proses. Pisahkan file menjadi beberapa bagian.']);
        }

        $headers = array_map(fn ($value) => strtolower(trim((string) $value)), array_shift($rows));
        $required = ['nama', 'nis', 'username', 'jenis_kelamin', 'tanggal_lahir', 'program', 'kelas', 'tahun_ajaran'];
        if (count($headers) !== count(array_unique($headers))) {
            return back()->withErrors(['file' => 'Nama kolom tidak boleh berulang. Gunakan template NAWARA.']);
        }
        if (array_diff($required, $headers)) {
            return back()->withErrors(['file' => 'Kolom wajib tidak lengkap. Unduh dan gunakan template NAWARA.']);
        }

        $seenNis = [];
        $seenUsername = [];
        $incomingCounts = [];
        $initialCounts = SchoolClass::query()
            ->where('status', 'active')
            ->get()
            ->keyBy('id')
            ->map(fn (SchoolClass $class) => $class->activeStudentCount())
            ->all();
        $preview = [];

        foreach ($rows as $index => $values) {
            if (count(array_filter($values, fn ($value) => trim((string) $value) !== '')) === 0) {
                continue;
            }

            $errors = [];
            if (count($values) > count($headers)) {
                $extraValues = array_slice($values, count($headers));
                if (count(array_filter($extraValues, fn ($value) => trim((string) $value) !== '')) > 0) {
                    $errors[] = 'Jumlah kolom pada baris ini melebihi template.';
                }
            }

            $data = [];
            foreach ($required as $field) {
                $position = array_search($field, $headers, true);
                $data[$field] = trim((string) ($values[$position] ?? ''));
            }

            if ($data['tanggal_lahir'] !== '' && is_numeric($data['tanggal_lahir'])) {
                $serial = (float) $data['tanggal_lahir'];
                if ($serial < 1 || $serial > 100000) {
                    $data['tanggal_lahir'] = 'INVALID_DATE';
                } else {
                    $data['tanggal_lahir'] = gmdate('Y-m-d', (int) round(($serial - 25569) * 86400));
                }
            }

            if ($data['nama'] === '' || mb_strlen($data['nama']) > 255) $errors[] = 'Nama wajib diisi (maks. 255 karakter).';
            if ($data['nis'] === '' || mb_strlen($data['nis']) > 30) $errors[] = 'NIS wajib diisi (maks. 30 karakter).';
            if ($data['username'] === '' || !preg_match('/^[A-Za-z0-9_-]{1,50}$/', $data['username'])) $errors[] = 'Username hanya boleh berisi huruf, angka, garis bawah, atau tanda hubung.';
            if (User::where('username', $data['username'])->exists() || isset($seenUsername[$data['username']])) $errors[] = 'Username sudah digunakan atau duplikat dalam file.';
            if (Student::where('nis', $data['nis'])->exists() || isset($seenNis[$data['nis']])) $errors[] = 'NIS sudah terdaftar atau duplikat dalam file.';
            if (!in_array(strtoupper($data['jenis_kelamin']), ['L', 'P'], true)) $errors[] = 'Jenis kelamin harus L atau P.';
            if ($data['tanggal_lahir'] !== '') {
                $birthDate = \DateTimeImmutable::createFromFormat('!Y-m-d', $data['tanggal_lahir']);
                $dateErrors = \DateTimeImmutable::getLastErrors();
                if (!$birthDate
                    || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
                    || $birthDate->format('Y-m-d') !== $data['tanggal_lahir']
                    || $birthDate >= new \DateTimeImmutable('today')) {
                    $errors[] = 'Tanggal lahir harus berupa tanggal kalender valid sebelum hari ini (YYYY-MM-DD).';
                }
            }
            if (!in_array($data['program'], ['bilingual', 'regular'], true)) $errors[] = 'Program harus bilingual atau regular.';

            $class = SchoolClass::query()->with('academicYear')
                ->where('name', $data['kelas'])
                ->where('program', $data['program'])
                ->whereHas('academicYear', fn ($query) => $query->where('name', $data['tahun_ajaran'])->where('status', 'active'))
                ->where('status', 'active')
                ->first();

            if (!$class) {
                $errors[] = 'Kelas aktif tidak ditemukan atau program/tahun ajaran tidak cocok.';
            }

            // Hanya baris yang lolos validasi data yang boleh mengonsumsi kuota kelas.
            if (!$errors && $class) {
                $nextCount = ($incomingCounts[$class->id] ?? 0) + 1;
                if ($class->capacity > SchoolClass::MAX_CAPACITY
                    || ($initialCounts[$class->id] ?? 0) + $nextCount > min((int) $class->capacity, SchoolClass::MAX_CAPACITY)) {
                    $errors[] = 'Kapasitas kelas tidak mencukupi untuk seluruh baris impor.';
                } else {
                    $incomingCounts[$class->id] = $nextCount;
                }
            }

            $seenNis[$data['nis']] = true;
            $seenUsername[$data['username']] = true;
            $preview[] = ['row' => $index + 2, 'data' => $data, 'errors' => $errors, 'valid' => count($errors) === 0];
        }

        if (!$preview) {
            return back()->withErrors(['file' => 'Tidak ditemukan baris data yang dapat diproses.']);
        }

        $request->session()->put('student_import_preview', [
            'user_id' => (int) $request->user()->id,
            'created_at' => now()->timestamp,
            'rows' => $preview,
        ]);

        return view('admin.students.import-preview', [
            'preview' => $preview,
            'validCount' => collect($preview)->where('valid', true)->count(),
            'invalidCount' => collect($preview)->where('valid', false)->count(),
        ]);
    }

    public function confirmImport(Request $request): RedirectResponse
    {
        $this->authorizeAccess($request);
        $storedPreview = $request->session()->get('student_import_preview');
        if (!is_array($storedPreview)
            || (int) ($storedPreview['user_id'] ?? 0) !== (int) $request->user()->id
            || !isset($storedPreview['created_at'], $storedPreview['rows'])
            || !is_array($storedPreview['rows'])
            || empty($storedPreview['rows'])
            || (int) $storedPreview['created_at'] < now()->subMinutes(30)->timestamp) {
            $request->session()->forget('student_import_preview');
            return redirect()->route('admin.students.import')->withErrors(['file' => 'Pratinjau impor tidak ditemukan atau sudah kedaluwarsa. Silakan unggah ulang.']);
        }

        $preview = $storedPreview['rows'];
        if (collect($preview)->contains(fn ($row) => !is_array($row) || !($row['valid'] ?? false) || !isset($row['data']) || !is_array($row['data']))) {
            return redirect()->route('admin.students.import')
                ->withErrors(['file' => 'Perbaiki seluruh baris bermasalah pada file Excel, lalu unggah ulang.']);
        }

        $credentials = [];

        DB::transaction(function () use ($request, $preview, &$credentials): void {
            $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($actor->status === 'approved'
                && in_array($actor->role, [UserRole::Admin->value, UserRole::GuruBK->value], true), 403);

            if ($actor->role === UserRole::GuruBK->value) {
                $profile = \App\Models\StaffProfile::query()
                    ->where('user_id', $actor->id)
                    ->lockForUpdate()
                    ->first();
                abort_unless($profile?->employment_status === 'active', 403);
            }

            $nisValues = collect($preview)->pluck('data.nis')->map(fn ($value) => (string) $value)->all();
            $usernameValues = collect($preview)->pluck('data.username')->map(fn ($value) => (string) $value)->all();
            abort_unless(
                count($nisValues) === count(array_unique($nisValues))
                && count($usernameValues) === count(array_unique($usernameValues)),
                422,
                'Pratinjau impor mengandung NIS atau username duplikat.'
            );

            $classIds = collect($preview)->map(function ($row) {
                $data = $row['data'];
                return SchoolClass::query()
                    ->where('name', $data['kelas'])
                    ->where('program', $data['program'])
                    ->whereHas('academicYear', fn ($query) => $query->where('name', $data['tahun_ajaran'])->where('status', 'active'))
                    ->value('id');
            })->unique()->filter()->values();

            $classes = SchoolClass::query()->whereIn('id', $classIds)->lockForUpdate()->get()->keyBy('id');
            abort_unless($classes->count() === $classIds->count(), 422, 'Satu atau lebih kelas tujuan tidak lagi tersedia.');
            $initialCounts = $classes->mapWithKeys(fn (SchoolClass $class) => [$class->id => $class->activeStudentCount()])->all();
            $incomingCounts = [];

            $existingUsernames = User::query()->whereIn('username', $usernameValues)->pluck('username')->all();
            $existingNis = Student::query()->whereIn('nis', $nisValues)->pluck('nis')->all();
            if ($existingUsernames || $existingNis) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'file' => 'Ada username atau NIS yang sudah digunakan. Unggah ulang untuk memperbarui validasi.',
                ]);
            }

            foreach ($preview as $row) {
                $data = $row['data'];
                $class = SchoolClass::query()->with('academicYear')
                    ->where('name', $data['kelas'])
                    ->where('program', $data['program'])
                    ->whereHas('academicYear', fn ($query) => $query->where('name', $data['tahun_ajaran'])->where('status', 'active'))
                    ->firstOrFail();

                $incomingCounts[$class->id] = ($incomingCounts[$class->id] ?? 0) + 1;
                if ($class->status !== 'active'
                    || $class->academicYear?->status !== 'active'
                    || $class->capacity > SchoolClass::MAX_CAPACITY
                    || $initialCounts[$class->id] + $incomingCounts[$class->id] > min((int) $class->capacity, SchoolClass::MAX_CAPACITY)) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'file' => 'Kapasitas kelas berubah atau tidak mencukupi. Unggah ulang dan periksa pratinjau.',
                    ]);
                }

                if (User::where('username', $data['username'])->exists() || Student::where('nis', $data['nis'])->exists()) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'file' => 'Ada username atau NIS yang sudah digunakan. Unggah ulang untuk memperbarui validasi.',
                    ]);
                }

                $password = \Illuminate\Support\Str::random(16);
                $user = new User();
                $user->forceFill([
                    'name' => $data['nama'],
                    'username' => $data['username'],
                    'role' => UserRole::Student->value,
                    'status' => 'approved',
                    'password' => $password,
                    'must_change_password' => true,
                ]);
                $user->save();

                $student = $user->student()->create([
                    'nis' => $data['nis'],
                    'gender' => strtoupper($data['jenis_kelamin']),
                    'date_of_birth' => $data['tanggal_lahir'] !== '' ? $data['tanggal_lahir'] : null,
                    'program' => $data['program'],
                    'enrollment_status' => 'active',
                ]);

                $student->classHistories()->create([
                    'school_class_id' => $class->id,
                    'start_date' => now()->toDateString(),
                    'placement_method' => 'import',
                    'status' => 'active',
                ]);

                $credentials[] = ['name' => $data['nama'], 'nis' => $data['nis'], 'username' => $data['username'], 'password' => Crypt::encryptString($password)];
                AuditLog::create([
                    'actor_user_id' => $request->user()->id,
                    'event' => 'student.imported',
                    'subject_type' => Student::class,
                    'subject_id' => $student->id,
                    'new_values' => [
                        'name' => $user->name,
                        'username' => $user->username,
                        'nis' => $student->nis,
                        'program' => $student->program,
                        'school_class_id' => $class->id,
                        'placement_method' => 'import',
                        'account_status' => 'approved',
                        'must_change_password' => true,
                    ],
                    'ip_address' => $request->ip(),
                    'user_agent' => substr((string) $request->userAgent(), 0, 2000),
                ]);
            }
        });

        $request->session()->forget('student_import_preview');
        $request->session()->put('student_import_credentials', [
            'user_id' => (int) $request->user()->id,
            'created_at' => now()->timestamp,
            'items' => $credentials,
        ]);

        return redirect()->route('admin.students.import.credentials');
    }

    public function credentials(Request $request): View
    {
        $this->authorizeAccess($request);
        $actor = User::query()->findOrFail($request->user()->id);
        abort_unless(
            $actor->status === 'approved'
            && in_array($actor->role, [UserRole::Admin->value, UserRole::GuruBK->value], true),
            403
        );
        if ($actor->role === UserRole::GuruBK->value) {
            abort_unless($actor->staffProfile?->employment_status === 'active', 403);
        }

        $storedCredentials = $request->session()->get('student_import_credentials');
        if (!is_array($storedCredentials)
            || (int) ($storedCredentials['user_id'] ?? 0) !== (int) $request->user()->id
            || !isset($storedCredentials['created_at'], $storedCredentials['items'])
            || !is_array($storedCredentials['items'])
            || empty($storedCredentials['items'])
            || (int) $storedCredentials['created_at'] < now()->subMinutes(30)->timestamp) {
            $request->session()->forget('student_import_credentials');
            abort(404);
        }

        // Pull before rendering so credentials can only be viewed once.
        $credentials = $request->session()->pull('student_import_credentials')['items'];
        $credentials = array_map(function (array $item): array {
            abort_unless(isset($item['name'], $item['nis'], $item['username'], $item['password']), 404);
            $item['password'] = Crypt::decryptString($item['password']);
            return $item;
        }, $credentials);

        return view('admin.students.import-credentials', compact('credentials'));
    }

    private function authorizeAccess(Request $request): void
    {
        $user = $request->user();

        abort_unless($user && in_array($user->role, ['admin', 'guru_bk'], true), 403);

        if ($user->role === 'guru_bk') {
            abort_unless(
                $user->status === 'approved'
                    && $user->staffProfile?->employment_status === 'active',
                403,
                'Akses hanya tersedia bagi Guru BK dengan profil kepegawaian aktif.'
            );
        }
    }

    private function readImportFile(string $path, string $extension): array
    {
        if (strtolower($extension) === 'csv' || strtolower($extension) === 'txt') {
            $handle = fopen($path, 'r');
            $first = fgets($handle);
            rewind($handle);
            $delimiter = substr_count((string) $first, ';') > substr_count((string) $first, ',') ? ';' : ',';
            $rows = [];
            while (($row = fgetcsv($handle, 0, $delimiter)) !== false) $rows[] = $row;
            fclose($handle);
            if (isset($rows[0][0])) $rows[0][0] = preg_replace('/^\xEF\xBB\xBF/', '', $rows[0][0]);
            return $rows;
        }

        if (!class_exists(\ZipArchive::class)) {
            throw new \RuntimeException('PHP ZIP extension is required to read XLSX.');
        }

        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) throw new \RuntimeException('Invalid XLSX file.');

        // Reject archives with excessive expansion or entry counts before parsing XML.
        if ($zip->numFiles > 30) {
            $zip->close();
            throw new \RuntimeException('XLSX archive contains too many entries.');
        }
        $expandedBytes = 0;
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $stat = $zip->statIndex($index);
            $expandedBytes += (int) ($stat['size'] ?? 0);
            if ($expandedBytes > 10 * 1024 * 1024) {
                $zip->close();
                throw new \RuntimeException('XLSX archive expands beyond the allowed size.');
            }
        }

        $sharedStrings = [];
        $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
        if ($sharedXml !== false) {
            $xml = simplexml_load_string($sharedXml, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_COMPACT);
            $mainNs = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
            foreach ($xml->children($mainNs)->si as $item) {
                $text = '';
                foreach ($item->xpath('.//*[local-name()="t"]') ?: [] as $part) $text .= (string) $part;
                $sharedStrings[] = $text;
            }
        }

        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        if ($sheetXml === false) throw new \RuntimeException('Worksheet not found.');

        $xml = simplexml_load_string($sheetXml, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_COMPACT);
        if (!$xml) throw new \RuntimeException('Invalid worksheet XML.');

        $rows = [];
        $mainNs = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        foreach ($xml->children($mainNs)->sheetData->children($mainNs)->row ?? [] as $row) {
            $values = [];
            foreach ($row->children($mainNs)->c ?? [] as $cell) {
                preg_match('/^([A-Z]+)/', (string) $cell['r'], $matches);
                $column = 0;
                foreach (str_split($matches[1] ?? 'A') as $letter) $column = $column * 26 + ord($letter) - 64;
                $column--;
                $type = (string) $cell['t'];
                $cellChildren = $cell->children($mainNs);
                $value = (string) ($cellChildren->v ?? '');
                if ($type === 's') $value = $sharedStrings[(int) $value] ?? '';
                elseif ($type === 'inlineStr') {
                    $inlineText = '';
                    foreach ($cellChildren->is->xpath('.//*[local-name()="t"]') ?: [] as $part) $inlineText .= (string) $part;
                    $value = $inlineText;
                }
                $values[$column] = $value;
            }
            if ($values) {
                ksort($values);
                $rows[] = array_replace(array_fill(0, max(array_keys($values)) + 1, ''), $values);
            }
        }

        return $rows;
    }

}
