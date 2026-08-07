<div class="space-y-8">
    @php
        $locale = app()->getLocale();
        $translate = static function (?string $en, ?string $ne) use ($locale): string {
            return $locale === 'ne' ? ($ne ?: ($en ?: '')) : ($en ?: ($ne ?: ''));
        };
    @endphp

    {{-- MOBILE (md:hidden): house style header --}}
    <x-admin.mobile.header :title="__('Renewals')"
                           :eyebrow="__('nav.bottom.home')"
                           :eyebrow-href="route('admin.dashboard')" />

    <header class="flex items-center justify-between">
        <div></div>
        <div class="flex gap-3">
            <button wire:click="refresh" type="button"
                class="inline-flex items-center gap-2 bg-white px-4 py-2.5 text-sm font-semibold text-text shadow-sm ring-1 ring-inset ring-border transition hover:bg-surface-2">
                <i class="ph ph-arrow-clockwise text-lg"></i>
                {{ __('Refresh') }}
            </button>
            <button wire:click="triggerRenewalProcess" wire:loading.attr="disabled" type="button"
                class="inline-flex items-center gap-2 bg-brand-primary px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-primary/90 disabled:opacity-50">
                <i class="ph ph-play text-lg"></i>
                <span wire:loading.remove wire:target="triggerRenewalProcess">{{ __('Run Renewal Process') }}</span>
                <span wire:loading wire:target="triggerRenewalProcess">{{ __('Processing...') }}</span>
            </button>
        </div>
    </header>

    @if (session()->has('message'))
        <div class=" border px-4 py-3 {{ session('message_type') === 'success' ? 'border-status-success/30 bg-status-success/10 text-status-success' : 'border-status-danger/30 bg-status-danger/10 text-status-danger' }}">
            <p class="text-sm font-medium">{{ session('message') }}</p>
        </div>
    @endif

    <section class="grid grid-cols-1 gap-6 md:grid-cols-2 xl:grid-cols-4">
        <div class=" border border-border bg-white p-6 shadow-sm">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.24em] text-text-muted">{{ __('Upcoming Renewals') }}</p>
                    <p class="mt-3 text-3xl font-semibold text-text">{{ number_format($stats['upcoming_count'] ?? 0) }}</p>
                    <p class="mt-1 text-xs text-text-muted">{{ __('Next 30 days') }}</p>
                </div>
                <span class="flex h-12 w-12 items-center justify-center bg-brand-primary/10">
                    <i class="ph ph-calendar text-2xl text-brand-primary"></i>
                </span>
            </div>
        </div>

        <div class=" border border-border bg-white p-6 shadow-sm">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.24em] text-text-muted">{{ __('Overdue Renewals') }}</p>
                    <p class="mt-3 text-3xl font-semibold text-danger">{{ number_format($stats['overdue_count'] ?? 0) }}</p>
                    <p class="mt-1 text-xs text-text-muted">{{ __('Past expiry date') }}</p>
                </div>
                <span class="flex h-12 w-12 items-center justify-center bg-status-danger/10">
                    <i class="ph ph-warning text-2xl text-danger"></i>
                </span>
            </div>
        </div>

        <div class=" border border-border bg-white p-6 shadow-sm">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.24em] text-text-muted">{{ __('Pending Payments') }}</p>
                    <p class="mt-3 text-3xl font-semibold text-text">{{ number_format($stats['pending_payments_count'] ?? 0) }}</p>
                    <p class="mt-1 text-xs text-text-muted">{{ __('Unpaid invoices') }}</p>
                </div>
                <span class="flex h-12 w-12 items-center justify-center bg-status-warning/10">
                    <i class="ph ph-file-text text-2xl text-status-warning"></i>
                </span>
            </div>
        </div>

        <div class=" border border-border bg-white p-6 shadow-sm">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.24em] text-text-muted">{{ __('Revenue (30 Days)') }}</p>
                    <p class="mt-3 text-3xl font-semibold text-text">NPR {{ number_format($stats['renewal_revenue_30_days'] ?? 0, 2) }}</p>
                    <p class="mt-1 text-xs text-text-muted">{{ __('From renewals') }}</p>
                </div>
                <span class="flex h-12 w-12 items-center justify-center bg-status-success/10">
                    <i class="ph ph-currency-circle-dollar text-2xl text-status-success"></i>
                </span>
            </div>
        </div>
    </section>

    <section class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <div class="flex flex-col border border-border bg-white shadow-sm">
            <div class="border-b border-border px-6 py-4">
                <div class="flex items-center justify-between">
                    <h3 class="text-base font-semibold text-text">{{ __('Upcoming Renewals') }}</h3>
                    <span class=" bg-brand-primary/10 px-3 py-1 text-xs font-semibold uppercase tracking-widest text-brand-primary">
                        {{ count($upcomingRenewals) }} {{ __('Shown') }}
                    </span>
                </div>
            </div>
            <div class="flex-1 overflow-x-auto">
                <table class="min-w-full divide-y divide-border text-sm">
                    <thead class="bg-surface">
                        <tr>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-[0.2em] text-text-muted">
                                {{ __('Member') }}
                            </th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-[0.2em] text-text-muted">
                                {{ __('Expiry') }}
                            </th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-[0.2em] text-text-muted">
                                {{ __('Status') }}
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        @forelse ($upcomingRenewals as $renewal)
                            <tr class="hover:bg-surface-2/50">
                                <td class="px-6 py-4">
                                    <div class="flex flex-col">
                                        <span class="font-semibold text-text">{{ $renewal['member_name'] }}</span>
                                        <span class="text-xs text-text-muted">{{ $renewal['member_code'] ?? '—' }}</span>
                                        <span class="text-xs text-text-muted">
                                            {{ $translate($renewal['membership_type_name_en'] ?? null, $renewal['membership_type_name_ne'] ?? null) ?: '—' }}
                                        </span>
                                    </div>
                                </td>
                                <td class="px-6 py-4">
                                    <div class="flex flex-col">
                                        <span class="text-sm text-text">{{ $renewal['term_end'] }}</span>
                                        <span class="text-xs text-text-muted">
                                            {{ $renewal['days_until_expiry'] }} {{ __('days') }}
                                        </span>
                                    </div>
                                </td>
                                <td class="px-6 py-4">
                                    @if ($renewal['has_renewal_invoice'])
                                        <span class="inline-flex items-center gap-2 bg-status-success/10 px-3 py-1 text-xs font-semibold text-status-success">
                                            <i class="ph ph-check-circle"></i>
                                            {{ __('Invoice Issued') }}
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-2 bg-status-warning/10 px-3 py-1 text-xs font-semibold text-status-warning">
                                            <i class="ph ph-clock"></i>
                                            {{ __('Pending') }}
                                        </span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="px-6 py-8 text-center text-sm text-text-muted">
                                    {{ __('No upcoming renewals in the next 30 days.') }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="flex flex-col border border-border bg-white shadow-sm">
            <div class="border-b border-border px-6 py-4">
                <div class="flex items-center justify-between">
                    <h3 class="text-base font-semibold text-text">{{ __('Overdue Renewals') }}</h3>
                    <span class=" bg-danger/10 px-3 py-1 text-xs font-semibold uppercase tracking-widest text-danger">
                        {{ count($overdueRenewals) }} {{ __('Shown') }}
                    </span>
                </div>
            </div>
            <div class="flex-1 overflow-x-auto">
                <table class="min-w-full divide-y divide-border text-sm">
                    <thead class="bg-surface">
                        <tr>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-[0.2em] text-text-muted">
                                {{ __('Member') }}
                            </th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-[0.2em] text-text-muted">
                                {{ __('Overdue') }}
                            </th>
                            <th scope="col" class="px-6 py-3 text-right text-xs font-semibold uppercase tracking-[0.2em] text-text-muted">
                                {{ __('Amount') }}
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        @forelse ($overdueRenewals as $renewal)
                            <tr class="hover:bg-surface-2/50">
                                <td class="px-6 py-4">
                                    <div class="flex flex-col">
                                        <span class="font-semibold text-text">{{ $renewal['member_name'] }}</span>
                                        <span class="text-xs text-text-muted">{{ $renewal['member_code'] ?? '—' }}</span>
                                        <span class="text-xs text-text-muted">
                                            {{ $translate($renewal['membership_type_name_en'] ?? null, $renewal['membership_type_name_ne'] ?? null) ?: '—' }}
                                        </span>
                                    </div>
                                </td>
                                <td class="px-6 py-4">
                                    <div class="flex flex-col">
                                        <span class="text-sm text-danger">{{ $renewal['term_end'] }}</span>
                                        <span class="text-xs text-text-muted">
                                            {{ $renewal['days_overdue'] }} {{ __('days ago') }}
                                        </span>
                                    </div>
                                </td>
                                <td class="px-6 py-4 text-right">
                                    <span class="font-semibold text-text">
                                        NPR {{ number_format((float) ($renewal['renewal_invoice_amount'] ?? 0), 2) }}
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="px-6 py-8 text-center text-sm text-text-muted">
                                    {{ __('No overdue renewals.') }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    <section class=" border border-border bg-white p-6 shadow-sm">
        <h3 class="text-base font-semibold text-text">{{ __('Renewal Automation') }}</h3>
        <p class="mt-2 text-sm text-text-muted">
            {{ __('The renewal process runs automatically every day at 00:05 AM. It performs the following tasks:') }}
        </p>
        <ul class="mt-4 space-y-2 text-sm text-text-muted">
            <li class="flex items-start gap-2">
                <i class="ph ph-check-circle mt-0.5 text-status-success"></i>
                <span>{{ __('Generates renewal invoices for memberships expiring in 30 days') }}</span>
            </li>
            <li class="flex items-start gap-2">
                <i class="ph ph-check-circle mt-0.5 text-status-success"></i>
                <span>{{ __('Sends renewal reminders at D-14, D-3, and D-0') }}</span>
            </li>
            <li class="flex items-start gap-2">
                <i class="ph ph-check-circle mt-0.5 text-status-success"></i>
                <span>{{ __('Marks expired membership terms as expired') }}</span>
            </li>
        </ul>
        <div class="mt-6">
            <p class="text-xs text-text-muted">
                {{ __('You can manually trigger the renewal process using the "Run Renewal Process" button above for testing purposes.') }}
            </p>
        </div>
    </section>
</div>
