<?php

namespace Tests\Feature\Api\V1\News;

use App\Models\News;
use App\Models\NewsCategory;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class NewsCategoryApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_active_categories_in_order(): void
    {
        $first = NewsCategory::create([
            'name_en' => 'Policy Updates',
            'name_ne' => 'नीति अपडेट',
            'slug' => 'policy-updates',
            'order_index' => 10,
            'is_active' => true,
        ]);

        $second = NewsCategory::create([
            'name_en' => 'Events',
            'name_ne' => 'कार्यक्रम',
            'slug' => 'events',
            'order_index' => 5,
            'is_active' => true,
        ]);

        $inactive = NewsCategory::create([
            'name_en' => 'Archived',
            'name_ne' => 'पुरानो',
            'slug' => 'archived',
            'order_index' => 1,
            'is_active' => false,
        ]);

        News::factory()->published()->create([
            'slug' => Str::slug('Policy Story 1'),
        ])->categories()->attach($first->id);

        News::factory()->published()->create([
            'slug' => Str::slug('Event Story 1'),
        ])->categories()->attach($second->id);

        $response = $this->getJson('/api/v1/news/categories?lang=en');

        $response->assertOk()
            ->assertJsonPath('meta.count', 2)
            ->assertJsonPath('data.items.0.slug', $second->slug) // lower order_index first
            ->assertJsonPath('data.items.0.news_count', 1)
            ->assertJsonMissingPath('data.items.2');

        $slugs = collect($response->json('data.items'))->pluck('slug');
        $this->assertFalse($slugs->contains($inactive->slug));
    }
}
