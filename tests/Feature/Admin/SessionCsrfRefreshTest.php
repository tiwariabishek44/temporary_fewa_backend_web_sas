<?php

namespace Tests\Feature\Admin;

use App\Models\AdminUser;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * The /admin/session/csrf endpoint powers the front-end CSRF-recovery flow:
 * when an admin's Livewire request 419s on a stale token, the browser fetches a
 * fresh token here so the next submit succeeds. It must hand a token to an
 * authenticated admin and reject a dead/absent session so the UI can tell the
 * two apart (refresh-in-place vs. prompt re-login).
 */
class SessionCsrfRefreshTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);
    }

    public function test_authenticated_admin_receives_a_fresh_csrf_token(): void
    {
        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        $response = $this->getJson(route('admin.session.csrf'));

        $response->assertOk()->assertJsonStructure(['token']);
        $this->assertNotEmpty($response->json('token'));
    }

    public function test_unauthenticated_request_is_rejected(): void
    {
        // auth:admin must gate the endpoint so a genuinely expired session does
        // not hand out a token — the front-end treats this as "log in again".
        $this->getJson(route('admin.session.csrf'))->assertUnauthorized();
    }
}
