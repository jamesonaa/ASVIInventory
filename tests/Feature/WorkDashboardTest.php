<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\JobOrder;
use App\Models\PurchaseOrder;
use App\Models\Rfq;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The Dashboard shows each account its own work, by access area. */
class WorkDashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Item $item;

    /** @var list<Supplier> */
    private array $suppliers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoDataSeeder::class);
        $this->owner = $this->account(Role::SLUG_PROJECT_OWNER);
        $this->item = Item::query()->firstOrFail();
        $this->suppliers = Supplier::query()->take(2)->get()->all();
        PurchaseOrder::query()->update(['status' => PurchaseOrder::STATUS_RECEIVED]);
    }

    public function test_a_project_owner_sees_only_their_own_job_orders(): void
    {
        $this->jobOrder('JO-RET', JobOrder::STATUS_RETURNED, ['return_reason' => 'No CONFORME page 2', 'returned_at' => now()]);
        $this->jobOrder('JO-DRAFT', JobOrder::STATUS_DRAFT);
        $this->jobOrder('JO-WAIT', JobOrder::STATUS_HANDED_OVER);
        $this->jobOrder('JO-OTHERS', JobOrder::STATUS_HANDED_OVER, ['owner_id' => $this->account(Role::SLUG_PROJECT_OWNER)->id]);

        $page = $this->dashboard($this->owner)->assertSee('No CONFORME page 2')->assertDontSee('JO-OTHERS')->assertSee('New job order');
        $this->assertSame(['Returned to you' => 1, 'Drafts' => 1, 'With the secretary' => 1, 'Active projects' => 1, 'Due in 14 days' => 0, 'Past target date' => 0], $this->counts($page));
        $this->assertSame(['Fix', 'Finish'], $page->viewData('actions')->pluck('do')->all());
        $this->assertSame(['JO-WAIT'], $page->viewData('upcoming')->pluck('job_order_no')->all());
    }

    public function test_the_secretary_sees_bookings_rfqs_and_orders_to_follow_up(): void
    {
        $this->rfq('RFQ-EARLY', $this->jobOrder('JO-NEW', JobOrder::STATUS_HANDED_OVER), Rfq::STATUS_DRAFT); // sent only after booking
        $jo = $this->jobOrder('JO-1', JobOrder::STATUS_BOOKED);
        $this->rfq('RFQ-SEND', $jo, Rfq::STATUS_DRAFT);
        $this->rfq('RFQ-LATE', $jo, Rfq::STATUS_SENT, ['reply_by' => today()->subDay()]);
        $this->rfq('RFQ-TODAY', $jo, Rfq::STATUS_SENT, ['reply_by' => today()]);
        $this->rfq('RFQ-DEAD', $this->jobOrder('JO-DEAD', JobOrder::STATUS_CANCELLED), Rfq::STATUS_DRAFT);
        $this->po('PO-LATE', ['expected_date' => today()->subDays(2)]);
        $this->po('PO-FINE', ['expected_date' => today()]);
        $this->jobOrder('JO-DRAFT', JobOrder::STATUS_DRAFT);

        $page = $this->dashboard($this->account(Role::SLUG_SECRETARY))->assertDontSee('RFQ-DEAD')->assertDontSee('RFQ-EARLY')->assertDontSee('JO-DRAFT')->assertDontSee('New job order');
        $this->assertSame(['To book' => 1, 'RFQs to send' => 1, 'Waiting for suppliers' => 2, 'Quoted, no PO yet' => 0, 'POs on the way' => 2, 'Active projects' => 2], $this->counts($page));
        $this->assertSame(['Book', 'Follow up', 'Follow up', 'Send'], $page->viewData('actions')->pluck('do')->all(), 'new job orders first, then late ones');
        $page->assertSee('1 new job order to book')->assertSee('Book now');
        $page->assertSee('1 past the reply-by date')->assertSee('1 past the delivery date');
    }

    public function test_a_quotation_waits_until_its_items_are_ordered_from_anyone(): void
    {
        $secretary = $this->account(Role::SLUG_SECRETARY);
        $jo = $this->jobOrder('JO-1', JobOrder::STATUS_BOOKED);
        $this->rfq('RFQ-A', $jo, Rfq::STATUS_REPLIED);
        $this->rfq('RFQ-B', $jo, Rfq::STATUS_REPLIED, ['supplier_id' => $this->suppliers[1]->id]);
        $this->assertSame(2, $this->counts($this->dashboard($secretary))['Quoted, no PO yet']);

        $po = $this->po('PO-1', ['job_order_no' => 'JO-1']);
        $this->assertSame(0, $this->counts($this->dashboard($secretary))['Quoted, no PO yet']);

        $po->update(['status' => PurchaseOrder::STATUS_CANCELLED]);
        $this->assertSame(2, $this->counts($this->dashboard($secretary))['Quoted, no PO yet']);
    }

    public function test_technical_follows_project_dates_and_sees_nothing_about_buying(): void
    {
        $this->jobOrder('JO-NONE', JobOrder::STATUS_BOOKED);
        $this->jobOrder('JO-SOON', JobOrder::STATUS_BOOKED, ['target_date' => today()->addDays(14)]);
        $late = $this->jobOrder('JO-LATE', JobOrder::STATUS_BOOKED, ['target_date' => today()->subDay()]);
        $done = $this->jobOrder('JO-DONE', JobOrder::STATUS_BOOKED, ['target_date' => today()->subDay()]);
        $done->lines()->update(['quantity_delivered' => 5]);
        $this->rfq('RFQ-1', $late, Rfq::STATUS_DRAFT);

        $page = $this->dashboard($this->account(Role::SLUG_TECHNICAL))->assertDontSee('RFQ-1')->assertDontSee('Needs your action');
        $this->assertSame(['Active projects' => 3, 'Due in 14 days' => 1, 'Past target date' => 1], $this->counts($page));
        $this->assertSame(['JO-LATE', 'JO-SOON', 'JO-NONE'], $page->viewData('upcoming')->pluck('job_order_no')->all());
    }

    public function test_the_ticked_boxes_decide_the_parts_not_the_role(): void
    {
        $this->rfq('RFQ-1', $this->jobOrder('JO-1', JobOrder::STATUS_HANDED_OVER), Rfq::STATUS_DRAFT);
        $page = $this->dashboard($this->account(Role::SLUG_SECRETARY, ['purchase_orders']))->assertDontSee('RFQ-1')->assertDontSee('JO-1')->assertDontSee('Operations Calendar');
        $this->assertSame(['POs on the way'], array_keys($this->counts($page)));

        $page = $this->dashboard($this->account(Role::SLUG_WAREHOUSE, ['warehouse']));
        $this->assertSame(['POs on the way', 'Deliveries to dispatch', 'Active projects', 'Due in 14 days', 'Past target date'], array_keys($this->counts($page)));
    }

    private function dashboard(User $user)
    {
        return $this->actingAs($user)->get(route('dashboard'))->assertOk();
    }

    /** @return array<string, int> */
    private function counts($page): array
    {
        return array_column($page->viewData('tiles'), 'count', 'label');
    }

    private function jobOrder(string $no, string $status, array $extra = []): JobOrder
    {
        $jo = JobOrder::query()->create($extra + [
            'job_order_no' => $no, 'project_no' => 'P-'.$no, 'owner_id' => $this->owner->id, 'status' => $status, 'client_name' => 'Client '.$no, 'site_address' => 'Lipa',
        ]);
        $jo->lines()->create(['position' => 1, 'item_id' => $this->item->id, 'description' => 'Item', 'unit' => 'pc', 'quantity' => 5, 'quantity_needed' => 5]);

        return $jo;
    }

    private function rfq(string $no, JobOrder $jo, string $status, array $extra = []): Rfq
    {
        $rfq = $jo->rfqs()->create($extra + ['rfq_no' => $no, 'supplier_id' => $this->suppliers[0]->id, 'status' => $status, 'reply_by' => today()->addDays(3)]);
        $rfq->lines()->create(['line_key' => 'item-'.$this->item->id, 'item_id' => $this->item->id, 'description' => 'Item', 'quantity' => 5, 'unit' => 'pc']);

        return $rfq;
    }

    private function po(string $no, array $extra = []): PurchaseOrder
    {
        $po = PurchaseOrder::query()->create($extra + ['po_number' => $no, 'supplier_id' => $this->suppliers[0]->id, 'order_date' => today(), 'status' => PurchaseOrder::STATUS_OPEN, 'created_by' => $this->owner->id]);
        $po->items()->create(['item_id' => $this->item->id, 'quantity_ordered' => 5]);

        return $po;
    }

    private function account(string $role, ?array $access = null): User
    {
        return User::factory()->create(['role_id' => Role::query()->where('slug', $role)->value('id'), 'is_active' => true, 'access' => $access]);
    }
}
