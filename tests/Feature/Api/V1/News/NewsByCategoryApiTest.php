<?php

namespace Tests\Feature\Api\V1\News;

use App\Models\News;
use App\Models\NewsCategory;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class NewsByCategoryApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_news_filtered_by_category_with_cursor(): void
    {
        $category = NewsCategory::create([
            'name_en' => 'Highlights',
            'name_ne' => 'मुख्य समाचार',
            'slug' => 'highlights',
            'order_index' => 1,
            'is_active' => true,
        ]);

        foreach (range(1, 6) as $index) {
            $news = News::factory()->published()->create([
                'slug' => Str::slug('highlight-'.$index).'-'.$index,
                'published_at' => now()->subMinutes($index * 5),
            ]);

            $news->categories()->attach($category->id);
        }

        $response = $this->getJson('/api/v1/news/categories/'.$category->slug.'/news?page_size=5');

        $response->assertOk()
            ->assertJsonPath('data.category.slug', $category->slug)
            ->assertJsonPath('meta.page_size', 5)
            ->assertJsonCount(5, 'data.items');

        $nextCursor = $response->json('meta.next_cursor');
        $this->assertNotNull($nextCursor);

        $secondPage = $this->getJson('/api/v1/news/categories/'.$category->slug.'/news?page_size=5&cursor='.urlencode($nextCursor));
        $secondPage->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.category.slug', $category->slug);
    }

    public function test_inactive_category_returns_not_found(): void
    {
        $category = NewsCategory::create([
            'name_en' => 'Hidden',
            'name_ne' => 'लुकेको',
            'slug' => 'hidden',
            'order_index' => 99,
            'is_active' => false,
        ]);

        $this->getJson('/api/v1/news/categories/'.$category->slug.'/news')
            ->assertNotFound();
    }
}
