{{--
    One invoice, inside the /you app shell — mobile-first.

    THE PAYMENT PANEL IS A STATE MACHINE, not an always-on upload form. What the
    member is offered comes from App\Support\Payments\MemberInvoiceState (the same
    class the invoice LIST resolves through, so the two surfaces cannot disagree):

      not_submitted → payment instructions + upload + "Submit payment"
      under_review  → waiting state, the submitted date, "View the slip you sent".
                      NO upload form and NO "Submit payment" — the member has
                      already paid; inviting them to pay again was the bug.
      rejected      → the reviewer's reason + the rejected slip + "Re-submit payment"
      settled       → paid, when, how much, view the slip we approved. No CTA.
      voided        → the reason. No CTA.
      scheduled     → not issued yet. No CTA.

    Tenant tokens only, sharp edges, no dark: variants.
--}}
@php
    use App\Support\Payments\MemberInvoiceState;

    $tone = MemberInvoiceState::tone($state);
    $panelTone = match ($tone) {
        'warning' => 'border-status-warning/45 bg-status-warning/5',
        'brand' => 'border-brand-primary/45 bg-brand-primary/5',
        'danger' => 'border-status-danger/45 bg-status-danger/5',
        'success' => 'border-status-success/45 bg-status-success/5',
        default => 'border-border bg-surface',
    };
@endphp

<section class="space-y-5">
    {{-- ───────────────────────── Invoice summary ───────────────────────── --}}
    <div class="border border-border bg-surface-alt p-5">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <p class="font-mono text-xs font-semibold uppercase tracking-wide text-text-muted">{{ $invoice->reference_no }}</p>
                <p class="mt-1 text-3xl font-bold text-text">NPR {{ number_format((float) $invoice->amount_npr, 2) }}</p>
            </div>
            <x-you.invoice-status :state="$state" size="lg" />
        </div>

        <dl class="mt-5 grid grid-cols-2 gap-x-4 gap-y-3 border-t border-border pt-4 text-sm sm:grid-cols-4">
            <div>
                <dt class="text-xs text-text-muted">{{ __('member_dashboard.invoices.col.issued') }}</dt>
                <dd class="mt-0.5 font-semibold text-text">{{ $invoice->issued_at?->format('Y-m-d') ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-text-muted">{{ __('member_dashboard.invoices.col.due') }}</dt>
                <dd class="mt-0.5 font-semibold text-text">{{ $invoice->due_at?->format('Y-m-d') ?? __('payments.admin.request_payments.due_not_set') }}</dd>
            </div>
            <div>
                <dt class="text-xs text-text-muted">{{ __('member_dashboard.invoices.col.method') }}</dt>
                <dd class="mt-0.5 font-semibold text-text">{{ $invoice->paymentMethod?->name_en ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-text-muted">{{ __('member_dashboard.invoices.col.status') }}</dt>
                <dd class="mt-0.5 font-semibold text-text">{{ __('payments.status.'.$invoice->status) }}</dd>
            </div>
        </dl>
    </div>

    {{-- ─────────────────────── The state panel (#pay) ───────────────────── --}}
    <div id="pay" class="border {{ $panelTone }} scroll-mt-24">

        {{-- ══ Slip submitted, waiting on an admin. NON-ACTIONABLE. ══ --}}
        @if ($state === MemberInvoiceState::UNDER_REVIEW)
            <div class="flex flex-col gap-4 p-5 sm:flex-row sm:items-start">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center border border-brand-primary/40 bg-brand-primary/10 text-brand-primary" aria-hidden="true">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" class="h-6 w-6">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                    </svg>
                </span>
                <div class="min-w-0 flex-1 space-y-2">
                    <h2 class="text-lg font-semibold text-text">{{ __('member_dashboard.invoices.review.title') }}</h2>
                    <p class="text-sm text-text-muted">{{ __('member_dashboard.invoices.review.body') }}</p>
                    <p class="text-sm text-text">
                        {{ __('member_dashboard.invoices.review.submitted_on', ['date' => $latestPayment?->submitted_at?->format('Y-m-d H:i') ?? '—']) }}
                    </p>
                    @if ($latestSlipUrl)
                        <a href="{{ $latestSlipUrl }}" target="_blank" rel="noopener" class="btn-secondary mt-1 px-4 py-2 text-xs">
                            {{ __('member_dashboard.invoices.view_slip') }}
                        </a>
                    @endif
                </div>
            </div>

        {{-- ══ Settled. ══ --}}
        @elseif ($state === MemberInvoiceState::SETTLED)
            <div class="flex flex-col gap-4 p-5 sm:flex-row sm:items-start">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center border border-status-success/40 bg-status-success/10 text-status-success" aria-hidden="true">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" class="h-6 w-6">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                    </svg>
                </span>
                <div class="min-w-0 flex-1 space-y-2">
                    <h2 class="text-lg font-semibold text-text">{{ __('member_dashboard.invoices.settled.title') }}</h2>
                    <p class="text-sm text-text-muted">
                        {{ __('member_dashboard.invoices.settled.body', ['amount' => 'NPR '.number_format((float) $invoice->amount_npr, 2)]) }}
                    </p>
                    @if ($invoice->marked_paid_at || $invoice->paid_at)
                        <p class="text-sm text-text">
                            {{ __('member_dashboard.invoices.settled.paid_on', [
                                'date' => ($invoice->marked_paid_at ?? $invoice->paid_at)->format('Y-m-d H:i'),
                            ]) }}
                        </p>
                    @endif
                    @if ($invoice->manual_payment_note)
                        <p class="text-sm text-text-muted">{{ $invoice->manual_payment_note }}</p>
                    @endif
                    @if ($latestSlipUrl)
                        <a href="{{ $latestSlipUrl }}" target="_blank" rel="noopener" class="btn-secondary mt-1 px-4 py-2 text-xs">
                            {{ __('member_dashboard.invoices.view_slip') }}
                        </a>
                    @endif
                </div>
            </div>

        {{-- ══ Voided / not issued yet. ══ --}}
        @elseif ($state === MemberInvoiceState::VOIDED || $state === MemberInvoiceState::SCHEDULED)
            <div class="p-5">
                <h2 class="text-lg font-semibold text-text">
                    {{ $state === MemberInvoiceState::VOIDED
                        ? __('member_dashboard.invoices.voided.title')
                        : __('member_dashboard.invoices.scheduled.title') }}
                </h2>
                <p class="mt-1 text-sm text-text-muted">
                    {{ $state === MemberInvoiceState::VOIDED
                        ? ($invoice->voided_reason ?: __('member_dashboard.invoices.voided.body'))
                        : __('member_dashboard.invoices.scheduled.body') }}
                </p>
            </div>

        {{-- ══ Payable: nothing submitted yet, or a rejected slip to replace. ══ --}}
        @else
            <div class="space-y-5 p-5">
                @if ($state === MemberInvoiceState::REJECTED)
                    {{-- The reason first — a member must know WHY before re-uploading. --}}
                    <div class="border border-status-danger/45 bg-status-danger/10 p-4">
                        <div class="flex items-start gap-3">
                            <span class="mt-0.5 shrink-0 text-status-danger" aria-hidden="true">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" class="h-5 w-5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z" />
                                </svg>
                            </span>
                            <div class="min-w-0 flex-1 space-y-1.5">
                                <h2 class="text-sm font-semibold text-status-danger">{{ __('member_dashboard.invoices.rejected.title') }}</h2>
                                <p class="text-sm text-text">
                                    <span class="font-semibold">{{ __('member_dashboard.invoices.rejected.reason_label') }}</span>
                                    {{ $latestPayment?->review_notes ?: __('member_dashboard.invoices.rejected.no_reason') }}
                                </p>
                                @if ($latestPayment?->reviewed_at)
                                    <p class="text-xs text-text-muted">
                                        {{ __('member_dashboard.invoices.rejected.reviewed_on', ['date' => $latestPayment->reviewed_at->format('Y-m-d H:i')]) }}
                                    </p>
                                @endif
                                @if ($latestSlipUrl)
                                    <a href="{{ $latestSlipUrl }}" target="_blank" rel="noopener" class="btn-secondary mt-1 px-4 py-2 text-xs">
                                        {{ __('member_dashboard.invoices.view_rejected_slip') }}
                                    </a>
                                @endif
                            </div>
                        </div>
                    </div>
                @endif

                <div>
                    <h2 class="text-lg font-semibold text-text">{{ __('member_dashboard.invoices.pay.title') }}</h2>
                    <p class="mt-1 text-sm text-text-muted">{{ __('member_dashboard.invoices.pay.body') }}</p>
                </div>

                {{-- Org-wide payment QR + details (renders only when configured) --}}
                <x-public.payment-qr-card />

                @if (count($paymentAccounts))
                    <fieldset class="space-y-2">
                        <legend class="mb-2 text-sm font-semibold text-text">{{ __('member_dashboard.invoices.pay.choose_account') }}</legend>
                        @foreach ($paymentAccounts as $account)
                            <label @class([
                                'flex cursor-pointer items-start justify-between gap-3 border bg-surface-alt p-4 text-sm transition',
                                'border-brand-primary ring-1 ring-brand-primary' => $selectedAccount === $account->id,
                                'border-border hover:border-brand-primary/50' => $selectedAccount !== $account->id,
                            ])>
                                <span class="min-w-0">
                                    <span class="block font-semibold text-text">{{ $account->label }}</span>
                                    <span class="mt-0.5 block text-xs text-text-muted">
                                        {{ $account->account_name_en }} — {{ $account->account_number }}
                                    </span>
                                    <span class="mt-0.5 block text-xs text-text-muted">
                                        {{ $account->bank_name_en }}@if ($account->branch_en) • {{ $account->branch_en }} @endif
                                    </span>
                                    @if ($account->instructions_en)
                                        <span class="mt-2 block text-xs text-text">{{ $account->instructions_en }}</span>
                                    @endif
                                </span>
                                <input
                                    type="radio"
                                    wire:model.live="selectedAccount"
                                    value="{{ $account->id }}"
                                    name="selectedAccount"
                                    class="mt-1 h-4 w-4 shrink-0 text-brand-primary focus:ring-brand-primary"
                                >
                            </label>
                        @endforeach
                    </fieldset>
                    @error('selectedAccount')
                        <p class="text-xs font-medium text-status-danger">{{ $message }}</p>
                    @enderror
                @else
                    <p class="border border-dashed border-border bg-surface px-4 py-5 text-sm text-text-muted">
                        {{ __('member_dashboard.invoices.pay.no_accounts') }}
                    </p>
                @endif

                <div class="space-y-3 border-t border-border pt-4">
                    <label for="manual-slip" class="block text-sm font-semibold text-text">
                        {{ __('member_dashboard.invoices.pay.upload_label') }}
                    </label>
                    <input
                        id="manual-slip"
                        type="file"
                        wire:model="manualSlip"
                        accept=".pdf,.jpg,.jpeg,.png"
                        class="w-full border border-border bg-surface-alt px-3 py-2 text-sm text-text file:mr-3 file:border-0 file:bg-surface file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-text"
                    >
                    <p class="text-xs text-text-muted">{{ __('member_dashboard.invoices.pay.upload_hint') }}</p>
                    @error('manualSlip')
                        <p class="text-xs font-medium text-status-danger">{{ $message }}</p>
                    @enderror

                    <button
                        type="button"
                        class="btn-primary w-full sm:w-auto"
                        wire:click="submitManualSlip"
                        wire:loading.attr="disabled"
                        wire:target="submitManualSlip,manualSlip"
                    >
                        <span wire:loading.remove wire:target="submitManualSlip,manualSlip">
                            {{ $cta === MemberInvoiceState::CTA_RESUBMIT
                                ? __('member_dashboard.invoices.resubmit_payment')
                                : __('member_dashboard.invoices.submit_payment') }}
                        </span>
                        <span wire:loading wire:target="submitManualSlip,manualSlip">{{ __('member_dashboard.invoices.pay.submitting') }}</span>
                    </button>
                </div>
            </div>
        @endif
    </div>

    {{-- ───────────────────────── Payment history ───────────────────────── --}}
    @if ($invoice->payments->isNotEmpty())
        <div class="border border-border bg-surface-alt p-5">
            <h2 class="text-sm font-semibold text-text">{{ __('member_dashboard.invoices.history.title') }}</h2>

            <ol class="mt-3 space-y-2">
                @foreach ($invoice->payments->sortByDesc(fn ($payment) => [$payment->submitted_at?->getTimestamp() ?? 0, $payment->id]) as $payment)
                    <li class="border border-border bg-surface p-3 text-xs">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="font-semibold text-text">
                                {{ __('member_dashboard.invoices.history.submitted_on', ['date' => $payment->submitted_at?->format('Y-m-d H:i') ?? '—']) }}
                            </span>
                            @php
                                $paymentTone = match ($payment->status) {
                                    \App\Models\Payment::STATUS_SUCCEEDED => 'border-status-success/45 bg-status-success/10',
                                    \App\Models\Payment::STATUS_PENDING_REVIEW => 'border-brand-primary/45 bg-brand-primary/10',
                                    default => 'border-status-danger/45 bg-status-danger/10',
                                };
                            @endphp
                            <span class="inline-flex items-center border px-2 py-0.5 text-[11px] font-semibold text-text {{ $paymentTone }}">
                                {{ __('payments.status.'.$payment->status) }}
                            </span>
                        </div>
                        @if ($payment->reviewed_at)
                            <p class="mt-1 text-text-muted">
                                {{ __('member_dashboard.invoices.history.reviewed_on', ['date' => $payment->reviewed_at->format('Y-m-d H:i')]) }}
                            </p>
                        @endif
                        @if ($payment->review_notes)
                            <p class="mt-1 text-text">{{ $payment->review_notes }}</p>
                        @endif
                    </li>
                @endforeach
            </ol>
        </div>
    @endif

    <div>
        <a href="{{ route('dashboard.invoices.index') }}" class="btn-secondary px-4 py-2 text-xs">
            {{ __('member_dashboard.invoices.back_to_list') }}
        </a>
    </div>
</section>
