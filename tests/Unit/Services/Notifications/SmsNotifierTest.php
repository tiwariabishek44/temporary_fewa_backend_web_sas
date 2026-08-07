<?php

namespace Tests\Unit\Services\Notifications;

use App\Models\Notification;
use App\Models\User;
use App\Services\Notifications\Exceptions\NotificationChannelException;
use App\Services\Notifications\SmsNotifier;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class SmsNotifierTest extends TestCase
{
    use RefreshDatabase;

    private const SEND_URL = 'https://fewatech.com.np/teams/api/sms/send';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'notifications.sms.enabled' => true,
            'sms.fewatech.base_url' => 'https://fewatech.com.np/teams/api/sms',
            'sms.fewatech.token' => 'tsk_live_test',
            'sms.fewatech.retry_sleep' => 0,
        ]);
    }

    public function test_send_throws_for_invalid_phone(): void
    {
        $notifier = app(SmsNotifier::class);
        $notification = Notification::factory()->create(['body_en' => 'Test message']);
        $user = User::factory()->create(['phone' => '12345']);

        $this->expectException(NotificationChannelException::class);
        $this->expectExceptionMessage('Recipient phone number must be exactly 10 digits.');

        $notifier->send($notification, $user);
    }

    public function test_send_sanitizes_phone_and_posts_json_array(): void
    {
        Http::fake([
            self::SEND_URL => Http::response(['data' => ['message_id' => 1, 'status' => 'sent', 'points_charged' => 1, 'balance_after' => 99]], 200),
        ]);

        $notifier = app(SmsNotifier::class);
        $notification = Notification::factory()->create(['body_en' => 'Test message']);
        $user = User::factory()->create(['phone' => '98 0000 0000']);

        $notifier->send($notification, $user);

        Http::assertSent(function ($request) {
            return $request->url() === self::SEND_URL
                && $request['to'] === ['9800000000']
                && $request['text'] === 'Test message'
                && $request->hasHeader('Authorization', 'Bearer tsk_live_test');
        });
    }

    public function test_send_threads_idempotency_key_when_supplied(): void
    {
        Http::fake([
            self::SEND_URL => Http::response(['data' => ['message_id' => 2, 'status' => 'sent', 'points_charged' => 1]], 200),
        ]);

        $notifier = app(SmsNotifier::class);
        $notification = Notification::factory()->create(['body_en' => 'Hello']);
        $user = User::factory()->create(['phone' => '9800000000']);

        $notifier->send($notification, $user, 'fixed-key-123');

        Http::assertSent(fn ($request) => $request->hasHeader('Idempotency-Key', 'fixed-key-123'));
    }
}
