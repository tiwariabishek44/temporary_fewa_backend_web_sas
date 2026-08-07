<?php

namespace Tests\Feature\Web;

use App\Models\AdminUser;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_login_page_is_accessible(): void
    {
        $response = $this->get('/admin/login');

        $response->assertOk();
        $response->assertSee(__('Welcome, admin'));
    }

    public function test_admin_can_log_in_and_out(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = AdminUser::factory()->create([
            'username' => 'manager',
            'password' => Hash::make('secret'),
            'is_active' => true,
        ]);

        $superadminRole = Role::query()->where('name', 'superadmin')->firstOrFail();
        $admin->roles()->attach($superadminRole);

        $login = $this->post('/admin/login', [
            'username' => $admin->username,
            'password' => 'secret',
        ]);

        $login->assertRedirect('/admin');
        $this->assertAuthenticatedAs($admin, 'admin');

        $this->get('/admin')->assertSee(__('nav.actions.logout'));

        $logout = $this->post('/admin/logout');

        $logout->assertRedirect('/');
        $this->assertGuest('admin');
    }

    public function test_regular_user_cannot_login_as_admin(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('secret'),
        ]);

        $response = $this->from('/admin/login')->post('/admin/login', [
            'username' => $user->email,
            'password' => 'secret',
        ]);

        $response->assertRedirect('/admin/login');
        $response->assertSessionHasErrors('username');
        $this->assertGuest('admin');
    }
}
