<?php

namespace App\Events;

use App\Models\FrPayment;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class FrDonationSlipReceived
{
    use Dispatchable, SerializesModels;

    public function __construct(public FrPayment $payment) {}
}
