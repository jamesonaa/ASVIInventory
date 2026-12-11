<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Hides a whole module when its switch in config/inventory.php ("modules") is off.
 * The module's code, tables and data stay in place; turning the switch on brings it back.
 */
class EnsureModuleEnabled
{
    public function handle(Request $request, Closure $next, string $module): Response
    {
        abort_unless((bool) config('inventory.modules.'.$module, false), 404);

        return $next($request);
    }
}
