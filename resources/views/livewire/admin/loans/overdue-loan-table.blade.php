<div class="space-y-4">
    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        <x-admin.mobile.search wire:model.live.debounce.300ms="search" :placeholder="__('loans.search_member_or_loan')" class="mb-3" />

        <div class="am-caption">{{ $installments->total() }} {{ \Illuminate\Support\Str::plural('item', $installments->total()) }}</div>

        @if ($installments->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($installments as $installment)
                    @php
                        $mName = $installment->loan?->member?->user?->name ?? '—';
                        $mLoanNo = $installment->loan?->loan_number ?? '—';
                        $mDays = (int) $installment->due_date->diffInDays(now());
                        $mAmount = __('loans.npr').' '.number_format($installment->remaining_amount, 2);
                        $mSub = trim($mLoanNo.' · '.$mAmount);
                    @endphp
                    <x-admin.mobile.list-row
                        :href="$installment->loan ? route('admin.loans.repay', $installment->loan) : null"
                        :title="$mName"
                        :subtitle="$mSub"
                        status="danger"
                        :status-label="$mDays.'d'" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-check-circle text-3xl"></i>
                    <p class="text-sm">{{ __('loans.no_overdue_installments') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    {{-- DESKTOP (md+): header, search, table --}}
    <div class="hidden md:block border border-border bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
            <h1 class="text-base font-semibold text-text">{{ __('loans.overdue_loans') }}</h1>
        </div>

        <div class="border-t border-border"></div>

        <div class="admin-toolbar flex items-center gap-3 px-4 py-2">
            <input type="search" wire:model.live.debounce.300ms="search"
                   placeholder="{{ __('loans.search_member_or_loan') }}"
                   class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 md:w-64">
        </div>

        <div class="border-t border-border"></div>

        <div wire:loading.delay class="flex items-center gap-2 py-2 text-xs text-text-muted">
            <i class="ph ph-circle-notch animate-spin"></i>
            {{ __('Loading…') }}
        </div>
        <div class="overflow-x-auto">
            <table class="admin-table--cards min-w-full divide-y divide-border text-sm">
                <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                    <tr>
                        <th class="px-4 py-3 text-left">{{ __('loans.col_member') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('loans.col_loan_no') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('loans.col_due_date') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('loans.col_due_amount') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('loans.col_days_overdue') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('loans.col_outstanding') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('loans.col_action') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($installments as $installment)
                        <tr class="bg-status-danger/5 hover:bg-status-danger/10">
                            <td data-label="{{ __('loans.col_member') }}" class="px-4 py-3">
                                <p class="font-semibold">{{ $installment->loan?->member?->user?->name ?? '—' }}</p>
                                <p class="text-xs text-text-muted">{{ $installment->loan?->member?->user?->phone ?? '' }}</p>
                            </td>
                            <td data-label="{{ __('loans.col_loan_no') }}" class="px-4 py-3 font-mono text-xs">{{ $installment->loan?->loan_number ?? '—' }}</td>
                            <td data-label="{{ __('loans.col_due_date') }}" class="px-4 py-3 text-status-danger">{{ $installment->due_date->format('M d, Y') }}</td>
                            <td data-label="{{ __('loans.col_due_amount') }}" class="px-4 py-3 text-right font-semibold text-status-danger">{{ __('loans.npr') }} {{ number_format($installment->remaining_amount, 2) }}</td>
                            <td data-label="{{ __('loans.col_days_overdue') }}" class="px-4 py-3 text-right font-bold text-status-danger">{{ (int) $installment->due_date->diffInDays(now()) }}</td>
                            <td data-label="{{ __('loans.col_outstanding') }}" class="px-4 py-3 text-right">{{ __('loans.npr') }} {{ number_format($installment->loan?->outstanding_balance ?? 0, 2) }}</td>
                            <td data-actions class="px-4 py-3 text-right">
                                @if ($installment->loan)
                                    <a href="{{ route('admin.loans.repay', $installment->loan) }}"
                                       class="text-xs font-semibold text-brand-primary hover:underline">{{ __('loans.record_payment') }}</a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7">
                                <x-admin.empty-state icon="ph-check-circle" :title="__('loans.no_overdue_installments')" description="All installments are paid on time." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($installments->hasPages())
        <div class="border-t border-border px-4 py-2">
            {{ $installments->links() }}
        </div>
    @endif
</div>
