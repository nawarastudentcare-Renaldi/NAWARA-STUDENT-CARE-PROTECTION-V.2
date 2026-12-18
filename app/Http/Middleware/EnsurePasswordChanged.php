<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordChanged
{
    public function handle(
        Request $request,
        Closure $next
    ): Response {
        $user = $request->user();

        if ($user && (
            $user->status !== 'approved'
            || (
                $user->role === 'guru_bk'
                && $user->staffProfile()->value('employment_status') !== 'active'
            )
        )) {
            // Revoke an ineligible session immediately, then return the correct
            // authorization status instead of redirecting protected API/browser tests.
            $statusCode = $user->status !== 'approved' ? 401 : 403;
            auth()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            abort($statusCode, $statusCode === 401
                ? 'Akun tidak aktif atau belum disetujui.'
                : 'Akses Guru BK hanya tersedia selama status kepegawaian aktif.');
        }

        if (
            $user
            && $user->must_change_password
            && ! $request->routeIs('password.change', 'password.change.store', 'logout')
        ) {
            return redirect()->route('password.change');
        }

        return $next($request);
    }
}
