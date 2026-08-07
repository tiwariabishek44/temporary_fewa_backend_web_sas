<?php

namespace Tests\Feature\BusinessDirectory;

use App\Models\BusinessListing;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\Province;
use App\Services\BusinessDirectory\SeedDefaultCategories;
use Database\Seeders\BusinessDirectoryDemoSeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_active_listings_across_categories(): void
    {
        $province = Province::create(['name_en' => 'Bagmati', 'is_active' => true]);
        $district = District::create(['province_id' => $province->id, 'name_en' => 'Kathmandu', 'is_active' => true]);
        LocalLevel::create(['district_id' => $district->id, 'name_en' => 'KMC', 'type' => 'metropolitan', 'is_active' => true]);
        (new SeedDefaultCategories)->run();

        (new BusinessDirectoryDemoSeeder)->run();

        $listings = BusinessListing::query()->where('status', BusinessListing::STATUS_ACTIVE)->get();
        $this->assertGreaterThanOrEqual(9, $listings->count());
        $this->assertSame(3, $listings->pluck('category_id')->unique()->filter()->count());
    }

    public function test_seeder_is_idempotent(): void
    {
        $province = Province::create(['name_en' => 'Bagmati', 'is_active' => true]);
        $district = District::create(['province_id' => $province->id, 'name_en' => 'Kathmandu', 'is_active' => true]);
        LocalLevel::create(['district_id' => $district->id, 'name_en' => 'KMC', 'type' => 'metropolitan', 'is_active' => true]);
        (new SeedDefaultCategories)->run();

        (new BusinessDirectoryDemoSeeder)->run();
        $first = BusinessListing::query()->count();
        (new BusinessDirectoryDemoSeeder)->run();

        $this->assertSame($first, BusinessListing::query()->count());
    }
}
