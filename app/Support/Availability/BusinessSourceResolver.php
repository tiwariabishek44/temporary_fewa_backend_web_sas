<?php

namespace App\Support\Availability;

class BusinessSourceResolver
{
    public function for(string $key): BusinessSource
    {
        return match ($key) {
            'ncda_business_listings' => new NcdaBusinessSource,
            default => new GenericBusinessSource,
        };
    }
}
