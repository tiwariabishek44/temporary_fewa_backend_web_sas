<?php

namespace Tests\Feature\Auth;

use App\Models\AdminUser;
use App\Models\LoginActivity;
use App\Models\User;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LoginActivityLoggingTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_login_records_activity(): void
    {
        $admin = AdminUser::factory()->create([
            'username' => 'adminuser',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);

        $this->post('/admin/login', [
            'username' => $admin->username,
            'password' => 'password',
        ])->assertRedirect('/admin');

        $this->assertDatabaseHas('login_activities', [
            'user_type' => 'admin',
            'admin_user_id' => $admin->id,
        ]);
    }

    public function test_web_login_records_activity(): void
    {
        $user = User::factory()->create([
            'email' => 'member@example.com',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect('/dashboard');

        $this->assertDatabaseHas('login_activities', [
            'user_type' => 'member',
            'user_id' => $user->id,
        ]);
    }

    public function test_api_login_records_activity(): void
    {
        $user = User::factory()->create([
            'email' => 'api@example.com',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password',
            'device_name' => 'phpunit',
        ]);

        $response->assertOk();

        $this->assertDatabaseHas('login_activities', [
            'user_type' => 'api',
            'user_id' => $user->id,
        ]);
    }
}
