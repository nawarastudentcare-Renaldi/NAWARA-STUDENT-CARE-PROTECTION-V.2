<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasRole
{
    public function handle(
        Request $request,
        Closure $next,
        string ...$roles
    ): Response {
        $user = $request->user();

        if (!$user || $user->status !== 'approved') {
            abort(401);
        }

        // A Guru BK account is usable only while its employment profile is active.
        // Enforce this centrally so every role-protected route shares the same rule,
        // including read-only pages and dashboards.
        if ($user->role === UserRole::GuruBK->value) {
            $employmentStatus = $user->staffProfile()
                ->value('employment_status');

            abort_unless(
                $employmentStatus === 'active',
                403,
                'Akses Guru BK hanya tersedia selama status kepegawaian aktif.'
            );
        }

        foreach ($roles as $role) {
            $userRole = UserRole::tryFrom($role);

            if ($userRole && $user->hasRole($userRole)) {
                return $next($request);
            }
        }

        abort(403);
    }
}
