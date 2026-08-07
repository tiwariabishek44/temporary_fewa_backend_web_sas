<?php

namespace App\Listeners;

use App\Events\Availability\AvailabilitySubmitted;
use App\Models\User;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Alerts admin-flagged users (`users.is_admin = true`, the same audience
 * NoticeForm's "include admins" toggle targets) that a new availability
 * submission is awaiting moderation.
 *
 * Recipients are resolved directly via `target_user_ids` rather than relying
 * on `audience_filters => ['include_admins' => true]` alone:
 * NotificationDispatcher::determineRecipientIds() strips `include_admins` out
 * before its "any filters left?" check, so a payload with *only* that filter
 * (no broadcast, no target_user_ids) short-circuits to an EMPTY recipient
 * set — the notification would be created but delivered to nobody. Passing
 * the resolved admin IDs as `target_user_ids` hits the direct-return branch
 * instead, so this actually reaches the admin audience.
 */
class NotifyAdminsOnAvailabilitySubmitted implements ShouldQueue
{
    public function __construct(private readonly NotificationDispatcher $dispatcher) {}

    public function handle(AvailabilitySubmitted $event): void
    {
        $submission = $event->submission;

        $adminIds = User::query()
            ->where('is_admin', true)
            ->where('is_active', true)
            ->pluck('id')
            ->all();

        if (empty($adminIds)) {
            return;
        }

        $name = $submission->business_name;

        $this->dispatcher->dispatch([
            'target_user_ids' => $adminIds,
            'audience_filters' => ['include_admins' => true],
            'type' => 'availability_submission_pending',
            'title_en' => 'New availability submission',
            'title_ne' => 'नयाँ उपलब्धता पेश गरियो',
            'body_en' => "{$name} submitted availability for review",
            'body_ne' => "{$name} ले समीक्षाको लागि उपलब्धता पेश गर्‍यो",
            'link' => 'admin/availability/networks/'.$submission->network_id.'/submissions',
            'channel_mask' => NotificationDispatcher::CHANNEL_IN_APP,
        ]);
    }
}
