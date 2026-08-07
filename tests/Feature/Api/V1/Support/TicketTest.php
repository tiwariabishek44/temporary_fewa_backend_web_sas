<?php

namespace Tests\Feature\Api\V1\Support;

use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Models\User;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TicketTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_can_create_support_ticket(): void
    {
        $user = User::factory()->create();

        $payload = [
            'subject' => 'Need help with renewal',
            'message' => 'Please assist with my renewal invoice.',
            'category' => 'billing',
        ];

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/v1/support/tickets', $payload);

        $response->assertCreated();

        $this->assertDatabaseHas('support_tickets', [
            'user_id' => $user->id,
            'subject' => 'Need help with renewal',
        ]);

        $ticketId = SupportTicket::query()->value('id');

        $reply = $this->actingAs($user, 'sanctum')->postJson("/api/v1/support/tickets/{$ticketId}/messages", [
            'message' => 'Following up on the previous request.',
        ]);

        $reply->assertCreated();

        $this->assertDatabaseHas('support_ticket_messages', [
            'ticket_id' => $ticketId,
            'sender_type' => 'user',
        ]);
    }

    public function test_member_can_fetch_support_categories(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/support/categories?lang=ne');

        $response->assertOk()
            ->assertJsonPath('data.items.0.slug', 'general')
            ->assertJsonPath('data.items.0.label_en', __('support.categories.general', [], 'en'))
            ->assertJsonPath('data.items.0.label_ne', __('support.categories.general', [], 'ne'))
            ->assertJsonCount(3, 'data.items');
    }
}
