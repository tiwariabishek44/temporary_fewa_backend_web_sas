<div class="space-y-6">
    {{-- MOBILE (md:hidden): house-style header --}}
    <x-admin.mobile.header
        :title="__('nav.admin.loans_dashboard')"
        :eyebrow="__('nav.bottom.home')"
        :eyebrow-href="route('admin.dashboard')" />

    <x-admin.mobile.fab :href="route('admin.loans.create')" icon="plus" :label="__('loans.add_loan')" class="md:hidden" />

    {{-- DESKTOP (md+): header --}}
    <div class="hidden md:block border border-border bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
            <h1 class="text-base font-semibold text-text">{{ __('nav.admin.loans_dashboard') }}</h1>
            <a href="{{ route('admin.loans.create') }}"
               class="inline-flex items-center gap-1.5 bg-brand-primary px-3 py-1.5 text-xs font-semibold text-white hover:bg-brand-primary/90">
                <i class="ph ph-plus"></i>
                {{ __('loans.add_loan') }}
            </a>
        </div>
    </div>

    {{-- Stats Cards --}}
    <div class="grid grid-cols-2 gap-4 md:grid-cols-4">
        <div class="border border-border bg-white p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('loans.active_loans') }}</p>
            <p class="mt-1 text-2xl font-bold text-text">{{ number_format($stats['active_count']) }}</p>
        </div>
        <div class="border border-border bg-white p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('loans.overdue_loans_stat') }}</p>
            <p class="mt-1 text-2xl font-bold text-status-danger">{{ number_format($stats['overdue_count']) }}</p>
        </div>
        <div class="border border-border bg-white p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('loans.status_completed') }}</p>
            <p class="mt-1 text-2xl font-bold text-status-success">{{ number_format($stats['completed_count']) }}</p>
        </div>
        <div class="border border-border bg-white p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('loans.total_disbursed') }}</p>
            <p class="mt-1 text-lg font-bold text-text">{{ __('loans.npr') }} {{ number_format($stats['total_disbursed'], 2) }}</p>
        </div>
        <div class="border border-border bg-white p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('loans.total_outstanding') }}</p>
            <p class="mt-1 text-lg font-bold text-text">{{ __('loans.npr') }} {{ number_format($stats['total_outstanding'], 2) }}</p>
        </div>
        <div class="border border-border bg-white p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('loans.collected_this_month') }}</p>
            <p class="mt-1 text-lg font-bold text-brand-primary">{{ __('loans.npr') }} {{ number_format($stats['collected_this_month'], 2) }}</p>
        </div>
        <div class="border border-border bg-white p-4 shadow-sm col-span-2">
            <p class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('loans.due_this_week') }}</p>
            <p class="mt-1 text-lg font-bold text-status-warning">{{ __('loans.npr') }} {{ number_format($stats['due_this_week'], 2) }}</p>
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        {{-- Upcoming Installments --}}
        <div class="border border-border bg-white shadow-sm">
            <div class="border-b border-border px-4 py-2.5">
                <h2 class="text-sm font-semibold text-text">{{ __('loans.upcoming_installments') }}</h2>
            </div>
            <div class="divide-y divide-border">
                @forelse ($upcomingInstallments as $installment)
                    <div class="flex items-center justify-between px-4 py-2.5 text-sm">
                        <div>
                            <p class="font-semibold text-text">{{ $installment->loan?->member?->user?->name ?? '—' }}</p>
                            <p class="text-xs text-text-muted">{{ $installment->loan?->loan_number }} · Due {{ $installment->due_date->format('M d, Y') }}</p>
                        </div>
                        <span class="font-semibold text-brand-primary">{{ __('loans.npr') }} {{ number_format($installment->remaining_amount, 2) }}</span>
                    </div>
                @empty
                    <p class="px-4 py-4 text-sm text-text-muted">{{ __('loans.no_upcoming_installments') }}</p>
                @endforelse
            </div>
        </div>

        {{-- Recent Payments --}}
        <div class="border border-border bg-white shadow-sm">
            <div class="border-b border-border px-4 py-2.5">
                <h2 class="text-sm font-semibold text-text">{{ __('loans.recent_payments') }}</h2>
            </div>
            <div class="divide-y divide-border">
                @forelse ($recentPayments as $payment)
                    <div class="flex items-center justify-between px-4 py-2.5 text-sm">
                        <div>
                            <p class="font-semibold text-text">{{ $payment->member?->user?->name ?? '—' }}</p>
                            <p class="text-xs text-text-muted">{{ $payment->loan?->loan_number }} · {{ $payment->payment_date->format('M d, Y') }}</p>
                        </div>
                        <span class="font-semibold text-status-success">{{ __('loans.npr') }} {{ number_format($payment->amount, 2) }}</span>
                    </div>
                @empty
                    <p class="px-4 py-4 text-sm text-text-muted">{{ __('loans.no_payments_yet') }}</p>
                @endforelse
            </div>
        </div>

        {{-- Overdue Members --}}
        <div class="border border-border bg-white shadow-sm lg:col-span-2">
            <div class="flex items-center justify-between border-b border-border px-4 py-2.5">
                <h2 class="text-sm font-semibold text-text">{{ __('loans.overdue_loans') }}</h2>
                <a href="{{ route('admin.loans.overdue') }}" class="text-xs font-semibold text-brand-primary hover:underline">{{ __('loans.view_all') }}</a>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-border text-sm">
                    <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                        <tr>
                            <th class="px-4 py-2 text-left">{{ __('loans.col_member') }}</th>
                            <th class="px-4 py-2 text-left">{{ __('loans.col_loan_no') }}</th>
                            <th class="px-4 py-2 text-right">{{ __('loans.col_outstanding') }}</th>
                            <th class="px-4 py-2 text-right">{{ __('loans.col_action') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        @forelse ($overdueLoans as $loan)
                            <tr class="hover:bg-surface-alt/50">
                                <td class="px-4 py-2">{{ $loan->member?->user?->name ?? '—' }}</td>
                                <td class="px-4 py-2 font-mono text-xs">{{ $loan->loan_number }}</td>
                                <td class="px-4 py-2 text-right font-semibold text-status-danger">{{ __('loans.npr') }} {{ number_format($loan->outstanding_balance, 2) }}</td>
                                <td class="px-4 py-2 text-right">
                                    <a href="{{ route('admin.loans.show', $loan) }}" class="text-xs font-semibold text-brand-primary hover:underline">{{ __('loans.view') }}</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-4 py-4 text-center text-text-muted">{{ __('loans.no_overdue_loans') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
