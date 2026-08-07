<?php

namespace Tests\Feature\Api\V1\Notifications;

use App\Models\Notification;
use App\Models\NotificationRead;
use App\Models\User;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class UnreadCountTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_returns_unread_count(): void
    {
        $user = User::factory()->create();

        $readNotification = Notification::factory()->create([
            'user_id' => $user->id,
            'sent_at' => now(),
        ]);

        $unreadNotification = Notification::factory()->create([
            'user_id' => $user->id,
            'sent_at' => now(),
        ]);

        NotificationRead::query()->create([
            'notification_id' => $readNotification->id,
            'user_id' => $user->id,
            'read_at' => now(),
        ]);

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/notifications/unread-count');

        $response->assertOk()
            ->assertJsonPath('data.unread_count', 1)
            ->assertJsonPath('error', null);
    }

    public function test_mark_all_read_endpoint_marks_notifications(): void
    {
        $user = User::factory()->create();

        $notifications = Notification::factory()->count(3)->create([
            'user_id' => $user->id,
            'sent_at' => now(),
        ]);

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/notifications/mark-all-read', [
                'notification_ids' => $notifications->take(2)->pluck('id')->all(),
            ]);

        $response->assertOk()
            ->assertJsonPath('data.updated', 2)
            ->assertJsonPath('data.unread_count', 1);

        $this->assertDatabaseCount('notification_reads', 2);
    }
}
