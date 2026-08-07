<?php

namespace Tests\Feature\Api\V1\ProductListings;

use App\Http\Controllers\Api\V1\ProductListings\MyProductController;
use App\Http\Requests\Api\V1\ProductListings\StoreProductRequest;
use App\Models\BusinessListing;
use App\Models\ProductListing;
use App\Models\User;
use App\Services\ProductListings\ProductListingService;
use Illuminate\Http\Request;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class MyProductControllerTest extends TestCase
{
    use RefreshDatabase;
    use CreatesTenant;

    public function test_store_creates_pending_product_for_callers_business(): void
    {
        $owner = User::factory()->create();
        BusinessListing::factory()->create(['user_id' => $owner->id]);

        $request = StoreProductRequest::create('/api/v1/me/products', 'POST', [
            'name' => 'API Created', 'price' => 99, 'is_available' => true,
        ]);
        $request->setUserResolver(fn () => $owner);
        $request->setContainer(app())->validateResolved();

        (new MyProductController())->store($request, app(ProductListingService::class));

        $this->assertDatabaseHas('product_listings', ['name' => 'API Created', 'status' => ProductListing::STATUS_PENDING]);
    }
}
