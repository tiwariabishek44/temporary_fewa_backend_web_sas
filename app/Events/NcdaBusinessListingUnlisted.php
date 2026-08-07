<?php

namespace App\Events;

use App\Models\NcdaBusinessListing;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * NCDA counterpart to BusinessListingUnlisted — fired when an
 * ncda_business_listings row transitions to `unlisted`.
 */
class NcdaBusinessListingUnlisted
{
    use Dispatchable, SerializesModels;

    public function __construct(public NcdaBusinessListing $listing) {}
}
