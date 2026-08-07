<?php

namespace Tests\Feature\Web;

use App\Models\HomePage;
use App\Support\Content\HomePageRepository;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class HomePageRepositoryMobileAppTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
        app()->setLocale('en');
    }

    public function test_mobile_app_payload_exposes_store_links_and_second_image(): void
    {
        HomePage::factory()->create([
            'mobile_app_ios_url' => 'https://apps.apple.com/app/example',
            'mobile_app_android_url' => 'https://play.google.com/store/apps/details?id=example',
            'mobile_app_apk_url' => 'https://example.com/app.apk',
            'mobile_app_image_2_path' => 'placeholders/app-section-2.png',
            'mobile_app_image_2_alt_en' => 'Second screenshot',
        ]);

        $mobileApp = HomePageRepository::forWeb('en')['mobile_app'];

        $this->assertSame('https://apps.apple.com/app/example', $mobileApp['ios_url']);
        $this->assertSame('https://play.google.com/store/apps/details?id=example', $mobileApp['android_url']);
        $this->assertSame('https://example.com/app.apk', $mobileApp['apk_url']);
        $this->assertArrayHasKey('image_2_url', $mobileApp);
        $this->assertNotNull($mobileApp['image_2_url']);
        $this->assertStringContainsString('app-section-2', $mobileApp['image_2_url']);
        $this->assertSame('Second screenshot', $mobileApp['image_2_alt']);
    }

    public function test_second_image_url_is_null_when_no_second_screenshot_set(): void
    {
        HomePage::factory()->create([
            'mobile_app_image_2_path' => null,
        ]);

        $mobileApp = HomePageRepository::forWeb('en')['mobile_app'];

        // Null-safe: MediaResolver is not called for a missing path, so the
        // dual-phone variant can detect "no second phone" and fall back.
        $this->assertNull($mobileApp['image_2_url']);
    }

    public function test_fallback_payload_includes_new_mobile_app_keys(): void
    {
        // No HomePage row → forWeb() takes the hardcoded fallback branch.
        $this->assertDatabaseCount('home_pages', 0);

        $mobileApp = HomePageRepository::forWeb('en')['mobile_app'];

        foreach (['ios_url', 'android_url', 'apk_url', 'image_2_url', 'image_2_alt'] as $key) {
            $this->assertArrayHasKey($key, $mobileApp);
            $this->assertNull($mobileApp[$key]);
        }
    }
}
