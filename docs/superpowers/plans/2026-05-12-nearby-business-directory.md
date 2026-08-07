# Nearby Business Directory API — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add `GET /api/v1/business-directory/nearby/gps` — returns active businesses with GPS coords sorted ascending by Haversine straight-line distance from a caller-supplied coordinate, with cursor pagination.

**Architecture:** Single invokable controller computes distance via a MySQL `selectRaw` Haversine expression, orders by it, applies an optional cursor `HAVING` clause, and returns a slim `NearbyBusinessResource`. No new migrations — `gps_lat`/`gps_lng` already exist on `business_listings`.

**Tech Stack:** Laravel 11, MySQL Haversine in `selectRaw`/`orderByRaw`, cursor encoded as `base64(json)`, `ApiResponse` helper, PHPUnit feature tests, `ApiEndpointDescriptionsSeeder`.

---

## File Map

| Action | Path |
|--------|------|
| Modify | `database/factories/BusinessListingFactory.php` — add `withGps()` state |
| Modify | `app/Models/BusinessListing.php` — add `banner_path` to `$fillable` |
| Create | `app/Http/Resources/NearbyBusinessResource.php` |
| Create | `app/Http/Controllers/Api/V1/BusinessDirectory/NearbyBusinessController.php` |
| Modify | `routes/tenant-api.php` — register route |
| Create | `tests/Feature/Api/V1/BusinessDirectory/NearbyBusinessApiTest.php` |
| Modify | `database/seeders/ApiEndpointDescriptionsSeeder.php` — add docs entry |

---

## Task 1: Add `withGps()` factory state + `banner_path` to fillable

These two small changes unblock every test in later tasks.

**Files:**
- Modify: `database/factories/BusinessListingFactory.php`
- Modify: `app/Models/BusinessListing.php`

- [ ] **Step 1: Add `withGps()` state to the factory**

In `database/factories/BusinessListingFactory.php`, add this method after the `rejected()` state:

```php
public function withGps(float $lat = 27.7172, float $lng = 85.3240): self
{
    return $this->state([
        'gps_lat' => $lat,
        'gps_lng' => $lng,
    ]);
}
```

- [ ] **Step 2: Add `banner_path` to `BusinessListing::$fillable`**

In `app/Models/BusinessListing.php`, the `$fillable` array currently ends at `'unlist_reason'`. Add `'banner_path'` to it:

```php
protected $fillable = [
    'user_id',
    'business_name',
    'slug',
    'phone_primary',
    'province_id',
    'district_id',
    'local_level_id',
    'gps_lat',
    'gps_lng',
    'banner_path',
    'status',
    'submitted_at',
    'approved_at',
    'approved_by',
    'rejected_at',
    'rejected_by',
    'reject_reason',
    'unlisted_at',
    'unlisted_by',
    'unlist_reason',
];
```

- [ ] **Step 3: Run the existing business directory tests to confirm no regression**

```bash
cd web && php artisan test tests/Feature/Api/V1/BusinessDirectory/ --stop-on-failure
```

Expected: All green (no change in behaviour — these are additive changes only).

- [ ] **Step 4: Commit**

```bash
git add database/factories/BusinessListingFactory.php app/Models/BusinessListing.php
git commit -m "feat(business-directory): add withGps factory state + expose banner_path"
```

---

## Task 2: Create `NearbyBusinessResource`

A slim resource — no `fields` array, no audit timestamps. Includes `distance_m` (computed by the controller query) and `cover_image_url` (from `banner_path`).

**Files:**
- Create: `app/Http/Resources/NearbyBusinessResource.php`

- [ ] **Step 1: Create the resource file**

```php
<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * Slim serialization for the nearby-GPS endpoint.
 *
 * `distance_m` is a computed SELECT alias injected by NearbyBusinessController —
 * it is NOT a real model column.
 *
 * @property \App\Models\BusinessListing $resource
 */
class NearbyBusinessResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $locale = $request->input('lang', app()->getLocale());

        return [
            'id'              => $this->id,
            'slug'            => $this->slug,
            'business_name'   => $this->business_name,
            'phone_primary'   => $this->phone_primary,
            'gps'             => [
                'lat' => (float) $this->gps_lat,
                'lng' => (float) $this->gps_lng,
            ],
            'distance_m'      => (int) round((float) $this->distance_m),
            'location'        => [
                'province'    => $this->whenLoaded('province',   fn () => $this->localizedName($this->province,   $locale)),
                'district'    => $this->whenLoaded('district',   fn () => $this->localizedName($this->district,   $locale)),
                'local_level' => $this->whenLoaded('localLevel', fn () => $this->localizedName($this->localLevel, $locale)),
            ],
            'cover_image_url' => $this->banner_path
                ? Storage::disk('public')->url($this->banner_path)
                : null,
        ];
    }

    private function localizedName(?object $model, string $locale): ?string
    {
        if ($model === null) {
            return null;
        }

        return ($locale === 'ne' && ($model->name_ne ?? null)) ? $model->name_ne : ($model->name_en ?? null);
    }
}
```

- [ ] **Step 2: Verify the file parses without errors**

```bash
cd web && php -l app/Http/Resources/NearbyBusinessResource.php
```

Expected: `No syntax errors detected`

- [ ] **Step 3: Commit**

```bash
git add app/Http/Resources/NearbyBusinessResource.php
git commit -m "feat(business-directory): add NearbyBusinessResource"
```

---

## Task 3: Create `NearbyBusinessController`

Single invokable controller. Validates `lat`/`lng`, builds the Haversine `selectRaw` expression, applies cursor `HAVING`, paginates with `limit + 1` trick.

**Files:**
- Create: `app/Http/Controllers/Api/V1/BusinessDirectory/NearbyBusinessController.php`

- [ ] **Step 1: Create the controller**

```php
<?php

namespace App\Http\Controllers\Api\V1\BusinessDirectory;

use App\Http\Controllers\Controller;
use App\Http\Resources\NearbyBusinessResource;
use App\Models\AppSetting;
use App\Models\BusinessListing;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Public nearby-GPS endpoint for the Business Directory module.
 *
 * Returns active listings that have GPS coordinates, sorted ascending by
 * straight-line Haversine distance from the caller's position. No radius
 * cutoff — all matching listings are returned (paginated by cursor).
 *
 * $lat and $lng are cast to float before being interpolated into SQL, so
 * they are always a safe numeric literal — not a user-controlled string.
 */
class NearbyBusinessController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $this->ensurePublicEnabled();

        $validated = $request->validate([
            'lat'    => ['required', 'numeric', 'between:-90,90'],
            'lng'    => ['required', 'numeric', 'between:-180,180'],
            'limit'  => ['nullable', 'integer', 'between:5,50'],
            'cursor' => ['nullable', 'string'],
        ]);

        $lat   = (float) $validated['lat'];
        $lng   = (float) $validated['lng'];
        $limit = isset($validated['limit']) ? (int) $validated['limit'] : 20;

        // Float-cast values are numeric literals in SQL — not injectable.
        $expr = "6371000 * acos(GREATEST(-1, LEAST(1,"
            . " cos(radians({$lat})) * cos(radians(gps_lat))"
            . " * cos(radians(gps_lng) - radians({$lng}))"
            . " + sin(radians({$lat})) * sin(radians(gps_lat))"
            . ")))";

        $query = BusinessListing::active()
            ->with(['province', 'district', 'localLevel'])
            ->whereNotNull('gps_lat')
            ->whereNotNull('gps_lng')
            ->selectRaw("business_listings.*, ({$expr}) AS distance_m")
            ->orderByRaw($expr)
            ->orderBy('id');

        if (! empty($validated['cursor'])) {
            $decoded = json_decode(base64_decode($validated['cursor'], true), true);
            if (is_array($decoded) && isset($decoded['d'], $decoded['id'])) {
                $lastDist = (float) $decoded['d'];
                $lastId   = (int)   $decoded['id'];
                // HAVING can reference the SELECT alias 'distance_m' in MySQL.
                $query->havingRaw(
                    'distance_m > ? OR (distance_m = ? AND business_listings.id > ?)',
                    [$lastDist, $lastDist, $lastId],
                );
            }
        }

        $rows    = $query->limit($limit + 1)->get();
        $hasMore = $rows->count() > $limit;
        $page    = $rows->take($limit);

        $nextCursor = null;
        if ($hasMore) {
            $last       = $page->last();
            $nextCursor = base64_encode(json_encode([
                'd'  => (float) $last->distance_m,
                'id' => $last->id,
            ]));
        }

        return ApiResponse::success(
            ['items' => NearbyBusinessResource::collection($page)->resolve($request)],
            [
                'count'       => $page->count(),
                'centre'      => ['lat' => $lat, 'lng' => $lng],
                'next_cursor' => $nextCursor,
                'prev_cursor' => null,
            ],
        );
    }

    private function ensurePublicEnabled(): void
    {
        $settings = (array) (AppSetting::query()
            ->where('key', 'business_directory')
            ->first()?->value_json ?? []);

        if (array_key_exists('public_enabled', $settings) && $settings['public_enabled'] === false) {
            abort(404);
        }
    }
}
```

- [ ] **Step 2: Lint check**

```bash
cd web && php -l app/Http/Controllers/Api/V1/BusinessDirectory/NearbyBusinessController.php
```

Expected: `No syntax errors detected`

- [ ] **Step 3: Commit**

```bash
git add app/Http/Controllers/Api/V1/BusinessDirectory/NearbyBusinessController.php
git commit -m "feat(business-directory): add NearbyBusinessController (Haversine, cursor)"
```

---

## Task 4: Register the route

**Files:**
- Modify: `routes/tenant-api.php`

- [ ] **Step 1: Add use-import at the top of tenant-api.php**

Find the existing business directory imports block (around line 29):
```php
use App\Http\Controllers\Api\V1\Members\MemberDirectoryController as ApiMemberDirectoryController;
```

Add after the last `use` in that block:
```php
use App\Http\Controllers\Api\V1\BusinessDirectory\NearbyBusinessController;
```

- [ ] **Step 2: Add the route inside the existing `business_directory` module middleware group**

In `routes/tenant-api.php`, find the existing public business directory block (around line 203):
```php
// Business Directory — public discovery (module-gated; kill-switch in controller)
Route::middleware('module:business_directory')->prefix('businesses')->group(function (): void {
    Route::get('/', [\App\Http\Controllers\Api\V1\BusinessDirectory\BusinessDirectoryController::class, 'index'])
        ->name('api.v1.businesses.index');
    // ...
});
```

Add a new group **after** that block:
```php
// Business Directory — nearby GPS (module-gated; kill-switch in controller)
Route::middleware('module:business_directory')->prefix('business-directory')->group(function (): void {
    Route::get('nearby/gps', NearbyBusinessController::class)
        ->name('api.v1.business-directory.nearby.gps');
});
```

- [ ] **Step 3: Verify route is registered**

```bash
cd web && php artisan route:list --path=business-directory
```

Expected output includes:
```
GET  api/v1/business-directory/nearby/gps  api.v1.business-directory.nearby.gps
```

- [ ] **Step 4: Commit**

```bash
git add routes/tenant-api.php
git commit -m "feat(business-directory): register nearby/gps route"
```

---

## Task 5: Write and pass feature tests

**Files:**
- Create: `tests/Feature/Api/V1/BusinessDirectory/NearbyBusinessApiTest.php`

- [ ] **Step 1: Create the test file with the full test suite**

```php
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
            'name_en'     => 'Kathmandu',
            'is_active'   => true,
        ]);
        LocalLevel::create([
            'district_id' => $district->id,
            'name_en'     => 'Kathmandu Metropolitan City',
            'type'        => 'metropolitan',
            'is_active'   => true,
        ]);
    }

    private function nearbyUrl(array $params = []): string
    {
        $defaults = ['lat' => self::USER_LAT, 'lng' => self::USER_LNG];
        return '/api/v1/business-directory/nearby/gps?' . http_build_query(array_merge($defaults, $params));
    }

    // -----------------------------------------------------------------------
    // Happy path
    // -----------------------------------------------------------------------

    public function test_returns_active_gps_listings_sorted_by_distance_ascending(): void
    {
        $far   = BusinessListing::factory()->withGps(self::FAR_LAT,   self::FAR_LNG)->create(['business_name' => 'Far Shop']);
        $close = BusinessListing::factory()->withGps(self::CLOSE_LAT, self::CLOSE_LNG)->create(['business_name' => 'Close Shop']);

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
                        'gps'    => ['lat', 'lng'],
                        'distance_m',
                        'location' => ['province', 'district', 'local_level'],
                        'cover_image_url',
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
        BusinessListing::factory()->withGps(self::CLOSE_LAT, self::CLOSE_LNG)->create(['banner_path' => null]);

        $response = $this->getJson($this->nearbyUrl());

        $response->assertOk()->assertJsonPath('data.items.0.cover_image_url', null);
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
            'key'        => 'business_directory',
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
        $this->getJson('/api/v1/business-directory/nearby/gps?lng=' . self::USER_LNG)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lat']);
    }

    public function test_missing_lng_returns_422(): void
    {
        $this->getJson('/api/v1/business-directory/nearby/gps?lat=' . self::USER_LAT)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lng']);
    }

    public function test_lat_out_of_range_returns_422(): void
    {
        $this->getJson($this->nearbyUrl(['lat' => 91.0]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lat']);
    }

    public function test_lng_out_of_range_returns_422(): void
    {
        $this->getJson($this->nearbyUrl(['lng' => -181.0]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lng']);
    }

    public function test_limit_below_minimum_returns_422(): void
    {
        $this->getJson($this->nearbyUrl(['limit' => 4]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['limit']);
    }

    public function test_limit_above_maximum_returns_422(): void
    {
        $this->getJson($this->nearbyUrl(['limit' => 51]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['limit']);
    }

    // -----------------------------------------------------------------------
    // Cursor pagination
    // -----------------------------------------------------------------------

    public function test_cursor_pagination_returns_next_page(): void
    {
        // Three listings, increasing distance from user position.
        BusinessListing::factory()->withGps(self::CLOSE_LAT, self::CLOSE_LNG)->create(['business_name' => 'First']);
        BusinessListing::factory()->withGps(27.7300, 85.3300)->create(['business_name' => 'Second']);
        BusinessListing::factory()->withGps(self::FAR_LAT, self::FAR_LNG)->create(['business_name' => 'Third']);

        // Page 1: limit=2
        $page1 = $this->getJson($this->nearbyUrl(['limit' => 2]));
        $page1->assertOk()->assertJsonPath('meta.count', 2);

        $nextCursor = $page1->json('meta.next_cursor');
        $this->assertNotNull($nextCursor, 'next_cursor should be non-null when more results exist');

        // Page 2: cursor
        $page2 = $this->getJson($this->nearbyUrl(['limit' => 2, 'cursor' => $nextCursor]));
        $page2->assertOk()
            ->assertJsonPath('meta.count', 1)
            ->assertJsonPath('data.items.0.business_name', 'Third')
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
        BusinessListing::factory()->withGps(self::CLOSE_LAT, self::CLOSE_LNG)->create(['business_name' => 'First']);
        BusinessListing::factory()->withGps(27.7300, 85.3300)->create(['business_name' => 'Second']);
        BusinessListing::factory()->withGps(self::FAR_LAT, self::FAR_LNG)->create(['business_name' => 'Third']);

        $page1      = $this->getJson($this->nearbyUrl(['limit' => 2]))->json('data.items');
        $nextCursor = $this->getJson($this->nearbyUrl(['limit' => 2]))->json('meta.next_cursor');
        $page2      = $this->getJson($this->nearbyUrl(['limit' => 2, 'cursor' => $nextCursor]))->json('data.items');

        $page1Ids = array_column($page1, 'id');
        $page2Ids = array_column($page2, 'id');

        $this->assertEmpty(array_intersect($page1Ids, $page2Ids), 'Pages must not overlap');
    }
}
```

- [ ] **Step 2: Run only the new test file to verify it fails (TDD — controller doesn't exist yet if running out of order, otherwise expect green)**

```bash
cd web && php artisan test tests/Feature/Api/V1/BusinessDirectory/NearbyBusinessApiTest.php --stop-on-failure
```

Expected: All tests pass (Tasks 1–4 are already done). If a test fails, fix it before proceeding.

- [ ] **Step 3: Run the full business directory test suite to confirm no regression**

```bash
cd web && php artisan test tests/Feature/Api/V1/BusinessDirectory/ --stop-on-failure
```

Expected: All green.

- [ ] **Step 4: Commit**

```bash
git add tests/Feature/Api/V1/BusinessDirectory/NearbyBusinessApiTest.php
git commit -m "test(business-directory): NearbyBusinessApiTest — 17 cases covering sort, cursor, filters, validation"
```

---

## Task 6: Add API docs entry to `ApiEndpointDescriptionsSeeder`

**Files:**
- Modify: `database/seeders/ApiEndpointDescriptionsSeeder.php`

- [ ] **Step 1: Add the entry after the last existing `businesses` entry**

Find the block ending with the `DELETE api/v1/me/business-listing` entry:
```php
['method' => 'DELETE', 'uri' => 'api/v1/me/business-listing',
 'description' => "## Delete my business listing\n\n..."],
```

Add immediately after it (still inside the same array):
```php
['method' => 'GET', 'uri' => 'api/v1/business-directory/nearby/gps',
 'description' => "## Nearby businesses — GPS sort\n\nReturns active business listings that have GPS coordinates, sorted ascending by straight-line (Haversine) distance from the caller's current position. No radius cutoff — all matching listings are returned, closest first.\n\n**Query params:**\n- `lat` *(required)* — caller latitude, `-90` to `90`\n- `lng` *(required)* — caller longitude, `-180` to `180`\n- `limit` *(optional)* — page size, `5`–`50`, default `20`\n- `cursor` *(optional)* — opaque base64 cursor from `meta.next_cursor` for subsequent pages\n- `lang` *(optional)* — `en` or `ne` for localized location names\n\n**Response item:** `{ id, slug, business_name, phone_primary, gps: {lat, lng}, distance_m, location: {province, district, local_level}, cover_image_url }`.\n\n**Meta:** `{ count, centre: {lat, lng}, next_cursor, prev_cursor }`. `prev_cursor` is always `null` (forward-only pagination).\n\n**Errors:** `404` (module not enabled or public discovery disabled). `422` (missing/invalid `lat`/`lng`)."],
```

- [ ] **Step 2: Verify the seeder parses**

```bash
cd web && php -l database/seeders/ApiEndpointDescriptionsSeeder.php
```

Expected: `No syntax errors detected`

- [ ] **Step 3: Commit**

```bash
git add database/seeders/ApiEndpointDescriptionsSeeder.php
git commit -m "docs(api-tester): add nearby/gps endpoint to ApiEndpointDescriptionsSeeder"
```

---

## Task 7: Full test run + push to production

- [ ] **Step 1: Run the complete test suite**

```bash
cd web && php artisan test --stop-on-failure
```

Expected: All green. Fix any failures before continuing.

- [ ] **Step 2: Merge main into production and push**

```bash
git checkout production
git merge --ff-only main
git push origin production
git checkout main
```

Expected: Fast-forward merge succeeds (no divergence), push triggers the VPS deploy hook.

- [ ] **Step 3: Reseed the API docs on production**

After deploy completes (the VPS deploy hook runs migrations + cache:clear automatically), run the seeder on the production superadmin tenant:

```bash
# SSH to VPS and reseed, or if you have a deploy artisan command:
docker exec fewaoms-app php artisan db:seed --class=ApiEndpointDescriptionsSeeder --force
```

- [ ] **Step 4: Smoke-test the live endpoint**

```bash
curl -s "https://xyz.fewaoms.com/api/v1/business-directory/nearby/gps?lat=27.7172&lng=85.3240" | python3 -m json.tool
```

Expected: `200 OK` with `data.items` array and `meta.count`, `meta.centre`, `meta.next_cursor`.

If no businesses have GPS yet, `meta.count` will be `0` — that is correct. Test with a real listing that has `gps_lat`/`gps_lng` set via the admin panel to confirm distance ordering.
