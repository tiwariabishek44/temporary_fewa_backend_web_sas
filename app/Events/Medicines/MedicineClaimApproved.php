<?php

namespace App\Events\Medicines;

use App\Models\MedicineClaim;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A medicine claim is live: the business now appears in the brand's supplier list.
 */
class MedicineClaimApproved
{
    use Dispatchable, SerializesModels;

    public function __construct(public MedicineClaim $claim) {}
}
