<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Item;
use App\Models\LookupValue;
use App\Models\Project;
use App\Models\SheetSyncRun;
use App\Models\StockTransaction;
use App\Models\Supplier;
use App\Services\Ledger\ExportFileLedgerSource;
use App\Services\Ledger\LedgerParser;
use App\Services\Ledger\LedgerSource;
use App\Services\Ledger\LedgerSyncService;
use App\Services\Ledger\StockStatus;
use Database\Seeders\RoleSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LedgerSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleSeeder::class, UserSeeder::class]);
    }

    private function tabs(): array
    {
        return (new ExportFileLedgerSource(base_path('tests/Fixtures/asvi_ledger_export.txt')))->fetch();
    }

    /** Clear the SAMPLE remark on the given [tab, sheetRow] pairs so those rows count. */
    private function unsample(array $tabs, array $rows): array
    {
        foreach ($rows as [$tab, $sheetRow]) {
            $header = $tabs[$tab][0];
            $tabs[$tab][$sheetRow - 1][array_search('Remarks', $header, true)] = 'real';
        }

        return $tabs;
    }

    private function sync(array $tabs): SheetSyncRun
    {
        return app(LedgerSyncService::class)->sync((new LedgerParser)->parse($tabs), SheetSyncRun::TRIGGER_CLI);
    }

    /** Sheet rows for ASVI-001: opening 40, delivery 60, issues 36 + 24, adjustment -1. */
    private function asvi001Rows(): array
    {
        return [
            ['Beginning Inventory', 2],
            ['Deliveries', 2],
            ['Issued', 2], ['Issued', 5],
            ['Adjustments', 2],
        ];
    }

    public function test_first_sync_creates_catalog(): void
    {
        $run = $this->sync($this->tabs());

        $this->assertSame(SheetSyncRun::STATUS_SUCCESS, $run->status);
        $this->assertSame(483, Item::query()->count());
        $this->assertSame(12, Category::query()->count());
        $this->assertSame(4, Supplier::query()->count());
        $this->assertSame(15, Project::query()->count());
        $this->assertSame(483, $run->counts['items_created']);

        $clamp = Item::query()->where('sku', 'ASVI-151')->firstOrFail();
        $this->assertSame('B. MOUNTING SYSTEM', $clamp->category->boq_part);
        $this->assertSame('Mounting Accessories', $clamp->category->name);
        $this->assertSame('MNT', $clamp->category->code);
        $this->assertSame('U-Type Mid Clamp - U-Type PV Mounting Mid Clamp', $clamp->name);
        $this->assertSame('150.00', $clamp->min_stock_level);

        $panel = Item::query()->where('sku', 'ASVI-001')->firstOrFail();
        $this->assertSame('IAN SOLAR', $panel->defaultSupplier->name);
        $this->assertSame('IAN SOLAR', $panel->brand);
        $this->assertSame('IAN670-132BCDGF', $panel->model);

        $this->assertSame(['pc', 'unit', 'set', 'pair', 'm', 'roll', 'box', 'pack', 'tube', 'lot'], LookupValue::valuesFor(LookupValue::LIST_UNIT));
        $this->assertCount(6, LookupValue::valuesFor(LookupValue::LIST_ADJUSTMENT_REASON));
        $this->assertTrue(Project::query()->where('name', 'Dr. Jhiao')->exists());
        $this->assertSame(0, StockTransaction::query()->count());
    }

    public function test_sync_is_idempotent(): void
    {
        $tabs = $this->unsample($this->tabs(), $this->asvi001Rows());
        $this->sync($tabs);
        $txIds = StockTransaction::query()->orderBy('id')->pluck('id')->all();

        $run = $this->sync($tabs);

        $this->assertSame(0, $run->counts['items_created']);
        $this->assertSame(0, $run->counts['items_updated']);
        $this->assertSame(0, $run->counts['movements_created']);
        $this->assertSame(0, $run->counts['movements_updated']);
        $this->assertSame(483, Item::query()->count());
        $this->assertSame(15, Project::query()->count());
        $this->assertSame($txIds, StockTransaction::query()->orderBy('id')->pluck('id')->all());
    }

    public function test_item_change_in_sheet_updates_item(): void
    {
        $tabs = $this->tabs();
        $this->sync($tabs);
        $tabs['Items'][1][9] = '25';

        $run = $this->sync($tabs);

        $this->assertSame(1, $run->counts['items_updated']);
        $this->assertSame('25.00', Item::query()->where('sku', 'ASVI-001')->value('min_stock_level'));
    }

    public function test_item_removed_from_sheet_is_deactivated_not_deleted(): void
    {
        $tabs = $this->tabs();
        $this->sync($tabs);
        array_pop($tabs['Items']);

        $run = $this->sync($tabs);

        $this->assertSame(1, $run->counts['items_deactivated']);
        $item = Item::query()->where('sku', 'ASVI-483')->firstOrFail();
        $this->assertFalse($item->is_active);
    }

    public function test_inactive_status_in_sheet_deactivates_item(): void
    {
        $tabs = $this->tabs();
        $tabs['Items'][2][10] = 'Inactive';

        $this->sync($tabs);

        $this->assertFalse(Item::query()->where('sku', 'ASVI-002')->firstOrFail()->is_active);
    }

    public function test_movements_compute_on_hand(): void
    {
        $this->sync($this->unsample($this->tabs(), $this->asvi001Rows()));

        $panel = Item::query()->where('sku', 'ASVI-001')->firstOrFail();
        $this->assertSame('39.00', $panel->current_stock);
        $this->assertSame('OK', StockStatus::label(39, 20));

        $issue = StockTransaction::query()->where('sheet_tab', 'Issued')->where('sheet_row', 2)->firstOrFail();
        $this->assertSame(StockTransaction::SOURCE_SHEET, $issue->source);
        $this->assertSame(StockTransaction::TYPE_ISSUE, $issue->type);
        $this->assertSame('36.00', $issue->quantity);
        $this->assertSame('64.00', $issue->balance_after);
        $this->assertSame('STALLION', $issue->project->name);
        $this->assertSame('MRS-0001', $issue->reference);
        $this->assertSame('Site engineer', $issue->handled_by);

        $opening = StockTransaction::query()->where('sheet_tab', 'Beginning Inventory')->firstOrFail();
        $this->assertTrue($opening->is_opening_balance);
        $this->assertSame('2026-12-01', $opening->transaction_date->toDateString());

        $delivery = StockTransaction::query()->where('sheet_tab', 'Deliveries')->firstOrFail();
        $this->assertSame('IAN SOLAR', $delivery->supplier->name);
        $this->assertSame('DR-10231', $delivery->reference);

        $adj = StockTransaction::query()->where('sheet_tab', 'Adjustments')->firstOrFail();
        $this->assertSame('-1.00', $adj->quantity);
        $this->assertSame('Damaged', $adj->reason);
        $this->assertSame('63.00', $adj->balance_after);
    }

    public function test_negative_on_hand_matches_sheet(): void
    {
        // ASVI-412: opening 2 (Beginning Inventory row with Opening Qty 2), issued 3.
        $tabs = $this->tabs();
        $openingRow = null;
        foreach ($tabs['Beginning Inventory'] as $i => $row) {
            if (($row[0] ?? '') === 'ASVI-412') {
                $openingRow = $i + 1;
            }
        }
        $tabs = $this->unsample($tabs, [['Beginning Inventory', $openingRow], ['Issued', 10]]);

        $run = $this->sync($tabs);

        $this->assertSame('-1.00', Item::query()->where('sku', 'ASVI-412')->value('current_stock'));
        $this->assertSame('Check: negative', StockStatus::label(-1, 0));
        $this->assertNotContains('ASVI-412', array_column($run->mismatches, 'item_code'));
    }

    public function test_reorder_and_out_of_stock_labels(): void
    {
        $this->assertSame('Reorder', StockStatus::label(3, 3));
        $this->assertSame('Reorder', StockStatus::label(120, 150));
        $this->assertSame('Out of stock', StockStatus::label(0, 0));
        $this->assertSame('Out of stock', StockStatus::label(0, 20));
        $this->assertSame('OK', StockStatus::label(5, 0));
    }

    public function test_deleted_sheet_row_removes_movement(): void
    {
        $tabs = $this->unsample($this->tabs(), $this->asvi001Rows());
        $this->sync($tabs);
        $tabs['Issued'][4] = [];

        $run = $this->sync($tabs);

        $this->assertSame(1, $run->counts['movements_deleted']);
        $this->assertFalse(StockTransaction::query()->where('sheet_tab', 'Issued')->where('sheet_row', 5)->exists());
        $this->assertSame('63.00', Item::query()->where('sku', 'ASVI-001')->value('current_stock'));
    }

    public function test_unknown_item_row_is_reported_not_fatal(): void
    {
        $tabs = $this->unsample($this->tabs(), [['Deliveries', 2], ['Deliveries', 3]]);
        $tabs['Deliveries'][1][2] = 'ASVI-999';

        $run = $this->sync($tabs);

        $this->assertSame(SheetSyncRun::STATUS_SUCCESS, $run->status);
        $this->assertSame(1, StockTransaction::query()->count());
        $this->assertSame(['tab' => 'Deliveries', 'row' => 2], array_intersect_key($run->errors[0], ['tab' => 1, 'row' => 1]));
        $this->assertStringContainsString('ASVI-999', $run->errors[0]['message']);
    }

    public function test_issue_to_project_missing_from_lists_creates_project(): void
    {
        $tabs = $this->unsample($this->tabs(), [['Issued', 2]]);
        $tabs['Issued'][1][5] = 'New Site Batangas';

        $run = $this->sync($tabs);

        $this->assertSame(16, Project::query()->count());
        $this->assertSame(1, $run->counts['projects_created'] - 15);
    }

    public function test_mismatch_against_stock_on_hand_is_recorded(): void
    {
        // The fixture's Stock On Hand includes SAMPLE rows, which the sync skips.
        $run = $this->sync($this->tabs());

        $codes = array_column($run->mismatches, 'item_code');
        $this->assertContains('ASVI-001', $codes);
        $row = $run->mismatches[array_search('ASVI-001', $codes, true)];
        $this->assertEquals(39.0, $row['sheet_on_hand']);
        $this->assertEquals(0.0, $row['db_on_hand']);
    }

    public function test_run_records_failure_and_keeps_data(): void
    {
        $this->sync($this->tabs());
        $broken = new class implements LedgerSource
        {
            public function fetch(): array
            {
                throw new \RuntimeException('Google said no');
            }
        };

        $run = app(LedgerSyncService::class)->run($broken, SheetSyncRun::TRIGGER_SCHEDULE);

        $this->assertSame(SheetSyncRun::STATUS_FAILED, $run->status);
        $this->assertStringContainsString('Google said no', $run->message);
        $this->assertSame(483, Item::query()->count());
    }

    public function test_dry_run_writes_nothing(): void
    {
        $source = new ExportFileLedgerSource(base_path('tests/Fixtures/asvi_ledger_export.txt'));

        $run = app(LedgerSyncService::class)->run($source, SheetSyncRun::TRIGGER_CLI, dryRun: true);

        $this->assertSame(483, $run->counts['items_created']);
        $this->assertSame(0, Item::query()->count());
        $this->assertSame(0, SheetSyncRun::query()->count());
    }
}
