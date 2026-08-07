<?php

namespace App\Listeners;

use App\Events\BusinessListingDeleted;
use App\Support\Availability\UnpublishesAvailabilityForBusiness;

/**
 * When a generic (business_listings) business is hard-deleted, its
 * availability submission(s) — published or not — no longer have an owning
 * listing to point back to, so they are scrubbed (deleted) rather than
 * merely unpublished. Auto-discovered via the typed handle() argument.
 *
 * Intentionally NOT ShouldQueue: this runs from ListingService::delete()
 * (including the account-deletion path via AnonymizeUserAction), and the
 * scrub must complete synchronously within that request/transaction window
 * so a deleted account can't leave orphaned availability data behind if a
 * queue worker is delayed or down.
 */
class ScrubAvailabilityOnBusinessDeleted
{
    use UnpublishesAvailabilityForBusiness;

    public function handle(BusinessListingDeleted $event): void
    {
        $this->deleteAvailabilityFor('business_listings', $event->listingId);
    }
}
