<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\JobOrder;
use App\Models\Rfq;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Bom\BomComparison;
use App\Services\Bom\BomMatcher;
use App\Services\Ledger\LedgerSource;
use App\Services\Pricelist\Pricelist;
use App\Services\Rfq\RfqDrafter;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class PricelistRfqTest extends TestCase
{
    use RefreshDatabase;

    private const HEAD = ['Category', 'Brand', 'Model', 'Description', 'Specification', 'Price', 'Supplier', 'Other Branches Price', 'Wattage / Rated Power', 'Availability', 'Source File', 'File Date', 'Last Updated', 'Notes'];

    /** @var list<list<string>>|null null = no connection */
    public ?array $sheet = [];

    private User $admin;

    private User $secretary;

    private Supplier $alpha;

    private Supplier $beta;

    private Item $inverter;

    private JobOrder $jo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoDataSeeder::class);

        $test = $this;
        $source = new class($test) implements LedgerSource
        {
            public function __construct(private PricelistRfqTest $test) {}

            public function fetch(): array
            {
                return ['General Pricelist' => $this->test->sheet ?? throw new RuntimeException('offline')];
            }
        };
        // A new one per request, as in the live app.
        $this->app->bind(Pricelist::class, fn () => new Pricelist($source, 'General Pricelist', app(BomMatcher::class), app(BomComparison::class)));

        $this->alpha = Supplier::query()->create(['name' => 'ALPHA SOLAR', 'is_active' => true]);
        $this->beta = Supplier::query()->create(['name' => 'BETA SUPPLY', 'is_active' => true]);
        $this->admin = $this->user(Role::SLUG_ADMIN);
        $this->secretary = $this->user(Role::SLUG_SECRETARY);
        $this->inverter = Item::query()->where('is_active', true)->firstOrFail();
        $this->inverter->forceFill([
            'name' => 'SOLIS S6-EH1P6K-L-PLUS - Hybrid Inverter', 'brand' => 'SOLIS', 'model' => 'S6-EH1P6K-L-PLUS', 'unit' => 'pc',
            'current_stock' => 0, 'reserved_stock' => 0, 'default_supplier_id' => $this->alpha->id,
        ])->save();
        $this->sheet = [self::HEAD,
            $this->row('SOLIS', 'S6-EH1P6K-L-PLUS', '35,000', 'ALPHA SOLAR', 'SDP (VAT-ex)'),
            $this->row('SOLIS', 'S6-EH1P6K-L-Plus', '31,000', 'BETA SUPPLY', 'Price list (VAT-ex)'),
            $this->row('GROWATT', 'S6-EH1P6K-L-PLUS', '100', 'BETA SUPPLY'),
        ];

        $this->jo = JobOrder::query()->create([
            'job_order_no' => 'JO-T-1', 'project_no' => 'P-T-1', 'owner_id' => $this->user(Role::SLUG_PROJECT_OWNER)->id,
            'status' => JobOrder::STATUS_HANDED_OVER, 'client_name' => 'Santos Residence',
        ]);
        $this->need($this->inverter->name, 2, $this->inverter);
        app(RfqDrafter::class)->refresh($this->jo);
    }

    private function user(string $role): User
    {
        return User::factory()->create(['role_id' => Role::query()->where('slug', $role)->value('id'), 'is_active' => true]);
    }

    private function row(string $brand, string $model, string $price, string $supplier, string $notes = '', string $stock = 'Available', string $description = 'Hybrid Inverter', string $spec = ''): array
    {
        return ['Inverters', $brand, $model, $description, $spec, $price, $supplier, '', '', $stock, 'list.pdf', '2026-09-29', '2026-09-29', $notes];
    }

    private function need(string $description, float $quantity, ?Item $item = null, string $unit = 'pc'): string
    {
        return $this->jo->lines()->create([
            'position' => $this->jo->lines()->count() + 1, 'item_id' => $item?->id, 'description' => $description, 'unit' => $unit,
            'quantity' => $quantity, 'quantity_needed' => $quantity,
        ])->key();
    }

    /** @return array<string, mixed> the page's row for a material key */
    private function onPage(string $key): object
    {
        return $this->actingAs($this->admin)->get(route('rfqs.auto', $this->jo))->assertOk()->viewData('rows')->firstWhere(fn (object $r) => $r->material->key === $key);
    }

    private function make(array $lines, ?User $user = null)
    {
        return $this->actingAs($user ?? $this->admin)->post(route('rfqs.auto.store', $this->jo), ['lines' => array_map(fn (array $l) => $l + ['include' => 1], $lines)]);
    }

    public function test_the_cheapest_supplier_of_the_same_product_gets_the_rfq(): void
    {
        $key = 'item-'.$this->inverter->id;
        $this->assertSame($this->alpha->id, $this->jo->rfqs()->sole()->supplier_id, 'the usual supplier was drafted at handover');

        $row = $this->onPage($key);
        $this->assertSame([31000.0, 35000.0], $row->offers->pluck('price')->all(), 'another brand with the same code is not the same product');

        $this->make([['key' => $key, 'from' => 'list:'.$row->offers[0]['key'], 'price' => '31000']])->assertSessionHasNoErrors()->assertRedirect();
        $rfq = $this->jo->rfqs()->sole();
        $this->assertSame($this->beta->id, $rfq->supplier_id);
        $line = $rfq->lines()->sole();
        $this->assertSame('31000.00', $line->list_price);
        $this->assertStringContainsString('VAT not included', $line->list_price_note);
        $this->assertNull($line->unit_price, 'the pricelist is not a quotation');

        $this->get(route('rfqs.show', $rfq))->assertOk()->assertSee('31000.00');
        $html = view('rfqs.pdf', ['rfq' => $rfq->load(['supplier', 'lines'])])->render();
        $this->assertStringContainsString('BETA SUPPLY', $html);
        foreach (['31,000', '31000', 'Pricelist', 'ALPHA SOLAR'] as $private) {
            $this->assertStringNotContainsString($private, $html, 'suppliers never see the expected price');
        }
    }

    public function test_supplier_and_price_can_be_typed_in(): void
    {
        $key = 'item-'.$this->inverter->id;
        $this->onPage($key);
        $this->make([['key' => $key, 'from' => 'supplier:'.$this->alpha->id, 'price' => '45500.50']])->assertSessionHasNoErrors();
        $rfq = $this->jo->rfqs()->sole();
        $line = $rfq->lines()->sole();
        $this->assertSame([$this->alpha->id, '45500.50', 'Typed in'], [$rfq->supplier_id, $line->list_price, $line->list_price_note]);

        $this->put(route('rfqs.update', $rfq), ['lines' => [$line->id => ['spec' => 'x', 'list_price' => '45000']]])->assertSessionHasNoErrors();
        $this->assertSame('45000.00', $line->fresh()->list_price);

        $this->make([['key' => $key, 'from' => '']])->assertSessionHasErrors('lines.0.from');
        $this->make([['key' => $key, 'from' => 'list:gone']])->assertSessionHasErrors('lines.0.from');
        $this->make([['key' => $key, 'from' => 'supplier:'.$this->alpha->id, 'price' => '-1']])->assertSessionHasErrors('lines.0.price');
    }

    public function test_an_rfq_already_sent_is_never_changed(): void
    {
        $sent = $this->jo->rfqs()->sole();
        $sent->update(['status' => Rfq::STATUS_SENT]);
        $key = 'item-'.$this->inverter->id;
        $row = $this->onPage($key);
        $this->assertSame('ALPHA SOLAR', $row->asked);

        $this->make([['key' => $key, 'from' => 'list:'.$row->offers[0]['key'], 'price' => '31000']])->assertSessionHasNoErrors();
        $this->assertSame(1, $sent->lines()->count());
        $this->assertSame(2, $this->jo->rfqs()->count());
    }

    public function test_out_of_stock_comes_last_and_unknown_vat_is_pointed_out(): void
    {
        $key = 'item-'.$this->inverter->id;
        $this->sheet[2] = $this->row('SOLIS', 'S6-EH1P6K-L-PLUS', '31,000', 'BETA SUPPLY', 'VAT-ex', 'OUT OF STOCK');
        $this->assertSame('ALPHA SOLAR', $this->onPage($key)->offers[0]['supplier']);

        $this->sheet[2] = $this->row('SOLIS', 'S6-EH1P6K-L-PLUS', '37,000', 'BETA SUPPLY', 'Unit: PC');
        $this->get(route('rfqs.auto', [$this->jo, 'refresh' => 1]))->assertOk()->assertSee('BETA SUPPLY may be cheaper');
        $this->sheet[2] = $this->row('SOLIS', 'S6-EH1P6K-L-PLUS', '37,000', 'BETA SUPPLY', 'VAT-inc');
        $this->get(route('rfqs.auto', [$this->jo, 'refresh' => 1]))->assertOk()->assertDontSee('may be cheaper')
            ->assertViewHas('rows', fn ($rows) => $rows->first()->offers[0]['supplier'] === 'BETA SUPPLY');
    }

    public function test_a_typed_line_takes_the_cheapest_product_that_fits(): void
    {
        $make = fn (string $brand, string $model, string $rating) => tap($this->inverter->replicate(['sku', 'qr_code']), fn (Item $i) => $i->forceFill([
            'sku' => 'T-'.$model, 'name' => "{$brand} {$model} - DC Breaker", 'brand' => $brand, 'model' => $model, 'spec' => $rating, 'unit' => 'pc',
        ])->save());
        $make('SUNTREE', 'SL7N20', '20A 2P 1000V');
        $make('EXPOSE', 'EX20', '20A 2P 1000V');
        $make('EXPOSE', 'EX63', '63A 2P 1000V');
        $this->sheet[] = $this->row('SUNTREE', 'SL7N20', '600', 'ALPHA SOLAR', '', 'Available', 'DC Breaker', '20A 2P 1000V');
        $this->sheet[] = $this->row('EXPOSE', 'EX20', '450', 'GAMMA TRADING', '', 'Available', 'DC Breaker', '20A 2P 1000V');
        $this->sheet[] = $this->row('EXPOSE', 'EX63', '100', 'ALPHA SOLAR', '', 'Available', 'DC Breaker', '63A 2P 1000V');
        $key = $this->need('DC Breaker 20A 2P', 4);
        $rolls = $this->need('DC Breaker 20A 2P', 4, null, 'roll');

        $row = $this->onPage($key);
        $this->assertSame([450.0, 600.0], $row->offers->pluck('price')->all());
        $this->assertSame('GAMMA TRADING', $row->offers[0]['supplier'], 'a supplier only in the pricelist is added');
        $this->assertTrue($this->onPage($rolls)->offers->isEmpty(), 'a price per piece is not a price per roll');

        $this->make([['key' => $key, 'from' => 'list:'.$row->offers[0]['key'], 'price' => '450']])->assertSessionHasNoErrors();
        $this->assertStringContainsString('Still without an RFQ: DC Breaker 20A 2P', session('info'));
        $this->assertStringContainsString('EXPOSE EX20', $this->jo->rfqs()->latest('id')->first()->lines()->sole()->spec);
    }

    public function test_a_cheaper_product_that_only_looks_alike_is_not_chosen(): void
    {
        $grid = $this->inverter->replicate(['sku', 'qr_code'])->forceFill(['sku' => 'T-GRID', 'name' => 'SOLIS S6-GR1P6K - Grid-Tied Inverter', 'model' => 'S6-GR1P6K', 'spec' => '6 kW']);
        $grid->save();
        $this->inverter->forceFill(['spec' => '6 kW'])->save();
        $this->sheet[] = $this->row('SOLIS', 'S6-GR1P6K', '21,000', 'ALPHA SOLAR', '', 'Available', 'Grid-Tied Inverter', '6 kW');
        $typed = $this->need('6kW Hybrid Inverter', 1);
        $this->assertSame([31000.0, 35000.0], $this->onPage($typed)->offers->pluck('price')->all());

        // Nothing fits fully: shown to choose from, not chosen.
        $this->inverter->update(['is_active' => false]);
        $row = $this->onPage($typed);
        $this->assertSame([21000.0], $row->offers->pluck('price')->all());
        $this->assertNull($row->pick);
    }

    public function test_the_last_prices_are_kept_when_the_sheet_cannot_be_read(): void
    {
        $key = 'item-'.$this->inverter->id;
        $this->onPage($key);
        foreach ([null, [['Wrong', 'Titles']], [self::HEAD]] as $broken) {
            $this->sheet = $broken;
            $this->get(route('rfqs.auto', [$this->jo, 'refresh' => 1]))->assertOk()->assertSee('Could not read the pricelist')
                ->assertViewHas('rows', fn ($rows) => $rows->first()->offers->count() === 2);
        }
    }

    public function test_the_secretary_gets_the_cheapest_supplier_without_seeing_any_price(): void
    {
        $key = 'item-'.$this->inverter->id;
        $this->sheet[] = $this->row('SOLIS', 'S6-EH1P6K-L-PLUS', '32,123', 'GAMMA TRADING');
        $page = $this->actingAs($this->secretary)->get(route('rfqs.auto', $this->jo))->assertOk()->assertSee('BETA SUPPLY')->assertSee('GAMMA TRADING may be cheaper')
            ->assertDontSee('Unit price')->assertDontSee('Expected total')->assertDontSee('data-price=', false);
        foreach (['31000', '31,000', '35000', '35,000', '32123', '32,123'] as $price) {
            $page->assertDontSee($price);
        }
        $offer = $page->viewData('rows')->first()->pick;
        $this->make([['key' => $key, 'from' => 'list:'.$offer['key'], 'price' => '1']], $this->secretary)->assertSessionHasNoErrors();
        $rfq = $this->jo->rfqs()->sole();
        $this->assertSame([$this->beta->id, '31000.00'], [$rfq->supplier_id, $rfq->lines()->sole()->list_price], 'the listed price, not the posted one');
    }

    public function test_only_accounts_with_rfqs_can_open_it(): void
    {
        foreach ([Role::SLUG_PROJECT_OWNER, Role::SLUG_WAREHOUSE] as $role) {
            $this->actingAs($this->user($role))->get(route('rfqs.auto', $this->jo))->assertForbidden();
            $this->post(route('rfqs.auto.store', $this->jo), [])->assertForbidden();
        }
        $this->jo->update(['status' => JobOrder::STATUS_CANCELLED]);
        $this->actingAs($this->secretary)->get(route('rfqs.auto', $this->jo))->assertRedirect(route('job-orders.show', $this->jo));
    }
}
