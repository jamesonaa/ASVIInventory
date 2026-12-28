<?php

namespace Tests\Feature;

use App\Models\JobOrder;
use App\Models\Role;
use App\Models\User;
use App\Support\Access;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The access checkboxes on an account (Admin Settings, Users). */
class AccountAccessTest extends TestCase
{
    use RefreshDatabase;

    /** Every page behind an access rule, one per area. */
    private const PAGES = [
        'job-orders.index', 'job-orders.create', 'clients.index', 'rfqs.index', 'supplier-contacts.index', 'calendar.index',
        'purchase-orders.index', 'warehouse.dashboard', 'items.index', 'qr.scan', 'categories.index', 'suppliers.index',
        'project-materials.index', 'bom.index', 'transaction-history.index', 'admin.index',
    ];

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoDataSeeder::class);
        $this->admin = User::query()->where('email', 'admin@apollosolar.local')->firstOrFail();
    }

    public function test_without_custom_access_each_role_opens_the_same_pages_as_before(): void
    {
        $expected = [
            Role::SLUG_ADMIN => self::PAGES,
            Role::SLUG_STAFF => ['items.index', 'qr.scan', 'categories.index', 'suppliers.index', 'project-materials.index', 'bom.index', 'transaction-history.index'],
            Role::SLUG_CREW_LEAD => ['items.index', 'qr.scan', 'project-materials.index'],
            Role::SLUG_WAREHOUSE => ['job-orders.index', 'calendar.index', 'purchase-orders.index', 'warehouse.dashboard', 'items.index', 'qr.scan', 'project-materials.index', 'bom.index'],
            Role::SLUG_PROJECT_OWNER => ['job-orders.index', 'job-orders.create', 'clients.index', 'calendar.index'],
            Role::SLUG_SECRETARY => ['job-orders.index', 'clients.index', 'rfqs.index', 'supplier-contacts.index', 'calendar.index', 'purchase-orders.index'],
            Role::SLUG_TECHNICAL => ['job-orders.index', 'clients.index', 'calendar.index'],
        ];
        foreach ($expected as $role => $pages) {
            $this->assertSame($pages, $this->pagesOpenTo($this->account($role)), $role);
        }
    }

    public function test_admin_creates_an_account_with_ticked_access_and_only_that_opens(): void
    {
        $this->actingAs($this->admin)->post(route('admin.users.store'), $this->form(Role::SLUG_TECHNICAL, ['clients', 'bom_check', 'items']))
            ->assertSessionHasNoErrors()->assertRedirect(route('admin.index', ['tab' => 'users']));

        $user = User::query()->where('email', 'new@asvi.test')->firstOrFail();
        $this->assertSame(['clients.index', 'items.index', 'qr.scan', 'bom.index'], $this->pagesOpenTo($user));

        // The menu lists what opens and nothing else.
        $this->actingAs($user)->get(route('portal.index'))->assertOk()
            ->assertSee(route('clients.index'))->assertSee(route('bom.index'))
            ->assertDontSee(route('job-orders.index'))->assertDontSee(route('transaction-history.index'));
        $this->actingAs($this->admin)->get(route('admin.index'))->assertSee('Custom access');
    }

    public function test_access_can_be_changed_later_and_everything_can_be_unticked(): void
    {
        $user = $this->account(Role::SLUG_SECRETARY);
        $this->save($user, Role::SLUG_SECRETARY, []);
        $this->assertSame([], $this->pagesOpenTo($user->fresh()));
        $this->actingAs($user->fresh())->get(route('portal.index'))->assertOk();

        $this->save($user, Role::SLUG_SECRETARY, ['purchase_orders']);
        $this->assertSame(['purchase-orders.index'], $this->pagesOpenTo($user->fresh()));
    }

    public function test_the_usual_boxes_of_a_role_are_not_stored_as_custom(): void
    {
        $user = $this->account(Role::SLUG_SECRETARY);
        $this->save($user, Role::SLUG_SECRETARY, array_reverse(Access::defaultsFor(Role::SLUG_SECRETARY)));
        $this->assertNull($user->fresh()->access);
    }

    public function test_changing_the_role_without_the_boxes_drops_the_custom_access(): void
    {
        $user = $this->account(Role::SLUG_SECRETARY, ['rfqs', 'job_orders.view']);
        $form = $this->form(Role::SLUG_TECHNICAL, [], $user);
        unset($form['access_form'], $form['access']);
        $this->actingAs($this->admin)->put(route('admin.users.update', $user), $form)->assertSessionHasNoErrors();
        $this->assertNull($user->fresh()->access);
    }

    public function test_a_box_that_needs_another_one_brings_it_along(): void
    {
        $user = $this->account(Role::SLUG_TECHNICAL);
        $this->save($user, Role::SLUG_TECHNICAL, ['rfqs', 'items.edit']);
        $this->assertEqualsCanonicalizing(['rfqs', 'job_orders.view', 'items.edit', 'items'], $user->fresh()->access);
    }

    public function test_an_admin_always_has_everything(): void
    {
        $user = $this->account(Role::SLUG_TECHNICAL);
        $this->save($user, Role::SLUG_ADMIN, ['clients']);
        $this->assertNull($user->fresh()->access);
        $this->assertSame(self::PAGES, $this->pagesOpenTo($user->fresh()));
    }

    public function test_only_an_admin_gives_access_and_only_to_known_areas(): void
    {
        $user = $this->account(Role::SLUG_SECRETARY, array_keys(Access::AREAS));
        $this->actingAs($user)->put(route('admin.users.update', $user), $this->form(Role::SLUG_ADMIN, [], $user))->assertForbidden();
        $this->actingAs($user)->get(route('admin.index'))->assertForbidden();
        $this->assertFalse($user->fresh()->isAdmin());

        $this->actingAs($this->admin)->post(route('admin.users.store'), $this->form(Role::SLUG_STAFF, ['admin']))->assertSessionHasErrors('access.0');
    }

    public function test_seeing_all_job_orders_does_not_let_a_person_change_someone_elses(): void
    {
        $owner = $this->account(Role::SLUG_PROJECT_OWNER);
        $other = $this->account(Role::SLUG_PROJECT_OWNER, ['job_orders.create', 'job_orders.view']);
        $jo = JobOrder::query()->create([
            'job_order_no' => 'JO-T-1', 'project_no' => 'ASVI-T-1', 'owner_id' => $owner->id, 'status' => JobOrder::STATUS_HANDED_OVER,
            'client_name' => 'Test Client', 'site_address' => 'Lipa', 'conforme_path' => 'job-orders/x.pdf',
        ]);

        $this->actingAs($other)->get(route('job-orders.show', $jo))->assertOk()->assertDontSee('Revise BOQ')->assertDontSee('Signed CONFORME');
        $this->actingAs($other)->get(route('job-orders.revise.form', $jo))->assertForbidden();
        $this->actingAs($other)->post(route('job-orders.revise', $jo), [])->assertForbidden();
        $this->actingAs($other)->post(route('job-orders.cancel', $jo), ['reason' => 'x'])->assertForbidden();
        $this->actingAs($other)->get(route('job-orders.conforme', $jo))->assertForbidden();

        $jo->update(['status' => JobOrder::STATUS_RETURNED]);
        $this->actingAs($other)->get(route('job-orders.edit', $jo))->assertForbidden();
        $this->actingAs($other)->put(route('job-orders.update', $jo), [])->assertForbidden();
        $this->actingAs($other)->post(route('job-orders.hand-over', $jo))->assertForbidden();
        $this->actingAs($owner)->get(route('job-orders.edit', $jo))->assertOk();
    }

    public function test_booking_without_the_rfq_box_hides_supplier_prices(): void
    {
        $owner = $this->account(Role::SLUG_PROJECT_OWNER);
        $booker = $this->account(Role::SLUG_SECRETARY, ['job_orders.view', 'job_orders.book']);
        $jo = JobOrder::query()->create([
            'job_order_no' => 'JO-T-2', 'project_no' => 'ASVI-T-2', 'owner_id' => $owner->id, 'status' => JobOrder::STATUS_HANDED_OVER,
            'client_name' => 'Test Client', 'site_address' => 'Lipa',
        ]);
        $this->actingAs($booker)->get(route('job-orders.show', $jo))->assertOk()->assertSee('Accept and book')->assertDontSee('Requests for quotation');
        $this->actingAs($booker)->get(route('rfqs.index'))->assertForbidden();
    }

    /** @return list<string> */
    private function pagesOpenTo(User $user): array
    {
        return array_values(array_filter(self::PAGES, function (string $page) use ($user): bool {
            $status = $this->actingAs($user->fresh())->get(route($page))->getStatusCode();
            $this->assertContains($status, [200, 403], $page);

            return $status === 200;
        }));
    }

    private function account(string $role, ?array $access = null): User
    {
        $user = User::query()->create([
            'role_id' => Role::query()->where('slug', $role)->value('id'), 'name' => 'Test '.$role,
            'email' => fake()->unique()->userName().'@asvi.test', 'password' => 'Temp-pass-1', 'is_active' => true,
        ]);
        if ($access !== null) {
            $user->forceFill(['access' => $access])->save();
        }

        return $user;
    }

    private function save(User $user, string $role, array $access): void
    {
        $this->actingAs($this->admin)->put(route('admin.users.update', $user), $this->form($role, $access, $user))->assertSessionHasNoErrors()->assertSessionHas('success');
    }

    private function form(string $role, array $access, ?User $user = null): array
    {
        return [
            'name' => $user->name ?? 'New Person', 'email' => $user->email ?? 'new@asvi.test', 'is_active' => '1',
            'role_id' => Role::query()->where('slug', $role)->value('id'), 'access_form' => '1', 'access' => $access,
        ] + ($user ? [] : ['password' => 'Temp-pass-1', 'password_confirmation' => 'Temp-pass-1']);
    }
}
