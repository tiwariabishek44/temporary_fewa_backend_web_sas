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
use App\Support\Settings\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Covers the authenticated member-scope CRUD for the singular
 * "my NCDA business listing" resource (fork of MyBusinessListingApiTest).
 * Mirrors the Livewire flow at [Form.php](app/Livewire/User/NcdaBusinessListing/Form.php).
 *
 * `ncda_business_directory` is a tenant-exclusive module (manifest
 * `only_tenants => ['ncda']`) — every test here runs inside an initialized
 * `ncda`-slug tenant so `module:ncda_business_directory` passes.
 */
class MyNcdaBusinessListingApiTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Pre-existing test infra: tenant API routes are domain-restricted via
        // PreventAccessFromCentralDomains + InitializeTenancyByDomainOrSubdomain
        // and the test host (`localhost`) is in `tenancy.central_domains`. Skip
        // the tenancy guards so route + controller logic can run in isolation.
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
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
        // SectorGateMiddlewareTest). Clear the tables this suite asserts counts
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
            'key' => 'modules.ncda_business_directory',
            'value_bool' => true,
        ]);

        // Settings: schema requires all three FKs as NOT NULL, so depth must be
        // local_level for fresh submissions to pass the DB constraint.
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

    public function test_show_returns_null_when_user_has_no_listing(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/me/directory-listing');

        $response->assertOk()->assertJsonPath('data.listing', null);
    }

    public function test_store_creates_listing_as_pending(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $province = Province::first();
        $district = District::first();

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/v1/me/directory-listing', [
            'business_name' => 'Naya Pasal',
            'phone_primary' => '+9779800000000',
            'province_id' => $province->id,
            'district_id' => $district->id,
            'local_level_id' => LocalLevel::first()->id,
            'category_id' => NcdaBusinessCategory::factory()->create()->id,
            // banner_image / profile_image are REQUIRED on create (fork
            // divergence — see StoreMyNcdaBusinessListingRequest docblock).
            'banner_image' => UploadedFile::fake()->image('banner.jpg', 800, 200),
            'profile_image' => UploadedFile::fake()->image('profile.png', 200, 200),
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.listing.business_name', 'Naya Pasal')
            ->assertJsonPath('data.listing.status', NcdaBusinessListing::STATUS_PENDING);

        $this->assertDatabaseHas('ncda_business_listings', [
            'user_id' => $user->id,
            'business_name' => 'Naya Pasal',
            'status' => NcdaBusinessListing::STATUS_PENDING,
        ]);
    }

    public function test_store_rejects_second_listing(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        NcdaBusinessListing::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/v1/me/directory-listing', [
            'business_name' => 'Second',
            'phone_primary' => '+9779811111111',
            'province_id' => Province::first()->id,
            'district_id' => District::first()->id,
            'local_level_id' => LocalLevel::first()->id,
            'category_id' => NcdaBusinessCategory::factory()->create()->id,
            'banner_image' => UploadedFile::fake()->image('banner.jpg', 800, 200),
            'profile_image' => UploadedFile::fake()->image('profile.png', 200, 200),
        ]);

        $response->assertStatus(409)->assertJsonPath('error.code', 'ALREADY_EXISTS');
    }

    public function test_store_persists_text_field_values(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $def = NcdaBusinessListingFieldDefinition::create([
            'key' => 'tagline',
            'label_en' => 'Tagline',
            'label_ne' => 'टैगलाइन',
            'type' => NcdaBusinessListingFieldDefinition::TYPE_TEXT,
            'is_required' => false,
            'is_public' => true,
            'sort_order' => 1,
        ]);

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/v1/me/directory-listing', [
            'business_name' => 'Field Co',
            'phone_primary' => '+9779812222222',
            'province_id' => Province::first()->id,
            'district_id' => District::first()->id,
            'local_level_id' => LocalLevel::first()->id,
            'category_id' => NcdaBusinessCategory::factory()->create()->id,
            'banner_image' => UploadedFile::fake()->image('banner.jpg', 800, 200),
            'profile_image' => UploadedFile::fake()->image('profile.png', 200, 200),
            'fields' => [
                ['field_definition_id' => $def->id, 'value_text' => 'Family-run grocery'],
            ],
        ]);

        $response->assertCreated();
        $this->assertDatabaseHas('ncda_business_listing_field_values', [
            'field_definition_id' => $def->id,
            'value_text' => 'Family-run grocery',
        ]);
    }

    /**
     * Regression: TYPE_URL / TYPE_TEXTAREA / TYPE_PHONE were silently writing
     * null because the switch in upsertFieldValues had no case for them and
     * no default. All three share the value_text column with text/email/select.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function textLikeFieldTypeProvider(): array
    {
        return [
            'url' => [NcdaBusinessListingFieldDefinition::TYPE_URL, 'https://facebook.com/abc'],
            'textarea' => [NcdaBusinessListingFieldDefinition::TYPE_TEXTAREA, "Multi-line\ndetails about the shop"],
            'phone' => [NcdaBusinessListingFieldDefinition::TYPE_PHONE, '+9779812345678'],
        ];
    }

    /**
     * @dataProvider textLikeFieldTypeProvider
     */
    public function test_store_persists_text_like_field_values(string $type, string $value): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $def = NcdaBusinessListingFieldDefinition::create([
            'key' => 'regression_'.$type,
            'label_en' => 'Regression '.$type,
            'label_ne' => 'Regression '.$type,
            'type' => $type,
            'is_required' => false,
            'is_public' => true,
            'sort_order' => 1,
        ]);

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/v1/me/directory-listing', [
            'business_name' => 'Regression Co '.$type,
            'phone_primary' => '+9779812222222',
            'province_id' => Province::first()->id,
            'district_id' => District::first()->id,
            'local_level_id' => LocalLevel::first()->id,
            'category_id' => NcdaBusinessCategory::factory()->create()->id,
            'banner_image' => UploadedFile::fake()->image('banner.jpg', 800, 200),
            'profile_image' => UploadedFile::fake()->image('profile.png', 200, 200),
            'fields' => [
                ['field_definition_id' => $def->id, 'value_text' => $value],
            ],
        ]);

        $response->assertCreated();
        $this->assertDatabaseHas('ncda_business_listing_field_values', [
            'field_definition_id' => $def->id,
            'value_text' => $value,
        ]);
    }

    public function test_update_changes_business_name_on_active_listing(): void
    {
        $user = User::factory()->create();
        $listing = NcdaBusinessListing::factory()->create([
            'user_id' => $user->id,
            'business_name' => 'Old Name',
        ]);

        $response = $this->actingAs($user, 'sanctum')->patchJson('/api/v1/me/directory-listing', [
            'business_name' => 'New Name',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.listing.business_name', 'New Name');

        $this->assertSame('New Name', $listing->fresh()->business_name);
    }

    public function test_update_resubmits_rejected_listing(): void
    {
        $user = User::factory()->create();
        NcdaBusinessListing::factory()->rejected()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user, 'sanctum')->patchJson('/api/v1/me/directory-listing', [
            'business_name' => 'Cleaned Up',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.listing.status', NcdaBusinessListing::STATUS_PENDING);
    }

    public function test_update_blocks_unlisted_status(): void
    {
        $user = User::factory()->create();
        NcdaBusinessListing::factory()->create([
            'user_id' => $user->id,
            'status' => NcdaBusinessListing::STATUS_UNLISTED,
            'unlisted_at' => now(),
        ]);

        $this->actingAs($user, 'sanctum')->patchJson('/api/v1/me/directory-listing', [
            'business_name' => 'Try Edit',
        ])->assertStatus(403)->assertJsonPath('error.code', 'UNLISTED');
    }

    public function test_destroy_removes_my_listing(): void
    {
        $user = User::factory()->create();
        $listing = NcdaBusinessListing::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user, 'sanctum')->deleteJson('/api/v1/me/directory-listing')
            ->assertOk()
            ->assertJsonPath('data.deleted', true);

        $this->assertDatabaseMissing('ncda_business_listings', ['id' => $listing->id]);
    }

    public function test_store_rejects_missing_category(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/me/directory-listing', [
            'business_name' => 'No Category Biz',
            'phone_primary' => '+9779800000050',
            'province_id' => Province::query()->value('id'),
            'district_id' => District::query()->value('id'),
            'local_level_id' => LocalLevel::query()->value('id'),
        ]);

        $response->assertStatus(422);
        $this->assertArrayHasKey('category_id', $response->json('error.details') ?? []);
    }

    public function test_store_persists_and_returns_category(): void
    {
        Storage::fake('public');
        $user = User::factory()->create(['is_member' => true]);
        $category = NcdaBusinessCategory::factory()->create(['name_en' => 'Retail']);
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/me/directory-listing', [
            'business_name' => 'Has Category Biz',
            'phone_primary' => '+9779800000051',
            'province_id' => Province::query()->value('id'),
            'district_id' => District::query()->value('id'),
            'local_level_id' => LocalLevel::query()->value('id'),
            'category_id' => $category->id,
            'banner_image' => UploadedFile::fake()->image('banner.jpg', 800, 200),
            'profile_image' => UploadedFile::fake()->image('profile.png', 200, 200),
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.listing.category.id', $category->id)
            ->assertJsonPath('data.listing.category.name', 'Retail');
    }

    public function test_unauthenticated_user_cannot_access_endpoints(): void
    {
        $this->getJson('/api/v1/me/directory-listing')->assertUnauthorized();
        $this->postJson('/api/v1/me/directory-listing', [])->assertUnauthorized();
        $this->patchJson('/api/v1/me/directory-listing', [])->assertUnauthorized();
        $this->deleteJson('/api/v1/me/directory-listing')->assertUnauthorized();
    }

    public function test_store_is_blocked_for_non_member_under_members_only_policy(): void
    {
        Storage::fake('public');
        AppSetting::query()->where('key', 'ncda_business_directory')->update([
            'value_json' => [
                'location_required_depth' => 'local_level',
                'gps_enabled' => false,
                'auto_approve' => false,
                'registration_eligibility' => 'members',
            ],
        ]);
        Settings::flushCache();

        $nonMember = User::factory()->create(['is_member' => false]);

        $response = $this->actingAs($nonMember, 'sanctum')
            ->postJson('/api/v1/me/directory-listing', $this->validCreatePayload());

        $response->assertStatus(403)
            ->assertJsonPath('error.code', 'REGISTRATION_NOT_ELIGIBLE');

        $this->assertDatabaseCount('ncda_business_listings', 0);
    }

    public function test_store_is_allowed_for_member_under_members_only_policy(): void
    {
        Storage::fake('public');
        AppSetting::query()->where('key', 'ncda_business_directory')->update([
            'value_json' => [
                'location_required_depth' => 'local_level',
                'gps_enabled' => false,
                'auto_approve' => false,
                'registration_eligibility' => 'members',
            ],
        ]);
        Settings::flushCache();

        $member = User::factory()->create(['is_member' => true]);

        $response = $this->actingAs($member, 'sanctum')
            ->postJson('/api/v1/me/directory-listing', $this->validCreatePayload());

        $response->assertStatus(201);
        $this->assertDatabaseCount('ncda_business_listings', 1);
    }

    public function test_store_is_allowed_for_non_member_under_default_open_policy(): void
    {
        Storage::fake('public');
        // setUp() creates the setting row WITHOUT registration_eligibility,
        // so the resolver defaults to `both` (open).
        $nonMember = User::factory()->create(['is_member' => false]);

        $response = $this->actingAs($nonMember, 'sanctum')
            ->postJson('/api/v1/me/directory-listing', $this->validCreatePayload());

        $response->assertStatus(201);
    }

    public function test_show_includes_open_eligibility_block_under_default_policy(): void
    {
        $user = User::factory()->create(['is_member' => false]);

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/me/directory-listing');

        $response->assertOk()
            ->assertJsonPath('data.eligibility.policy', 'open')
            ->assertJsonPath('data.eligibility.can_register', true)
            ->assertJsonPath('data.eligibility.reason_code', null);
    }

    public function test_show_includes_members_only_eligibility_block_for_non_member(): void
    {
        AppSetting::query()->where('key', 'ncda_business_directory')->update([
            'value_json' => [
                'location_required_depth' => 'local_level',
                'gps_enabled' => false,
                'auto_approve' => false,
                'registration_eligibility' => 'members',
            ],
        ]);
        Settings::flushCache();

        $nonMember = User::factory()->create(['is_member' => false]);

        $response = $this->actingAs($nonMember, 'sanctum')
            ->getJson('/api/v1/me/directory-listing');

        $response->assertOk()
            ->assertJsonPath('data.eligibility.policy', 'members')
            ->assertJsonPath('data.eligibility.can_register', false)
            ->assertJsonPath('data.eligibility.reason_code', 'members_only');
    }

    public function test_store_accepts_and_returns_fixed_images(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/v1/me/directory-listing', [
            'business_name' => 'Image Co',
            'phone_primary' => '+9779800000123',
            'province_id' => Province::first()->id,
            'district_id' => District::first()->id,
            'local_level_id' => LocalLevel::first()->id,
            'category_id' => NcdaBusinessCategory::factory()->create()->id,
            'banner_image' => UploadedFile::fake()->image('banner.jpg', 800, 200),
            'profile_image' => UploadedFile::fake()->image('profile.png', 200, 200),
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.listing.business_name', 'Image Co');

        $cover = $response->json('data.listing.cover_image_url');
        $banner = $response->json('data.listing.banner_image_url');
        $profile = $response->json('data.listing.profile_image_url');

        $this->assertNotNull($cover);
        $this->assertNotNull($profile);
        $this->assertSame($cover, $banner, 'cover_image_url and banner_image_url must alias the same file');

        $listing = NcdaBusinessListing::where('user_id', $user->id)->firstOrFail();
        $this->assertNotNull($listing->banner_path);
        $this->assertNotNull($listing->profile_image_path);
        Storage::disk('public')->assertExists($listing->banner_path);
        Storage::disk('public')->assertExists($listing->profile_image_path);
    }

    public function test_show_returns_fixed_image_url_keys(): void
    {
        $user = User::factory()->create();
        NcdaBusinessListing::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/me/directory-listing')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'listing' => ['cover_image_url', 'banner_image_url', 'profile_image_url'],
                ],
            ])
            ->assertJsonPath('data.listing.cover_image_url', null)
            ->assertJsonPath('data.listing.profile_image_url', null);
    }

    public function test_patch_replaces_banner_and_keeps_profile_when_profile_omitted(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $listing = NcdaBusinessListing::factory()->create([
            'user_id' => $user->id,
            'banner_path' => 'business-directory/seed/old-banner.jpg',
            'profile_image_path' => 'business-directory/seed/keep-profile.png',
        ]);

        $response = $this->actingAs($user, 'sanctum')->post('/api/v1/me/directory-listing', [
            '_method' => 'PATCH',
            'banner_image' => UploadedFile::fake()->image('new-banner.jpg', 800, 200),
        ]);

        $response->assertOk();

        $fresh = $listing->fresh();
        $this->assertNotSame('business-directory/seed/old-banner.jpg', $fresh->banner_path, 'banner should be replaced');
        $this->assertSame('business-directory/seed/keep-profile.png', $fresh->profile_image_path, 'profile must be untouched');
    }

    public function test_patch_without_images_keeps_existing(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $listing = NcdaBusinessListing::factory()->create([
            'user_id' => $user->id,
            'banner_path' => 'business-directory/seed/banner.jpg',
            'profile_image_path' => 'business-directory/seed/profile.png',
        ]);

        $this->actingAs($user, 'sanctum')->patchJson('/api/v1/me/directory-listing', [
            'business_name' => 'Renamed Only',
        ])->assertOk();

        $fresh = $listing->fresh();
        $this->assertSame('business-directory/seed/banner.jpg', $fresh->banner_path);
        $this->assertSame('business-directory/seed/profile.png', $fresh->profile_image_path);
    }

    public function test_resubmit_stores_new_banner_on_rejected_listing(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $listing = NcdaBusinessListing::factory()->rejected()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user, 'sanctum')->post('/api/v1/me/directory-listing', [
            '_method' => 'PATCH',
            'business_name' => 'Resubmitted Co',
            'banner_image' => UploadedFile::fake()->image('banner.jpg', 800, 200),
        ]);

        $response->assertOk()
            ->assertJsonPath('data.listing.status', NcdaBusinessListing::STATUS_PENDING);

        $fresh = $listing->fresh();
        $this->assertNotNull($fresh->banner_path);
        Storage::disk('public')->assertExists($fresh->banner_path);
    }

    public function test_store_rejects_non_image_banner_upload(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')->post('/api/v1/me/directory-listing', [
            'business_name' => 'Bad Upload',
            'phone_primary' => '+9779800000124',
            'province_id' => Province::first()->id,
            'district_id' => District::first()->id,
            'local_level_id' => LocalLevel::first()->id,
            'category_id' => NcdaBusinessCategory::factory()->create()->id,
            'banner_image' => UploadedFile::fake()->create('not-an-image.pdf', 100, 'application/pdf'),
        ]);

        $response->assertStatus(422);
        $this->assertArrayHasKey('banner_image', $response->json('error.details') ?? []);
    }

    /**
     * Regression: the mobile contract sends top-level `gps_lat` and `gps_lng`
     * on PATCH. Earlier, validation rules for these were registered only when
     * `ncda_business_directory.gps_enabled === true` in app_settings; when the
     * tenant had no such row (the namf default), the rules were never added
     * and `validated()` silently dropped the fields. The endpoint returned
     * 200 but the listing kept `gps: null` forever.
     *
     * GPS validation must always be on so the data either persists or fails
     * loudly with 422 — never silently disappear. The `gps_enabled` setting
     * legitimately gates the admin/Livewire UI toggle, not API storage.
     */
    public function test_update_persists_gps_lat_and_lng_even_when_gps_enabled_setting_is_false(): void
    {
        AppSetting::query()->where('key', 'ncda_business_directory')->update([
            'value_json' => [
                'location_required_depth' => 'local_level',
                'gps_enabled' => false,
                'auto_approve' => false,
            ],
        ]);
        Settings::flushCache();

        $user = User::factory()->create();
        $listing = NcdaBusinessListing::factory()->create([
            'user_id' => $user->id,
            'gps_lat' => null,
            'gps_lng' => null,
        ]);

        $response = $this->actingAs($user, 'sanctum')->patchJson('/api/v1/me/directory-listing', [
            'gps_lat' => 27.6840315,
            'gps_lng' => 85.3161097,
        ]);

        $response->assertOk();

        $fresh = $listing->fresh();
        $this->assertEqualsWithDelta(27.6840315, (float) $fresh->gps_lat, 0.000001);
        $this->assertEqualsWithDelta(85.3161097, (float) $fresh->gps_lng, 0.000001);
    }

    /**
     * @return array<string, mixed>
     */
    private function validCreatePayload(): array
    {
        return [
            'business_name' => 'Test Business',
            'phone_primary' => '+9779800000000',
            'category_id' => NcdaBusinessCategory::factory()->create()->id,
            'province_id' => Province::query()->value('id'),
            'district_id' => District::query()->value('id'),
            'local_level_id' => LocalLevel::query()->value('id'),
            // banner_image / profile_image are REQUIRED on create (fork
            // divergence — see StoreMyNcdaBusinessListingRequest docblock).
            // Callers must Storage::fake('public') before using this payload.
            'banner_image' => UploadedFile::fake()->image('banner.jpg', 800, 200),
            'profile_image' => UploadedFile::fake()->image('profile.png', 200, 200),
        ];
    }
}
