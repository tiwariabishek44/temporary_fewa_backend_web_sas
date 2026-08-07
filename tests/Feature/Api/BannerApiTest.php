<?php

namespace Tests\Feature\Api;

use App\Models\Banner;
use App\Models\BannerSlot;
use App\Models\BannerSlotAssignment;
use App\Models\File;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BannerApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_fetch_banners_by_slot(): void
    {
        Storage::fake('public');

        $slot = BannerSlot::query()->create([
            'code' => 'web_home_top',
            'name_en' => 'Home Top',
            'name_ne' => 'होम माथि',
            'max_items' => 2,
            'is_active' => true,
        ]);

        $file = File::factory()->create();

        $banner = Banner::query()->create([
            'title_en' => 'Sample Banner',
            'title_ne' => 'ब्यानर',
            'alt_text_en' => 'Banner alt',
            'alt_text_ne' => 'ब्यानर वैकल्पिक',
            'image_file_id' => $file->id,
            'click_url' => 'https://example.com',
            'publish_status' => 'published',
            'published_at' => now(),
        ]);

        BannerSlotAssignment::query()->create([
            'banner_id' => $banner->id,
            'banner_slot_id' => $slot->id,
            'weight' => 100,
            'order_index' => 1,
            'is_active' => true,
        ]);

        $response = $this->getJson('/api/v1/banners?slot=web_home_top&lang=en');

        $response->assertOk()
            ->assertJsonPath('data.items.0.title', 'Sample Banner');
    }
}
