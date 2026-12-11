<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\MaterialRequest;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MaterialRequestAndReturnsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // These tests cover the Material Request and Physical Count modules, which are hidden by
        // default (config/inventory.php "modules"); switch them on to keep testing their rules.
        config(['inventory.modules.material_requests' => true, 'inventory.modules.physical_count' => true]);
        $this->seed(DemoDataSeeder::class);
    }

    public function test_crew_lead_can_create_shortage_request_and_admin_approve_reserves_up_to_available(): void
    {
        $admin = User::query()->where('email', 'admin@apollosolar.local')->firstOrFail();
        $crewLead = User::query()->where('email', 'crewlead@apollosolar.local')->firstOrFail();
        $project = Project::query()->firstOrFail();
        $panel = Item::query()->where('sku', 'ASVI-PNL-0001')->firstOrFail(); // 64 on hand
        $shortPanel = Item::query()->where('sku', 'ASVI-PNL-0002')->firstOrFail(); // 12 on hand

        // Request exceeding available stock (shortage) is allowed
        $response = $this->actingAs($crewLead)->post(route('material-requests.store'), [
            'project_id' => $project->id,
            'needed_date' => now()->addDays(2)->toDateString(),
            'crew_lead_id' => $crewLead->id,
            'notes' => 'Phase 1 array',
            'lines' => [
                ['item_id' => $panel->id, 'quantity' => 10],
                ['item_id' => $shortPanel->id, 'quantity' => 20], // Short by 8
            ],
        ]);

        $mr = MaterialRequest::query()->latest('id')->firstOrFail();
        $response->assertRedirect(route('material-requests.show', $mr));
        $this->assertMatchesRegularExpression('/^MR-\d{8}-[A-Z0-9]{6}$/', $mr->request_number);
        $this->assertSame(MaterialRequest::STATUS_PENDING, $mr->status);

        $this->actingAs($crewLead)->get(route('material-requests.show', $mr))
            ->assertStatus(200)
            ->assertSee('Short');

        // Admin approves -> reserves 10 of panel and 12 (up to available) of shortPanel
        $this->actingAs($admin)->post(route('material-requests.approve', $mr))
            ->assertRedirect(route('material-requests.show', $mr));

        $this->assertSame(MaterialRequest::STATUS_APPROVED, $mr->fresh()->status);
        $this->assertSame('10.00', $panel->fresh()->reserved_stock);
        $this->assertSame('12.00', $shortPanel->fresh()->reserved_stock);
    }

    public function test_reject_requires_reason_and_releases_reservation_and_cancel_releases_reservation(): void
    {
        $admin = User::query()->where('email', 'admin@apollosolar.local')->firstOrFail();
        $crewLead = User::query()->where('email', 'crewlead@apollosolar.local')->firstOrFail();
        $project = Project::query()->firstOrFail();
        $panel = Item::query()->where('sku', 'ASVI-PNL-0001')->firstOrFail();

        $this->actingAs($crewLead)->post(route('material-requests.store'), [
            'project_id' => $project->id,
            'needed_date' => now()->addDay()->toDateString(),
            'lines' => [
                ['item_id' => $panel->id, 'quantity' => 15],
            ],
        ]);
        $mr1 = MaterialRequest::query()->latest('id')->firstOrFail();
        $this->actingAs($admin)->post(route('material-requests.approve', $mr1));
        $this->assertSame('15.00', $panel->fresh()->reserved_stock);

        // Reject requires reason
        $this->actingAs($admin)
            ->post(route('material-requests.reject', $mr1), ['rejection_reason' => ''])
            ->assertSessionHasErrors('rejection_reason');

        // Reject releases reservation
        $this->actingAs($admin)
            ->post(route('material-requests.reject', $mr1), ['rejection_reason' => 'Project rescheduled'])
            ->assertRedirect(route('material-requests.show', $mr1));

        $this->assertSame(MaterialRequest::STATUS_REJECTED, $mr1->fresh()->status);
        $this->assertSame('0.00', $panel->fresh()->reserved_stock);

        // Pending cancel by requester
        $this->actingAs($crewLead)->post(route('material-requests.store'), [
            'project_id' => $project->id,
            'needed_date' => now()->addDay()->toDateString(),
            'lines' => [
                ['item_id' => $panel->id, 'quantity' => 8],
            ],
        ]);
        $mr2 = MaterialRequest::query()->latest('id')->firstOrFail();

        $this->actingAs($crewLead)->post(route('material-requests.cancel', $mr2))
            ->assertRedirect(route('material-requests.show', $mr2));
        $this->assertSame(MaterialRequest::STATUS_CANCELLED, $mr2->fresh()->status);
    }

    public function test_crew_lead_scoping_and_staff_read_only_on_material_requests(): void
    {
        $admin = User::query()->where('email', 'admin@apollosolar.local')->firstOrFail();
        $staff = User::query()->where('email', 'staff@apollosolar.local')->firstOrFail();
        $crewLead1 = User::query()->where('email', 'crewlead@apollosolar.local')->firstOrFail();
        $crewLeadRole = Role::query()->where('slug', Role::SLUG_CREW_LEAD)->firstOrFail();
        $crewLead2 = User::factory()->create(['role_id' => $crewLeadRole->id]);
        $project = Project::query()->firstOrFail();
        $panel = Item::query()->where('sku', 'ASVI-PNL-0001')->firstOrFail();

        $this->actingAs($crewLead1)->post(route('material-requests.store'), [
            'project_id' => $project->id,
            'needed_date' => now()->addDay()->toDateString(),
            'lines' => [
                ['item_id' => $panel->id, 'quantity' => 5],
            ],
        ]);
        $mr1 = MaterialRequest::query()->latest('id')->firstOrFail();

        // Another Crew Lead cannot see mr1 in list or view it (403)
        $crew2Index = $this->actingAs($crewLead2)->get(route('material-requests.index'));
        $crew2Index->assertStatus(200);
        $this->assertFalse($crew2Index->viewData('requests')->contains('id', $mr1->id));
        $this->actingAs($crewLead2)->get(route('material-requests.index'))
            ->assertStatus(200)
            ->assertDontSee($mr1->request_number);
        $this->actingAs($crewLead2)->get(route('material-requests.show', $mr1))
            ->assertStatus(403);

        // Staff can view index and show read-only, gets 403 on create/approve/reject/cancel
        $this->actingAs($staff)->get(route('material-requests.index'))
            ->assertStatus(200)
            ->assertSee($mr1->request_number)
            ->assertDontSee('Review &amp; Submit', false);
        $this->actingAs($staff)->get(route('material-requests.show', $mr1))->assertStatus(200);
        $this->actingAs($staff)->post(route('material-requests.store'), [])->assertStatus(403);
        $this->actingAs($staff)->post(route('material-requests.approve', $mr1))->assertStatus(403);
        $this->actingAs($staff)->post(route('material-requests.reject', $mr1), ['rejection_reason' => 'No'])->assertStatus(403);
        $this->actingAs($staff)->post(route('material-requests.cancel', $mr1))->assertStatus(403);

        // Admin can see all
        $this->actingAs($admin)->get(route('material-requests.index'))
            ->assertStatus(200)
            ->assertSee($mr1->request_number);
    }

    public function test_admin_material_request_no_longer_auto_approves_and_allows_past_needed_date_while_crew_lead_cannot_backdate(): void
    {
        $admin = User::query()->where('email', 'admin@apollosolar.local')->firstOrFail();
        $crewLead = User::query()->where('email', 'crewlead@apollosolar.local')->firstOrFail();
        $project = Project::query()->firstOrFail();
        $panel = Item::query()->where('sku', 'ASVI-PNL-0001')->firstOrFail();

        // Crew Lead cannot use past needed_date
        $this->actingAs($crewLead)->post(route('material-requests.store'), [
            'project_id' => $project->id,
            'needed_date' => now()->subDays(3)->toDateString(),
            'lines' => [
                ['item_id' => $panel->id, 'quantity' => 5],
            ],
        ])->assertSessionHasErrors('needed_date');

        // Admin can use past needed_date, but request starts Pending and does NOT reserve stock until explicit approval
        $pastDate = now()->subDays(3)->toDateString();
        $this->actingAs($admin)->post(route('material-requests.store'), [
            'project_id' => $project->id,
            'needed_date' => $pastDate,
            'lines' => [
                ['item_id' => $panel->id, 'quantity' => 10],
            ],
        ])->assertRedirect();

        $mr = MaterialRequest::query()->latest('id')->firstOrFail();
        $this->assertSame(MaterialRequest::STATUS_PENDING, $mr->status);
        $this->assertFalse((bool) $mr->auto_approved);
        $this->assertSame($admin->id, $mr->requested_by);
        $this->assertNull($mr->approved_by);
        $this->assertSame('0.00', $panel->fresh()->reserved_stock);

        // Explicit Admin approval reserves stock
        $this->actingAs($admin)->post(route('material-requests.approve', $mr))
            ->assertRedirect(route('material-requests.show', $mr));

        $this->assertSame(MaterialRequest::STATUS_APPROVED, $mr->fresh()->status);
        $this->assertSame($admin->id, $mr->fresh()->approved_by);
        $this->assertFalse((bool) $mr->fresh()->auto_approved);
        $this->assertSame('10.00', $panel->fresh()->reserved_stock);
    }
}
