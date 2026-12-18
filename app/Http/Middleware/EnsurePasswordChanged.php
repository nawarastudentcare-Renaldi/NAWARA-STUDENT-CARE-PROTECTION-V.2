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
            // Expire this browser session as soon as the account is no longer eligible.
            // This also prevents an old session from becoming usable again after reactivation.
            auth()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'username' => 'Sesi berakhir. Silakan masuk kembali dengan akun yang aktif.',
            ]);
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
