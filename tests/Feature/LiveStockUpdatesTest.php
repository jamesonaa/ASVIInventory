<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\SheetSyncRun;
use App\Models\User;
use App\Services\Ledger\ExportFileLedgerSource;
use App\Services\Ledger\LedgerSource;
use Database\Seeders\RoleSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** No fixed 1 AM / 1 PM schedule: stock pages refresh themselves and pull sheet edits when the data is stale. */
class LiveStockUpdatesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleSeeder::class, UserSeeder::class]);
        $this->app->instance(LedgerSource::class, new ExportFileLedgerSource(base_path('tests/Fixtures/asvi_ledger_export.txt')));
        config(['google_sheets.auto_sync_on_open' => true, 'google_sheets.auto_sync_after_seconds' => 120]);
    }

    private function admin(): User
    {
        return User::query()->where('email', 'admin@apollosolar.local')->firstOrFail();
    }

    public function test_opening_the_dashboard_syncs_the_sheet_when_the_data_is_stale(): void
    {
        $this->assertSame(0, Item::query()->count());

        $this->actingAs($this->admin())->get(route('dashboard'))->assertOk();
        $this->app->terminate(); // the sync runs after the page is sent

        $run = SheetSyncRun::query()->latest('id')->firstOrFail();
        $this->assertSame(SheetSyncRun::TRIGGER_AUTO, $run->trigger);
        $this->assertSame(SheetSyncRun::STATUS_SUCCESS, $run->status);
        $this->assertSame(483, Item::query()->count());
    }

    public function test_no_sync_when_the_last_one_is_recent_and_only_one_per_window(): void
    {
        SheetSyncRun::query()->create(['trigger' => SheetSyncRun::TRIGGER_MANUAL, 'status' => SheetSyncRun::STATUS_SUCCESS,
            'started_at' => now()->subSeconds(30), 'finished_at' => now()->subSeconds(30)]);
        $this->actingAs($this->admin())->get(route('items.index'))->assertOk();
        $this->app->terminate();
        $this->assertSame(1, SheetSyncRun::query()->count());

        // Stale, but another page already started one in this window.
        SheetSyncRun::query()->update(['finished_at' => now()->subMinutes(10)]);
        Cache::add('asvi-sheet-auto-sync', 'taken', 120);
        $this->actingAs($this->admin())->get(route('project-materials.index'))->assertOk();
        $this->app->terminate();
        $this->assertSame(1, SheetSyncRun::query()->count());
    }

    public function test_dashboards_mark_their_live_parts_and_load_the_refresher(): void
    {
        config(['google_sheets.auto_sync_on_open' => false]);
        $this->actingAs($this->admin())->get(route('dashboard.inventory'))->assertOk()
            ->assertSee('data-live-refresh="dash-summary"', false)
            ->assertSee('data-live-refresh="dash-chart-data"', false)
            ->assertSee('js/asvi-live-refresh.js', false)
            ->assertDontSee('1 AM and 1 PM');
    }
}
