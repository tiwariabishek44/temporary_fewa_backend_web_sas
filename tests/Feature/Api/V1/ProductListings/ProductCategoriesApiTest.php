<?php

namespace Tests\Feature\Api\V1\ProductListings;

use App\Http\Controllers\Api\V1\ProductListings\ProductController;
use App\Models\ProductCategory;
use App\Services\ProductListings\ProductListingSettings;
use Illuminate\Http\Request;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class ProductCategoriesApiTest extends TestCase
{
    use RefreshDatabase;
    use CreatesTenant;

    public function test_categories_returns_only_active_categories(): void
    {
        ProductListingSettings::setPublicEnabled(true);

        $active = ProductCategory::factory()->create(['name_en' => 'Active Cat', 'is_active' => true]);
        ProductCategory::factory()->create(['name_en' => 'Inactive Cat', 'is_active' => false]);

        $response = (new ProductController())->categories(Request::create('/api/v1/products/categories', 'GET'));
        $payload = $response->getData(true);

        $this->assertNull($payload['error']);
        $names = array_column($payload['data']['items'], 'name');
        $this->assertContains('Active Cat', $names);
        $this->assertNotContains('Inactive Cat', $names);
    }

    public function test_categories_returns_404_when_public_disabled(): void
    {
        ProductListingSettings::setPublicEnabled(false);

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);

        (new ProductController())->categories(Request::create('/api/v1/products/categories', 'GET'));
    }

    public function test_categories_response_includes_bilingual_fields(): void
    {
        ProductListingSettings::setPublicEnabled(true);

        ProductCategory::factory()->create(['name_en' => 'Electronics', 'name_ne' => 'इलेक्ट्रोनिक्स', 'is_active' => true]);

        $response = (new ProductController())->categories(Request::create('/api/v1/products/categories', 'GET'));
        $payload = $response->getData(true);

        $this->assertNull($payload['error']);
        $item = $payload['data']['items'][0];
        $this->assertArrayHasKey('id', $item);
        $this->assertArrayHasKey('name', $item);
        $this->assertArrayHasKey('name_ne', $item);
        $this->assertArrayHasKey('is_active', $item);
        $this->assertSame('Electronics', $item['name']);
        $this->assertSame('इलेक्ट्रोनिक्स', $item['name_ne']);
        $this->assertTrue($item['is_active']);
    }
}
