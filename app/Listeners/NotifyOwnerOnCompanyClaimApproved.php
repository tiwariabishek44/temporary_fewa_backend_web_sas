<?php

namespace App\Listeners;

use App\Events\Medicines\CompanyClaimApproved;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * The identity claim was approved: the business IS this company, and may now add
 * and edit brands under it. Also fires on the admin direct-link bypass — the
 * owner is told either way.
 */
class NotifyOwnerOnCompanyClaimApproved implements ShouldQueue
{
    public function __construct(private readonly NotificationDispatcher $dispatcher) {}

    public function handle(CompanyClaimApproved $event): void
    {
        $claim = $event->claim;

        if (! $claim->user_id) {
            return;
        }

        $this->dispatcher->dispatch([
            'user_id' => $claim->user_id,
            'type' => 'company_claim_approved',
            'title_en' => 'Company Claim Approved',
            'title_ne' => 'कम्पनी दाबी स्वीकृत',
            'body_en' => 'Your company claim was approved. You can now add brands under it.',
            'body_ne' => 'तपाईंको कम्पनी दाबी स्वीकृत भयो। अब तपाईं यसअन्तर्गत ब्रान्ड थप्न सक्नुहुन्छ।',
            'link' => '/you/medicines',
            'channel_mask' => NotificationDispatcher::CHANNEL_IN_APP
                | NotificationDispatcher::CHANNEL_PUSH,
        ]);
    }
}
