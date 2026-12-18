<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ConsultationRequest;
use App\Models\FormalComplaint;
use App\Models\FormalComplaintTeamAssignment;
use App\Models\StoryConversation;
use App\Models\StaffAssignment;
use App\Models\StaffPosition;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PersonnelController extends Controller
{
    private const STAFF_ROLES = ['guru_bk', 'principal', 'anti_bullying'];

    public function index(): View
    {
        $staff = User::query()->with(['staffProfile.assignments' => fn ($query) => $query->with('staffPosition')->orderByDesc('start_date')])
            ->whereIn('role', self::STAFF_ROLES)->orderBy('name')->get();
        $positions = StaffPosition::query()->where('is_active', true)->orderBy('name')->get();
        $allPositions = StaffPosition::query()->orderBy('name')->get();
        $assignableStaff = User::query()
            ->with('staffProfile')
            ->whereIn('role', self::STAFF_ROLES)
            ->where('status', 'approved')
            ->whereDoesntHave('staffProfile', fn ($query) => $query->where('employment_status', '!=', 'active'))
            ->orderBy('name')->get();

        return view('admin.personnel.index', compact('staff', 'positions', 'allPositions', 'assignableStaff'));
    }

    public function updateProfile(Request $request, User $user): RedirectResponse
    {
        abort_unless(in_array($user->role, self::STAFF_ROLES, true), 404);
        $data = $request->validate([
            'gender' => ['nullable', Rule::in(['L', 'P'])],
            'join_date' => ['nullable', 'date'],
            'employment_status' => ['required', Rule::in(['active', 'inactive', 'leave', 'retired'])],
        ]);

        DB::transaction(function () use ($request, $user, $data): void {
            $this->lockAdminActor($request);
            // Serialize profile changes for the same staff account and lock the
            // profile row before reading old values for the audit trail.
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            abort_unless(in_array($lockedUser->role, self::STAFF_ROLES, true), 404);
            $profile = $lockedUser->staffProfile()->firstOrCreate(
                ['user_id' => $lockedUser->id],
                ['employment_status' => 'active'],
            );
            $profile = $profile->newQuery()->lockForUpdate()->findOrFail($profile->id);

            if ($data['employment_status'] !== 'active') {
                $hasActiveAssignments = $profile->assignments()
                    ->whereNull('end_date')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->isNotEmpty();

                // Lock active counseling work before allowing employment deactivation.
                // This serializes the checks with concurrent complaint/consultation/story updates.
                $hasOpenComplaints = $lockedUser->role === 'guru_bk'
                    && FormalComplaint::query()
                        ->where('assigned_to_user_id', $lockedUser->id)
                        ->whereIn('status', ['submitted', 'in_review', 'waiting_student'])
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get()
                        ->isNotEmpty();

                $hasPendingConsultations = $lockedUser->role === 'guru_bk'
                    && ConsultationRequest::query()
                        ->where('counselor_staff_profile_id', $profile->id)
                        ->where('status', 'pending')
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get()
                        ->isNotEmpty();

                $hasOpenStories = $lockedUser->role === 'guru_bk'
                    && StoryConversation::query()
                        ->where('counselor_staff_profile_id', $profile->id)
                        ->whereNull('closed_at')
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get()
                        ->isNotEmpty();

                $activeTeamAssignments = $lockedUser->role === 'anti_bullying'
                    ? FormalComplaintTeamAssignment::query()
                        ->where('staff_profile_id', $profile->id)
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
                    'Status kepegawaian belum dapat diubah karena masih ada penugasan atau penanganan aktif. Selesaikan seluruhnya melalui alur resmi terlebih dahulu.'
                );
            }

            $old = [
                'gender' => $profile->gender,
                'join_date' => $profile->join_date?->toDateString(),
                'employment_status' => $profile->employment_status,
                'account_status' => $lockedUser->status,
            ];
            $profile->update($data);

            // A non-active employment status must also disable the login account.
            // Reactivation remains a separate, deliberate action in StaffAccountController.
            if ($data['employment_status'] !== 'active' && $lockedUser->status === 'approved') {
                $lockedUser->forceFill(['status' => 'inactive'])->save();
                DB::table('sessions')->where('user_id', $lockedUser->id)->delete();
            }

            $this->audit($request, 'staff_profile.updated', $profile, $old, [
                'gender' => $profile->gender,
                'join_date' => $profile->join_date?->toDateString(),
                'employment_status' => $profile->employment_status,
                'account_status' => $lockedUser->fresh()->status,
                'sessions_revoked' => $data['employment_status'] !== 'active',
            ]);
        });

        return back()->with('success', 'Profil personel berhasil diperbarui.');
    }

    public function storePosition(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:staff_positions,name'],
            'code' => ['required', 'string', 'max:50', 'alpha_dash', 'unique:staff_positions,code'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);
        DB::transaction(function () use ($request, $data): void {
            $this->lockAdminActor($request);
            $position = StaffPosition::create($data);
            $this->audit($request, 'staff_position.created', $position, [], $data + ['is_active' => true]);
        });

        return back()->with('success', 'Jabatan berhasil ditambahkan.');
    }

    public function deactivatePosition(Request $request, StaffPosition $position): RedirectResponse
    {
        DB::transaction(function () use ($request, $position): void {
            $this->lockAdminActor($request);
            $lockedPosition = StaffPosition::query()
                ->lockForUpdate()
                ->findOrFail($position->id);

            abort_unless($lockedPosition->is_active, 422, 'Jabatan ini sudah nonaktif.');

            $hasActiveAssignments = $lockedPosition->assignments()
                ->whereNull('end_date')
                ->exists();

            abort_unless(
                ! $hasActiveAssignments,
                422,
                'Akhiri seluruh penugasan aktif pada jabatan ini sebelum menonaktifkannya.'
            );

            $old = ['is_active' => $lockedPosition->is_active];
            $lockedPosition->update(['is_active' => false]);

            $this->audit(
                $request,
                'staff_position.deactivated',
                $lockedPosition,
                $old,
                ['is_active' => $lockedPosition->is_active]
            );
        });

        return back()->with('success', 'Jabatan dinonaktifkan. Riwayat penugasan tetap tersimpan.');
    }

    public function storeAssignment(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'staff_position_id' => ['required', 'integer', 'exists:staff_positions,id'],
            'start_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($request, $data): void {
            $this->lockAdminActor($request);
            $user = User::query()->lockForUpdate()->findOrFail($data['user_id']);
            abort_unless(in_array($user->role, self::STAFF_ROLES, true) && $user->status === 'approved', 422, 'Pilih akun petugas aktif.');
            $position = StaffPosition::query()
                ->where('is_active', true)
                ->lockForUpdate()
                ->findOrFail($data['staff_position_id']);
            $profile = $user->staffProfile()->firstOrCreate(
                ['user_id' => $user->id],
                ['employment_status' => 'active'],
            );
            // Lock the profile row as the serialization point for assignment
            // creation and employment-status changes for this staff member.
            $profile = $profile->newQuery()->lockForUpdate()->findOrFail($profile->id);
            abort_unless(
                $user->status === 'approved' && $profile->employment_status === 'active',
                422,
                'Penugasan hanya dapat diberikan kepada personel dengan akun dan status kepegawaian aktif.'
            );

            $duplicate = StaffAssignment::query()->where('staff_profile_id', $profile->id)
                ->where('staff_position_id', $position->id)->whereNull('end_date')->exists();
            if ($duplicate) {
                abort(422, 'Petugas sudah memiliki penugasan aktif pada jabatan ini.');
            }

            $assignment = StaffAssignment::create([
                'staff_profile_id' => $profile->id,
                'staff_position_id' => $position->id,
                'assigned_by_user_id' => $request->user()->id,
                'start_date' => $data['start_date'],
                'notes' => $data['notes'] ?? null,
            ]);
            $this->audit($request, 'staff_assignment.created', $assignment, [], [
                'user_id' => $user->id, 'staff_profile_id' => $profile->id,
                'staff_position_id' => $position->id, 'start_date' => $assignment->start_date->toDateString(),
                'notes' => $assignment->notes,
            ]);
        });

        return back()->with('success', 'Penugasan personel berhasil ditetapkan.');
    }

    public function endAssignment(Request $request, StaffAssignment $assignment): RedirectResponse
    {
        DB::transaction(function () use ($request, $assignment): void {
            $this->lockAdminActor($request);
            // Resolve the parent first, then lock User -> StaffPosition ->
            // StaffProfile -> Assignment, matching assignment creation.
            $assignmentReference = StaffAssignment::query()->findOrFail($assignment->id);
            $profileReference = $assignmentReference->staffProfile()->firstOrFail();
            $lockedUser = User::query()->lockForUpdate()->findOrFail($profileReference->user_id);
            $lockedPosition = StaffPosition::query()
                ->lockForUpdate()
                ->findOrFail($assignmentReference->staff_position_id);
            abort_unless($lockedPosition->exists, 404);
            $lockedProfile = $lockedUser->staffProfile()->lockForUpdate()->firstOrFail();
            $lockedAssignment = StaffAssignment::query()
                ->where('staff_profile_id', $lockedProfile->id)
                ->where('staff_position_id', $lockedPosition->id)
                ->lockForUpdate()
                ->findOrFail($assignment->id);

            abort_if($lockedAssignment->end_date !== null, 422, 'Penugasan ini sudah berakhir.');

            $data = $request->validate([
                'end_date' => [
                    'required',
                    'date',
                    'after_or_equal:'.$lockedAssignment->start_date->toDateString(),
                    'before_or_equal:today',
                ],
            ]);

            $lockedAssignment->update(['end_date' => $data['end_date']]);
            $this->audit(
                $request,
                'staff_assignment.ended',
                $lockedAssignment,
                ['end_date' => null],
                ['end_date' => $lockedAssignment->end_date->toDateString()],
            );
        });

        return back()->with('success', 'Penugasan diakhiri. Riwayat tetap tersimpan.');
    }

    private function lockAdminActor(Request $request): User
    {
        $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);

        abort_unless(
            $actor->role === 'admin' && $actor->status === 'approved',
            403,
            'Aksi ini hanya dapat dilakukan oleh Admin Sekolah dengan akun aktif.'
        );

        return $actor;
    }

    private function audit(Request $request, string $event, $subject, array $old, array $new): void
    {
        AuditLog::create([
            'actor_user_id' => $request->user()->id, 'event' => $event,
            'subject_type' => $subject::class, 'subject_id' => $subject->id,
            'old_values' => $old, 'new_values' => $new,
            'ip_address' => $request->ip(), 'user_agent' => substr((string) $request->userAgent(), 0, 2000),
        ]);
    }
}
