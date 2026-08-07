<?php

namespace Tests\Feature\Api\V1\BusinessDirectory;

use App\Models\AppSetting;
use App\Models\BusinessListing;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\Province;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Covers GET /api/v1/business-directory/nearby/gps.
 *
 * All coordinates are set relative to a fixed "user position" of
 * lat=27.7172, lng=85.3240 (central Kathmandu) so distance ordering
 * is deterministic across test runs.
 */
class NearbyBusinessApiTest extends TestCase
{
    use RefreshDatabase;

    private const USER_LAT = 27.7172;

    private const USER_LNG = 85.3240;

    // ~90 m north of user position
    private const CLOSE_LAT = 27.7180;

    private const CLOSE_LNG = 85.3242;

    // ~4.8 km north-east of user position
    private const FAR_LAT = 27.7500;

    private const FAR_LNG = 85.3500;

    protected function setUp(): void
    {
        parent::setUp();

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
    }

    private function nearbyUrl(array $params = []): string
    {
        $defaults = ['lat' => self::USER_LAT, 'lng' => self::USER_LNG];

        return '/api/v1/business-directory/nearby/gps?'.http_build_query(array_merge($defaults, $params));
    }

    // -----------------------------------------------------------------------
    // Happy path
    // -----------------------------------------------------------------------

    public function test_returns_active_gps_listings_sorted_by_distance_ascending(): void
    {
        BusinessListing::factory()->withGps(self::FAR_LAT, self::FAR_LNG)->create(['business_name' => 'Far Shop']);
        BusinessListing::factory()->withGps(self::CLOSE_LAT, self::CLOSE_LNG)->create(['business_name' => 'Close Shop']);

        $response = $this->getJson($this->nearbyUrl());

        $response->assertOk()
            ->assertJsonPath('meta.count', 2)
            ->assertJsonPath('data.items.0.business_name', 'Close Shop')
            ->assertJsonPath('data.items.1.business_name', 'Far Shop');
    }

    public function test_response_structure_is_correct(): void
    {
        BusinessListing::factory()->withGps(self::CLOSE_LAT, self::CLOSE_LNG)->create();

        $response = $this->getJson($this->nearbyUrl());

        $response->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'items' => [[
                        'id', 'slug', 'business_name', 'phone_primary',
                        'gps' => ['lat', 'lng'],
                        'distance_m',
                        'location' => ['province', 'district', 'local_level'],
                        'cover_image_url', 'banner_image_url', 'profile_image_url',
                    ]],
                ],
                'meta' => ['count', 'centre' => ['lat', 'lng'], 'next_cursor', 'prev_cursor'],
                'error',
            ]);
    }

    public function test_distance_m_is_a_non_negative_integer(): void
    {
        BusinessListing::factory()->withGps(self::CLOSE_LAT, self::CLOSE_LNG)->create();

        $response = $this->getJson($this->nearbyUrl());

        $distance = $response->json('data.items.0.distance_m');
        $this->assertIsInt($distance);
        $this->assertGreaterThanOrEqual(0, $distance);
    }

    public function test_centre_echoes_back_caller_lat_lng(): void
    {
        $response = $this->getJson($this->nearbyUrl());

        $response->assertOk()
            ->assertJsonPath('meta.centre.lat', self::USER_LAT)
            ->assertJsonPath('meta.centre.lng', self::USER_LNG);
    }

    public function test_prev_cursor_is_always_null(): void
    {
        BusinessListing::factory()->withGps(self::CLOSE_LAT, self::CLOSE_LNG)->create();

        $response = $this->getJson($this->nearbyUrl());

        $response->assertOk()->assertJsonPath('meta.prev_cursor', null);
    }

    public function test_cover_image_url_is_null_when_no_banner(): void
    {
        // A listing without images returns null for all three image keys.
        BusinessListing::factory()->withGps(self::CLOSE_LAT, self::CLOSE_LNG)->create();

        $response = $this->getJson($this->nearbyUrl());

        $response->assertOk()
            ->assertJsonPath('data.items.0.cover_image_url', null)
            ->assertJsonPath('data.items.0.banner_image_url', null)
            ->assertJsonPath('data.items.0.profile_image_url', null);
    }

    public function test_returns_banner_and_profile_urls_when_set(): void
    {
        BusinessListing::factory()->withGps(self::CLOSE_LAT, self::CLOSE_LNG)->create([
            'banner_path' => 'business-directory/9/banner.jpg',
            'profile_image_path' => 'business-directory/9/profile.png',
        ]);

        $response = $this->getJson($this->nearbyUrl());

        $cover = $response->json('data.items.0.cover_image_url');
        $banner = $response->json('data.items.0.banner_image_url');
        $profile = $response->json('data.items.0.profile_image_url');

        $this->assertNotNull($cover);
        $this->assertSame($cover, $banner);
        $this->assertStringContainsString('business-directory/9/banner.jpg', $cover);
        $this->assertStringContainsString('business-directory/9/profile.png', $profile);
    }

    // -----------------------------------------------------------------------
    // Filtering
    // -----------------------------------------------------------------------

    public function test_excludes_listings_without_gps_coordinates(): void
    {
        BusinessListing::factory()->withGps(self::CLOSE_LAT, self::CLOSE_LNG)->create(['business_name' => 'Has GPS']);
        BusinessListing::factory()->create(['business_name' => 'No GPS', 'gps_lat' => null, 'gps_lng' => null]);

        $response = $this->getJson($this->nearbyUrl());

        $response->assertOk()
            ->assertJsonPath('meta.count', 1)
            ->assertJsonPath('data.items.0.business_name', 'Has GPS');
    }

    public function test_excludes_pending_listings(): void
    {
        BusinessListing::factory()->withGps(self::CLOSE_LAT, self::CLOSE_LNG)->pending()->create();

        $response = $this->getJson($this->nearbyUrl());

        $response->assertOk()->assertJsonPath('meta.count', 0);
    }

    public function test_excludes_rejected_listings(): void
    {
        BusinessListing::factory()->withGps(self::CLOSE_LAT, self::CLOSE_LNG)->rejected()->create();

        $response = $this->getJson($this->nearbyUrl());

        $response->assertOk()->assertJsonPath('meta.count', 0);
    }

    public function test_returns_empty_when_no_listings_have_gps(): void
    {
        BusinessListing::factory()->count(3)->create(); // all have gps_lat=null

        $response = $this->getJson($this->nearbyUrl());

        $response->assertOk()->assertJsonPath('meta.count', 0);
    }

    // -----------------------------------------------------------------------
    // Kill-switch
    // -----------------------------------------------------------------------

    public function test_returns_404_when_public_disabled_via_kill_switch(): void
    {
        AppSetting::create([
            'key' => 'business_directory',
            'value_json' => ['public_enabled' => false],
        ]);

        $this->getJson($this->nearbyUrl())->assertNotFound();
    }

    public function test_returns_200_when_kill_switch_is_absent(): void
    {
        // No AppSetting row → default is enabled
        $response = $this->getJson($this->nearbyUrl());

        $response->assertOk();
    }

    // -----------------------------------------------------------------------
    // Validation
    // -----------------------------------------------------------------------

    public function test_missing_lat_returns_422(): void
    {
        $response = $this->getJson('/api/v1/business-directory/nearby/gps?lng='.self::USER_LNG);
        $response->assertUnprocessable();
        $this->assertArrayHasKey('lat', $response->json('error.details'));
    }

    public function test_missing_lng_returns_422(): void
    {
        $response = $this->getJson('/api/v1/business-directory/nearby/gps?lat='.self::USER_LAT);
        $response->assertUnprocessable();
        $this->assertArrayHasKey('lng', $response->json('error.details'));
    }

    public function test_lat_out_of_range_returns_422(): void
    {
        $response = $this->getJson($this->nearbyUrl(['lat' => 91.0]));
        $response->assertUnprocessable();
        $this->assertArrayHasKey('lat', $response->json('error.details'));
    }

    public function test_lng_out_of_range_returns_422(): void
    {
        $response = $this->getJson($this->nearbyUrl(['lng' => -181.0]));
        $response->assertUnprocessable();
        $this->assertArrayHasKey('lng', $response->json('error.details'));
    }

    public function test_limit_below_minimum_returns_422(): void
    {
        $response = $this->getJson($this->nearbyUrl(['limit' => 4]));
        $response->assertUnprocessable();
        $this->assertArrayHasKey('limit', $response->json('error.details'));
    }

    public function test_limit_above_maximum_returns_422(): void
    {
        $response = $this->getJson($this->nearbyUrl(['limit' => 51]));
        $response->assertUnprocessable();
        $this->assertArrayHasKey('limit', $response->json('error.details'));
    }

    // -----------------------------------------------------------------------
    // Cursor pagination
    // -----------------------------------------------------------------------

    public function test_cursor_pagination_returns_next_page(): void
    {
        // Six listings at increasing distances — minimum valid limit is 5, so
        // page 1 returns 5 items with a next_cursor, page 2 returns the 6th.
        BusinessListing::factory()->withGps(self::CLOSE_LAT, self::CLOSE_LNG)->create(['business_name' => 'First']);
        BusinessListing::factory()->withGps(27.7190, 85.3243)->create(['business_name' => 'Second']);
        BusinessListing::factory()->withGps(27.7200, 85.3244)->create(['business_name' => 'Third']);
        BusinessListing::factory()->withGps(27.7210, 85.3245)->create(['business_name' => 'Fourth']);
        BusinessListing::factory()->withGps(27.7300, 85.3300)->create(['business_name' => 'Fifth']);
        BusinessListing::factory()->withGps(self::FAR_LAT, self::FAR_LNG)->create(['business_name' => 'Sixth']);

        // Page 1: limit=5
        $page1 = $this->getJson($this->nearbyUrl(['limit' => 5]));
        $page1->assertOk()->assertJsonPath('meta.count', 5);

        $nextCursor = $page1->json('meta.next_cursor');
        $this->assertNotNull($nextCursor, 'next_cursor should be non-null when more results exist');

        // Page 2: cursor — should return the remaining 1 item
        $page2 = $this->getJson($this->nearbyUrl(['limit' => 5, 'cursor' => $nextCursor]));
        $page2->assertOk()
            ->assertJsonPath('meta.count', 1)
            ->assertJsonPath('data.items.0.business_name', 'Sixth')
            ->assertJsonPath('meta.next_cursor', null);
    }

    public function test_next_cursor_is_null_on_last_page(): void
    {
        BusinessListing::factory()->withGps(self::CLOSE_LAT, self::CLOSE_LNG)->create();

        $response = $this->getJson($this->nearbyUrl(['limit' => 20]));

        $response->assertOk()->assertJsonPath('meta.next_cursor', null);
    }

    public function test_cursor_pagination_does_not_return_duplicates(): void
    {
        // Six listings — limit=5 yields two pages with no overlap.
        BusinessListing::factory()->withGps(self::CLOSE_LAT, self::CLOSE_LNG)->create(['business_name' => 'First']);
        BusinessListing::factory()->withGps(27.7190, 85.3243)->create(['business_name' => 'Second']);
        BusinessListing::factory()->withGps(27.7200, 85.3244)->create(['business_name' => 'Third']);
        BusinessListing::factory()->withGps(27.7210, 85.3245)->create(['business_name' => 'Fourth']);
        BusinessListing::factory()->withGps(27.7300, 85.3300)->create(['business_name' => 'Fifth']);
        BusinessListing::factory()->withGps(self::FAR_LAT, self::FAR_LNG)->create(['business_name' => 'Sixth']);

        $page1 = $this->getJson($this->nearbyUrl(['limit' => 5]))->json('data.items');
        $nextCursor = $this->getJson($this->nearbyUrl(['limit' => 5]))->json('meta.next_cursor');
        $page2 = $this->getJson($this->nearbyUrl(['limit' => 5, 'cursor' => $nextCursor]))->json('data.items');

        $page1Ids = array_column($page1, 'id');
        $page2Ids = array_column($page2, 'id');

        $this->assertEmpty(array_intersect($page1Ids, $page2Ids), 'Pages must not overlap');
    }
}
