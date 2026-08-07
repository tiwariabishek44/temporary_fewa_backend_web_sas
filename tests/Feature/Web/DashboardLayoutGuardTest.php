<?php

namespace Tests\Feature\Web;

use App\Models\AdminUser;
use App\Models\User;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class DashboardLayoutGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_dashboard_does_not_render_admin_navigation_even_with_admin_session(): void
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);
        $user = User::factory()->create();

        $this->actingAs($admin, 'admin');
        $this->actingAs($user, 'web');

        $response = $this->get(route('dashboard'));

        $response->assertOk();
        $response->assertSee(route('dashboard'), false);
        $response->assertDontSee('nav-admin-dashboard');
        $response->assertDontSee(route('admin.dashboard'), false);
    }
}
