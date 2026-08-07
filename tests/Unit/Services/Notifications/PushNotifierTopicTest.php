<?php

namespace Tests\Unit\Services\Notifications;

use App\Services\Notifications\Exceptions\NotificationChannelException;
use App\Services\Notifications\PushNotifier;
use Illuminate\Support\Facades\Http;
use ReflectionProperty;
use Tests\TestCase;

/**
 * Covers PushNotifier::sendAlertToTopic — the FCM HTTP v1 TOPIC send used by
 * the alerts fan-out. Runs in the central (no-tenant) context and primes the
 * per-tenant access-token cache via reflection so no service-account file /
 * OAuth round-trip is needed. Pure Http::fake, no DB.
 */
class PushNotifierTopicTest extends TestCase
{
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
        // Reset the static token cache so it never leaks into other tests.
        $prop = new ReflectionProperty(PushNotifier::class, 'cachedAccessTokens');
        $prop->setAccessible(true);
        $prop->setValue(null, []);

        parent::tearDown();
    }

    public function test_send_alert_to_topic_builds_a_topic_message(): void
    {
        config()->set('notifications.fcm.project_id', 'test-project');
        $this->primeAccessToken();

        Http::fake([
            'fcm.googleapis.com/*' => Http::response(['name' => 'projects/test-project/messages/123'], 200),
        ]);

        $result = app(PushNotifier::class)->sendAlertToTopic(
            'alerts_all',
            'Flood warning',
            'Evacuate now',
            ['type' => 'alert', 'alert_id' => '7'],
            'high',
            2400,
        );

        $this->assertTrue($result['success']);
        $this->assertSame('alerts_all', $result['topic']);

        Http::assertSent(function ($request) {
            $body = $request->data();

            return $request->url() === 'https://fcm.googleapis.com/v1/projects/test-project/messages:send'
                && ($body['message']['topic'] ?? null) === 'alerts_all'
                // A topic message must NOT carry a per-device token.
                && ! isset($body['message']['token'])
                && ($body['message']['notification']['title'] ?? null) === 'Flood warning'
                && ($body['message']['notification']['body'] ?? null) === 'Evacuate now'
                && ($body['message']['data']['type'] ?? null) === 'alert'
                && ($body['message']['data']['severity'] ?? null) === 'high'
                && ($body['message']['data']['vibration_ms'] ?? null) === '2400';
        });
    }

    public function test_send_alert_to_topic_throws_on_fcm_rejection(): void
    {
        config()->set('notifications.fcm.project_id', 'test-project');
        $this->primeAccessToken();

        Http::fake([
            'fcm.googleapis.com/*' => Http::response(['error' => ['status' => 'INVALID_ARGUMENT']], 400),
        ]);

        $this->expectException(NotificationChannelException::class);

        app(PushNotifier::class)->sendAlertToTopic('alerts_all', 'x', 'y');
    }
}
