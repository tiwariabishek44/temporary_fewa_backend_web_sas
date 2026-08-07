<div class="space-y-4">
    {{-- MOBILE (md:hidden): house style header --}}
    <x-admin.mobile.header :title="__('accounting.reports.title')" :eyebrow="__('nav.bottom.home')" :eyebrow-href="route('admin.dashboard')" />

    <div class="border border-border bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
            <h1 class="hidden md:block text-base font-semibold text-text">{{ __('accounting.reports.title') }}</h1>
            @if ($canExport)
                <div class="flex gap-2">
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
                </div>
            @endif
        </div>

        <div class="flex flex-wrap items-end gap-3 border-t border-border px-4 py-3">
            <div class="inline-flex border border-border" role="radiogroup">
                <button type="button" wire:click="$set('rangePreset', 'this_month')"
                        class="px-3 py-1.5 text-xs font-semibold {{ $rangePreset === 'this_month' ? 'bg-brand-primary text-white' : 'bg-white text-text hover:bg-surface-alt' }}">
                    {{ __('accounting.reports.period_this_month') }}
                </button>
                <button type="button" wire:click="$set('rangePreset', 'fiscal_year')"
                        class="border-l border-border px-3 py-1.5 text-xs font-semibold {{ $rangePreset === 'fiscal_year' ? 'bg-brand-primary text-white' : 'bg-white text-text hover:bg-surface-alt' }}">
                    {{ __('accounting.reports.period_fiscal_year') }}
                </button>
                <button type="button" wire:click="$set('rangePreset', 'custom')"
                        class="border-l border-border px-3 py-1.5 text-xs font-semibold {{ $rangePreset === 'custom' ? 'bg-brand-primary text-white' : 'bg-white text-text hover:bg-surface-alt' }}">
                    {{ __('accounting.reports.period_custom') }}
                </button>
            </div>

            @if ($rangePreset === 'custom')
                <input type="date" wire:model.live="from"
                       class="border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                <input type="date" wire:model.live="to"
                       class="border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
            @endif
        </div>
    </div>

    {{-- Summary --}}
    <div class="border border-border bg-white shadow-sm">
        <div class="border-b border-border px-4 py-2.5">
            <h2 class="text-sm font-semibold text-text">{{ __('accounting.reports.period_summary') }}</h2>
        </div>
        <div class="grid grid-cols-2 divide-y divide-border md:grid-cols-4 md:divide-x md:divide-y-0">
            <div class="px-4 py-3">
                <p class="text-[11px] font-semibold uppercase tracking-wide text-text-muted">{{ __('accounting.labels.income') }}</p>
                <p class="mt-1 text-lg font-bold text-status-success">+{{ number_format($metrics['income_total'] ?? 0, 2) }}</p>
            </div>
            <div class="px-4 py-3">
                <p class="text-[11px] font-semibold uppercase tracking-wide text-text-muted">{{ __('accounting.labels.expense') }}</p>
                <p class="mt-1 text-lg font-bold text-status-danger">−{{ number_format($metrics['expense_total'] ?? 0, 2) }}</p>
            </div>
            <div class="px-4 py-3">
                <p class="text-[11px] font-semibold uppercase tracking-wide text-text-muted">{{ __('accounting.labels.net') }}</p>
                <p class="mt-1 text-lg font-bold text-text">{{ number_format($metrics['net'] ?? 0, 2) }}</p>
            </div>
            <div class="px-4 py-3">
                <p class="text-[11px] font-semibold uppercase tracking-wide text-text-muted">{{ __('accounting.labels.count') }}</p>
                <p class="mt-1 text-lg font-bold text-text">{{ number_format(($metrics['income_count'] ?? 0) + ($metrics['expense_count'] ?? 0)) }}</p>
            </div>
        </div>
    </div>

    {{-- By category --}}
    <div class="grid gap-4 lg:grid-cols-2">
        @foreach ([
            'income' => ['rows' => $incomeRows, 'title' => __('accounting.labels.income'), 'color' => 'status-success'],
            'expense' => ['rows' => $expenseRows, 'title' => __('accounting.labels.expense'), 'color' => 'status-danger'],
        ] as $key => $section)
            <div class="border border-border bg-white shadow-sm">
                <div class="border-b border-border px-4 py-2.5">
                    <h2 class="text-sm font-semibold text-text">{{ $section['title'] }}</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-border text-sm">
                        <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                            <tr>
                                <th class="px-4 py-2 text-left">{{ __('accounting.labels.category') }}</th>
                                <th class="px-4 py-2 text-right">{{ __('accounting.reports.col_amount') }}</th>
                                <th class="px-4 py-2 text-right">{{ __('accounting.reports.col_count') }}</th>
                                <th class="px-4 py-2 text-right">{{ __('accounting.reports.col_share') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            @forelse ($section['rows'] as $row)
                                <tr class="hover:bg-surface-alt/40">
                                    <td class="px-4 py-2 font-semibold text-text">{{ $row['name_en'] }}</td>
                                    <td class="px-4 py-2 text-right">{{ number_format($row['total'], 2) }}</td>
                                    <td class="px-4 py-2 text-right">{{ $row['count'] }}</td>
                                    <td class="px-4 py-2 text-right">{{ $row['share'] }}%</td>
                                </tr>
                                @foreach ($row['children'] ?? [] as $child)
                                    <tr class="hover:bg-surface-alt/40">
                                        <td class="px-4 py-2 pl-8 text-text-muted">└ {{ $child['name_en'] }}</td>
                                        <td class="px-4 py-2 text-right text-text-muted">{{ number_format($child['total'], 2) }}</td>
                                        <td class="px-4 py-2 text-right text-text-muted">{{ $child['count'] }}</td>
                                        <td class="px-4 py-2 text-right text-text-muted">{{ $child['share'] }}%</td>
                                    </tr>
                                @endforeach
                            @empty
                                <tr>
                                    <td colspan="4">
                                        <x-admin.empty-state icon="ph-chart-pie"
                                                             :title="__('accounting.empty.reports')" />
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endforeach
    </div>

    {{-- Month-by-month --}}
    @if ($byMonth->isNotEmpty())
        <div class="border border-border bg-white shadow-sm">
            <div class="border-b border-border px-4 py-2.5">
                <h2 class="text-sm font-semibold text-text">{{ __('accounting.reports.month_by_month') }}</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-border text-sm">
                    <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                        <tr>
                            <th class="px-4 py-2 text-left">{{ __('accounting.reports.col_month') }}</th>
                            <th class="px-4 py-2 text-right">{{ __('accounting.labels.income') }}</th>
                            <th class="px-4 py-2 text-right">{{ __('accounting.labels.expense') }}</th>
                            <th class="px-4 py-2 text-right">{{ __('accounting.labels.net') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        @foreach ($byMonth as $m)
                            <tr class="hover:bg-surface-alt/40">
                                <td class="px-4 py-2 font-mono text-xs">{{ $m['month'] }}</td>
                                <td class="px-4 py-2 text-right text-status-success">{{ number_format($m['income'], 2) }}</td>
                                <td class="px-4 py-2 text-right text-status-danger">{{ number_format($m['expense'], 2) }}</td>
                                <td class="px-4 py-2 text-right">{{ number_format($m['net'], 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
