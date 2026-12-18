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
            // Keep the denied session stable so every protected request receives
            // the same authorization response. Staff deactivation revokes database
            // sessions transactionally in the account-management controller.
            abort(401, 'Akun tidak aktif atau belum disetujui.');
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
