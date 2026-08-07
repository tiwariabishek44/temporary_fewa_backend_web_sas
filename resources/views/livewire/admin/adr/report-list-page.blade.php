<div class="space-y-4">
    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        <x-admin.mobile.header :title="__('adr.adr_reports')" :eyebrow="__('nav.bottom.home')" :eyebrow-href="route('admin.dashboard')" />
        <x-admin.mobile.search wire:model.live.debounce.300ms="search" :placeholder="__('adr.search_placeholder')" class="mt-3 mb-3" />

        <div class="am-caption">{{ trans_choice(':count report|:count reports', $reports->total(), ['count' => $reports->total()]) }}</div>

        @if ($reports->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($reports as $report)
                    @php
                        $mVariant = match ($report->status) {
                            'reviewed' => 'success',
                            'under_review' => 'info',
                            'submitted' => 'warning',
                            default => 'muted',
                        };
                        $mSub = trim(($report->pharmacy_name_snapshot ?? '').($report->drug_name ? ' · '.$report->drug_name : ''), ' ·');
                    @endphp
                    <x-admin.mobile.list-row
                        :href="route('admin.adr.reports.show', $report->tracking_id)"
                        :title="$report->tracking_id"
                        :subtitle="$mSub ?: null"
                        :status="$mVariant"
                        :status-label="ucfirst(str_replace('_', ' ', $report->status))" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-clipboard-text text-3xl"></i>
                    <p class="text-sm">{{ __('adr.no_reports_yet') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    {{-- Header --}}
    <div class="hidden md:block border border-border bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 px-3 py-2">
            <div class="flex items-center gap-4">
                <span class="inline-flex items-center border-b-2 border-brand-primary px-1 py-1.5 text-sm font-semibold text-brand-primary">
                    {{ __('adr.adr_reports') }}
                </span>
            </div>
            <a href="{{ route('admin.adr.reports.export') }}"
               class="inline-flex items-center gap-1.5 bg-brand-primary px-3 py-1.5 text-xs font-semibold text-white hover:bg-brand-primary-600">
                <i class="ph ph-download-simple"></i>
                {{ __('adr.export_csv') }}
            </a>
        </div>

        <div class="border-t border-border"></div>

        {{-- Filters --}}
        <div class="flex flex-wrap items-end gap-3 px-3 py-2">
            <span wire:loading wire:target="search,statusFilter,seriousnessFilter,gotoPage,nextPage,previousPage" class="self-center text-xs text-text-muted">{{ __('Loading…') }}</span>
            <input type="search" wire:model.live.debounce.300ms="search"
                   placeholder="{{ __('adr.search_placeholder') }}"
                   data-testid="adr-search"
                   class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 md:w-72">
            <x-admin.select wire:model.live="statusFilter" data-testid="status-filter"
                    class="border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                <option value="">{{ __('adr.all_statuses') }}</option>
                @foreach ($statuses as $s)
                    <option value="{{ $s['value'] }}">{{ $s['label'] }}</option>
                @endforeach
            </x-admin.select>
            <x-admin.select wire:model.live="seriousnessFilter" data-testid="seriousness-filter"
                    class="border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                <option value="">{{ __('adr.all_seriousness') }}</option>
                @foreach ($seriousness as $s)
                    <option value="{{ $s['value'] }}">{{ $s['label'] }}</option>
                @endforeach
            </x-admin.select>
        </div>

        <div class="border-t border-border"></div>

        {{-- Table --}}
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-border text-sm">
                <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                    <tr>
                        <th class="px-4 py-3 text-left">{{ __('adr.col_tracking_id') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('adr.col_pharmacy') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('adr.col_patient') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('adr.col_drug') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('adr.col_seriousness') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('adr.col_status') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('adr.col_submitted') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('adr.col_action') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($reports as $report)
                        @php
                            $seriousBadge = $report->seriousness === 'serious'
                                ? 'bg-status-danger/10 text-status-danger'
                                : 'bg-surface-alt text-text-muted';
                            $statusBadge = match ($report->status) {
                                'submitted'    => 'bg-status-warning/10 text-status-warning',
                                'under_review' => 'bg-brand-primary/10 text-brand-primary',
                                'reviewed'     => 'bg-status-success/10 text-status-success',
                                default        => 'bg-surface-alt text-text-muted',
                            };
                        @endphp
                        <tr class="hover:bg-surface-alt/50">
                            <td class="px-4 py-3 font-mono text-xs text-text">{{ $report->tracking_id }}</td>
                            <td class="px-4 py-3 text-text">{{ $report->pharmacy_name_snapshot }}</td>
                            <td class="px-4 py-3 text-text-muted">
                                {{ __('adr.patient_summary', ['initials' => $report->patient_initials, 'age' => $report->patient_age, 'gender' => ucfirst($report->patient_gender)]) }}
                            </td>
                            <td class="px-4 py-3 text-text">{{ $report->drug_name }}</td>
                            <td class="px-4 py-3">
                                <span class="inline-flex items-center px-2 py-0.5 text-xs font-semibold {{ $seriousBadge }}">
                                    {{ $report->seriousness === 'serious' ? __('adr.serious') : __('adr.non_serious') }}
                                </span>
                            </td>
                            <td class="px-4 py-3">
                                <span class="inline-flex items-center px-2 py-0.5 text-xs font-semibold {{ $statusBadge }}">
                                    {{ ucfirst(str_replace('_', ' ', $report->status)) }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-text-muted">
                                {{ $report->submitted_at?->format('Y-m-d H:i') }}
                            </td>
                            <td class="px-4 py-3 text-right">
                                <a href="{{ route('admin.adr.reports.show', $report->tracking_id) }}"
                                   class="text-xs font-semibold text-brand-primary hover:underline">
                                    {{ __('adr.view') }}
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-4 py-8 text-center text-text-muted">
                                {{ __('adr.no_reports_yet') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

    </div>

    @if ($reports->hasPages())
        <div class="border-t border-border px-4 py-3">
            {{ $reports->links() }}
        </div>
    @endif
</div>
