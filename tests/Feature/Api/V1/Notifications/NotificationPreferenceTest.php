<?php

namespace Tests\Feature\Api\V1\Notifications;

use App\Models\User;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class NotificationPreferenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_lists_default_preferences_when_none_persisted(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/notifications/preferences');

        $response->assertOk()
            ->assertJsonCount(4, 'data.preferences');

        $channels = collect($response->json('data.preferences'))
            ->pluck('channel')
            ->all();

        $this->assertEqualsCanonicalizing(['in_app', 'push', 'sms', 'email'], $channels);
    }

    public function test_updates_preferences(): void
    {
        $user = User::factory()->create();

        $payload = [
            'preferences' => [
                ['channel' => 'push', 'enabled' => false, 'topic' => null],
                ['channel' => 'sms', 'enabled' => true, 'topic' => null],
            ],
        ];

        $response = $this->actingAs($user, 'sanctum')
            ->patchJson('/api/v1/notifications/preferences', $payload);

        $response->assertOk()
            ->assertJsonPath('data.preferences.0.channel', 'in_app');

        $this->assertDatabaseHas('notification_preferences', [
            'user_id' => $user->id,
            'channel' => 'push',
            'enabled' => false,
        ]);

        $this->assertDatabaseHas('notification_preferences', [
            'user_id' => $user->id,
            'channel' => 'sms',
            'enabled' => true,
        ]);
    }
}
