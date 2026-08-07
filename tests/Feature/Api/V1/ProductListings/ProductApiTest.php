<?php
// tests/Feature/Api/V1/ProductListings/ProductApiTest.php
namespace Tests\Feature\Api\V1\ProductListings;

use App\Http\Controllers\Api\V1\ProductListings\ProductController;
use App\Models\BusinessListing;
use App\Models\ProductListing;
use Illuminate\Http\Request;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class ProductApiTest extends TestCase
{
    use RefreshDatabase;
    use CreatesTenant;

    public function test_index_returns_only_active_items(): void
    {
        $business = BusinessListing::factory()->create();
        ProductListing::factory()->for($business)->active()->create(['name' => 'API Widget']);
        ProductListing::factory()->for($business)->pending()->create(['name' => 'Pending Widget']);

        $response = (new ProductController())->index(Request::create('/api/v1/products', 'GET'));
        $payload = $response->getData(true);

        $names = array_column($payload['data']['items'], 'name');
        $this->assertContains('API Widget', $names);
        $this->assertNotContains('Pending Widget', $names);
    }
}
