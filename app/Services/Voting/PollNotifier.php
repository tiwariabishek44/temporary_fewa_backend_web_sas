<?php

namespace App\Services\Voting;

use App\Models\Poll;
use App\Services\Notifications\NotificationDispatcher;

/**
 * Thin wrapper over NotificationDispatcher for poll lifecycle notifications.
 *
 * On publish, every eligible member (the poll's own audience_filters, resolved
 * by the shared AudienceResolver inside the dispatcher) receives an in-app +
 * push "new poll" alert. The FCM data payload carries `poll_id` and a `link`
 * so the mobile notification_router can deep-link to /voting/{id}.
 */
class PollNotifier
{
    public function __construct(private readonly NotificationDispatcher $dispatcher) {}

    public function notifyOpened(Poll $poll): void
    {
        $link = "/voting/{$poll->id}";

        $audienceFilters = $poll->audience_filters ?? [];
        $broadcast = (bool) ($audienceFilters['broadcast'] ?? false);

        $this->dispatcher->dispatch([
            'type' => 'poll.opened',
            'topic' => 'voting',
            'title_en' => 'New poll: '.$poll->title,
            'title_ne' => 'नयाँ मतदान: '.$poll->title,
            'body_en' => 'A new poll is open for voting. Tap to cast your vote.',
            'body_ne' => 'मतदानका लागि नयाँ मतदान खुला छ। मत हाल्न ट्याप गर्नुहोस्।',
            'link' => $link,
            'channel_mask' => NotificationDispatcher::CHANNEL_IN_APP | NotificationDispatcher::CHANNEL_PUSH,
            'broadcast' => $broadcast,
            'audience_filters' => $audienceFilters,
            'data' => [
                'poll_id' => (string) $poll->id,
                'type' => 'poll.opened',
                'link' => $link,
            ],
        ]);
    }
}
