<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses app edits to data the Google Sheet ledger owns (see config/inventory.php).
 */
class EnsureSheetIsNotMaster
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('inventory.sheet_is_master')
            && $request->route()?->named(config('inventory.sheet_locked_routes', []))) {
            $message = config('inventory.sheet_locked_message');

            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 409);
            }

            return redirect()->back()->with('error', $message);
        }

        return $next($request);
    }
}
