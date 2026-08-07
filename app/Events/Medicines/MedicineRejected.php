<?php

namespace App\Events\Medicines;

use App\Models\Medicine;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** A brand submission was rejected, with a reason the contributor can act on. */
class MedicineRejected
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(public Medicine $medicine, public string $reason) {}
}
