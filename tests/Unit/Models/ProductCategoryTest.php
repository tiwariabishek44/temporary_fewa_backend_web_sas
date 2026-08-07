<?php

namespace Tests\Unit\Models;

use App\Models\ProductCategory;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class ProductCategoryTest extends TestCase
{
    use RefreshDatabase;
    use CreatesTenant;

    public function test_active_scope_filters_inactive(): void
    {
        ProductCategory::create(['name_en' => 'Active', 'sort_order' => 10, 'is_active' => true]);
        ProductCategory::create(['name_en' => 'Hidden', 'sort_order' => 20, 'is_active' => false]);

        $this->assertSame(1, ProductCategory::query()->active()->count());
        $this->assertTrue((bool) ProductCategory::query()->active()->first()->is_active);
    }
}
