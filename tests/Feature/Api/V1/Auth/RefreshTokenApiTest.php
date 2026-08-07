<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Models\User;
use App\Services\Auth\ApiTokenIssuer;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * The token pair + refresh flow.
 *
 * Before this the app had a single 7-day token and no refresh, so every user was
 * silently 401'd after a week. Now login mints a short access token and a long
 * refresh token; `/auth/refresh` rotates the refresh token and mints a new pair;
 * an access token cannot refresh itself.
 */
class RefreshTokenApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // These endpoints live behind the tenant router; identify the tenant
        // without a per-tenant DB switch, as the other tenant API tests do.
        $this->withoutMiddleware([PreventAccessFromCentralDomains::class, InitializeTenancyByDomainOrSubdomain::class]);
        config(['tenancy.bootstrappers' => []]);
    }

    /**
     * Drop the auth guard's cached user so the next request re-resolves the
     * bearer token against the database.
     *
     * Only needed in tests: the `AuthManager` persists across requests in a
     * single test and the sanctum guard caches its resolved user, so a token
     * revoked mid-test would otherwise still "authenticate" on the next call. In
     * production every request is a fresh application, so this never arises.
     */
    private function forgetAuth(): void
    {
        $this->app['auth']->forgetGuards();
    }

    private function makeUser(): User
    {
        return User::factory()->create([
            'email' => 'refresh@example.com',
            'password' => Hash::make('secret'),
            'is_active' => true,
        ]);
    }

    /** @return array{token: string, refresh_token: string} */
    private function login(): array
    {
        $this->makeUser();

        $data = $this->postJson('/api/v1/auth/login', [
            'email' => 'refresh@example.com',
            'password' => 'secret',
            'device_name' => 'test-device',
        ])->assertOk()->json('data');

        return ['token' => $data['token'], 'refresh_token' => $data['refresh_token']];
    }

    public function test_login_returns_an_access_and_a_refresh_token(): void
    {
        $tokens = $this->login();

        $this->assertNotEmpty($tokens['token']);
        $this->assertNotEmpty($tokens['refresh_token']);
        $this->assertNotSame($tokens['token'], $tokens['refresh_token']);
    }

    public function test_the_two_tokens_carry_different_abilities_and_lifetimes(): void
    {
        $this->login();

        $access = PersonalAccessToken::where('name', 'test-device')->firstOrFail();
        $refresh = PersonalAccessToken::where('name', 'test-device (refresh)')->firstOrFail();

        $this->assertSame([ApiTokenIssuer::ACCESS_ABILITY], $access->abilities);
        $this->assertSame([ApiTokenIssuer::REFRESH_ABILITY], $refresh->abilities);

        // The refresh token must outlive the access token, or the split is pointless.
        $this->assertTrue($refresh->expires_at->gt($access->expires_at));
    }

    public function test_refresh_mints_a_new_working_pair(): void
    {
        $tokens = $this->login();

        $refreshed = $this->withToken($tokens['refresh_token'])
            ->postJson('/api/v1/auth/refresh')
            ->assertOk()
            ->json('data');

        $this->assertNotEmpty($refreshed['token']);
        $this->assertNotEmpty($refreshed['refresh_token']);
        $this->assertNotSame($tokens['token'], $refreshed['token']);
        $this->assertNotSame($tokens['refresh_token'], $refreshed['refresh_token']);

        // The freshly minted access token authenticates on a protected route.
        $this->withToken($refreshed['token'])
            ->getJson('/api/v1/me/profile')
            ->assertOk();
    }

    public function test_rotation_kills_the_used_refresh_token(): void
    {
        $tokens = $this->login();

        // First refresh succeeds...
        $this->withToken($tokens['refresh_token'])
            ->postJson('/api/v1/auth/refresh')
            ->assertOk();

        // ...and the same refresh token is now dead — replay must fail.
        $this->forgetAuth();
        $this->withToken($tokens['refresh_token'])
            ->postJson('/api/v1/auth/refresh')
            ->assertUnauthorized();
    }

    public function test_an_access_token_cannot_refresh_itself(): void
    {
        $tokens = $this->login();

        // This is the whole security point: a leaked access token is inert after
        // its short life — it cannot mint a new one.
        $this->withToken($tokens['token'])
            ->postJson('/api/v1/auth/refresh')
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'INVALID_REFRESH_TOKEN');
    }

    public function test_logout_revokes_both_the_access_and_the_refresh_token(): void
    {
        $tokens = $this->login();

        $this->withToken($tokens['token'])
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        // Neither token survives logout — the refresh token must not linger to
        // mint fresh access after the user has left.
        $this->forgetAuth();
        $this->withToken($tokens['token'])->getJson('/api/v1/me/profile')->assertUnauthorized();
        $this->forgetAuth();
        $this->withToken($tokens['refresh_token'])->postJson('/api/v1/auth/refresh')->assertUnauthorized();
    }
}
