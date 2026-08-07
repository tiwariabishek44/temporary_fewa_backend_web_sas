<?php

namespace App\Events\Medicines;

use App\Models\CompanyClaim;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A previously approved company claim was revoked by an admin. The identity link on companies is cleared, and the brand-editing right goes with it.
 */
class CompanyClaimRevoked
{
    use Dispatchable, SerializesModels;

    public function __construct(public CompanyClaim $claim, public ?string $reason = null) {}
}
