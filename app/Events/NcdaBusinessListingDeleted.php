<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * NCDA counterpart to BusinessListingDeleted — fired after an
 * ncda_business_listings row is HARD-deleted. Carries the int id since the
 * row is already gone by dispatch time.
 */
class NcdaBusinessListingDeleted
{
    use Dispatchable, SerializesModels;

    public function __construct(public int $listingId) {}
}
