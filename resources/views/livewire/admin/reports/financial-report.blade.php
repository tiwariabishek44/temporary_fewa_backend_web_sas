<div class="space-y-6">
    <header class="flex flex-col gap-2 md:flex-row md:items-center md:justify-between">
        <div></div>
        <div class="flex flex-wrap gap-2">
            <input
                type="search"
                wire:model.live.debounce.300ms="search"
                placeholder="{{ __('reports.financial.search_placeholder') }}"
                class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 md:w-72"
            >
            <button
                type="button"
                wire:click="clearFilters"
                class=" border border-border px-3 py-2 text-sm font-medium text-text hover:bg-surface-2"
            >
                {{ __('reports.actions.clear_filters') }}
            </button>
            @if ($canExport)
                <button
                    type="button"
                    wire:click="exportXlsx"
                    wire:loading.attr="disabled"
                    class="inline-flex items-center gap-2 border border-brand-primary px-3 py-2 text-sm font-semibold text-brand-primary transition hover:bg-brand-primary/10"
                >
                    <x-icon name="nav-user-downloads" class="h-4 w-4 text-brand-primary" />
                    {{ __('reports.actions.export_xlsx') }}
                </button>
                <button
                    type="button"
                    wire:click="exportCsv"
                    wire:loading.attr="disabled"
                    class="inline-flex items-center gap-2 bg-brand-primary px-3 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-primary/90"
                >
                    <x-icon name="nav-user-downloads" class="h-4 w-4 text-white" />
                    {{ __('reports.actions.export_csv') }}
                </button>
            @endif
        </div>
    </header>

    <section class="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
        <article class=" border border-border bg-white p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('reports.financial.cards.total_all_time') }}</p>
            <p class="mt-2 text-2xl font-semibold text-text">NPR {{ number_format((float) $metrics['total_all_time'], 2) }}</p>
        </article>
        <article class=" border border-border bg-white p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('reports.financial.cards.total_this_year') }}</p>
            <p class="mt-2 text-2xl font-semibold text-text">NPR {{ number_format((float) $metrics['total_this_year'], 2) }}</p>
        </article>
        <article class=" border border-border bg-white p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('reports.financial.cards.total_this_month') }}</p>
            <p class="mt-2 text-2xl font-semibold text-text">NPR {{ number_format((float) $metrics['total_this_month'], 2) }}</p>
        </article>
        <article class=" border border-border bg-white p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('reports.financial.cards.pending_total') }}</p>
            <p class="mt-2 text-2xl font-semibold text-text">NPR {{ number_format((float) $metrics['total_pending'], 2) }}</p>
            @if (! is_null($metrics['total_in_filter']))
                <p class="mt-2 text-xs text-text-muted">
                    {{ __('reports.financial.cards.in_filter', ['amount' => number_format((float) $metrics['total_in_filter'], 2), 'count' => number_format((int) $metrics['paid_invoice_count_in_filter'])]) }}
                </p>
            @endif
        </article>
    </section>

    <section class=" border border-border bg-white p-4 shadow-sm">
        <div class="grid gap-3 md:grid-cols-3 xl:grid-cols-6">
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('reports.financial.filters.status_label') }}</label>
                <x-admin.select wire:model.live.debounce.150ms="status" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @foreach ($statusOptions as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-admin.select>
            </div>
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('reports.financial.filters.method_label') }}</label>
                <x-admin.select wire:model.live.debounce.150ms="method" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @foreach ($methodOptions as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-admin.select>
            </div>
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('reports.financial.filters.source_label') }}</label>
                <x-admin.select wire:model.live.debounce.150ms="source" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @foreach ($sourceOptions as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-admin.select>
            </div>
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('reports.financial.filters.range_label') }}</label>
                <x-admin.select wire:model.live.debounce.150ms="rangePreset" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @foreach ($rangeOptions as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-admin.select>
            </div>
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('reports.financial.filters.year_label') }}</label>
                <input
                    type="number"
                    wire:model.live="year"
                    min="2000"
                    max="{{ now()->year + 1 }}"
                    class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                >
            </div>
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('reports.financial.filters.month_label') }}</label>
                <x-admin.select wire:model.live.debounce.150ms="month" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    <option value="">{{ __('reports.financial.filters.month_any') }}</option>
                    @foreach (range(1, 12) as $monthNumber)
                        <option value="{{ $monthNumber }}">{{ now()->setMonth($monthNumber)->format('F') }}</option>
                    @endforeach
                </x-admin.select>
            </div>
            @if ($rangePreset === 'custom')
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('reports.financial.filters.from_label') }}</label>
                    <input type="date" wire:model.live="from" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('reports.financial.filters.to_label') }}</label>
                    <input type="date" wire:model.live="to" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                </div>
            @endif
        </div>
    </section>

    <section class=" border border-border bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-border">
                <thead class="bg-surface">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('reports.financial.table.reference') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('reports.financial.table.member') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('reports.financial.table.status') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('reports.financial.table.method') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('reports.financial.table.amount') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('reports.financial.table.reviewed_at') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('reports.financial.table.source') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($transactions as $payment)
                        @php
                            $invoice = $payment->invoice;
                            $memberUser = $invoice?->member?->user;
                            $statusKey = 'reports.financial.status.' . $payment->status;
                            $reviewedAt = $payment->reviewed_at ?? $payment->submitted_at ?? $payment->created_at;
                        @endphp
                        <tr class="hover:bg-surface-2/50" wire:key="payment-{{ $payment->id }}">
                            <td class="px-4 py-3 text-sm font-semibold text-text">
                                {{ $invoice?->reference_no ?? $payment->txn_ref ?? '—' }}
                                <div class="text-xs text-text-muted">{{ $invoice?->membershipRequest?->name ?? '—' }}</div>
                            </td>
                            <td class="px-4 py-3 text-sm text-text">
                                {{ $memberUser?->name ?? $invoice?->membershipRequest?->name ?? '—' }}
                                <div class="text-xs text-text-muted">{{ $memberUser?->email ?? $invoice?->membershipRequest?->email ?? '—' }}</div>
                            </td>
                            <td class="px-4 py-3 text-sm">
                                <span class="inline-flex items-center px-3 py-1 text-xs font-semibold
                                    @class([
                                        'bg-status-success/10 text-status-success' => $payment->status === \App\Models\Payment::STATUS_SUCCEEDED,
                                        'bg-status-warning/10 text-status-warning' => $payment->status === \App\Models\Payment::STATUS_PENDING_REVIEW,
                                        'bg-status-danger/10 text-status-danger' => $payment->status === \App\Models\Payment::STATUS_FAILED,
                                        'bg-surface text-text-muted' => $payment->status === \App\Models\Payment::STATUS_REVERSED,
                                    ])
                                ">
                                    {{ __($statusKey) }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-sm text-text">
                                <div>{{ ucfirst(str_replace('_', ' ', $payment->method ?? '—')) }}</div>
                                <div class="text-xs text-text-muted">{{ $payment->paymentMethod?->name_en ?? '—' }}</div>
                            </td>
                            <td class="px-4 py-3 text-sm font-semibold text-text">NPR {{ number_format((float) $payment->amount_npr, 2) }}</td>
                            <td class="px-4 py-3 text-sm text-text">
                                {{ optional($reviewedAt)?->format('Y-m-d H:i') ?? '—' }}
                                <div class="text-xs text-text-muted">{{ __('reports.financial.table.submitted_at', ['value' => optional($payment->submitted_at ?? $payment->created_at)?->format('Y-m-d H:i') ?? '—']) }}</div>
                            </td>
                            <td class="px-4 py-3 text-sm text-text">
                                {{ $payment->source ? ucfirst(str_replace('_', ' ', $payment->source)) : '—' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-6 text-center text-sm text-text-muted">
                                {{ __('reports.financial.empty_state') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <x-pagination.summary :paginator="$transactions" class="border-t border-border px-4 py-3" />
    </section>
</div>
