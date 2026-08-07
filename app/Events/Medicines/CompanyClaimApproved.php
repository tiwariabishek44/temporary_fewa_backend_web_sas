<?php

namespace App\Events\Medicines;

use App\Models\CompanyClaim;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A company claim was approved: companies.business_listing_id + business_listing_source now point at the claiming business, which may add/edit brands under that company.
 */
class CompanyClaimApproved
{
    use Dispatchable, SerializesModels;

    public function __construct(public CompanyClaim $claim) {}
}
