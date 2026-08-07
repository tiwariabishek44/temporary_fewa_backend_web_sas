<div class="space-y-6">
    {{-- MOBILE (md:hidden): house style header --}}
    <x-admin.mobile.header :title="__('billing.page_title')"
        :eyebrow="__('nav.bottom.home')" :eyebrow-href="route('admin.dashboard')" />

    <div class="hidden md:block">
        <h1 class="text-2xl font-bold text-text">{{ __('billing.page_title') }}</h1>
        <p class="mt-1 text-sm text-text-muted">{{ __('billing.page_subtitle') }}</p>
    </div>

    {{-- Current plan --}}
    @if ($activeSubscription)
        <div class="rounded-lg border border-border bg-white p-6 shadow-sm">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('billing.current_plan') }}</p>
                    <h2 class="mt-1 text-2xl font-bold text-text">{{ $activeSubscription->plan?->name ?? '—' }}</h2>
                    @if ($activeSubscription->plan?->description)
                        <p class="mt-1 text-sm text-text-muted">{{ $activeSubscription->plan->description }}</p>
                    @endif
                </div>
                <div class="text-right">
                    <p class="text-2xl font-bold text-brand-primary">
                        {{ $activeSubscription->plan?->currency ?? 'NPR' }}
                        {{ number_format($activeSubscription->plan?->priceFor($activeSubscription->billing_cycle) ?? 0, 2) }}
                    </p>
                    <p class="text-xs text-text-muted">
                        {{ $activeSubscription->billing_cycle === 'yearly' ? __('billing.per_year') : __('billing.per_month') }}
                    </p>
                </div>
            </div>

            <dl class="mt-6 grid grid-cols-2 gap-4 text-sm md:grid-cols-4">
                <div>
                    <dt class="text-xs uppercase tracking-wide text-text-muted">{{ __('billing.status') }}</dt>
                    <dd class="mt-1">
                        @if ($activeSubscription->status === 'trial')
                            <span class="inline-flex items-center rounded-full border border-status-warning/40 bg-status-warning/10 px-2 py-0.5 text-xs font-medium text-status-warning">
                                {{ __('billing.status_trial') }}
                            </span>
                        @else
                            <span class="inline-flex items-center rounded-full border border-status-success/40 bg-status-success/10 px-2 py-0.5 text-xs font-medium text-status-success">
                                {{ __('billing.status_active') }}
                            </span>
                        @endif
                    </dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-text-muted">{{ __('billing.billing_cycle') }}</dt>
                    <dd class="mt-1 text-text capitalize">{{ $activeSubscription->billing_cycle }}</dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-text-muted">{{ __('billing.period_start') }}</dt>
                    <dd class="mt-1 text-text">{{ $activeSubscription->current_period_start?->format('M d, Y') }}</dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-text-muted">{{ $activeSubscription->status === 'trial' ? __('billing.trial_ends') : __('billing.period_end') }}</dt>
                    <dd class="mt-1 text-text">{{ $activeSubscription->current_period_end?->format('M d, Y') }}</dd>
                </div>
            </dl>

            @if ($activeSubscription->plan)
                <div class="mt-6 grid gap-4 text-sm md:grid-cols-3">
                    <div class="rounded-md border border-border bg-surface-alt px-3 py-2">
                        <p class="text-xs uppercase text-text-muted">{{ __('billing.members') }}</p>
                        <p class="mt-1 font-semibold text-text">
                            {{ $activeSubscription->plan->max_members ? number_format($activeSubscription->plan->max_members) : __('billing.unlimited') }}
                        </p>
                    </div>
                    <div class="rounded-md border border-border bg-surface-alt px-3 py-2">
                        <p class="text-xs uppercase text-text-muted">{{ __('billing.storage') }}</p>
                        <p class="mt-1 font-semibold text-text">
                            {{ $activeSubscription->plan->max_storage_gb ? $activeSubscription->plan->max_storage_gb . ' GB' : __('billing.unlimited') }}
                        </p>
                    </div>
                    <div class="rounded-md border border-border bg-surface-alt px-3 py-2">
                        <p class="text-xs uppercase text-text-muted">{{ __('billing.sms_monthly') }}</p>
                        <p class="mt-1 font-semibold text-text">
                            {{ number_format($activeSubscription->plan->sms_quota_monthly) }}
                        </p>
                    </div>
                </div>
            @endif
        </div>
    @else
        <div class="rounded-lg border border-status-warning/40 bg-status-warning/10 p-6">
            <h2 class="text-lg font-semibold text-status-warning">{{ __('billing.no_subscription_title') }}</h2>
            <p class="mt-1 text-sm text-status-warning">
                {{ __('billing.no_subscription_body') }}
            </p>
        </div>
    @endif

    {{-- Invoice history --}}
    <div class="rounded-lg border border-border bg-white shadow-sm">
        <div class="border-b border-border px-6 py-4">
            <h2 class="text-lg font-semibold text-text">{{ __('billing.invoice_history') }}</h2>
            <p class="mt-1 text-xs text-text-muted">{{ __('billing.invoice_history_subtitle') }}</p>
        </div>
        <div class="relative overflow-x-auto">
            <div wire:loading.flex wire:target="gotoPage,nextPage,previousPage" class="absolute inset-0 z-10 items-center justify-center bg-white/60">
                <svg class="h-5 w-5 animate-spin text-brand-primary" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                </svg>
            </div>
            <table class="min-w-full divide-y divide-border text-sm">
                <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                    <tr>
                        <th class="px-6 py-3 text-left">{{ __('billing.col_invoice_number') }}</th>
                        <th class="px-6 py-3 text-left">{{ __('billing.col_period') }}</th>
                        <th class="px-6 py-3 text-right">{{ __('billing.col_total') }}</th>
                        <th class="px-6 py-3 text-left">{{ __('billing.col_issued') }}</th>
                        <th class="px-6 py-3 text-left">{{ __('billing.col_due') }}</th>
                        <th class="px-6 py-3 text-left">{{ __('billing.col_status') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($invoices as $inv)
                        @php
                            $statusClasses = [
                                'draft' => 'border-border bg-surface-alt text-text-muted',
                                'sent' => 'border-brand-primary/40 bg-brand-primary/10 text-brand-primary',
                                'paid' => 'border-status-success/40 bg-status-success/10 text-status-success',
                                'overdue' => 'border-status-danger/40 bg-status-danger/10 text-status-danger',
                                'void' => 'border-border bg-surface-alt text-text-muted line-through',
                            ];
                        @endphp
                        <tr>
                            <td class="px-6 py-3 font-mono text-xs text-text">{{ $inv->invoice_number }}</td>
                            <td class="px-6 py-3 text-xs text-text-muted">
                                {{ $inv->period_start?->format('M d') }} → {{ $inv->period_end?->format('M d, Y') }}
                            </td>
                            <td class="px-6 py-3 text-right font-medium text-text">
                                {{ $inv->currency }} {{ number_format((float) $inv->total, 2) }}
                            </td>
                            <td class="px-6 py-3 text-xs text-text-muted">{{ $inv->created_at->format('M d, Y') }}</td>
                            <td class="px-6 py-3 text-xs text-text-muted">{{ $inv->due_date?->format('M d, Y') ?? '—' }}</td>
                            <td class="px-6 py-3">
                                <span class="inline-flex items-center rounded-full border px-2 py-0.5 text-xs font-medium {{ $statusClasses[$inv->status] ?? '' }}">
                                    {{ ucfirst($inv->status) }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-12 text-center text-sm text-text-muted">
                                {{ __('billing.no_invoices') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($invoices->hasPages())
        <div class="border-t border-border px-6 py-3">
            {{ $invoices->links() }}
        </div>
    @endif

    <p class="text-xs text-text-muted">
        {{ __('billing.footer_note') }}
    </p>
</div>
