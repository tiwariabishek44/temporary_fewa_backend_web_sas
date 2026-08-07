<?php
// tests/Unit/Services/Chat/ChatPushPayloadTest.php
namespace Tests\Unit\Services\Chat;

use App\Models\BusinessListing;
use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\ChatParticipant;
use App\Models\ProductListing;
use App\Models\User;
use App\Services\Chat\ChatPushNotifier;
use App\Services\Chat\ChatService;
use Illuminate\Support\Facades\Bus;
use App\Jobs\Chat\NotifyChatMessageJob;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class ChatPushPayloadTest extends TestCase
{
    use RefreshDatabase;
    use CreatesTenant;

    public function test_payload_includes_product_fields_when_referenced(): void
    {
        Bus::fake([NotifyChatMessageJob::class]);

        $product = ProductListing::factory()->for(BusinessListing::factory())->active()->create(['name' => 'Mug']);

        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $chat = app(ChatService::class)->createDm('user', $userA->id, 'user', $userB->id);

        $message = ChatMessage::create([
            'chat_id' => $chat->id,
            'sender_type' => 'user',
            'sender_user_id' => $userA->id,
            'body' => 'hi',
            'product_listing_id' => $product->id,
        ]);

        $message->load('productListing');

        $payload = (new \ReflectionMethod(ChatPushNotifier::class, 'buildDataPayload'))
            ->invoke(app(ChatPushNotifier::class), $chat, $message);

        $this->assertSame((string) $product->id, $payload['product_id']);
        $this->assertSame('Mug', $payload['product_name']);
    }
}
