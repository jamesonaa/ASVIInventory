<?php

namespace Database\Seeders;

use App\Services\Ledger\LedgerSyncService;
use Illuminate\Database\Seeder;

/**
 * The inactive "Google Sheet Sync" account that owns transactions imported from the sheet.
 */
class SheetSyncUserSeeder extends Seeder
{
    public function run(): void
    {
        LedgerSyncService::syncUser();
    }
}
