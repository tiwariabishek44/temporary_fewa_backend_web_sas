<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Http\Middleware\EnsureSessionTenantMatches;
use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Stancl\Tenancy\Events\TenantCreated;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Regression suite for the 2026-05-14 cross-tenant authentication-bypass audit.
 *
 * The original bug: SESSION_DOMAIN=.fewaoms.com + shared Redis session store +
 * integer-PK Eloquent guards let any tenant admin become any other tenant's
 * admin by hopping subdomains. EnsureSessionTenantMatches is the
 * defence-in-depth that catches replay of a foreign-tenant session even when
 * cookies leak.
 */
class CrossTenantSessionIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class]);

        // Provide route names the middleware redirects to.
        Route::get('/login', fn () => 'guest login')->name('login');
        Route::get('/admin/login', fn () => 'admin login')->name('admin.login.show');
    }

    public function test_first_request_pins_session_to_current_tenant(): void
    {
        $tenant = $this->makeTenant('aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa');
        tenancy()->initialize($tenant);

        try {
            $request = $this->buildRequest('/dashboard');
            $response = (new EnsureSessionTenantMatches())->handle($request, fn () => new Response('ok', 200));

            $this->assertSame(200, $response->getStatusCode());
            $this->assertSame((string) $tenant->id, $request->session()->get('_tenant_id'));
        } finally {
            tenancy()->end();
        }
    }

    public function test_first_request_on_central_pins_to_null(): void
    {
        $request = $this->buildRequest('/superadmin');
        $response = (new EnsureSessionTenantMatches())->handle($request, fn () => new Response('ok', 200));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertNull($request->session()->get('_tenant_id'));
        // Store::has() returns false for null values; exists() reflects the actual presence
        // of the key. Distinguishing "pinned to central" vs "never pinned" matters here.
        $this->assertTrue($request->session()->exists('_tenant_id'));
    }

    public function test_same_tenant_replay_is_allowed(): void
    {
        $tenant = $this->makeTenant('bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb');
        tenancy()->initialize($tenant);

        try {
            $request = $this->buildRequest('/admin/dashboard', ['_tenant_id' => (string) $tenant->id]);
            $response = (new EnsureSessionTenantMatches())->handle($request, fn () => new Response('ok', 200));

            $this->assertSame(200, $response->getStatusCode());
            $this->assertSame((string) $tenant->id, $request->session()->get('_tenant_id'));
        } finally {
            tenancy()->end();
        }
    }

    public function test_cross_tenant_session_is_invalidated_and_redirects_to_admin_login(): void
    {
        $tenantA = $this->makeTenant('aaaaaaaa-1111-1111-1111-aaaaaaaaaaaa');
        $tenantB = $this->makeTenant('bbbbbbbb-2222-2222-2222-bbbbbbbbbbbb');

        // Session was minted on tenant A; request now hits tenant B with that cookie.
        tenancy()->initialize($tenantB);

        try {
            $request = $this->buildRequest('/admin/dashboard', [
                '_tenant_id' => (string) $tenantA->id,
                'login_admin_xxx' => 1,
            ]);
            $originalId = $request->session()->getId();

            $response = (new EnsureSessionTenantMatches())->handle($request, fn () => new Response('should-not-run', 200));

            $this->assertInstanceOf(RedirectResponse::class, $response);
            $this->assertStringEndsWith('/admin/login', $response->getTargetUrl());

            // Session has been invalidated → new id, no pre-auth data.
            $this->assertNotSame($originalId, $request->session()->getId());
            $this->assertFalse($request->session()->has('login_admin_xxx'));
        } finally {
            tenancy()->end();
        }
    }

    public function test_cross_tenant_session_redirects_to_guest_login_for_non_admin_paths(): void
    {
        $tenantA = $this->makeTenant('aaaaaaaa-3333-3333-3333-aaaaaaaaaaaa');
        $tenantB = $this->makeTenant('bbbbbbbb-4444-4444-4444-bbbbbbbbbbbb');

        tenancy()->initialize($tenantB);

        try {
            $request = $this->buildRequest('/dashboard', ['_tenant_id' => (string) $tenantA->id]);
            $response = (new EnsureSessionTenantMatches())->handle($request, fn () => new Response('should-not-run', 200));

            $this->assertInstanceOf(RedirectResponse::class, $response);
            $this->assertStringEndsWith('/login', $response->getTargetUrl());
        } finally {
            tenancy()->end();
        }
    }

    public function test_tenant_session_replayed_on_central_is_invalidated(): void
    {
        $tenant = $this->makeTenant('cccccccc-5555-5555-5555-cccccccccccc');

        $request = $this->buildRequest('/superadmin', ['_tenant_id' => (string) $tenant->id]);
        $response = (new EnsureSessionTenantMatches())->handle($request, fn () => new Response('should-not-run', 200));

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    public function test_json_request_with_mismatch_returns_401_envelope(): void
    {
        $tenantA = $this->makeTenant('aaaaaaaa-6666-6666-6666-aaaaaaaaaaaa');
        $tenantB = $this->makeTenant('bbbbbbbb-7777-7777-7777-bbbbbbbbbbbb');

        tenancy()->initialize($tenantB);

        try {
            $request = $this->buildRequest('/admin/dashboard', ['_tenant_id' => (string) $tenantA->id]);
            $request->headers->set('Accept', 'application/json');

            $response = (new EnsureSessionTenantMatches())->handle($request, fn () => new Response('should-not-run', 200));

            $this->assertSame(401, $response->getStatusCode());
            $payload = json_decode($response->getContent(), true);
            $this->assertFalse($payload['success']);
            $this->assertSame('SESSION_TENANT_MISMATCH', $payload['errors'][0]['code']);
        } finally {
            tenancy()->end();
        }
    }

    public function test_request_without_session_is_passed_through(): void
    {
        // API token requests with no session must not blow up here.
        $request = Request::create('/api/v1/something', 'GET');

        $response = (new EnsureSessionTenantMatches())->handle($request, fn () => new Response('ok', 200));

        $this->assertSame(200, $response->getStatusCode());
    }

    private function makeTenant(string $id): Tenant
    {
        $tenant = Tenant::create([
            'id' => $id,
            'name' => 'T-'.substr($id, 0, 8),
            'slug' => 't-'.substr($id, 0, 8),
            'admin_email' => substr($id, 0, 8).'@x.test',
            'admin_name' => 'T Admin',
            'status' => 'active',
        ]);
        // Point at the already-migrated test tenant DB rather than the
        // computed prefix+id (which would resolve to a non-existent database).
        $tenant->setInternal('db_name', config('database.connections.mysql.database'));
        $tenant->save();

        return $tenant;
    }

    private function buildRequest(string $path, array $sessionData = []): Request
    {
        $request = Request::create($path, 'GET');
        $session = new Store('test-session', new ArraySessionHandler(120));
        $session->setRequestOnHandler($request);
        $session->start();
        foreach ($sessionData as $k => $v) {
            $session->put($k, $v);
        }
        $request->setLaravelSession($session);

        return $request;
    }
}
