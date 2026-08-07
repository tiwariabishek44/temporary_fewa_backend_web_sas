<?php

namespace Tests\Feature\Api\V1\NcdaBusinessDirectory;

use App\Models\AppSetting;
use App\Models\BusinessListing;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\NcdaBusinessCategory;
use App\Models\NcdaBusinessListing;
use App\Models\NcdaBusinessListingFieldDefinition;
use App\Models\NcdaBusinessListingFieldValue;
use App\Models\Province;
use App\Models\User;
use App\Support\Settings\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Regression cover for the two bugs the owner reported on the NCDA app:
 *
 *   1. "although i am business and just approved i am getting 'not applied'"
 *   2. "the business listing in the business is not showing own business"
 *
 * Both had ONE cause: NCDA ran both directory modules at once, so the member's
 * listing row can live in the LEGACY `business_listings` table while the NCDA
 * app reads `ncda_business_listings` only. A row in the wrong table is
 * indistinguishable from "never applied" and is absent from the directory.
 *
 * These tests pin the fix: a legacy-only listing must READ back with its true
 * status through `/api/v1/me/directory-listing`, must be ADOPTED into the fork
 * table on write (so it then appears in the directory), and must never produce
 * a duplicate listing.
 */
class LegacyListingFallbackTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        Event::fake([TenantCreated::class, TenantDeleted::class]);
        $tenant = $this->createTestTenant('ncda');
        tenancy()->initialize($tenant);

        // The tenant connection escapes RefreshDatabase's transaction (see the
        // note in MyNcdaBusinessListingApiTest) — clear what we assert on.
        NcdaBusinessListingFieldValue::query()->delete();
        NcdaBusinessListing::query()->delete();
        NcdaBusinessListingFieldDefinition::query()->delete();
        NcdaBusinessCategory::query()->delete();
        BusinessListing::query()->delete();
        AppSetting::query()->whereIn('key', [
            'modules.ncda_business_directory',
            'ncda_business_directory',
            'ncda_business_directory.audience_scope',
        ])->delete();

        $province = Province::firstOrCreate(['name_en' => 'Bagmati'], ['is_active' => true]);
        $district = District::firstOrCreate(
            ['province_id' => $province->id, 'name_en' => 'Kathmandu'],
            ['is_active' => true],
        );
        LocalLevel::firstOrCreate(
            ['district_id' => $district->id, 'name_en' => 'Kathmandu Metropolitan City'],
            ['type' => 'metropolitan', 'is_active' => true],
        );

        AppSetting::create(['key' => 'modules.ncda_business_directory', 'value_bool' => true]);
        AppSetting::create([
            'key' => 'ncda_business_directory',
            'value_json' => [
                'location_required_depth' => 'local_level',
                'gps_enabled' => false,
                'auto_approve' => false,
            ],
        ]);

        Settings::flushCache();
    }

    protected function tearDown(): void
    {
        if (tenancy()->initialized) {
            tenancy()->end();
        }
        parent::tearDown();
    }

    /**
     * THE BUG: an approved owner was told they had never applied, because their
     * row sits in `business_listings` and the endpoint only read the fork table.
     */
    public function test_approved_legacy_listing_is_not_reported_as_not_applied(): void
    {
        $user = User::factory()->create();
        BusinessListing::factory()->create([
            'user_id' => $user->id,
            'business_name' => 'Legacy Pharma',
            'status' => BusinessListing::STATUS_ACTIVE,
            'approved_at' => now(),
        ]);

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/me/directory-listing');

        $response->assertOk()
            // `listing: null` is precisely what the client renders as
            // "not applied" — the whole bug in one assertion.
            ->assertJsonPath('data.listing.business_name', 'Legacy Pharma')
            ->assertJsonPath('data.listing.status', BusinessListing::STATUS_ACTIVE);

        $this->assertNotNull($response->json('data.listing.approved_at'));
    }

    /** A fork row must still win outright — the fallback is a strict superset. */
    public function test_fork_listing_wins_when_the_member_has_both_rows(): void
    {
        $user = User::factory()->create();
        BusinessListing::factory()->create([
            'user_id' => $user->id,
            'business_name' => 'Legacy Twin',
        ]);
        NcdaBusinessListing::factory()->create([
            'user_id' => $user->id,
            'business_name' => 'Fork Row',
        ]);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/me/directory-listing')
            ->assertOk()
            ->assertJsonPath('data.listing.business_name', 'Fork Row');
    }

    /**
     * Writing adopts the legacy row into the fork table — which is what puts
     * the member's own business back into the directory listing.
     */
    public function test_update_adopts_the_legacy_row_and_it_then_appears_in_the_directory(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $legacy = BusinessListing::factory()->create([
            'user_id' => $user->id,
            'business_name' => 'Adopt Me',
            'status' => BusinessListing::STATUS_ACTIVE,
            'approved_at' => now(),
        ]);

        $this->assertDatabaseCount('ncda_business_listings', 0);

        $this->actingAs($user, 'sanctum')
            ->patchJson('/api/v1/me/directory-listing', ['phone_primary' => '+9779811111111'])
            ->assertOk()
            ->assertJsonPath('data.listing.phone_primary', '+9779811111111');

        // The row now exists in the fork table, still approved, still owned by
        // the same member — and the legacy original is untouched.
        $this->assertDatabaseHas('ncda_business_listings', [
            'user_id' => $user->id,
            'business_name' => 'Adopt Me',
            'status' => NcdaBusinessListing::STATUS_ACTIVE,
        ]);
        $this->assertDatabaseHas('business_listings', ['id' => $legacy->id]);

        // "own business is not showing in the business listing" — it is now.
        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/directory')
            ->assertOk()
            ->assertJsonFragment(['business_name' => 'Adopt Me']);
    }

    /** A legacy-only owner must not be able to create a SECOND listing. */
    public function test_store_conflicts_when_only_a_legacy_row_exists(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        BusinessListing::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user, 'sanctum')->postJson('/api/v1/me/directory-listing', [
            'business_name' => 'Duplicate Attempt',
            'phone_primary' => '+9779800000000',
            'province_id' => Province::value('id'),
            'district_id' => District::value('id'),
            'local_level_id' => LocalLevel::value('id'),
            'category_id' => NcdaBusinessCategory::factory()->create()->id,
            'banner_image' => UploadedFile::fake()->image('banner.jpg', 800, 200),
            'profile_image' => UploadedFile::fake()->image('profile.png', 200, 200),
        ])->assertStatus(409);

        $this->assertSame(1, NcdaBusinessListing::query()->where('user_id', $user->id)->count());
    }

    /**
     * The structured cascade is now the address: a submission without a local
     * level is rejected rather than silently stored with a half-address.
     */
    public function test_store_requires_the_full_location_cascade(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/v1/me/directory-listing', [
            'business_name' => 'No Location',
            'phone_primary' => '+9779800000000',
            'province_id' => Province::value('id'),
            'district_id' => District::value('id'),
            // local_level_id deliberately omitted
            'category_id' => NcdaBusinessCategory::factory()->create()->id,
            'banner_image' => UploadedFile::fake()->image('banner.jpg', 800, 200),
            'profile_image' => UploadedFile::fake()->image('profile.png', 200, 200),
        ]);

        // This API does NOT use Laravel's default validation envelope.
        // BaseApiRequest::failedValidation() re-wraps it as
        // ApiResponse::error(), whose real shape is a SINGULAR `error` object —
        // `{ data: null, meta: {…}, error: { code, message, details } }`
        // (App\Support\Api\ApiResponse::error(), app/Support/Api/ApiResponse.php:19-32).
        // Note this contradicts the `errors: []` array documented in CLAUDE.md;
        // the code is the contract. Assert the real thing — Laravel's
        // assertJsonValidationErrors() looks under a top-level `errors` key and
        // would pass or fail for entirely the wrong reason.
        $response->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');

        $this->assertArrayHasKey('local_level_id', $response->json('error.details'));

        $this->assertDatabaseCount('ncda_business_listings', 0);
    }

    /**
     * BACK-COMPAT: a shipped app still posts the retired free-text fields. They
     * must be ignored, never 422'd — otherwise every installed app breaks the
     * moment this deploys.
     */
    public function test_legacy_address_and_details_keys_are_accepted_and_ignored(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')->postJson('/api/v1/me/directory-listing', [
            'business_name' => 'Old Client',
            'phone_primary' => '+9779800000000',
            'province_id' => Province::value('id'),
            'district_id' => District::value('id'),
            'local_level_id' => LocalLevel::value('id'),
            'category_id' => NcdaBusinessCategory::factory()->create()->id,
            'banner_image' => UploadedFile::fake()->image('banner.jpg', 800, 200),
            'profile_image' => UploadedFile::fake()->image('profile.png', 200, 200),
            // Retired keys a pre-update app still sends:
            'address' => 'Old free-text address',
            'address_line' => 'Old free-text address',
            'details' => 'Some blurb',
            'details_en' => 'Some blurb',
            // A stale EAV definition id from a catalog fetched before the two
            // retired definitions were deleted — must be dropped, not rejected.
            'fields' => [
                ['field_definition_id' => 999999, 'value_text' => 'stale'],
            ],
        ])->assertCreated();

        $this->assertDatabaseHas('ncda_business_listings', [
            'user_id' => $user->id,
            'business_name' => 'Old Client',
        ]);
    }

    /** An unknown category filter is a 422, never a silently-unfiltered list. */
    public function test_unknown_category_filter_is_rejected_not_ignored(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/directory?category=no-such-category')
            ->assertStatus(422);
    }

    /** Slug is the preferred category key; the numeric id keeps working. */
    public function test_category_filter_accepts_slug_and_id(): void
    {
        $user = User::factory()->create();
        $category = NcdaBusinessCategory::factory()->create();

        NcdaBusinessListing::factory()->create([
            'business_name' => 'Categorised Co',
            'category_id' => $category->id,
            'status' => NcdaBusinessListing::STATUS_ACTIVE,
        ]);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/directory?category='.$category->slug)
            ->assertOk()
            ->assertJsonFragment(['business_name' => 'Categorised Co']);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/directory?category_id='.$category->id)
            ->assertOk()
            ->assertJsonFragment(['business_name' => 'Categorised Co']);
    }
}
