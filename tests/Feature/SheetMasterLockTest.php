<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\MaterialRequest;
use App\Models\Project;
use App\Models\SheetSyncRun;
use App\Models\StockTransaction;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Ledger\ExportFileLedgerSource;
use App\Services\Ledger\LedgerSource;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SheetMasterLockTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoDataSeeder::class);
        config(['inventory.sheet_is_master' => true]);
    }

    private function user(string $email): User
    {
        return User::query()->where('email', $email)->firstOrFail();
    }

    private function deliveryPayload(): array
    {
        return [
            'supplier_id' => Supplier::query()->firstOrFail()->id,
            'dr_number' => 'DR-LOCK-1',
            'received_date' => now()->toDateString(),
            'lines' => [['item_id' => Item::query()->firstOrFail()->id, 'quantity' => 5]],
        ];
    }

    public function test_staff_cannot_post_delivery_when_sheet_is_master(): void
    {
        $before = StockTransaction::query()->count();

        $this->actingAs($this->user('staff@apollosolar.local'))
            ->from(route('receive-stock.index'))
            ->post(route('receive-stock.delivery.store'), $this->deliveryPayload())
            ->assertRedirect(route('receive-stock.index'))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'Google Sheet'));

        $this->assertSame($before, StockTransaction::query()->count());
    }

    public function test_item_and_project_edits_are_locked(): void
    {
        $admin = $this->user('admin@apollosolar.local');
        $item = Item::query()->firstOrFail();

        $this->actingAs($admin)->put(route('items.update', $item), ['name' => 'Changed'])
            ->assertSessionHas('error');
        $this->actingAs($admin)->post(route('admin.projects.store'), ['code' => 'X1', 'name' => 'X1', 'status' => 'ongoing'])
            ->assertSessionHas('error');

        $this->assertNotSame('Changed', $item->fresh()->name);
        $this->assertFalse(Project::query()->where('code', 'X1')->exists());
    }

    public function test_writes_allowed_when_flag_off(): void
    {
        config(['inventory.sheet_is_master' => false]);
        $before = StockTransaction::query()->count();

        $this->actingAs($this->user('staff@apollosolar.local'))
            ->post(route('receive-stock.delivery.store'), $this->deliveryPayload())
            ->assertSessionHasNoErrors()
            ->assertSessionMissing('error');

        $this->assertGreaterThan($before, StockTransaction::query()->count());
    }

    public function test_material_requests_still_work_when_sheet_is_master(): void
    {
        $crew = $this->user('crewlead@apollosolar.local');
        $item = Item::query()->where('current_stock', '>', 5)->firstOrFail();

        $this->actingAs($crew)->post(route('material-requests.store'), [
            'project_id' => Project::query()->firstOrFail()->id,
            'needed_date' => now()->addDays(3)->toDateString(),
            'lines' => [['item_id' => $item->id, 'quantity' => 1]],
        ])->assertSessionMissing('error');

        $this->assertSame(1, MaterialRequest::query()->count());
    }

    public function test_locked_pages_show_banner_and_flag_forms(): void
    {
        $this->actingAs($this->user('staff@apollosolar.local'))
            ->get(route('receive-stock.index'))
            ->assertOk()
            ->assertSee('Managed in the Google Sheet')
            ->assertSee('data-sheet-locked-patterns', false);
    }

    public function test_admin_sync_now_creates_manual_run(): void
    {
        $this->app->bind(LedgerSource::class, fn () => new ExportFileLedgerSource(base_path('tests/Fixtures/asvi_ledger_export.txt')));

        $this->actingAs($this->user('admin@apollosolar.local'))
            ->post(route('admin.sheet-sync.run'))
            ->assertRedirect(route('admin.index', ['tab' => 'sync']))
            ->assertSessionHas('success');

        $run = SheetSyncRun::query()->firstOrFail();
        $this->assertSame(SheetSyncRun::TRIGGER_MANUAL, $run->trigger);
        $this->assertTrue(Item::query()->where('sku', 'ASVI-001')->exists());
    }

    public function test_staff_cannot_trigger_sync(): void
    {
        $this->actingAs($this->user('staff@apollosolar.local'))
            ->post(route('admin.sheet-sync.run'))
            ->assertForbidden();
    }

    public function test_admin_sync_tab_lists_runs(): void
    {
        SheetSyncRun::query()->create([
            'trigger' => 'schedule', 'status' => 'failed', 'started_at' => now(), 'finished_at' => now(),
            'message' => 'Google Sheets API error 403',
        ]);

        $this->actingAs($this->user('admin@apollosolar.local'))
            ->get(route('admin.index', ['tab' => 'sync']))
            ->assertOk()
            ->assertSee('Google Sheet Sync')
            ->assertSee('Google Sheets API error 403')
            ->assertSee('Sync now');
    }
}
