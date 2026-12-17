<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\Delivery;
use App\Models\Item;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\SheetSyncRun;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Ledger\LedgerSource;
use App\Services\NotificationFeed;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class ModuleBadgesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoDataSeeder::class);
        $this->app->instance(LedgerSource::class, new class implements LedgerSource
        {
            public function fetch(): array
            {
                throw new RuntimeException('offline');
            }
        });
        Item::query()->update(['current_stock' => 100, 'reserved_stock' => 0, 'min_stock_level' => 0]);
        ActivityLog::query()->delete();
        SheetSyncRun::query()->delete();
    }

    private function admin(): User
    {
        return User::query()->where('email', 'admin@apollosolar.local')->firstOrFail();
    }

    private function warehouseUser(): User
    {
        return User::query()->create([
            'role_id' => Role::query()->where('slug', Role::SLUG_WAREHOUSE)->value('id'),
            'name' => 'Juan Warehouse', 'email' => 'warehouse@example.test',
            'password' => Hash::make('Secret123'), 'is_active' => true,
        ]);
    }

    private function po(string $no, ?string $expected = null): void
    {
        PurchaseOrder::query()->create([
            'po_number' => $no, 'supplier_id' => Supplier::query()->value('id'), 'order_date' => now()->toDateString(),
            'expected_date' => $expected, 'status' => PurchaseOrder::STATUS_OPEN, 'created_by' => $this->admin()->id,
        ]);
    }

    private function delivery(string $no, string $status, ?string $date): void
    {
        Delivery::query()->create([
            'delivery_no' => $no, 'client_id' => Client::query()->firstOrCreate(['name' => 'Marawoy School'])->id,
            'status' => $status, 'batch_key' => 'b-'.$no, 'dispatch_date' => $date, 'created_by' => $this->admin()->id,
        ]);
    }

    private function badges(?User $user = null): array
    {
        return app(NotificationFeed::class)->moduleBadges($user ?? $this->admin());
    }

    public function test_quiet_warehouse_shows_no_badges(): void
    {
        $this->assertSame([], $this->badges());
        $this->actingAs($this->admin())->get(route('portal.index'))->assertOk()->assertDontSee('Needs your attention');
    }

    public function test_each_module_counts_what_needs_attention(): void
    {
        $this->po('PO-1', now()->addDays(3)->toDateString());
        $this->po('PO-2', now()->subDay()->toDateString());          // late
        $this->delivery('D-1', Delivery::STATUS_PENDING, null);       // no date
        $this->delivery('D-2', Delivery::STATUS_SCHEDULED, now()->toDateString());
        $this->delivery('D-3', Delivery::STATUS_SCHEDULED, now()->subDays(2)->toDateString());
        $this->delivery('D-4', Delivery::STATUS_SCHEDULED, now()->addDays(2)->toDateString()); // later: not counted
        $items = Item::query()->where('is_active', true)->orderBy('id')->take(2)->get();
        $items[0]->forceFill(['current_stock' => 2, 'min_stock_level' => 5])->save();
        $items[1]->forceFill(['current_stock' => -3])->save();
        ActivityLog::query()->create(['kind' => 'po_issued', 'happened_at' => now(), 'title' => 'PO issued']);
        SheetSyncRun::query()->create(['trigger' => SheetSyncRun::TRIGGER_MANUAL, 'status' => SheetSyncRun::STATUS_FAILED, 'started_at' => now()]);

        $b = $this->badges();

        $this->assertSame(2, $b['purchase-orders']['count']);
        $this->assertSame('danger', $b['purchase-orders']['tone']);
        $this->assertStringContainsString('1 past the delivery date', $b['purchase-orders']['reason']);
        $this->assertSame(1, $b['deliver']['count']);
        $this->assertSame(2, $b['schedules']['count']);
        $this->assertStringContainsString('1 overdue', $b['schedules']['reason']);
        $this->assertSame(5, $b['warehouse']['count']);
        $this->assertSame(2, $b['item-catalog']['count']);
        $this->assertStringContainsString('negative stock', $b['item-catalog']['reason']);
        $this->assertSame('info', $b['calendar']['tone']);   // information only
        $this->assertSame(ActivityLog::query()->whereDate('happened_at', today())->count(), $b['calendar']['count']);
        $this->assertSame('danger', $b['admin-settings']['tone']);

        // Shown in the sidebar and on Home, with the reason on hover.
        $this->actingAs($this->admin())->get(route('portal.index'))->assertOk()
            ->assertSee('data-module-badge="purchase-orders"', false)
            ->assertSee('Needs your attention')
            ->assertSee('title="2 POs to receive, 1 past the delivery date"', false);
    }

    public function test_open_pos_without_a_late_one_are_grey(): void
    {
        $this->po('PO-1');

        $this->assertSame('info', $this->badges()['purchase-orders']['tone']);
    }

    public function test_warehouse_staff_see_badges_on_their_menu_and_buttons_and_they_refresh(): void
    {
        $staff = $this->warehouseUser();
        $this->delivery('D-1', Delivery::STATUS_PENDING, null);

        $this->actingAs($staff)->get(route('warehouse.dashboard'))->assertOk()
            ->assertSee('data-module-badge="deliver"', false)
            ->assertSee('1 delivery waiting for a dispatch date');

        $this->actingAs($staff)->get(route('notifications.index'))->assertOk()
            ->assertSee('data-module-badges', false)
            ->assertSee('"deliver":{"count":1', false);
    }

    public function test_other_roles_get_no_badges(): void
    {
        $this->po('PO-1');
        $crew = User::query()->create([
            'role_id' => Role::query()->where('slug', Role::SLUG_CREW_LEAD)->value('id'),
            'name' => 'Crew', 'email' => 'crew@example.test', 'password' => Hash::make('Secret123'), 'is_active' => true,
        ]);

        $this->assertSame([], $this->badges($crew));
        $this->actingAs($crew)->get(route('portal.index'))->assertOk()->assertDontSee('asvi-mod-badge--', false);
    }
}
