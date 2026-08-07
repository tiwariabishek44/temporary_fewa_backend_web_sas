<?php

namespace Tests\Feature\Api\V1\Notices;

use App\Models\Notice;
use App\Models\Notification;
use App\Models\NotificationRead;
use App\Models\User;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class NoticeReadSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_marking_notice_read_links_notification(): void
    {
        $user = User::factory()->create();

        $notice = Notice::factory()->create([
            'publish_status' => 'published',
            'published_at' => now()->subMinute(),
            'channel_mask' => 3,
        ]);

        $notification = Notification::factory()->create([
            'user_id' => $user->id,
            'type' => 'notice_published',
            'link' => "/notices/{$notice->id}",
            'sent_at' => now(),
        ]);

        $response = $this->actingAs($user, 'sanctum')
            ->postJson("/api/v1/notices/{$notice->id}/read");

        $response->assertOk()
            ->assertJsonPath('data.read', true)
            ->assertJsonPath('data.notification_id', $notification->id);

        $this->assertDatabaseHas('notification_reads', [
            'notification_id' => $notification->id,
            'user_id' => $user->id,
        ]);
    }
}
