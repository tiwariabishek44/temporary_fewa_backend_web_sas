<?php

namespace Tests\Feature\Web;

use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases;
use Tests\TestCase;

/**
 * Regression guard for the public CSRF token refresh endpoint.
 *
 * GET /session/csrf must be accessible to unauthenticated visitors so that
 * Livewire's 419 auto-recovery can fetch a fresh token on public pages such
 * as /register. The route must NOT be behind any module gate, auth guard, or
 * other restriction — placing it there would 404/403 unauthenticated visitors
 * and reproduce the dead-end this test guards against.
 */
class SessionCsrfRouteTest extends TestCase
{
    use RefreshTwoDatabases;

    protected function setUp(): void
    {
        parent::setUp();

        // Bypass tenancy domain checks so tests can hit the route directly
        // without a real tenant domain configured (matching the pattern used
        // across Feature/Web/* tests, e.g. LocaleControllerTest).
        $this->withoutMiddleware([
            InitializeTenancyByDomainOrSubdomain::class,
            PreventAccessFromCentralDomains::class,
        ]);
    }

    public function test_public_csrf_endpoint_returns_200_and_token_for_unauthenticated_request(): void
    {
        $response = $this->getJson('/session/csrf');

        $response->assertStatus(200);
        $response->assertJsonStructure(['token']);

        $token = $response->json('token');
        $this->assertIsString($token);
        $this->assertNotEmpty($token, 'CSRF token must not be empty');
    }

    public function test_public_csrf_endpoint_does_not_require_authentication(): void
    {
        // No actingAs() call — anonymous visitor must get a 200, not a 401/403/419.
        $response = $this->getJson('/session/csrf');

        $response->assertStatus(200);
    }
}
