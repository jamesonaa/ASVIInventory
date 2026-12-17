<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Delivery;
use App\Models\Item;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Ledger\LedgerSource;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class NotificationBellTest extends TestCase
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
        // Start from a quiet warehouse: no low stock, no POs, no deliveries.
        Item::query()->update(['current_stock' => 100, 'reserved_stock' => 0, 'min_stock_level' => 0]);
    }

    private function admin(): User
    {
        return User::query()->where('email', 'admin@apollosolar.local')->firstOrFail();
    }

    private function userWithRole(string $slug, string $email): User
    {
        return User::query()->create([
            'role_id' => Role::query()->where('slug', $slug)->value('id'),
            'name' => 'Test '.$slug,
            'email' => $email,
            'password' => Hash::make('Secret123'),
            'is_active' => true,
        ]);
    }

    private function po(string $number, string $status): PurchaseOrder
    {
        return PurchaseOrder::query()->create([
            'po_number' => $number,
            'supplier_id' => Supplier::query()->value('id'),
            'order_date' => now()->toDateString(),
            'status' => $status,
            'created_by' => $this->admin()->id,
        ]);
    }

    private function delivery(string $no, string $status, ?string $date): Delivery
    {
        $client = Client::query()->firstOrCreate(['name' => 'Marawoy School']);

        return Delivery::query()->create([
            'delivery_no' => $no, 'client_id' => $client->id, 'status' => $status, 'batch_key' => 'test-'.$no,
            'dispatch_date' => $date, 'created_by' => $this->admin()->id,
        ]);
    }

    public function test_bell_lists_what_needs_attention_and_links_to_it(): void
    {
        $open = $this->po('PO-9001', PurchaseOrder::STATUS_OPEN);
        $this->po('PO-9002', PurchaseOrder::STATUS_PARTIAL);
        $this->po('PO-9003', PurchaseOrder::STATUS_RECEIVED);       // done: not listed
        $this->delivery('DLV-T-1', Delivery::STATUS_PENDING, null);
        $this->delivery('DLV-T-2', Delivery::STATUS_SCHEDULED, now()->toDateString());
        $this->delivery('DLV-T-3', Delivery::STATUS_SCHEDULED, now()->subDays(2)->toDateString());
        $this->delivery('DLV-T-4', Delivery::STATUS_SCHEDULED, now()->addDays(3)->toDateString()); // later: not listed
        $this->delivery('DLV-T-5', Delivery::STATUS_DISPATCHED, now()->toDateString());             // gone: not listed
        $low = Item::query()->where('is_active', true)->orderBy('id')->firstOrFail();
        $low->forceFill(['current_stock' => 5, 'reserved_stock' => 2, 'min_stock_level' => 3])->save(); // available 3 <= 3

        $page = $this->actingAs($this->admin())->get(route('dashboard'))->assertOk()
            ->assertSee('data-asvi-bell', false)
            ->assertSee('<span class="asvi-bell-badge" data-bell-badge >6</span>', false);

        $this->actingAs($this->admin())->get(route('notifications.index'))->assertOk()
            ->assertSee('data-bell-total="6"', false)
            ->assertSee('DLV-T-1')->assertSee('Needs a dispatch date')
            ->assertSee('DLV-T-2')->assertSee('Goes out today')
            ->assertSee('DLV-T-3')->assertSee('Overdue since')
            ->assertDontSee('DLV-T-4')->assertDontSee('DLV-T-5')
            ->assertSee('PO PO-9001')->assertSee('PO PO-9002')->assertSee('Partly received')->assertDontSee('PO-9003')
            ->assertSee($low->sku)
            ->assertSee('href="'.route('purchase-orders.show', $open).'"', false)
            ->assertSee('href="'.route('warehouse.schedules.index').'"', false);
    }

    public function test_warehouse_staff_get_the_bell_with_receive_links(): void
    {
        $open = $this->po('PO-9101', PurchaseOrder::STATUS_OPEN);
        $staff = $this->userWithRole(Role::SLUG_WAREHOUSE, 'warehouse@example.test');

        $this->actingAs($staff)->get(route('warehouse.dashboard'))->assertOk()->assertSee('data-asvi-bell', false);
        $this->actingAs($staff)->get(route('notifications.index'))->assertOk()
            ->assertSee('data-bell-total="1"', false)
            ->assertSee('href="'.route('warehouse.receive.show', $open).'"', false);
    }

    public function test_all_clear_and_other_roles_have_no_bell(): void
    {
        $this->actingAs($this->admin())->get(route('notifications.index'))->assertOk()
            ->assertSee('data-bell-total="0"', false)->assertSee('All clear');

        $crew = $this->userWithRole(Role::SLUG_CREW_LEAD, 'crew@example.test');
        $this->actingAs($crew)->get(route('notifications.index'))->assertForbidden();
        $this->actingAs($crew)->get(route('items.index'))->assertOk()->assertDontSee('data-asvi-bell', false);
    }
}
