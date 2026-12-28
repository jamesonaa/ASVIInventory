<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\Project;
use App\Models\Supplier;
use App\Models\SupplierReceipt;
use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoDataSeeder::class);
    }

    public function test_dashboard_loads_for_all_roles_with_role_appropriate_quick_actions_and_excluded_blocks_absent(): void
    {
        $admin = User::query()->where('email', 'admin@apollosolar.local')->firstOrFail();
        $staff = User::query()->where('email', 'staff@apollosolar.local')->firstOrFail();
        $crewLead = User::query()->where('email', 'crewlead@apollosolar.local')->firstOrFail();

        $adminRes = $this->actingAs($admin)->get(route('dashboard'));
        $adminRes->assertStatus(200)
            ->assertSee('Active projects')
            ->assertSee('Operations Calendar')
            ->assertDontSee('Total Items')
            ->assertDontSee('Requests to approve')
            ->assertDontSee('Waiting for action')
            ->assertDontSee('Recent movements');

        // Quick actions a role can't use are left out of the dashboard header (no "Restricted" buttons).
        $staffRes = $this->actingAs($staff)->get(route('dashboard'));
        $staffRes->assertStatus(200)
            ->assertSee('Add Item')
            ->assertDontSee('asvi-badge-restricted', false);

        $crewRes = $this->actingAs($crewLead)->get(route('dashboard'));
        $crewRes->assertStatus(200)
            ->assertDontSee('asvi-badge-restricted', false);
    }

    public function test_dashboard_summary_counts_and_chart_payloads_match_database_and_exclude_soft_deleted(): void
    {
        $admin = User::query()->where('email', 'admin@apollosolar.local')->firstOrFail();

        // Mark 1 active item inactive and soft-delete 1 item
        $inactiveItem = Item::query()->where('sku', 'ASVI-PNL-0001')->firstOrFail();
        $inactiveItem->update(['is_active' => false]);

        $deletedItem = Item::query()->where('sku', 'ASVI-INV-0001')->firstOrFail();
        $deletedItem->delete();

        $res = $this->actingAs($admin)->get(route('dashboard.inventory'));
        $res->assertStatus(200);

        $summary = $res->viewData('summary');
        $this->assertSame(14, $summary['total_items']); // 15 - 1 soft-deleted
        $this->assertSame(13, $summary['active_items']);
        $this->assertSame(1, $summary['inactive_items']);
        $this->assertSame(6, $summary['total_categories']);
        $this->assertSame(4, $summary['low_stock']); // PNL-0002, INV-0002, BAT-0002, MNT-0003
        $this->assertSame(2, $summary['out_of_stock']); // INV-0003, BRK-0002

        $pie = $res->viewData('pieChart');
        $this->assertSame(13, array_sum($pie['data']));

        $hist = $res->viewData('histogramChart');
        $this->assertSame(13, array_sum($hist['data']));
    }

    public function test_dashboard_calendar_shows_deliveries_and_projects_for_selected_month(): void
    {
        $admin = User::query()->where('email', 'admin@apollosolar.local')->firstOrFail();
        $supplier = Supplier::query()->firstOrFail();

        $targetMonth = now()->format('Y-m');
        $deliveryDate = now()->startOfMonth()->addDays(5)->toDateString();

        SupplierReceipt::query()->create([
            'supplier_id' => $supplier->id,
            'user_id' => $admin->id,
            'dr_number' => 'DR-CAL-777',
            'received_date' => $deliveryDate,
            'is_opening_balance' => false,
            'is_direct_purchase' => false,
        ]);

        $res = $this->actingAs($admin)->get(route('dashboard', ['month' => $targetMonth]));
        $res->assertStatus(200)
            ->assertSee('DR DR-CAL-777')
            ->assertSee('Quezon City Commercial Rooftop (Sample)');

        $eventsByDay = $res->viewData('eventsByDay');
        $this->assertArrayHasKey($deliveryDate, $eventsByDay);
    }

    public function test_dashboard_renders_empty_states_when_no_items_exist(): void
    {
        $admin = User::query()->where('email', 'admin@apollosolar.local')->firstOrFail();
        Item::query()->delete();
        Project::query()->delete();

        $res = $this->actingAs($admin)->get(route('dashboard.inventory'));
        $res->assertStatus(200)
            ->assertSee('No active items to chart yet.')
            ->assertSee('No stock balances to chart yet.');
    }
}
