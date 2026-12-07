<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user || ! $user->is_active || ! $user->hasRole($roles)) {
            $roleName = $user?->role?->name ?? 'Unassigned';

            abort(403, "Your role ({$roleName}) does not have access to this module. Contact an Admin if you need access.");
        }

        return $next($request);
    }
}
