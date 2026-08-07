<?php

namespace Tests\Feature\Events;

use App\Events\NewsPublished;
use App\Events\PressReleasePublished;
use App\Listeners\SendNewsPublishedNotification;
use App\Listeners\SendPressReleasePublishedNotification;
use App\Models\MembershipType;
use App\Models\News;
use App\Models\Notification;
use App\Models\NotificationRecipient;
use App\Models\PressRelease;
use App\Models\User;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class NewsPressNotificationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Build one active member and one non-member, returning [memberId, nonMemberId].
     *
     * @return array{0:int,1:int}
     */
    private function memberAndNonMember(): array
    {
        $membershipType = MembershipType::factory()->create();

        $member = User::factory()->create(['is_member' => true]);
        $member->member()->create([
            'membership_type_id' => $membershipType->id,
            'member_code' => 'NEWS-001',
            'is_active' => true,
        ]);

        $nonMember = User::factory()->create(['is_member' => false]);

        return [$member->id, $nonMember->id];
    }

    public function test_news_published_event_can_be_dispatched(): void
    {
        Event::fake([NewsPublished::class]);

        $news = News::factory()->create();

        NewsPublished::dispatch($news);

        Event::assertDispatched(NewsPublished::class);
    }

    public function test_press_release_published_event_can_be_dispatched(): void
    {
        Event::fake([PressReleasePublished::class]);

        $pressRelease = PressRelease::factory()->create();

        PressReleasePublished::dispatch($pressRelease);

        Event::assertDispatched(PressReleasePublished::class);
    }

    public function test_published_news_notifies_members_only(): void
    {
        Bus::fake();
        [$memberId, $nonMemberId] = $this->memberAndNonMember();

        $news = News::factory()->create([
            'publish_status' => 'published',
            'published_at' => now(),
        ]);

        (new SendNewsPublishedNotification(
            app(NotificationDispatcher::class)
        ))->handle(new NewsPublished($news));

        $notification = Notification::query()->where('type', 'news_published')->latest('id')->first();
        $this->assertNotNull($notification, 'A news_published notification should be created.');

        $recipientIds = NotificationRecipient::query()
            ->where('notification_id', $notification->id)
            ->pluck('user_id')
            ->all();

        $this->assertContains($memberId, $recipientIds);
        $this->assertNotContains($nonMemberId, $recipientIds);
    }

    public function test_published_press_release_notifies_members_only(): void
    {
        Bus::fake();
        [$memberId, $nonMemberId] = $this->memberAndNonMember();

        $pressRelease = PressRelease::factory()->create([
            'publish_status' => 'published',
            'published_at' => now(),
        ]);

        (new SendPressReleasePublishedNotification(
            app(NotificationDispatcher::class)
        ))->handle(new PressReleasePublished($pressRelease));

        $notification = Notification::query()->where('type', 'press_release_published')->latest('id')->first();
        $this->assertNotNull($notification, 'A press_release_published notification should be created.');

        $recipientIds = NotificationRecipient::query()
            ->where('notification_id', $notification->id)
            ->pluck('user_id')
            ->all();

        $this->assertContains($memberId, $recipientIds);
        $this->assertNotContains($nonMemberId, $recipientIds);
    }
}
