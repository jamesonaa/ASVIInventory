<?php

namespace Tests\Feature;

use App\Http\Controllers\PortalController;
use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthAndRbacTest extends TestCase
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

    public function test_guests_are_redirected_to_login_on_protected_routes(): void
    {
        $this->get(route('portal.index'))->assertRedirect(route('login'));
        $this->get(route('account.password.edit'))->assertRedirect(route('login'));
        $this->get('/coming-soon/dashboard')->assertRedirect(route('login'));
        $this->get('/coming-soon/admin-settings')->assertRedirect(route('login'));
    }

    public function test_seeded_users_can_login_for_each_role_and_logout(): void
    {
        $accounts = [
            ['email' => 'admin@apollosolar.local', 'password' => 'Admin@ASVI2026!', 'role' => 'Admin'],
            ['email' => 'staff@apollosolar.local', 'password' => 'Staff@ASVI2026!', 'role' => 'Staff'],
            ['email' => 'crewlead@apollosolar.local', 'password' => 'Crew@ASVI2026!', 'role' => 'Crew Lead'],
        ];

        foreach ($accounts as $account) {
            $response = $this->post(route('login.attempt'), [
                'email' => $account['email'],
                'password' => $account['password'],
                'remember' => '1',
            ]);

            $response->assertRedirect(route('portal.index'));
            $this->assertAuthenticated();

            $portalResponse = $this->get(route('portal.index'));
            $portalResponse->assertStatus(200);
            $portalResponse->assertSee($account['role']);

            $this->post(route('logout'))->assertRedirect(route('login'));
            $this->assertGuest();
        }
    }

    public function test_inactive_user_is_blocked_from_logging_in_and_from_active_session(): void
    {
        $staff = User::query()->where('email', 'staff@apollosolar.local')->firstOrFail();
        $staff->update(['is_active' => false]);

        $response = $this->post(route('login.attempt'), [
            'email' => $staff->email,
            'password' => 'Staff@ASVI2026!',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->actingAs($staff)
            ->get(route('portal.index'))
            ->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_all_roles_see_all_eight_modules_with_restricted_badges_where_applicable(): void
    {
        // Calendar has no Home card: the same calendar is on the Dashboard.
        $allModuleTitles = array_diff(array_column(PortalController::modules(), 'title'), ['Calendar']);

        $admin = User::query()->where('email', 'admin@apollosolar.local')->firstOrFail();
        $adminPortal = $this->actingAs($admin)->get(route('portal.index'));
        $adminPortal->assertStatus(200);
        foreach ($allModuleTitles as $title) {
            $adminPortal->assertSee($title);
        }
        $adminPortal->assertDontSee('bi-lock-fill');

        $staff = User::query()->where('email', 'staff@apollosolar.local')->firstOrFail();
        $staffPortal = $this->actingAs($staff)->get(route('portal.index'));
        $staffPortal->assertStatus(200);
        // BOM Check is Admin only and not listed at all for other roles.
        foreach (array_diff($allModuleTitles, ['BOM Check']) as $title) {
            $staffPortal->assertSee($title);
        }
        $staffPortal->assertDontSee('href="'.route('bom.index').'"', false);
        $staffPortal->assertSee('Restricted');

        $crewLead = User::query()->where('email', 'crewlead@apollosolar.local')->firstOrFail();
        $crewPortal = $this->actingAs($crewLead)->get(route('portal.index'));
        $crewPortal->assertStatus(200);
        // BOM Check is Admin only and not listed at all for other roles.
        foreach (array_diff($allModuleTitles, ['BOM Check']) as $title) {
            $crewPortal->assertSee($title);
        }
        $crewPortal->assertDontSee('href="'.route('bom.index').'"', false);
        $crewPortal->assertSee('Restricted');
    }

    public function test_staff_gets_403_on_admin_routes_and_can_access_staff_and_request_view_routes(): void
    {
        $staff = User::query()->where('email', 'staff@apollosolar.local')->firstOrFail();

        $this->actingAs($staff)
            ->get(route('admin.index'))
            ->assertStatus(403)
            ->assertSee('Your role (Staff) does not have access to this module. Contact an Admin if you need access.');

        $this->actingAs($staff)
            ->get(route('material-requests.index'))
            ->assertStatus(200);

        $this->actingAs($staff)
            ->get(route('physical-count.index'))
            ->assertStatus(200);
    }

    public function test_crew_lead_gets_403_on_staff_only_and_admin_routes(): void
    {
        $crewLead = User::query()->where('email', 'crewlead@apollosolar.local')->firstOrFail();

        foreach ([
            route('physical-count.index'),
            route('transaction-history.index'),
            route('admin.index'),
        ] as $restrictedPath) {
            $this->actingAs($crewLead)
                ->get($restrictedPath)
                ->assertStatus(403)
                ->assertSee('Your role (Crew Lead) does not have access to this module. Contact an Admin if you need access.');
        }

        $this->actingAs($crewLead)
            ->get(route('material-requests.index'))
            ->assertStatus(200);
    }

    public function test_authenticated_user_can_change_own_password(): void
    {
        $staff = User::query()->where('email', 'staff@apollosolar.local')->firstOrFail();

        $this->actingAs($staff)
            ->put(route('account.password.update'), [
                'current_password' => 'WrongPassword!',
                'password' => 'NewPass@ASVI2026!',
                'password_confirmation' => 'NewPass@ASVI2026!',
            ])
            ->assertSessionHasErrors('current_password');

        $this->actingAs($staff)
            ->put(route('account.password.update'), [
                'current_password' => 'Staff@ASVI2026!',
                'password' => 'NewPass@ASVI2026!',
                'password_confirmation' => 'NewPass@ASVI2026!',
            ])
            ->assertRedirect(route('account.password.edit'))
            ->assertSessionHas('success');

        $this->assertTrue(Hash::check('NewPass@ASVI2026!', $staff->fresh()->password));
    }
}
