<?php
// tests/Feature/Chat/ProductReferenceMessageTest.php
namespace Tests\Feature\Chat;

use App\Models\BusinessListing;
use App\Models\Chat;
use App\Models\ProductListing;
use App\Models\User;
use App\Services\Chat\ChatService;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class ProductReferenceMessageTest extends TestCase
{
    use RefreshDatabase;
    use CreatesTenant;

    public function test_message_persists_product_reference(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->create();
        $product = ProductListing::factory()->for(BusinessListing::factory()->create(['user_id' => $seller->id]))->active()->create();

        $svc = app(ChatService::class);
        $chat = $svc->createDm('user', $buyer->id, 'user', $seller->id);
        $message = $svc->sendMessage($chat, 'user', $buyer->id, null, [
            'body' => "Interested in {$product->name}", 'product_listing_id' => $product->id,
        ]);

        $this->assertSame($product->id, $message->fresh()->product_listing_id);
    }

    public function test_ordinary_message_has_null_product_reference(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $svc = app(ChatService::class);
        $chat = $svc->createDm('user', $a->id, 'user', $b->id);
        $message = $svc->sendMessage($chat, 'user', $a->id, null, ['body' => 'hello']);

        $this->assertNull($message->fresh()->product_listing_id);
    }
}
