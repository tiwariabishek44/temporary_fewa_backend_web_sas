<?php

namespace App\Policies;

use App\Models\MedicineClaim;
use App\Models\User;
use App\Services\Medicines\MarketBusinessResolver;
use App\Support\Availability\BusinessRef;

/**
 * Owner-side authorization for medicine claims (§6.4).
 *
 * Admin actions (approve / reject / revoke) are guarded by
 * `admin.permission:medicines.moderate` middleware on the admin routes — not by
 * this policy. This policy governs only what the CLAIMING BUSINESS's owner may do.
 *
 * ## Ownership is the business, not the user_id column
 * `medicine_claims.user_id` is a denormalized snapshot of who submitted. It must
 * NOT be the authorization key: if a listing changes hands, the new owner must
 * control the listing's claims, and the old owner must not. So ownership is
 * "does the acting user own the business this claim belongs to?", resolved live
 * through the source adapter — which is also what makes this work identically on
 * the NCDA fork.
 */
class MedicineClaimPolicy
{
    public function __construct(private readonly MarketBusinessResolver $businesses) {}

    /** Owners may edit price / availability on their own claim. */
    public function update(User $user, MedicineClaim $claim): bool
    {
        return $this->ownsClaimingBusiness($user, $claim);
    }

    /** Owners may unclaim ("I no longer sell this") at any status. */
    public function delete(User $user, MedicineClaim $claim): bool
    {
        return $this->ownsClaimingBusiness($user, $claim);
    }

    public function view(User $user, MedicineClaim $claim): bool
    {
        return $this->ownsClaimingBusiness($user, $claim);
    }

    private function ownsClaimingBusiness(User $user, MedicineClaim $claim): bool
    {
        $business = $this->businesses->forUser($user->id);

        if (! $business instanceof BusinessRef) {
            return false;
        }

        // BOTH halves must match. Comparing the id alone would let the owner of
        // listing 7 in `business_listings` act on listing 7 in
        // `ncda_business_listings` — a different business entirely.
        return $business->id === (int) $claim->business_listing_id
            && $business->source === (string) $claim->business_source;
    }
}
