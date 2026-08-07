<?php

namespace App\Policies;

use App\Models\CompanyClaim;
use App\Models\User;
use App\Services\Medicines\MarketBusinessResolver;
use App\Support\Availability\BusinessRef;

/**
 * Owner-side authorization for company claims (§6.4).
 *
 * Admin actions (approve / reject / revoke / direct-link) are guarded by
 * `admin.permission:medicines.moderate` middleware on the admin routes.
 *
 * Ownership resolves LIVE through the business-source adapter — see
 * MedicineClaimPolicy for why the denormalized `user_id` column is not the
 * authorization key.
 */
class CompanyClaimPolicy
{
    public function __construct(private readonly MarketBusinessResolver $businesses) {}

    public function view(User $user, CompanyClaim $claim): bool
    {
        return $this->ownsClaimingBusiness($user, $claim);
    }

    /**
     * An owner may withdraw a claim only while it is still PENDING.
     *
     * Once approved, the claim is the company's identity link and carries
     * brand-editing rights over that company's catalog — unwinding it is an
     * admin revoke, not a self-service delete. Letting an owner quietly drop an
     * approved claim would strand the brands added under it.
     */
    public function delete(User $user, CompanyClaim $claim): bool
    {
        return $claim->isPending() && $this->ownsClaimingBusiness($user, $claim);
    }

    private function ownsClaimingBusiness(User $user, CompanyClaim $claim): bool
    {
        $business = $this->businesses->forUser($user->id);

        if (! $business instanceof BusinessRef) {
            return false;
        }

        return $business->id === (int) $claim->business_listing_id
            && $business->source === (string) $claim->business_source;
    }
}
