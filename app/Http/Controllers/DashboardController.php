<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\User;
use App\Models\StoryIdentitySetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function redirectByRole(Request $request): RedirectResponse
    {
        $role = UserRole::tryFrom($request->user()->role);

        return match ($role) {
            UserRole::Admin => redirect()->route('admin.dashboard'),
            UserRole::GuruBK => redirect()->route('guru-bk.dashboard'),
            UserRole::Student => redirect()->route('student.dashboard'),
            UserRole::Principal => redirect()->route('principal.dashboard'),
            UserRole::AntiBullying => redirect()->route('anti-bullying.dashboard'),
            default => abort(403),
        };
    }

    public function admin(): View
    {
        $pendingRegistrationCount = User::query()
            ->where('role', UserRole::Student->value)
            ->where('status', 'pending')
            ->count();

        $canViewAuditLogs = (int) StoryIdentitySetting::query()
            ->whereKey(1)
            ->value('authorized_admin_user_id') === (int) auth()->id();

        return view('dashboards.admin', compact('pendingRegistrationCount', 'canViewAuditLogs'));
    }

    public function guruBK(): View
    {
        return view('dashboards.guru-bk');
    }

    public function student(): View
    {
        return view('dashboards.student');
    }

    public function principal(): View
    {
        return view('dashboards.principal');
    }

    public function antiBullying(): View
    {
        return view('dashboards.anti-bullying');
    }
}
