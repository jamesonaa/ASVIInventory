<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Purchasing\ClaudePoDocumentReader;
use App\Services\Purchasing\PoDocumentReader;
use App\Services\Purchasing\PoScanException;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class PoScanTest extends TestCase
{
    use RefreshDatabase;

    public array $reply = [];

    public ?string $fail = null;

    public array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoDataSeeder::class);
        $test = $this;
        $this->app->instance(PoDocumentReader::class, new class($test) implements PoDocumentReader
        {
            public function __construct(private PoScanTest $test) {}

            public function isConfigured(): bool
            {
                return true;
            }

            public function read(string $bytes, string $mimeType, string $catalog): array
            {
                $this->test->calls[] = compact('mimeType', 'catalog');
                if ($this->test->fail) {
                    throw new PoScanException($this->test->fail);
                }

                return $this->test->reply;
            }
        });
    }

    private function staff(): User
    {
        return User::factory()->create(['role_id' => Role::query()->where('slug', 'warehouse')->value('id'), 'is_active' => true]);
    }

    private function reply(array $overrides = []): array
    {
        $blank = array_fill_keys(array_keys(ClaudePoDocumentReader::schema()['properties']), null);

        return array_merge($blank, ['lines' => [], 'notes_for_checker' => ''], $overrides);
    }

    public function test_scan_fills_form_values_matches_items_and_supplier_and_flags_doubts(): void
    {
        $supplier = Supplier::query()->firstOrFail();
        $panel = Item::query()->where('sku', 'ASVI-PNL-0001')->firstOrFail();
        $this->reply = $this->reply([
            'po_number' => 'PO-2026-0456', 'job_order_no' => 'JO-15', 'order_date' => '2026-12-09',
            'expected_date' => '12/20/2026', // wrong format: dropped
            'supplier_name' => strtoupper($supplier->name), 'supplier_contact_mobile' => '0917 123 4567',
            'deliver_to' => 'Marawoy site', 'payment_terms' => '30 days', 'approved_by_name' => 'Bernard P. Jocson',
            'total_amount' => 99999,
            'lines' => [
                ['description' => '550W mono panel', 'item_code' => 'asvi-pnl-0001', 'quantity' => 10, 'unit_price' => 6500],
                ['description' => 'Mystery bracket', 'item_code' => 'ASVI-NOPE', 'quantity' => 4, 'unit_price' => null],
            ],
            'notes_for_checker' => 'Cheque number is smudged.',
        ]);

        $scan = fn (User $user) => $this->actingAs($user)->postJson(route('purchase-orders.scan'), [
            'document' => UploadedFile::fake()->create('po.pdf', 200, 'application/pdf'),
        ])->assertOk();
        $hidden = $scan($this->staff())->assertJsonPath('lines.0.qty', 10)->assertJsonPath('lines.0.price', null)->getContent();
        foreach (['6500', '65,000', '99,999'] as $price) {
            $this->assertStringNotContainsString($price, $hidden, 'the warehouse does not see prices');
        }
        $res = $scan(User::factory()->create(['role_id' => Role::query()->where('slug', 'admin')->value('id'), 'is_active' => true]))->assertJsonPath('lines.0.price', 6500);

        $res->assertJsonPath('fields.po_number', 'PO-2026-0456')
            ->assertJsonPath('fields.order_date', '2026-12-09')
            ->assertJsonPath('fields.supplier_id', $supplier->id)
            ->assertJsonPath('fields.approved_by_name', 'Bernard P. Jocson')
            ->assertJsonMissingPath('fields.expected_date')
            ->assertJsonPath('lines.0.item', 'ASVI-PNL-0001 | '.$panel->name)
            ->assertJsonPath('lines.0.qty', 10)
            ->assertJsonPath('lines.1.item', '')
            ->assertJsonPath('lines.1.read_as', 'Mystery bracket');
        $notes = implode(' ', $res->json('notes'));
        $this->assertStringContainsString('Mystery bracket', $notes);
        $this->assertStringContainsString('does not match', $notes);
        $this->assertStringContainsString('smudged', $notes);
        $this->assertSame('application/pdf', $this->calls[0]['mimeType']);
        $this->assertStringContainsString('ASVI-PNL-0001 | ', $this->calls[0]['catalog']);
    }

    public function test_unknown_supplier_and_reader_errors_are_explained(): void
    {
        $this->reply = $this->reply(['supplier_name' => 'Totally New Trading']);
        $res = $this->actingAs($this->staff())->postJson(route('purchase-orders.scan'), [
            'document' => UploadedFile::fake()->image('po.jpg', 800, 1100),
        ])->assertOk();
        $this->assertStringContainsString('not in the supplier list', implode(' ', $res->json('notes')));
        $this->assertSame('image/jpeg', $this->calls[0]['mimeType']);

        $this->fail = 'Too many scans at once. Wait a minute and try again.';
        $this->actingAs($this->staff())->postJson(route('purchase-orders.scan'), [
            'document' => UploadedFile::fake()->image('po.jpg'),
        ])->assertStatus(422)->assertJsonPath('message', 'Too many scans at once. Wait a minute and try again.');

        $this->actingAs($this->staff())->postJson(route('purchase-orders.scan'), [
            'document' => UploadedFile::fake()->create('po.docx', 10, 'application/msword'),
        ])->assertStatus(422)->assertJsonValidationErrors('document');
    }

    public function test_new_po_form_offers_scan_only_when_set_up_and_crew_cannot_scan(): void
    {
        $this->actingAs($this->staff())->get(route('purchase-orders.create'))->assertOk()->assertSee('Take photo')->assertSee('Upload file');

        $this->app->instance(PoDocumentReader::class, new ClaudePoDocumentReader(null));
        $this->actingAs($this->staff())->get(route('purchase-orders.create'))->assertOk()
            ->assertDontSee('Take photo')->assertSee('Not set up yet');
        $this->actingAs($this->staff())->postJson(route('purchase-orders.scan'), ['document' => UploadedFile::fake()->image('po.jpg')])
            ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'not set up'));

        $crew = User::factory()->create(['role_id' => Role::query()->where('slug', 'crew_lead')->value('id'), 'is_active' => true]);
        $this->actingAs($crew)->postJson(route('purchase-orders.scan'), ['document' => UploadedFile::fake()->image('po.jpg')])->assertForbidden();
    }

    public function test_admin_and_warehouse_staff_can_scan_and_unmatched_lines_are_matched_by_name(): void
    {
        $foot = Item::query()->where('is_active', true)->firstOrFail();
        $foot->update(['sku' => 'ASVI-T-157', 'name' => 'L-Type L-Foot - L-Type PV Mounting L-Foot']);
        $this->reply = $this->reply([
            'po_number' => 'PO-77',
            'lines' => [['description' => 'PV Mounting L-Foot (L-Type)', 'item_code' => '', 'quantity' => 50, 'unit_price' => 85]],
        ]);
        $admin = User::factory()->create(['role_id' => Role::query()->where('slug', 'admin')->value('id'), 'is_active' => true]);

        foreach ([$admin, $this->staff()] as $user) {
            $res = $this->actingAs($user)->postJson(route('purchase-orders.scan'), [
                'document' => UploadedFile::fake()->image('po.jpg', 900, 1200),
            ])->assertOk()->assertJsonPath('fields.po_number', 'PO-77')
                ->assertJsonPath('lines.0.item', 'ASVI-T-157 | '.$foot->name)
                ->assertJsonPath('lines.0.qty', 50);
            $this->assertStringContainsString('matched by name to ASVI-T-157', implode(' ', $res->json('notes')));
        }
    }

    public function test_heic_and_files_that_are_not_photos_get_a_clear_message(): void
    {
        $heic = UploadedFile::fake()->createWithContent('IMG_0001.heic', "\x00\x00\x00\x18ftypheic\x00\x00\x00\x00mif1heic".str_repeat("\0", 500));
        $res = $this->actingAs($this->staff())->postJson(route('purchase-orders.scan'), ['document' => $heic]);
        $res->assertStatus(422);
        $this->assertMatchesRegularExpression('/HEIC|photo \(JPG, PNG\)/', (string) ($res->json('message') ?? '').json_encode($res->json('errors')));

        $this->actingAs($this->staff())->postJson(route('purchase-orders.scan'), [
            'document' => UploadedFile::fake()->createWithContent('notes.jpg', "this is not an image\n"),
        ])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'not a photo') || str_contains($m, 'photo (JPG, PNG)'));
        $this->assertSame([], $this->calls);
    }

    public function test_an_unreadable_photo_says_so(): void
    {
        $this->reply = $this->reply(['notes_for_checker' => 'The image is completely black.']);
        $this->actingAs($this->staff())->postJson(route('purchase-orders.scan'), [
            'document' => UploadedFile::fake()->image('dark.jpg', 800, 1000),
        ])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'Nothing could be read') && str_contains($m, 'completely black'));
    }

    public function test_big_phone_photos_are_scaled_down_before_reading(): void
    {
        $this->reply = $this->reply(['po_number' => 'PO-BIG']);
        $this->actingAs($this->staff())->postJson(route('purchase-orders.scan'), [
            'document' => UploadedFile::fake()->image('big.jpg', 4032, 3024),
        ])->assertOk()->assertJsonPath('fields.po_number', 'PO-BIG');
        $this->assertSame('image/jpeg', $this->calls[0]['mimeType']);
    }

    public function test_schema_requires_every_field_for_structured_output(): void
    {
        $schema = ClaudePoDocumentReader::schema();
        $this->assertFalse($schema['additionalProperties']);
        $this->assertSame(array_keys($schema['properties']), $schema['required']);
        $this->assertFalse($schema['properties']['lines']['items']['additionalProperties']);
    }
}
