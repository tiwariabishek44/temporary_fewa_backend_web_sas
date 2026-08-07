<?php
// tests/Unit/Models/ProductImageTest.php
namespace Tests\Unit\Models;

use App\Models\ProductImage;
use App\Models\ProductListing;
use App\Models\BusinessListing;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class ProductImageTest extends TestCase
{
    use RefreshDatabase;
    use CreatesTenant;

    public function test_primary_image_relation_returns_only_primary(): void
    {
        $product = ProductListing::factory()->for(BusinessListing::factory())->create();
        ProductImage::create(['product_listing_id' => $product->id, 'image_path' => 'product-listings/1/a.jpg', 'is_primary' => false, 'sort_order' => 1]);
        ProductImage::create(['product_listing_id' => $product->id, 'image_path' => 'product-listings/1/b.jpg', 'is_primary' => true, 'sort_order' => 0]);

        $this->assertSame('product-listings/1/b.jpg', $product->primaryImage->image_path);
        $this->assertStringContainsString('product-listings/1/b.jpg', $product->primaryImage->url);
    }
}
