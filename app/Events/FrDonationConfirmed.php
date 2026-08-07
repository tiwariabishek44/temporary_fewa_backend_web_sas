<?php

namespace App\Events;

use App\Models\FrDonation;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class FrDonationConfirmed
{
    use Dispatchable, SerializesModels;

    public function __construct(public FrDonation $donation) {}
}
