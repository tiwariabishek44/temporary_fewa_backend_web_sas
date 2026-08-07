<?php

namespace App\Listeners;

use App\Events\MembershipRequestSubmitted;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * "Application received" acknowledgement for a freshly-submitted membership
 * request, delivered in-app + push to the applicant. Mirrors
 * SendBusinessListingSubmittedNotification. Auto-discovered via the typed
 * handle() argument (Laravel event auto-discovery — no EventServiceProvider).
 *
 * `membership_request_submitted` is NOT a member-only category, so the
 * dispatcher's membership gate lets it through to the (not-yet-member)
 * applicant. The push fans out to every active device token for the user,
 * including any web (browser) FCM token registered via POST /api/v1/devices.
 */
class SendMembershipRequestSubmittedNotification implements ShouldQueue
{
    public function __construct(private readonly NotificationDispatcher $dispatcher) {}

    public function handle(MembershipRequestSubmitted $event): void
    {
        $request = $event->membershipRequest;
        $userId = $request->user_id;

        if (! $userId) {
            return;
        }

        $this->dispatcher->dispatch([
            'user_id' => $userId,
            'type' => 'membership_request_submitted',
            'title_en' => __('notifications.membership_request_submitted.title', [], 'en'),
            'title_ne' => __('notifications.membership_request_submitted.title', [], 'ne'),
            'body_en' => __('notifications.membership_request_submitted.body', [], 'en'),
            'body_ne' => __('notifications.membership_request_submitted.body', [], 'ne'),
            // Deep-link to the applicant's profile / status page. The mobile
            // NotificationRouter maps /dashboard/profile -> the you-page; on web
            // it is the dashboard profile route directly.
            'link' => '/dashboard/profile',
            'channel_mask' => NotificationDispatcher::CHANNEL_IN_APP
                | NotificationDispatcher::CHANNEL_PUSH,
        ]);
    }
}
