<?php

namespace App\Services\Billing;

use App\Models\PlatformSetting;
use App\Models\TenantInvoice;
use App\Models\TenantSubscription;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Post-paid invoice generation: at the end of each billing period, issue an
 * invoice covering the period that just closed and roll the subscription forward.
 */
class InvoiceGenerationService
{
    /**
     * Run a billing pass for a given reference date — defaults to today.
     * Picks subscriptions whose current_period_end is on or before the reference
     * date and which are still active/trial (trial periods generate a zero
     * invoice that will simply mark the trial as billed and switch to active).
     *
     * @return array{generated:int, skipped:int, failed:int}
     */
    public function run(?Carbon $referenceDate = null): array
    {
        $reference = $referenceDate?->copy()->startOfDay() ?? now()->startOfDay();

        $generated = 0;
        $skipped = 0;
        $failed = 0;

        $subscriptions = TenantSubscription::with('plan')
            ->whereIn('status', ['active', 'trial'])
            ->whereDate('current_period_end', '<=', $reference)
            ->get();

        foreach ($subscriptions as $sub) {
            try {
                $invoice = $this->generateForSubscription($sub, $reference);

                if ($invoice === null) {
                    $skipped++;
                    continue;
                }

                $generated++;
            } catch (\Throwable $e) {
                $failed++;
                Log::error("Invoice generation failed for subscription {$sub->id}: {$e->getMessage()}");
            }
        }

        return compact('generated', 'skipped', 'failed');
    }

    /**
     * Generate an invoice for one subscription's just-closed period and advance
     * the subscription to its next period. Idempotent: returns null if an
     * invoice already exists for the same period.
     */
    public function generateForSubscription(TenantSubscription $sub, Carbon $reference): ?TenantInvoice
    {
        if ($sub->plan === null) {
            Log::warning("Subscription {$sub->id} has no plan; skipping invoice");
            return null;
        }

        $periodStart = $sub->current_period_start;
        $periodEnd = $sub->current_period_end;

        // Idempotency guard — same tenant + same period already invoiced?
        $existing = TenantInvoice::where('tenant_id', $sub->tenant_id)
            ->where('subscription_id', $sub->id)
            ->whereDate('period_start', $periodStart)
            ->whereDate('period_end', $periodEnd)
            ->first();

        if ($existing !== null) {
            $this->advancePeriod($sub);
            return null;
        }

        return DB::connection('central')->transaction(function () use ($sub, $periodStart, $periodEnd) {
            $plan = $sub->plan;
            $cycle = $sub->billing_cycle;

            // Trial periods produce a $0 invoice for record-keeping.
            $subtotal = $sub->status === 'trial' ? 0.0 : $plan->priceFor($cycle);
            $usageCharges = 0.0; // Phase 4b: roll up overage charges from usage_records here.
            $tax = 0.0;
            $total = $subtotal + $usageCharges + $tax;

            $dueDays = (int) PlatformSetting::get(
                'billing.invoice_due_days',
                PlatformSetting::DEFAULTS['billing.invoice_due_days'],
            );

            $invoice = TenantInvoice::create([
                'tenant_id' => $sub->tenant_id,
                'subscription_id' => $sub->id,
                'invoice_number' => $this->nextInvoiceNumber(),
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'subtotal' => $subtotal,
                'usage_charges' => $usageCharges,
                'tax' => $tax,
                'total' => $total,
                'currency' => $plan->currency,
                'status' => $total > 0 ? 'sent' : 'paid',
                'due_date' => now()->addDays($dueDays)->toDateString(),
                'paid_at' => $total > 0 ? null : now(),
                'line_items' => [
                    [
                        'description' => $plan->name . ' (' . $cycle . ')',
                        'quantity' => 1,
                        'unit_price' => $subtotal,
                        'amount' => $subtotal,
                    ],
                ],
                'notes' => $sub->status === 'trial' ? 'Trial period closed.' : null,
            ]);

            $this->advancePeriod($sub);

            // Trial → active once the trial-period invoice is recorded.
            if ($sub->status === 'trial') {
                $sub->update(['status' => 'active']);

                // Also clear the tenant's trial flag so the dashboard stops
                // showing "trial" once the trial closes.
                $sub->tenant?->update([
                    'status' => 'active',
                    'trial_ends_at' => null,
                ]);
            }

            return $invoice;
        });
    }

    /**
     * Roll the subscription forward by one billing cycle.
     * Period_start := old period_end + 1 day; period_end := period_start + cycle.
     */
    protected function advancePeriod(TenantSubscription $sub): void
    {
        $newStart = $sub->current_period_end->copy()->addDay();
        $newEnd = $sub->billing_cycle === 'yearly'
            ? $newStart->copy()->addYear()->subDay()
            : $newStart->copy()->addMonth()->subDay();

        $sub->update([
            'current_period_start' => $newStart->toDateString(),
            'current_period_end' => $newEnd->toDateString(),
        ]);
    }

    /**
     * Sequential invoice number per year-month: INV-YYYYMM-NNNN.
     * Uses a SELECT FOR UPDATE inside the caller's transaction for safety.
     */
    protected function nextInvoiceNumber(): string
    {
        $prefix = 'INV-' . now()->format('Ym') . '-';

        $latest = TenantInvoice::where('invoice_number', 'like', $prefix . '%')
            ->lockForUpdate()
            ->orderByDesc('invoice_number')
            ->value('invoice_number');

        $next = 1;
        if ($latest !== null) {
            $tail = (int) substr($latest, strlen($prefix));
            $next = $tail + 1;
        }

        return $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }
}
