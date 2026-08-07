<?php

namespace App\Events;

use App\Models\BusinessListing;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired whenever a business_listings row transitions to `unlisted`, whether
 * via admin action (ListingService::unlist) or a data-removal request
 * (DeactivatePublicDataAction). Downstream consumers (e.g. the Availability
 * Networks module) listen for this to unpublish anything keyed to the
 * business without business_directory needing to know about them.
 */
class BusinessListingUnlisted
{
    use Dispatchable, SerializesModels;

    public function __construct(public BusinessListing $listing) {}
}
