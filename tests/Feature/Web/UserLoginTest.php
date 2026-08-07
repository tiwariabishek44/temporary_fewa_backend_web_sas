<?php

namespace Tests\Feature\Web;

use App\Models\User;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_is_accessible(): void
    {
        $response = $this->get('/login');

        $response->assertOk();
        $response->assertSee(__('Sign in to access your membership dashboard.'));
    }

    public function test_user_can_login_with_valid_credentials(): void
    {
        $user = User::factory()->create([
            'email' => 'user@example.com',
            'password' => Hash::make('secret'),
            'is_active' => true,
        ]);

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'secret',
        ]);

        $response->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_inactive_user_cannot_login(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('secret'),
            'is_active' => false,
        ]);

        $response = $this->from('/login')->post('/login', [
            'email' => $user->email,
            'password' => 'secret',
        ]);

        $response->assertRedirect('/login');
        $response->assertSessionHasErrors('email');
        $this->assertGuest('web');
    }

    public function test_locale_cookie_persists_through_login(): void
    {
        $user = User::factory()->create([
            'email' => 'locale@example.com',
            'password' => Hash::make('secret'),
            'is_active' => true,
        ]);

        $this->withCookie('fewaoms_locale', 'ne')->post('/login', [
            'email' => $user->email,
            'password' => 'secret',
        ])->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user, 'web');
        $this->assertSame('ne', app()->getLocale());
    }
}
