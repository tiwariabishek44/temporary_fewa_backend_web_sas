<div class="space-y-6">
    {{-- MOBILE (md:hidden): house style --}}
    <x-admin.mobile.header :title="__('loans.record_payment')" :eyebrow="__('nav.bottom.home')" :eyebrow-href="route('admin.dashboard')" />

    {{-- Header --}}
    <div class="hidden md:block border border-border bg-white shadow-sm">
        <div class="flex items-center gap-3 px-4 py-3">
            <a href="{{ route('admin.loans.show', $loan) }}" class="text-text-muted hover:text-brand-primary">
                <i class="ph ph-arrow-left text-lg"></i>
            </a>
            <div>
                <h1 class="text-base font-semibold text-text">{{ __('loans.record_payment') }}</h1>
                <p class="text-xs text-text-muted">{{ $loan->loan_number }} — {{ $loan->member?->user?->name ?? '—' }}</p>
            </div>
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        {{-- Form --}}
        <div class="lg:col-span-2">
            <div class="border border-border bg-white shadow-sm p-4 space-y-4">
                <div class="grid gap-4 md:grid-cols-2">
                    <div class="space-y-1">
                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('loans.amount') }} <span class="text-status-danger">*</span></label>
                        <input type="number" wire:model="amount" step="0.01" min="0.01"
                               class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @error('amount') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>
                    <div class="space-y-1">
                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('loans.payment_date') }} <span class="text-status-danger">*</span></label>
                        <input type="date" wire:model="paymentDate"
                               class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @error('paymentDate') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>
                    <div class="space-y-1">
                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('loans.payment_method') }} <span class="text-status-danger">*</span></label>
                        <x-admin.select wire:model="paymentMethod"
                                class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            <option value="cash">{{ __('loans.method_cash') }}</option>
                            <option value="bank_deposit">{{ __('loans.method_bank_deposit') }}</option>
                            <option value="cheque">{{ __('loans.method_cheque') }}</option>
                            <option value="digital_wallet">{{ __('loans.method_digital_wallet') }}</option>
                            <option value="other">{{ __('loans.method_other') }}</option>
                        </x-admin.select>
                        @error('paymentMethod') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>
                    <div class="space-y-1">
                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('loans.receipt_number') }}</label>
                        <input type="text" wire:model="receiptNumber"
                               class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                               placeholder="{{ __('loans.optional') }}">
                    </div>
                    <div class="space-y-1">
                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('loans.reference_number') }}</label>
                        <input type="text" wire:model="referenceNumber"
                               class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                               placeholder="{{ __('loans.optional') }}">
                    </div>
                    <div class="space-y-1 md:col-span-2">
                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('loans.notes') }}</label>
                        <textarea wire:model="notes" rows="2"
                               class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                               placeholder="{{ __('loans.optional') }}"></textarea>
                    </div>
                </div>

                <div class="flex justify-end gap-3 pt-2">
                    <a href="{{ route('admin.loans.show', $loan) }}" class="px-3 py-1.5 text-sm text-text-muted hover:text-text">{{ __('loans.cancel') }}</a>
                    <button wire:click="save" wire:loading.attr="disabled"
                            class="inline-flex items-center gap-2 bg-brand-primary px-4 py-2 text-sm font-semibold text-white hover:bg-brand-primary/90 disabled:opacity-60">
                        <span wire:loading.remove wire:target="save">{{ __('loans.record_payment') }}</span>
                        <span wire:loading wire:target="save">{{ __('loans.saving') }}</span>
                    </button>
                </div>
            </div>
        </div>

        {{-- Loan Summary Sidebar --}}
        <div class="space-y-4">
            <div class="border border-border bg-white shadow-sm p-4 space-y-3">
                <h2 class="text-sm font-semibold text-text">{{ __('loans.loan_info') }}</h2>
                <div class="space-y-2 text-sm">
                    <div class="flex justify-between">
                        <span class="text-text-muted">{{ __('loans.outstanding') }}</span>
                        <span class="font-bold text-brand-primary">{{ __('loans.npr') }} {{ number_format($loan->outstanding_balance, 2) }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-text-muted">{{ __('loans.total_paid') }}</span>
                        <span class="font-semibold text-status-success">{{ __('loans.npr') }} {{ number_format($loan->total_paid_amount, 2) }}</span>
                    </div>
                </div>
            </div>

            @if ($nextInstallment)
                <div class="border border-brand-primary/30 bg-brand-primary/5 p-4 space-y-2">
                    <h2 class="text-sm font-semibold text-brand-primary">{{ __('loans.next_installment') }}</h2>
                    <div class="space-y-1 text-sm">
                        <div class="flex justify-between">
                            <span class="text-text-muted">{{ __('loans.col_due_date') }}</span>
                            <span>{{ $nextInstallment->due_date->format('M d, Y') }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-text-muted">{{ __('loans.amount_due') }}</span>
                            <span class="font-bold">{{ __('loans.npr') }} {{ number_format($nextInstallment->remaining_amount, 2) }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-text-muted">{{ __('loans.col_status') }}</span>
                            <span class="capitalize">{{ str_replace('_', ' ', $nextInstallment->status) }}</span>
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>
