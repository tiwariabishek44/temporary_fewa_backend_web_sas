<?php

namespace App\Listeners;

use App\Events\NcdaBusinessListingUnlisted;
use App\Support\Availability\UnpublishesAvailabilityForBusiness;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * NCDA counterpart to UnpublishAvailabilityOnBusinessUnlisted — unpublishes
 * availability submissions sourced from ncda_business_listings.
 */
class UnpublishAvailabilityOnNcdaBusinessUnlisted implements ShouldQueue
{
    use UnpublishesAvailabilityForBusiness;

    public function handle(NcdaBusinessListingUnlisted $event): void
    {
        $this->unpublishAvailabilityFor('ncda_business_listings', $event->listing->id);
    }
}
