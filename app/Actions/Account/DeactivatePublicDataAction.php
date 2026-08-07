<?php

namespace App\Actions\Account;

use App\Events\BusinessListingUnlisted;
use App\Models\BusinessListing;
use App\Models\Member;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Hide a user's public-facing data for a data-removal request. The account
 * STAYS active and usable (login, membership unaffected) — this is reversible
 * by design (statuses can be flipped back).
 *
 * Scope (per implementation discovery, 2026-06-02; revised 2026-06-02):
 *   - Business listings → status `unlisted` (the one clean per-user visibility
 *     flag that exists). Active + pending listings are unlisted; rejected ones
 *     are left as-is.
 *   - Public members directory → the member row is hidden via `members.is_public
 *     = false`. The public directory + /members/{id} show page + member API all
 *     read this flag through Member::publiclyListed() / the equivalent query
 *     filters, so flipping it de-lists the person everywhere. Crucially we do
 *     NOT touch `member.is_active` or membership — the account and membership
 *     (term/payment history) stay fully intact, only directory visibility is
 *     removed. This is reversible (flip is_public back to true).
 */
class DeactivatePublicDataAction
{
    public function __invoke(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $query = BusinessListing::query()
                ->where('user_id', $user->id)
                ->whereIn('status', [
                    BusinessListing::STATUS_ACTIVE,
                    BusinessListing::STATUS_PENDING,
                ]);

            // Capture affected ids before the mass update so we can dispatch
            // BusinessListingUnlisted per listing afterwards (a mass update()
            // doesn't fire model events).
            $ids = (clone $query)->pluck('id');

            $query->update([
                'status' => BusinessListing::STATUS_UNLISTED,
                'unlisted_at' => now(),
                'unlist_reason' => 'Data removal request',
            ]);

            BusinessListing::query()
                ->whereIn('id', $ids)
                ->get()
                ->each(fn (BusinessListing $listing) => BusinessListingUnlisted::dispatch($listing));

            // Remove the person from the public members directory without
            // cancelling their membership: account + member.is_active stay true,
            // we only flip the directory-visibility flag.
            Member::query()
                ->where('user_id', $user->id)
                ->update(['is_public' => false]);
        });
    }
}
