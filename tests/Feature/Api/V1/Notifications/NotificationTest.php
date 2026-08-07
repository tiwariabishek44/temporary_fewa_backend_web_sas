<?php

namespace Tests\Feature\Api\V1\Notifications;

use App\Models\Notification;
use App\Models\NotificationRead;
use App\Models\User;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_list_their_notifications(): void
    {
        $user = User::factory()->create();

        // Create user-specific notification
        Notification::factory()->create([
            'user_id' => $user->id,
            'type' => 'membership_status',
            'title_en' => 'Test Notification',
            'body_en' => 'Test Body',
            'sent_at' => now(),
        ]);

        // Create broadcast notification
        Notification::factory()->create([
            'user_id' => null,
            'type' => 'notice_published',
            'title_en' => 'Broadcast',
            'body_en' => 'Broadcast Body',
            'sent_at' => now(),
        ]);

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/notifications?lang=en');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'items' => [
                        '*' => [
                            'id',
                            'type',
                            'title',
                            'body',
                            'link',
                            'channel_mask',
                            'sent_at',
                            'read',
                        ],
                    ],
                ],
                'meta' => [
                    'next_cursor',
                    'prev_cursor',
                    'page_size',
                    'unread_count',
                ],
                'error',
            ]);

        $this->assertNull($response->json('error'));
        $this->assertCount(2, $response->json('data.items'));
        $this->assertEquals(2, $response->json('meta.unread_count'));
    }

    public function test_user_can_mark_notification_as_read(): void
    {
        $user = User::factory()->create();
        $notification = Notification::factory()->create([
            'user_id' => $user->id,
            'sent_at' => now(),
        ]);

        $response = $this->actingAs($user, 'sanctum')
            ->postJson("/api/v1/notifications/{$notification->id}/read");

        $response->assertStatus(200)
            ->assertJson([
                'data' => [
                    'read' => true,
                ],
                'error' => null,
            ]);

        $this->assertDatabaseHas('notification_reads', [
            'notification_id' => $notification->id,
            'user_id' => $user->id,
        ]);
    }

    public function test_unread_count_decreases_after_marking_as_read(): void
    {
        $user = User::factory()->create();
        $notification1 = Notification::factory()->create(['user_id' => $user->id, 'sent_at' => now()]);
        $notification2 = Notification::factory()->create(['user_id' => $user->id, 'sent_at' => now()]);

        // Check initial unread count
        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/notifications');
        $this->assertEquals(2, $response->json('meta.unread_count'));

        // Mark one as read
        NotificationRead::create([
            'notification_id' => $notification1->id,
            'user_id' => $user->id,
            'read_at' => now(),
        ]);

        // Check updated unread count
        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/notifications');
        $this->assertEquals(1, $response->json('meta.unread_count'));
    }

    public function test_notification_list_requires_authentication(): void
    {
        $response = $this->getJson('/api/v1/notifications');
        $response->assertStatus(401);
    }
}
