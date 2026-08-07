<?php

namespace App\Events\Medicines;

use App\Models\MedicineClaim;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A business declared it SELLS a medicine and is awaiting moderation. Whether this fires at all depends on Settings: an auto-approving category dispatches MedicineClaimApproved instead (§7.2).
 */
class MedicineClaimSubmitted
{
    use Dispatchable, SerializesModels;

    public function __construct(public MedicineClaim $claim) {}
}
