<?php

declare(strict_types=1);

namespace Tests\Feature\SubOrgs;

use App\Models\Domain;
use App\Models\SignupRequest;
use App\Models\SubOrg;
use App\Models\Tenant;
use App\Services\Signup\SubdomainReservation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Security-review fix #1 (Sub-Orgs Phase D pre-merge hardening): the PUBLIC
 * self-service signup funnel must be blind-proof against the exact collision
 * `ReservedLabelGuard` was built to prevent on the superadmin side (task D6,
 * see TenantSlugCollisionGuardTest + CrossTenantFallbackGuardTest).
 *
 * Before this fix, `SubdomainReservation::isCommittedDomain()` only checked
 * `Domain::where('domain', $candidate)->exists()` with the BARE label
 * (`"uae"`), but a live sub-org's nested host is stored as the FULL host
 * (`"uae.acme.fewaoms.com"`). That query can never match a sub-org row, so a
 * member of the public could self-service-signup subdomain `uae` while a
 * suborg `uae` is live under tenant `acme` -- recreating the exact
 * cross-tenant fallback-boot hazard (2026-05-14 incident class) the
 * superadmin-side guard already closes, just through an unguarded door.
 *
 * Mirrors the CreatesTenant + RefreshTwoDatabases idiom used throughout
 * tests/Feature/SubOrgs (TenantSlugCollisionGuardTest, CrossTenantFallback-
 * GuardTest) so a colliding sub-org host can be registered as a central
 * `domains` row exactly as SubOrgObserver::created() does in production.
 */
class PublicSignupSuborgCollisionGuardTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    protected $connectionsToTransact = ['mysql', 'central'];

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
        config(['app.domain' => 'oms.saas']);
    }

    private function centralHost(): string
    {
        $hosts = (array) config('tenancy.central_domains', []);

        return $hosts[0] ?? 'oms.saas';
    }

    /**
     * Registers tenant "acme" + a live sub-org "uae". SubOrgObserver::
     * created() (task D8, already shipped) auto-registers the full-host
     * central `domains` row uae.acme.oms.saas -> tenant acme the moment the
     * sub-org is created.
     */
    private function seedAcmeWithUaeSuborg(): Tenant
    {
        $tenant = $this->createTestTenant('acme');
        $tenant->update(['max_suborgs' => 1]);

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

    public function test_reservation_service_reports_a_live_suborg_label_as_unavailable(): void
    {
        $this->seedAcmeWithUaeSuborg();

        $this->assertNotNull(
            Domain::query()->where('domain', 'uae.acme.oms.saas')->first(),
            'precondition: the full-host row must exist for the collision to be detectable at all'
        );

        $reservation = app(SubdomainReservation::class);

        $this->assertNotSame(SubdomainReservation::AVAILABLE, $reservation->status('uae'));
        $this->assertFalse($reservation->isAvailable('uae'));
    }

    public function test_reservation_service_is_case_insensitive_against_live_suborg_labels(): void
    {
        $this->seedAcmeWithUaeSuborg();

        $reservation = app(SubdomainReservation::class);

        $this->assertFalse($reservation->isAvailable('UAE'));
    }

    public function test_reservation_service_still_allows_a_non_colliding_candidate(): void
    {
        $this->seedAcmeWithUaeSuborg();

        $reservation = app(SubdomainReservation::class);

        $this->assertSame(SubdomainReservation::AVAILABLE, $reservation->status('ktm-traders'));
        $this->assertTrue($reservation->isAvailable('ktm-traders'));
    }

    public function test_check_subdomain_endpoint_blocks_a_candidate_colliding_with_a_live_suborg_label(): void
    {
        $this->seedAcmeWithUaeSuborg();

        $response = $this->get('http://'.$this->centralHost().'/signup/check-subdomain?value=uae');

        $response->assertOk();
        $response->assertJson(['value' => 'uae', 'available' => false]);
    }

    public function test_check_subdomain_endpoint_allows_a_non_colliding_candidate(): void
    {
        $this->seedAcmeWithUaeSuborg();

        $response = $this->get('http://'.$this->centralHost().'/signup/check-subdomain?value=ktm-traders');

        $response->assertOk();
        $response->assertJson(['value' => 'ktm-traders', 'available' => true]);
    }

    public function test_public_signup_cannot_create_a_tenant_colliding_with_a_live_suborg_label(): void
    {
        $this->seedAcmeWithUaeSuborg();
        Mail::fake();

        $response = $this->post('http://'.$this->centralHost().'/signup', [
            'organization_name' => 'Uae Trading',
            'admin_name' => 'Ram',
            'admin_email' => 'ram@uae.example',
            'chosen_subdomain' => 'uae',
            'terms_accepted' => '1',
        ]);

        $response->assertSessionHasErrors('chosen_subdomain');

        // The collision this test class exists to prevent never gets to
        // exist: no signup request (and therefore no tenant, since Signup-
        // VerifyController::verify() mints the tenant from a verified
        // SignupRequest) is created for the colliding label while the
        // sub-org label "uae" is live under "acme".
        $this->assertSame(0, SignupRequest::query()->where('chosen_subdomain', 'uae')->count());
        $this->assertNull(Tenant::query()->find('uae'));
        Mail::assertNothingSent();
    }

    public function test_public_signup_still_allows_a_non_colliding_subdomain(): void
    {
        $this->seedAcmeWithUaeSuborg();
        Mail::fake();

        $response = $this->post('http://'.$this->centralHost().'/signup', [
            'organization_name' => 'Ktm Traders',
            'admin_name' => 'Ram',
            'admin_email' => 'ram@ktm-traders.example',
            'chosen_subdomain' => 'ktm-traders',
            'terms_accepted' => '1',
        ]);

        $response->assertSessionHasNoErrors();
        $this->assertSame(1, SignupRequest::query()->where('chosen_subdomain', 'ktm-traders')->count());
    }
}
