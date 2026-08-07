<?php

namespace Tests\Feature\Api\V1\PressReleases;

use App\Models\PressRelease;
use App\Models\PressReleaseCategory;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PressReleaseLatestApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_limit_param_controls_count_and_includes_locale_blocks(): void
    {
        $category = PressReleaseCategory::create([
            'name_en' => 'Corporate',
            'name_ne' => 'कर्पोरेट',
            'slug' => 'corporate',
            'order_index' => 0,
            'is_active' => true,
        ]);

        foreach (range(1, 3) as $index) {
            $pr = PressRelease::factory()->published()->create([
                'slug' => Str::slug('corporate-'.$index).'-'.$index,
                'title_ne' => 'शीर्षक '.$index,
                'summary_ne' => 'सारांश '.$index,
                'body_ne' => '<p>विवरण '.$index.'</p>',
                'published_at' => now()->subHours($index),
            ]);

            $pr->categories()->attach($category->id);
        }

        $response = $this->getJson('/api/v1/press-releases/latest?limit=2&include_all_locales=1');

        $response->assertOk()
            ->assertJsonPath('meta.limit', 2)
            ->assertJsonCount(2, 'data.items');

        $items = $response->json('data.items');
        $this->assertNotEmpty($items);
        $this->assertArrayHasKey('title_all_locales', $items[0]);
        $this->assertArrayHasKey('summary_all_locales', $items[0]);
        $this->assertArrayHasKey('source_organization', $items[0]);

        $timestamps = collect($items)->pluck('published_at');
        $this->assertTrue($timestamps->first() >= $timestamps->last());

        $filtered = $this->getJson('/api/v1/press-releases/latest?limit=3&category='.$category->slug);
        $filtered->assertOk()->assertJsonPath('meta.category', $category->slug);
    }
}
