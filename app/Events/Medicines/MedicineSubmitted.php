<?php

namespace App\Events\Medicines;

use App\Models\Medicine;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** A brand was submitted (or re-submitted) for moderation. */
class MedicineSubmitted
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(public Medicine $medicine) {}
}
