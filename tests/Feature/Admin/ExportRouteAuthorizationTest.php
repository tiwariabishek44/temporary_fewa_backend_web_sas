<?php

namespace Tests\Feature\Admin;

use App\Http\Middleware\CheckModuleEnabled;
use App\Models\AdminUser;
use App\Models\Domain;
use App\Models\Tenant;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * NEGATIVE-AUTHZ regression guard for the new streaming export GET routes.
 *
 * The perf audit moved the export trust boundary from a Livewire action (which
 * was implicitly protected because the admin was already on a permission-gated
 * page) to standalone GET controller routes reachable by URL. These tests pin
 * that each route STILL enforces the same admin permission the Livewire action
 * required, and rejects anonymous callers — so a future refactor cannot silently
 * expose an org's entire member / finance / accounting dataset as a plain CSV.
 *
 * HTTP-level, because RequireAdminPermission / the admin auth redirect are ROUTE
 * middleware that Livewire::test() never runs. Needs a tenant DB (RefreshTwoDatabases
 * migrates one), so it runs at the merge gate, not the fast unit lane.
 *
 * TENANCY: every /admin/* export route lives in routes/tenant-web.php, so it only
 * resolves on a request carrying a TENANT HOST. This test used to issue bare-path
 * requests, which 404'd before reaching any of the middleware it claims to pin —
 * so it never exercised the permission boundary at all. Mirrors
 * RegisterPhoneNormalizationApiTest: a real tenant + host-matching Domain, and
 * every request built through url().
 *
 * @group merge-gate
 */
class ExportRouteAuthorizationTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    protected $connectionsToTransact = ['mysql', 'central'];

    private const HOST = 'exportauthz.example.org';

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);

        $this->tenant = $this->createTestTenant('exportauthz');

        Domain::create([
            'tenant_id' => $this->tenant->id,
            'domain' => self::HOST,
            'is_primary' => true,
            'is_verified' => true,
            'ssl_status' => 'active',
        ]);
    }

    /**
     * https:// on purpose — these are `web`-group routes, so RedirectToCanonicalDomain
     * (prepended in bootstrap/app.php) 301s http -> https on a tenant host, which
     * would mask the 403/redirect under test.
     */
    private function url(string $path): string
    {
        return 'https://'.self::HOST.$path;
    }

    /**
     * Every new export route path => the admin permission that guards it.
     *
     * @return array<string, string>
     */
    private function exportRoutes(): array
    {
        return [
            '/admin/membership/export/members' => 'membership.members.manage',
            '/admin/membership/export/registered-users' => 'membership.members.manage',
            '/admin/reports/membership/export/csv' => 'reports.membership.export',
            '/admin/reports/membership/export/xlsx' => 'reports.membership.export',
            '/admin/reports/financial/export/csv' => 'reports.financial.export',
            '/admin/reports/financial/export/xlsx' => 'reports.financial.export',
            '/admin/accounting/export/transactions/csv' => 'accounting.export',
            '/admin/accounting/export/transactions/xlsx' => 'accounting.export',
            '/admin/accounting/export/report/csv' => 'accounting.export',
            '/admin/accounting/export/report/xlsx' => 'accounting.export',
            '/admin/certificates/issues/bulk-download' => 'certificates.generate',
        ];
    }

    /**
     * REGRESSION HISTORY (was RED; the 302 was a real production bug, not a test
     * bug). This asserted 403 but observed a 302 to https://<host>/admin/login:
     * the authenticated admin was LOGGED OUT before the permission gate was ever
     * reached, by App\Http\Middleware\AuthenticateAdminSession — a redundant clone
     * of the stock AuthenticateSession that has since been DELETED.
     *
     * Same root cause as PasswordChangeSessionInvalidationTest::
     * test_admin_session_without_stored_hash_is_stamped_not_logged_out (see that
     * docblock for the full diagnosis): "auth:admin" calls shouldUse('admin'), so
     * the stock AuthenticateSession keys on password_hash_admin and stamps it in
     * HMAC format, while the clone compared it as a RAW bcrypt hash and tore the
     * session down on the mismatch.
     *
     * The session is NOT pre-seeded with a hash here, on purpose. Seeding
     * ->withSession(['password_hash_admin' => ...]) would sidestep the session
     * middleware entirely and make this test green even if the mass-logout bug came
     * back — the export authz boundary would still be pinned, but the "an admin can
     * actually reach these routes" precondition would not. Leaving it unseeded keeps
     * this test honest about both.
     */
    public function test_an_admin_without_the_required_permission_is_forbidden_on_every_export_route(): void
    {
        // A logged-in admin holding NO permissions at all. Created inside
        // $tenant->run() so the row lands on the same `tenant` PDO session the
        // HTTP request uses (RefreshDatabase's transaction on `mysql` is not
        // visible to it) — see UpdatePasswordApiTest for the full rationale.
        $admin = $this->tenant->run(fn () => AdminUser::factory()->create([
            'email' => 'no-permissions@example.com',
        ]));
        session()->start();
        $this->actingAs($admin, 'admin');

        // Isolate the PERMISSION gate. The accounting routes ALSO sit behind
        // module:accounting, which 404s an unenabled module BEFORE the permission
        // check runs — dropping it lets us assert the permission boundary itself
        // (the thing that moved) instead of incidental tenant module state. The
        // non-accounting routes have no module gate, so this is a no-op for them.
        $this->withoutMiddleware(CheckModuleEnabled::class);

        foreach (array_keys($this->exportRoutes()) as $path) {
            $this->get($this->url($path))->assertForbidden(); // 403, not 200/404/500
        }
    }

    public function test_unauthenticated_requests_are_redirected_to_login_not_served_the_export(): void
    {
        // No actingAs(): the admin auth middleware (which runs BEFORE the module
        // gate) must bounce the request to the admin login page rather than stream
        // a byte of export.
        $this->withoutMiddleware(CheckModuleEnabled::class);

        foreach (array_keys($this->exportRoutes()) as $path) {
            $this->get($this->url($path))->assertRedirect(route('admin.login.show'));
        }
    }
}
