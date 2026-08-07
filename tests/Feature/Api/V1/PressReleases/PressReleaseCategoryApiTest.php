<?php

namespace Tests\Feature\Api\V1\PressReleases;

use App\Models\PressReleaseCategory;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class PressReleaseCategoryApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_categories_returns_active_categories_with_count(): void
    {
        PressReleaseCategory::create([
            'name_en' => 'Financial',
            'name_ne' => 'वित्तीय',
            'slug' => 'financial',
            'order_index' => 10,
            'is_active' => true,
        ]);

        PressReleaseCategory::create([
            'name_en' => 'Inactive',
            'name_ne' => 'निष्क्रिय',
            'slug' => 'inactive',
            'order_index' => 20,
            'is_active' => false,
        ]);

        $response = $this->getJson('/api/v1/press-releases/categories');

        $response->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'items' => [
                        '*' => ['slug', 'name', 'order_index', 'is_active', 'press_release_count'],
                    ],
                ],
                'meta' => ['count'],
            ]);

        $items = $response->json('data.items');
        $this->assertCount(1, $items);
        $this->assertEquals('financial', $items[0]['slug']);
    }
}
