<?php

namespace Tests\Unit\Notifications;

use App\Models\DeviceToken;
use App\Models\Notification;
use App\Models\User;
use App\Services\Notifications\PushNotifier;
use App\Services\Notifications\SmsNotifier;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class NotifierSkipsAnonymizedUserTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['notifications.sms.enabled' => true]);
    }

    public function test_sms_notifier_skips_user_that_cannot_be_notified(): void
    {
        Http::fake();

        // Anonymized user: null phone + inactive + soft-deleted.
        $user = User::factory()->create(['phone' => '9800000000', 'is_active' => false]);
        $user->forceFill(['phone' => null])->save();
        $user->delete();

        $this->assertFalse($user->fresh()->canBeNotified());

        $notification = Notification::factory()->create(['body_en' => 'Test message']);

        $result = (new SmsNotifier)->send($notification, $user->fresh());

        // Skipped, not delivered, and no exception thrown.
        $this->assertSame([], $result);
        Http::assertNothingSent();
    }

    public function test_push_notifier_skips_user_that_cannot_be_notified(): void
    {
        Http::fake();

        $user = User::factory()->create(['is_active' => false]);
        DeviceToken::factory()->create(['user_id' => $user->id, 'is_active' => true]);

        $this->assertFalse($user->canBeNotified());

        $notification = Notification::factory()->create();
        $tokens = app(PushNotifier::class)->tokensForUser($user->id);

        $result = app(PushNotifier::class)->send($notification, $user, $tokens);

        $this->assertSame([], $result);
        Http::assertNothingSent();
    }

    public function test_sms_notifier_still_sends_for_active_user_with_phone(): void
    {
        Http::fake([
            '*' => Http::response(['error' => false], 200),
        ]);

        $user = User::factory()->create(['phone' => '9800000001', 'is_active' => true]);
        $this->assertTrue($user->canBeNotified());

        $notification = Notification::factory()->create(['body_en' => 'Hello']);

        (new SmsNotifier)->send($notification, $user);

        Http::assertSent(fn ($request) => $request['to'] === '9800000001');
    }
}
