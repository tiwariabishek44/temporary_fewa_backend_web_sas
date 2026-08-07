<?php

namespace Tests\Feature\Api\V1\Notifications;

use App\Models\DeviceToken;
use App\Models\User;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class DeviceTokenTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register_device_token(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/devices', [
                'token' => 'test-fcm-token-123',
                'platform' => 'android',
                'subscribed' => true,
            ]);

        $response->assertStatus(201)
            ->assertJsonStructure([
                'data' => [
                    'device' => [
                        'id',
                        'platform',
                        'is_active',
                        'token',
                    ],
                ],
                'meta',
                'error',
            ]);

        $this->assertNull($response->json('error'));
        $this->assertEquals('android', $response->json('data.device.platform'));
        $this->assertEquals(true, $response->json('data.device.is_active'));

        $this->assertDatabaseHas('device_tokens', [
            'user_id' => $user->id,
            'token' => 'test-fcm-token-123',
            'platform' => 'android',
            'is_active' => true,
        ]);
    }

    public function test_user_can_delete_device_token(): void
    {
        $user = User::factory()->create();
        $token = DeviceToken::factory()->create([
            'user_id' => $user->id,
            'token' => 'test-fcm-token-456',
            'platform' => 'ios',
        ]);

        $response = $this->actingAs($user, 'sanctum')
            ->deleteJson("/api/v1/devices/{$token->token}");

        $response->assertStatus(200)
            ->assertJson([
                'data' => [
                    'deleted' => true,
                ],
                'error' => null,
            ]);

        $this->assertDatabaseMissing('device_tokens', [
            'id' => $token->id,
        ]);
    }

    public function test_user_cannot_delete_other_users_device_token(): void
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();

        $token = DeviceToken::factory()->create([
            'user_id' => $user2->id,
            'token' => 'other-user-token',
            'platform' => 'android',
        ]);

        $response = $this->actingAs($user1, 'sanctum')
            ->deleteJson("/api/v1/devices/{$token->token}");

        $response->assertStatus(404);

        $this->assertDatabaseHas('device_tokens', [
            'id' => $token->id,
        ]);
    }

    public function test_device_token_operations_require_authentication(): void
    {
        $response = $this->postJson('/api/v1/devices', [
            'token' => 'test-token',
            'platform' => 'android',
        ]);
        $response->assertStatus(401);

        $response = $this->deleteJson('/api/v1/devices/test-token');
        $response->assertStatus(401);
    }
}
