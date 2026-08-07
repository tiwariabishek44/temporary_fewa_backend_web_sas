<?php

namespace Tests\Feature\Api\V1\Banners;

use App\Models\Banner;
use App\Models\BannerSlot;
use App\Models\BannerSlotAssignment;
use App\Models\File;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class BannerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
    }

    public function test_can_fetch_banners_for_valid_slot(): void
    {
        // Create a banner slot
        $slot = BannerSlot::create([
            'code' => 'home_hero',
            'name_en' => 'Home Hero Banner',
            'name_ne' => 'गृह हीरो ब्यानर',
            'max_items' => 3,
            'is_active' => true,
        ]);

        // Create a file for the banner image
        $file = File::create([
            'disk' => 'public',
            'path' => 'banners/test.jpg',
            'original_name' => 'test.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 1024,
        ]);

        // Create a published banner
        $banner = Banner::create([
            'title_en' => 'Welcome Banner',
            'title_ne' => 'स्वागत ब्यानर',
            'alt_text_en' => 'Welcome to our site',
            'alt_text_ne' => 'हाम्रो साइटमा स्वागत छ',
            'image_file_id' => $file->id,
            'click_url' => 'https://example.com',
            'click_count' => 0,
            'publish_status' => 'published',
            'valid_from' => now()->subDay(),
            'valid_to' => now()->addDay(),
            'published_at' => now(),
        ]);

        // Assign banner to slot
        BannerSlotAssignment::create([
            'banner_id' => $banner->id,
            'banner_slot_id' => $slot->id,
            'weight' => 100,
            'order_index' => 1,
            'is_active' => true,
        ]);

        // Fetch banners
        $response = $this->getJson('/api/v1/banners?slot=home_hero');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'slot' => [
                        'code',
                        'name',
                        'max_items',
                    ],
                    'items' => [
                        '*' => [
                            'id',
                            'title',
                            'alt',
                            'image_url',
                            'click_url',
                            'click_count',
                            'valid_from',
                            'valid_to',
                        ],
                    ],
                ],
                'meta',
                'error',
            ])
            ->assertJsonPath('data.slot.code', 'home_hero')
            ->assertJsonPath('data.slot.name', 'Home Hero Banner');

        $this->assertCount(1, $response->json('data.items'));
        $this->assertEquals('Welcome Banner', $response->json('data.items.0.title'));
        $this->assertEquals('https://example.com', $response->json('data.items.0.click_url'));
    }

    public function test_returns_nepali_content_when_lang_is_ne(): void
    {
        // Create a banner slot
        $slot = BannerSlot::create([
            'code' => 'home_hero',
            'name_en' => 'Home Hero Banner',
            'name_ne' => 'गृह हीरो ब्यानर',
            'max_items' => 1,
            'is_active' => true,
        ]);

        // Create a published banner
        $banner = Banner::create([
            'title_en' => 'Welcome Banner',
            'title_ne' => 'स्वागत ब्यानर',
            'alt_text_en' => 'Welcome to our site',
            'alt_text_ne' => 'हाम्रो साइटमा स्वागत छ',
            'publish_status' => 'published',
            'published_at' => now(),
        ]);

        // Assign banner to slot
        BannerSlotAssignment::create([
            'banner_id' => $banner->id,
            'banner_slot_id' => $slot->id,
            'weight' => 100,
            'order_index' => 1,
            'is_active' => true,
        ]);

        // Fetch banners with Nepali language
        $response = $this->getJson('/api/v1/banners?slot=home_hero&lang=ne');

        $response->assertStatus(200)
            ->assertJsonPath('data.slot.name', 'गृह हीरो ब्यानर');

        $this->assertEquals('स्वागत ब्यानर', $response->json('data.items.0.title'));
        $this->assertEquals('हाम्रो साइटमा स्वागत छ', $response->json('data.items.0.alt'));
    }

    public function test_returns_error_for_invalid_slot(): void
    {
        $response = $this->getJson('/api/v1/banners?slot=invalid_slot');

        $response->assertStatus(404)
            ->assertJsonPath('error.code', 'NOT_FOUND');
    }

    public function test_returns_error_for_inactive_slot(): void
    {
        // Create an inactive slot
        BannerSlot::create([
            'code' => 'inactive_slot',
            'name_en' => 'Inactive Slot',
            'max_items' => 1,
            'is_active' => false,
        ]);

        $response = $this->getJson('/api/v1/banners?slot=inactive_slot');

        $response->assertStatus(404);
    }

    public function test_only_returns_published_banners(): void
    {
        // Create a banner slot
        $slot = BannerSlot::create([
            'code' => 'home_hero',
            'name_en' => 'Home Hero Banner',
            'max_items' => 5,
            'is_active' => true,
        ]);

        // Create draft banner
        $draftBanner = Banner::create([
            'title_en' => 'Draft Banner',
            'publish_status' => 'draft',
        ]);

        // Create published banner
        $publishedBanner = Banner::create([
            'title_en' => 'Published Banner',
            'publish_status' => 'published',
            'published_at' => now(),
        ]);

        // Create archived banner
        $archivedBanner = Banner::create([
            'title_en' => 'Archived Banner',
            'publish_status' => 'archived',
        ]);

        // Assign all banners to slot
        foreach ([$draftBanner, $publishedBanner, $archivedBanner] as $banner) {
            BannerSlotAssignment::create([
                'banner_id' => $banner->id,
                'banner_slot_id' => $slot->id,
                'weight' => 100,
                'order_index' => 1,
                'is_active' => true,
            ]);
        }

        $response = $this->getJson('/api/v1/banners?slot=home_hero');

        $response->assertStatus(200);
        $this->assertCount(1, $response->json('data.items'));
        $this->assertEquals('Published Banner', $response->json('data.items.0.title'));
    }

    public function test_respects_valid_from_and_valid_to_dates(): void
    {
        // Create a banner slot
        $slot = BannerSlot::create([
            'code' => 'home_hero',
            'name_en' => 'Home Hero Banner',
            'max_items' => 5,
            'is_active' => true,
        ]);

        // Create banner valid in the past
        $pastBanner = Banner::create([
            'title_en' => 'Past Banner',
            'publish_status' => 'published',
            'valid_from' => now()->subDays(10),
            'valid_to' => now()->subDay(),
            'published_at' => now()->subDays(10),
        ]);

        // Create banner valid now
        $currentBanner = Banner::create([
            'title_en' => 'Current Banner',
            'publish_status' => 'published',
            'valid_from' => now()->subDay(),
            'valid_to' => now()->addDay(),
            'published_at' => now(),
        ]);

        // Create banner valid in the future
        $futureBanner = Banner::create([
            'title_en' => 'Future Banner',
            'publish_status' => 'published',
            'valid_from' => now()->addDay(),
            'valid_to' => now()->addDays(10),
            'published_at' => now(),
        ]);

        // Assign all banners to slot
        foreach ([$pastBanner, $currentBanner, $futureBanner] as $banner) {
            BannerSlotAssignment::create([
                'banner_id' => $banner->id,
                'banner_slot_id' => $slot->id,
                'weight' => 100,
                'order_index' => 1,
                'is_active' => true,
            ]);
        }

        $response = $this->getJson('/api/v1/banners?slot=home_hero');

        $response->assertStatus(200);
        $this->assertCount(1, $response->json('data.items'));
        $this->assertEquals('Current Banner', $response->json('data.items.0.title'));
    }

    public function test_respects_max_items_limit(): void
    {
        // Create a banner slot with max 2 items
        $slot = BannerSlot::create([
            'code' => 'home_hero',
            'name_en' => 'Home Hero Banner',
            'max_items' => 2,
            'is_active' => true,
        ]);

        // Create 5 published banners
        for ($i = 1; $i <= 5; $i++) {
            $banner = Banner::create([
                'title_en' => "Banner $i",
                'publish_status' => 'published',
                'published_at' => now(),
            ]);

            BannerSlotAssignment::create([
                'banner_id' => $banner->id,
                'banner_slot_id' => $slot->id,
                'weight' => 100,
                'order_index' => $i,
                'is_active' => true,
            ]);
        }

        $response = $this->getJson('/api/v1/banners?slot=home_hero');

        $response->assertStatus(200);
        $this->assertCount(2, $response->json('data.items'));
    }

    public function test_can_track_banner_click(): void
    {
        // Create a banner
        $banner = Banner::create([
            'title_en' => 'Test Banner',
            'publish_status' => 'published',
            'click_count' => 0,
            'published_at' => now(),
        ]);

        // Track click
        $response = $this->postJson("/api/v1/banners/{$banner->id}/click");

        $response->assertStatus(200)
            ->assertJsonPath('data.clicked', true);

        // Verify click count increased
        $this->assertEquals(1, $banner->fresh()->click_count);

        // Click again
        $this->postJson("/api/v1/banners/{$banner->id}/click");
        $this->assertEquals(2, $banner->fresh()->click_count);
    }

    public function test_click_tracking_returns_404_for_invalid_banner(): void
    {
        $response = $this->postJson('/api/v1/banners/99999/click');

        $response->assertStatus(404);
    }

    public function test_weight_based_randomization_favors_higher_weights(): void
    {
        // This test verifies that higher weights get selected more frequently
        // We'll run the endpoint multiple times and check distribution

        $slot = BannerSlot::create([
            'code' => 'test_slot',
            'name_en' => 'Test Slot',
            'max_items' => 1,
            'is_active' => true,
        ]);

        // Create banner with high weight
        $highWeightBanner = Banner::create([
            'title_en' => 'High Weight Banner',
            'publish_status' => 'published',
            'published_at' => now(),
        ]);

        BannerSlotAssignment::create([
            'banner_id' => $highWeightBanner->id,
            'banner_slot_id' => $slot->id,
            'weight' => 900,
            'order_index' => 1,
            'is_active' => true,
        ]);

        // Create banner with low weight
        $lowWeightBanner = Banner::create([
            'title_en' => 'Low Weight Banner',
            'publish_status' => 'published',
            'published_at' => now(),
        ]);

        BannerSlotAssignment::create([
            'banner_id' => $lowWeightBanner->id,
            'banner_slot_id' => $slot->id,
            'weight' => 100,
            'order_index' => 2,
            'is_active' => true,
        ]);

        // Run the endpoint 100 times and count selections
        $selections = [
            'High Weight Banner' => 0,
            'Low Weight Banner' => 0,
        ];

        for ($i = 0; $i < 100; $i++) {
            $response = $this->getJson('/api/v1/banners?slot=test_slot');
            $title = $response->json('data.items.0.title');
            if ($title) {
                $selections[$title] = ($selections[$title] ?? 0) + 1;
            }
        }

        // High weight should be selected significantly more often
        // With 900:100 weight ratio, we expect roughly 90% vs 10% distribution
        // We'll be lenient and just check it's more than 50% (accounting for randomness)
        $this->assertGreaterThan(50, $selections['High Weight Banner']);
    }

    public function test_only_returns_active_banner_assignments(): void
    {
        $slot = BannerSlot::create([
            'code' => 'test_slot',
            'name_en' => 'Test Slot',
            'max_items' => 5,
            'is_active' => true,
        ]);

        // Create banner with active assignment
        $activeBanner = Banner::create([
            'title_en' => 'Active Banner',
            'publish_status' => 'published',
            'published_at' => now(),
        ]);

        BannerSlotAssignment::create([
            'banner_id' => $activeBanner->id,
            'banner_slot_id' => $slot->id,
            'weight' => 100,
            'order_index' => 1,
            'is_active' => true,
        ]);

        // Create banner with inactive assignment
        $inactiveBanner = Banner::create([
            'title_en' => 'Inactive Banner',
            'publish_status' => 'published',
            'published_at' => now(),
        ]);

        BannerSlotAssignment::create([
            'banner_id' => $inactiveBanner->id,
            'banner_slot_id' => $slot->id,
            'weight' => 100,
            'order_index' => 2,
            'is_active' => false,
        ]);

        $response = $this->getJson('/api/v1/banners?slot=test_slot');

        $response->assertStatus(200);
        $this->assertCount(1, $response->json('data.items'));
        $this->assertEquals('Active Banner', $response->json('data.items.0.title'));
    }

    public function test_validates_required_slot_parameter(): void
    {
        $response = $this->getJson('/api/v1/banners');

        $response->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');

        // Check that validation failed for slot
        $this->assertArrayHasKey('slot', $response->json('error.details') ?? []);
    }

    public function test_validates_lang_parameter(): void
    {
        BannerSlot::create([
            'code' => 'test_slot',
            'name_en' => 'Test Slot',
            'max_items' => 1,
            'is_active' => true,
        ]);

        $response = $this->getJson('/api/v1/banners?slot=test_slot&lang=invalid');

        $response->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');

        // Check that validation failed for lang
        $this->assertArrayHasKey('lang', $response->json('error.details') ?? []);
    }
}
