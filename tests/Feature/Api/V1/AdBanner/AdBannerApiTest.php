<?php

namespace Tests\Feature\Api\V1\AdBanner;

use App\Models\AdBanner;
use App\Models\AdBannerDismissal;
use App\Models\AdBannerEvent;
use App\Models\AppSetting;
use App\Models\File;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Storage;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AdBannerApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The test host (localhost) is listed in tenancy.central_domains, so
        // a plain getJson('/api/v1/*') 404s under the tenant-api middleware
        // group's PreventAccessFromCentralDomains guard. Bypass the tenancy
        // guards -- same pattern used throughout tests/Feature/Api/V1 (e.g.
        // LegalApiTest, AnnouncementApiTest) and by
        // tests/Feature/SubOrgs/ApiContentScopingTest. This gate predates
        // Sub-Orgs Phase D by months (present since the original multi-
        // tenant-foundation commit) -- this test simply never got the fix
        // applied when it was written.
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.ad_banner'],
            ['value_bool' => true]
        );
        // Settings::isModuleEnabled() reads a cached value (Cache::remember);
        // without flushing here, only the FIRST test method in this class
        // (running right after migrate:fresh, which implicitly primes an
        // empty cache) sees the module as installed -- every later method in
        // the same run reads the stale pre-update cached state and 403s.
        Settings::flushCache();
    }

    public function test_index_returns_active_banners_for_page(): void
    {
        Storage::fake('public');

        $file = $this->makeImageFile();

        $eligible = AdBanner::query()->create([
            'title' => 'Eligible',
            'image_file_id' => $file->id,
            'redirect_url' => 'https://example.com',
            'show_from' => now()->subHour(),
            'show_until' => now()->addHour(),
            'is_active' => true,
            'target_pages' => [AdBanner::PAGE_HOME],
            'show_as_overlay' => false,
            'show_on_web' => true,
            'show_on_mobile' => true,
        ]);

        AdBanner::query()->create([
            'title' => 'Wrong page',
            'image_file_id' => $file->id,
            'redirect_url' => 'https://example.com',
            'is_active' => true,
            'target_pages' => [AdBanner::PAGE_NEWS],
            'show_on_mobile' => true,
        ]);

        AdBanner::query()->create([
            'title' => 'Inactive',
            'image_file_id' => $file->id,
            'redirect_url' => 'https://example.com',
            'is_active' => false,
            'target_pages' => [AdBanner::PAGE_HOME],
            'show_on_mobile' => true,
        ]);

        $response = $this->getJson('/api/v1/ad-banners?page=home');

        $response->assertStatus(200)
            ->assertJsonPath('data.page', 'home')
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $eligible->id)
            ->assertJsonPath('data.items.0.aspect_ratio', '3:2');
    }

    public function test_index_rejects_invalid_page(): void
    {
        $this->getJson('/api/v1/ad-banners?page=garbage')
            ->assertStatus(422);
    }

    public function test_overlay_returns_first_undismissed_overlay_banner(): void
    {
        Storage::fake('public');

        $file = $this->makeImageFile();

        $banner = AdBanner::query()->create([
            'image_file_id' => $file->id,
            'redirect_url' => 'https://example.com',
            'is_active' => true,
            'target_pages' => [],
            'show_as_overlay' => true,
            'show_on_mobile' => true,
        ]);

        $response = $this->getJson('/api/v1/ad-banners/overlay?device_id=device-abc');

        $response->assertStatus(200)
            ->assertJsonPath('data.item.id', $banner->id);
    }

    public function test_overlay_skips_dismissed_banners(): void
    {
        Storage::fake('public');

        $file = $this->makeImageFile();

        $banner = AdBanner::query()->create([
            'image_file_id' => $file->id,
            'redirect_url' => 'https://example.com',
            'is_active' => true,
            'target_pages' => [],
            'show_as_overlay' => true,
            'show_on_mobile' => true,
        ]);

        // Pre-dismiss as the same hashed device id the controller will compute.
        $hashed = hash('sha256', 'device-abc'.'|'.config('app.key'));

        AdBannerDismissal::query()->create([
            'ad_banner_id' => $banner->id,
            'device_id' => $hashed,
            'dismissed_at' => now(),
        ]);

        $this->getJson('/api/v1/ad-banners/overlay?device_id=device-abc')
            ->assertStatus(200)
            ->assertJsonPath('data.item', null);
    }

    public function test_click_increments_counter_and_logs_event(): void
    {
        Storage::fake('public');

        $file = $this->makeImageFile();

        $banner = AdBanner::query()->create([
            'image_file_id' => $file->id,
            'redirect_url' => 'https://example.com',
            'is_active' => true,
            'target_pages' => [AdBanner::PAGE_HOME],
            'show_on_mobile' => true,
        ]);

        $this->postJson("/api/v1/ad-banners/{$banner->id}/click", [
            'device_id' => 'device-xyz',
            'page' => 'home',
        ])->assertStatus(200)
          ->assertJsonPath('data.recorded', true)
          ->assertJsonPath('data.redirect_url', 'https://example.com');

        $this->assertSame(1, $banner->fresh()->click_count);
        $this->assertNotNull($banner->fresh()->last_clicked_at);
        $this->assertDatabaseHas('ad_banner_events', [
            'ad_banner_id' => $banner->id,
            'event_type' => AdBannerEvent::TYPE_CLICK,
            'page' => 'home',
        ]);
    }

    public function test_dismiss_records_per_device_and_increments_counter(): void
    {
        Storage::fake('public');

        $file = $this->makeImageFile();

        $banner = AdBanner::query()->create([
            'image_file_id' => $file->id,
            'redirect_url' => 'https://example.com',
            'is_active' => true,
            'target_pages' => [],
            'show_as_overlay' => true,
            'show_on_mobile' => true,
        ]);

        $this->postJson("/api/v1/ad-banners/{$banner->id}/dismiss", [
            'device_id' => 'device-xyz',
        ])->assertStatus(200);

        $this->assertSame(1, $banner->fresh()->dismiss_count);
        $hashed = hash('sha256', 'device-xyz'.'|'.config('app.key'));
        $this->assertDatabaseHas('ad_banner_dismissals', [
            'ad_banner_id' => $banner->id,
            'device_id' => $hashed,
        ]);
    }

    private function makeImageFile(): File
    {
        return File::query()->create([
            'disk' => 'public',
            'path' => 'ad-banner/test.jpg',
            'original_name' => 'test.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 1024,
            'scope' => 'public',
            'collection' => 'ad-banner',
        ]);
    }
}
