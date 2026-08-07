<?php

namespace App\Policies;

use App\Models\NcdaBusinessListing;
use App\Models\User;

/**
 * Member-side authorization for NCDA business listings (fork of
 * BusinessListingPolicy).
 *
 * Admin actions (unlist/relist/approve/reject) are guarded by
 * `admin.permission:ncda_business_directory.*` middleware on the admin
 * routes — not by this policy. This policy only governs what the
 * listing owner (a regular User) is allowed to do.
 */
class NcdaBusinessListingPolicy
{
    /**
     * Members may edit their own listing while it is pending review,
     * actively published, or rejected (so they can fix and resubmit).
     * Once unlisted, only an admin can return it to circulation.
     */
    public function update(User $user, NcdaBusinessListing $listing): bool
    {
        if ($user->id !== $listing->user_id) {
            return false;
        }

        return in_array($listing->status, [
            NcdaBusinessListing::STATUS_PENDING,
            NcdaBusinessListing::STATUS_ACTIVE,
            NcdaBusinessListing::STATUS_REJECTED,
        ], true);
    }

    /**
     * Resubmit is only meaningful from the rejected state.
     */
    public function resubmit(User $user, NcdaBusinessListing $listing): bool
    {
        return $user->id === $listing->user_id
            && $listing->status === NcdaBusinessListing::STATUS_REJECTED;
    }

    /**
     * Members may delete their own listing at any time. Admin actions
     * (unlist) preserve the row; member delete is final.
     */
    public function delete(User $user, NcdaBusinessListing $listing): bool
    {
        return $user->id === $listing->user_id;
    }
}
