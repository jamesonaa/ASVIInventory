<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PortalTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_admin_sees_portal_with_user_details_and_all_modules(): void
    {
        $this->seed(DemoDataSeeder::class);
        $admin = User::query()->where('email', 'admin@apollosolar.local')->firstOrFail();

        $response = $this->actingAs($admin)->get('/');

        $response->assertStatus(200);
        $response->assertSee('Apollo Solar Ventures Inc.');
        $response->assertSee('ASVI Inventory');
        $response->assertSee($admin->name);
        $response->assertSee('Admin');
        $response->assertSee('Welcome to');
        $response->assertSee('Dashboard');
        $response->assertSee('Inventory List');
        $response->assertSee('Admin Settings');
    }

    public function test_material_request_and_physical_count_are_hidden_by_default(): void
    {
        $this->seed(DemoDataSeeder::class);
        $admin = User::query()->where('email', 'admin@apollosolar.local')->firstOrFail();

        $this->actingAs($admin)->get('/')
            ->assertOk()
            ->assertDontSee('Material Request')
            ->assertDontSee('Physical Count');

        $this->actingAs($admin)->get(route('material-requests.index'))->assertNotFound();
        $this->actingAs($admin)->get(route('physical-count.index'))->assertNotFound();
        $this->actingAs($admin)->get('/coming-soon/material-request')->assertNotFound();
    }

    public function test_material_request_and_physical_count_come_back_when_switched_on(): void
    {
        config(['inventory.modules.material_requests' => true, 'inventory.modules.physical_count' => true]);
        $this->seed(DemoDataSeeder::class);
        $admin = User::query()->where('email', 'admin@apollosolar.local')->firstOrFail();

        $this->actingAs($admin)->get('/')
            ->assertOk()
            ->assertSee('Material Request')
            ->assertSee('Physical Count');

        $this->actingAs($admin)->get(route('material-requests.index'))->assertOk();
        $this->actingAs($admin)->get(route('physical-count.index'))->assertOk();
    }

    public function test_coming_soon_pages_render_for_authorized_user_and_404_for_unknown(): void
    {
        $this->seed(DemoDataSeeder::class);
        $admin = User::query()->where('email', 'admin@apollosolar.local')->firstOrFail();

        $this->actingAs($admin)
            ->get('/coming-soon/dashboard')
            ->assertStatus(200)
            ->assertSee('Inventory Dashboard')
            ->assertSee('Coming Soon');

        $this->actingAs($admin)
            ->get('/coming-soon/item-catalog')
            ->assertStatus(200)
            ->assertSee('Inventory List');

        $this->actingAs($admin)
            ->get('/coming-soon/unknown-module')
            ->assertStatus(404);
    }
}
