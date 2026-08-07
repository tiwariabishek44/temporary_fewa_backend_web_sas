<?php

namespace Tests\Unit\Support;

use App\Models\Banner;
use App\Models\BannerSlot;
use App\Models\BannerSlotAssignment;
use App\Support\Content\BannerFeedService;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class BannerFeedServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_filters_out_inactive_and_out_of_window_banners(): void
    {
        $slot = BannerSlot::query()->firstOrCreate(
            ['code' => 'app_home_top'],
            [
                'name_en' => 'App Home Top',
                'name_ne' => 'एप होम माथि',
                'max_items' => 5,
                'is_active' => true,
            ]
        );

        $eligible = Banner::factory()->published()->create([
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

        $service = new BannerFeedService();

        $result = $service->publishedBannersForSlot('app_home_top');

        $this->assertNotNull($result);
        $this->assertCount(1, $result['banners']);
        $this->assertTrue($result['banners']->first()->is($eligible));
    }

    public function test_it_respects_limit_and_order_index_when_weights_zero(): void
    {
        $slot = BannerSlot::query()->create([
            'code' => 'web_home_top',
            'name_en' => 'Home Top',
            'name_ne' => 'होम माथि',
            'max_items' => 5,
            'is_active' => true,
        ]);

        $first = Banner::factory()->published()->create([
            'title_en' => 'First',
        ]);
        BannerSlotAssignment::query()->create([
            'banner_id' => $first->id,
            'banner_slot_id' => $slot->id,
            'weight' => 0,
            'order_index' => 5,
            'is_active' => true,
        ]);

        $second = Banner::factory()->published()->create([
            'title_en' => 'Second',
        ]);
        BannerSlotAssignment::query()->create([
            'banner_id' => $second->id,
            'banner_slot_id' => $slot->id,
            'weight' => 0,
            'order_index' => 15,
            'is_active' => true,
        ]);

        $service = new BannerFeedService();
        $result = $service->publishedBannersForSlot('web_home_top', 1);

        $this->assertNotNull($result);
        $this->assertCount(1, $result['banners']);
        $this->assertTrue($result['banners']->first()->is($first));
    }
}
