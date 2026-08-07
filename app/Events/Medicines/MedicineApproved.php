<?php

namespace App\Events\Medicines;

use App\Models\Medicine;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** A brand was published — either by an admin or by auto-approve. */
class MedicineApproved
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(public Medicine $medicine) {}
}
