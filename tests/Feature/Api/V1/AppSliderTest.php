<?php

namespace Tests\Feature\Api\V1;

use App\Models\Banner;
use App\Models\BannerSlot;
use App\Models\BannerSlotAssignment;
use App\Models\File;
use Illuminate\Support\Facades\Storage;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AppSliderTest extends TestCase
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
    }

    public function test_it_returns_only_published_active_and_in_window_slides(): void
    {
        Storage::fake('public');

        $slot = BannerSlot::query()->updateOrCreate(
            ['code' => 'app_home_top'],
            [
                'name_en' => 'App Home Top',
                'name_ne' => 'एप होम माथि',
                'max_items' => 5,
                'is_active' => true,
            ],
        );

        $file = File::query()->create([
            'disk' => 'public',
            'path' => 'app-slider/hero.jpg',
            'original_name' => 'hero.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 1024,
            'scope' => 'public',
            'collection' => 'app-slider',
        ]);
        Storage::disk('public')->put($file->path, 'fake');

        $eligible = Banner::factory()->published()->create([
            'title_en' => 'Eligible Slide',
            'image_file_id' => $file->id,
            'valid_from' => now()->subDay(),
            'valid_to' => now()->addDay(),
        ]);

        BannerSlotAssignment::query()->create([
            'banner_id' => $eligible->id,
            'banner_slot_id' => $slot->id,
            'weight' => 100,
            'order_index' => 10,
            'is_active' => true,
        ]);

        $inactive = Banner::factory()->published()->create([
            'title_en' => 'Inactive Slide',
            'valid_from' => now()->subDay(),
            'valid_to' => now()->addDay(),
        ]);
        BannerSlotAssignment::query()->create([
            'banner_id' => $inactive->id,
            'banner_slot_id' => $slot->id,
            'weight' => 100,
            'order_index' => 20,
            'is_active' => false,
        ]);

        $expired = Banner::factory()->published()->create([
            'title_en' => 'Expired Slide',
            'valid_from' => now()->subDays(3),
            'valid_to' => now()->subDay(),
        ]);
        BannerSlotAssignment::query()->create([
            'banner_id' => $expired->id,
            'banner_slot_id' => $slot->id,
            'weight' => 100,
            'order_index' => 30,
            'is_active' => true,
        ]);

        $response = $this->getJson('/api/v1/app-slider');

        $response->assertOk();

        $response->assertJsonPath('data.slot.code', 'app_home_top');
        $response->assertJsonPath('meta.page_size', 1);
        $response->assertJsonCount(1, 'data.items');
        $response->assertJsonFragment(['title' => 'Eligible Slide']);
    }
}
