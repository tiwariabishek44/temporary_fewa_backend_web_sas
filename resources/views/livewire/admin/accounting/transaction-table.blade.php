@php
    $r = function (string $name, array $params = []): string {
        return \Illuminate\Support\Facades\Route::has($name) ? route($name, $params) : '#';
    };
@endphp
<div class="space-y-4">
    {{-- MOBILE (md:hidden): house style search + grouped list --}}
    <div class="md:hidden">
        <x-admin.mobile.search wire:model.live.debounce.300ms="search" :placeholder="__('accounting.transactions.search_placeholder')" class="mb-3" />

        <div class="am-caption">
            {{ __('accounting.transactions.of') }} {{ $transactions->total() }} ·
            <span class="text-status-success">+{{ number_format($metrics['income_total'] ?? 0, 2) }}</span> /
            <span class="text-status-danger">−{{ number_format($metrics['expense_total'] ?? 0, 2) }}</span> NPR
        </div>

        @if ($transactions->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($transactions as $mt)
                    @php
                        $mIsIncome = $mt->type === 'income';
                        $mTitle = $mt->payee_or_payer ?: ($mt->category?->name_en ?? __('accounting.labels.type'));
                        $mSubParts = array_filter([
                            $mt->category?->name_en,
                            $mt->occurred_on?->format('Y-m-d'),
                        ]);
                        $mSub = implode(' · ', $mSubParts);
                        $mAmount = ($mIsIncome ? '+' : '−').number_format((float) $mt->amount_npr, 2);
                    @endphp
                    <x-admin.mobile.list-row
                        :href="$mt->source !== 'membership_payment' ? $r('admin.accounting.transactions.edit', ['id' => $mt->id]) : null"
                        :title="$mTitle"
                        :subtitle="$mSub ?: null"
                        :avatar-text="$mIsIncome ? 'IN' : 'OUT'">
                        <span class="am-status am-status--{{ $mIsIncome ? 'success' : 'danger' }}">{{ $mAmount }}</span>
                    </x-admin.mobile.list-row>
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-list-numbers text-3xl"></i>
                    <p class="text-sm">{{ __('accounting.transactions.no_results') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    {{-- DESKTOP (md+): toolbar, filters, totals, table --}}
    <div class="hidden md:block border border-border bg-white shadow-sm">
        <div class="admin-toolbar flex flex-wrap items-center justify-between gap-3 px-4 py-3">
            <h1 class="text-base font-semibold text-text">{{ __('accounting.transactions.title') }}</h1>
            <div class="flex flex-wrap gap-2">
                @if ($canExport)
                    <button wire:click="exportCsv"
                            class="inline-flex items-center gap-1 border border-border bg-white px-3 py-1.5 text-xs font-semibold text-text hover:bg-surface-alt">
                        <i class="ph ph-file-csv" aria-hidden="true"></i>
                        {{ __('accounting.reports.export_csv') }}
                    </button>
                    <button wire:click="exportXlsx"
                            class="inline-flex items-center gap-1 border border-border bg-white px-3 py-1.5 text-xs font-semibold text-text hover:bg-surface-alt">
                        <i class="ph ph-file-xls" aria-hidden="true"></i>
                        {{ __('accounting.reports.export_xlsx') }}
                    </button>
                @endif
                @if ($canCreate)
                    <a href="{{ $r('admin.accounting.transactions.create', ['type' => 'income']) }}"
                       class="inline-flex items-center gap-1 bg-brand-primary px-3 py-1.5 text-xs font-semibold text-white hover:bg-brand-primary/90">
                        <i class="ph ph-plus" aria-hidden="true"></i>
                        {{ __('accounting.transactions.new_income') }}
                    </a>
                    <a href="{{ $r('admin.accounting.transactions.create', ['type' => 'expense']) }}"
                       class="inline-flex items-center gap-1 border border-border bg-white px-3 py-1.5 text-xs font-semibold text-text hover:bg-surface-alt">
                        <i class="ph ph-plus" aria-hidden="true"></i>
                        {{ __('accounting.transactions.new_expense') }}
                    </a>
                @endif
            </div>
        </div>

        <div class="border-t border-border bg-surface-alt/40 px-4 py-3">
            <p class="mb-2 text-[11px] font-semibold uppercase tracking-wide text-text-muted">
                {{ __('accounting.transactions.filters') }}
            </p>
            <div class="flex flex-wrap items-end gap-3">
                {{-- Type toggle --}}
                <div class="inline-flex border border-border" role="radiogroup" aria-label="{{ __('accounting.labels.type') }}">
                    <button type="button" wire:click="$set('type', 'all')"
                            class="px-3 py-1.5 text-xs font-semibold {{ $type === 'all' ? 'bg-brand-primary text-white' : 'bg-white text-text hover:bg-surface-alt' }}">
                        {{ __('accounting.transactions.all_types') }}
                    </button>
                    <button type="button" wire:click="$set('type', 'income')"
                            class="border-l border-border px-3 py-1.5 text-xs font-semibold {{ $type === 'income' ? 'bg-brand-primary text-white' : 'bg-white text-text hover:bg-surface-alt' }}">
                        {{ __('accounting.transactions.income_only') }}
                    </button>
                    <button type="button" wire:click="$set('type', 'expense')"
                            class="border-l border-border px-3 py-1.5 text-xs font-semibold {{ $type === 'expense' ? 'bg-brand-primary text-white' : 'bg-white text-text hover:bg-surface-alt' }}">
                        {{ __('accounting.transactions.expense_only') }}
                    </button>
                </div>

                <x-admin.select wire:model.live="category_id"
                        class="border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    <option value="">{{ __('accounting.transactions.any_category') }}</option>
                    @foreach ($categories as $cat)
                        <option value="{{ $cat->id }}">{{ $cat->name_en }}</option>
                    @endforeach
                </x-admin.select>

                <x-admin.select wire:model.live="rangePreset"
                        class="border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    <option value="this_month">{{ __('accounting.reports.period_this_month') }}</option>
                    <option value="this_year">{{ __('accounting.labels.this_year') }}</option>
                    <option value="last_30_days">{{ __('reports.financial.filters.range_last_30_days', [], 'en') }}</option>
                    <option value="custom">{{ __('accounting.reports.period_custom') }}</option>
                </x-admin.select>

                @if ($rangePreset === 'custom')
                    <input type="date" wire:model.live="from" placeholder="{{ __('accounting.labels.date') }}"
                           class="border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    <input type="date" wire:model.live="to" placeholder="{{ __('accounting.labels.date') }}"
                           class="border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                @endif

                <x-admin.select wire:model.live="payment_method_id"
                        class="border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    <option value="">{{ __('accounting.transactions.any_method') }}</option>
                    @foreach ($paymentMethods as $method)
                        <option value="{{ $method->id }}">{{ $method->name_en }}</option>
                    @endforeach
                </x-admin.select>

                <label class="inline-flex items-center gap-2 text-xs text-text">
                    <input type="checkbox" wire:model.live="includeMirrored"
                           class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary/40">
                    {{ __('accounting.transactions.include_mirrored') }}
                </label>

                <input type="search" wire:model.live.debounce.300ms="search"
                       placeholder="{{ __('accounting.transactions.search_placeholder') }}"
                       class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 md:w-72">

                <button wire:click="clearFilters"
                        class="text-xs font-semibold text-brand-primary hover:underline">
                    {{ __('accounting.transactions.clear_filters') }}
                </button>
            </div>
        </div>

        {{-- Totals strip --}}
        <div class="flex flex-wrap items-center justify-between gap-2 border-t border-border bg-white px-4 py-2 text-xs text-text-muted">
            <span>
                {{ __('accounting.transactions.showing') }}
                <strong class="text-text">{{ $transactions->firstItem() ?? 0 }}</strong>–<strong class="text-text">{{ $transactions->lastItem() ?? 0 }}</strong>
                {{ __('accounting.transactions.of') }}
                <strong class="text-text">{{ $transactions->total() }}</strong>
            </span>
            <span>
                {{ __('accounting.transactions.filter_total') }}:
                <strong class="text-status-success">+{{ number_format($metrics['income_total'] ?? 0, 2) }}</strong>
                /
                <strong class="text-status-danger">−{{ number_format($metrics['expense_total'] ?? 0, 2) }}</strong>
                /
                <strong class="text-text">{{ number_format($metrics['net'] ?? 0, 2) }}</strong>
                NPR
            </span>
        </div>

        <div class="overflow-x-auto">
            <table class="admin-table--cards min-w-full divide-y divide-border text-sm">
                <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                    <tr>
                        <th class="px-4 py-3 text-left">{{ __('accounting.labels.date') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('accounting.labels.type') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('accounting.labels.category') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('accounting.labels.payee_or_payer') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('accounting.labels.amount') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('accounting.labels.payment_method') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('loans.col_actions', [], 'en') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($transactions as $t)
                        @php
                            $isIncome = $t->type === 'income';
                            $isMirror = $t->source === 'membership_payment';
                            $typeChip = $isIncome
                                ? 'bg-status-success/10 text-status-success'
                                : 'bg-status-danger/10 text-status-danger';
                        @endphp
                        <tr class="hover:bg-surface-alt/50">
                            <td data-label="{{ __('accounting.labels.date') }}" class="px-4 py-3 font-mono text-xs">{{ $t->occurred_on?->format('Y-m-d') }}</td>
                            <td data-label="{{ __('accounting.labels.type') }}" class="px-4 py-3">
                                <span class="inline-block px-2 py-0.5 text-[11px] font-semibold uppercase {{ $typeChip }}">
                                    {{ $isIncome ? 'IN' : 'OUT' }}
                                </span>
                                @if ($isMirror)
                                    <span class="ml-1 inline-block px-1.5 py-0.5 text-[10px] font-semibold uppercase text-text-muted" title="{{ __('accounting.transactions.mirrored_badge') }}">
                                        m
                                    </span>
                                @endif
                            </td>
                            <td data-label="{{ __('accounting.labels.category') }}" class="px-4 py-3 text-text">
                                {{ $t->category?->name_en ?? '—' }}
                                @if ($isMirror)
                                    <span class="ml-1 text-xs text-text-muted">
                                        {{ __('accounting.transactions.mirror_inline', ['id' => $t->source_payment_id ?? '?']) }}
                                    </span>
                                @endif
                            </td>
                            <td data-label="{{ __('accounting.labels.payee_or_payer') }}" class="px-4 py-3 text-text-muted">{{ $t->payee_or_payer ?? '—' }}</td>
                            <td data-label="{{ __('accounting.labels.amount') }}" class="px-4 py-3 text-right font-semibold {{ $isIncome ? 'text-status-success' : 'text-status-danger' }}">
                                {{ $isIncome ? '+' : '−' }}{{ number_format((float) $t->amount_npr, 2) }}
                            </td>
                            <td data-label="{{ __('accounting.labels.payment_method') }}" class="px-4 py-3 text-text-muted">{{ $t->paymentMethod?->name_en ?? '—' }}</td>
                            <td data-actions class="px-4 py-3 text-right">
                                @if ($isMirror)
                                    <a href="{{ $r('admin.payments.index') }}"
                                       class="text-xs font-semibold text-brand-primary hover:underline">
                                        {{ __('accounting.transactions.view_source_payment') }}
                                    </a>
                                @else
                                    <a href="{{ $r('admin.accounting.transactions.edit', ['id' => $t->id]) }}"
                                       class="text-xs font-semibold text-brand-primary hover:underline">
                                        {{ __('accounting.actions.update') }}
                                    </a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7">
                                <x-admin.empty-state icon="ph-list-numbers"
                                                     :title="__('accounting.transactions.no_results')"
                                                     :description="__('accounting.empty.transactions')" />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

    </div>

    @if ($transactions->hasPages())
        <div class="border-t border-border px-4 py-2">{{ $transactions->links() }}</div>
    @endif
</div>
