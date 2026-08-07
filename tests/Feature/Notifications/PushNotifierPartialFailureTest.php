<?php

namespace Tests\Feature\Notifications;

use App\Models\DeviceToken;
use App\Models\Notification;
use App\Models\User;
use App\Services\Notifications\PushNotifier;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use ReflectionProperty;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * FCM partial-failure tolerance for the per-token fan-out in
 * PushNotifier::send(): one token failing (transport error OR an FCM
 * UNREGISTERED rejection) must not abort the batch, and a permanently
 * undeliverable token is deactivated.
 */
class PushNotifierPartialFailureTest extends TestCase
{
    use RefreshDatabase;

    private function primeAccessToken(): void
    {
        $prop = new ReflectionProperty(PushNotifier::class, 'cachedAccessTokens');
        $prop->setAccessible(true);
        $prop->setValue(null, [
            '__shared__' => ['token' => 'fake-access-token', 'expires_at' => microtime(true) + 3000],
        ]);
    }

    protected function tearDown(): void
    {
        $prop = new ReflectionProperty(PushNotifier::class, 'cachedAccessTokens');
        $prop->setAccessible(true);
        $prop->setValue(null, []);

        parent::tearDown();
    }

    public function test_single_token_failure_does_not_abort_batch_and_prunes_dead_token(): void
    {
        config()->set('notifications.fcm.project_id', 'test-project');
        $this->primeAccessToken();

        $user = User::factory()->create(['is_active' => true]);

        // Dead token — FCM reports UNREGISTERED, so it must be deactivated.
        DeviceToken::factory()->create(['user_id' => $user->id, 'token' => 'dead-token', 'is_active' => true]);
        // Healthy token — must remain active.
        DeviceToken::factory()->create(['user_id' => $user->id, 'token' => 'good-token', 'is_active' => true]);

        Http::fake(function ($request) {
            $token = $request->data()['message']['token'] ?? '';

            if ($token === 'timeout-token') {
                // A one-off transport failure for a single token.
                throw new ConnectionException('cURL error 28: Operation timed out');
            }

            if ($token === 'dead-token') {
                return Http::response([
                    'error' => [
                        'code' => 404,
                        'status' => 'NOT_FOUND',
                        'details' => [[
                            '@type' => 'type.googleapis.com/google.firebase.fcm.v1.FcmError',
                            'errorCode' => 'UNREGISTERED',
                        ]],
                    ],
                ], 404);
            }

            return Http::response(['name' => 'projects/test-project/messages/1'], 200);
        });

        $results = app(PushNotifier::class)->send(
            Notification::factory()->create(),
            $user,
            collect(['good-token', 'timeout-token', 'dead-token']),
        );

        // Batch never aborted — a result recorded for every token, in order.
        $this->assertCount(3, $results);

        $byToken = collect($results)->keyBy('token');
        $this->assertTrue($byToken['good-token']['success']);
        $this->assertFalse($byToken['timeout-token']['success']);
        $this->assertFalse($byToken['dead-token']['success']);

        // Dead token pruned; healthy token untouched.
        $this->assertFalse((bool) DeviceToken::where('token', 'dead-token')->value('is_active'));
        $this->assertTrue((bool) DeviceToken::where('token', 'good-token')->value('is_active'));
    }

    /**
     * Negative control (D1): a REQUEST-level 400 INVALID_ARGUMENT — e.g. a
     * bad/oversized `data` value — fails identically for every token in the
     * fan-out. It must NEVER be treated as a dead token, or a single payload
     * regression would wipe the whole fleet's tokens.
     */
    public function test_request_level_invalid_argument_does_not_deactivate_any_token(): void
    {
        config()->set('notifications.fcm.project_id', 'test-project');
        $this->primeAccessToken();

        $user = User::factory()->create(['is_active' => true]);
        DeviceToken::factory()->create(['user_id' => $user->id, 'token' => 'healthy-a', 'is_active' => true]);
        DeviceToken::factory()->create(['user_id' => $user->id, 'token' => 'healthy-b', 'is_active' => true]);

        // 400 whose field violation is on the PAYLOAD, not the token.
        Http::fake(fn () => Http::response([
            'error' => [
                'code' => 400,
                'status' => 'INVALID_ARGUMENT',
                'message' => 'Invalid value at message.data',
                'details' => [[
                    '@type' => 'type.googleapis.com/google.rpc.BadRequest',
                    'fieldViolations' => [[
                        'field' => 'message.data[0].value',
                        'description' => 'value too long',
                    ]],
                ]],
            ],
        ], 400));

        $results = app(PushNotifier::class)->send(
            Notification::factory()->create(),
            $user,
            collect(['healthy-a', 'healthy-b']),
        );

        $this->assertCount(2, $results);
        $this->assertFalse($results[0]['success']);
        $this->assertFalse($results[1]['success']);

        // CRITICAL: a request-level failure must not deactivate the fleet.
        $this->assertTrue((bool) DeviceToken::where('token', 'healthy-a')->value('is_active'));
        $this->assertTrue((bool) DeviceToken::where('token', 'healthy-b')->value('is_active'));
    }

    /**
     * Negative control (D1): a transient 503/UNAVAILABLE (or QUOTA_EXCEEDED) is
     * retryable — the token is fine and must stay active.
     */
    public function test_transient_server_error_does_not_deactivate_token(): void
    {
        config()->set('notifications.fcm.project_id', 'test-project');
        $this->primeAccessToken();

        $user = User::factory()->create(['is_active' => true]);
        DeviceToken::factory()->create(['user_id' => $user->id, 'token' => 'transient-1', 'is_active' => true]);

        Http::fake(fn () => Http::response([
            'error' => [
                'code' => 503,
                'status' => 'UNAVAILABLE',
                'message' => 'The service is currently unavailable.',
            ],
        ], 503));

        app(PushNotifier::class)->send(
            Notification::factory()->create(),
            $user,
            collect(['transient-1']),
        );

        $this->assertTrue((bool) DeviceToken::where('token', 'transient-1')->value('is_active'));
    }

    /**
     * Positive control (D1): a 400 INVALID_ARGUMENT whose field violation names
     * the token field IS token-scoped — only that token is deactivated.
     */
    public function test_token_scoped_invalid_argument_deactivates_only_that_token(): void
    {
        config()->set('notifications.fcm.project_id', 'test-project');
        $this->primeAccessToken();

        $user = User::factory()->create(['is_active' => true]);
        DeviceToken::factory()->create(['user_id' => $user->id, 'token' => 'bad-token', 'is_active' => true]);
        DeviceToken::factory()->create(['user_id' => $user->id, 'token' => 'ok-token', 'is_active' => true]);

        Http::fake(function ($request) {
            $token = $request->data()['message']['token'] ?? '';

            if ($token === 'bad-token') {
                return Http::response([
                    'error' => [
                        'code' => 400,
                        'status' => 'INVALID_ARGUMENT',
                        'details' => [[
                            '@type' => 'type.googleapis.com/google.rpc.BadRequest',
                            'fieldViolations' => [[
                                'field' => 'message.token',
                                'description' => 'The registration token is not a valid FCM registration token',
                            ]],
                        ]],
                    ],
                ], 400);
            }

            return Http::response(['name' => 'projects/test-project/messages/1'], 200);
        });

        app(PushNotifier::class)->send(
            Notification::factory()->create(),
            $user,
            collect(['ok-token', 'bad-token']),
        );

        $this->assertFalse((bool) DeviceToken::where('token', 'bad-token')->value('is_active'));
        $this->assertTrue((bool) DeviceToken::where('token', 'ok-token')->value('is_active'));
    }
}
