<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderReceipt;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Ledger\LedgerSource;
use App\Services\Sheets\DeliveryWriter;
use App\Services\Sheets\GoogleSheetsDeliveryWriter;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class WarehouseReceiveTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<array<string, mixed>> */
    private array $written = [];

    private bool $sheetFails = false;

    protected function setUp(): void
    {
        parent::setUp();

        // These tests cover the Material Request and Physical Count modules, which are hidden by
        // default (config/inventory.php "modules"); switch them on to keep testing their rules.
        config(['inventory.modules.material_requests' => true, 'inventory.modules.physical_count' => true]);
        $this->seed(DemoDataSeeder::class);

        $test = $this;
        $this->app->instance(DeliveryWriter::class, new class($test) implements DeliveryWriter
        {
            public function __construct(private WarehouseReceiveTest $test) {}

            public function append(array $rows): string
            {
                return $this->test->recordWrite($rows);
            }
        });
        // The follow-up sync can't reach Google in tests: the receipt must still be saved.
        $this->app->instance(LedgerSource::class, new class implements LedgerSource
        {
            public function fetch(): array
            {
                throw new RuntimeException('offline');
            }
        });
    }

    public function recordWrite(array $rows): string
    {
        if ($this->sheetFails) {
            throw new RuntimeException('Google Sheets API error 403: The caller does not have permission.');
        }
        array_push($this->written, ...$rows);

        return 'Deliveries!A2:I'.(count($this->written) + 1);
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

    private function admin(): User
    {
        return User::query()->where('email', 'admin@apollosolar.local')->firstOrFail();
    }

    private function makePo(string $number = 'PO-1001', array $lines = ['ASVI-PNL-0001' => 10, 'ASVI-CBL-0001' => 50]): PurchaseOrder
    {
        $po = PurchaseOrder::query()->create([
            'po_number' => $number,
            'supplier_id' => Supplier::query()->value('id'),
            'order_date' => now()->toDateString(),
            'status' => PurchaseOrder::STATUS_OPEN,
            'created_by' => $this->admin()->id,
        ]);
        foreach ($lines as $sku => $qty) {
            $po->items()->create(['item_id' => Item::query()->where('sku', $sku)->value('id'), 'quantity_ordered' => $qty]);
        }

        return $po->fresh('items.item');
    }

    /** Every detail form ASVI-PO-01 requires. */
    private function poDetails(array $overrides = []): array
    {
        return array_merge([
            'job_order_no' => 'JO-2026-015',
            'supplier_id' => Supplier::query()->value('id'),
            'supplier_contact_person' => 'Ana Reyes',
            'supplier_contact_mobile' => '0917 123 4567',
            'supplier_address' => 'Lipa City, Batangas',
            'order_date' => now()->toDateString(),
            'deliver_to' => 'Marawoy site, Lipa City',
            'expected_date' => now()->addDays(7)->toDateString(),
            'payment_terms' => '30 days',
            'site_contact' => 'Engr. Cruz 0918 000 0000',
            'approved_by_name' => 'Bernard P. Jocson',
        ], $overrides);
    }

    public function test_warehouse_staff_only_see_their_dashboard_and_receiving(): void
    {
        $user = $this->warehouseUser();

        $this->post(route('login.attempt'), ['email' => $user->email, 'password' => 'Secret123'])
            ->assertRedirect(route('portal.index'));
        $this->get(route('portal.index'))->assertRedirect(route('warehouse.dashboard'));
        $this->get(route('dashboard'))->assertRedirect(route('warehouse.dashboard'));

        $this->get(route('warehouse.dashboard'))->assertOk()
            ->assertSee('Incoming')->assertSee('<span class="wh-tile-label">Current</span>', false)->assertDontSee('<span class="wh-tile-label">Count</span>', false)->assertSee('Outgoing')
            ->assertSee('Receive')->assertSee('Deliver')->assertSee('Schedules')
            ->assertDontSee('Material Request')->assertDontSee('Admin Settings');
        $this->get(route('warehouse.receive.index'))->assertOk();
        $this->get(route('items.index'))->assertOk();

        foreach (['material-requests.index', 'physical-count.index',
            'transaction-history.index', 'admin.index'] as $route) {
            $this->get(route($route))->assertForbidden();
        }
    }

    public function test_incoming_tile_counts_po_quantities_not_yet_received_separately_from_stock(): void
    {
        $user = $this->warehouseUser();
        $this->makePo('PO-1001', ['ASVI-PNL-0001' => 10]);
        Item::query()->update(['current_stock' => 0]);

        $this->actingAs($user)->get(route('warehouse.dashboard'))->assertOk()
            ->assertSeeInOrder(['Incoming', '1', 'PO waiting', '10 units not yet received', 'Current', '0', 'items in stock now'], false);
    }

    public function test_receive_writes_ticked_lines_to_sheet_and_updates_po(): void
    {
        $user = $this->warehouseUser();
        $po = $this->makePo();
        [$panel, $cable] = [$po->items[0], $po->items[1]];

        $this->actingAs($user)->get(route('warehouse.receive.index'))->assertOk()->assertSee('PO # PO-1001');
        $this->actingAs($user)->get(route('warehouse.receive.show', $po))->assertOk()
            ->assertSee('PO # PO-1001')->assertSee('List of items')->assertSee('Comment')->assertSee('Save')
            ->assertSee('ASVI-PNL-0001')->assertSee('Scan QR code');

        // Cable typed but not ticked: ignored.
        $this->actingAs($user)->post(route('warehouse.receive.store', $po), [
            'form_key' => 'key-1', 'supplier_dr_no' => 'DR-key-1',
            'received' => [$panel->id],
            'qty' => [$panel->id => 4, $cable->id => 50],
            'comment' => '=2 boxes dented',
            'scan_confirmed' => 1,
        ])->assertRedirect(route('warehouse.dashboard'))->assertSessionHas('success');

        $this->assertCount(1, $this->written);
        $row = $this->written[0];
        $this->assertSame('ASVI-PNL-0001 | '.$panel->item->name, $row['item_label']);
        $this->assertSame(4.0, $row['quantity']);
        $this->assertSame('DR DR-KEY-1 / PO PO-1001', $row['reference']);
        $this->assertSame('DR-KEY-1', PurchaseOrderReceipt::query()->value('supplier_dr_no'));
        $this->assertSame('Juan Warehouse', $row['received_by']);
        $this->assertSame(Supplier::query()->value('name'), $row['supplier']);
        $this->assertSame(now()->toDateString(), $row['date']);
        $this->assertStringContainsString('2 boxes dented', $row['remarks']);

        $this->assertSame('4.00', $panel->fresh()->quantity_received);
        $this->assertSame(PurchaseOrder::STATUS_PARTIAL, $po->fresh()->status);
        $receipt = PurchaseOrderReceipt::query()->firstOrFail();
        $this->assertTrue($receipt->scan_confirmed);
        $this->assertSame('=2 boxes dented', $receipt->comment);

        // Same form sent twice: nothing new.
        $this->actingAs($user)->post(route('warehouse.receive.store', $po), [
            'form_key' => 'key-1', 'supplier_dr_no' => 'DR-key-1', 'received' => [$panel->id], 'qty' => [$panel->id => 4],
        ])->assertRedirect(route('warehouse.dashboard'));
        $this->assertCount(1, $this->written);
        $this->assertSame(1, PurchaseOrderReceipt::query()->count());

        // Receive the rest: PO becomes Received and leaves the list.
        $this->actingAs($user)->post(route('warehouse.receive.store', $po), [
            'form_key' => 'key-2', 'supplier_dr_no' => 'DR-key-2', 'received' => [$panel->id, $cable->id], 'qty' => [$panel->id => 6, $cable->id => 50],
        ])->assertSessionHas('success');
        $this->assertSame(PurchaseOrder::STATUS_RECEIVED, $po->fresh()->status);
        $this->actingAs($user)->get(route('warehouse.receive.index'))->assertDontSee('PO # PO-1001');
        $this->actingAs($user)->get(route('warehouse.receive.show', $po))->assertRedirect(route('warehouse.receive.index'));
    }

    public function test_receive_blocks_over_receipt_nothing_ticked_decimals_and_cancelled_po(): void
    {
        $user = $this->warehouseUser();
        $po = $this->makePo();
        $panel = $po->items[0];

        $this->actingAs($user)->post(route('warehouse.receive.store', $po), [
            'form_key' => 'k1', 'supplier_dr_no' => 'DR-k1', 'received' => [$panel->id], 'qty' => [$panel->id => 11],
        ])->assertSessionHasErrors('lines');
        $this->actingAs($user)->post(route('warehouse.receive.store', $po), [
            'form_key' => 'k2', 'supplier_dr_no' => 'DR-k2', 'received' => [], 'qty' => [$panel->id => 3],
        ])->assertSessionHasErrors('lines');
        $this->actingAs($user)->post(route('warehouse.receive.store', $po), [
            'form_key' => 'k3', 'supplier_dr_no' => 'DR-k3', 'received' => [$panel->id], 'qty' => [$panel->id => 1.5],
        ])->assertSessionHasErrors('lines');
        $this->assertSame([], $this->written);

        $po->update(['status' => PurchaseOrder::STATUS_CANCELLED]);
        $this->actingAs($user)->post(route('warehouse.receive.store', $po), [
            'form_key' => 'k4', 'supplier_dr_no' => 'DR-k4', 'received' => [$panel->id], 'qty' => [$panel->id => 1],
        ])->assertSessionHasErrors('lines');
        $this->assertSame([], $this->written);
        $this->assertSame(0, PurchaseOrderReceipt::query()->count());
    }

    public function test_nothing_is_saved_when_the_sheet_cannot_be_written(): void
    {
        $user = $this->warehouseUser();
        $po = $this->makePo();
        $panel = $po->items[0];
        $this->sheetFails = true;

        $this->actingAs($user)->post(route('warehouse.receive.store', $po), [
            'form_key' => 'k1', 'supplier_dr_no' => 'DR-k1', 'received' => [$panel->id], 'qty' => [$panel->id => 2],
        ])->assertSessionHas('error');

        $this->assertSame(0, PurchaseOrderReceipt::query()->count());
        $this->assertSame('0.00', $panel->fresh()->quantity_received);
        $this->assertSame(PurchaseOrder::STATUS_OPEN, $po->fresh()->status);
    }

    public function test_warehouse_staff_can_add_a_purchase_order_but_not_cancel_it(): void
    {
        $user = $this->warehouseUser();
        $supplier = Supplier::query()->firstOrFail();

        $this->actingAs($user)->get(route('warehouse.receive.index'))->assertOk()->assertSee('New PO');
        $this->actingAs($user)->get(route('purchase-orders.create'))->assertOk();
        $this->actingAs($user)->post(route('purchase-orders.store'), $this->poDetails([
            'po_number' => 'PO-STAFF-1', 'supplier_id' => $supplier->id,
            'lines' => [['item' => 'ASVI-PNL-0001', 'qty' => 5, 'price' => 6500]],
        ]))->assertRedirect();

        $po = PurchaseOrder::query()->where('po_number', 'PO-STAFF-1')->firstOrFail();
        $this->assertSame($user->id, $po->created_by);
        $this->actingAs($user)->get(route('purchase-orders.index'))->assertOk()->assertSee('PO-STAFF-1');
        $this->actingAs($user)->get(route('purchase-orders.show', $po))->assertOk()->assertDontSee('Cancel PO');
        $this->actingAs($user)->post(route('purchase-orders.cancel', $po))->assertForbidden();
        $this->actingAs($user)->get(route('warehouse.receive.index'))->assertSee('PO # PO-STAFF-1');
    }

    public function test_new_po_form_has_a_details_step_and_an_items_step_with_qr_scan(): void
    {
        $this->actingAs($this->warehouseUser())->get(route('purchase-orders.create'))->assertOk()
            ->assertSeeInOrder(['PO details', 'Items', 'Tracking details', 'Approved by', 'Next: Add items', 'Scan QR', 'Save PO'])
            ->assertSee('js/asvi-qr-scanner.js', false)
            ->assertSee('vendor/jsqr/jsQR.js', false)
            ->assertSee('AsviQrLookupUrl', false)
            ->assertSee('Take a photo of the label')->assertSee('data-asvi-sound-toggle', false);
    }

    public function test_scanning_an_item_qr_on_the_po_form_finds_the_item_and_the_po_saves_with_it(): void
    {
        $user = $this->warehouseUser();
        $panel = Item::query()->where('sku', 'ASVI-PNL-0001')->firstOrFail();
        $this->assertNotEmpty($panel->qr_code);

        // The Items step asks the lookup which item the label belongs to...
        $found = $this->actingAs($user)->getJson(route('qr.lookup', ['code' => strtolower($panel->qr_code)]))
            ->assertOk()
            ->assertJsonPath('item.sku', 'ASVI-PNL-0001')
            ->assertJsonPath('item.unit', $panel->unit)
            ->json('item');
        $this->actingAs($user)->getJson(route('qr.lookup', ['code' => 'NOT-A-CODE']))->assertStatus(422);

        // ...and fills the line as "code | name", which saving accepts as before.
        $this->actingAs($user)->post(route('purchase-orders.store'), $this->poDetails([
            'po_number' => 'PO-QR-1',
            'lines' => [['item' => $found['sku'].' | '.$found['name'], 'qty' => 3, 'price' => 6500]],
        ]))->assertRedirect()->assertSessionHasNoErrors();

        $po = PurchaseOrder::query()->where('po_number', 'PO-QR-1')->firstOrFail();
        $this->assertSame(1, $po->items()->count());
        $this->assertSame($panel->id, $po->items()->first()->item_id);
    }

    public function test_a_failed_po_save_keeps_every_detail_and_line(): void
    {
        $this->actingAs($this->warehouseUser())
            ->from(route('purchase-orders.create'))
            ->post(route('purchase-orders.store'), $this->poDetails([
                'po_number' => 'PO-KEEP-1',
                'lines' => [['item' => 'NOPE | x', 'qty' => 2, 'price' => 100]],
            ]))
            ->assertRedirect(route('purchase-orders.create'))
            ->assertSessionHasErrors();

        $this->get(route('purchase-orders.create'))->assertOk()
            ->assertSee('value="PO-KEEP-1"', false)
            ->assertSee('value="NOPE | x"', false)
            ->assertSee('let step = 2;', false);
    }

    public function test_dashboard_tiles_open_the_lists_they_count(): void
    {
        Item::query()->update(['current_stock' => 0]);
        $inStock = Item::query()->where('is_active', true)->orderBy('id')->take(3)->get();
        $inStock->each(fn (Item $i) => $i->forceFill(['current_stock' => 5])->save());

        foreach ([$this->warehouseUser(), $this->admin()] as $user) {
            $page = $this->actingAs($user)->get(route('warehouse.dashboard'))->assertOk()
                ->assertSee('href="'.route('warehouse.receive.index').'"', false)
                ->assertSee('href="'.e(route('items.index', ['status' => 'in_stock'])).'"', false)
                ->assertSee('href="'.route('warehouse.schedules.index').'"', false)
                ->assertSee('wh-tile-link', false);

            // Current tile = the Inventory List "In stock" filter.
            $this->actingAs($user)->get(route('items.index', ['status' => 'in_stock']))->assertOk()
                ->assertSee($inStock[0]->sku)->assertSee($inStock[2]->sku)
                ->assertViewHas('items', fn ($items) => $items->total() === 3);
            $this->actingAs($user)->get(route('warehouse.receive.index'))->assertOk();
            $this->actingAs($user)->get(route('warehouse.schedules.index'))->assertOk();
        }
    }

    public function test_admin_enters_a_purchase_order_with_checks(): void
    {
        $admin = $this->admin();
        $supplier = Supplier::query()->firstOrFail();
        $panel = Item::query()->where('sku', 'ASVI-PNL-0001')->firstOrFail();

        $this->actingAs($admin)->get(route('purchase-orders.create'))->assertOk()->assertSee('ASVI-PNL-0001 | ', false);

        $base = $this->poDetails(['po_number' => 'po-2026-001', 'supplier_id' => $supplier->id]);

        $this->actingAs($admin)->post(route('purchase-orders.store'), $base + ['lines' => [['item' => 'NOPE | x', 'qty' => 2, 'price' => 100]]])
            ->assertSessionHasErrors('lines.0.item');
        $this->actingAs($admin)->post(route('purchase-orders.store'), array_merge($base, ['order_date' => now()->addDay()->toDateString()]) + ['lines' => [['item' => 'ASVI-PNL-0001 | x', 'qty' => 2, 'price' => 100]]])
            ->assertSessionHasErrors('order_date');
        $this->actingAs($admin)->post(route('purchase-orders.store'), $base + ['lines' => [['item' => 'ASVI-PNL-0001 | x', 'qty' => 1.5, 'price' => 100]]])
            ->assertSessionHasErrors('lines.0.qty');

        $this->actingAs($admin)->post(route('purchase-orders.store'), $base + ['lines' => [
            ['item' => 'ASVI-PNL-0001 | '.$panel->name, 'qty' => 20, 'price' => 100],
            ['item' => '', 'qty' => ''],
        ]])->assertRedirect();

        $po = PurchaseOrder::query()->where('po_number', 'PO-2026-001')->firstOrFail();
        $this->assertSame(PurchaseOrder::STATUS_OPEN, $po->status);
        $this->assertSame(1, $po->items()->count());

        $this->actingAs($admin)->post(route('purchase-orders.store'), $base + ['lines' => [['item' => 'ASVI-PNL-0001', 'qty' => 1, 'price' => 100]]])
            ->assertSessionHasErrors('po_number');

        $this->actingAs($admin)->get(route('purchase-orders.index'))->assertOk()->assertSee('PO-2026-001');
        $this->actingAs($admin)->get(route('purchase-orders.show', $po))->assertOk()->assertSee('Still incoming');
        $this->actingAs($admin)->post(route('purchase-orders.cancel', $po))->assertSessionHas('success');
        $this->assertSame(PurchaseOrder::STATUS_CANCELLED, $po->fresh()->status);
    }

    public function test_po_form_requires_the_asvi_po_01_details_and_prints_them(): void
    {
        $admin = $this->admin();
        $line = ['item' => 'ASVI-PNL-0001', 'qty' => 4, 'price' => 6500.5];

        // Nothing but a PO number: every required box is flagged.
        $this->actingAs($admin)->post(route('purchase-orders.store'), ['po_number' => 'PO-X', 'lines' => [$line]])
            ->assertSessionHasErrors(['job_order_no', 'supplier_id', 'supplier_contact_person', 'supplier_contact_mobile', 'supplier_address',
                'order_date', 'deliver_to', 'expected_date', 'payment_terms', 'site_contact', 'approved_by_name']);
        // Unit price, delivery date order, cheque date and mobile format.
        $this->actingAs($admin)->post(route('purchase-orders.store'), $this->poDetails(['po_number' => 'PO-X', 'lines' => [['item' => 'ASVI-PNL-0001', 'qty' => 4]]]))
            ->assertSessionHasErrors('lines.0.price');
        $this->actingAs($admin)->post(route('purchase-orders.store'), $this->poDetails(['po_number' => 'PO-X', 'expected_date' => now()->subDay()->toDateString(), 'lines' => [$line]]))
            ->assertSessionHasErrors('expected_date');
        $this->actingAs($admin)->post(route('purchase-orders.store'), $this->poDetails(['po_number' => 'PO-X', 'cheque_no' => '000123', 'lines' => [$line]]))
            ->assertSessionHasErrors('cheque_date');
        $this->actingAs($admin)->post(route('purchase-orders.store'), $this->poDetails(['po_number' => 'PO-X', 'supplier_contact_mobile' => 'call me', 'lines' => [$line]]))
            ->assertSessionHasErrors('supplier_contact_mobile');
        $this->assertSame(0, PurchaseOrder::query()->count());

        $this->actingAs($admin)->post(route('purchase-orders.store'), $this->poDetails([
            'po_number' => 'PO-X', 'pr_no' => 'PR-88', 'quotation_no' => 'Q-55', 'cheque_no' => '000123', 'cheque_date' => now()->toDateString(),
            'lines' => [$line, ['item' => 'ASVI-CBL-0001', 'qty' => 100, 'price' => 45]],
        ]))->assertRedirect();
        $po = PurchaseOrder::query()->where('po_number', 'PO-X')->firstOrFail();
        $this->assertSame('JO-2026-015', $po->job_order_no);
        $this->assertSame('Marawoy site, Lipa City', $po->deliver_to);
        $this->assertSame(26002.0 + 4500.0, $po->totalAmount());

        $this->actingAs($admin)->get(route('purchase-orders.show', $po))->assertOk()
            ->assertSee('Tracking details')->assertSee('JO-2026-015')->assertSee('30 days')->assertSee('30,502.00');

        // Receive with a DR No.; the same DR can't be used twice on this PO.
        $panel = $po->items()->whereHas('item', fn ($q) => $q->where('sku', 'ASVI-PNL-0001'))->firstOrFail();
        $user = $this->warehouseUser();
        $this->actingAs($user)->post(route('warehouse.receive.store', $po), ['form_key' => 'r0', 'received' => [$panel->id], 'qty' => [$panel->id => 1]])
            ->assertSessionHasErrors('supplier_dr_no');
        $this->actingAs($user)->post(route('warehouse.receive.store', $po), ['form_key' => 'r1', 'supplier_dr_no' => 'dr-501', 'received' => [$panel->id], 'qty' => [$panel->id => 3], 'comment' => 'Good condition'])
            ->assertSessionHas('success');
        $this->actingAs($user)->post(route('warehouse.receive.store', $po), ['form_key' => 'r2', 'supplier_dr_no' => 'DR-501', 'received' => [$panel->id], 'qty' => [$panel->id => 1]])
            ->assertSessionHasErrors('supplier_dr_no');

        $this->actingAs($admin)->get(route('purchase-orders.print', $po))->assertOk()
            ->assertSee('PURCHASE ORDER')->assertSee('ASVI-PO-01')->assertSee('JO-2026-015')->assertSee('PR-88')
            ->assertSee('Marawoy site, Lipa City')->assertSee('6,500.50')->assertSee('30,502.00')
            ->assertSee('DR-501')->assertSee('Good condition')->assertSee('Bernard P. Jocson')->assertSee('Juan Warehouse');
    }

    public function test_google_writer_puts_rows_after_the_last_used_row_and_keeps_formula_columns(): void
    {
        Http::fake([
            'sheets.googleapis.com/v4/spreadsheets/SHEET/values/*' => Http::response(['values' => [['12/01/2026', 'ASVI-001 | A'], ['', 'ASVI-002 | B'], ['12/02/2026']]]),
            'sheets.googleapis.com/v4/spreadsheets/SHEET/values:batchUpdate' => Http::response(['totalUpdatedRows' => 2]),
        ]);

        $writer = new GoogleSheetsDeliveryWriter('SHEET', '/nope.json', 5, fn () => 'token');
        $range = $writer->append([
            ['date' => '2026-12-10', 'item_label' => 'ASVI-001 | A', 'quantity' => 4.0, 'supplier' => 'IAN SOLAR', 'reference' => 'PO 1', 'received_by' => 'Juan', 'remarks' => '=HYPERLINK("x")'],
            ['date' => '2026-12-10', 'item_label' => 'ASVI-002 | B', 'quantity' => 1.0, 'supplier' => null, 'reference' => 'PO 1', 'received_by' => 'Juan', 'remarks' => null],
        ]);

        $this->assertSame('Deliveries!A5:I6', $range);
        Http::assertSent(function (HttpRequest $request): bool {
            if (! str_ends_with($request->url(), 'values:batchUpdate')) {
                return false;
            }
            $data = $request->data();
            $values = $data['data'][0]['values'];

            return $data['valueInputOption'] === 'USER_ENTERED'
                && $data['data'][0]['range'] === "'Deliveries'!A5:I6"
                && $values[0][2] === null && $values[0][3] === null
                && $values[0][4] === 4.0
                && $values[0][8] === '\'=HYPERLINK("x")';
        });
    }

    public function test_google_writer_explains_missing_editor_access(): void
    {
        Http::fake(['sheets.googleapis.com/*' => Http::response(['error' => ['message' => 'The caller does not have permission']], 403)]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Share the Google Sheet as Editor');

        (new GoogleSheetsDeliveryWriter('SHEET', '/nope.json', 5, fn () => 'token'))->append([
            ['date' => '2026-12-10', 'item_label' => 'ASVI-001 | A', 'quantity' => 1.0, 'supplier' => null, 'reference' => 'PO 1', 'received_by' => 'J', 'remarks' => null],
        ]);
    }

    public function test_create_user_command_makes_a_warehouse_account(): void
    {
        $this->artisan('asvi:create-user', ['email' => 'Crew.Store@Example.test', '--role' => 'warehouse', '--password' => 'Secret123', '--name' => 'Store Crew'])
            ->assertSuccessful();

        $user = User::query()->where('email', 'crew.store@example.test')->firstOrFail();
        $this->assertTrue($user->hasRole(Role::SLUG_WAREHOUSE));
        $this->assertTrue(Hash::check('Secret123', $user->password));

        $this->artisan('asvi:create-user', ['email' => 'x@example.test', '--role' => 'boss', '--password' => 'Secret123'])->assertFailed();
    }
}
