<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Item;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ItemQrCodeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoDataSeeder::class);
    }

    private function user(string $email): User
    {
        return User::query()->where('email', $email)->firstOrFail();
    }

    private function warehouse(): User
    {
        return User::query()->create([
            'role_id' => Role::query()->where('slug', Role::SLUG_WAREHOUSE)->value('id'),
            'name' => 'Juan Warehouse', 'email' => 'wh@example.test',
            'password' => Hash::make('Secret123'), 'is_active' => true,
        ]);
    }

    public function test_every_item_has_a_unique_qr_identifier(): void
    {
        $codes = Item::withTrashed()->pluck('qr_code');
        $this->assertGreaterThan(0, $codes->count());
        $this->assertSame($codes->count(), $codes->filter()->unique()->count());
        $codes->each(fn ($c) => $this->assertTrue(Item::isValidQrCode($c), "bad code {$c}"));
    }

    public function test_new_item_gets_a_code_and_editing_never_changes_it(): void
    {
        $item = Item::query()->create([
            'name' => 'Test Breaker', 'sku' => 'ASVI-999', 'unit' => 'pc',
            'category_id' => Category::query()->value('id'), 'is_active' => true,
        ]);
        $code = $item->qr_code;
        $this->assertTrue(Item::isValidQrCode($code));

        $item->update(['name' => 'Test Breaker 2P', 'sku' => 'ASVI-998']);
        $item->qr_code = 'ASVI-QR-AAAAAAAA';
        $item->save();
        $this->assertSame($code, $item->fresh()->qr_code);

        // qr_code cannot be mass-assigned from a form either.
        $item->fill(['qr_code' => 'ASVI-QR-BBBBBBBB'])->save();
        $this->assertSame($code, $item->fresh()->qr_code);
    }

    public function test_command_fills_in_missing_codes_and_keeps_existing_ones(): void
    {
        $keep = Item::query()->orderBy('id')->firstOrFail();
        $missing = Item::query()->orderByDesc('id')->firstOrFail();
        DB::table('items')->where('id', $missing->id)->update(['qr_code' => null]);

        $this->artisan('asvi:assign-qr-codes')->expectsOutputToContain('Assigned QR identifiers to 1 item')->assertSuccessful();

        $this->assertTrue(Item::isValidQrCode($missing->fresh()->qr_code));
        $this->assertSame($keep->qr_code, $keep->fresh()->qr_code);
        $this->artisan('asvi:assign-qr-codes')->expectsOutputToContain('already has')->assertSuccessful();
    }

    public function test_view_download_and_print_label(): void
    {
        $item = Item::query()->firstOrFail();
        $user = $this->user('crewlead@apollosolar.local');

        $this->actingAs($user)->get(route('items.qr.image', $item))
            ->assertOk()->assertHeader('Content-Type', 'image/svg+xml')->assertSee('<svg', false);

        $res = $this->actingAs($user)->get(route('items.qr.download', $item))->assertOk();
        $this->assertStringContainsString('attachment;', $res->headers->get('Content-Disposition'));
        $this->assertStringContainsString(strtolower($item->sku).'-qr.svg', $res->headers->get('Content-Disposition'));

        $this->actingAs($user)->get(route('items.qr.label', $item))
            ->assertOk()->assertSee($item->sku)->assertSee($item->name)->assertSee($item->qr_code)
            ->assertSee('@media print', false)->assertDontSee('<?xml', false);

        $two = Item::query()->orderBy('id')->take(2)->pluck('id')->all();
        $this->actingAs($user)->get(route('items.qr.labels', ['ids' => $two]))->assertOk()->assertSee('2 QR labels');

        $this->actingAs($user)->get(route('items.show', $item))
            ->assertOk()->assertSee('QR Code')->assertSee($item->qr_code)->assertSee(route('items.qr.label', $item), false);
        $this->actingAs($user)->get(route('items.index'))->assertOk()->assertSee('Scan QR')->assertSee('data-qr-image', false);
    }

    public function test_lookup_finds_the_item_and_rejects_bad_codes(): void
    {
        $item = Item::query()->firstOrFail();
        $user = $this->warehouse();

        $this->actingAs($user)->getJson(route('qr.lookup', ['code' => strtolower($item->qr_code)]))
            ->assertOk()
            ->assertJsonPath('code', $item->qr_code)
            ->assertJsonPath('item.id', $item->id)
            ->assertJsonPath('item.sku', $item->sku)
            ->assertJsonPath('item.unit', $item->unit);

        $this->actingAs($user)->getJson(route('qr.lookup', ['code' => 'ASVI-TEST-001']))
            ->assertStatus(422)->assertJsonPath('message', 'This is not an ASVI item QR code.');
        $this->actingAs($user)->getJson(route('qr.lookup', ['code' => 'ASVI-QR-ZZZZZZZZ']))
            ->assertNotFound();
        $this->actingAs($user)->getJson(route('qr.lookup', ['code' => '']))->assertStatus(422);

        auth()->logout();
        $this->getJson(route('qr.lookup', ['code' => $item->qr_code]))->assertUnauthorized();
    }

    public function test_scanner_page_and_receiving_forms_offer_scanning(): void
    {
        // The stand-alone Scan QR page and the Inventory List's Scan QR button are not for Warehouse Staff.
        $wh = $this->warehouse();
        $this->actingAs($wh)->get(route('qr.scan'))->assertForbidden();
        $this->actingAs($wh)->get(route('items.index'))->assertOk()->assertDontSee('href="'.route('qr.scan').'"', false);
        $this->actingAs($this->user('admin@apollosolar.local'))->get(route('items.index'))->assertOk()->assertSee('href="'.route('qr.scan').'"', false);

        $this->actingAs($this->user('admin@apollosolar.local'))->get(route('qr.scan'))
            ->assertOk()->assertSee('Start Scanner')->assertSee('Stop Scanner')->assertSee('vendor/jsqr/jsQR.js', false)
            // Phones on a plain http:// address can't use the live camera: a photo of the label works instead.
            ->assertSee('Take a photo of the label')->assertSee('capture="environment"', false)
            ->assertSee('data-asvi-sound-toggle', false); // beep / buzz / banner on each scan, with a Sound on/off button

        $po = PurchaseOrder::query()->create([
            'po_number' => 'PO-QR-1', 'supplier_id' => Supplier::query()->value('id'), 'order_date' => now()->toDateString(),
            'status' => PurchaseOrder::STATUS_OPEN, 'created_by' => $this->user('admin@apollosolar.local')->id,
        ]);
        $po->items()->create(['item_id' => Item::query()->value('id'), 'quantity_ordered' => 2, 'quantity_received' => 0, 'unit_price' => 1]);
        $this->actingAs(User::query()->where('email', 'wh@example.test')->first())->get(route('warehouse.receive.show', $po))
            ->assertOk()->assertSee('asvi-qr-scanner.js', false)->assertSee('ASVI-QR-')->assertSee('Take a photo of the label');
    }

    public function test_phone_setup_page_is_open_and_offers_only_the_public_certificate(): void
    {
        $this->get(route('phone.setup'))->assertOk()
            ->assertSee('Download certificate')->assertSee('asvi-local-ca.crt', false)
            ->assertSee('Certificate Trust Settings')->assertSee('https://192.168.101.29:8443', false);

        $this->assertFileExists(public_path('asvi-local-ca.crt'));
        $this->assertStringNotContainsString('PRIVATE KEY', (string) file_get_contents(public_path('asvi-local-ca.crt')));
        $this->assertFileDoesNotExist(public_path('asvi-local-ca.key'));
    }

    public function test_downloaded_qr_is_a_label_with_the_item_code_and_name(): void
    {
        $item = Item::query()->firstOrFail();
        $item->forceFill(['name' => 'Panel <Mono> & "Bifacial" 670W Tier-1 module for rooftop arrays'])->save();
        $user = $this->user('crewlead@apollosolar.local');

        foreach (['items.qr.download', 'items.qr.label-image'] as $route) {
            $svg = $this->actingAs($user)->get(route($route, $item))->assertOk()
                ->assertHeader('Content-Type', 'image/svg+xml')->getContent();

            $doc = simplexml_load_string($svg); // escaped well enough to be valid XML
            $this->assertNotFalse($doc, $route.' is not valid SVG');
            $this->assertStringContainsString('>'.$item->sku.'</text>', $svg);
            $this->assertStringContainsString('Panel &lt;Mono&gt; &amp; &quot;Bifacial&quot;', $svg);
            $this->assertStringNotContainsString('<Mono>', $svg);
            $this->assertStringContainsString('ASVI INVENTORY', $svg);
            $this->assertStringContainsString('fill-rule="evenodd"', $svg); // the QR itself is still there
            $this->assertSame(1, substr_count($svg, '<?xml'));
        }

        // The on-screen QR stays the bare code.
        $this->actingAs($user)->get(route('items.qr.image', $item))->assertOk()->assertDontSee('ASVI INVENTORY');
    }

    public function test_long_names_wrap_to_two_lines_with_an_ellipsis(): void
    {
        $lines = \App\Http\Controllers\QrCodeController::wrapName('Solis S6 Hybrid Inverter 10kW three phase with WiFi stick and CT meter kit', 34, 2);
        $this->assertCount(2, $lines);
        $this->assertStringEndsWith('…', $lines[1]);
        foreach ($lines as $l) { $this->assertLessThanOrEqual(34, mb_strlen($l)); }
        $this->assertSame(['Short name'], \App\Http\Controllers\QrCodeController::wrapName('Short name', 34, 2));
    }
}
