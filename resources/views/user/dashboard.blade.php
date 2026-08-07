@extends('layouts.dashboard')

@section('title', __('Member Dashboard'))

@section('content')
    @php
        $showDownloadsLink = \App\Support\Settings\Settings::get('features.dashboard.show_downloads', false);
        $showNotifications = \App\Support\Settings\Settings::get('features.dashboard.show_notifications', true);
        $documentsTotal = $documentsSummary['total'] ?? 0;
        $documentsPending = $documentsSummary['pending'] ?? 0;
        $documentsCompleted = max(0, $documentsTotal - $documentsPending);
        $documentsProgress = $documentsTotal > 0 ? (int) round(($documentsCompleted / $documentsTotal) * 100) : null;
        $nextInvoice = $pendingInvoices->first();
    @endphp
    <div class="space-y-6">
        <div class="rounded-2xl border border-border bg-white p-6 shadow-sm">
            <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                <div>
                    <h1 class="font-display text-3xl font-semibold text-text">
                        {{ __('membership.dashboard.heading', ['name' => $user?->name ?? __('membership.dashboard.member_fallback')]) }}
                    </h1>
                    <p class="mt-2 text-sm text-text-muted">
                        {{ __('membership.dashboard.subtitle') }}
                    </p>
                </div>
                @if ($member)
                    <div class="flex flex-col items-start gap-1 md:items-end">
                        <span class="rounded-full bg-surface px-4 py-1 text-xs font-semibold uppercase tracking-wide text-brand-primary">
                            {{ $member->member_code ?? __('membership.dashboard.code_pending') }}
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

        {{-- Membership submission status + the registration details the member submitted --}}
        <livewire:user.membership.submission-summary />

        <section class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('membership.dashboard.metrics.documents_title') }}</p>
                <p class="mt-2 text-2xl font-semibold text-text">
                    @if ($documentsProgress !== null)
                        {{ $documentsProgress }}%
                    @else
                        {{ __('N/A') }}
                    @endif
                </p>
                <p class="mt-1 text-xs text-text-muted">
                    {{ __('membership.dashboard.metrics.documents_summary', ['completed' => $documentsCompleted, 'total' => $documentsTotal]) }}
                </p>
                <a href="{{ route('dashboard.documents.index') }}" class="mt-4 inline-flex items-center text-xs font-semibold text-brand-primary hover:underline">
                    {{ __('membership.dashboard.metrics.documents_cta') }}
                </a>
            </div>

            <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('membership.dashboard.metrics.next_invoice_title') }}</p>
                @if ($nextInvoice)
                    <p class="mt-2 text-2xl font-semibold text-text">NPR {{ number_format((float) $nextInvoice->amount_npr, 0) }}</p>
                    <p class="mt-1 text-xs text-text-muted">{{ __('membership.dashboard.metrics.invoice_due', ['date' => optional($nextInvoice->due_at)->format('Y-m-d') ?? __('membership.dashboard.metrics.invoice_due_tbc')]) }}</p>
                    <a href="{{ route('dashboard.payments.show', $nextInvoice->id) }}" class="mt-4 inline-flex items-center text-xs font-semibold text-brand-primary hover:underline">
                        {{ __('membership.dashboard.metrics.invoice_cta') }}
                    </a>
                @else
                    <p class="mt-2 text-2xl font-semibold text-text">—</p>
                    <p class="mt-1 text-xs text-text-muted">{{ __('membership.dashboard.metrics.no_invoices') }}</p>
                @endif
            </div>

            <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('membership.dashboard.metrics.notifications_title') }}</p>
                <p class="mt-2 text-2xl font-semibold text-text">{{ $unreadNotifications }}</p>
                <p class="mt-1 text-xs text-text-muted">{{ __('membership.dashboard.metrics.notifications_description') }}</p>
                <a href="{{ route('dashboard.notifications.index') }}" class="mt-4 inline-flex items-center text-xs font-semibold text-brand-primary hover:underline">
                    {{ __('membership.dashboard.metrics.notifications_cta') }}
                </a>
            </div>

            <div class="rounded-2xl border border-border bg-white p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('membership.dashboard.metrics.support_title') }}</p>
                <p class="mt-2 text-sm text-text">
                    {{ __('membership.dashboard.metrics.ticket_count', ['count' => $openTicketCount]) }}
                </p>
                <p class="mt-1 text-sm text-text">{{ __('membership.dashboard.metrics.certificate_count', ['count' => $certificateCount]) }}</p>
                @if (($idCardCount ?? 0) > 0)
                    <p class="mt-1 text-sm text-text">{{ __('ID Cards: :count', ['count' => $idCardCount]) }}</p>
                @endif
                <div class="mt-4 flex flex-wrap gap-2 text-xs font-semibold">
                    <a href="{{ route('dashboard.tickets.index') }}" class="text-brand-primary hover:underline">{{ __('membership.dashboard.metrics.tickets_cta') }}</a>
                    <a href="{{ route('dashboard.downloads.index') }}" class="text-brand-primary hover:underline">{{ __('membership.dashboard.metrics.downloads_cta') }}</a>
                </div>
            </div>
        </section>

        <section class="rounded-2xl border border-border bg-white p-6 shadow-sm">
            <h2 class="text-lg font-semibold text-text">{{ __('membership.dashboard.quick_actions.title') }}</h2>
            <p class="mt-1 text-sm text-text-muted">
                {{ __('membership.dashboard.quick_actions.subtitle') }}
            </p>
            <div class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                <a href="{{ route('membership.request.show') }}" class="group flex items-center justify-between rounded-xl border border-border bg-surface px-4 py-3 transition hover:border-brand-primary/60 hover:bg-surface-2">
                    <div>
                        <p class="text-sm font-semibold text-text">{{ __('membership.dashboard.quick_actions.membership.label') }}</p>
                        <p class="text-xs text-text-muted">{{ __('membership.dashboard.quick_actions.membership.hint') }}</p>
                    </div>
                    <x-icon name="nav-user-membership" class="text-brand-primary transition group-hover:text-brand-primary/80" />
                </a>
                <a href="{{ route('dashboard.documents.index') }}" class="group flex items-center justify-between rounded-xl border border-border bg-surface px-4 py-3 transition hover:border-brand-primary/60 hover:bg-surface-2">
                    <div>
                        <p class="text-sm font-semibold text-text">{{ __('membership.dashboard.quick_actions.documents.label') }}</p>
                        <p class="text-xs text-text-muted">{{ __('membership.dashboard.quick_actions.documents.hint') }}</p>
                    </div>
                    <x-icon name="nav-user-documents" class="text-brand-primary transition group-hover:text-brand-primary/80" />
                </a>
                <a href="{{ route('dashboard.invoices.index') }}" class="group flex items-center justify-between rounded-xl border border-border bg-surface px-4 py-3 transition hover:border-brand-primary/60 hover:bg-surface-2">
                    <div>
                        <p class="text-sm font-semibold text-text">{{ __('membership.dashboard.quick_actions.billing.label') }}</p>
                        <p class="text-xs text-text-muted">{{ __('membership.dashboard.quick_actions.billing.hint') }}</p>
                    </div>
                    <x-icon name="nav-user-invoices" class="text-brand-primary transition group-hover:text-brand-primary/80" />
                </a>
                <a href="{{ route('dashboard.notifications.index') }}" class="group flex items-center justify-between rounded-xl border border-border bg-surface px-4 py-3 transition hover:border-brand-primary/60 hover:bg-surface-2">
                    <div>
                        <p class="text-sm font-semibold text-text">{{ __('membership.dashboard.quick_actions.notifications.label') }}</p>
                        <p class="text-xs text-text-muted">{{ __('membership.dashboard.quick_actions.notifications.hint') }}</p>
                    </div>
                    <x-icon name="nav-user-notifications" class="text-brand-primary transition group-hover:text-brand-primary/80" />
                </a>
                <a href="{{ route('dashboard.tickets.index') }}" class="group flex items-center justify-between rounded-xl border border-border bg-surface px-4 py-3 transition hover:border-brand-primary/60 hover:bg-surface-2">
                    <div>
                        <p class="text-sm font-semibold text-text">{{ __('membership.dashboard.quick_actions.tickets.label') }}</p>
                        <p class="text-xs text-text-muted">{{ __('membership.dashboard.quick_actions.tickets.hint') }}</p>
                    </div>
                    <x-icon name="nav-user-tickets" class="text-brand-primary transition group-hover:text-brand-primary/80" />
                </a>
                <a href="{{ route('dashboard.profile.index') }}" class="group flex items-center justify-between rounded-xl border border-border bg-surface px-4 py-3 transition hover:border-brand-primary/60 hover:bg-surface-2">
                    <div>
                        <p class="text-sm font-semibold text-text">{{ __('membership.dashboard.quick_actions.profile.label') }}</p>
                        <p class="text-xs text-text-muted">{{ __('membership.dashboard.quick_actions.profile.hint') }}</p>
                    </div>
                    <x-icon name="nav-user-profile" class="text-brand-primary transition group-hover:text-brand-primary/80" />
                </a>
                @if ($showDownloadsLink)
                    <a href="{{ route('dashboard.downloads.index') }}" class="group flex items-center justify-between rounded-xl border border-border bg-surface px-4 py-3 transition hover:border-brand-primary/60 hover:bg-surface-2">
                        <div>
                            <p class="text-sm font-semibold text-text">{{ __('membership.dashboard.quick_actions.downloads.label') }}</p>
                            <p class="text-xs text-text-muted">{{ __('membership.dashboard.quick_actions.downloads.hint') }}</p>
                        </div>
                        <x-icon name="nav-user-downloads" class="text-brand-primary transition group-hover:text-brand-primary/80" />
                    </a>
                @endif
            </div>
        </section>

        @if ($showNotifications)
            <section class="rounded-2xl border border-border bg-white p-6 shadow-sm">
                <h2 class="text-lg font-semibold text-text">{{ __('membership.dashboard.notifications.title') }}</h2>
                <p class="mt-1 text-sm text-text-muted">{{ __('membership.dashboard.notifications.subtitle') }}</p>
                <div class="mt-4">
                    <livewire:user.notifications.feed />
                </div>
            </section>
        @endif

        @if ($member)
            <div class="grid gap-6 md:grid-cols-2">
                <section class="rounded-2xl border border-border bg-white p-6 shadow-sm">
                    <h2 class="text-lg font-semibold text-text">
                        {{ __('membership.dashboard.membership_summary.title') }}
                    </h2>
                    <dl class="mt-4 space-y-3 text-sm">
                        <div class="flex items-center justify-between">
                            <dt class="text-text-muted">{{ __('membership.dashboard.membership_summary.member_code') }}</dt>
                            <dd class="font-medium text-text">
                                {{ $member->member_code ?? __('membership.dashboard.code_pending') }}
                            </dd>
                        </div>
                        <div class="flex items-center justify-between">
                            <dt class="text-text-muted">{{ __('membership.dashboard.membership_summary.type') }}</dt>
                            <dd class="font-medium text-text">
                                {{ $member->membershipType?->{'name_'.app()->getLocale()} ?? $member->membershipType?->name_en ?? __('membership.dashboard.type_unknown') }}
                            </dd>
                        </div>
                        <div class="flex items-center justify-between">
                            <dt class="text-text-muted">{{ __('membership.dashboard.membership_summary.documents') }}</dt>
                            <dd class="font-medium text-text">
                                @if ($member->hasMissingDocuments())
                                    <span class="inline-flex items-center rounded-full bg-danger/10 px-3 py-1 text-xs font-semibold text-danger">
                                        {{ __('membership.dashboard.documents_missing') }}
                                    </span>
                                @else
                                    <span class="inline-flex items-center rounded-full bg-success/10 px-3 py-1 text-xs font-semibold text-success">
                                        {{ __('membership.dashboard.documents_complete') }}
                                    </span>
                                @endif
                            </dd>
                        </div>
                        @if ($member->membershipType && (float) $member->membershipType->default_renewal_charge > 0)
                            <div class="flex items-center justify-between">
                                <dt class="text-text-muted">{{ __('membership.dashboard.membership_summary.plan') }}</dt>
                                <dd class="font-medium text-text">
                                    NPR {{ number_format((float) $member->membershipType->default_renewal_charge, 2) }}
                                    @if ($member->membershipType->period_months)
                                        / {{ $member->membershipType->period_months }}{{ __('membership.dashboard.membership_summary.months_suffix') }}
                                    @endif
                                </dd>
                            </div>
                        @endif
                        @if ($currentTerm && $currentTerm->term_end)
                            <div class="flex items-center justify-between">
                                <dt class="text-text-muted">{{ __('membership.dashboard.membership_summary.renewal_due') }}</dt>
                                <dd class="font-medium text-text">
                                    {{ $currentTerm->term_end?->format('Y-m-d') }}
                                </dd>
                            </div>
                        @endif
                    </dl>
                    <a href="{{ route('membership.request.show') }}" class="mt-6 inline-flex items-center gap-2 text-sm font-semibold text-brand-primary hover:underline">
                        <x-icon name="nav-user-membership" class="text-brand-primary" />
                        {{ __('membership.dashboard.view_request_link') }}
                    </a>
                </section>

                <section class="rounded-2xl border border-border bg-white p-6 shadow-sm">
                    <h2 class="text-lg font-semibold text-text">
                        {{ __('membership.dashboard.current_term.title') }}
                    </h2>
                    @if ($currentTerm)
                        <dl class="mt-4 space-y-3 text-sm">
                            <div class="flex items-center justify-between">
                                <dt class="text-text-muted">{{ __('membership.dashboard.current_term.status') }}</dt>
                                <dd class="font-medium text-text">
                                    {{ __('membership.status.' . $currentTerm->status) }}
                                </dd>
                            </div>
                            <div class="flex items-center justify-between">
                                <dt class="text-text-muted">{{ __('membership.dashboard.current_term.start') }}</dt>
                                <dd class="font-medium text-text">
                                    {{ optional($currentTerm->term_start)->format('Y-m-d') ?? '—' }}
                                </dd>
                            </div>
                            <div class="flex items-center justify-between">
                                <dt class="text-text-muted">{{ __('membership.dashboard.current_term.end') }}</dt>
                                <dd class="font-medium text-text">
                                    {{ optional($currentTerm->term_end)->format('Y-m-d') ?? __('membership.dashboard.current_term.no_end') }}
                                </dd>
                            </div>
                            <div class="flex items-center justify-between">
                                <dt class="text-text-muted">{{ __('membership.dashboard.current_term.invoices') }}</dt>
                                <dd class="font-medium text-text">
                                    {{ $currentTerm->invoices?->count() ?? 0 }}
                                </dd>
                            </div>
                            @if ($currentTerm->grace_expires_at)
                                <div class="flex items-center justify-between">
                                    <dt class="text-text-muted">{{ __('membership.dashboard.current_term.grace_expires') }}</dt>
                                    <dd class="font-medium text-text">
                                        {{ $currentTerm->grace_expires_at?->format('Y-m-d H:i') }}
                                    </dd>
                                </div>
                            @endif
                        </dl>
                    @else
                        <p class="mt-4 text-sm text-text-muted">
                            {{ __('membership.dashboard.current_term.empty') }}
                        </p>
                    @endif
                </section>
            </div>
        @else
            <section class="rounded-2xl border border-dashed border-brand-primary bg-white/60 p-8 text-center shadow-sm">
                <h2 class="text-2xl font-semibold text-text">
                    {{ __('membership.dashboard.no_membership.title') }}
                </h2>
                <p class="mt-3 text-sm text-text-muted">
                    {{ __('membership.dashboard.no_membership.description') }}
                </p>
                <div class="mt-6 flex flex-wrap items-center justify-center gap-3">
                    <a href="{{ route('membership.request.show') }}" class="btn-primary">
                        {{ __('membership.dashboard.no_membership.track_request') }}
                    </a>
                    <a href="{{ route('register.show') }}" class="btn-secondary">
                        {{ __('membership.dashboard.no_membership.start_registration') }}
                    </a>
                </div>

                @if ($latestRequest)
                    <div class="mt-8 rounded-xl border border-border bg-white p-6 text-left">
                        <h3 class="text-lg font-semibold text-text">
                            {{ __('membership.dashboard.no_membership.latest_request_title') }}
                        </h3>
                        <dl class="mt-3 space-y-2 text-sm">
                            <div class="flex items-center justify-between">
                                <dt class="text-text-muted">{{ __('membership.dashboard.membership_summary.type') }}</dt>
                                <dd class="font-medium text-text">
                                    {{ $latestRequest->membershipType?->{'name_'.app()->getLocale()} ?? $latestRequest->membershipType?->name_en ?? __('membership.dashboard.type_unknown') }}
                                </dd>
                            </div>
                            <div class="flex items-center justify-between">
                                <dt class="text-text-muted">{{ __('membership.dashboard.no_membership.request_status') }}</dt>
                                <dd class="font-medium text-text">
                                    {{ __('membership.status.' . $latestRequest->status) }}
                                </dd>
                            </div>
                            <div class="flex items-center justify-between">
                                <dt class="text-text-muted">{{ __('membership.dashboard.no_membership.payment_status') }}</dt>
                                <dd class="font-medium text-text">
                                    {{ __('membership.payment_status.' . $latestRequest->payment_status) }}
                                </dd>
                            </div>
                            <div class="flex items-center justify-between">
                                <dt class="text-text-muted">{{ __('membership.dashboard.no_membership.updated_at') }}</dt>
                                <dd class="font-medium text-text">
                                    {{ optional($latestRequest->updated_at)->format('Y-m-d H:i') ?? '—' }}
                                </dd>
                            </div>
                        </dl>
                    </div>
                @endif
            </section>
        @endif

        @if ($showNoticesWidget || $showNewsWidget)
            <div class="grid gap-6 md:grid-cols-2">
                @if ($showNoticesWidget)
                    @include('user.partials.notices-widget', ['notices' => $latestNotices])
                @endif
                @if ($showNewsWidget)
                    @include('user.partials.news-widget', ['news' => $latestNews])
                @endif
            </div>
        @endif

    </div>
@endsection
