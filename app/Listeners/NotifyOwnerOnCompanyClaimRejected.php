<?php

namespace App\Listeners;

use App\Events\Medicines\CompanyClaimRejected;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * The identity claim was rejected. The company remains unlinked.
 */
class NotifyOwnerOnCompanyClaimRejected implements ShouldQueue
{
    public function __construct(private readonly NotificationDispatcher $dispatcher) {}

    public function handle(CompanyClaimRejected $event): void
    {
        $claim = $event->claim;

        if (! $claim->user_id) {
            return;
        }

        $this->dispatcher->dispatch([
            'user_id' => $claim->user_id,
            'type' => 'company_claim_rejected',
            'title_en' => 'Company Claim Rejected',
            'title_ne' => 'कम्पनी दाबी अस्वीकृत',
            'body_en' => 'Your company claim was rejected: '.$event->reason,
            'body_ne' => 'तपाईंको कम्पनी दाबी अस्वीकृत भयो: '.$event->reason,
            'link' => '/you/medicines',
            'channel_mask' => NotificationDispatcher::CHANNEL_IN_APP
                | NotificationDispatcher::CHANNEL_PUSH,
        ]);
    }
}
