<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ConsultationRequest;
use App\Models\FormalComplaint;
use App\Models\FormalComplaintTeamAssignment;
use App\Models\StoryConversation;
use App\Models\StaffProfile;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StaffAccountController extends Controller
{
    private const CREATABLE_ROLES = [
        UserRole::GuruBK,
        UserRole::Principal,
        UserRole::AntiBullying,
    ];

    public function index(): View
    {
        $staff = User::query()
            ->with('staffProfile')
            ->whereIn('role', array_map(
                fn (UserRole $role) => $role->value,
                self::CREATABLE_ROLES
            ))
            ->orderBy('name')
            ->paginate(15);

        return view('admin.staff-accounts.index', compact('staff'));
    }

    public function create(): View
    {
        return view('admin.staff-accounts.create', [
            'roles' => self::CREATABLE_ROLES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:50', 'alpha_dash', 'unique:users,username'],
            'email' => ['nullable', 'email', 'max:255', 'unique:users,email'],
            'role' => [
                'required',
                Rule::in(array_map(
                    fn (UserRole $role) => $role->value,
                    self::CREATABLE_ROLES
                )),
            ],
            'initial_password' => ['required', 'string', 'min:8', 'max:100'],
            'employee_number' => ['nullable', 'string', 'max:30', 'unique:staff_profiles,employee_number'],
            'phone' => ['nullable', 'string', 'max:25'],
            'gender' => ['nullable', Rule::in(['L', 'P'])],
            'join_date' => ['nullable', 'date'],
        ]);

        DB::transaction(function () use ($request, $validated): void {
            $this->lockAdminActor($request);
            $user = new User();
            $user->forceFill([
                'name' => $validated['name'],
                'username' => $validated['username'],
                'email' => $validated['email'] ?? null,
                'role' => $validated['role'],
                'status' => 'approved',
                'password' => $validated['initial_password'],
                'must_change_password' => true,
            ]);
            $user->save();

            $user->staffProfile()->create([
                'employee_number' => $validated['employee_number'] ?? null,
                'phone' => $validated['phone'] ?? null,
                'gender' => $validated['gender'] ?? null,
                'join_date' => $validated['join_date'] ?? null,
            ]);

            AuditLog::create([
                'actor_user_id' => $request->user()->id,
                'event' => 'staff_account.created',
                'subject_type' => User::class,
                'subject_id' => $user->id,
                'new_values' => [
                    'name' => $user->name,
                    'username' => $user->username,
                    'email' => $user->email,
                    'role' => $user->role,
                    'status' => $user->status,
                    'must_change_password' => true,
                    'employee_number' => $validated['employee_number'] ?? null,
                ],
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 2000),
            ]);
        });

        return redirect()
            ->route('admin.staff-accounts.index')
            ->with('success', 'Akun petugas berhasil dibuat. Sampaikan username dan password awal secara aman kepada petugas.');
    }

    public function edit(User $user): View
    {
        abort_unless($this->isManagedStaff($user), 404);

        $user->load('staffProfile');

        return view('admin.staff-accounts.edit', compact('user'));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        abort_unless($this->isManagedStaff($user), 404);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:50', 'alpha_dash', Rule::unique('users', 'username')->ignore($user->id)],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'employee_number' => ['nullable', 'string', 'max:30', Rule::unique('staff_profiles', 'employee_number')->ignore($user->staffProfile?->id)],
            'phone' => ['nullable', 'string', 'max:25'],
            'gender' => ['nullable', Rule::in(['L', 'P'])],
            'join_date' => ['nullable', 'date'],
        ]);

        DB::transaction(function () use ($request, $user, $validated): void {
            $this->lockAdminActor($request);
            // Serialize profile edits with account status changes and personnel
            // management so audit values are read from locked, current rows.
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            abort_unless($this->isManagedStaff($lockedUser), 404);

            $profile = $lockedUser->staffProfile()->firstOrCreate(
                ['user_id' => $lockedUser->id]
            );
            $profile = $profile->newQuery()->lockForUpdate()->findOrFail($profile->id);

            $oldValues = [
                'name' => $lockedUser->name,
                'username' => $lockedUser->username,
                'email' => $lockedUser->email,
                'employee_number' => $profile->employee_number,
                'phone' => $profile->phone,
                'gender' => $profile->gender,
                'join_date' => $profile->join_date?->toDateString(),
            ];

            $lockedUser->fill([
                'name' => $validated['name'],
                'username' => $validated['username'],
                'email' => $validated['email'] ?? null,
            ]);
            $lockedUser->save();

            $profile->update([
                'employee_number' => $validated['employee_number'] ?? null,
                'phone' => $validated['phone'] ?? null,
                'gender' => $validated['gender'] ?? null,
                'join_date' => $validated['join_date'] ?? null,
            ]);

            AuditLog::create([
                'actor_user_id' => $request->user()->id,
                'event' => 'staff_account.updated',
                'subject_type' => User::class,
                'subject_id' => $lockedUser->id,
                'old_values' => $oldValues,
                'new_values' => [
                    'name' => $lockedUser->name,
                    'username' => $lockedUser->username,
                    'email' => $lockedUser->email,
                    'employee_number' => $profile->employee_number,
                    'phone' => $profile->phone,
                    'gender' => $profile->gender,
                    'join_date' => $profile->join_date?->toDateString(),
                ],
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 1000),
            ]);
        });

        return redirect()->route('admin.staff-accounts.index')
            ->with('success', 'Data petugas berhasil diperbarui.');
    }

    public function toggleStatus(Request $request, User $user): RedirectResponse
    {
        abort_unless($this->isManagedStaff($user), 404);

        $newStatus = DB::transaction(function () use ($request, $user): string {
            $this->lockAdminActor($request);
            // Use the same User -> StaffProfile lock order as student intake
            // and personnel updates to avoid cross-flow deadlocks.
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            abort_unless($this->isManagedStaff($lockedUser), 404);

            $staffProfile = StaffProfile::query()
                ->where('user_id', $lockedUser->id)
                ->lockForUpdate()
                ->first();

            if (! $staffProfile) {
                $staffProfile = StaffProfile::create([
                    'user_id' => $lockedUser->id,
                    'employment_status' => 'active',
                ]);
                $staffProfile = StaffProfile::query()->lockForUpdate()->findOrFail($staffProfile->id);
            }

            $oldStatus = $lockedUser->status;
            $newStatus = $oldStatus === 'approved' ? 'inactive' : 'approved';

            if ($newStatus === 'approved') {
                abort_unless(
                    $staffProfile->employment_status === 'active',
                    422,
                    'Akun tidak dapat diaktifkan karena status kepegawaian belum aktif.'
                );
            }

            // Keep account status and active organizational assignments consistent.
            if ($newStatus === 'inactive') {
                $staffProfileId = $staffProfile->id;
                $hasActiveAssignments = $staffProfile->assignments()
                    ->whereNull('end_date')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->isNotEmpty();

                $hasOpenComplaints = $lockedUser->role === UserRole::GuruBK->value
                    && FormalComplaint::query()
                        ->where('assigned_to_user_id', $lockedUser->id)
                        ->whereIn('status', ['submitted', 'in_review', 'waiting_student'])
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get()
                        ->isNotEmpty();

                $hasPendingConsultations = $lockedUser->role === UserRole::GuruBK->value
                    && $staffProfileId
                    && ConsultationRequest::query()
                        ->where('counselor_staff_profile_id', $staffProfileId)
                        ->where('status', 'pending')
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get()
                        ->isNotEmpty();

                $hasOpenStories = $lockedUser->role === UserRole::GuruBK->value
                    && $staffProfileId
                    && StoryConversation::query()
                        ->where('counselor_staff_profile_id', $staffProfileId)
                        ->whereNull('closed_at')
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get()
                        ->isNotEmpty();

                $activeTeamAssignments = $lockedUser->role === UserRole::AntiBullying->value
                    && $staffProfileId
                    ? FormalComplaintTeamAssignment::query()
                        ->where('staff_profile_id', $staffProfileId)
                        ->whereNull('ended_at')
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get()
                    : collect();

                $activeTeamComplaintIds = $activeTeamAssignments
                    ->pluck('formal_complaint_id')
                    ->unique()
                    ->values();

                $hasActiveTeamAssignments = $activeTeamComplaintIds->isNotEmpty()
                    && FormalComplaint::query()
                        ->whereIn('id', $activeTeamComplaintIds)
                        ->where('status', 'escalated')
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->exists();

                abort_unless(
                    ! ($hasActiveAssignments || $hasOpenComplaints || $hasPendingConsultations || $hasOpenStories || $hasActiveTeamAssignments),
                    422,
                    'Akun petugas belum dapat dinonaktifkan karena masih memiliki penugasan atau penanganan aktif. Akhiri seluruh penugasan melalui alur resmi terlebih dahulu.'
                );
            }

            $lockedUser->forceFill(['status' => $newStatus])->save();

            // Revoke existing sessions immediately when an account is deactivated.
            if ($newStatus !== 'approved') {
                DB::table('sessions')->where('user_id', $lockedUser->id)->delete();
            }

            AuditLog::create([
                'actor_user_id' => $request->user()->id,
                'event' => 'staff_account.status_changed',
                'subject_type' => User::class,
                'subject_id' => $lockedUser->id,
                'old_values' => ['status' => $oldStatus],
                'new_values' => [
                    'status' => $newStatus,
                    'sessions_revoked' => $newStatus !== 'approved',
                ],
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 1000),
            ]);

            return $newStatus;
        });

        return redirect()->route('admin.staff-accounts.index')
            ->with('success', $newStatus === 'approved'
                ? 'Akun petugas berhasil diaktifkan.'
                : 'Akun petugas berhasil dinonaktifkan.');
    }

    private function lockAdminActor(Request $request): User
    {
        $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);

        abort_unless(
            $actor->role === UserRole::Admin->value && $actor->status === 'approved',
            403,
            'Aksi ini hanya dapat dilakukan oleh Admin Sekolah dengan akun aktif.'
        );

        return $actor;
    }

    private function isManagedStaff(User $user): bool
    {
        return in_array(
            $user->role,
            array_map(fn (UserRole $role) => $role->value, self::CREATABLE_ROLES),
            true
        );
    }

}
