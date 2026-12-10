<?php

namespace App\Console\Commands;

use App\Models\Item;
use Illuminate\Console\Command;

/**
 * Safety net: gives a QR identifier to any item that does not have one yet. Never changes existing ones.
 */
class AssignQrCodesCommand extends Command
{
    protected $signature = 'asvi:assign-qr-codes';

    protected $description = 'Give a permanent QR identifier to every item that is missing one (existing QR identifiers are kept)';

    public function handle(): int
    {
        $count = Item::assignMissingQrCodes();
        $this->info($count === 0 ? 'Every item already has a QR identifier.' : "Assigned QR identifiers to {$count} item(s).");

        return self::SUCCESS;
    }
}
