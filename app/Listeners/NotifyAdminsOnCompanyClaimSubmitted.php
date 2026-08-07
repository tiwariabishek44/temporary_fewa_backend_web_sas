<?php

namespace App\Listeners;

use App\Events\Medicines\CompanyClaimSubmitted;
use App\Models\User;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * A company identity claim is waiting in the moderation queue.
 *
 * Recipients are resolved into `target_user_ids` rather than relying on
 * `audience_filters => ['include_admins' => true]` alone: NotificationDispatcher
 * strips `include_admins` out BEFORE its "any filters left?" check, so a payload
 * carrying only that filter short-circuits to an EMPTY recipient set — the
 * notification is created and delivered to nobody. Same trap, same fix, as
 * NotifyAdminsOnAvailabilitySubmitted.
 */
class NotifyAdminsOnCompanyClaimSubmitted implements ShouldQueue
{
    public function __construct(private readonly NotificationDispatcher $dispatcher) {}

    public function handle(CompanyClaimSubmitted $event): void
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
            'type' => 'company_claim_pending',
            'title_en' => 'New company claim',
            'title_ne' => 'नयाँ कम्पनी दाबी',
            'body_en' => "{$name} claimed a company — awaiting review",
            'body_ne' => "{$name} ले कम्पनी दाबी गर्‍यो — समीक्षा बाँकी",
            // Row-1 tab is a PATH segment (`/admin/medicines/{tab?}`, whitelisted
            // by a route regex); row-2 sub-tab rides the `?subTab=` query string.
            // `?tab=brands` would land on the default tab, not Brands.
            'link' => 'admin/medicines/brands?subTab=submissions',
            'channel_mask' => NotificationDispatcher::CHANNEL_IN_APP,
        ]);
    }
}
