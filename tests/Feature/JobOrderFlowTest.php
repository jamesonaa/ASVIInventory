<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\Delivery;
use App\Models\Item;
use App\Models\JobOrder;
use App\Models\PurchaseOrder;
use App\Models\Rfq;
use App\Models\RfqEmail;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Bom\BomComparison;
use App\Services\Bom\BomMatcher;
use App\Services\JobOrders\JobOrderService;
use App\Services\Ledger\LedgerSource;
use App\Services\Pricelist\Pricelist;
use App\Services\Rfq\RfqMailer;
use App\Services\Sheets\DeliveryWriter;
use App\Services\Sheets\IssueWriter;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class JobOrderFlowTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<array<string, mixed>> */
    public array $issued = [];

    /** @var list<array<string, mixed>> */
    public array $mails = [];

    public bool $mailFails = false;

    /** @var list<string> pricelist titles that are not in the Item List */
    public array $onlyInPricelist = ['Custom bracket', 'Special bracket', 'Tape', 'First', 'Added', 'Second'];

    private User $admin;

    private User $owner;

    private User $secretary;

    private User $warehouse;

    private Item $panel;

    private Item $wire;

    private Item $sealant;

    private Supplier $supplierA;

    private Supplier $supplierB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoDataSeeder::class);
        Storage::fake('local');

        $test = $this;
        $this->app->instance(IssueWriter::class, new class($test) implements IssueWriter
        {
            public function __construct(private JobOrderFlowTest $test) {}

            public function append(array $rows): string
            {
                array_push($this->test->issued, ...$rows);

                return 'Issued!A2:I3';
            }
        });
        $this->app->instance(DeliveryWriter::class, new class implements DeliveryWriter
        {
            public function append(array $rows): string
            {
                return 'Deliveries!A2:I3';
            }
        });
        $this->app->instance(LedgerSource::class, new class implements LedgerSource
        {
            public function fetch(): array
            {
                throw new RuntimeException('offline');
            }
        });
        $this->app->instance(RfqMailer::class, new class($test) implements RfqMailer
        {
            public function __construct(private JobOrderFlowTest $test) {}

            public function isReady(): bool
            {
                return true;
            }

            public function send(string $to, ?string $cc, string $subject, string $body, string $filename, string $pdf): string
            {
                if ($this->test->mailFails) {
                    throw new RuntimeException('Gmail refused the email: quota.');
                }
                $this->test->mails[] = compact('to', 'cc', 'subject', 'body', 'filename', 'pdf');

                return 'msg-'.count($this->test->mails);
            }
        });

        // The General Pricelist holds every item name, as in the real sheets.
        $this->app->bind(Pricelist::class, fn () => new Pricelist(new class($this) implements LedgerSource
        {
            public function __construct(private JobOrderFlowTest $test) {}

            public function fetch(): array
            {
                return ['P' => [['Brand', 'Model', 'Description', 'Price', 'Supplier'], ...array_map(fn (string $title) => ['', '', $title, '', ''],
                    [...Item::query()->pluck('name')->all(), ...$this->test->onlyInPricelist])]];
            }
        }, 'P', app(BomMatcher::class), app(BomComparison::class)));

        $this->admin = $this->user(Role::SLUG_ADMIN);
        $this->owner = $this->user(Role::SLUG_PROJECT_OWNER);
        $this->secretary = $this->user(Role::SLUG_SECRETARY);
        $this->warehouse = $this->user(Role::SLUG_WAREHOUSE);

        [$this->supplierA, $this->supplierB] = Supplier::query()->orderBy('id')->take(2)->get()->all();
        Item::query()->update(['current_stock' => 0, 'reserved_stock' => 0]);
        [$this->panel, $this->wire, $this->sealant] = Item::query()->where('is_active', true)->orderBy('id')->take(3)->get()->all();
        $this->panel->forceFill(['unit' => 'pc', 'current_stock' => 10, 'default_supplier_id' => $this->supplierA->id])->save();
        $this->wire->forceFill(['unit' => 'm', 'current_stock' => 100, 'default_supplier_id' => $this->supplierB->id])->save();
        $this->sealant->forceFill(['unit' => 'pc', 'current_stock' => 5, 'default_supplier_id' => null])->save();
    }

    private function user(string $role): User
    {
        return User::query()->create([
            'role_id' => Role::query()->where('slug', $role)->value('id'), 'name' => ucfirst($role).' '.fake()->unique()->lastName(),
            'email' => $role.fake()->unique()->randomNumber(6).'@example.test', 'password' => Hash::make('Secret123'), 'is_active' => true,
        ]);
    }

    private function form(array $lines, array $extra = []): array
    {
        return array_merge([
            'job_order_no' => JobOrder::nextJobOrderNo(), 'project_no' => JobOrder::nextProjectNo(), 'client_name' => 'Santos Residence',
            'site_address' => 'Lipa City', 'conforme' => UploadedFile::fake()->create('conforme.pdf', 20, 'application/pdf'), 'then' => 'handover',
            'lines' => array_map(fn (array $l) => ['section' => $l[3] ?? 'Main Components', 'item' => $l[0] instanceof Item ? $l[0]->name : $l[0], 'qty' => $l[1], 'unit' => $l[2] ?? ''], $lines),
        ], $extra);
    }

    private function handedOver(array $lines, array $extra = []): JobOrder
    {
        $this->actingAs($this->owner)->post(route('job-orders.store'), $this->form($lines, $extra))->assertSessionHasNoErrors()->assertRedirect();

        return JobOrder::query()->latest('id')->firstOrFail();
    }

    private function book(JobOrder $jo, array $data = []): JobOrder
    {
        $this->actingAs($this->secretary)->post(route('job-orders.book', $jo), $data + ['client_choice' => 'new', 'name' => $jo->client_name, 'site_address' => $jo->site_address])
            ->assertSessionHasNoErrors()->assertRedirect(route('job-orders.show', $jo));

        return $jo->fresh();
    }

    private function material(JobOrder $jo, Item $item): object
    {
        return $jo->materials()->get('item-'.$item->id);
    }

    public function test_handover_sets_stock_aside_and_drafts_an_rfq_per_usual_supplier(): void
    {
        $jo = $this->handedOver([[$this->panel, 16], [$this->wire, 150.5], [$this->sealant, 7], ['Custom bracket', 2, 'set']]);

        $this->assertSame(JobOrder::STATUS_HANDED_OVER, $jo->status);
        $this->assertEquals([10, 6], [$this->material($jo, $this->panel)->reserved, $this->material($jo, $this->panel)->to_buy]);
        $this->assertEquals([100, 50.5], [$this->material($jo, $this->wire)->reserved, $this->material($jo, $this->wire)->to_buy]);
        $this->assertEquals(10, (float) $this->panel->fresh()->reserved_stock);
        $this->assertEquals(10, (float) $this->panel->fresh()->current_stock);

        $rfqs = $jo->rfqs()->with('lines')->get()->keyBy('supplier_id');
        $this->assertCount(2, $rfqs, 'items without a usual supplier wait for the secretary');
        $this->assertEquals(6, (float) $rfqs[$this->supplierA->id]->lines->sole()->quantity);
        $this->assertEquals(50.5, (float) $rfqs[$this->supplierB->id]->lines->sole()->quantity);

        $this->actingAs($this->secretary)->get(route('job-orders.show', $jo))->assertOk()->assertSee('Accept and book')->assertSee('Custom bracket')->assertSee('no RFQ yet');
        $this->assertDatabaseHas('activity_logs', ['kind' => ActivityLog::JOB_HANDED_OVER, 'subject_id' => $jo->id]);
    }

    public function test_the_boq_is_shown_by_section(): void
    {
        $jo = $this->handedOver([[$this->panel, 12], ['Special bracket', 4, 'pc', 'Mounting System'], [$this->wire, 5, '', 'Wires & Conduits'], ['Tape', 1, 'pc', '']]);
        $sections = ['Main Components', 'Mounting System', 'Wires & Conduits', 'Other items'];
        $this->assertSame($sections, $jo->materials()->pluck('section')->all());
        $this->actingAs($this->secretary)->get(route('job-orders.show', $jo))->assertOk()->assertSeeInOrder($sections);
        $this->get(route('rfqs.auto', $jo))->assertOk()->assertSeeInOrder(['Main Components', 'Mounting System', 'Other items']);

        // A line added to the first section has the highest number but is sent first: it stays in its section.
        $this->actingAs($this->owner)->post(route('job-orders.revise', $jo), ['reason' => 'x', 'lines' => [
            0 => ['section' => 'A', 'item' => 'First', 'qty' => 1, 'unit' => 'pc'],
            9 => ['section' => 'A', 'item' => 'Added', 'qty' => 1, 'unit' => 'pc'],
            1 => ['section' => 'B', 'item' => 'Second', 'qty' => 1, 'unit' => 'pc'],
        ]])->assertSessionHasNoErrors();
        $this->assertSame(['First', 'Added', 'Second'], $jo->lines()->pluck('description')->all());
    }

    public function test_handing_over_twice_changes_nothing(): void
    {
        $jo = $this->handedOver([[$this->panel, 4]]);
        $this->actingAs($this->owner)->post(route('job-orders.hand-over', $jo))->assertRedirect();

        $this->assertEquals(4, (float) $this->panel->fresh()->reserved_stock);
        $this->assertEquals(4, $this->material($jo, $this->panel)->reserved);
    }

    public function test_two_job_orders_never_get_the_same_stock(): void
    {
        $first = $this->handedOver([[$this->panel, 7]]);
        $second = $this->handedOver([[$this->panel, 7]], ['client_name' => 'Reyes Farm']);

        $this->assertEquals([7, 0], [$this->material($first, $this->panel)->reserved, $this->material($first, $this->panel)->to_buy]);
        $this->assertEquals([3, 4], [$this->material($second, $this->panel)->reserved, $this->material($second, $this->panel)->to_buy]);
        $this->assertEquals(10, (float) $this->panel->fresh()->reserved_stock);

        // Released stock goes to the one still waiting when the secretary checks again.
        $this->actingAs($this->secretary)->post(route('job-orders.cancel', $first), ['reason' => 'Client backed out'])->assertRedirect();
        $this->assertEquals(3, (float) $this->panel->fresh()->reserved_stock);
        $this->actingAs($this->secretary)->post(route('job-orders.check-stock', $second))->assertRedirect();
        $this->assertEquals(7, (float) $this->panel->fresh()->reserved_stock);
        $this->assertSame(0, $second->rfqs()->count(), 'the unsent RFQ is not needed any more');
    }

    public function test_fractions_stay_exact_on_the_boq_and_round_up_for_stock(): void
    {
        $jo = $this->handedOver([[$this->sealant, 0.25], [$this->wire, 1.5]]);

        $this->assertSame('0.25', $jo->lines[0]->quantityLabel());
        $this->assertEquals(1, $this->material($jo, $this->sealant)->reserved);
        $this->assertEquals(1.5, $this->material($jo, $this->wire)->reserved);
    }

    public function test_handover_needs_the_signed_conforme(): void
    {
        $this->actingAs($this->owner)->post(route('job-orders.store'), array_diff_key($this->form([[$this->panel, 1]]), ['conforme' => 1]))->assertSessionHasErrors('job_order');

        $this->assertSame(JobOrder::STATUS_DRAFT, JobOrder::query()->sole()->status);
        $this->assertEquals(0, (float) $this->panel->fresh()->reserved_stock);
    }

    public function test_return_releases_stock_and_can_be_handed_over_again(): void
    {
        $jo = $this->handedOver([[$this->panel, 12]]);
        $this->actingAs($this->secretary)->post(route('job-orders.return', $jo), ['reason' => 'Wrong panel'])->assertRedirect();

        $this->assertSame(JobOrder::STATUS_RETURNED, $jo->fresh()->status);
        $this->assertEquals(0, (float) $this->panel->fresh()->reserved_stock);
        $this->assertSame(0, $jo->rfqs()->count());
        $this->actingAs($this->owner)->get(route('job-orders.show', $jo))->assertOk()->assertSee('Wrong panel');

        $this->actingAs($this->owner)->put(route('job-orders.update', $jo), $this->form([[$this->panel, 5]], ['job_order_no' => $jo->job_order_no, 'project_no' => $jo->project_no]))->assertSessionHasNoErrors();
        $this->assertSame(JobOrder::STATUS_HANDED_OVER, $jo->fresh()->status);
        $this->assertEquals(5, (float) $this->panel->fresh()->reserved_stock);
    }

    public function test_booking_makes_or_links_the_client_and_project(): void
    {
        $jo = $this->book($this->handedOver([[$this->panel, 1]], ['contact_mobile' => '0917']));
        $this->assertSame('Santos Residence', $jo->client->name);
        $this->assertSame($this->owner->id, $jo->client->owner_id);
        $this->assertSame([$jo->project_no, 'Santos Residence'], [$jo->project->code, $jo->project->name]);

        $second = $this->handedOver([[$this->panel, 1]], ['client_name' => 'santos residence']);
        $this->actingAs($this->secretary)->get(route('job-orders.show', $second))->assertOk()->assertSee('Is it the same client?');
        $this->actingAs($this->secretary)->post(route('job-orders.book', $second), ['client_choice' => 'new', 'name' => 'santos residence'])->assertSessionHasErrors('name');
        $second = $this->book($second, ['client_choice' => (string) $jo->client_id]);

        $this->assertSame($jo->client_id, $second->client_id);
        $this->assertSame(1, Client::query()->count());
        $this->assertNotSame($jo->project_id, $second->project_id);
    }

    public function test_who_sees_what(): void
    {
        $other = $this->user(Role::SLUG_PROJECT_OWNER);
        $technical = $this->user(Role::SLUG_TECHNICAL);
        $jo = $this->handedOver([[$this->panel, 12]]);
        $rfq = $jo->rfqs()->sole();
        $draft = JobOrder::query()->create(['job_order_no' => 'JO-X', 'project_no' => 'P-X', 'owner_id' => $this->owner->id, 'status' => 'draft', 'client_name' => 'Secret draft']);

        $this->actingAs($other)->get(route('job-orders.show', $jo))->assertNotFound();
        $this->actingAs($other)->post(route('job-orders.cancel', $jo), ['reason' => 'x'])->assertNotFound();
        $this->actingAs($this->secretary)->get(route('job-orders.show', $draft))->assertNotFound();
        $this->actingAs($technical)->get(route('job-orders.show', $jo))->assertOk()->assertDontSee('Requests for quotation')->assertDontSee('Accept and book');
        $this->actingAs($this->warehouse)->get(route('job-orders.show', $jo))->assertNotFound();
        foreach ([$this->owner, $technical, $this->warehouse] as $user) {
            foreach ([route('rfqs.index'), route('rfqs.show', $rfq), route('rfqs.pdf', $rfq), route('rfqs.compare', $jo), route('supplier-contacts.index')] as $url) {
                $this->actingAs($user)->get($url)->assertForbidden();
            }
        }
        $this->book($jo);
        $this->actingAs($this->warehouse)->get(route('job-orders.show', $jo))->assertOk()->assertDontSee('CONFORME')->assertDontSee('Requests for quotation');
        $this->actingAs($this->warehouse)->get(route('job-orders.conforme', $jo))->assertForbidden();
        $this->actingAs($technical)->get(route('job-orders.conforme', $jo))->assertForbidden();
        $this->actingAs($this->secretary)->get(route('job-orders.conforme', $jo))->assertOk();
        foreach ([$this->owner, $this->secretary, $technical] as $user) {
            foreach ([route('portal.index'), route('calendar.index'), route('clients.index'), route('clients.show', $jo->fresh()->client_id), route('job-orders.index')] as $url) {
                $this->actingAs($user)->get($url)->assertOk();
            }
        }
        $this->actingAs($this->owner)->get(route('purchase-orders.index'))->assertForbidden();
        $this->actingAs($this->secretary)->get(route('purchase-orders.index'))->assertOk();
    }

    public function test_rfq_pdf_and_email_never_show_the_client(): void
    {
        $jo = $this->book($this->handedOver([[$this->panel, 12]]));
        $rfq = $jo->rfqs()->sole();
        $html = view('rfqs.pdf', ['rfq' => $rfq])->render();

        $this->assertStringContainsString($this->panel->name, html_entity_decode($html));
        $this->assertStringContainsString('VAT-inc price', $html);
        foreach (['Santos', $jo->job_order_no, $jo->project_no, $this->owner->name] as $private) {
            $this->assertStringNotContainsString($private, $html);
        }
        $this->actingAs($this->secretary)->get(route('rfqs.pdf', $rfq))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    private function mail(Rfq $rfq, string $key = 'key-1', array $extra = [])
    {
        return $this->actingAs($this->secretary)->post(route('rfqs.send', $rfq), $extra + ['send_key' => $key, 'to' => 'sales@supplier.test', 'subject' => 'RFQ', 'body' => 'Please quote.']);
    }

    public function test_one_press_of_send_is_one_email(): void
    {
        $jo = $this->handedOver([[$this->panel, 12]]);
        $rfq = $jo->rfqs()->sole();

        $this->mail($rfq)->assertSessionHasErrors('email');
        $this->assertSame([], $this->mails, 'nothing goes out before booking');

        $this->book($jo);
        $this->supplierA->update(['email' => null]);
        $this->mail($rfq)->assertSessionHas('success');
        $this->mail($rfq);
        $this->assertCount(1, $this->mails);
        $this->assertStringStartsWith('%PDF', $this->mails[0]['pdf']);
        $this->assertStringEndsWith('%%EOF', trim($this->mails[0]['pdf']));
        $this->assertLessThan(200_000, strlen($this->mails[0]['pdf']), 'only the letters used are embedded');
        $this->assertSame(Rfq::STATUS_SENT, $rfq->fresh()->status);
        $this->assertSame('sales@supplier.test', $this->supplierA->fresh()->email, 'the address is remembered');
        $this->assertSame(1, RfqEmail::query()->count());
    }

    public function test_a_failed_email_leaves_the_rfq_unsent_and_can_be_tried_again(): void
    {
        $jo = $this->book($this->handedOver([[$this->panel, 12]]));
        $rfq = $jo->rfqs()->sole();
        $this->mailFails = true;
        $this->mail($rfq)->assertSessionHas('error');
        $this->assertSame(Rfq::STATUS_DRAFT, $rfq->fresh()->status);

        $this->mailFails = false;
        $this->mail($rfq, 'key-2')->assertSessionHas('success');
        $this->assertSame(Rfq::STATUS_SENT, $rfq->fresh()->status);
    }

    public function test_test_mode_never_emails_the_supplier(): void
    {
        config(['company.rfq_test_recipient' => 'tester@example.test']);
        $jo = $this->book($this->handedOver([[$this->panel, 12]]));
        $this->mail($jo->rfqs()->sole(), 'k', ['cc' => 'boss@supplier.test']);

        $this->assertSame(['tester@example.test', null], [$this->mails[0]['to'], $this->mails[0]['cc']]);
    }

    public function test_quote_to_po_to_receiving_to_delivery(): void
    {
        $jo = $this->book($this->handedOver([[$this->panel, 16]]));
        $rfqA = $jo->rfqs()->sole();
        $this->actingAs($this->secretary)->post(route('rfqs.store', $jo), ['supplier_id' => $this->supplierB->id, 'keys' => ['item-'.$this->panel->id]])->assertSessionHasNoErrors();
        $rfqB = $jo->rfqs()->where('supplier_id', $this->supplierB->id)->sole();
        foreach ([[$rfqA, 'exclusive', 1000], [$rfqB, 'inclusive', 1100]] as [$rfq, $mode, $price]) {
            $this->actingAs($this->secretary)->post(route('rfqs.mark-sent', $rfq));
            $this->actingAs($this->admin)->post(route('rfqs.reply', $rfq), ['vat_mode' => $mode, 'quote_no' => 'Q-1', 'prices' => [$rfq->lines()->value('id') => ['unit_price' => $price, 'warranty' => '12 years']]])->assertSessionHasNoErrors();
        }
        $this->actingAs($this->admin)->get(route('rfqs.compare', $jo))->assertOk()->assertSee('1,120.00')->assertSee('1,100.00')->assertSee('12 years');

        // The PO form comes filled in; only an account with supplier prices sees them.
        $this->actingAs($this->admin)->get(route('purchase-orders.create', ['rfq' => $rfqB->id]))->assertOk()->assertSee('value="1100.00"', false);
        $this->actingAs($this->secretary)->get(route('purchase-orders.create', ['rfq' => $rfqB->id]))->assertOk()
            ->assertDontSee('1100')->assertSee('value="6"', false)->assertSee($jo->job_order_no);
        $this->actingAs($this->warehouse)->get(route('purchase-orders.create', ['rfq' => $rfqB->id]))->assertOk()->assertDontSee('1100.00');

        $po = [
            'po_number' => 'PO-1', 'rfq_id' => $rfqB->id, 'job_order_no' => strtolower($jo->job_order_no), 'order_date' => now()->toDateString(), 'supplier_id' => $this->supplierB->id,
            'supplier_contact_person' => 'Ana', 'supplier_contact_mobile' => '09170000000', 'supplier_address' => 'Manila', 'deliver_to' => 'Lipa', 'expected_date' => now()->addDay()->toDateString(),
            'payment_terms' => 'COD', 'site_contact' => 'Juan', 'approved_by_name' => 'President', 'lines' => [['item' => "{$this->panel->sku} | {$this->panel->name}", 'qty' => 6, 'price' => 5]],
        ];
        $this->actingAs($this->secretary)->post(route('purchase-orders.store'), $po)->assertSessionHasNoErrors();
        $order = PurchaseOrder::query()->where('po_number', 'PO-1')->sole();
        $this->assertSame($rfqB->id, $order->rfq_id);
        $this->assertSame('1100.00', (string) $order->items()->value('unit_price'), 'the quoted price, not what a secretary posts');
        $this->assertEquals([6, 0], [$this->material($jo, $this->panel)->on_order, $this->material($jo, $this->panel)->to_order]);

        $this->actingAs($this->warehouse)->post(route('warehouse.receive.store', $order), [
            'form_key' => 'f1', 'supplier_dr_no' => 'DR1', 'received' => [$order->items()->value('id')], 'qty' => [$order->items()->value('id') => 6],
        ])->assertSessionHasNoErrors();
        $this->assertEquals(16, $this->material($jo, $this->panel)->reserved);
        $this->assertEquals(16, (float) $this->panel->fresh()->reserved_stock);
        $this->panel->fresh()->forceFill(['current_stock' => 16])->save(); // what the sheet sync does

        $this->actingAs($this->warehouse)->get(route('job-orders.deliver.form', $jo))->assertOk()->assertSee('value="16"', false);
        $this->actingAs($this->warehouse)->post(route('job-orders.deliver', $jo), ['batch_key' => 'b1', 'qty' => [$this->panel->id => 17]])->assertSessionHasErrors('qty');
        foreach ([1, 2] as $press) {
            $this->actingAs($this->warehouse)->post(route('job-orders.deliver', $jo), ['batch_key' => 'b1', 'qty' => [$this->panel->id => 15]])->assertSessionHasNoErrors();
        }
        $delivery = Delivery::query()->sole();
        $this->assertEquals([1, 15], [$this->material($jo, $this->panel)->reserved, $this->material($jo, $this->panel)->delivered]);
        $this->assertEquals(16, (float) $this->panel->fresh()->reserved_stock);

        $this->actingAs($this->secretary)->post(route('job-orders.cancel', $jo), ['reason' => 'x'])->assertSessionHasErrors('job_order');

        $this->actingAs($this->warehouse)->put(route('warehouse.deliveries.schedule', $delivery), ['dispatch_date' => now()->toDateString()]);
        $this->actingAs($this->warehouse)->post(route('warehouse.deliveries.dispatch', $delivery))->assertSessionHasNoErrors();
        $this->assertEquals([1, 1], [(float) $this->panel->fresh()->current_stock, (float) $this->panel->fresh()->reserved_stock]);
        $this->assertSame($jo->project->name, $this->issued[0]['project']);
    }

    public function test_cancelling_a_job_order_delivery_gives_the_stock_back_to_the_job_order(): void
    {
        $jo = $this->book($this->handedOver([[$this->panel, 4], [$this->panel, 3]]));
        $this->actingAs($this->warehouse)->post(route('job-orders.deliver', $jo), ['batch_key' => 'b1', 'qty' => [$this->panel->id => 6]])->assertSessionHasNoErrors();
        $this->actingAs($this->warehouse)->post(route('warehouse.deliveries.cancel', Delivery::query()->sole()))->assertRedirect();

        $this->assertEquals([7, 0], [$this->material($jo, $this->panel)->reserved, $this->material($jo, $this->panel)->delivered]);
        $this->assertEquals(7, (float) $this->panel->fresh()->reserved_stock);
    }

    public function test_revision_keeps_history_and_moves_the_stock(): void
    {
        $jo = $this->book($this->handedOver([[$this->panel, 8], [$this->wire, 10]]));
        $this->actingAs($this->warehouse)->post(route('job-orders.deliver', $jo), ['batch_key' => 'b1', 'qty' => [$this->panel->id => 3]]);
        $revise = fn (array $lines) => $this->actingAs($this->owner)->post(route('job-orders.revise', $jo), ['reason' => 'Bigger system', 'lines' => $this->form($lines)['lines']]);

        $revise([[$this->panel, 2]])->assertSessionHasErrors('job_order');
        $this->assertSame(1, $jo->fresh()->revision, 'a refused revision changes nothing');
        $this->assertEquals(5, $this->material($jo, $this->panel)->reserved);

        $revise([[$this->panel, 12]])->assertSessionHasNoErrors();
        $m = $this->material($jo, $this->panel);
        $this->assertEquals([3, 7, 2], [$m->delivered, $m->reserved, $m->to_buy]);
        $this->assertEquals(10, (float) $this->panel->fresh()->reserved_stock);
        $this->assertEquals(0, (float) $this->wire->fresh()->reserved_stock);
        $this->assertSame([2, 1], [$jo->fresh()->revision, $jo->revisions()->count()]);
        $this->assertEquals(2, (float) $jo->rfqs()->sole()->lines()->sole()->quantity);
    }

    public function test_boq_items_only_come_from_the_general_pricelist(): void
    {
        $this->actingAs($this->owner)->get(route('job-orders.create'))->assertOk()
            ->assertSee('General Pricelist')->assertSee('value="'.e($this->panel->name).'"', false)->assertSee('value="Custom bracket"', false);

        $this->post(route('job-orders.store'), $this->form([['Something else', 1, 'pc']]))->assertSessionHasErrors('lines.0.item');
        $this->assertSame(0, JobOrder::query()->count());

        // Added to the sheet a minute ago: found without waiting.
        $this->onlyInPricelist[] = 'Something else';
        $jo = $this->handedOver([['something  ELSE', 3, 'pc'], [$this->panel, 1]]);
        $this->assertSame(['Something else', $this->panel->name], $jo->lines()->pluck('description')->all(), 'written as in the pricelist');
        $this->assertSame([null, $this->panel->id], $jo->lines()->pluck('item_id')->all());

        // A line the job order already had may stay when it is revised.
        $this->onlyInPricelist = [];
        $this->app->make('cache')->flush();
        $this->actingAs($this->owner)->post(route('job-orders.revise', $jo), ['reason' => 'x', 'lines' => $this->form([['Something else', 4, 'pc'], ['Tape', 1, 'pc']])['lines']])->assertSessionHasErrors('lines.1.item')->assertSessionDoesntHaveErrors('lines.0.item');
    }

    public function test_an_item_added_to_the_item_list_later_is_found_without_anyone_matching_it(): void
    {
        $jo = $this->book($this->handedOver([['Custom bracket', 4, 'pc'], ['Tape', 2, 'pc']]));
        $this->panel->forceFill(['name' => 'Custom Bracket'])->save();
        $this->sealant->forceFill(['name' => 'Tape', 'unit' => 'roll'])->save();
        app(JobOrderService::class)->linkNewItems();

        $this->assertEquals([4, 0], [$this->material($jo, $this->panel)->reserved, $this->material($jo, $this->panel)->to_buy]);
        $this->assertNull($jo->lines()->where('description', 'Tape')->value('item_id'), 'pieces are not rolls');
    }

    public function test_the_secretary_and_the_warehouse_work_from_the_bom_and_never_see_the_boq(): void
    {
        $jo = $this->book($this->handedOver([[$this->panel, 8], ['Custom bracket', 0.25, 'pc']]));
        $this->actingAs($this->owner)->post(route('job-orders.revise', $jo), ['reason' => 'Bigger system', 'lines' => $this->form([[$this->panel, 9]])['lines']])->assertSessionHasNoErrors();

        foreach ([$this->secretary, $this->warehouse] as $user) {
            $this->actingAs($user)->get(route('job-orders.show', $jo))->assertOk()
                ->assertSee('Materials (BOM)')->assertDontSee('BOQ')->assertDontSee('Bigger system')->assertDontSee('Match');
            $this->get(route('job-orders.revise.form', $jo))->assertForbidden();
            $this->get(route('bom.index'))->assertForbidden();
            $this->followingRedirects()->get(route('portal.index'))->assertOk()->assertDontSee('BOQ')->assertDontSee('BOM Check');
        }
        foreach ([$this->owner, $this->user(Role::SLUG_TECHNICAL)] as $user) {
            $this->actingAs($user)->get(route('job-orders.show', $jo))->assertOk()->assertSee('Approved BOQ')->assertSee('Bigger system');
        }

        // Also while it is not active, when there is no stock table to show.
        $jo->update(['status' => JobOrder::STATUS_RETURNED]);
        $this->actingAs($this->secretary)->get(route('job-orders.show', $jo))->assertOk()->assertDontSee('BOQ');
    }

    public function test_the_secretary_and_the_warehouse_never_see_what_an_item_costs(): void
    {
        $jo = $this->book($this->handedOver([[$this->panel, 16]]));
        $rfq = $jo->rfqs()->sole();
        $line = $rfq->lines()->sole();
        $line->update(['list_price' => 7654.32]);

        $this->actingAs($this->secretary)->get(route('rfqs.show', $rfq))->assertOk()->assertDontSee('7654')->assertDontSee('7,654')->assertDontSee('xpected price');
        $this->put(route('rfqs.update', $rfq), ['lines' => [$line->id => ['spec' => 'x', 'list_price' => 1]]])->assertSessionHasNoErrors();
        $this->assertSame('7654.32', $line->fresh()->list_price, 'saving the specs leaves the price alone');
        $this->post(route('rfqs.mark-sent', $rfq));
        $this->post(route('rfqs.reply', $rfq), ['vat_mode' => 'inclusive', 'prices' => [$line->id => ['unit_price' => 1]]])->assertForbidden();
        $this->get(route('rfqs.compare', $jo))->assertForbidden();
        $this->actingAs($this->admin)->post(route('rfqs.reply', $rfq), ['vat_mode' => 'inclusive', 'prices' => [$line->id => ['unit_price' => 8765.43]]])->assertSessionHasNoErrors();
        $this->actingAs($this->secretary)->get(route('rfqs.show', $rfq))->assertOk()->assertSee('Create PO')->assertDontSee('8765')->assertDontSee('8,765');
        $this->get(route('job-orders.show', $jo))->assertOk()->assertDontSee('Compare prices');

        $po = PurchaseOrder::query()->create(['po_number' => 'PO-9', 'job_order_no' => $jo->job_order_no, 'supplier_id' => $this->supplierA->id, 'order_date' => now(), 'status' => 'open', 'created_by' => $this->admin->id]);
        $priced = $po->items()->create(['item_id' => $this->panel->id, 'quantity_ordered' => 2, 'unit_price' => 8765.43]);
        $blank = $po->items()->create(['item_id' => $this->sealant->id, 'quantity_ordered' => 2]);
        foreach ([$this->secretary, $this->warehouse] as $user) {
            foreach (['purchase-orders.show', 'purchase-orders.print'] as $page) {
                $this->actingAs($user)->get(route($page, $po))->assertOk()->assertSee($this->panel->name)->assertDontSee('8,765')->assertDontSee('17,530')->assertDontSee('Unit price')->assertDontSee('TOTAL PO AMOUNT');
            }
            $this->get(route('purchase-orders.create'))->assertOk()->assertDontSee('Unit price (PHP)')->assertDontSee('Total PO amount');
            $this->put(route('purchase-orders.prices', $po), ['prices' => [$blank->id => 5]])->assertForbidden();
        }
        $this->actingAs($this->admin)->get(route('purchase-orders.print', $po))->assertOk()->assertSee('8,765.43')->assertSee('17,530.86');
        $this->put(route('purchase-orders.prices', $po), ['prices' => [$blank->id => 5, $priced->id => 1]])->assertSessionHasNoErrors();
        $this->assertSame(['8765.43', '5.00'], [(string) $priced->fresh()->unit_price, (string) $blank->fresh()->unit_price]);
    }

    public function test_an_ordinary_delivery_cannot_take_stock_set_aside_for_a_job_order(): void
    {
        $this->handedOver([[$this->panel, 8]]);
        $client = Client::query()->create(['name' => 'Walk-in']);
        $this->actingAs($this->warehouse)->post(route('warehouse.deliver.store'), ['batch_key' => 'w', 'clients' => [$client->id], 'qty' => [$client->id => [$this->panel->id => 3]]])->assertSessionHasErrors('qty');
    }

    public function test_numbers_continue_and_warehouse_menu_has_job_orders(): void
    {
        \App\Models\Project::query()->create(['code' => 'ASVI-'.now()->format('y').'-0037', 'name' => 'Old', 'status' => 'ongoing']);
        $this->assertSame('ASVI-'.now()->format('y').'-0038', JobOrder::nextProjectNo());
        $this->actingAs($this->warehouse)->get(route('job-orders.index'))->assertOk()->assertSee('Job Orders');
        $this->expectException(ValidationException::class);
        app(JobOrderService::class)->handOver(JobOrder::query()->create(['job_order_no' => 'J', 'project_no' => 'P', 'owner_id' => $this->owner->id, 'status' => 'cancelled', 'client_name' => 'x']));
    }
}
