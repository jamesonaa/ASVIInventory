<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One-time cut-over: empties the seeded demo catalog and every stock record so the Google Sheet
 * becomes the only source. Users, roles, sync history and system tables are kept.
 */
class PurgeDemoDataCommand extends Command
{
    protected $signature = 'asvi:purge-demo {--force : Skip the confirmation prompt}';

    protected $description = 'Delete the demo catalog and all stock records before the first Google Sheet sync (users and roles are kept)';

    /** Children before parents, so foreign keys are never violated. */
    private const TABLES = [
        'issue_draft_items',
        'issue_drafts',
        'delivery_receipt_items',
        'stock_correction_requests',
        'physical_counts',
        'physical_count_sessions',
        'stock_transactions',
        'delivery_receipts',
        'material_request_items',
        'material_requests',
        'supplier_receipts',
        'items',
        'subcategories',
        'categories',
        'suppliers',
        'projects',
        'import_logs',
    ];

    public function handle(): int
    {
        $tables = array_values(array_filter(self::TABLES, fn ($t) => Schema::hasTable($t)));
        $this->table(['Table', 'Rows to delete'], array_map(fn ($t) => [$t, DB::table($t)->count()], $tables));

        if (! $this->option('force')
            && ! $this->confirm('Delete ALL items, categories, suppliers, projects and stock records listed above?')) {
            $this->warn('Nothing was deleted.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($tables): void {
            if (Schema::hasTable('stock_transactions')) {
                DB::table('stock_transactions')->update(['reversed_transaction_id' => null]);
            }
            foreach ($tables as $table) {
                DB::table($table)->delete();
            }
        });

        $this->info('Demo data removed. Next: php artisan asvi:sync-sheet');

        return self::SUCCESS;
    }
}
