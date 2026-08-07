<div class="space-y-6">
    {{-- MOBILE (md:hidden): house-style header + actions --}}
    <div class="md:hidden">
        <a href="{{ route('admin.loans.index') }}" class="am-eyebrow inline-flex items-center gap-0.5">
            {{ __('loans.active_loans') }}<i aria-hidden="true" class="ph ph-caret-right text-[12px] opacity-50"></i>
        </a>
        <h1 class="am-title">{{ $loan->loan_number }}</h1>
        <p class="mt-0.5 text-sm text-text-muted">{{ $loan->member?->user?->name ?? '—' }}</p>

        @if (!in_array($loan->status, ['completed', 'cancelled']))
            <div class="mt-3 flex flex-wrap gap-2">
                <a href="{{ route('admin.loans.repay', $loan) }}"
                   class="inline-flex items-center gap-1.5 bg-brand-primary px-3 py-1.5 text-xs font-semibold text-white hover:bg-brand-primary/90">
                    <i class="ph ph-currency-circle-dollar"></i>
                    {{ __('loans.record_payment') }}
                </a>
                <button wire:click="confirmCancel"
                        class="inline-flex items-center gap-1.5 border border-status-danger/40 px-3 py-1.5 text-xs font-semibold text-status-danger hover:bg-status-danger/5">
                    {{ __('loans.cancel_loan') }}
                </button>
            </div>
        @endif
    </div>

    {{-- DESKTOP (md+): header --}}
    <div class="hidden md:block border border-border bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
            <div class="flex items-center gap-3">
                <a href="{{ route('admin.loans.index') }}" class="text-text-muted hover:text-brand-primary">
                    <i class="ph ph-arrow-left text-lg"></i>
                </a>
                <div>
                    <h2 class="text-base font-semibold text-text">{{ $loan->loan_number }}</h2>
                    <p class="text-xs text-text-muted">{{ $loan->member?->user?->name ?? '—' }}</p>
                </div>
            </div>
            <div class="flex items-center gap-2">
                @if (!in_array($loan->status, ['completed', 'cancelled']))
                    <a href="{{ route('admin.loans.repay', $loan) }}"
                       class="inline-flex items-center gap-1.5 bg-brand-primary px-3 py-1.5 text-xs font-semibold text-white hover:bg-brand-primary/90">
                        <i class="ph ph-currency-circle-dollar"></i>
                        {{ __('loans.record_payment') }}
                    </a>
                    <button wire:click="confirmCancel"
                            class="inline-flex items-center gap-1.5 border border-status-danger/40 px-3 py-1.5 text-xs font-semibold text-status-danger hover:bg-status-danger/5">
                        {{ __('loans.cancel_loan') }}
                    </button>
                @endif
            </div>
        </div>
    </div>

    {{-- Cancel confirmation modal --}}
    @if ($showCancelModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50" role="dialog" aria-modal="true" aria-labelledby="loan-cancel-modal-title">
            <div class="w-full max-w-sm border border-border bg-white p-6 shadow-xl">
                <h3 id="loan-cancel-modal-title" class="text-base font-semibold text-text">{{ __('loans.cancel_loan_question') }}</h3>
                <p class="mt-2 text-sm text-text-muted">{{ __('loans.cancel_loan_warning') }}</p>
                <div class="mt-4 flex justify-end gap-3">
                    <button wire:click="$set('showCancelModal', false)" class="px-3 py-1.5 text-sm text-text-muted hover:text-text">{{ __('loans.no_keep_it') }}</button>
                    <button wire:click="cancelLoan" class="bg-status-danger px-3 py-1.5 text-sm font-semibold text-white hover:bg-status-danger/90">{{ __('loans.yes_cancel_loan') }}</button>
                </div>
            </div>
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        {{-- Main Content --}}
        <div class="lg:col-span-2 space-y-4">
            {{-- Repayment Schedule --}}
            <div class="border border-border bg-white shadow-sm">
                <div class="border-b border-border px-4 py-2.5">
                    <h2 class="text-sm font-semibold text-text">{{ __('loans.repayment_schedule') }}</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-border text-xs">
                        <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                            <tr>
                                <th class="px-3 py-2 text-left">{{ __('loans.col_number') }}</th>
                                <th class="px-3 py-2 text-left">{{ __('loans.col_due_date') }}</th>
                                <th class="px-3 py-2 text-right">{{ __('loans.col_installment') }}</th>
                                <th class="px-3 py-2 text-right">{{ __('loans.col_principal') }}</th>
                                <th class="px-3 py-2 text-right">{{ __('loans.col_interest') }}</th>
                                <th class="px-3 py-2 text-right">{{ __('loans.col_paid') }}</th>
                                <th class="px-3 py-2 text-right">{{ __('loans.col_remaining') }}</th>
                                <th class="px-3 py-2 text-left">{{ __('loans.col_status') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            @foreach ($loan->installments as $installment)
                                @php
                                    $rowColors = [
                                        'paid' => 'bg-status-success/5',
                                        'overdue' => 'bg-status-danger/5',
                                        'partially_paid' => 'bg-status-warning/5',
                                        'due' => 'bg-brand-primary/5',
                                    ];
                                    $statusColors = [
                                        'upcoming' => 'text-text-muted',
                                        'due' => 'text-brand-primary font-semibold',
                                        'partially_paid' => 'text-status-warning font-semibold',
                                        'paid' => 'text-status-success font-semibold',
                                        'overdue' => 'text-status-danger font-semibold',
                                    ];
                                    $rowColor = $rowColors[$installment->status] ?? '';
                                    $statusColor = $statusColors[$installment->status] ?? '';
                                @endphp
                                <tr class="{{ $rowColor }}">
                                    <td class="px-3 py-1.5">{{ $installment->installment_number }}</td>
                                    <td class="px-3 py-1.5">{{ $installment->due_date->format('M d, Y') }}</td>
                                    <td class="px-3 py-1.5 text-right">{{ number_format($installment->installment_amount, 2) }}</td>
                                    <td class="px-3 py-1.5 text-right">{{ number_format($installment->principal_amount, 2) }}</td>
                                    <td class="px-3 py-1.5 text-right text-status-warning">{{ number_format($installment->interest_amount, 2) }}</td>
                                    <td class="px-3 py-1.5 text-right text-status-success">{{ number_format($installment->paid_amount, 2) }}</td>
                                    <td class="px-3 py-1.5 text-right">{{ number_format($installment->remaining_amount, 2) }}</td>
                                    <td class="px-3 py-1.5 text-xs {{ $statusColor }}">{{ ucfirst(str_replace('_', ' ', $installment->status)) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- Payment History --}}
            <div class="border border-border bg-white shadow-sm">
                <div class="border-b border-border px-4 py-2.5">
                    <h2 class="text-sm font-semibold text-text">{{ __('loans.payment_history') }}</h2>
                </div>
                @if ($loan->payments->isEmpty())
                    <p class="px-4 py-4 text-sm text-text-muted">{{ __('loans.no_repayments_yet') }}</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-border text-sm">
                            <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                                <tr>
                                    <th class="px-4 py-2 text-left">{{ __('loans.col_date') }}</th>
                                    <th class="px-4 py-2 text-right">{{ __('loans.col_amount') }}</th>
                                    <th class="px-4 py-2 text-left">{{ __('loans.col_method') }}</th>
                                    <th class="px-4 py-2 text-left">{{ __('loans.col_receipt') }}</th>
                                    <th class="px-4 py-2 text-left">{{ __('loans.col_recorded_by') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border">
                                @foreach ($loan->payments as $payment)
                                    <tr class="hover:bg-surface-alt/50">
                                        <td class="px-4 py-2">{{ $payment->payment_date->format('M d, Y') }}</td>
                                        <td class="px-4 py-2 text-right font-semibold text-status-success">{{ __('loans.npr') }} {{ number_format($payment->amount, 2) }}</td>
                                        <td class="px-4 py-2 capitalize">{{ str_replace('_', ' ', $payment->payment_method) }}</td>
                                        <td class="px-4 py-2 text-xs text-text-muted">{{ $payment->receipt_number ?: '—' }}</td>
                                        <td class="px-4 py-2 text-xs text-text-muted">{{ $payment->recordedByAdmin?->name ?? '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>

        {{-- Sidebar --}}
        <div class="space-y-4">
            {{-- Loan Summary --}}
            <div class="border border-border bg-white shadow-sm p-4 space-y-3">
                <h2 class="text-sm font-semibold text-text">{{ __('loans.loan_summary') }}</h2>
                @php
                    $statusColors = [
                        'active' => 'text-brand-primary bg-brand-primary/10',
                        'overdue' => 'text-status-danger bg-status-danger/10',
                        'completed' => 'text-status-success bg-status-success/10',
                        'cancelled' => 'text-text-muted bg-surface-alt',
                        'draft' => 'text-status-warning bg-status-warning/10',
                    ];
                @endphp
                <span class="inline-block rounded px-2 py-0.5 text-xs font-semibold uppercase {{ $statusColors[$loan->status] ?? '' }}">
                    {{ ucfirst($loan->status) }}
                </span>
                <div class="space-y-2 text-sm">
                    <div class="flex justify-between">
                        <span class="text-text-muted">{{ __('loans.col_principal') }}</span>
                        <span class="font-semibold">{{ __('loans.npr') }} {{ number_format($loan->principal_amount, 2) }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-text-muted">{{ __('loans.interest_rate') }}</span>
                        <span>{{ __('loans.interest_rate_per_year', ['rate' => $loan->annual_interest_rate]) }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-text-muted">{{ __('loans.duration') }}</span>
                        <span>{{ __('loans.duration_value', ['months' => $loan->duration_months]) }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-text-muted">{{ __('loans.installment') }}</span>
                        <span class="font-semibold">{{ __('loans.npr') }} {{ number_format($loan->installment_amount, 2) }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-text-muted">{{ __('loans.total_payable') }}</span>
                        <span>{{ __('loans.npr') }} {{ number_format($loan->total_payable_amount, 2) }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-text-muted">{{ __('loans.total_paid') }}</span>
                        <span class="font-semibold text-status-success">{{ __('loans.npr') }} {{ number_format($loan->total_paid_amount, 2) }}</span>
                    </div>
                    <div class="flex justify-between border-t border-border pt-2">
                        <span class="text-text-muted font-semibold">{{ __('loans.outstanding') }}</span>
                        <span class="font-bold text-brand-primary">{{ __('loans.npr') }} {{ number_format($loan->outstanding_balance, 2) }}</span>
                    </div>
                </div>
            </div>

            {{-- Member Info --}}
            <div class="border border-border bg-white shadow-sm p-4 space-y-2">
                <h2 class="text-sm font-semibold text-text">{{ __('loans.member') }}</h2>
                <p class="text-sm">{{ $loan->member?->user?->name ?? '—' }}</p>
                <p class="text-xs text-text-muted">{{ $loan->member?->member_code ?? '' }}</p>
                <p class="text-xs text-text-muted">{{ $loan->member?->user?->email ?? '' }}</p>
                <p class="text-xs text-text-muted">{{ $loan->member?->user?->phone ?? '' }}</p>
            </div>

            {{-- Loan Dates --}}
            <div class="border border-border bg-white shadow-sm p-4 space-y-2">
                <h2 class="text-sm font-semibold text-text">{{ __('loans.dates') }}</h2>
                <div class="space-y-1 text-sm">
                    <div class="flex justify-between">
                        <span class="text-text-muted">{{ __('loans.disbursement') }}</span>
                        <span>{{ $loan->disbursement_date->format('M d, Y') }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-text-muted">{{ __('loans.first_due') }}</span>
                        <span>{{ $loan->first_due_date->format('M d, Y') }}</span>
                    </div>
                    @if ($loan->last_due_date)
                        <div class="flex justify-between">
                            <span class="text-text-muted">{{ __('loans.last_due') }}</span>
                            <span>{{ $loan->last_due_date->format('M d, Y') }}</span>
                        </div>
                    @endif
                    @if ($loan->completed_at)
                        <div class="flex justify-between">
                            <span class="text-text-muted">{{ __('loans.completed') }}</span>
                            <span class="text-status-success">{{ $loan->completed_at->format('M d, Y') }}</span>
                        </div>
                    @endif
                </div>
            </div>

            @if ($loan->purpose || $loan->notes)
                <div class="border border-border bg-white shadow-sm p-4 space-y-2">
                    @if ($loan->purpose)
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('loans.purpose') }}</p>
                            <p class="mt-1 text-sm">{{ $loan->purpose }}</p>
                        </div>
                    @endif
                    @if ($loan->notes)
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('loans.notes') }}</p>
                            <p class="mt-1 text-sm text-text-muted">{{ $loan->notes }}</p>
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </div>
</div>
