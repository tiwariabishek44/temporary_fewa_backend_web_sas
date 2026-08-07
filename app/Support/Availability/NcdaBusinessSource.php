<?php

namespace App\Support\Availability;

/**
 * Adapter for the NCDA business-directory fork (ncda_business_listings).
 * Same column shape as business_listings, so it only overrides the table names.
 * Inherits graceful degrade (tableExists / find / forUser return null when the
 * fork is not yet merged into the tenant DB).
 *
 * NCDA is the ONLY tenant that gets the medicine catalog, and it runs this fork
 * — so every claim/contribution path must resolve through here. Code that
 * hardcodes `business_listings` silently does nothing on the one tenant that
 * actually has the feature.
 */
class NcdaBusinessSource extends GenericBusinessSource
{
    protected string $table = 'ncda_business_listings';

    protected string $categoryTable = 'ncda_business_categories';
}
