<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class LoginApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Tenant-API routes resolve via host-based tenancy identification;
        // bypass it in tests (same convention as the other meta/API tests) so
        // the request isn't 404'd for lacking a tenant domain.
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);
    }

    public function test_user_can_login_via_api(): void
    {
        $user = User::factory()->create([
            'email' => 'api@example.com',
            'password' => Hash::make('secret'),
            'is_active' => true,
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'secret',
            'device_name' => 'postman',
        ]);

        $response->assertOk();
        $response->assertJsonStructure([
            'data' => [
                'token',
                'user' => ['id', 'name', 'email', 'is_member'],
            ],
            'meta',
            'error',
        ]);

        $token = $response->json('data.token');
        $this->assertNotEmpty($token);
    }

    public function test_user_can_login_via_phone_identifier(): void
    {
        $user = User::factory()->create([
            'email' => 'phoneuser@example.com',
            'phone' => '9811111111',
            'password' => Hash::make('secret'),
            'is_active' => true,
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'identifier' => $user->phone,
            'password' => 'secret',
            'device_name' => 'postman',
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.user.id', $user->id);
        $response->assertJsonPath('data.user.phone', $user->phone);
        $this->assertNotEmpty($response->json('data.token'));
    }

    public function test_login_response_includes_phone(): void
    {
        $user = User::factory()->create([
            'email' => 'withphone@example.com',
            'phone' => '9800000555',
            'password' => Hash::make('secret'),
            'is_active' => true,
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'secret',
        ]);

        $response->assertOk();
        $response->assertJsonStructure(['data' => ['user' => ['id', 'name', 'email', 'phone', 'is_member']]]);
        $response->assertJsonPath('data.user.phone', '9800000555');
    }

    public function test_user_can_login_via_email_identifier(): void
    {
        $user = User::factory()->create([
            'email' => 'idemail@example.com',
            'password' => Hash::make('secret'),
            'is_active' => true,
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'identifier' => $user->email,
            'password' => 'secret',
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.user.id', $user->id);
    }

    public function test_email_only_user_can_still_login_by_email_when_phone_null(): void
    {
        // No-lockout guarantee: an existing user whose phone is NULL keeps
        // signing in by email even under a phone login mode.
        $user = User::factory()->create([
            'email' => 'legacy@example.com',
            'phone' => null,
            'password' => Hash::make('secret'),
            'is_active' => true,
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'secret',
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.user.id', $user->id);
    }

    public function test_wrong_password_returns_invalid_credentials(): void
    {
        $user = User::factory()->create([
            'email' => 'wrongpass@example.com',
            'phone' => '9822222222',
            'password' => Hash::make('secret'),
            'is_active' => true,
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'identifier' => $user->phone,
            'password' => 'not-the-password',
        ]);

        $response->assertStatus(401);
        $response->assertJsonPath('error.code', 'INVALID_CREDENTIALS');
    }

    public function test_login_requires_an_identifier_or_email(): void
    {
        $response = $this->postJson('/api/v1/auth/login', [
            'password' => 'secret',
        ]);

        $response->assertStatus(422);
    }

    public function test_invalid_credentials_return_error(): void
    {
        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'missing@example.com',
            'password' => 'secret',
        ]);

        $response->assertStatus(401);
        $response->assertJsonPath('error.code', 'INVALID_CREDENTIALS');
    }

    public function test_inactive_user_cannot_login_via_api(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('secret'),
            'is_active' => false,
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'secret',
        ]);

        $response->assertStatus(403);
        $response->assertJsonPath('error.code', 'ACCOUNT_INACTIVE');
    }

    public function test_authenticated_user_can_logout(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('api')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/auth/logout');

        $response->assertOk();
        $response->assertJsonPath('data.revoked', true);
    }
}
