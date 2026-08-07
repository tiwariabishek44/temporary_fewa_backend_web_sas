<?php

namespace App\Services\Membership;

use App\Models\Invoice;
use App\Models\Member;
use App\Models\Membership;
use App\Models\PaymentMethod;
use App\Services\Payments\InvoiceService;
use App\Support\Calendar\RenewalAnchor;
use App\Support\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\DatabaseManager;
use Illuminate\Validation\ValidationException;

class RenewalService
{
    public function __construct(
        private readonly InvoiceService $invoiceService,
        private readonly DatabaseManager $db
    ) {}

    /**
     * Renew a free membership immediately without creating an invoice.
     */
    public function renewFree(Member $member): Membership
    {
        $member->loadMissing(['membershipType']);

        $currentTerm = $member->memberships()
            ->where('status', 'active')
            ->latest('term_start')
            ->first();

        if (! $currentTerm || $currentTerm->status !== 'active') {
            throw ValidationException::withMessages([
                'membership' => __('Renewal is only available for active memberships.'),
            ]);
        }

        if ($member->is_lifetime || $currentTerm->is_lifetime) {
            throw ValidationException::withMessages([
                'membership' => __('Lifetime memberships do not require renewal.'),
            ]);
        }

        // Renewal-window guard — FREE PATH ONLY. Unlike the paid path (which
        // creates a *pending* term and leaves the current term active until the
        // invoice is paid), renewFree activates the next term and expires the
        // current one immediately. Without a window guard that is doubly unsafe:
        //   1. Repeat calls STACK unbounded future terms (term_start chains a
        //      year forward each call), and
        //   2. Renewing a term with months still left expires a still-valid term
        //      while activating one that starts ~a year out, leaving the member
        //      with no active term covering today (a coverage gap).
        // So only allow the free renewal once the current term is within the
        // configured window (settings.renewal.invoice_days_before, default 30).
        // A term already at/past expiry — days_until_expiry <= window, including
        // the negative expired-but-active edge — is always allowed through. This
        // one guard closes both the stacking and the coverage-gap corruption: a
        // freshly renewed term is ~365 days out and is therefore refused.
        $window = Settings::getInt('renewal.invoice_days_before', 30) ?? 30;

        $termEnd = $currentTerm->term_end
            ? CarbonImmutable::parse($currentTerm->term_end)
            : null;

        if ($termEnd !== null && now()->diffInDays($termEnd, false) > $window) {
            throw ValidationException::withMessages([
                'membership' => __('Renewal opens :days days before your membership expires.', ['days' => $window]),
            ]);
        }

        return $this->db->transaction(function () use ($member, $currentTerm) {
            $nextTerm = $this->createPendingRenewalTerm($member, $currentTerm);

            $nextTerm->forceFill([
                'status' => 'active',
                'approved_at' => now(),
            ])->save();

            $currentTerm->forceFill(['status' => 'expired'])->save();

            return $nextTerm;
        });
    }

    /**
     * Issue (or return existing) renewal invoice for the member's active term.
     */
    public function issueRenewal(Member $member): Invoice
    {
        $member->loadMissing(['membershipType']);

        $type = $member->membershipType;

        $currentTerm = $member->memberships()
            ->where('status', 'active')
            ->latest('term_start')
            ->first();

        if (! $currentTerm || $currentTerm->status !== 'active') {
            throw ValidationException::withMessages([
                'membership' => __('Renewal is only available for active memberships.'),
            ]);
        }

        if ($member->is_lifetime || $currentTerm->is_lifetime) {
            throw ValidationException::withMessages([
                'membership' => __('Lifetime memberships do not require renewal.'),
            ]);
        }

        if (! $type || $type->is_lifetime) {
            throw ValidationException::withMessages([
                'membership' => __('Lifetime memberships do not require renewal.'),
            ]);
        }

        if (! $member->latestMembershipRequest) {
            throw ValidationException::withMessages([
                'membership' => __('No membership request record found to attach the renewal invoice.'),
            ]);
        }

        $existingInvoice = Invoice::query()
            ->where('renewal_for_membership_id', $currentTerm->id)
            ->whereIn('status', [Invoice::STATUS_DRAFT, Invoice::STATUS_ISSUED])
            ->latest('issued_at')
            ->first();

        if ($existingInvoice) {
            return $existingInvoice;
        }

        return $this->db->transaction(function () use ($member, $currentTerm, $type) {
            $nextTerm = $this->createPendingRenewalTerm($member, $currentTerm);

            $paymentMethod = PaymentMethod::query()
                ->where('is_active', true)
                ->orderByDesc('is_default')
                ->orderBy('sort_order')
                ->first();

            $amount = (float) $type->default_renewal_charge;
            $dueAt = $currentTerm->term_end?->copy()->addDays(7);

            $invoice = $this->invoiceService->issueForRequest(
                membershipRequest: $member->latestMembershipRequest->fresh(),
                paymentMethod: $paymentMethod ?? PaymentMethod::query()->firstOrFail(),
                amountNpr: $amount,
                dueAt: $dueAt,
                notes: __('Renewal invoice for term starting :date', ['date' => $nextTerm->term_start?->format('Y-m-d')]),
                memberId: $member->id,
                membershipTermId: $nextTerm->id,
                invoiceType: 'renewal',
                issuedBy: null,
                renewalForMembershipId: $currentTerm->id
            );

            $member->latestMembershipRequest->forceFill([
                'payment_status' => 'pending',
                'awaiting_payment_at' => now(),
                'status' => 'awaiting_payment',
                'status_changed_at' => now(),
            ])->save();

            return $invoice;
        });
    }

    public function eligibility(Member $member): array
    {
        $member->loadMissing(['membershipType', 'currentMembershipTerm', 'latestMembershipRequest']);

        $currentTerm = $member->currentMembershipTerm;

        if (! $currentTerm || $currentTerm->status !== 'active') {
            return [
                'eligible' => false,
                'reason' => __('Renewal is only available for active memberships.'),
                'is_lifetime' => false,
            ];
        }

        if ($member->is_lifetime || $currentTerm->is_lifetime) {
            return [
                'eligible' => false,
                'reason' => __('Lifetime memberships do not require renewal.'),
                'is_lifetime' => true,
            ];
        }

        $type = $member->membershipType;

        if (! $type) {
            return [
                'eligible' => false,
                'reason' => __('No membership type configured.'),
                'is_lifetime' => false,
            ];
        }

        $existingInvoice = Invoice::query()
            ->where('renewal_for_membership_id', $currentTerm->id)
            ->whereIn('status', [Invoice::STATUS_DRAFT, Invoice::STATUS_ISSUED])
            ->latest('issued_at')
            ->first();

        $termEnd = $currentTerm->term_end ? CarbonImmutable::parse($currentTerm->term_end) : null;

        // Informational only — does NOT gate `eligible`. Tells the client whether
        // the current term is inside the renewal window that renewFree enforces
        // (settings.renewal.invoice_days_before, default 30). The paid path
        // intentionally still allows early renewal regardless of this flag.
        $window = Settings::getInt('renewal.invoice_days_before', 30) ?? 30;
        $withinRenewalWindow = $termEnd === null || now()->diffInDays($termEnd, false) <= $window;

        return [
            'eligible' => true,
            'reason' => null,
            'current_term_end' => $termEnd?->toDateString(),
            'days_until_expiry' => $termEnd ? now()->diffInDays($termEnd, false) : null,
            'within_renewal_window' => $withinRenewalWindow,
            'renewal_window_days' => $window,
            'has_pending_invoice' => (bool) $existingInvoice,
            'pending_invoice_id' => $existingInvoice?->id,
            'is_lifetime' => false,
            'requires_payment' => $type->requiresPayment(),
            'auto_renew_free' => (bool) $type->auto_renew_free,
        ];
    }

    public function preview(Member $member): array
    {
        $eligibility = $this->eligibility($member);

        if (! $eligibility['eligible']) {
            return array_merge($eligibility, ['preview' => null]);
        }

        $member->loadMissing(['currentMembershipTerm', 'membershipType']);

        $currentTerm = $member->currentMembershipTerm;
        $type = $member->membershipType;

        if (! $type) {
            return array_merge($eligibility, [
                'eligible' => false,
                'reason' => __('No membership type configured.'),
                'preview' => null,
                'is_lifetime' => false,
            ]);
        }

        $termStart = $currentTerm->term_end
            ? CarbonImmutable::parse($currentTerm->term_end)->addDay()
            : now()->toImmutable();

        $termEnd = $this->resolveTermEnd($termStart, (int) $type->period_months);

        return array_merge($eligibility, [
            'preview' => [
                'term_start' => $termStart->toDateString(),
                'term_end' => $termEnd?->toDateString(),
                'amount_npr' => (float) $type->default_renewal_charge,
                'period_months' => $type->period_months,
                'requires_payment' => $type->requiresPayment(),
                'is_free' => $type->isFree(),
            ],
        ]);
    }

    /**
     * Resolve the term_end for a renewal term starting at $termStart.
     *
     * With a fixed renewal anchor configured (policy ≠ rolling) the end lands on
     * the shared anchor so the whole cohort renews on the same date; the rolling
     * policy keeps the legacy per-member math (period_months forward, minus a day).
     * A zero/negative period means no end date (lifetime-like).
     */
    private function resolveTermEnd(CarbonImmutable $termStart, int $periodMonths): ?CarbonImmutable
    {
        if ($periodMonths <= 0) {
            return null;
        }

        $anchor = RenewalAnchor::fromSettings();

        if (! $anchor->isRolling()) {
            return $anchor->resolveTermEnd($termStart, $periodMonths);
        }

        return $termStart->addMonths($periodMonths)->subDay();
    }

    private function createPendingRenewalTerm(Member $member, Membership $currentTerm): Membership
    {
        $existing = $currentTerm->renewals()
            ->where('status', 'pending')
            ->latest('term_start')
            ->first();

        if ($existing) {
            return $existing;
        }

        $type = $member->membershipType;
        $periodMonths = $type?->period_months ?? 12;

        $termStart = CarbonImmutable::parse($currentTerm->term_end ?? now())->addDay();
        $termEnd = $this->resolveTermEnd($termStart, $periodMonths);

        $graceDays = Settings::membershipGracePeriodDays();
        $graceExpiresAt = ($termEnd && $graceDays > 0)
            ? $termEnd->addDays($graceDays)->endOfDay()
            : null;

        return $member->memberships()->create([
            'membership_type_id' => $member->membership_type_id,
            'renewed_from_membership_id' => $currentTerm->id,
            'term_start' => $termStart->toDateString(),
            'term_end' => $termEnd?->toDateString(),
            'is_lifetime' => false,
            'grace_expires_at' => $graceExpiresAt,
            'status' => 'pending',
            'term_generation_source' => 'renewal',
        ]);
    }

    /**
     * Generate renewal invoices for memberships expiring in N days.
     * Typically called with N=30 (D-30).
     */
    public function generateRenewalInvoices(int $daysBeforeExpiry = 30): array
    {
        $targetDate = now()->addDays($daysBeforeExpiry)->toDateString();

        $memberships = Membership::query()
            ->with(['member.membershipType', 'member.latestMembershipRequest'])
            ->where('status', 'active')
            ->where('is_lifetime', false)
            ->whereDate('term_end', $targetDate)
            ->get();

        $results = [
            'success' => 0,
            'failed' => 0,
            'skipped' => 0,
            'errors' => [],
        ];

        foreach ($memberships as $membership) {
            $member = $membership->member;

            if (! $member) {
                $results['skipped']++;

                continue;
            }

            $paymentRequired = $member->membershipType?->requiresPayment() ?? true;

            // Free membership: auto-renew or skip based on type config
            if (! $paymentRequired) {
                if ($member->membershipType?->auto_renew_free) {
                    try {
                        $this->renewFree($member);
                        $results['success']++;
                    } catch (\Throwable $exception) {
                        $results['failed']++;
                        $results['errors'][] = sprintf('Member #%d (free): %s', $member->id, $exception->getMessage());
                    }
                } else {
                    $results['skipped']++;
                }

                continue;
            }

            // Paid membership: skip if already has pending renewal invoice
            $existingInvoice = Invoice::query()
                ->where('renewal_for_membership_id', $membership->id)
                ->whereIn('status', [Invoice::STATUS_DRAFT, Invoice::STATUS_ISSUED])
                ->exists();

            if ($existingInvoice) {
                $results['skipped']++;

                continue;
            }

            try {
                $this->issueRenewal($member);
                $results['success']++;
            } catch (\Throwable $exception) {
                $results['failed']++;
                $results['errors'][] = sprintf('Member #%d: %s', $member->id, $exception->getMessage());
            }
        }

        return $results;
    }

    /**
     * Send renewal reminders for memberships expiring soon.
     * Typically called at D-14, D-3, and D0.
     */
    public function sendRenewalReminders(int $daysBeforeExpiry): array
    {
        $targetDate = now()->addDays($daysBeforeExpiry)->toDateString();

        $memberships = Membership::query()
            ->with(['member.user', 'invoices' => fn ($q) => $q->where('invoice_type', 'renewal')->whereIn('status', [Invoice::STATUS_ISSUED])])
            ->where('status', 'active')
            ->where('is_lifetime', false)
            ->whereDate('term_end', $targetDate)
            ->get();

        $results = [
            'success' => 0,
            'failed' => 0,
            'skipped' => 0,
            'errors' => [],
        ];

        foreach ($memberships as $membership) {
            $member = $membership->member;
            $user = $member?->user;

            if (! $user) {
                $results['skipped']++;

                continue;
            }

            // Skip free memberships — they don't need payment reminders
            if (! ($member->membershipType?->requiresPayment() ?? true)) {
                $results['skipped']++;

                continue;
            }

            // Find unpaid renewal invoice
            $unpaidInvoice = $membership->invoices
                ->where('invoice_type', 'renewal')
                ->whereIn('status', [Invoice::STATUS_ISSUED])
                ->first();

            if (! $unpaidInvoice) {
                $results['skipped']++;

                continue;
            }

            try {
                \App\Jobs\SendRenewalReminderJob::dispatch($user, $membership, $unpaidInvoice, $daysBeforeExpiry);
                $results['success']++;
            } catch (\Throwable $exception) {
                $results['failed']++;
                $results['errors'][] = sprintf('Member #%d: %s', $member->id, $exception->getMessage());
            }
        }

        return $results;
    }

    /**
     * Mark memberships as expired when past their term_end date.
     * Respects grace_expires_at — only expire if grace has also passed.
     */
    public function markExpiredTerms(): array
    {
        $expiredCount = Membership::query()
            ->where('status', 'active')
            ->where('is_lifetime', false)
            ->whereDate('term_end', '<', now())
            ->where(function ($q) {
                $q->whereNull('grace_expires_at')
                    ->orWhere('grace_expires_at', '<', now());
            })
            ->update(['status' => 'expired']);

        return [
            'expired_count' => $expiredCount,
        ];
    }
}
