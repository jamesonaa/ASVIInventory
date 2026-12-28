<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Item;
use App\Models\JobOrder;
use App\Models\Role;
use App\Models\User;
use App\Services\Ledger\LedgerSource;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/** Several people using the app at once: each sees only their own work, and nobody blocks anybody. */
class ManyUsersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoDataSeeder::class);
        // The kept copy of the General Pricelist, which a BOQ takes its items from.
        Cache::forever('pricelist:v2', ['at' => now()->toIso8601String(), 'rows' => [], 'products' => [['title' => Item::query()->value('name'), 'about' => '', 'unit' => null]]]);
        Storage::fake('local');
    }

    public function test_the_menu_lists_only_what_the_account_opens_for_every_role(): void
    {
        $locked = [
            Role::SLUG_STAFF => ['admin.index', 'warehouse.dashboard', 'purchase-orders.index', 'job-orders.index', 'rfqs.index', 'clients.index'],
            Role::SLUG_CREW_LEAD => ['admin.index', 'transaction-history.index', 'bom.index', 'purchase-orders.index', 'rfqs.index'],
            Role::SLUG_PROJECT_OWNER => ['admin.index', 'dashboard.inventory', 'items.index', 'rfqs.index', 'purchase-orders.index'],
            Role::SLUG_SECRETARY => ['admin.index', 'dashboard.inventory', 'items.index', 'warehouse.dashboard'],
            Role::SLUG_TECHNICAL => ['admin.index', 'dashboard.inventory', 'items.index', 'rfqs.index', 'purchase-orders.index'],
        ];
        foreach ($locked as $role => $routes) {
            $page = $this->actingAs($this->account($role))->get(route('portal.index'))->assertOk()->assertDontSee('bi-lock-fill');
            foreach ($routes as $route) {
                $page->assertDontSee('href="'.route($route).'"', false);
            }
        }
        $this->actingAs($this->account(Role::SLUG_CREW_LEAD))->get(route('portal.index'))->assertSee('href="'.route('dashboard').'"', false);
    }

    public function test_stock_totals_and_the_calendar_need_their_own_access(): void
    {
        // The stock figures are the dashboard of accounts that only have the inventory, and a page of their own for the others.
        $this->actingAs($this->account(Role::SLUG_ADMIN))->get(route('dashboard'))->assertOk()->assertDontSee('Total Items')->assertSee('Operations Calendar')->assertSee(route('dashboard.inventory'));
        $this->get(route('dashboard.inventory'))->assertOk()->assertSee('Total Items')->assertSee('Stock Overview')->assertDontSee('Operations Calendar');
        $this->actingAs($this->account(Role::SLUG_STAFF))->get(route('dashboard'))->assertOk()->assertSee('Total Items')->assertDontSee('Operations Calendar')->assertDontSee('Stock Overview');
        $this->actingAs($this->account(Role::SLUG_STAFF, ['items', 'calendar']))->get(route('dashboard'))->assertOk()->assertSee('Total Items')->assertSee('Operations Calendar');
        foreach ([Role::SLUG_PROJECT_OWNER, Role::SLUG_SECRETARY, Role::SLUG_TECHNICAL] as $role) {
            $this->actingAs($this->account($role))->get(route('dashboard'))->assertOk()->assertDontSee('Total Items')->assertDontSee('Stock Volume')->assertSee('Operations Calendar');
            $this->get(route('dashboard.inventory'))->assertForbidden();
        }

        // Nothing for a dashboard: they go to what they do have.
        $this->actingAs($this->account(Role::SLUG_SECRETARY, ['calendar']))->get(route('dashboard'))->assertRedirect(route('calendar.index'));
        $this->actingAs($this->account(Role::SLUG_SECRETARY, ['clients']))->get(route('dashboard'))->assertRedirect(route('portal.index'));
    }

    public function test_the_calendar_shows_each_account_only_its_own_kind_of_work(): void
    {
        $owner = $this->account(Role::SLUG_PROJECT_OWNER);
        $jobOrder = JobOrder::query()->create([
            'job_order_no' => 'JO-CAL-1', 'project_no' => 'P-CAL-1', 'owner_id' => $owner->id, 'status' => JobOrder::STATUS_HANDED_OVER, 'client_name' => 'Client A',
        ]);
        foreach ([
            [ActivityLog::JOB_HANDED_OVER, 'job_order', $jobOrder->id, 'EV-JOB'],
            [ActivityLog::RFQ_SENT, 'rfq', 1, 'EV-RFQ'],
            [ActivityLog::PO_ISSUED, 'purchase_order', 1, 'EV-PO'],
            [ActivityLog::PO_RECEIVED, 'po_receipt', 1, 'EV-RECEIVED'],
            [ActivityLog::DELIVERY_DISPATCHED, 'delivery', 1, 'EV-DELIVERY'],
            [ActivityLog::BOM_CHECKED, 'bom_import', 1, 'EV-BOM'],
        ] as [$kind, $type, $id, $title]) {
            ActivityLog::query()->create(['kind' => $kind, 'subject_type' => $type, 'subject_id' => $id, 'title' => $title, 'happened_at' => now()]);
        }

        $sees = [
            [$this->account(Role::SLUG_ADMIN), ['EV-JOB', 'EV-RFQ', 'EV-PO', 'EV-RECEIVED', 'EV-DELIVERY', 'EV-BOM']],
            [$owner, ['EV-JOB', 'EV-DELIVERY']],
            [$this->account(Role::SLUG_PROJECT_OWNER), ['EV-DELIVERY']],
            [$this->account(Role::SLUG_TECHNICAL), ['EV-JOB', 'EV-DELIVERY']],
            [$this->account(Role::SLUG_SECRETARY), ['EV-JOB', 'EV-RFQ', 'EV-PO', 'EV-RECEIVED', 'EV-DELIVERY']],
            [$this->account(Role::SLUG_WAREHOUSE), ['EV-PO', 'EV-RECEIVED', 'EV-DELIVERY']], // the job order is not booked yet
        ];
        foreach ($sees as [$user, $titles]) {
            $page = $this->actingAs($user)->get(route('calendar.index'))->assertOk();
            foreach (['EV-JOB', 'EV-RFQ', 'EV-PO', 'EV-RECEIVED', 'EV-DELIVERY', 'EV-BOM'] as $title) {
                in_array($title, $titles, true) ? $page->assertSee($title) : $page->assertDontSee($title);
            }
        }
        $this->actingAs($owner)->get(route('calendar.index'))->assertDontSee('data-ocal-filter="po"', false)->assertDontSee('data-ocal-filter="bom"', false)->assertSee('data-ocal-filter="job"', false);
    }

    public function test_two_people_with_the_same_offered_number_both_save(): void
    {
        [$a, $b] = [$this->account(Role::SLUG_PROJECT_OWNER), $this->account(Role::SLUG_PROJECT_OWNER)];
        $offered = ['job_order_no' => JobOrder::nextJobOrderNo(), 'project_no' => JobOrder::nextProjectNo()];
        $form = $offered + ['offered' => $offered, 'client_name' => 'Client', 'site_address' => 'Lipa', 'lines' => [['item' => Item::query()->value('name'), 'qty' => 1]]];

        $this->actingAs($a)->post(route('job-orders.store'), $form)->assertSessionHasNoErrors();
        $this->actingAs($b)->post(route('job-orders.store'), $form)->assertSessionHasNoErrors()->assertSessionHas('info');

        $first = JobOrder::query()->where('owner_id', $a->id)->sole();
        $second = JobOrder::query()->where('owner_id', $b->id)->sole();
        $this->assertSame($offered['job_order_no'], $first->job_order_no);
        $this->assertNotSame($first->job_order_no, $second->job_order_no);
        $this->assertNotSame($first->project_no, $second->project_no);

        // A number somebody typed is never changed for them.
        $typed = ['job_order_no' => $first->job_order_no, 'project_no' => 'QUOTE-9'] + $form;
        $typed['offered']['job_order_no'] = 'JO-OTHER';
        $this->actingAs($b)->post(route('job-orders.store'), $typed)->assertSessionHasErrors('job_order_no');
    }

    public function test_a_number_taken_between_the_check_and_the_save_gives_the_form_back(): void
    {
        $owner = $this->account(Role::SLUG_PROJECT_OWNER);
        JobOrder::creating(function (JobOrder $jo): void {
            DB::table('job_orders')->insertOrIgnore(['job_order_no' => $jo->job_order_no, 'project_no' => 'P-OTHER', 'owner_id' => $jo->owner_id, 'status' => 'draft', 'client_name' => 'Faster', 'created_at' => now(), 'updated_at' => now()]);
        });
        $this->actingAs($owner)->from(route('job-orders.create'))->post(route('job-orders.store'), [
            'job_order_no' => 'JO-TYPED', 'project_no' => 'P-TYPED', 'client_name' => 'Client', 'site_address' => 'Lipa',
            'lines' => [['item' => Item::query()->value('name'), 'qty' => 1]],
        ])->assertRedirect(route('job-orders.create'))->assertSessionHas('error')->assertSessionHasInput('client_name', 'Client');
    }

    public function test_the_sheet_sync_does_not_keep_the_page_waiting(): void
    {
        config(['google_sheets.auto_sync_on_open' => true]);
        $this->app->instance(LedgerSource::class, new class implements LedgerSource
        {
            public function fetch(): array
            {
                throw new RuntimeException('offline');
            }
        });
        $page = $this->actingAs($this->account(Role::SLUG_ADMIN))->get(route('dashboard'))->assertOk();
        // The browser knows the page is complete before the sync starts.
        $this->assertSame((string) strlen($page->getContent()), $page->headers->get('Content-Length'));
        $this->assertSame('close', $page->headers->get('Connection'));
    }

    private function account(string $role, ?array $access = null): User
    {
        return User::factory()->create(['role_id' => Role::query()->where('slug', $role)->value('id'), 'is_active' => true, 'access' => $access]);
    }
}
