<div class="space-y-4">
    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        <x-admin.mobile.search wire:model.live.debounce.300ms="search" :placeholder="__('loans.search_member_or_loan')" class="mb-3" />

        <div class="am-caption">{{ $loans->total() }} {{ \Illuminate\Support\Str::plural('item', $loans->total()) }}</div>

        @if ($loans->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($loans as $loan)
                    @php
                        $mName = $loan->member?->user?->name ?? '—';
                        $mPrincipal = __('loans.npr').' '.number_format($loan->principal_amount, 2);
                        $mSub = trim($loan->loan_number.' · '.$mPrincipal);
                    @endphp
                    <x-admin.mobile.list-row
                        :href="route('admin.loans.show', $loan)"
                        :title="$mName"
                        :subtitle="$mSub"
                        :status="$loan->status === 'completed' ? 'success' : 'muted'"
                        :status-label="$loan->status === 'completed' ? __('loans.status_completed') : __('loans.status_cancelled')" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-clock-counter-clockwise text-3xl"></i>
                    <p class="text-sm">{{ __('loans.no_loan_history') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    {{-- DESKTOP (md+): header, filters, table --}}
    <div class="hidden md:block border border-border bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
            <h1 class="text-base font-semibold text-text">{{ __('loans.loan_history') }}</h1>
        </div>

        <div class="border-t border-border"></div>

        <div class="admin-toolbar flex flex-wrap items-center gap-3 px-4 py-2">
            <input type="search" wire:model.live.debounce.300ms="search"
                   placeholder="{{ __('loans.search_member_or_loan') }}"
                   class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 md:w-64">
            <x-admin.select wire:model.live="status"
                    class="border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                <option value="">{{ __('loans.completed_and_cancelled') }}</option>
                <option value="completed">{{ __('loans.status_completed') }}</option>
                <option value="cancelled">{{ __('loans.status_cancelled') }}</option>
            </x-admin.select>
            @if ($search || $status)
                <button wire:click="clearFilters" class="text-xs font-semibold text-brand-primary hover:underline">{{ __('loans.clear') }}</button>
            @endif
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
                        <th class="px-4 py-3 text-left">{{ __('loans.col_loan_no') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('loans.col_member') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('loans.col_principal') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('loans.col_total_paid') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('loans.col_disbursed') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('loans.col_status') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('loans.col_action') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($loans as $loan)
                        <tr class="hover:bg-surface-alt/50">
                            <td data-label="{{ __('loans.col_loan_no') }}" class="px-4 py-3 font-mono text-xs">{{ $loan->loan_number }}</td>
                            <td data-label="{{ __('loans.col_member') }}" class="px-4 py-3">{{ $loan->member?->user?->name ?? '—' }}</td>
                            <td data-label="{{ __('loans.col_principal') }}" class="px-4 py-3 text-right">{{ __('loans.npr') }} {{ number_format($loan->principal_amount, 2) }}</td>
                            <td data-label="{{ __('loans.col_total_paid') }}" class="px-4 py-3 text-right text-status-success font-semibold">{{ __('loans.npr') }} {{ number_format($loan->total_paid_amount, 2) }}</td>
                            <td data-label="{{ __('loans.col_disbursed') }}" class="px-4 py-3">{{ $loan->disbursement_date->format('M d, Y') }}</td>
                            <td data-label="{{ __('loans.col_status') }}" class="px-4 py-3">
                                @if ($loan->status === 'completed')
                                    <span class="inline-block rounded px-2 py-0.5 text-xs font-semibold uppercase text-status-success bg-status-success/10">{{ __('loans.status_completed') }}</span>
                                @else
                                    <span class="inline-block rounded px-2 py-0.5 text-xs font-semibold uppercase text-text-muted bg-surface-alt">{{ __('loans.status_cancelled') }}</span>
                                @endif
                            </td>
                            <td data-actions class="px-4 py-3 text-right">
                                <a href="{{ route('admin.loans.show', $loan) }}" class="text-xs font-semibold text-brand-primary hover:underline">{{ __('loans.view') }}</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7">
                                <x-admin.empty-state icon="ph-clock-counter-clockwise" :title="__('loans.no_loan_history')" description="No closed loans yet." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($loans->hasPages())
        <div class="border-t border-border px-4 py-2">
            {{ $loans->links() }}
        </div>
    @endif
</div>
