<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Delivery;
use App\Models\Item;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderReceipt;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Ledger\LedgerSource;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

/**
 * Leaving a form halfway must not leave anything behind: every step lives in the page until the
 * final Save, and the page asks "Leave without saving?" before a link takes the user away.
 */
class UnsavedFormsTest extends TestCase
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
    }

    private function admin(): User
    {
        return User::query()->where('email', 'admin@apollosolar.local')->firstOrFail();
    }

    private function warehouseUser(): User
    {
        return User::query()->create([
            'role_id' => Role::query()->where('slug', Role::SLUG_WAREHOUSE)->value('id'),
            'name' => 'Juan Warehouse',
            'email' => 'warehouse@example.test',
            'password' => Hash::make('Secret123'),
            'is_active' => true,
        ]);
    }

    /** @return array<string, int> */
    private function rowCounts(): array
    {
        return [
            'purchase_orders' => PurchaseOrder::query()->count(),
            'receipts' => PurchaseOrderReceipt::query()->count(),
            'deliveries' => Delivery::query()->count(),
            'clients' => Client::query()->count(),
        ];
    }

    private function openPo(): PurchaseOrder
    {
        $po = PurchaseOrder::query()->create([
            'po_number' => 'PO-7001',
            'supplier_id' => Supplier::query()->value('id'),
            'order_date' => now()->toDateString(),
            'status' => PurchaseOrder::STATUS_OPEN,
            'created_by' => $this->admin()->id,
        ]);
        $po->items()->create(['item_id' => Item::query()->where('is_active', true)->value('id'), 'quantity_ordered' => 5]);

        return $po;
    }

    public function test_opening_every_step_of_the_forms_saves_nothing(): void
    {
        $po = $this->openPo();
        Item::query()->update(['current_stock' => 5]);
        $client = Client::query()->create(['name' => 'Marawoy School']);
        $before = $this->rowCounts();

        $this->actingAs($this->admin())->get(route('purchase-orders.create'))->assertOk();
        $staff = $this->warehouseUser();
        $this->actingAs($staff)->get(route('warehouse.receive.show', $po))->assertOk();
        $this->actingAs($staff)->get(route('warehouse.deliver.index', ['clients' => [$client->id]]))->assertOk();
        $this->actingAs($staff)->get(route('warehouse.deliver.items', ['clients' => [$client->id]]))->assertOk();

        $this->assertSame($before, $this->rowCounts());
    }

    public function test_forms_are_guarded_and_the_leave_prompt_is_an_in_page_box(): void
    {
        $po = $this->openPo();
        Item::query()->update(['current_stock' => 5]);
        $client = Client::query()->create(['name' => 'Marawoy School']);
        $staff = $this->warehouseUser();

        $this->actingAs($this->admin())->get(route('purchase-orders.create'))->assertOk()
            ->assertSee('id="poForm" data-unsaved-guard', false)
            ->assertSee('id="asviUnsavedModal"', false)
            ->assertSee('Leave without saving?')
            ->assertSee('js/asvi-unsaved-guard.js', false);
        $this->actingAs($staff)->get(route('warehouse.receive.show', $po))->assertOk()
            ->assertSee('id="receiveForm" data-unsaved-guard', false);
        $this->actingAs($staff)->get(route('warehouse.deliver.items', ['clients' => [$client->id]]))->assertOk()
            ->assertSee('id="deliverForm" data-unsaved-guard', false);
        $this->actingAs($staff)->get(route('warehouse.deliver.index'))->assertOk()
            ->assertSee('id="clientForm" data-unsaved-guard', false);
        $this->actingAs($this->admin())->get(route('bom.index'))->assertOk()
            ->assertSee('data-unsaved-guard', false);
    }

    public function test_a_failed_save_comes_back_already_marked_unsaved(): void
    {
        // Missing details: the PO is not created, and the page shown again still counts as unsaved.
        $this->actingAs($this->admin())->from(route('purchase-orders.create'))
            ->post(route('purchase-orders.store'), ['po_number' => 'PO-7002'])
            ->assertRedirect(route('purchase-orders.create'));
        $this->assertSame(0, PurchaseOrder::query()->where('po_number', 'PO-7002')->count());

        $this->actingAs($this->admin())->get(route('purchase-orders.create'))
            ->assertSee('data-unsaved-start-dirty', false);
    }

    public function test_the_guard_script_uses_no_browser_alert(): void
    {
        $js = file_get_contents(public_path('js/asvi-unsaved-guard.js'));

        $this->assertStringNotContainsString('alert(', $js);
        $this->assertStringNotContainsString('confirm(', $js);
        $this->assertStringContainsString('beforeunload', $js);
    }
}
