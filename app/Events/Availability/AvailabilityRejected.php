<?php

namespace App\Events\Availability;

use App\Models\AvailabilitySubmission;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class AvailabilityRejected
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public AvailabilitySubmission $submission,
        public string $reason,
    ) {}
}
