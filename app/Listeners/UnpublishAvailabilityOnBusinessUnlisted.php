<?php

namespace App\Listeners;

use App\Events\BusinessListingUnlisted;
use App\Support\Availability\UnpublishesAvailabilityForBusiness;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * When a generic (business_listings) business is unlisted, its availability
 * submission — if currently published on any network — should stop showing
 * up on the public map/list. Auto-discovered via the typed handle() argument.
 */
class UnpublishAvailabilityOnBusinessUnlisted implements ShouldQueue
{
    use UnpublishesAvailabilityForBusiness;

    public function handle(BusinessListingUnlisted $event): void
    {
        $this->unpublishAvailabilityFor('business_listings', $event->listing->id);
    }
}
