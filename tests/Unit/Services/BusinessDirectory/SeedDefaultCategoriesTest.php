<?php

namespace Tests\Unit\Services\BusinessDirectory;

use App\Models\BusinessCategory;
use App\Services\BusinessDirectory\SeedDefaultCategories;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class SeedDefaultCategoriesTest extends TestCase
{
    use RefreshDatabase;

    public function test_run_seeds_three_active_categories(): void
    {
        (new SeedDefaultCategories)->run();

        $this->assertSame(3, BusinessCategory::query()->count());
        foreach (['Retail', 'Suppliers', 'Manufacturer'] as $name) {
            $cat = BusinessCategory::query()->where('name_en', $name)->first();
            $this->assertNotNull($cat, "Missing category {$name}");
            $this->assertTrue($cat->is_active);
            $this->assertNotEmpty($cat->slug);
        }
    }

    public function test_run_is_idempotent(): void
    {
        (new SeedDefaultCategories)->run();
        (new SeedDefaultCategories)->run();

        $this->assertSame(3, BusinessCategory::query()->count());
    }
}
