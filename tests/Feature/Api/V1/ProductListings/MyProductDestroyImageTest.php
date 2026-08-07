<?php

namespace Tests\Feature\Api\V1\ProductListings;

use App\Http\Controllers\Api\V1\ProductListings\MyProductController;
use App\Models\BusinessListing;
use App\Models\ProductImage;
use App\Models\ProductListing;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class MyProductDestroyImageTest extends TestCase
{
    use RefreshDatabase;
    use CreatesTenant;

    public function test_owner_can_delete_a_product_image(): void
    {
        Storage::fake('public');

        $owner = User::factory()->create();
        $business = BusinessListing::factory()->create(['user_id' => $owner->id]);
        $product = ProductListing::factory()->for($business)->active()->create();

        $imagePath = 'product-listings/0/test-image.jpg';
        Storage::disk('public')->put($imagePath, 'fake-image-content');

        $image = ProductImage::factory()->create([
            'product_listing_id' => $product->id,
            'image_path' => $imagePath,
            'is_primary' => false,
        ]);

        $request = Request::create('/');
        $request->setUserResolver(fn () => $owner);

        (new MyProductController())->destroyImage($request, $product, $image);

        $this->assertDatabaseMissing('product_images', ['id' => $image->id]);
        Storage::disk('public')->assertMissing($imagePath);
    }

    public function test_deleting_primary_image_promotes_next_image(): void
    {
        Storage::fake('public');

        $owner = User::factory()->create();
        $business = BusinessListing::factory()->create(['user_id' => $owner->id]);
        $product = ProductListing::factory()->for($business)->active()->create();

        $primaryPath = 'product-listings/0/primary.jpg';
        $secondPath = 'product-listings/0/second.jpg';
        Storage::disk('public')->put($primaryPath, 'fake');
        Storage::disk('public')->put($secondPath, 'fake');

        $primary = ProductImage::factory()->create([
            'product_listing_id' => $product->id,
            'image_path' => $primaryPath,
            'is_primary' => true,
            'sort_order' => 0,
        ]);
        $second = ProductImage::factory()->create([
            'product_listing_id' => $product->id,
            'image_path' => $secondPath,
            'is_primary' => false,
            'sort_order' => 1,
        ]);

        $request = Request::create('/');
        $request->setUserResolver(fn () => $owner);

        (new MyProductController())->destroyImage($request, $product, $primary);

        $this->assertDatabaseMissing('product_images', ['id' => $primary->id]);
        $this->assertDatabaseHas('product_images', ['id' => $second->id, 'is_primary' => true]);
    }

    public function test_non_owner_gets_403(): void
    {
        Storage::fake('public');

        $owner = User::factory()->create();
        $other = User::factory()->create();
        $business = BusinessListing::factory()->create(['user_id' => $owner->id]);
        $product = ProductListing::factory()->for($business)->active()->create();
        $image = ProductImage::factory()->create(['product_listing_id' => $product->id]);

        // other user has no business listing => resolveBusiness aborts 403
        $request = Request::create('/');
        $request->setUserResolver(fn () => $other);

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);

        (new MyProductController())->destroyImage($request, $product, $image);
    }

    public function test_image_belonging_to_different_product_returns_404(): void
    {
        Storage::fake('public');

        $owner = User::factory()->create();
        $business = BusinessListing::factory()->create(['user_id' => $owner->id]);
        $product = ProductListing::factory()->for($business)->active()->create();
        $otherProduct = ProductListing::factory()->for($business)->active()->create();

        $image = ProductImage::factory()->create(['product_listing_id' => $otherProduct->id]);

        $request = Request::create('/');
        $request->setUserResolver(fn () => $owner);

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);

        (new MyProductController())->destroyImage($request, $product, $image);
    }
}
