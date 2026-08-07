<div class="space-y-6">
    {{-- MOBILE (md:hidden): house style --}}
    <x-admin.mobile.header :title="__('loans.add_loan')" :eyebrow="__('nav.bottom.home')" :eyebrow-href="route('admin.dashboard')" />

    {{-- Header --}}
    <div class="hidden md:block border border-border bg-white shadow-sm">
        <div class="flex items-center gap-3 px-4 py-3">
            <a href="{{ route('admin.loans.index') }}" class="text-text-muted hover:text-brand-primary">
                <i class="ph ph-arrow-left text-lg"></i>
            </a>
            <h1 class="text-base font-semibold text-text">{{ __('loans.add_loan') }}</h1>
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        {{-- Form --}}
        <div class="lg:col-span-2 space-y-4">
            {{-- Member Selection --}}
            <div class="border border-border bg-white shadow-sm p-4 space-y-3">
                <h2 class="text-sm font-semibold text-text">{{ __('loans.member') }}</h2>

                @if ($memberId)
                    <div class="flex items-center justify-between rounded border border-brand-primary/30 bg-brand-primary/5 px-3 py-2">
                        <span class="text-sm font-semibold text-text">{{ $memberDisplayName }}</span>
                        <button type="button" wire:click="clearMember"
                                aria-label="{{ __('Clear member selection') }}"
                                class="text-xs text-text-muted hover:text-status-danger">
                            <i aria-hidden="true" class="ph ph-x"></i>
                        </button>
                    </div>
                @else
                    <div class="relative">
                        <input type="search" wire:model.live.debounce.300ms="memberQuery"
                               placeholder="{{ __('loans.search_member') }}"
                               class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @if (count($memberResults) > 0)
                            <div class="absolute z-10 mt-1 w-full border border-border bg-white shadow-lg">
                                @foreach ($memberResults as $result)
                                    <button type="button"
                                            wire:click="selectMember({{ $result['id'] }})"
                                            class="w-full px-3 py-2 text-left text-sm hover:bg-surface-alt">
                                        {{ $result['display'] }}
                                    </button>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endif
                @error('memberId') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
            </div>

            {{-- Loan Terms --}}
            <div class="border border-border bg-white shadow-sm p-4 space-y-4">
                <h2 class="text-sm font-semibold text-text">{{ __('loans.loan_terms') }}</h2>

                <div class="grid gap-4 md:grid-cols-2">
                    <div class="space-y-1">
                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('loans.principal_amount') }} <span class="text-status-danger">*</span></label>
                        <input type="number" wire:model.live.debounce.500ms="principalAmount" step="0.01" min="1"
                               class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                               placeholder="50000">
                        @error('principalAmount') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>
                    <div class="space-y-1">
                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('loans.annual_interest_rate') }} <span class="text-status-danger">*</span></label>
                        <input type="number" wire:model.live.debounce.500ms="annualInterestRate" step="0.01" min="0" max="100"
                               class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                               placeholder="12">
                        @error('annualInterestRate') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>
                    <div class="space-y-1">
                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('loans.number_of_installments') }} <span class="text-status-danger">*</span></label>
                        <input type="number" wire:model.live.debounce.500ms="numberOfInstallments" min="1" max="360"
                               class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                               placeholder="12">
                        @error('numberOfInstallments') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>
                    <div class="space-y-1">
                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('loans.repayment_frequency') }} <span class="text-status-danger">*</span></label>
                        @if ($frequencies->isEmpty())
                            <div class="border border-border bg-surface-alt px-3 py-2 text-sm text-text-muted">
                                {{ __('loans.no_frequencies') }}
                                <a href="{{ route('admin.loans.settings.frequencies') }}" class="text-brand-primary hover:underline">{{ __('loans.create_frequency_link') }}</a>
                            </div>
                        @else
                            <x-admin.select wire:model.live="repaymentFrequencyId"
                                    class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                @foreach ($frequencies as $f)
                                    <option value="{{ $f->id }}">{{ $f->name }} ({{ $f->interval_count }} {{ __('loans.unit_' . $f->interval_unit) }})</option>
                                @endforeach
                            </x-admin.select>
                        @endif
                        @error('repaymentFrequencyId') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>
                    <div class="space-y-1">
                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('loans.disbursement_date') }} <span class="text-status-danger">*</span></label>
                        <input type="date" wire:model="disbursementDate"
                               class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @error('disbursementDate') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>
                    <div class="space-y-1">
                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('loans.first_due_date') }} <span class="text-status-danger">*</span></label>
                        <input type="date" wire:model.live.debounce.500ms="firstDueDate"
                               class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @error('firstDueDate') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>
                    <div class="space-y-1">
                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('loans.amount_already_paid') }}</label>
                        <input type="number" wire:model.live.debounce.500ms="amountAlreadyPaid" step="0.01" min="0"
                               class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                               placeholder="0">
                        <p class="text-xs text-text-muted">{{ __('loans.amount_already_paid_hint') }}</p>
                        @error('amountAlreadyPaid') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>
                    <div class="space-y-1">
                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('loans.paid_as_of_date') }}</label>
                        <input type="date" wire:model.live.debounce.500ms="paidAsOfDate"
                               class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @error('paidAsOfDate') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>
                    <div class="space-y-1 md:col-span-2">
                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('loans.purpose') }}</label>
                        <input type="text" wire:model="purpose"
                               class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                               placeholder="{{ __('loans.purpose_placeholder') }}">
                    </div>
                    <div class="space-y-1 md:col-span-2">
                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('loans.notes') }}</label>
                        <textarea wire:model="notes" rows="2"
                               class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                               placeholder="{{ __('loans.notes_placeholder') }}"></textarea>
                    </div>
                </div>
            </div>

            {{-- Repayment Schedule Preview --}}
            @if (count($schedulePreview) > 0)
                <div class="border border-border bg-white shadow-sm">
                    <div class="border-b border-border px-4 py-2.5 flex items-center justify-between">
                        <h2 class="text-sm font-semibold text-text">{{ __('loans.repayment_schedule_preview') }}</h2>
                        <span class="text-xs text-text-muted">{{ __('loans.installments_count', ['count' => count($schedulePreview)]) }}</span>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-border text-xs">
                            <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                                <tr>
                                    <th class="px-3 py-2 text-left">{{ __('loans.col_number') }}</th>
                                    <th class="px-3 py-2 text-left">{{ __('loans.col_due_date') }}</th>
                                    <th class="px-3 py-2 text-right">{{ __('loans.col_opening') }}</th>
                                    <th class="px-3 py-2 text-right">{{ __('loans.col_principal') }}</th>
                                    <th class="px-3 py-2 text-right">{{ __('loans.col_interest') }}</th>
                                    <th class="px-3 py-2 text-right">{{ __('loans.col_installment') }}</th>
                                    <th class="px-3 py-2 text-right">{{ __('loans.col_closing') }}</th>
                                    <th class="px-3 py-2 text-center">{{ __('loans.col_status') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border">
                                @foreach ($schedulePreview as $row)
                                    <tr class="hover:bg-surface-alt/50">
                                        <td class="px-3 py-1.5">{{ $row['installment_number'] }}</td>
                                        <td class="px-3 py-1.5">{{ $row['due_date'] }}</td>
                                        <td class="px-3 py-1.5 text-right">{{ number_format($row['opening_balance'], 2) }}</td>
                                        <td class="px-3 py-1.5 text-right">{{ number_format($row['principal_amount'], 2) }}</td>
                                        <td class="px-3 py-1.5 text-right text-status-warning">{{ number_format($row['interest_amount'], 2) }}</td>
                                        <td class="px-3 py-1.5 text-right font-semibold">{{ number_format($row['installment_amount'], 2) }}</td>
                                        <td class="px-3 py-1.5 text-right text-text-muted">{{ number_format($row['closing_balance'], 2) }}</td>
                                        <td class="px-3 py-1.5 text-center">
                                            @php($status = $row['status_preview'] ?? 'upcoming')
                                            @php($badge = match ($status) {
                                                'paid' => 'bg-status-success/10 text-status-success',
                                                'partially_paid' => 'bg-status-info/10 text-status-info',
                                                'overdue' => 'bg-status-danger/10 text-status-danger',
                                                'due' => 'bg-status-warning/10 text-status-warning',
                                                default => 'bg-surface-alt text-text-muted',
                                            })
                                            <span class="inline-block rounded px-2 py-0.5 text-[10px] font-semibold uppercase {{ $badge }}">{{ __('loans.status_'.$status) }}</span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            {{-- Submit --}}
            @if ($memberId)
                <div class="flex justify-end">
                    <button wire:click="save" wire:loading.attr="disabled"
                            class="inline-flex items-center gap-2 bg-brand-primary px-4 py-2 text-sm font-semibold text-white hover:bg-brand-primary/90 disabled:opacity-60">
                        <span wire:loading.remove wire:target="save">{{ __('loans.create_loan') }}</span>
                        <span wire:loading wire:target="save">{{ __('loans.saving') }}</span>
                    </button>
                </div>
            @endif
        </div>

        {{-- Summary Sidebar --}}
        <div class="space-y-4">
            @if (count($schedulePreview) > 0)
                <div class="border border-border bg-white shadow-sm p-4 space-y-3">
                    <h2 class="text-sm font-semibold text-text">{{ __('loans.loan_summary') }}</h2>
                    <div class="space-y-2 text-sm">
                        <div class="flex justify-between">
                            <span class="text-text-muted">{{ __('loans.monthly_installment') }}</span>
                            <span class="font-semibold">{{ __('loans.npr') }} {{ $previewInstallmentAmount }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-text-muted">{{ __('loans.total_interest') }}</span>
                            <span class="font-semibold text-status-warning">{{ __('loans.npr') }} {{ $previewTotalInterest }}</span>
                        </div>
                        <div class="flex justify-between border-t border-border pt-2">
                            <span class="text-text-muted font-semibold">{{ __('loans.total_payable') }}</span>
                            <span class="font-bold text-brand-primary">{{ __('loans.npr') }} {{ $previewTotalPayable }}</span>
                        </div>
                        @if ((float) ($amountAlreadyPaid ?: 0) > 0)
                            <div class="flex justify-between">
                                <span class="text-text-muted">{{ __('loans.amount_already_paid') }}</span>
                                <span class="font-semibold text-status-success">{{ __('loans.npr') }} {{ $previewAlreadyPaid }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-text-muted">{{ __('loans.outstanding_after_entry') }}</span>
                                <span class="font-semibold">{{ __('loans.npr') }} {{ $previewOutstanding }}</span>
                            </div>
                        @endif
                        @if ($previewStatusOnSave)
                            <div class="flex justify-between border-t border-border pt-2">
                                <span class="text-text-muted">{{ __('loans.status_on_save') }}</span>
                                <span class="font-semibold">{{ __('loans.status_'.$previewStatusOnSave) }}</span>
                            </div>
                        @endif
                    </div>
                </div>
            @else
                <div class="border border-border bg-surface-alt p-4 text-sm text-text-muted">
                    {{ __('loans.preview_hint') }}
                </div>
            @endif
        </div>
    </div>
</div>
