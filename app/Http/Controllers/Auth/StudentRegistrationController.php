<?php

namespace App\Http\Controllers\Auth;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\InAppNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StudentRegistrationController extends Controller
{
    public function create(): View
    {
        return view('auth.student-register');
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
            'password' => ['required', 'string', 'min:8', 'max:100', 'confirmed'],
        ]);

        DB::transaction(function () use ($request, $validated): void {
            $user = new User();
            $user->forceFill([
                'name' => $validated['name'],
                'username' => $validated['username'],
                'role' => UserRole::Student->value,
                'status' => 'pending',
                'password' => $validated['password'],
                'must_change_password' => false,
            ]);
            $user->save();

            $student = $user->student()->create([
                'nis' => $validated['nis'],
                'gender' => $validated['gender'],
                'date_of_birth' => $validated['date_of_birth'] ?? null,
                'program' => $validated['program'],
                'enrollment_status' => 'active',
            ]);

            AuditLog::create([
                'actor_user_id' => $user->id,
                'event' => 'student.self_registered',
                'subject_type' => User::class,
                'subject_id' => $user->id,
                'new_values' => [
                    'student_id' => $student->id,
                    'username' => $user->username,
                    'nis' => $student->nis,
                    'role' => UserRole::Student->value,
                    'account_status' => 'pending',
                    'program' => $student->program,
                ],
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 2000),
            ]);

            User::query()
                ->where('role', 'admin')
                ->where('status', 'approved')
                ->each(fn (User $admin) => InAppNotification::send(
                    $admin,
                    'Pendaftaran Murid Baru',
                    'Ada pendaftaran mandiri murid yang menunggu pemeriksaan dan persetujuan.',
                    '/admin/pendaftaran-murid',
                    'student.self_registered'
                ));
        });

        return redirect()->route('login')
            ->with('status', 'Pendaftaran berhasil dikirim. Akun Anda berstatus menunggu persetujuan petugas sekolah dan belum dapat digunakan untuk masuk.');
    }
}
