<div class="relative space-y-4">
    {{-- Loading overlay shown while the table refreshes (search / filter / paginate) --}}
    <div wire:loading.flex class="absolute inset-0 z-10 items-center justify-center bg-white/60">
        <svg class="h-5 w-5 animate-spin text-brand-primary" viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
        </svg>
    </div>

    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        <x-admin.mobile.search wire:model.live.debounce.300ms="search" placeholder="Search member or loan number" class="mb-3" />

        <div class="am-caption">{{ $installments->total() }} {{ \Illuminate\Support\Str::plural('item', $installments->total()) }}</div>

        @if ($installments->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($installments as $installment)
                    @php
                        $mToday = now()->startOfDay();
                        $mDueDate = $installment->due_date->copy()->startOfDay();
                        $mIsOverdue = $installment->status === \App\Models\LoanInstallment::STATUS_OVERDUE
                            || $mDueDate->lt($mToday);
                        $mDiff = (int) $mDueDate->diffInDays($mToday);
                        $mName = $installment->loan?->member?->user?->name ?? '—';
                        $mLoanNo = $installment->loan?->loan_number ?? '—';
                        $mAmount = 'NPR '.number_format($installment->remaining_amount, 2);
                        $mSub = trim($mLoanNo.' · '.$mAmount);
                        if ($mIsOverdue) {
                            $mVariant = 'danger';
                            $mLabel = 'Overdue '.$mDiff.'d';
                        } elseif ($mDiff === 0) {
                            $mVariant = 'warning';
                            $mLabel = 'Due today';
                        } else {
                            $mVariant = 'info';
                            $mLabel = 'In '.$mDiff.'d';
                        }
                    @endphp
                    <x-admin.mobile.list-row
                        :href="$installment->loan ? route('admin.loans.show', $installment->loan) : null"
                        :title="$mName"
                        :subtitle="$mSub"
                        :status="$mVariant"
                        :status-label="$mLabel" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-bell text-3xl"></i>
                    <p class="text-sm">No upcoming or overdue installments</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    {{-- DESKTOP (md+): header, search, table --}}
    <div class="hidden md:block border border-border bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
            <h1 class="text-base font-semibold text-text">Loan Due Reminders</h1>
        </div>

        <div class="border-t border-border"></div>

        <div class="admin-toolbar flex items-center gap-3 px-4 py-2">
            <input type="search" wire:model.live.debounce.300ms="search"
                   placeholder="Search member or loan number"
                   class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 md:w-64">
        </div>

        <div class="border-t border-border"></div>

        <div class="overflow-x-auto">
            <table class="admin-table--cards min-w-full divide-y divide-border text-sm">
                <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                    <tr>
                        <th class="px-4 py-3 text-left">Member</th>
                        <th class="px-4 py-3 text-left">Loan No.</th>
                        <th class="px-4 py-3 text-left">Due Date</th>
                        <th class="px-4 py-3 text-right">Remaining Amount</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($installments as $installment)
                        @php
                            $today = now()->startOfDay();
                            $dueDate = $installment->due_date->copy()->startOfDay();
                            $isOverdue = $installment->status === \App\Models\LoanInstallment::STATUS_OVERDUE
                                || $dueDate->lt($today);
                            $diff = (int) $dueDate->diffInDays($today);
                        @endphp
                        <tr class="{{ $isOverdue ? 'bg-status-danger/5 hover:bg-status-danger/10' : 'hover:bg-surface-alt' }}">
                            <td data-label="Member" class="px-4 py-3">
                                <p class="font-semibold">{{ $installment->loan?->member?->user?->name ?? '—' }}</p>
                                <p class="text-xs text-text-muted">{{ $installment->loan?->member?->user?->phone ?? '' }}</p>
                            </td>
                            <td data-label="Loan No." class="px-4 py-3 font-mono text-xs">{{ $installment->loan?->loan_number ?? '—' }}</td>
                            <td data-label="Due Date" class="px-4 py-3 {{ $isOverdue ? 'text-status-danger' : '' }}">{{ $installment->due_date->format('M d, Y') }}</td>
                            <td data-label="Remaining Amount" class="px-4 py-3 text-right font-semibold {{ $isOverdue ? 'text-status-danger' : '' }}">NPR {{ number_format($installment->remaining_amount, 2) }}</td>
                            <td data-label="Status" class="px-4 py-3">
                                @if ($isOverdue)
                                    <x-admin.status-badge status="overdue">Overdue {{ $diff }} day(s)</x-admin.status-badge>
                                @elseif ($diff === 0)
                                    <x-admin.status-badge status="due_today">Due today</x-admin.status-badge>
                                @else
                                    <x-admin.status-badge status="upcoming">Due in {{ $diff }} day(s)</x-admin.status-badge>
                                @endif
                            </td>
                            <td data-actions class="px-4 py-3 text-right">
                                @if ($installment->loan)
                                    <a href="{{ route('admin.loans.show', $installment->loan) }}"
                                       class="text-xs font-semibold text-brand-primary hover:underline">View Loan</a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <x-admin.empty-state icon="ph-bell" title="No upcoming or overdue installments" description="All installments are up to date." />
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
