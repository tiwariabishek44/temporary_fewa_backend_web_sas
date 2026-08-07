<?php

namespace App\Events\Medicines;

use App\Models\CompanyClaim;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A company claim was rejected. The company remains unlinked.
 */
class CompanyClaimRejected
{
    use Dispatchable, SerializesModels;

    public function __construct(public CompanyClaim $claim, public string $reason) {}
}
