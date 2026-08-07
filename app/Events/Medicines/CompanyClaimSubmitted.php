<?php

namespace App\Events\Medicines;

use App\Models\CompanyClaim;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A business has claimed a company's identity ("this business IS Magnus Pharma") and is awaiting moderation. Company claims are ALWAYS queued — never auto-approved (§7.2).
 */
class CompanyClaimSubmitted
{
    use Dispatchable, SerializesModels;

    public function __construct(public CompanyClaim $claim) {}
}
