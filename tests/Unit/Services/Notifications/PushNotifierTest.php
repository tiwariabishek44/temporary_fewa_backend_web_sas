<?php

namespace Tests\Unit\Services\Notifications;

use App\Models\Notification;
use App\Models\User;
use App\Services\Notifications\Exceptions\NotificationChannelException;
use App\Services\Notifications\PushNotifier;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class PushNotifierTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_requires_tokens(): void
    {
        config()->set('notifications.fcm.server_key', 'fake-key');

        $notifier = app(PushNotifier::class);
        $notification = Notification::factory()->create();
        $user = User::factory()->create();

        $this->expectException(NotificationChannelException::class);
        $this->expectExceptionMessage('No active device tokens for push delivery.');

        $notifier->send($notification, $user, collect());
    }
}
