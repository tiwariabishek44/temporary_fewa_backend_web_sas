@php
    $locale = app()->getLocale();
    $tabs = [
        'overview' => __('member_dashboard.tabs.overview'),
        'payments' => __('member_dashboard.tabs.payments'),
        'renewal' => __('member_dashboard.tabs.renewal'),
    ];
@endphp

<div class="space-y-6">
    {{-- Page heading --}}
    <div class="rounded-2xl border border-border bg-white p-6 shadow-sm">
        <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
            <div>
                <h1 class="font-display text-2xl font-semibold text-text md:text-3xl">
                    {{ __('member_dashboard.heading', ['name' => $user?->name ?? __('member_dashboard.member_fallback')]) }}
                </h1>
                <p class="mt-2 text-sm text-text-muted">{{ __('member_dashboard.subtitle') }}</p>
            </div>
            @if ($member)
                <div class="flex flex-col items-start gap-1 md:items-end">
                    <span class="rounded-full bg-surface px-4 py-1 text-xs font-semibold uppercase tracking-wide text-brand-primary">
                        {{ $member->member_code ?? __('member_dashboard.code_pending') }}
                    </span>
                    @if ($currentTerm)
                        <span class="rounded-full bg-surface px-4 py-1 text-xs font-semibold uppercase tracking-wide text-text-muted">
                            {{ __('membership.status.' . $currentTerm->status) }}
                        </span>
                    @endif
                </div>
            @endif
        </div>
    </div>

    {{-- Tab strip — responsive: scrollable underline tabs that work on mobile + desktop. --}}
    <div class="border-b border-border">
        <nav class="-mb-px flex gap-1 overflow-x-auto" aria-label="{{ __('member_dashboard.tabs.aria') }}">
            @foreach ($tabs as $key => $label)
                <button type="button" wire:click="switchTab('{{ $key }}')"
                    @if ($tab === $key) aria-current="page" @endif
                    class="whitespace-nowrap border-b-2 px-4 py-3 text-sm font-semibold transition focus:outline-none {{ $tab === $key ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text-muted hover:border-brand-primary/40 hover:text-text' }}">
                    {{ $label }}
                </button>
            @endforeach
        </nav>
    </div>

    {{-- ============================ OVERVIEW ============================ --}}
    @if ($tab === 'overview')
        <div class="space-y-6" wire:key="tab-overview">
            {{-- Submission status + the registration details the member submitted (reused component). --}}
            <livewire:user.membership.submission-summary />

            @if ($member)
                <div class="grid gap-6 md:grid-cols-2">
                    <section class="rounded-2xl border border-border bg-white p-6 shadow-sm">
                        <h2 class="text-lg font-semibold text-text">{{ __('member_dashboard.overview.summary_title') }}</h2>
                        <dl class="mt-4 space-y-3 text-sm">
                            <div class="flex items-center justify-between">
                                <dt class="text-text-muted">{{ __('member_dashboard.overview.member_code') }}</dt>
                                <dd class="font-medium text-text">{{ $member->member_code ?? __('member_dashboard.code_pending') }}</dd>
                            </div>
                            <div class="flex items-center justify-between">
                                <dt class="text-text-muted">{{ __('member_dashboard.overview.type') }}</dt>
                                <dd class="font-medium text-text">
                                    {{ $member->membershipType?->{'name_' . $locale} ?? $member->membershipType?->name_en ?? __('member_dashboard.type_unknown') }}
                                </dd>
                            </div>
                            <div class="flex items-center justify-between">
                                <dt class="text-text-muted">{{ __('member_dashboard.overview.documents') }}</dt>
                                <dd class="font-medium text-text">
                                    @if ($member->hasMissingDocuments())
                                        <span class="inline-flex items-center rounded-full bg-danger/10 px-3 py-1 text-xs font-semibold text-danger">
                                            {{ __('member_dashboard.overview.documents_missing') }}
                                        </span>
                                    @else
                                        <span class="inline-flex items-center rounded-full bg-success/10 px-3 py-1 text-xs font-semibold text-success">
                                            {{ __('member_dashboard.overview.documents_complete') }}
                                        </span>
                                    @endif
                                </dd>
                            </div>
                            @if ($member->membershipType && (float) $member->membershipType->default_renewal_charge > 0)
                                <div class="flex items-center justify-between">
                                    <dt class="text-text-muted">{{ __('member_dashboard.overview.plan') }}</dt>
                                    <dd class="font-medium text-text">
                                        NPR {{ number_format((float) $member->membershipType->default_renewal_charge, 2) }}
                                        @if ($member->membershipType->period_months)
                                            / {{ $member->membershipType->period_months }}{{ __('member_dashboard.overview.months_suffix') }}
                                        @endif
                                    </dd>
                                </div>
                            @endif
                        </dl>
                        <a href="{{ route('dashboard.profile.index') }}" class="mt-6 inline-flex items-center gap-2 text-sm font-semibold text-brand-primary hover:underline">
                            {{ __('member_dashboard.overview.profile_link') }}
                        </a>
                    </section>

                    <section class="rounded-2xl border border-border bg-white p-6 shadow-sm">
                        <h2 class="text-lg font-semibold text-text">{{ __('member_dashboard.overview.current_term_title') }}</h2>
                        @if ($currentTerm)
                            <dl class="mt-4 space-y-3 text-sm">
                                <div class="flex items-center justify-between">
                                    <dt class="text-text-muted">{{ __('member_dashboard.overview.status') }}</dt>
                                    <dd class="font-medium text-text">{{ __('membership.status.' . $currentTerm->status) }}</dd>
                                </div>
                                <div class="flex items-center justify-between">
                                    <dt class="text-text-muted">{{ __('member_dashboard.overview.start') }}</dt>
                                    <dd class="font-medium text-text">{{ optional($currentTerm->term_start)->format('Y-m-d') ?? '—' }}</dd>
                                </div>
                                <div class="flex items-center justify-between">
                                    <dt class="text-text-muted">{{ __('member_dashboard.overview.end') }}</dt>
                                    <dd class="font-medium text-text">
                                        @if ($currentTerm->is_lifetime)
                                            {{ __('member_dashboard.overview.lifetime') }}
                                        @else
                                            {{ optional($currentTerm->term_end)->format('Y-m-d') ?? __('member_dashboard.overview.no_end') }}
                                        @endif
                                    </dd>
                                </div>
                            </dl>
                        @else
                            <p class="mt-4 text-sm text-text-muted">{{ __('member_dashboard.overview.no_term') }}</p>
                        @endif
                    </section>
                </div>
            @else
                <section class="rounded-2xl border border-dashed border-brand-primary bg-white/60 p-8 text-center shadow-sm">
                    <h2 class="text-xl font-semibold text-text">{{ __('member_dashboard.overview.no_membership_title') }}</h2>
                    <p class="mt-3 text-sm text-text-muted">{{ __('member_dashboard.overview.no_membership_body') }}</p>
                    <div class="mt-6 flex flex-wrap items-center justify-center gap-3">
                        <a href="{{ route('dashboard.profile.index') }}" class="btn-primary">{{ __('member_dashboard.overview.track_request') }}</a>
                    </div>
                </section>
            @endif
        </div>
    @endif

    {{-- ============================ PAYMENTS ============================ --}}
    @if ($tab === 'payments')
        <div class="space-y-6" wire:key="tab-payments">
            {{-- Outstanding-vs-paid roll-up (own invoices only). --}}
            <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
                    <p class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('member_dashboard.payments.outstanding_title') }}</p>
                    <p class="mt-2 text-2xl font-semibold {{ ($paymentsSummary['outstanding_count'] ?? 0) > 0 ? 'text-danger' : 'text-text' }}">
                        NPR {{ number_format($paymentsSummary['outstanding_total'] ?? 0, 2) }}
                    </p>
                    <p class="mt-1 text-xs text-text-muted">
                        {{ __('member_dashboard.payments.outstanding_count', ['count' => $paymentsSummary['outstanding_count'] ?? 0]) }}
                    </p>
                </div>
                <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
                    <p class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('member_dashboard.payments.paid_title') }}</p>
                    <p class="mt-2 text-2xl font-semibold text-success">{{ $paymentsSummary['paid_count'] ?? 0 }}</p>
                    <p class="mt-1 text-xs text-text-muted">{{ __('member_dashboard.payments.paid_hint') }}</p>
                </div>
            </section>

            {{-- Full ownership-scoped invoice list with per-invoice status badges
                 and Pay-now links. Reuses the existing component verbatim. --}}
            <section class="rounded-2xl border border-border bg-white p-4 shadow-sm md:p-6">
                <h2 class="mb-4 text-lg font-semibold text-text">{{ __('member_dashboard.payments.history_title') }}</h2>
                <livewire:user.invoices.index />
            </section>
        </div>
    @endif

    {{-- ============================ RENEWAL ============================ --}}
    @if ($tab === 'renewal')
        <div class="space-y-6" wire:key="tab-renewal">
            @php
                $r = $renewal ?? [];
                $daysUntilExpiry = $r['days_until_expiry'] ?? null;
                $daysUntilExpiry = $daysUntilExpiry !== null ? (int) $daysUntilExpiry : null;
                $preview = $r['preview'] ?? null;
                $pendingInvoice = $r['pending_invoice'] ?? null;
            @endphp

            @if (empty($r['has_member']) || empty($r['eligible']))
                {{-- Lifetime, no active term, or no membership: graceful info card. --}}
                <section class="rounded-2xl border border-border bg-white p-6 shadow-sm">
                    <h2 class="text-lg font-semibold text-text">{{ __('member_dashboard.renewal.title') }}</h2>
                    @if (! empty($r['is_lifetime']))
                        <div class="mt-4 flex items-start gap-3 rounded-xl border border-border bg-surface p-4">
                            <span class="mt-0.5 inline-flex h-8 w-8 flex-shrink-0 items-center justify-center rounded-full bg-success/10 text-success">
                                <i aria-hidden="true" class="ph ph-infinity text-[18px]"></i>
                            </span>
                            <div>
                                <p class="text-sm font-semibold text-text">{{ __('member_dashboard.renewal.lifetime_title') }}</p>
                                <p class="mt-1 text-sm text-text-muted">{{ __('member_dashboard.renewal.lifetime_body') }}</p>
                            </div>
                        </div>
                    @else
                        <p class="mt-4 text-sm text-text-muted">
                            {{ $r['reason'] ?? __('member_dashboard.renewal.not_eligible') }}
                        </p>
                    @endif
                </section>
            @else
                {{-- Eligible: term + days-until-expiry, then upcoming-if-invoiced. --}}
                <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
                        <p class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('member_dashboard.renewal.term_end_title') }}</p>
                        <p class="mt-2 text-2xl font-semibold text-text">{{ $r['current_term_end'] ?? '—' }}</p>
                        <p class="mt-1 text-xs text-text-muted">{{ __('member_dashboard.renewal.term_end_hint') }}</p>
                    </div>
                    <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
                        <p class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('member_dashboard.renewal.days_left_title') }}</p>
                        @if ($daysUntilExpiry === null)
                            <p class="mt-2 text-2xl font-semibold text-text">—</p>
                        @elseif ($daysUntilExpiry < 0)
                            <p class="mt-2 text-2xl font-semibold text-danger">{{ __('member_dashboard.renewal.expired') }}</p>
                            <p class="mt-1 text-xs text-text-muted">{{ __('member_dashboard.renewal.expired_days', ['count' => abs($daysUntilExpiry)]) }}</p>
                        @else
                            <p class="mt-2 text-2xl font-semibold {{ $daysUntilExpiry <= 30 ? 'text-danger' : 'text-text' }}">{{ $daysUntilExpiry }}</p>
                            <p class="mt-1 text-xs text-text-muted">{{ __('member_dashboard.renewal.days_left_hint') }}</p>
                        @endif
                    </div>
                </section>

                @if ($pendingInvoice)
                    {{-- "Upcoming if invoiced": a renewal invoice has been issued. --}}
                    <section class="rounded-2xl border border-brand-primary/40 bg-brand-primary/5 p-6 shadow-sm">
                        <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                            <div>
                                <h2 class="text-lg font-semibold text-text">{{ __('member_dashboard.renewal.upcoming_title') }}</h2>
                                <p class="mt-1 text-sm text-text-muted">{{ __('member_dashboard.renewal.upcoming_body') }}</p>
                                <dl class="mt-4 grid gap-2 text-sm sm:grid-cols-2">
                                    <div>
                                        <dt class="text-text-muted">{{ __('member_dashboard.renewal.invoice_amount') }}</dt>
                                        <dd class="font-semibold text-text">NPR {{ number_format((float) $pendingInvoice->amount_npr, 2) }}</dd>
                                    </div>
                                    <div>
                                        <dt class="text-text-muted">{{ __('member_dashboard.renewal.invoice_due') }}</dt>
                                        <dd class="font-semibold text-text">{{ optional($pendingInvoice->due_at)->format('Y-m-d') ?? __('member_dashboard.renewal.invoice_due_tbc') }}</dd>
                                    </div>
                                    <div>
                                        <dt class="text-text-muted">{{ __('member_dashboard.renewal.invoice_reference') }}</dt>
                                        <dd class="font-medium text-text">{{ $pendingInvoice->reference_no ?? '—' }}</dd>
                                    </div>
                                    <div>
                                        <dt class="text-text-muted">{{ __('member_dashboard.renewal.invoice_status') }}</dt>
                                        <dd>
                                            <span class="inline-flex rounded-full bg-amber-100 px-3 py-1 text-xs font-semibold text-amber-700">
                                                {{ __('payments.status.' . $pendingInvoice->status) }}
                                            </span>
                                        </dd>
                                    </div>
                                </dl>
                            </div>
                            <a href="{{ route('dashboard.payments.show', $pendingInvoice->id) }}" class="btn-primary whitespace-nowrap text-center">
                                {{ __('member_dashboard.renewal.pay_now') }}
                            </a>
                        </div>
                    </section>
                @else
                    {{-- Eligible but not yet invoiced: show next-renewal preview. --}}
                    <section class="rounded-2xl border border-border bg-white p-6 shadow-sm">
                        <h2 class="text-lg font-semibold text-text">{{ __('member_dashboard.renewal.next_title') }}</h2>
                        <p class="mt-1 text-sm text-text-muted">{{ __('member_dashboard.renewal.next_body') }}</p>
                        @if ($preview)
                            <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                                <div class="flex items-center justify-between">
                                    <dt class="text-text-muted">{{ __('member_dashboard.renewal.next_term_start') }}</dt>
                                    <dd class="font-medium text-text">{{ $preview['term_start'] ?? '—' }}</dd>
                                </div>
                                <div class="flex items-center justify-between">
                                    <dt class="text-text-muted">{{ __('member_dashboard.renewal.next_term_end') }}</dt>
                                    <dd class="font-medium text-text">{{ $preview['term_end'] ?? __('member_dashboard.overview.no_end') }}</dd>
                                </div>
                                <div class="flex items-center justify-between">
                                    <dt class="text-text-muted">{{ __('member_dashboard.renewal.next_amount') }}</dt>
                                    <dd class="font-semibold text-text">
                                        @if (! empty($preview['is_free']))
                                            {{ __('member_dashboard.renewal.free') }}
                                        @else
                                            NPR {{ number_format((float) ($preview['amount_npr'] ?? 0), 2) }}
                                        @endif
                                    </dd>
                                </div>
                            </dl>
                        @endif
                        <p class="mt-4 rounded-xl border border-border bg-surface px-4 py-3 text-xs text-text-muted">
                            {{ __('member_dashboard.renewal.not_invoiced_note') }}
                        </p>
                    </section>
                @endif
            @endif
        </div>
    @endif
</div>
