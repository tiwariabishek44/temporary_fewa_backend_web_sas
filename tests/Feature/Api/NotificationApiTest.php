<?php

namespace Tests\Feature\Api;

use App\Models\Notification;
use App\Models\NotificationRead;
use App\Models\User;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class NotificationApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_reads_notifications_and_registers_device(): void
    {
        $user = User::factory()->create();

        $direct = Notification::query()->create([
            'user_id' => $user->id,
            'type' => 'invoice_issued',
            'title_en' => 'Invoice issued',
            'body_en' => 'Please review your invoice.',
            'channel_mask' => 1,
            'sent_at' => now(),
        ]);

        $broadcast = Notification::query()->create([
            'user_id' => null,
            'topic' => 'general_updates',
            'type' => 'notice_published',
            'title_en' => 'New notice',
            'body_en' => 'A new notice is available.',
            'channel_mask' => 1,
            'sent_at' => now(),
        ]);

        NotificationRead::query()->create([
            'notification_id' => $direct->id,
            'user_id' => $user->id,
            'read_at' => now(),
        ]);

        $index = $this->actingAs($user, 'sanctum')->getJson('/api/v1/notifications');

        $index->assertOk()
            ->assertJsonPath('data.items.0.read', true)
            ->assertJsonPath('data.items.1.read', false);

        $mark = $this->actingAs($user, 'sanctum')->postJson('/api/v1/notifications/'.$broadcast->id.'/read');

        $mark->assertOk()->assertJsonPath('data.read', true);

        $this->assertDatabaseHas('notification_reads', [
            'notification_id' => $broadcast->id,
            'user_id' => $user->id,
        ]);

        $device = $this->actingAs($user, 'sanctum')->postJson('/api/v1/devices', [
            'token' => 'device-token-123',
            'platform' => 'android',
        ]);

        $device->assertCreated()
            ->assertJsonPath('data.device.token', 'device-token-123');

        $this->assertDatabaseHas('device_tokens', [
            'token' => 'device-token-123',
            'user_id' => $user->id,
        ]);
    }
}
