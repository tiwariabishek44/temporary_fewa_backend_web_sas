<?php

namespace Tests\Feature\Api\V1\NcdaBusinessDirectory;

use App\Models\AppSetting;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\NcdaBusinessCategory;
use App\Models\NcdaBusinessListing;
use App\Models\NcdaBusinessListingFieldDefinition;
use App\Models\NcdaBusinessListingFieldValue;
use App\Models\Province;
use App\Models\User;
use App\Services\NcdaBusinessDirectory\SeedDefaultFieldDefinitions;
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
 * Nails the live e2e finding: a MULTIPART create on /api/v1/me/directory-listing
 * left `ncda_business_listing_field_values` EMPTY, even though the Flutter client
 * provably emits `fields[0][field_definition_id]=…&fields[0][value_text]=…`.
 * Fork of MyBusinessListingFieldsPersistenceTest.
 *
 * The suspect is the server's handling of bracketed multipart `fields[i][...]`
 * parts when files (banner_image/profile_image) are also present in the same
 * request — a known Laravel gotcha where FormRequest::validated() can drop the
 * non-file `fields` rows once UploadedFile instances are in the payload.
 *
 * This test reproduces that exact request shape:
 *   - module:ncda_business_directory enabled for an 'ncda'-slug tenant (this
 *     module is tenant-exclusive — only_tenants => ['ncda'] — so the route
 *     guard passes locally only inside an initialized ncda tenant),
 *   - default field definitions seeded (owner_name + facebook),
 *   - a member authenticated via Sanctum,
 *   - a multipart POST (files present ⇒ Laravel's test client sends
 *     multipart/form-data) carrying banner+profile images AND a nested
 *     `fields` array, with the required province/district/local_level cascade.
 *
 * It asserts the two field-value rows actually land in the DB.
 */
class MyNcdaBusinessListingFieldsPersistenceTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Tenant API routes are domain-restricted; the test host (localhost) is
        // a central domain. Skip the tenancy guards so route + controller logic
        // runs in isolation — but DELIBERATELY keep the module:ncda_business_directory
        // guard active and satisfy it below, because that guard is part of the
        // real request path the mobile client hits.
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        // ncda_business_directory is tenant-exclusive (only_tenants =>
        // ['ncda']) — initialize a real 'ncda'-slug tenant so
        // Settings::isModuleEnabled() allowlist check passes.
        Event::fake([TenantCreated::class, TenantDeleted::class]);
        $tenant = $this->createTestTenant('ncda');
        tenancy()->initialize($tenant);

        // DatabaseTenancyBootstrapper reconnects the tenant ('mysql') connection
        // when tenancy()->initialize() runs, which drops it out of
        // RefreshDatabase's transaction wrapper — rows written on it survive
        // across test methods within this file (same constraint documented in
        // SectorGateMiddlewareTest). Clear the tables this suite asserts counts
        // against before seeding fresh fixtures.
        NcdaBusinessListingFieldValue::query()->delete();
        NcdaBusinessListing::query()->delete();
        NcdaBusinessListingFieldDefinition::query()->delete();
        NcdaBusinessCategory::query()->delete();

        // Enable the ncda_business_directory module via the app_settings mirror
        // that CheckModuleEnabled reads (Settings::isModuleEnabled). This is the
        // key to getting past the local 403 that has blocked tenant-API tests.
        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.ncda_business_directory'],
            ['value_bool' => true, 'value_string' => null, 'value_int' => null, 'value_json' => null],
        );
        // Default (non-members-only) registration policy keeps every
        // authenticated user eligible to register.
        AppSetting::query()->updateOrCreate(
            ['key' => 'ncda_business_directory'],
            ['value_json' => [
                'location_required_depth' => 'local_level',
                'gps_enabled' => true,
                'auto_approve' => false,
                'registration_eligibility' => 'both',
            ]],
        );

        // Location reference data. Since 2026-07-14 the province/district/
        // local_level cascade is REQUIRED on create (it replaced the retired
        // free-text address field), so every POST below must carry a real one.
        $province = Province::firstOrCreate(['name_en' => 'Bagmati'], ['is_active' => true]);
        $district = District::firstOrCreate(
            ['province_id' => $province->id, 'name_en' => 'Kathmandu'],
            ['is_active' => true],
        );
        LocalLevel::firstOrCreate(
            ['district_id' => $district->id, 'name_en' => 'Kathmandu Metropolitan City'],
            ['type' => 'metropolitan', 'is_active' => true],
        );
        Settings::flushCache();

        // Seed the default field definitions so owner_name + facebook exist.
        app(SeedDefaultFieldDefinitions::class)->run();
    }

    protected function tearDown(): void
    {
        if (tenancy()->initialized) {
            tenancy()->end();
        }
        parent::tearDown();
    }

    public function test_multipart_create_persists_custom_field_values(): void
    {
        Storage::fake('public');

        $user = User::factory()->create(['is_member' => true]);

        $ownerId = NcdaBusinessListingFieldDefinition::query()->where('key', 'owner_name')->value('id');
        $facebookId = NcdaBusinessListingFieldDefinition::query()->where('key', 'facebook')->value('id');

        $this->assertNotNull($ownerId, 'owner_name field definition must be seeded');
        $this->assertNotNull($facebookId, 'facebook field definition must be seeded');

        // Multipart create: files present ⇒ the test client encodes the whole
        // request as multipart/form-data, so the nested `fields` array travels
        // as bracketed parts (fields[0][field_definition_id], …) — exactly the
        // mobile request shape under investigation. GPS is additive — it no
        // longer substitutes for the location cascade, which is required.
        $response = $this->actingAs($user, 'sanctum')->post('/api/v1/me/directory-listing', [
            'business_name' => 'Multipart Pasal',
            'phone_primary' => '+9779800000123',
            'category_id' => NcdaBusinessCategory::factory()->create()->id,
            'province_id' => Province::value('id'),
            'district_id' => District::value('id'),
            'local_level_id' => LocalLevel::value('id'),
            'gps_lat' => '27.7172',
            'gps_lng' => '85.3240',
            'banner_image' => UploadedFile::fake()->image('banner.jpg', 800, 200),
            'profile_image' => UploadedFile::fake()->image('profile.png', 200, 200),
            'fields' => [
                ['field_definition_id' => $ownerId, 'value_text' => 'Ram Bahadur'],
                ['field_definition_id' => $facebookId, 'value_text' => 'https://facebook.com/x'],
            ],
        ]);

        $response->assertCreated();

        $listing = NcdaBusinessListing::query()->where('user_id', $user->id)->firstOrFail();
        // The structured cascade IS the address now — it must round-trip. (This
        // test previously asserted all three were NULL, encoding the GPS-only
        // contract that the 2026-07-14 change deliberately retired.)
        $this->assertSame(Province::value('id'), $listing->province_id);
        $this->assertSame(District::value('id'), $listing->district_id);
        $this->assertSame(LocalLevel::value('id'), $listing->local_level_id);

        // Proof the request was genuinely multipart: banner_image/profile_image
        // are `required|file|image`, so a non-multipart (JSON) request would
        // have 422'd. Their stored paths confirm real file uploads travelled
        // alongside the bracketed `fields[]` parts.
        $this->assertNotNull($listing->banner_path);
        $this->assertNotNull($listing->profile_image_path);
        Storage::disk('public')->assertExists($listing->banner_path);
        Storage::disk('public')->assertExists($listing->profile_image_path);

        // THE CRUX: the two custom field values must have persisted, mapping
        // field_definition_id → value_text correctly.
        $this->assertDatabaseHas('ncda_business_listing_field_values', [
            'listing_id' => $listing->id,
            'field_definition_id' => $ownerId,
            'value_text' => 'Ram Bahadur',
        ]);
        $this->assertDatabaseHas('ncda_business_listing_field_values', [
            'listing_id' => $listing->id,
            'field_definition_id' => $facebookId,
            'value_text' => 'https://facebook.com/x',
        ]);

        // Exactly two custom values written — no silent drops, no extras.
        $this->assertSame(
            2,
            $listing->fieldValues()->count(),
            'Both multipart field rows must persist.',
        );
    }

    /**
     * Even more faithful to the wire: over real multipart/form-data EVERY scalar
     * arrives as a STRING (HTTP form encoding has no types), so field ids come
     * through as "5" not 5. This guards that the string→int coercion on
     * field_definition_id still resolves the definition and persists the value
     * (a plausible failure mode if the server compared a string id strictly).
     */
    public function test_multipart_create_persists_when_field_id_is_a_string(): void
    {
        Storage::fake('public');

        $user = User::factory()->create(['is_member' => true]);
        $ownerId = NcdaBusinessListingFieldDefinition::query()->where('key', 'owner_name')->value('id');

        $response = $this->actingAs($user, 'sanctum')->post('/api/v1/me/directory-listing', [
            'business_name' => 'Stringy Pasal',
            'phone_primary' => '+9779800000124',
            'category_id' => NcdaBusinessCategory::factory()->create()->id,
            'province_id' => Province::value('id'),
            'district_id' => District::value('id'),
            'local_level_id' => LocalLevel::value('id'),
            'gps_lat' => '27.7172',
            'gps_lng' => '85.3240',
            'banner_image' => UploadedFile::fake()->image('banner.jpg', 800, 200),
            'profile_image' => UploadedFile::fake()->image('profile.png', 200, 200),
            'fields' => [
                // field_definition_id as a STRING, mirroring HTTP form encoding.
                ['field_definition_id' => (string) $ownerId, 'value_text' => 'Sita Devi'],
            ],
        ]);

        $response->assertCreated();

        $listing = NcdaBusinessListing::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertDatabaseHas('ncda_business_listing_field_values', [
            'listing_id' => $listing->id,
            'field_definition_id' => $ownerId,
            'value_text' => 'Sita Devi',
        ]);
    }
}
