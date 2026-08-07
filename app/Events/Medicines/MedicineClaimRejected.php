<?php

namespace App\Events\Medicines;

use App\Models\MedicineClaim;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A medicine claim was rejected. The business does not appear as a supplier.
 */
class MedicineClaimRejected
{
    use Dispatchable, SerializesModels;

    public function __construct(public MedicineClaim $claim, public string $reason) {}
}
