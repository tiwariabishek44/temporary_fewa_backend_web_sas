@extends('layouts.public')

@section('title', __('registration.submitted.heading'))

@php
    // Status resolved by RegisterSubmittedController. Defaults to the neutral
    // "received" state for a direct visit (no $submittedState passed).
    $state = $submittedState ?? 'received';

    // Per-state copy + accent. payment_review / awaiting_payment surface an
    // invoices CTA; received does not (nothing to pay).
    $stateMap = [
        'received' => [
            'badge' => __('registration.submitted.received.badge'),
            'body' => __('registration.submitted.received.body'),
            'tone' => 'success',
            'showInvoices' => false,
        ],
        'payment_review' => [
            'badge' => __('registration.submitted.payment_review.badge'),
            'body' => __('registration.submitted.payment_review.body'),
            'tone' => 'success',
            'showInvoices' => true,
        ],
        'awaiting_payment' => [
            'badge' => __('registration.submitted.awaiting_payment.badge'),
            'body' => __('registration.submitted.awaiting_payment.body'),
            'tone' => 'warning',
            'showInvoices' => true,
        ],
    ];
    $current = $stateMap[$state] ?? $stateMap['received'];

    // Tailwind tokens per tone (sharp, tenant design tokens — no dark:).
    $toneRing = $current['tone'] === 'warning' ? 'bg-status-warning/10' : 'bg-status-success/10';
    $toneRingInner = $current['tone'] === 'warning' ? 'bg-status-warning/15' : 'bg-status-success/15';
    $toneText = $current['tone'] === 'warning' ? 'text-status-warning' : 'text-status-success';
    $toneBadge = $current['tone'] === 'warning'
        ? 'bg-status-warning/10 text-status-warning'
        : 'bg-status-success/10 text-status-success';
@endphp

@section('content')
    <section class="bg-surface-alt px-4 py-16 sm:px-6 sm:py-20 lg:px-8">
        <div class="mx-auto max-w-xl">
            <div class="rounded-2xl border border-border bg-surface p-8 text-center shadow-sm sm:p-10">
                {{-- Status badge — concentric tone-tinted rings. Inline SVG (the
                     public layout has no Phosphor icon font): a check for the
                     received/under-review states, a clock for awaiting-payment. --}}
                <div class="mx-auto mb-6 flex h-20 w-20 items-center justify-center rounded-full {{ $toneRing }}">
                    <div class="flex h-14 w-14 items-center justify-center rounded-full {{ $toneRingInner }}">
                        @if ($current['tone'] === 'warning')
                            <svg class="h-8 w-8 {{ $toneText }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                <circle cx="12" cy="12" r="9" stroke-width="2"></circle>
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 7v5l3 2"></path>
                            </svg>
                        @else
                            <svg class="h-8 w-8 {{ $toneText }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"></path>
                            </svg>
                        @endif
                    </div>
                </div>

                <h1 class="text-2xl font-semibold tracking-tight text-text">{{ __('registration.submitted.heading') }}</h1>

                {{-- Status pill: the concrete review/payment state. --}}
                <div class="mt-4">
                    <span class="inline-flex items-center gap-1.5 rounded-full {{ $toneBadge }} px-3 py-1 text-xs font-semibold">
                        <span class="h-1.5 w-1.5 rounded-full bg-current" aria-hidden="true"></span>
                        {{ $current['badge'] }}
                    </span>
                </div>

                <p class="mx-auto mt-3 max-w-md text-sm leading-relaxed text-text-muted">{{ $current['body'] }}</p>

                <div class="mt-8 flex flex-col items-center gap-3 sm:flex-row sm:justify-center">
                    @if ($current['showInvoices'])
                        <a href="{{ route('dashboard.invoices.index') }}"
                           class="inline-flex h-11 w-full items-center justify-center rounded-lg border border-border bg-surface px-7 text-sm font-semibold text-text transition-colors duration-150 hover:border-brand-primary hover:text-brand-primary focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-primary/40 focus-visible:ring-offset-2 focus-visible:ring-offset-surface sm:w-auto">
                            {{ __('registration.submitted.view_invoices') }}
                        </a>
                    @endif
                    {{-- The applicant continues into the You shell, not route('dashboard') —
                         that name is a Route::redirect to /dashboard/profile, so it dropped a
                         brand-new member straight into the old portal's profile form. /you is
                         the member area this app actually leads with. --}}
                    <a href="{{ route('public.you') }}"
                       class="inline-flex h-11 w-full items-center justify-center rounded-lg bg-brand-primary px-7 text-sm font-semibold text-white transition-opacity duration-150 hover:opacity-90 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-primary/40 focus-visible:ring-offset-2 focus-visible:ring-offset-surface sm:w-auto">
                        {{ __('registration.submitted.go_to_you') }}
                    </a>
                </div>
            </div>
        </div>
    </section>
@endsection
