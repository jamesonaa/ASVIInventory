<?php

namespace Tests\Feature;

use App\Models\SheetSyncRun;
use App\Models\StockTransaction;
use App\Models\User;
use App\Services\Ledger\ExportFileLedgerSource;
use App\Services\Ledger\LedgerParser;
use App\Services\Ledger\LedgerSyncService;
use Database\Seeders\RoleSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryLedgerViewTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleSeeder::class, UserSeeder::class]);
        config(['inventory.sheet_is_master' => true]);
        $this->staff = User::query()->where('email', 'staff@apollosolar.local')->firstOrFail();

        // Count the ASVI-001 rows (opening 40, delivered 60, issued 36 + 24, adjusted -1) and ASVI-151 (opening 200, issued 80).
        $tabs = (new ExportFileLedgerSource(base_path('tests/Fixtures/asvi_ledger_export.txt')))->fetch();
        foreach ([['Beginning Inventory', 2], ['Deliveries', 2], ['Issued', 2], ['Issued', 5], ['Adjustments', 2], ['Issued', 9]] as [$tab, $row]) {
            $tabs[$tab][$row - 1][array_search('Remarks', $tabs[$tab][0], true)] = '';
        }
        foreach ($tabs['Beginning Inventory'] as $i => $r) {
            if (($r[0] ?? '') === 'ASVI-151') {
                $tabs['Beginning Inventory'][$i][7] = '';
            }
        }
        app(LedgerSyncService::class)->sync((new LedgerParser)->parse($tabs), SheetSyncRun::TRIGGER_CLI);
    }

    public function test_inventory_list_matches_stock_on_hand_layout(): void
    {
        $this->actingAs($this->staff)
            ->get(route('items.index', ['q' => 'ASVI-001']))
            ->assertOk()
            ->assertSeeInOrder(['Item Code', 'Particular', 'Specs', 'Unit', 'BOQ Part', 'Category', 'Beginning', 'Delivered', 'Issued', 'Adjustments', 'On Hand', 'Reorder Level', 'Status'])
            ->assertSeeInOrder(['ASVI-001', 'IAN SOLAR IAN670-132BCDGF - Solar Panel', '670W N-Type Bifacial BC', 'pc', 'A. MAIN COMPONENTS', 'Solar Panels', '40', '60', '60', '-1', '39', '20', 'Approved']);
    }

    public function test_status_filters_use_sheet_labels(): void
    {
        $this->actingAs($this->staff)
            ->get(route('items.index', ['status' => 'reorder']))
            ->assertOk()
            ->assertSee('ASVI-151')
            ->assertDontSee('ASVI-001');

        $this->actingAs($this->staff)
            ->get(route('items.index', ['status' => 'ok']))
            ->assertSee('ASVI-001')
            ->assertDontSee('ASVI-151');
    }

    public function test_boq_part_filter(): void
    {
        $this->actingAs($this->staff)
            ->get(route('items.index', ['boq_part' => 'B. MOUNTING SYSTEM', 'per_page' => 100]))
            ->assertOk()
            ->assertSee('ASVI-151')
            ->assertDontSee('ASVI-001');
    }

    public function test_item_page_shows_ledger_rows(): void
    {
        $item = \App\Models\Item::query()->where('sku', 'ASVI-001')->firstOrFail();

        $this->actingAs($this->staff)
            ->get(route('items.show', $item))
            ->assertOk()
            ->assertSee('STALLION')
            ->assertSee('MRS-0001')
            ->assertSee('Site engineer')
            ->assertSee('Damaged')
            ->assertSee('IAN SOLAR');
    }

    public function test_history_shows_handled_by_and_reason(): void
    {
        $this->actingAs($this->staff)
            ->get(route('transaction-history.index'))
            ->assertOk()
            ->assertSee('Site engineer')
            ->assertSee('Damaged')
            ->assertSee('Operations Manager');

        $csv = $this->actingAs($this->staff)->get(route('transaction-history.export'))->streamedContent();
        $this->assertStringContainsString('Handled By', $csv);
        $this->assertStringContainsString('Operations Manager', $csv);
    }

    public function test_sheet_transactions_count(): void
    {
        $this->assertSame(7, StockTransaction::query()->where('source', 'sheet')->count());
    }

    public function test_stock_on_hand_layout_is_paginated(): void
    {
        $this->actingAs($this->staff)
            ->get(route('items.index', ['per_page' => 25]))
            ->assertOk()
            ->assertSee('ASVI-025')
            ->assertDontSee('ASVI-026')
            ->assertSee('Showing 1–25 of 483 items')
            ->assertSee('page=2', false);

        $this->actingAs($this->staff)
            ->get(route('items.index', ['per_page' => 25, 'page' => 2]))
            ->assertOk()
            ->assertSee('ASVI-026')
            ->assertDontSee('ASVI-025')
            ->assertSee('Showing 26–50 of 483 items');
    }

    public function test_filters_are_kept_when_changing_page(): void
    {
        $this->actingAs($this->staff)
            ->get(route('items.index', ['boq_part' => 'C. PROTECTION DEVICES', 'per_page' => 10]))
            ->assertOk()
            ->assertSee('boq_part=C.%20PROTECTION%20DEVICES', false);
    }
}
