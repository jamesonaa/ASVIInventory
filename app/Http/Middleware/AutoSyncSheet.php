<?php

namespace App\Http\Middleware;

use App\Models\SheetSyncRun;
use App\Services\Ledger\LedgerSource;
use App\Services\Ledger\LedgerSyncService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Edits typed straight into the Google Sheet reach the app without a schedule: when someone opens (or the page
 * refreshes) the dashboard, Inventory List or Project Materials and the last successful sync is older than
 * google_sheets.auto_sync_after_seconds, a sync runs after the page has been sent. At most one starts per window.
 */
class AutoSyncSheet
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->isMethod('GET') && config('google_sheets.auto_sync_on_open', true) && $this->isStale()) {
            $window = max(30, (int) config('google_sheets.auto_sync_after_seconds', 120));
            // Cache::add only succeeds for the first request in the window, so syncs never pile up.
            if (Cache::add('asvi-sheet-auto-sync', now()->toIso8601String(), $window)) {
                // Under Apache the browser waits until PHP ends, unless it knows how long the page is.
                if (! function_exists('fastcgi_finish_request') && is_string($response->getContent())) {
                    $response->headers->set('Content-Length', (string) strlen($response->getContent()));
                    $response->headers->set('Connection', 'close');
                }
                app()->terminating(function (): void {
                    app(LedgerSyncService::class)->run(app(LedgerSource::class), SheetSyncRun::TRIGGER_AUTO);
                });
            }
        }

        return $response;
    }

    private function isStale(): bool
    {
        $last = SheetSyncRun::query()->where('status', SheetSyncRun::STATUS_SUCCESS)->latest('finished_at')->value('finished_at');

        return $last === null || now()->diffInSeconds($last, true) >= (int) config('google_sheets.auto_sync_after_seconds', 120);
    }
}
