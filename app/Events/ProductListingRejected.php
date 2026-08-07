<?php

namespace App\Events;

use App\Models\ProductListing;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ProductListingRejected
{
    use Dispatchable, SerializesModels;

    public function __construct(public ProductListing $product, public string $reason) {}
}
