<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Delivery;
use App\Models\Item;
use App\Models\Role;
use App\Models\User;
use App\Services\Ledger\LedgerSource;
use App\Services\Sheets\GoogleSheetsIssueWriter;
use App\Services\Sheets\IssueWriter;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class DeliverFlowTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<array<string, mixed>> */
    public array $written = [];

    public bool $sheetFails = false;

    private User $staff;

    private Item $panel;

    private Item $wire;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoDataSeeder::class);

        $test = $this;
        $this->app->instance(IssueWriter::class, new class($test) implements IssueWriter
        {
            public function __construct(private DeliverFlowTest $test) {}

            public function append(array $rows): string
            {
                if ($this->test->sheetFails) {
                    throw new RuntimeException('Google Sheets API error 403: no permission.');
                }
                array_push($this->test->written, ...$rows);

                return 'Issued!A2:I'.(count($this->test->written) + 1);
            }
        });
        $this->app->instance(LedgerSource::class, new class implements LedgerSource
        {
            public function fetch(): array
            {
                throw new RuntimeException('offline');
            }
        });

        $this->staff = User::query()->create([
            'role_id' => Role::query()->where('slug', Role::SLUG_WAREHOUSE)->value('id'),
            'name' => 'Juan Warehouse',
            'email' => 'warehouse@example.test',
            'password' => Hash::make('Secret123'),
            'is_active' => true,
        ]);

        Item::query()->update(['current_stock' => 0, 'reserved_stock' => 0]);
        $pcItems = Item::query()->where('is_active', true)->where('unit', 'pc')->orderBy('id')->take(1)->get();
        $this->panel = $pcItems->first();
        $this->panel->forceFill(['current_stock' => 10, 'min_stock_level' => 12])->save();
        $this->wire = Item::query()->where('is_active', true)->whereKeyNot($this->panel->id)->orderBy('id')->firstOrFail();
        $this->wire->forceFill(['current_stock' => 50, 'min_stock_level' => 0])->save();
    }

    private function clients(): array
    {
        return [
            Client::query()->create(['name' => 'Marawoy School', 'address' => 'Lipa City', 'contact_person' => 'Ana', 'contact_mobile' => '0917']),
            Client::query()->create(['name' => 'Gen. Trias Plant', 'address' => 'Cavite']),
        ];
    }

    public function test_staff_add_a_client_and_it_shows_in_the_client_list(): void
    {
        [$a] = $this->clients();

        $this->actingAs($this->staff)
            ->post(route('warehouse.clients.store'), ['name' => 'Stallion Farm', 'address' => 'Batangas', 'keep' => [$a->id]])
            ->assertRedirect(route('warehouse.deliver.index', ['clients' => [$a->id, Client::query()->where('name', 'Stallion Farm')->value('id')]]));

        $this->actingAs($this->staff)->get(route('warehouse.deliver.index'))
            ->assertOk()->assertSee('Item List for delivery')->assertSee('Client list')
            ->assertSee('Stallion Farm')->assertSee('Marawoy School');

        $this->actingAs($this->staff)->post(route('warehouse.clients.store'), ['name' => 'Stallion Farm'])
            ->assertSessionHasErrors(['name'], null, 'client');
    }

    public function test_client_details_page_lists_only_items_with_stock_and_labels(): void
    {
        [$a, $b] = $this->clients();
        $empty = Item::query()->where('is_active', true)->whereNotIn('id', [$this->panel->id, $this->wire->id])->firstOrFail();

        $this->actingAs($this->staff)->get(route('warehouse.deliver.items', ['clients' => [$a->id, $b->id]]))
            ->assertOk()->assertSee('Client details')->assertSee('Marawoy School')->assertSee('Lipa City')->assertSee('Gen. Trias Plant')
            ->assertSee($this->panel->name)->assertSee('10 '.$this->panel->unit.' available')
            ->assertSee('Reminder: low stock')
            ->assertSee('name="qty['.$a->id.']['.$this->panel->id.']"', false)
            ->assertSee('name="qty['.$b->id.']['.$this->panel->id.']"', false)
            ->assertDontSee('qty['.$a->id.']['.$empty->id.']', false);

        $this->actingAs($this->staff)->get(route('warehouse.deliver.items'))->assertRedirect(route('warehouse.deliver.index'));
    }

    public function test_ok_makes_one_delivery_per_client_and_sets_the_items_aside(): void
    {
        [$a, $b] = $this->clients();

        $this->actingAs($this->staff)->post(route('warehouse.deliver.store'), [
            'batch_key' => 'batch-1',
            'clients' => [$a->id, $b->id],
            'qty' => [
                $a->id => [$this->panel->id => 4, $this->wire->id => ''],
                $b->id => [$this->panel->id => 3, $this->wire->id => 20],
            ],
        ])->assertRedirect(route('warehouse.schedules.index', ['batch' => 'batch-1']));

        $this->assertSame(2, Delivery::query()->count());
        $this->assertSame(Delivery::STATUS_PENDING, Delivery::query()->where('client_id', $a->id)->value('status'));
        $this->assertEquals(7, (float) $this->panel->fresh()->reserved_stock);
        $this->assertEquals(10, (float) $this->panel->fresh()->current_stock);
        $this->assertEquals(3, $this->panel->fresh()->available_stock);
        $this->assertSame([], $this->written, 'nothing goes to the sheet before dispatch');

        // Pressing OK twice does not double it.
        $this->actingAs($this->staff)->post(route('warehouse.deliver.store'), [
            'batch_key' => 'batch-1', 'clients' => [$a->id], 'qty' => [$a->id => [$this->panel->id => 4]],
        ]);
        $this->assertSame(2, Delivery::query()->count());

        $this->actingAs($this->staff)->get(route('warehouse.schedules.index', ['batch' => 'batch-1']))
            ->assertOk()->assertSee('Dispatch schedule')->assertSee('Needs a schedule')->assertSee('List of schedule')
            ->assertSee('Marawoy School')->assertSee('DLV-'.now()->format('Y').'-0001');
    }

    public function test_ok_refuses_more_than_is_available(): void
    {
        [$a, $b] = $this->clients();

        $this->actingAs($this->staff)->post(route('warehouse.deliver.store'), [
            'batch_key' => 'b', 'clients' => [$a->id, $b->id],
            'qty' => [$a->id => [$this->panel->id => 6], $b->id => [$this->panel->id => 5]],
        ])->assertSessionHasErrors('qty');

        $this->assertSame(0, Delivery::query()->count());
        $this->assertEquals(0, (float) $this->panel->fresh()->reserved_stock);
    }

    private function planned(int $qty = 4): Delivery
    {
        [$a] = $this->clients();
        $this->actingAs($this->staff)->post(route('warehouse.deliver.store'), [
            'batch_key' => 'b1', 'clients' => [$a->id], 'qty' => [$a->id => [$this->panel->id => $qty]],
        ]);

        return Delivery::query()->firstOrFail();
    }

    public function test_schedule_then_dispatch_writes_the_issued_tab_and_takes_stock_out(): void
    {
        $d = $this->planned();

        $this->actingAs($this->staff)->post(route('warehouse.deliveries.dispatch', $d))->assertSessionHasErrors('delivery');

        $this->actingAs($this->staff)->put(route('warehouse.deliveries.schedule', $d), ['dispatch_date' => now()->subDay()->toDateString()])
            ->assertSessionHasErrors(['dispatch_date'], null, 'schedule'.$d->id);

        $this->actingAs($this->staff)->put(route('warehouse.deliveries.schedule', $d), [
            'dispatch_date' => now()->addDay()->toDateString(), 'dispatch_time' => '08:30', 'vehicle' => 'ABC 1234', 'driver' => 'Pedro',
        ])->assertRedirect();
        $this->assertSame(Delivery::STATUS_SCHEDULED, $d->fresh()->status);

        $this->actingAs($this->staff)->get(route('warehouse.schedules.index'))
            ->assertSee('Tomorrow')->assertSee('8:30 AM')->assertSee('ABC 1234')->assertSee('Pedro');

        $this->actingAs($this->staff)->post(route('warehouse.deliveries.dispatch', $d))->assertRedirect(route('warehouse.schedules.index'));

        $d->refresh();
        $this->assertSame(Delivery::STATUS_DISPATCHED, $d->status);
        $this->assertSame('Issued!A2:I2', $d->sheet_range);
        $this->assertCount(1, $this->written);
        $this->assertSame($this->panel->sku.' | '.$this->panel->name, $this->written[0]['item_label']);
        $this->assertSame('Marawoy School', $this->written[0]['project']);
        $this->assertSame($d->delivery_no, $this->written[0]['reference']);
        $this->assertSame('Pedro', $this->written[0]['issued_to']);
        $this->assertEquals(4.0, $this->written[0]['quantity']);
        $this->assertEquals(6, (float) $this->panel->fresh()->current_stock);
        $this->assertEquals(0, (float) $this->panel->fresh()->reserved_stock);

        // Pressing Dispatched twice writes nothing more.
        $this->actingAs($this->staff)->post(route('warehouse.deliveries.dispatch', $d));
        $this->assertCount(1, $this->written);
    }

    public function test_when_the_sheet_fails_nothing_is_dispatched(): void
    {
        $d = $this->planned();
        $this->actingAs($this->staff)->put(route('warehouse.deliveries.schedule', $d), ['dispatch_date' => now()->toDateString()]);
        $this->sheetFails = true;

        $this->actingAs($this->staff)->post(route('warehouse.deliveries.dispatch', $d))->assertSessionHas('error');

        $this->assertSame(Delivery::STATUS_SCHEDULED, $d->fresh()->status);
        $this->assertEquals(10, (float) $this->panel->fresh()->current_stock);
        $this->assertEquals(4, (float) $this->panel->fresh()->reserved_stock);
    }

    public function test_cancel_makes_the_items_available_again(): void
    {
        $d = $this->planned();

        $this->actingAs($this->staff)->post(route('warehouse.deliveries.cancel', $d))->assertRedirect(route('warehouse.schedules.index'));

        $this->assertSame(Delivery::STATUS_CANCELLED, $d->fresh()->status);
        $this->assertEquals(0, (float) $this->panel->fresh()->reserved_stock);
        $this->assertSame([], $this->written);
    }

    public function test_dashboard_outgoing_tile_counts_deliveries_to_go_out(): void
    {
        $this->planned(3);

        $this->actingAs($this->staff)->get(route('warehouse.dashboard'))
            ->assertOk()->assertSeeInOrder(['Outgoing', '1', 'delivery to go out', '3 units set aside'])
            ->assertSee(route('warehouse.deliver.index'))->assertSee('1 waiting for a dispatch date');
    }

    public function test_issue_writer_appends_to_the_issued_tab(): void
    {
        Http::fake([
            'sheets.googleapis.com/v4/spreadsheets/SHEET/values/*' => Http::response(['values' => [['12/01/2026', 'ASVI-001 | A']]]),
            'sheets.googleapis.com/v4/spreadsheets/SHEET/values:batchUpdate' => Http::response(['totalUpdatedRows' => 1]),
        ]);

        $range = (new GoogleSheetsIssueWriter('SHEET', '/nope.json', 5, fn () => 'token'))->append([
            ['date' => '2026-12-10', 'item_label' => 'ASVI-001 | A', 'quantity' => 2.0, 'project' => 'Marawoy School', 'reference' => 'DLV-2026-0001', 'issued_to' => 'Pedro', 'remarks' => 'Delivery DLV-2026-0001'],
        ]);

        $this->assertSame('Issued!A3:I3', $range);
        Http::assertSent(function (HttpRequest $request): bool {
            if (! str_ends_with($request->url(), 'values:batchUpdate')) {
                return str_contains(urldecode($request->url()), "'Issued'!A2:B");
            }
            $v = $request->data()['data'][0]['values'][0];

            return $request->data()['data'][0]['range'] === "'Issued'!A3:I3"
                && $v[1] === 'ASVI-001 | A' && $v[2] === null && $v[4] === 2.0
                && $v[5] === 'Marawoy School' && $v[6] === 'DLV-2026-0001' && $v[7] === 'Pedro';
        });
    }
}
