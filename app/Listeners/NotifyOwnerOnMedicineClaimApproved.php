<?php

namespace App\Listeners;

use App\Events\Medicines\MedicineClaimApproved;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * The supply claim is live — the business now appears in the brand's supplier
 * list. Fires both for admin approval AND for the auto-approve (instant) path,
 * because the owner cares about the outcome, not about which of the two produced
 * it.
 */
class NotifyOwnerOnMedicineClaimApproved implements ShouldQueue
{
    public function __construct(private readonly NotificationDispatcher $dispatcher) {}

    public function handle(MedicineClaimApproved $event): void
    {
        $claim = $event->claim;

        if (! $claim->user_id) {
            return;
        }

        $this->dispatcher->dispatch([
            'user_id' => $claim->user_id,
            'type' => 'medicine_claim_approved',
            'title_en' => 'Medicine Listed',
            'title_ne' => 'औषधि सूचीबद्ध',
            'body_en' => 'You are now listed as a supplier for this medicine.',
            'body_ne' => 'तपाईं अब यस औषधिको आपूर्तिकर्ताको रूपमा सूचीबद्ध हुनुहुन्छ।',
            'link' => '/you/medicines',
            'channel_mask' => NotificationDispatcher::CHANNEL_IN_APP
                | NotificationDispatcher::CHANNEL_PUSH,
        ]);
    }
}
