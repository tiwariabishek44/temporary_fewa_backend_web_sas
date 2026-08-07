<?php
// tests/Feature/Api/V1/ProductListings/ProductEnquiryTest.php
namespace Tests\Feature\Api\V1\ProductListings;

use App\Http\Controllers\Api\V1\ProductListings\ProductEnquiryController;
use App\Models\BusinessListing;
use App\Models\ProductListing;
use App\Models\User;
use App\Services\Chat\ChatService;
use Illuminate\Http\Request;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class ProductEnquiryTest extends TestCase
{
    use RefreshDatabase;
    use CreatesTenant;

    public function test_enquiry_creates_dm_with_product_reference_message(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->create();
        $product = ProductListing::factory()->for(BusinessListing::factory()->create(['user_id' => $seller->id]))->active()->create(['name' => 'Mug']);

        $request = Request::create("/api/v1/products/{$product->id}/enquiry", 'POST');
        $request->setUserResolver(fn () => $buyer);

        $response = (new ProductEnquiryController())->store($request, $product, app(ChatService::class));
        $data = $response->getData(true);

        $this->assertArrayHasKey('chat_id', $data['data']);
        $this->assertDatabaseHas('chat_messages', [
            'id' => $data['data']['message_id'], 'product_listing_id' => $product->id,
        ]);
    }

    public function test_buyer_cannot_enquire_own_product(): void
    {
        $seller = User::factory()->create();
        $product = ProductListing::factory()->for(BusinessListing::factory()->create(['user_id' => $seller->id]))->active()->create();

        $request = Request::create("/api/v1/products/{$product->id}/enquiry", 'POST');
        $request->setUserResolver(fn () => $seller);

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        (new ProductEnquiryController())->store($request, $product, app(ChatService::class));
    }
}
