<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired after a business_listings row is HARD-deleted (ListingService::delete).
 * Carries the int id rather than the model — by the time this dispatches the
 * row is already gone, so a BusinessListing instance would be stale/unusable.
 * Downstream consumers (e.g. the Availability Networks module) listen for
 * this to scrub (delete, not just unpublish) anything keyed to the business.
 */
class BusinessListingDeleted
{
    use Dispatchable, SerializesModels;

    public function __construct(public int $listingId) {}
}
