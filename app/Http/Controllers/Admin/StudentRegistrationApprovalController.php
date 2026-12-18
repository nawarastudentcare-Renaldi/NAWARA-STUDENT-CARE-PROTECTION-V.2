<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Student;
use App\Models\User;
use App\Support\InAppNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class StudentRegistrationApprovalController extends Controller
{
    public function index(): View
    {
        $students = Student::query()
            ->with('user')
            ->whereHas('user', fn ($query) => $query
                ->where('role', 'student')
                ->where('status', 'pending'))
            ->orderBy('created_at')
            ->paginate(20);

        return view('admin.students.pending-registrations', compact('students'));
    }

    public function approve(Request $request, Student $student): RedirectResponse
    {
        DB::transaction(function () use ($request, $student): void {
            $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($actor->role === 'admin' && $actor->status === 'approved', 403);

            $lockedStudent = Student::query()->lockForUpdate()->findOrFail($student->id);
            $user = User::query()->lockForUpdate()->findOrFail($lockedStudent->user_id);

            abort_unless($user->role === 'student' && $user->status === 'pending', 422,
                'Hanya pendaftaran murid yang masih menunggu persetujuan yang dapat disetujui.');

            $before = ['role' => $user->role, 'status' => $user->status];
            $user->forceFill(['status' => 'approved'])->save();

            AuditLog::create([
                'actor_user_id' => $request->user()->id,
                'event' => 'student.self_registration_approved',
                'subject_type' => Student::class,
                'subject_id' => $lockedStudent->id,
                'old_values' => $before,
                'new_values' => ['role' => $user->role, 'status' => $user->status, 'approved_by' => $request->user()->id],
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 2000),
            ]);

            InAppNotification::send(
                $user,
                'Pendaftaran Disetujui',
                'Akun NAWARA Anda telah disetujui. Silakan masuk menggunakan username atau NIS dan kata sandi Anda.',
                '/login',
                'student.self_registration_approved'
            );
        });

        return redirect()->route('admin.students.pending-registrations')
            ->with('success', 'Pendaftaran murid disetujui. Akun sekarang dapat digunakan untuk masuk.');
    }

    public function reject(Request $request, Student $student): RedirectResponse
    {
        DB::transaction(function () use ($request, $student): void {
            $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($actor->role === 'admin' && $actor->status === 'approved', 403);

            $lockedStudent = Student::query()->lockForUpdate()->findOrFail($student->id);
            $user = User::query()->lockForUpdate()->findOrFail($lockedStudent->user_id);

            abort_unless($user->role === 'student' && $user->status === 'pending', 422,
                'Hanya pendaftaran murid yang masih menunggu persetujuan yang dapat ditolak.');

            $before = ['role' => $user->role, 'status' => $user->status];
            $user->forceFill(['status' => 'rejected'])->save();

            AuditLog::create([
                'actor_user_id' => $request->user()->id,
                'event' => 'student.self_registration_rejected',
                'subject_type' => Student::class,
                'subject_id' => $lockedStudent->id,
                'old_values' => $before,
                'new_values' => ['role' => $user->role, 'status' => $user->status, 'rejected_by' => $request->user()->id],
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 2000),
            ]);

            InAppNotification::send(
                $user,
                'Pendaftaran Belum Disetujui',
                'Pendaftaran akun NAWARA Anda belum disetujui oleh petugas sekolah. Silakan menghubungi pihak sekolah untuk informasi lebih lanjut.',
                '/login',
                'student.self_registration_rejected'
            );
        });

        return redirect()->route('admin.students.pending-registrations')
            ->with('success', 'Pendaftaran ditolak. Akun tidak dapat digunakan untuk masuk.');
    }
}
