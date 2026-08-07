<?php

namespace Tests\Feature\Api\V1\PressReleases;

use App\Models\PressRelease;
use App\Models\PressReleaseCategory;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class PressReleaseByCategoryApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_by_category_filters_results(): void
    {
        $cat1 = PressReleaseCategory::create([
            'name_en' => 'Financial',
            'slug' => 'financial',
            'order_index' => 10,
            'is_active' => true,
        ]);

        $cat2 = PressReleaseCategory::create([
            'name_en' => 'Corporate',
            'slug' => 'corporate',
            'order_index' => 20,
            'is_active' => true,
        ]);

        $pr1 = PressRelease::factory()->published()->create();
        $pr1->categories()->attach($cat1->id);

        $pr2 = PressRelease::factory()->published()->create();
        $pr2->categories()->attach($cat2->id);

        $response = $this->getJson('/api/v1/press-releases/categories/financial/press-releases');

        $response->assertOk()
            ->assertJsonPath('data.category.slug', 'financial')
            ->assertJsonCount(1, 'data.items');
    }

    public function test_inactive_category_returns_404(): void
    {
        PressReleaseCategory::create([
            'name_en' => 'Inactive',
            'slug' => 'inactive',
            'order_index' => 10,
            'is_active' => false,
        ]);

        $response = $this->getJson('/api/v1/press-releases/categories/inactive/press-releases');

        $response->assertNotFound();
    }
}
