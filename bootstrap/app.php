<?php

use App\Http\Middleware\EnsureModuleEnabled;
use App\Http\Middleware\EnsureSheetIsNotMaster;
use App\Http\Middleware\EnsureUserHasAccess;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Env;

// Apache on Windows answers several requests in one process, and putenv() is shared between them:
// one request ending could make another lose its .env settings.
if (PHP_SAPI === 'apache2handler') {
    Env::disablePutenv();
}

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'active' => EnsureUserIsActive::class,
            'role' => EnsureUserHasRole::class,
            'access' => EnsureUserHasAccess::class,
            'sheet.editable' => EnsureSheetIsNotMaster::class,
            'module' => EnsureModuleEnabled::class,
            'sheet.autosync' => \App\Http\Middleware\AutoSyncSheet::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
