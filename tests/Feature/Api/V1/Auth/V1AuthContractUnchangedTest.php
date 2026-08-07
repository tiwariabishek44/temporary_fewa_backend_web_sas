<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Auth;

use App\Models\Domain;
use App\Models\RefreshToken;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * THE GUARD FOR THE SHIPPED MOBILE APPS.
 *
 * Six live builds — janauttahan, lak, namf, ncda, rolpali, sanakishan — read the
 * FLAT `data.token` out of POST /api/v1/auth/login, and NCDA + LAK are published
 * in app stores. An installed build cannot be updated retroactively, so if v1's
 * response shape or token lifetime ever changes, every one of those installs is
 * logged out and cannot sign back in.
 *
 * The access+refresh token model therefore lives at /api/v2/auth/* (additive).
 * This test pins the v1 contract so that decision cannot be silently undone:
 *
 *   1. v1 login still returns a non-empty flat `data.token`.
 *   2. v1 login does NOT leak the v2 keys (access_token / refresh_token /
 *      expires_in / refresh_expires_in) — proving v1 was not "helpfully" upgraded.
 *   3. v1 login writes NO refresh_tokens row — v1 issues no refresh tokens at all.
 *   4. The v1 token is a WORKING bearer against a v1 resource route.
 *   5. config/sanctum.php's global expiration is NOT shortened to the v2 access
 *      TTL. Sanctum ANDs the global cap with each token's own expires_at
 *      (Laravel\Sanctum\Guard::isValidAccessToken), so lowering the global knob
 *      would cap v1 tokens too and expire the shipped apps' sessions early.
 *
 * If you are here because this test failed: do NOT relax it. Add to v2 instead.
 */
class V1AuthContractUnchangedTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    protected $connectionsToTransact = ['mysql', 'central'];

    private const HOST = 'v1contract.example.org';

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);

        $this->tenant = $this->createTestTenant('v1contract');

        Domain::create([
            'tenant_id' => $this->tenant->id,
            'domain' => self::HOST,
            'is_primary' => true,
            'is_verified' => true,
            'ssl_status' => 'active',
        ]);
    }

    private function url(string $path): string
    {
        return 'http://'.self::HOST.$path;
    }

    public function test_v1_login_still_returns_the_flat_token_shipped_apps_parse(): void
    {
        $this->tenant->run(function (): void {
            User::factory()->create([
                'email' => 'v1shape@example.com',
                'password' => Hash::make('secret-v1'),
            ]);
        });

        $response = $this->postJson($this->url('/api/v1/auth/login'), [
            'email' => 'v1shape@example.com',
            'password' => 'secret-v1',
            'device_name' => 'legacy-build',
        ]);

        $response->assertOk();

        // (1) the flat key the six shipped builds actually read.
        $token = $response->json('data.token');
        $this->assertIsString($token);
        $this->assertNotEmpty($token);

        // (2) v1 must NOT have been upgraded to the v2 pair.
        foreach (['access_token', 'refresh_token', 'expires_in', 'refresh_expires_in'] as $v2Key) {
            $this->assertNull(
                $response->json("data.{$v2Key}"),
                "v1 login leaked the v2 key `{$v2Key}` — shipped app builds parse data.token and v1 must stay frozen."
            );
        }

        // (3) v1 issues no refresh tokens at all.
        $refreshRows = $this->tenant->run(fn (): int => RefreshToken::query()->count());
        $this->assertSame(0, $refreshRows, 'v1 login must not create a refresh_tokens row');

        // (4) and the token actually works as a bearer.
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson($this->url('/api/v1/me/profile'))
            ->assertOk();
    }

    public function test_global_sanctum_expiration_is_not_shortened_to_the_v2_access_ttl(): void
    {
        // Sanctum ANDs the global cap with the per-token expires_at, so a low
        // global value silently caps v1's long-lived tokens no matter what v2
        // does. v2 gets its short lifetime from an explicit per-token expiry
        // (config/tokens.php access_ttl_minutes) instead.
        $global = config('sanctum.expiration');
        $v2AccessTtl = (int) config('tokens.access_ttl_minutes');

        $this->assertNotSame(
            $v2AccessTtl,
            (int) $global,
            'config/sanctum.php expiration was set to the v2 access TTL — this caps v1 tokens and logs out the shipped apps.'
        );
        $this->assertSame(60 * 24 * 7, (int) $global, 'v1 tokens must keep the original 7-day Sanctum lifetime.');
    }
}
