<?php

declare(strict_types=1);

namespace Tests\Feature\SubOrgs;

use App\Models\Domain;
use App\Models\SubOrg;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Security-review fix #3 (Sub-Orgs Phase D pre-merge hardening):
 * `RedirectToCanonicalDomain` 301-redirects any non-canonical host to a
 * tenant's verified custom domain -- correct for the original subdomain, but
 * WRONG for a live nested sub-org host: redirecting
 * `uae.acme.oms.saas` -> `club.example.org` silently drops the sub-org scope
 * (the visitor lands on the PARENT tenant's root, not the sub-org). This is a
 * functional break, not just a UX wrinkle -- the sub-org becomes permanently
 * unreachable for any tenant that later attaches a custom domain.
 *
 * Fix: a request host that resolves to a live sub-org (a `domains` row with a
 * non-null `sub_org_id`) is exempted from the canonical-custom-domain leg of
 * the redirect. It still gets the same https-upgrade/www-strip treatment
 * every other host gets -- only the "redirect to a DIFFERENT (canonical)
 * host" behavior is suppressed for suborg hosts.
 *
 * Mirrors the CreatesTenant + RefreshTwoDatabases idiom (NestedHostRouting-
 * Test, CrossTenantFallbackGuardTest) and the CentralPanelUnaffectedTest
 * pattern of pinning custom_domain.* config explicitly so the test is
 * independent of the local .env override (CUSTOM_DOMAIN_FORCE_HTTPS=false).
 */
class NestedHostCanonicalRedirectExemptionTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    protected $connectionsToTransact = ['mysql', 'central'];

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
        config([
            'app.domain' => 'oms.saas',
            'custom_domain.force_https' => true,
            'custom_domain.www_policy' => 'strip',
            'custom_domain.redirect_to_canonical' => true,
        ]);
    }

    /**
     * Tenant "acme" with a verified+ssl-active CUSTOM primary domain
     * (club.example.org) -- the exact state that makes RedirectToCanonical-
     * Domain 301 any other host -- plus a live sub-org "uae" whose nested
     * host (uae.acme.oms.saas) is auto-registered by SubOrgObserver::
     * created() (task D8, already shipped).
     */
    private function seedAcmeWithCanonicalCustomDomainAndUaeSuborg(): Tenant
    {
        $tenant = $this->createTestTenant('acme');
        $tenant->update(['max_suborgs' => 1]);

        // The original bare subdomain -- no longer primary, but still a live,
        // resolvable host that must keep redirecting to the canonical custom
        // domain (this is the regression this test class must NOT break).
        Domain::create([
            'tenant_id' => $tenant->id,
            'domain' => 'acme',
            'is_verified' => true,
            'ssl_status' => 'active',
        ]);

        Domain::create([
            'tenant_id' => $tenant->id,
            'domain' => 'club.example.org',
            'is_primary' => true,
            'is_verified' => true,
            'verified_at' => now(),
            'ssl_status' => 'active',
        ]);

        $tenant->run(function () {
            DB::table('sub_orgs')->delete();

            SubOrg::create([
                'slug' => 'uae',
                'name_en' => 'UAE Branch',
                'status' => 'active',
            ]);
        });

        return $tenant;
    }

    public function test_nested_suborg_host_is_not_redirected_away_from_its_own_scope(): void
    {
        $tenant = $this->seedAcmeWithCanonicalCustomDomainAndUaeSuborg();

        $domain = Domain::query()->where('domain', 'uae.acme.oms.saas')->first();
        $this->assertNotNull($domain, 'precondition: SubOrgObserver must have auto-registered the nested host');
        $this->assertSame($tenant->id, $domain->tenant_id);
        $this->assertNotNull($domain->sub_org_id, 'precondition: the row must be flagged as a live sub-org host');

        $response = $this->get('https://uae.acme.oms.saas/');

        // Old (buggy) behavior: 301 to https://club.example.org/, dropping
        // the sub-org scope entirely. Correct behavior: served in place.
        $response->assertOk();
        $this->assertNull($response->headers->get('Location'));
    }

    public function test_plain_subdomain_for_the_same_tenant_still_redirects_to_the_canonical_custom_domain(): void
    {
        $this->seedAcmeWithCanonicalCustomDomainAndUaeSuborg();

        // Zero-impact regression check: the ordinary (non-suborg) host for
        // the SAME tenant must keep redirecting exactly as it did before.
        $response = $this->get('https://acme.oms.saas/');

        $response->assertStatus(301);
        $this->assertSame('https://club.example.org/', $response->headers->get('Location'));
    }

    public function test_already_on_the_canonical_custom_domain_is_still_served_directly(): void
    {
        $this->seedAcmeWithCanonicalCustomDomainAndUaeSuborg();

        $response = $this->get('https://club.example.org/');

        $response->assertOk();
        $this->assertNull($response->headers->get('Location'));
    }
}
