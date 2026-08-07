<?php

namespace Tests\Unit\Services\ProductListings;

use App\Models\BusinessListing;
use App\Models\ProductListing;
use App\Services\ProductListings\ProductImageStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class ProductImageStoreTest extends TestCase
{
    use RefreshDatabase;
    use CreatesTenant;

    public function test_store_places_file_under_product_directory(): void
    {
        Storage::fake('public');
        $product = ProductListing::factory()->for(BusinessListing::factory())->create();

        $path = ProductImageStore::store($product, UploadedFile::fake()->image('p.jpg'), 0);

        $this->assertSame("product-listings/{$product->id}/image-0.jpg", $path);
        Storage::disk('public')->assertExists($path);
    }
}
