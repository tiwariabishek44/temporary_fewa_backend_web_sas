<?php

namespace Tests\Feature\PublicSite;

use App\Models\AdminUser;
use App\Models\News;
use App\Models\Notice;
use App\Services\PublicSite\TickerService;
use Carbon\Carbon;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TickerServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_items_returns_published_news_and_notices_sorted_desc(): void
    {
        // Arrange: 12 published news + 12 published notices with varied dates
        $adminUser = AdminUser::factory()->create();

        // Create published news at staggered dates
        foreach (range(1, 12) as $i) {
            News::factory()->create([
                'publish_status' => 'published',
                'published_at' => Carbon::now()->subHours($i * 3),
                'title_en' => "News Item {$i}",
            ]);
        }

        // Create draft news (should be excluded)
        News::factory()->count(3)->create([
            'publish_status' => 'draft',
            'published_at' => null,
        ]);

        // Create published notices at staggered dates
        foreach (range(1, 12) as $i) {
            Notice::factory()->create([
                'publish_status' => 'published',
                'published_at' => Carbon::now()->subHours($i * 2),
                'created_by' => $adminUser->id,
                'title_en' => "Notice Item {$i}",
            ]);
        }

        // Create draft notices (should be excluded)
        Notice::factory()->count(3)->create([
            'publish_status' => 'draft',
            'published_at' => null,
            'created_by' => $adminUser->id,
        ]);

        // Act
        $service = new TickerService;
        $items = $service->items(10);

        // Assert: returns a collection
        $this->assertInstanceOf(\Illuminate\Support\Collection::class, $items);

        // Assert: at most 20 items (10 news + 10 notices max)
        $this->assertLessThanOrEqual(20, $items->count());

        // Assert: no draft items in result
        $publishedNewsIds = News::published()->pluck('id');
        $publishedNoticeIds = Notice::published()->pluck('id');

        foreach ($items as $item) {
            if ($item['type'] === 'news') {
                $this->assertContains($item['id'] ?? null, $publishedNewsIds->toArray(),
                    'Draft news should not appear in ticker');
            } elseif ($item['type'] === 'notice') {
                $this->assertContains($item['id'] ?? null, $publishedNoticeIds->toArray(),
                    'Draft notices should not appear in ticker');
            }
        }

        // Assert: items are sorted by published_at descending
        $timestamps = $items->pluck('published_at')->filter()->values();
        for ($i = 0; $i < $timestamps->count() - 1; $i++) {
            $this->assertGreaterThanOrEqual(
                $timestamps[$i + 1],
                $timestamps[$i],
                'Items should be sorted by published_at descending'
            );
        }

        // Assert: each item has the required shape
        foreach ($items as $item) {
            $this->assertArrayHasKey('type', $item);
            $this->assertArrayHasKey('title', $item);
            $this->assertArrayHasKey('url', $item);
            $this->assertArrayHasKey('published_at', $item);
            $this->assertContains($item['type'], ['news', 'notice'],
                "type must be 'news' or 'notice'");
            $this->assertIsString($item['title']);
            $this->assertIsString($item['url']);
        }

        // Assert: types present from both models
        $types = $items->pluck('type')->unique()->sort()->values()->all();
        $this->assertContains('news', $types);
        $this->assertContains('notice', $types);
    }

    public function test_drafts_are_excluded(): void
    {
        $adminUser = AdminUser::factory()->create();

        // Only drafts
        News::factory()->count(5)->create(['publish_status' => 'draft', 'published_at' => null]);
        Notice::factory()->count(5)->create([
            'publish_status' => 'draft',
            'published_at' => null,
            'created_by' => $adminUser->id,
        ]);

        $service = new TickerService;
        $items = $service->items();

        $this->assertCount(0, $items);
    }

    public function test_limit_parameter_controls_items_per_type(): void
    {
        $adminUser = AdminUser::factory()->create();

        News::factory()->count(6)->create([
            'publish_status' => 'published',
            'published_at' => now(),
        ]);

        Notice::factory()->count(6)->create([
            'publish_status' => 'published',
            'published_at' => now(),
            'created_by' => $adminUser->id,
        ]);

        $service = new TickerService;
        $items = $service->items(3);

        // With limit=3, at most 3 news + 3 notices = 6 total
        $this->assertLessThanOrEqual(6, $items->count());
        $this->assertLessThanOrEqual(3, $items->where('type', 'news')->count());
        $this->assertLessThanOrEqual(3, $items->where('type', 'notice')->count());
    }

    public function test_item_url_points_to_detail_page(): void
    {
        News::factory()->create([
            'publish_status' => 'published',
            'published_at' => now(),
            'slug' => 'test-news-slug',
            'title_en' => 'Test News',
        ]);

        $adminUser = AdminUser::factory()->create();
        $notice = Notice::factory()->create([
            'publish_status' => 'published',
            'published_at' => now(),
            'created_by' => $adminUser->id,
            'title_en' => 'Test Notice',
        ]);

        $service = new TickerService;
        $items = $service->items();

        $newsItem = $items->firstWhere('type', 'news');
        $noticeItem = $items->firstWhere('type', 'notice');

        $this->assertNotNull($newsItem);
        $this->assertStringContainsString('test-news-slug', $newsItem['url']);

        $this->assertNotNull($noticeItem);
        $this->assertStringContainsString((string) $notice->id, $noticeItem['url']);
    }

    public function test_title_is_localized(): void
    {
        News::factory()->create([
            'publish_status' => 'published',
            'published_at' => now(),
            'title_en' => 'English Title',
            'title_ne' => 'Nepali Title',
        ]);

        $service = new TickerService;

        // Default locale (en)
        app()->setLocale('en');
        $itemsEn = $service->items();
        $newsEn = $itemsEn->firstWhere('type', 'news');
        $this->assertEquals('English Title', $newsEn['title']);

        // Nepali locale
        app()->setLocale('ne');
        $itemsNe = $service->items();
        $newsNe = $itemsNe->firstWhere('type', 'news');
        $this->assertEquals('Nepali Title', $newsNe['title']);

        app()->setLocale('en'); // restore
    }

    public function test_merged_result_is_capped_to_limit_total(): void
    {
        // 10 published news + 10 published notices = 20 candidates; the merged,
        // time-sorted result must be capped to $limit TOTAL (latest by time).
        $adminUser = AdminUser::factory()->create();

        foreach (range(1, 10) as $i) {
            News::factory()->create([
                'publish_status' => 'published',
                'published_at' => Carbon::now()->subHours($i),
                'title_en' => "News {$i}",
            ]);
            Notice::factory()->create([
                'publish_status' => 'published',
                'published_at' => Carbon::now()->subHours($i)->subMinutes(30),
                'created_by' => $adminUser->id,
                'title_en' => "Notice {$i}",
            ]);
        }

        $service = new TickerService;

        // Default limit 10: 20 candidates -> exactly 10 returned.
        $this->assertCount(10, $service->items());

        // Explicit limit 5: never more than 5 total.
        $this->assertCount(5, $service->items(5));
    }
}
