<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Keep the database in step with the Google Sheet ledger (the sheet is the master copy).
// On Windows/XAMPP this needs a Task Scheduler entry running `php artisan schedule:run` every minute.
Schedule::command('asvi:sync-sheet --scheduled')
    ->cron('*/'.max(1, (int) config('google_sheets.sync_every_minutes', 5)).' * * * *')
    ->withoutOverlapping(10);

// Inventory Chat: delete messages older than 30 days (ChatMessage::KEEP_DAYS). Hourly, so it is a small, quick job each time.
Schedule::command('model:prune', ['--model' => [\App\Models\ChatMessage::class]])
    ->hourly()
    ->withoutOverlapping();
