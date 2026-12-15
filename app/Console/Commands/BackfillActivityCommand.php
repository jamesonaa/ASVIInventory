<?php

namespace App\Console\Commands;

use App\Services\Activity\ActivityRecorder;
use Illuminate\Console\Command;

class BackfillActivityCommand extends Command
{
    protected $signature = 'asvi:backfill-activity';

    protected $description = 'Add calendar activity for POs, receipts, deliveries and BOM checks saved before the activity log existed (adds missing entries only)';

    public function handle(): int
    {
        $added = ActivityRecorder::backfill();
        $this->info("Added {$added} calendar ".($added === 1 ? 'entry' : 'entries').'.');

        return self::SUCCESS;
    }
}
