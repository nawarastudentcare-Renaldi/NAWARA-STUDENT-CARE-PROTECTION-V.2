<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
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
        ]);

        DB::transaction(function () use ($request, $validated): void {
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
}
