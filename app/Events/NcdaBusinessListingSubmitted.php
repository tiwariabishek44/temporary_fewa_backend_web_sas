<?php

namespace App\Events;

use App\Models\NcdaBusinessListing;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class NcdaBusinessListingSubmitted
{
    use Dispatchable, SerializesModels;

    public function __construct(public NcdaBusinessListing $listing) {}
}
