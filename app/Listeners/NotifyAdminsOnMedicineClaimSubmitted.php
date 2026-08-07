<?php

namespace App\Listeners;

use App\Events\Medicines\MedicineClaimSubmitted;
use App\Models\User;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * A supply claim is waiting in the moderation queue.
 *
 * Only fires when the claiming business's category is configured to QUEUE (§7.2);
 * an auto-approving category dispatches MedicineClaimApproved instead and never
 * reaches this listener — so admins are not paged for claims they never had to
 * look at.
 *
 * See NotifyAdminsOnCompanyClaimSubmitted for why recipients are passed as
 * `target_user_ids`.
 */
class NotifyAdminsOnMedicineClaimSubmitted implements ShouldQueue
{
    public function __construct(private readonly NotificationDispatcher $dispatcher) {}

    public function handle(MedicineClaimSubmitted $event): void
    {
        $claim = $event->claim;

        $adminIds = User::query()
            ->where('is_admin', true)
            ->where('is_active', true)
            ->pluck('id')
            ->all();

        if ($adminIds === []) {
            return;
        }

        $name = $claim->business_name ?? 'A business';

        $this->dispatcher->dispatch([
            'target_user_ids' => $adminIds,
            'audience_filters' => ['include_admins' => true],
            'type' => 'medicine_claim_pending',
            'title_en' => 'New medicine claim',
            'title_ne' => 'नयाँ औषधि दाबी',
            'body_en' => "{$name} claimed a medicine — awaiting review",
            'body_ne' => "{$name} ले औषधि दाबी गर्‍यो — समीक्षा बाँकी",
            // Row-1 tab is a PATH segment (`/admin/medicines/{tab?}`, whitelisted
            // by a route regex); row-2 sub-tab rides the `?subTab=` query string.
            // `?tab=brands` would land on the default tab, not Brands.
            'link' => 'admin/medicines/brands?subTab=claims',
            'channel_mask' => NotificationDispatcher::CHANNEL_IN_APP,
        ]);
    }
}
