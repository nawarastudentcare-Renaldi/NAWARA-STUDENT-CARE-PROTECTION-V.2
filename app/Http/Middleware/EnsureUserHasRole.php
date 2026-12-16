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

        foreach ($roles as $role) {
            $userRole = UserRole::tryFrom($role);

            if ($userRole && $user->hasRole($userRole)) {
                return $next($request);
            }
        }

        abort(403);
    }
}
