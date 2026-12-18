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

        if ($user && $user->status !== 'approved') {
            // Revoke sessions for accounts that are no longer approved.
            // Role and active-employment authorization is enforced by role middleware.
            $statusCode = $user->status === 'pending' ? 401 : 403;
            auth()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            abort($statusCode, 'Akun tidak aktif atau belum disetujui.');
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
