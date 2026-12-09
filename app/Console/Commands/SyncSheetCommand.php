<?php

namespace App\Console\Commands;

use App\Models\SheetSyncRun;
use App\Services\Ledger\ExportFileLedgerSource;
use App\Services\Ledger\LedgerSource;
use App\Services\Ledger\LedgerSyncService;
use Illuminate\Console\Command;

class SyncSheetCommand extends Command
{
    protected $signature = 'asvi:sync-sheet
        {--file= : Read a ledger export file instead of the live Google Sheet}
        {--dry-run : Show what would change without saving}
        {--scheduled : Mark the run as started by the scheduler}';

    protected $description = 'Update the database from the ASVI Inventory Ledger Google Sheet';

    public function handle(LedgerSyncService $service, LedgerSource $google): int
    {
        $source = $this->option('file') ? new ExportFileLedgerSource((string) $this->option('file')) : $google;
        $trigger = $this->option('scheduled') ? SheetSyncRun::TRIGGER_SCHEDULE : SheetSyncRun::TRIGGER_CLI;

        $run = $service->run($source, $trigger, (bool) $this->option('dry-run'));

        if ($run->status === SheetSyncRun::STATUS_FAILED) {
            $this->error('Sync failed: '.$run->message);

            return self::FAILURE;
        }

        if ($this->option('dry-run')) {
            $this->warn('Dry run: nothing was saved.');
        }

        $this->table(['What', 'Count'], collect($run->counts)->map(fn ($n, $k) => [str_replace('_', ' ', $k), $n])->values()->all());

        if ($run->errors !== []) {
            $this->warn(count($run->errors).' sheet row(s) were skipped:');
            foreach (array_slice($run->errors, 0, 50) as $e) {
                $this->line("  {$e['tab']} row {$e['row']}: {$e['message']}");
            }
        }

        if ($run->mismatches !== []) {
            $this->warn(count($run->mismatches).' item(s) differ from the sheet\'s Stock On Hand tab:');
            foreach (array_slice($run->mismatches, 0, 50) as $m) {
                $this->line("  {$m['item_code']}: sheet {$m['sheet_on_hand']}, database {$m['db_on_hand']}");
            }
        }

        $this->info('Sync finished.');

        return self::SUCCESS;
    }
}
