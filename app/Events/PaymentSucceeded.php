<?php

namespace App\Events;

use App\Models\Payment;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired when a Payment transitions to the `succeeded` state.
 *
 * Public extension point — the Accounting module subscribes via
 * MirrorMembershipPaymentListener; other modules (audit log, donor thanks,
 * etc.) may subscribe in the future.
 */
class PaymentSucceeded
{
    use Dispatchable, SerializesModels;

    public function __construct(public Payment $payment) {}
}
