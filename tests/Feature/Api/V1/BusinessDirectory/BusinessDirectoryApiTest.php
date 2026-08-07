<?php

namespace Tests\Feature\Api\V1\BusinessDirectory;

use App\Models\AppSetting;
use App\Models\BusinessCategory;
use App\Models\BusinessListing;
use App\Models\BusinessListingFieldDefinition;
use App\Models\BusinessListingFieldValue;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\Province;
use App\Models\User;
use App\Support\Settings\Settings;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Covers the public surface of the Business Directory API registered in
 * [tenant-api.php](routes/tenant-api.php). All endpoints are module-gated
 * by `business_directory` and honour the `business_directory.public_enabled`
 * kill switch. The `index` and `show` endpoints are additionally gated by
 * `AudienceScope` to registered users, so those tests authenticate; the
 * `fields` endpoint and the kill-switch path stay anonymous.
 */
class BusinessDirectoryApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Settings::flushCache();

        // Pre-existing test infra: tenant API routes are domain-restricted via
        // PreventAccessFromCentralDomains + InitializeTenancyByDomainOrSubdomain
        // and the test host (`localhost`) is in `tenancy.central_domains`. Skip
        // the tenancy guards so route + controller logic can run in isolation.
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        $province = Province::create(['name_en' => 'Bagmati', 'is_active' => true]);
        $district = District::create([
            'province_id' => $province->id,
            'name_en' => 'Kathmandu',
            'is_active' => true,
        ]);
        LocalLevel::create([
            'district_id' => $district->id,
            'name_en' => 'Kathmandu Metropolitan City',
            'type' => 'metropolitan',
            'is_active' => true,
        ]);

        AppSetting::create([
            'key' => 'modules.business_directory',
            'value_bool' => true,
        ]);
    }

    public function test_index_returns_only_active_listings_with_pagination(): void
    {
        BusinessListing::factory()->count(3)->create();
        BusinessListing::factory()->pending()->create();
        BusinessListing::factory()->rejected()->create();

        // index is AudienceScope-gated to registered users; the mobile
        // app always calls it with a Bearer token.
        \Laravel\Sanctum\Sanctum::actingAs(\App\Models\User::factory()->create());

        $response = $this->getJson('/api/v1/businesses?page_size=10');

        $response->assertOk()
            ->assertJsonPath('meta.total', 3)
            ->assertJsonCount(3, 'data.items')
            ->assertJsonStructure([
                'data' => ['items' => [['id', 'slug', 'business_name', 'status', 'cover_image_url', 'banner_image_url', 'profile_image_url', 'location', 'fields']]],
                'meta' => ['page', 'page_size', 'total', 'total_pages'],
            ]);
    }

    public function test_index_filters_by_search_and_province(): void
    {
        $province = Province::first();
        $other = Province::create(['name_en' => 'Lumbini', 'is_active' => true]);
        $otherDistrict = District::create(['province_id' => $other->id, 'name_en' => 'Rupandehi', 'is_active' => true]);
        LocalLevel::create(['district_id' => $otherDistrict->id, 'name_en' => 'Butwal', 'type' => 'sub_metropolitan', 'is_active' => true]);

        BusinessListing::factory()->create(['business_name' => 'Himalayan Trek']);
        BusinessListing::factory()->create([
            'business_name' => 'Lumbini Tours',
            'province_id' => $other->id,
            'district_id' => $otherDistrict->id,
            'local_level_id' => LocalLevel::where('district_id', $otherDistrict->id)->value('id'),
        ]);

        \Laravel\Sanctum\Sanctum::actingAs(\App\Models\User::factory()->create());

        $response = $this->getJson('/api/v1/businesses?search=Himalayan');
        $response->assertOk()->assertJsonPath('meta.total', 1);

        $response2 = $this->getJson('/api/v1/businesses?province_id='.$other->id);
        $response2->assertOk()->assertJsonPath('meta.total', 1);
        $this->assertSame('Lumbini Tours', $response2->json('data.items.0.business_name'));
    }

    public function test_index_returns_404_when_public_disabled(): void
    {
        AppSetting::create([
            'key' => 'business_directory',
            'value_json' => ['public_enabled' => false],
        ]);

        $this->getJson('/api/v1/businesses')->assertNotFound();
    }

    public function test_show_returns_active_listing_with_fields(): void
    {
        $listing = BusinessListing::factory()->create(['business_name' => 'Pasal Shop']);

        $textDef = BusinessListingFieldDefinition::create([
            'key' => 'description',
            'label_en' => 'Description',
            'label_ne' => 'विवरण',
            'type' => BusinessListingFieldDefinition::TYPE_TEXT,
            'is_required' => false,
            'is_public' => true,
            'sort_order' => 1,
        ]);

        BusinessListingFieldValue::create([
            'listing_id' => $listing->id,
            'field_definition_id' => $textDef->id,
            'value_text' => 'Family-run grocery',
        ]);

        \Laravel\Sanctum\Sanctum::actingAs(\App\Models\User::factory()->create());

        $response = $this->getJson("/api/v1/businesses/{$listing->id}");

        $response->assertOk()
            ->assertJsonPath('data.listing.business_name', 'Pasal Shop')
            ->assertJsonPath('data.listing.fields.0.key', 'description')
            ->assertJsonPath('data.listing.fields.0.value', 'Family-run grocery');
    }

    /**
     * Mobile-app contract: the show endpoint must surface the owning user's
     * id as `owner_user_id` so the app can open a DM with the listing owner
     * via the existing `POST /api/v1/chats` flow (recipient_type=user). The
     * `user_id` column already exists on BusinessListing; this asserts the
     * serializer emits it (and that the value matches the owning user).
     */
    public function test_show_exposes_owner_user_id_matching_listing_owner(): void
    {
        $owner = User::factory()->create();
        $listing = BusinessListing::factory()->create(['user_id' => $owner->id]);

        \Laravel\Sanctum\Sanctum::actingAs(User::factory()->create());

        $this->getJson("/api/v1/businesses/{$listing->id}")
            ->assertOk()
            ->assertJsonPath('data.listing.owner_user_id', $owner->id);
    }

    /**
     * Same field must also appear in the index payload — the mobile app uses
     * the same resource serializer for both the list and the detail screens,
     * so the field comes along for free, but we lock the contract here too.
     */
    public function test_index_items_expose_owner_user_id(): void
    {
        $owner = User::factory()->create();
        BusinessListing::factory()->create(['user_id' => $owner->id]);

        \Laravel\Sanctum\Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/businesses?page_size=10')
            ->assertOk()
            ->assertJsonPath('data.items.0.owner_user_id', $owner->id);
    }

    public function test_show_returns_404_for_non_active_listing(): void
    {
        $listing = BusinessListing::factory()->pending()->create();

        \Laravel\Sanctum\Sanctum::actingAs(\App\Models\User::factory()->create());

        $this->getJson("/api/v1/businesses/{$listing->id}")
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');
    }

    public function test_categories_endpoint_returns_active_categories(): void
    {
        BusinessCategory::factory()->create(['name_en' => 'Retail']);
        BusinessCategory::factory()->create(['name_en' => 'Suppliers']);
        BusinessCategory::factory()->inactive()->create(['name_en' => 'Hidden']);

        $response = $this->getJson('/api/v1/businesses/categories');

        $response->assertOk()
            ->assertJsonPath('meta.count', 2)
            ->assertJsonStructure(['data' => ['items' => [['id', 'name', 'slug']]]]);
    }

    public function test_index_filters_by_category(): void
    {
        $retail = BusinessCategory::factory()->create(['name_en' => 'Retail']);
        $suppliers = BusinessCategory::factory()->create(['name_en' => 'Suppliers']);

        BusinessListing::factory()->create(['business_name' => 'Retail One', 'category_id' => $retail->id]);
        BusinessListing::factory()->create(['business_name' => 'Supplier One', 'category_id' => $suppliers->id]);

        // The directory index is gated by AudienceScope (registered users
        // only) — the ncda app always calls it with a Bearer token, so the
        // test authenticates to mirror real usage.
        \Laravel\Sanctum\Sanctum::actingAs(\App\Models\User::factory()->create());

        $response = $this->getJson('/api/v1/businesses?category_id='.$retail->id);

        $response->assertOk()->assertJsonPath('meta.total', 1);
        $this->assertSame('Retail One', $response->json('data.items.0.business_name'));
        $this->assertSame($retail->id, $response->json('data.items.0.category.id'));
    }

    public function test_fields_returns_public_definitions_only(): void
    {
        BusinessListingFieldDefinition::create([
            'key' => 'website',
            'label_en' => 'Website',
            'label_ne' => 'वेबसाइट',
            'type' => BusinessListingFieldDefinition::TYPE_URL,
            'is_required' => false,
            'is_public' => true,
            'sort_order' => 1,
        ]);
        BusinessListingFieldDefinition::create([
            'key' => 'internal_note',
            'label_en' => 'Internal Note',
            'label_ne' => 'आन्तरिक टिप्पणी',
            'type' => BusinessListingFieldDefinition::TYPE_TEXT,
            'is_required' => false,
            'is_public' => false,
            'sort_order' => 2,
        ]);

        $response = $this->getJson('/api/v1/businesses/fields');

        $response->assertOk()
            ->assertJsonPath('meta.count', 1)
            ->assertJsonPath('data.items.0.key', 'website');
    }

    /**
     * Regression: the mobile app authenticates with a Bearer token (Sanctum)
     * but these routes are NOT in `auth:sanctum`. `$request->user()` defaults
     * to the `web` (session) guard and returns null even when a valid token
     * is sent, so `AudienceScope::userCanSee(null, ...)` returns false and
     * the list silently returns empty. The controller must explicitly resolve
     * via Sanctum.
     *
     * Uses a real `Authorization: Bearer ...` header (not `Sanctum::actingAs`,
     * which masks this bug by forcing `auth()->shouldUse('sanctum')`).
     */
    public function test_index_resolves_user_from_bearer_token_for_audience_scope_gate(): void
    {
        BusinessListing::factory()->count(2)->create();

        $user = User::factory()->create();
        $token = $user->createToken('mobile')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/businesses');

        $response->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonCount(2, 'data.items');
    }

    /**
     * Regression: same Bearer-token resolution issue on the show endpoint.
     * Without the fix, this returns 403 BUSINESS_DIRECTORY_MEMBERS_ONLY
     * even though `audience_scope` defaults to `registered` (which should
     * allow any authenticated user).
     */
    public function test_show_resolves_user_from_bearer_token_for_audience_scope_gate(): void
    {
        $listing = BusinessListing::factory()->create(['business_name' => 'Bearer Cafe']);

        $user = User::factory()->create();
        $token = $user->createToken('mobile')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson("/api/v1/businesses/{$listing->id}");

        $response->assertOk()
            ->assertJsonPath('data.listing.business_name', 'Bearer Cafe');
    }
}
