<?php

namespace Tests\Feature\Api\V1\Notifications;

use App\Models\Notification;
use App\Models\NotificationRead;
use App\Models\User;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class NotificationDetailTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_view_and_dismiss_notification(): void
    {
        $user = User::factory()->create();
        $notification = Notification::factory()->create([
            'user_id' => $user->id,
            'title_en' => 'Test notice',
            'body_en' => 'Test body',
            'channel_mask' => 1,
        ]);

        $show = $this->actingAs($user, 'sanctum')
            ->getJson("/api/v1/notifications/{$notification->id}");

        $show->assertOk()
            ->assertJsonPath('data.notification.title', 'Test notice');

        $dismiss = $this->actingAs($user, 'sanctum')
            ->deleteJson("/api/v1/notifications/{$notification->id}");

        $dismiss->assertOk()
            ->assertJsonPath('data.dismissed', true);

        $this->assertDatabaseHas('notification_reads', [
            'notification_id' => $notification->id,
            'user_id' => $user->id,
        ]);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/notifications')
            ->assertJsonCount(0, 'data.items');
    }
}
