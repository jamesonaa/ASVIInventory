<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\Delivery;
use App\Models\Item;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderReceipt;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CalendarActivityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoDataSeeder::class);
    }

    private function user(string $role): User
    {
        return User::factory()->create(['name' => ucfirst($role).' Person', 'role_id' => Role::query()->where('slug', $role)->value('id'), 'is_active' => true]);
    }

    private function po(User $by): PurchaseOrder
    {
        return DB::transaction(function () use ($by) {
            $po = PurchaseOrder::query()->create([
                'po_number' => 'PO-CAL-1', 'supplier_id' => Supplier::query()->value('id'), 'order_date' => now()->toDateString(),
                'expected_date' => now()->addDays(5)->toDateString(), 'status' => PurchaseOrder::STATUS_OPEN, 'created_by' => $by->id,
            ]);
            $po->items()->create(['item_id' => Item::query()->value('id'), 'quantity_ordered' => 10]);

            return $po;
        });
    }

    public function test_po_issued_received_and_cancelled_are_logged_with_who_did_it(): void
    {
        $wh = $this->user('warehouse');
        $po = $this->po($wh);

        $issued = ActivityLog::query()->where('kind', ActivityLog::PO_ISSUED)->firstOrFail();
        $this->assertSame('PO PO-CAL-1 issued', $issued->title);
        $this->assertSame($wh->id, $issued->user_id);
        $this->assertStringContainsString('1 item', $issued->details);
        $this->assertSame(route('purchase-orders.show', $po), $issued->url());

        DB::transaction(function () use ($po, $wh): void {
            $receipt = PurchaseOrderReceipt::query()->create([
                'purchase_order_id' => $po->id, 'received_by' => $wh->id, 'received_date' => now()->toDateString(), 'supplier_dr_no' => 'DR-77', 'idempotency_key' => 'cal-1',
            ]);
            $line = $po->items()->first();
            $receipt->lines()->create(['purchase_order_item_id' => $line->id, 'item_id' => $line->item_id, 'quantity' => 4]);
            $line->update(['quantity_received' => 4]);
            $po->refreshStatus();
        });
        $received = ActivityLog::query()->where('kind', ActivityLog::PO_RECEIVED)->firstOrFail();
        $this->assertSame('PO PO-CAL-1 partly received', $received->title);
        $this->assertStringContainsString('DR DR-77', $received->details);
        $this->assertSame($wh->id, $received->user_id);

        $admin = $this->user('admin');
        $this->actingAs($admin);
        $po->update(['status' => PurchaseOrder::STATUS_CANCELLED]);
        $cancelled = ActivityLog::query()->where('kind', ActivityLog::PO_CANCELLED)->firstOrFail();
        $this->assertSame($admin->id, $cancelled->user_id);
    }

    public function test_delivery_steps_are_logged(): void
    {
        $wh = $this->user('warehouse');
        $this->actingAs($wh);
        $client = Client::query()->create(['name' => 'Marawoy School']);
        $d = Delivery::query()->create(['delivery_no' => 'DLV-T-1', 'batch_key' => 'cal-b', 'client_id' => $client->id, 'status' => Delivery::STATUS_PENDING, 'created_by' => $wh->id]);
        $d->forceFill(['dispatch_date' => now()->addDay()->toDateString(), 'dispatch_time' => '08:30', 'driver' => 'Pedro', 'status' => Delivery::STATUS_SCHEDULED])->save();
        $d->forceFill(['status' => Delivery::STATUS_DISPATCHED, 'dispatched_by' => $wh->id, 'dispatched_at' => now()])->save();

        $kinds = ActivityLog::query()->orderBy('id')->pluck('kind')->all();
        $this->assertSame([ActivityLog::DELIVERY_CREATED, ActivityLog::DELIVERY_SCHEDULED, ActivityLog::DELIVERY_DISPATCHED], $kinds);
        $scheduled = ActivityLog::query()->where('kind', ActivityLog::DELIVERY_SCHEDULED)->first();
        $this->assertStringContainsString('8:30 AM', $scheduled->details);
        $this->assertStringContainsString('Marawoy School', $scheduled->details);
        $this->assertSame($wh->id, $scheduled->user_id);
    }

    public function test_calendar_page_shows_activity_for_admin_and_warehouse_only(): void
    {
        $wh = $this->user('warehouse');
        $this->po($wh);

        foreach ([$wh, $this->user('admin')] as $user) {
            $this->actingAs($user)->get(route('calendar.index'))->assertOk()
                ->assertSee('PO PO-CAL-1 issued')->assertSee('PO issued / cancelled')->assertSee('Warehouse Person')
                ->assertSee('data-ocal-filter="po"', false);
        }
        $this->actingAs($this->user('admin'))->get(route('dashboard'))->assertOk()->assertSee('PO PO-CAL-1 issued');
        $this->actingAs($this->user('crew_lead'))->get(route('calendar.index'))->assertForbidden();

        // Another month: not shown.
        $this->actingAs($wh)->get(route('calendar.index', ['month' => now()->addMonths(2)->format('Y-m')]))->assertOk()->assertDontSee('PO PO-CAL-1 issued');
    }

    public function test_backfill_adds_missing_entries_once(): void
    {
        $po = $this->po($this->user('admin'));
        ActivityLog::query()->delete();

        $this->artisan('asvi:backfill-activity')->expectsOutputToContain('Added 1 calendar entry')->assertSuccessful();
        $this->assertSame('PO PO-CAL-1 issued', ActivityLog::query()->value('title'));
        $this->artisan('asvi:backfill-activity')->expectsOutputToContain('Added 0 calendar entries')->assertSuccessful();
        $this->assertSame($po->created_at->toDateTimeString(), ActivityLog::query()->first()->happened_at->toDateTimeString());
    }
}
