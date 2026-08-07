<?php

namespace App\Listeners\Accounting;

use App\Events\PaymentReversed;
use App\Events\PaymentSucceeded;
use App\Services\Accounting\MirrorMembershipPaymentService;
use App\Support\Settings\Settings;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Events\Dispatcher;

/**
 * Mirrors membership Payments into the accounting ledger as income rows.
 *
 * Bails early if (a) the accounting module is not installed for the tenant
 * or (b) the `accounting.include_membership_income` setting is false.
 * Otherwise idempotently creates / voids a mirror row.
 */
class MirrorMembershipPaymentListener implements ShouldQueue
{
    public function __construct(private readonly MirrorMembershipPaymentService $service) {}

    public function handlePaymentSucceeded(PaymentSucceeded $event): void
    {
        if (! $this->shouldMirror()) {
            return;
        }

        $this->service->mirror($event->payment);
    }

    public function handlePaymentReversed(PaymentReversed $event): void
    {
        if (! $this->shouldMirror()) {
            return;
        }

        $this->service->voidMirror($event->payment);
    }

    /**
     * Register the two handle* methods against their events.
     *
     * @return array<class-string, string>
     */
    public function subscribe(Dispatcher $events): array
    {
        return [
            PaymentSucceeded::class => 'handlePaymentSucceeded',
            PaymentReversed::class => 'handlePaymentReversed',
        ];
    }

    private function shouldMirror(): bool
    {
        if (! Settings::isModuleEnabled('accounting')) {
            return false;
        }

        return (bool) Settings::get('accounting.include_membership_income', true);
    }
}
