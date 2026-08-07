<?php

namespace App\Events\Medicines;

use App\Models\MedicineClaim;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * An approved medicine claim was revoked by an admin, removing the business from the brand's supplier list.
 */
class MedicineClaimRevoked
{
    use Dispatchable, SerializesModels;

    public function __construct(public MedicineClaim $claim, public ?string $reason = null) {}
}
