<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class UserLoginIdentifierTest extends TestCase
{
    use RefreshDatabase;

    public function test_web_login_by_phone_authenticates_and_redirects(): void
    {
        $user = User::factory()->create([
            'email' => 'webphone@example.com',
            'phone' => '9843223774',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);

        $response = $this->post('/login', [
            'email' => '9843223774',
            'password' => 'password',
        ]);

        $response->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_web_login_by_email_still_works(): void
    {
        $user = User::factory()->create([
            'email' => 'webemail@example.com',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);

        $response = $this->post('/login', [
            'email' => 'webemail@example.com',
            'password' => 'password',
        ]);

        $response->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_web_login_wrong_password_errors_and_hits_rate_limiter(): void
    {
        $identifier = 'wrongpass@example.com';

        User::factory()->create([
            'email' => $identifier,
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);

        $key = Str::lower($identifier).'|127.0.0.1';
        RateLimiter::clear($key);

        $response = $this->from('/login')->post('/login', [
            'email' => $identifier,
            'password' => 'not-the-password',
        ]);

        $response->assertRedirect('/login');
        $response->assertSessionHasErrors('email');
        $this->assertGuest('web');
        $this->assertSame(1, RateLimiter::attempts($key));
    }
}
