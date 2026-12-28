<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** access:clients,rfqs = the account needs at least one of these areas (App\Support\Access). */
class EnsureUserHasAccess
{
    public function handle(Request $request, Closure $next, string ...$areas): Response
    {
        $user = $request->user();

        if (! $user || ! $user->is_active || ! $user->canUse($areas)) {
            $roleName = $user?->role?->name ?? 'Unassigned';

            abort(403, "Your role ({$roleName}) does not have access to this module. Contact an Admin if you need access.");
        }

        return $next($request);
    }
}
