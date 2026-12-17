<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Item;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Ledger\LedgerSource;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

/**
 * After a QR scan the row stays editable (quantity, swap item, remove) and the last scan can be undone,
 * on Receive, New PO (Items step) and Deliver. The behaviour itself runs in the browser; these tests
 * check that every page ships the controls and the data the script needs.
 */
class ScanEditTest extends TestCase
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

    public function test_deliver_has_a_scanner_with_undo_and_a_picker_to_swap_items(): void
    {
        $item = Item::query()->where('is_active', true)->orderBy('id')->firstOrFail();
        $item->forceFill(['current_stock' => 8, 'reserved_stock' => 0])->save();
        $client = Client::query()->create(['name' => 'Marawoy School']);

        $this->actingAs($this->admin())->get(route('warehouse.deliver.items', ['clients' => [$client->id]]))->assertOk()
            ->assertSee('data-bs-target="#dlQrModal"', false)
            ->assertSee('id="dlUndoScan"', false)
            ->assertSee('Undo last scan')
            ->assertSee('Scanning for: <b data-scan-target>Marawoy School</b>', false)
            ->assertSee('data-sku="'.strtoupper($item->sku).'"', false)
            ->assertSee('<option value="'.e($item->sku.' | '.$item->name).'"', false)
            ->assertSee('data-scanned-list', false)
            ->assertSee('qr\\/lookup', false)
            ->assertSee('vendor/jsqr/jsQR.js', false);
    }

    public function test_receive_and_new_po_can_undo_the_last_scan(): void
    {
        $po = PurchaseOrder::query()->create([
            'po_number' => 'PO-8001',
            'supplier_id' => Supplier::query()->value('id'),
            'order_date' => now()->toDateString(),
            'status' => PurchaseOrder::STATUS_OPEN,
            'created_by' => $this->admin()->id,
        ]);
        $po->items()->create(['item_id' => Item::query()->where('is_active', true)->value('id'), 'quantity_ordered' => 5]);

        $this->actingAs($this->admin())->get(route('warehouse.receive.show', $po))->assertOk()
            ->assertSee('id="undoScan"', false)
            ->assertSee('id="undoScanModal"', false)
            ->assertSee('data-scanned-tag', false);

        $this->actingAs($this->admin())->get(route('purchase-orders.create'))->assertOk()
            ->assertSee('id="poUndoScan"', false)
            ->assertSee('id="poUndoScanModal"', false)
            ->assertSee('change the item, the quantity, or remove it');
    }
}
