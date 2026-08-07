<?php

namespace Tests\Feature\BusinessDirectory;

use App\Http\Middleware\EnsureTenantNotSuspended;
use App\Http\Middleware\InitializeTenancyForWebRequests;
use App\Models\AppSetting;
use App\Models\BusinessListing;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\Province;
use App\Models\User;
use App\Support\Settings\Settings;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class PublicBusinessShowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Settings::flushCache();

        // tenant-web.php routes are domain-restricted (the test host
        // `localhost` is a central domain). Skip the tenancy guards so the
        // route + controller logic runs in isolation — same pattern as
        // BusinessDirectoryApiTest. With no tenant bound, CheckModuleEnabled
        // treats business_directory as enabled by default.
        $this->withoutMiddleware([
            InitializeTenancyForWebRequests::class,
            EnsureTenantNotSuspended::class,
            InitializeTenancyByDomainOrSubdomain::class,
            PreventAccessFromCentralDomains::class,
        ]);

        // Reference data the BusinessListing factory looks up.
        $province = Province::create(['name_en' => 'Bagmati', 'is_active' => true]);
        $district = District::create(['province_id' => $province->id, 'name_en' => 'Kathmandu', 'is_active' => true]);
        LocalLevel::create(['district_id' => $district->id, 'name_en' => 'KMC', 'type' => 'metropolitan', 'is_active' => true]);
    }

    public function test_active_listing_renders(): void
    {
        $listing = BusinessListing::factory()->create(['business_name' => 'Everest Store']);

        $this->get(route('public.business-directory.show', $listing))
            ->assertOk()
            ->assertSee('Everest Store', false);
    }

    public function test_pending_listing_returns_404(): void
    {
        $listing = BusinessListing::factory()->pending()->create();

        $this->get(route('public.business-directory.show', $listing))->assertNotFound();
    }

    public function test_public_disabled_returns_404(): void
    {
        $listing = BusinessListing::factory()->create();
        AppSetting::query()->updateOrCreate(
            ['key' => 'business_directory'],
            ['value_json' => ['public_enabled' => false]],
        );
        Settings::flushCache();

        $this->get(route('public.business-directory.show', $listing))->assertNotFound();
    }

    public function test_directory_index_links_to_detail_page(): void
    {
        $listing = BusinessListing::factory()->create(['business_name' => 'Everest Store']);

        // The directory index Livewire component is AudienceScope-gated to
        // registered users (default audience_scope = 'registered'), so the
        // request must be authenticated to reach the listing cards.
        $this->actingAs(User::factory()->create())
            ->get(route('public.business-directory.index'))
            ->assertOk()
            ->assertSee(route('public.business-directory.show', $listing), false);
    }

    public function test_business_page_has_breadcrumb_and_seo(): void
    {
        $listing = BusinessListing::factory()->create(['business_name' => 'Everest Store']);

        $response = $this->get(route('public.business-directory.show', $listing));

        $response->assertOk()
            ->assertSee(__('business_directory.public.breadcrumb_directory'), false)
            ->assertSee('<meta name="description" content="', false);

        // Page-specific meta description must contain the business name.
        $this->assertMatchesRegularExpression(
            '/<meta name="description" content="[^"]*Everest Store[^"]*"/',
            $response->getContent(),
        );
    }

    public function test_business_page_emits_localbusiness_json_ld(): void
    {
        $listing = BusinessListing::factory()->create(['business_name' => 'Everest Store']);

        $this->get(route('public.business-directory.show', $listing))
            ->assertOk()
            ->assertSee('application/ld+json', false)
            ->assertSee('"@type":"LocalBusiness"', false);
    }
}
