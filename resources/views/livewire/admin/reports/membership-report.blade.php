<div class="space-y-6">
    <header class="flex flex-col gap-2 md:flex-row md:items-center md:justify-between">
        <div></div>
        <div class="flex flex-wrap gap-2">
            <input
                type="search"
                wire:model.live.debounce.300ms="search"
                placeholder="{{ __('reports.membership.search_placeholder') }}"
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

    <section class="grid gap-3 md:grid-cols-2 xl:grid-cols-5">
        <article class=" border border-border bg-white p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('reports.membership.cards.total_members') }}</p>
            <p class="mt-2 text-2xl font-semibold text-text">{{ number_format((int) $metrics['total_members']) }}</p>
        </article>
        <article class=" border border-border bg-white p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('reports.membership.cards.active_members') }}</p>
            <p class="mt-2 text-2xl font-semibold text-text">{{ number_format((int) $metrics['active_members']) }}</p>
        </article>
        <article class=" border border-border bg-white p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('reports.membership.cards.expiring_soon') }}</p>
            <p class="mt-2 text-2xl font-semibold text-text">{{ number_format((int) $metrics['expiring_soon']) }}</p>
        </article>
        <article class=" border border-border bg-white p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('reports.membership.cards.renewals_this_year') }}</p>
            <p class="mt-2 text-2xl font-semibold text-text">{{ number_format((int) $metrics['renewals_this_year']) }}</p>
        </article>
        <article class=" border border-border bg-white p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('reports.membership.cards.invoices_issued_this_year') }}</p>
            <p class="mt-2 text-2xl font-semibold text-text">{{ number_format((int) $metrics['invoices_issued_this_year']) }}</p>
        </article>
    </section>

    <section class=" border border-border bg-white p-4 shadow-sm">
        <div class="grid gap-3 md:grid-cols-3 xl:grid-cols-6">
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('reports.membership.filters.status_label') }}</label>
                <x-admin.select wire:model.live.debounce.150ms="status" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @foreach ($statusOptions as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-admin.select>
            </div>
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('reports.membership.filters.type_label') }}</label>
                <x-admin.select wire:model.live.debounce.150ms="membershipType" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    <option value="">{{ __('reports.membership.filters.type_all') }}</option>
                    @foreach ($membershipTypes as $type)
                        <option value="{{ $type->id }}">
                            {{ app()->getLocale() === 'ne' && $type->name_ne ? $type->name_ne : $type->name_en }}
                        </option>
                    @endforeach
                </x-admin.select>
            </div>
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('reports.membership.filters.renewal_label') }}</label>
                <x-admin.select wire:model.live.debounce.150ms="renewalBucket" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @foreach ($renewalBuckets as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-admin.select>
            </div>
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('reports.membership.filters.invoices_label') }}</label>
                <x-admin.select wire:model.live.debounce.150ms="invoiceBucket" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @foreach ($invoiceBuckets as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-admin.select>
            </div>
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('reports.membership.filters.payments_label') }}</label>
                <x-admin.select wire:model.live.debounce.150ms="hasPayments" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @foreach ($paymentOptions as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-admin.select>
            </div>
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('reports.membership.filters.range_label') }}</label>
                <x-admin.select wire:model.live.debounce.150ms="rangePreset" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @foreach ($rangeOptions as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-admin.select>
            </div>
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('reports.membership.filters.year_label') }}</label>
                <input
                    type="number"
                    wire:model.live="year"
                    min="2000"
                    max="{{ now()->year + 1 }}"
                    class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                >
            </div>
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('reports.membership.filters.month_label') }}</label>
                <x-admin.select wire:model.live.debounce.150ms="month" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    <option value="">{{ __('reports.membership.filters.month_any') }}</option>
                    @foreach (range(1, 12) as $monthNumber)
                        <option value="{{ $monthNumber }}">{{ now()->setMonth($monthNumber)->format('F') }}</option>
                    @endforeach
                </x-admin.select>
            </div>
            @if ($rangePreset === 'custom')
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('reports.membership.filters.from_label') }}</label>
                    <input type="date" wire:model.live="from" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('reports.membership.filters.to_label') }}</label>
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
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('reports.membership.table.member_code') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('reports.membership.table.member_name') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('reports.membership.table.membership_type') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('reports.membership.table.status') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('reports.membership.table.renewals') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('reports.membership.table.invoices') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('reports.membership.table.payments_count') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('reports.membership.table.payments_total') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('reports.membership.table.last_paid_at') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($members as $member)
                        @php
                            $currentTerm = $member->currentMembershipTerm;
                            $type = $member->membershipType;
                            $lastPaidAt = $member->last_paid_at ? \Illuminate\Support\Carbon::parse($member->last_paid_at) : null;
                            $statusKey = $currentTerm?->status
                                ? 'membership.status.' . $currentTerm->status
                                : 'membership.status.pending';
                        @endphp
                        <tr class="hover:bg-surface-2/50" wire:key="member-report-{{ $member->id }}">
                            <td class="px-4 py-3 text-sm font-semibold text-text">
                                {{ $member->member_code ?? '—' }}
                            </td>
                            <td class="px-4 py-3 text-sm text-text">
                                {{ $member->user?->name ?? '—' }}
                                <div class="text-xs text-text-muted">{{ $member->user?->email ?? $member->latestMembershipRequest?->email ?? '—' }}</div>
                            </td>
                            <td class="px-4 py-3 text-sm text-text">
                                {{ $type ? (app()->getLocale() === 'ne' && $type->name_ne ? $type->name_ne : $type->name_en) : '—' }}
                            </td>
                            <td class="px-4 py-3 text-sm">
                                <span class="inline-flex items-center px-3 py-1 text-xs font-semibold
                                    @class([
                                        'bg-status-success/10 text-status-success' => $currentTerm?->status === 'active',
                                        'bg-status-warning/10 text-status-warning' => $currentTerm?->status === 'pending' || $currentTerm?->status === 'expired',
                                        'bg-status-danger/10 text-status-danger' => $currentTerm?->status === 'suspended',
                                        'bg-surface text-text-muted' => ! $currentTerm,
                                    ])
                                ">
                                    {{ __($statusKey) }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-sm text-text">{{ number_format((int) $member->renewals_count) }}</td>
                            <td class="px-4 py-3 text-sm text-text">{{ number_format((int) $member->invoices_count) }}</td>
                            <td class="px-4 py-3 text-sm text-text">{{ number_format((int) $member->payments_succeeded_count) }}</td>
                            <td class="px-4 py-3 text-sm font-semibold text-text">
                                NPR {{ number_format((float) $member->payments_succeeded_sum, 2) }}
                            </td>
                            <td class="px-4 py-3 text-sm text-text">{{ $lastPaidAt?->format('Y-m-d') ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="px-4 py-6 text-center text-sm text-text-muted">
                                {{ __('reports.membership.empty_state') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <x-pagination.summary :paginator="$members" class="border-t border-border px-4 py-3" />
    </section>
</div>
