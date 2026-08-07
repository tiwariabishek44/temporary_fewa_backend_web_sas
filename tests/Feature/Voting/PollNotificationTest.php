<?php

namespace Tests\Feature\Voting;

use App\Models\Member;
use App\Models\Notification;
use App\Models\Poll;
use App\Models\PollOption;
use App\Models\User;
use App\Services\Voting\PollNotifier;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class PollNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    private function activeMember(): Member
    {
        $user = User::factory()->create(['is_active' => true, 'is_member' => true, 'is_admin' => false]);

        return Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);
    }

    public function test_notify_opened_dispatches_poll_opened_to_audience_with_poll_id(): void
    {
        $this->activeMember();

        $poll = Poll::factory()->published()->create([
            'title' => 'Where should we meet?',
            'audience_filters' => ['broadcast' => true],
        ]);
        PollOption::factory()->count(2)->create(['poll_id' => $poll->id]);

        app(PollNotifier::class)->notifyOpened($poll);

        $notification = Notification::query()->where('type', 'poll.opened')->first();

        $this->assertNotNull($notification, 'A poll.opened notification should be created.');
        $this->assertSame('voting', $notification->topic);
        $this->assertSame('/voting/'.$poll->id, $notification->link);
        $this->assertSame('New poll: Where should we meet?', $notification->title_en);
        $this->assertSame('नयाँ मतदान: Where should we meet?', $notification->title_ne);

        // FCM data payload must carry poll_id + link for the mobile deep-link.
        $this->assertSame((string) $poll->id, $notification->data['poll_id'] ?? null);
        $this->assertSame('/voting/'.$poll->id, $notification->data['link'] ?? null);

        // IN_APP (1) | PUSH (2) channels.
        $this->assertSame(1, $notification->channel_mask & 1);
        $this->assertSame(2, $notification->channel_mask & 2);

        // The eligible active member received it.
        $this->assertGreaterThanOrEqual(1, $notification->recipients()->count());
    }

    public function test_notify_opened_excludes_members_outside_the_audience(): void
    {
        $inAudience = $this->activeMember();
        $outOfAudience = $this->activeMember();

        $poll = Poll::factory()->published()->create([
            'audience_filters' => ['user_ids' => [$inAudience->user_id]],
        ]);
        PollOption::factory()->count(2)->create(['poll_id' => $poll->id]);

        app(PollNotifier::class)->notifyOpened($poll);

        $notification = Notification::query()->where('type', 'poll.opened')->firstOrFail();
        $recipientIds = $notification->recipients()->pluck('user_id')->all();

        $this->assertContains($inAudience->user_id, $recipientIds);
        $this->assertNotContains($outOfAudience->user_id, $recipientIds);
    }
}
