<?php

namespace Tests\Feature\NcdaBusinessDirectory;

use App\Http\Middleware\EnsureTenantNotSuspended;
use App\Http\Middleware\InitializeTenancyForWebRequests;
use App\Models\AppSetting;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\NcdaBusinessCategory;
use App\Models\NcdaBusinessListing;
use App\Models\NcdaBusinessListingFieldDefinition;
use App\Models\NcdaBusinessListingFieldValue;
use App\Models\Province;
use App\Models\User;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Fork of Tests\Feature\BusinessDirectory\PublicBusinessShowTest.
 *
 * These tests reference web routes (`public.ncda-business-directory.*`)
 * registered in Task 12 (routes/tenant-web.php + nav).
 *
 * Unlike the source `business_directory` module, `ncda_business_directory`
 * is a tenant-exclusive module (manifest `only_tenants => ['ncda']` — see
 * NcdaBusinessDirectoryGateTest): `Settings::isModuleEnabled()` returns FALSE
 * in central context (no tenant bound), so `withoutMiddleware`-ing the
 * tenancy guards (the pattern the source test uses) would make every request
 * 404 via `module:ncda_business_directory` regardless of route wiring. Every
 * test here must instead run inside a real, initialized `ncda`-slug tenant
 * with the module installed — same pattern as NcdaBusinessDirectoryApiTest.
 */
class PublicNcdaBusinessShowTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // tenant-web.php routes are domain-restricted (the test host
        // `localhost` is a central domain). Skip the tenancy DOMAIN guards
        // (not tenancy itself — we initialize tenancy manually below) so the
        // route + controller logic runs in isolation — same pattern as
        // NcdaBusinessDirectoryApiTest / PublicBusinessShowTest.
        $this->withoutMiddleware([
            InitializeTenancyForWebRequests::class,
            EnsureTenantNotSuspended::class,
            InitializeTenancyByDomainOrSubdomain::class,
            PreventAccessFromCentralDomains::class,
        ]);

        // Initialize a real 'ncda'-slug tenant so Settings::isModuleEnabled()'s
        // only_tenants allowlist check (tenant()->slug === 'ncda') passes.
        Event::fake([TenantCreated::class, TenantDeleted::class]);
        $tenant = $this->createTestTenant('ncda');
        tenancy()->initialize($tenant);

        // DatabaseTenancyBootstrapper reconnects the tenant ('mysql') connection
        // when tenancy()->initialize() runs, which drops it out of
        // RefreshDatabase's transaction wrapper — rows written on it survive
        // across test methods within this file (same constraint documented in
        // NcdaBusinessDirectoryApiTest). Clear the tables this suite asserts
        // against before seeding fresh fixtures.
        NcdaBusinessListingFieldValue::query()->delete();
        NcdaBusinessListing::query()->delete();
        NcdaBusinessListingFieldDefinition::query()->delete();
        NcdaBusinessCategory::query()->delete();
        AppSetting::query()->whereIn('key', [
            'modules.ncda_business_directory',
            'ncda_business_directory',
            'ncda_business_directory.audience_scope',
        ])->delete();

        Settings::flushCache();

        AppSetting::create([
            'key' => 'modules.ncda_business_directory',
            'value_bool' => true,
        ]);

        // Reference data the NcdaBusinessListing factory looks up.
        $province = Province::create(['name_en' => 'Bagmati', 'is_active' => true]);
        $district = District::create(['province_id' => $province->id, 'name_en' => 'Kathmandu', 'is_active' => true]);
        LocalLevel::create(['district_id' => $district->id, 'name_en' => 'KMC', 'type' => 'metropolitan', 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        if (tenancy()->initialized) {
            tenancy()->end();
        }
        parent::tearDown();
    }

    public function test_active_listing_renders(): void
    {
        $listing = NcdaBusinessListing::factory()->create(['business_name' => 'Everest Store']);

        $this->get(route('public.ncda-business-directory.show', $listing))
            ->assertOk()
            ->assertSee('Everest Store', false);
    }

    public function test_pending_listing_returns_404(): void
    {
        $listing = NcdaBusinessListing::factory()->pending()->create();

        $this->get(route('public.ncda-business-directory.show', $listing))->assertNotFound();
    }

    public function test_public_disabled_returns_404(): void
    {
        $listing = NcdaBusinessListing::factory()->create();
        AppSetting::query()->updateOrCreate(
            ['key' => 'ncda_business_directory'],
            ['value_json' => ['public_enabled' => false]],
        );
        Settings::flushCache();

        $this->get(route('public.ncda-business-directory.show', $listing))->assertNotFound();
    }

    public function test_directory_index_links_to_detail_page(): void
    {
        $listing = NcdaBusinessListing::factory()->create(['business_name' => 'Everest Store']);

        // The directory index Livewire component is AudienceScope-gated to
        // registered users (default audience_scope = 'registered'), so the
        // request must be authenticated to reach the listing cards.
        $this->actingAs(User::factory()->create())
            ->get(route('public.ncda-business-directory.index'))
            ->assertOk()
            ->assertSee(route('public.ncda-business-directory.show', $listing), false);
    }

    public function test_business_page_has_breadcrumb_and_seo(): void
    {
        $listing = NcdaBusinessListing::factory()->create(['business_name' => 'Everest Store']);

        $response = $this->get(route('public.ncda-business-directory.show', $listing));

        $response->assertOk()
            ->assertSee(__('ncda_business_directory.public.breadcrumb_directory'), false)
            ->assertSee('<meta name="description" content="', false);

        // Page-specific meta description must contain the business name.
        $this->assertMatchesRegularExpression(
            '/<meta name="description" content="[^"]*Everest Store[^"]*"/',
            $response->getContent(),
        );
    }

    public function test_business_page_emits_localbusiness_json_ld(): void
    {
        $listing = NcdaBusinessListing::factory()->create(['business_name' => 'Everest Store']);

        $this->get(route('public.ncda-business-directory.show', $listing))
            ->assertOk()
            ->assertSee('application/ld+json', false)
            ->assertSee('"@type":"LocalBusiness"', false);
    }
}
