<?php

namespace App\Events;

use App\Models\BusinessListing;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class BusinessListingRejected
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public BusinessListing $listing,
        public string $reason,
    ) {}
}
