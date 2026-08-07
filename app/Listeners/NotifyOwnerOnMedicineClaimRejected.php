<?php

namespace App\Listeners;

use App\Events\Medicines\MedicineClaimRejected;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * The supply claim was rejected. The reason travels in the body so the owner can
 * fix and re-claim without opening a ticket.
 */
class NotifyOwnerOnMedicineClaimRejected implements ShouldQueue
{
    public function __construct(private readonly NotificationDispatcher $dispatcher) {}

    public function handle(MedicineClaimRejected $event): void
    {
        $claim = $event->claim;

        if (! $claim->user_id) {
            return;
        }

        $this->dispatcher->dispatch([
            'user_id' => $claim->user_id,
            'type' => 'medicine_claim_rejected',
            'title_en' => 'Medicine Claim Rejected',
            'title_ne' => 'औषधि दाबी अस्वीकृत',
            'body_en' => 'Your medicine claim was rejected: '.$event->reason,
            'body_ne' => 'तपाईंको औषधि दाबी अस्वीकृत भयो: '.$event->reason,
            'link' => '/you/medicines',
            'channel_mask' => NotificationDispatcher::CHANNEL_IN_APP
                | NotificationDispatcher::CHANNEL_PUSH,
        ]);
    }
}
