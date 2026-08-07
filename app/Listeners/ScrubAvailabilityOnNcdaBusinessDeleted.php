<?php

namespace App\Listeners;

use App\Events\NcdaBusinessListingDeleted;
use App\Support\Availability\UnpublishesAvailabilityForBusiness;

/**
 * NCDA counterpart to ScrubAvailabilityOnBusinessDeleted — scrubs
 * availability submissions sourced from ncda_business_listings when the
 * underlying listing is hard-deleted.
 *
 * Intentionally NOT ShouldQueue — see ScrubAvailabilityOnBusinessDeleted for
 * why this must run synchronously (account-deletion determinism).
 */
class ScrubAvailabilityOnNcdaBusinessDeleted
{
    use UnpublishesAvailabilityForBusiness;

    public function handle(NcdaBusinessListingDeleted $event): void
    {
        $this->deleteAvailabilityFor('ncda_business_listings', $event->listingId);
    }
}
