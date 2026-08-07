<?php

namespace App\Events;

use App\Models\Payment;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired when a previously-succeeded Payment is reversed.
 *
 * The Accounting module's listener voids the mirror row on this event.
 */
class PaymentReversed
{
    use Dispatchable, SerializesModels;

    public function __construct(public Payment $payment) {}
}
