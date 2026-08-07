<div class="space-y-4">
    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        <x-admin.mobile.search wire:model.live.debounce.300ms="search" :placeholder="__('loans.search_member_or_loan')" class="mb-3" />

        <div class="am-caption">{{ $loans->total() }} {{ \Illuminate\Support\Str::plural('item', $loans->total()) }}</div>

        @if ($loans->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($loans as $loan)
                    @php
                        $mVariant = match ($loan->status) {
                            'completed' => 'success',
                            'overdue' => 'danger',
                            'cancelled' => 'muted',
                            'draft' => 'warning',
                            default => 'info',
                        };
                        $mName = $loan->member?->user?->name ?? '—';
                        $mCode = $loan->member?->member_code;
                        $mSub = trim($loan->loan_number.($mCode ? ' · '.$mCode : ''));
                    @endphp
                    <x-admin.mobile.list-row
                        :href="route('admin.loans.show', $loan)"
                        :title="$mName"
                        :subtitle="$mSub"
                        :status="$mVariant"
                        :status-label="ucfirst($loan->status)" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-bank text-3xl"></i>
                    <p class="text-sm">{{ __('loans.no_loans_found') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    <x-admin.mobile.fab :href="route('admin.loans.create')" icon="plus" :label="__('loans.add_loan')" class="md:hidden" />

    {{-- DESKTOP (md+): header, filters, table --}}
    <div class="hidden md:block border border-border bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
            <h1 class="text-base font-semibold text-text">{{ __('loans.active_loans') }}</h1>
            <a href="{{ route('admin.loans.create') }}"
               class="inline-flex items-center gap-1.5 bg-brand-primary px-3 py-1.5 text-xs font-semibold text-white hover:bg-brand-primary/90">
                <i class="ph ph-plus"></i>
                {{ __('loans.add_loan') }}
            </a>
        </div>

        <div class="border-t border-border"></div>

        {{-- Filters --}}
        <div class="admin-toolbar flex flex-wrap items-end gap-3 px-4 py-2">
            <input type="search" wire:model.live.debounce.300ms="search"
                   placeholder="{{ __('loans.search_member_or_loan') }}"
                   class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 md:w-64">
            <x-admin.select wire:model.live="status"
                    class="border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                <option value="">{{ __('loans.all_statuses') }}</option>
                <option value="active">{{ __('loans.status_active') }}</option>
                <option value="overdue">{{ __('loans.status_overdue') }}</option>
                <option value="completed">{{ __('loans.status_completed') }}</option>
                <option value="cancelled">{{ __('loans.status_cancelled') }}</option>
            </x-admin.select>
            <input type="date" wire:model.live="from" placeholder="{{ __('loans.from') }}"
                   class="border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
            <input type="date" wire:model.live="to" placeholder="{{ __('loans.to') }}"
                   class="border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
            @if ($search || $status || $from || $to)
                <button wire:click="clearFilters" class="text-xs font-semibold text-brand-primary hover:underline">{{ __('loans.clear') }}</button>
            @endif
        </div>

        <div class="border-t border-border"></div>

        {{-- Table --}}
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
                        <th class="px-4 py-3 text-right">{{ __('loans.col_rate') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('loans.col_outstanding') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('loans.col_next_due') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('loans.col_status') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('loans.col_actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($loans as $loan)
                        @php
                            $next = $loan->nextInstallment();
                            $statusColors = [
                                'active' => 'text-brand-primary bg-brand-primary/10',
                                'overdue' => 'text-status-danger bg-status-danger/10',
                                'completed' => 'text-status-success bg-status-success/10',
                                'cancelled' => 'text-text-muted bg-surface-alt',
                                'draft' => 'text-status-warning bg-status-warning/10',
                            ];
                            $colorClass = $statusColors[$loan->status] ?? '';
                        @endphp
                        <tr class="hover:bg-surface-alt/50">
                            <td data-label="{{ __('loans.col_loan_no') }}" class="px-4 py-3 font-mono text-xs">{{ $loan->loan_number }}</td>
                            <td data-label="{{ __('loans.col_member') }}" class="px-4 py-3">
                                <p class="font-semibold text-text">{{ $loan->member?->user?->name ?? '—' }}</p>
                                <p class="text-xs text-text-muted">{{ $loan->member?->member_code ?? '' }}</p>
                            </td>
                            <td data-label="{{ __('loans.col_principal') }}" class="px-4 py-3 text-right">{{ __('loans.npr') }} {{ number_format($loan->principal_amount, 2) }}</td>
                            <td data-label="{{ __('loans.col_rate') }}" class="px-4 py-3 text-right">{{ $loan->annual_interest_rate }}%</td>
                            <td data-label="{{ __('loans.col_outstanding') }}" class="px-4 py-3 text-right font-semibold">{{ __('loans.npr') }} {{ number_format($loan->outstanding_balance, 2) }}</td>
                            <td data-label="{{ __('loans.col_next_due') }}" class="px-4 py-3 text-sm">
                                @if ($next)
                                    <p>{{ $next->due_date->format('M d, Y') }}</p>
                                    <p class="text-xs text-text-muted">{{ __('loans.npr') }} {{ number_format($next->remaining_amount, 2) }}</p>
                                @else
                                    <span class="text-text-muted">—</span>
                                @endif
                            </td>
                            <td data-label="{{ __('loans.col_status') }}" class="px-4 py-3">
                                <span class="inline-block rounded px-2 py-0.5 text-xs font-semibold uppercase {{ $colorClass }}">
                                    {{ ucfirst($loan->status) }}
                                </span>
                            </td>
                            <td data-actions class="px-4 py-3 text-right">
                                <div class="inline-flex gap-2">
                                    <a href="{{ route('admin.loans.show', $loan) }}" class="text-xs font-semibold text-brand-primary hover:underline">{{ __('loans.view') }}</a>
                                    @if (!in_array($loan->status, ['completed', 'cancelled']))
                                        <a href="{{ route('admin.loans.repay', $loan) }}" class="text-xs font-semibold text-status-success hover:underline">{{ __('loans.pay') }}</a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8">
                                <x-admin.empty-state icon="ph-bank" :title="__('loans.no_loans_found')" description="Try adjusting your search or create a new loan." />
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
