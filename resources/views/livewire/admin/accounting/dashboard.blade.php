@php
    // Defensive route resolver — falls back to '#' if the named route
    // isn't registered yet (e.g. in unit tests not running in tenant
    // context). Avoids RouteNotFoundException during render().
    $r = function (string $name, array $params = []): string {
        return \Illuminate\Support\Facades\Route::has($name) ? route($name, $params) : '#';
    };
@endphp
<div class="space-y-4">
    {{-- MOBILE (md:hidden): house style header --}}
    <x-admin.mobile.header :title="__('accounting.dashboard.title')"
                           :eyebrow="__('nav.bottom.home')"
                           :eyebrow-href="route('admin.dashboard')" />

    {{-- Header --}}
    <div class="hidden md:block border border-border bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
            <div>
                <h1 class="text-base font-semibold text-text">{{ __('accounting.dashboard.title') }}</h1>
                <p class="text-xs text-text-muted">{{ __('accounting.dashboard.subtitle') }}</p>
            </div>
            @if ($canCreate)
                <div class="flex gap-2">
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
                </div>
            @endif
        </div>
    </div>

    @if (! $hasAnyData)
        <div class="border border-border bg-white p-8 shadow-sm">
            <x-admin.empty-state icon="ph-coins"
                                 :title="__('accounting.dashboard.empty_title')"
                                 :description="__('accounting.dashboard.empty_description')">
                @if ($canCreate)
                    <div class="flex gap-2">
                        <a href="{{ $r('admin.accounting.transactions.create', ['type' => 'income']) }}"
                           class="bg-brand-primary px-4 py-1.5 text-xs font-semibold text-white hover:bg-brand-primary/90">
                            {{ __('accounting.transactions.new_income') }}
                        </a>
                        <a href="{{ $r('admin.accounting.transactions.create', ['type' => 'expense']) }}"
                           class="border border-border bg-white px-4 py-1.5 text-xs font-semibold text-text hover:bg-surface-alt">
                            {{ __('accounting.transactions.new_expense') }}
                        </a>
                    </div>
                @endif
            </x-admin.empty-state>
        </div>
    @else
        {{-- KPI cards --}}
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="border border-border bg-white p-4 shadow-sm">
                <p class="text-[11px] font-semibold uppercase tracking-wide text-text-muted">{{ __('accounting.dashboard.this_month_income') }}</p>
                <p class="mt-1 text-2xl font-bold text-status-success">+{{ number_format($kpis['this_month_income']['value'], 2) }}</p>
                @if ($kpis['this_month_income']['delta'] !== null)
                    <p class="mt-1 text-xs {{ $kpis['this_month_income']['delta'] >= 0 ? 'text-status-success' : 'text-status-danger' }}">
                        {{ $kpis['this_month_income']['delta'] >= 0 ? '↑' : '↓' }} {{ abs($kpis['this_month_income']['delta']) }}% vs prev
                    </p>
                @endif
            </div>
            <div class="border border-border bg-white p-4 shadow-sm">
                <p class="text-[11px] font-semibold uppercase tracking-wide text-text-muted">{{ __('accounting.dashboard.this_month_expense') }}</p>
                <p class="mt-1 text-2xl font-bold text-status-danger">−{{ number_format($kpis['this_month_expense']['value'], 2) }}</p>
                @if ($kpis['this_month_expense']['delta'] !== null)
                    <p class="mt-1 text-xs {{ $kpis['this_month_expense']['delta'] >= 0 ? 'text-status-warning' : 'text-status-success' }}">
                        {{ $kpis['this_month_expense']['delta'] >= 0 ? '↑' : '↓' }} {{ abs($kpis['this_month_expense']['delta']) }}% vs prev
                    </p>
                @endif
            </div>
            <div class="border border-border bg-white p-4 shadow-sm">
                <p class="text-[11px] font-semibold uppercase tracking-wide text-text-muted">{{ __('accounting.dashboard.this_month_net') }}</p>
                <p class="mt-1 text-2xl font-bold text-text">{{ number_format($kpis['this_month_net']['value'], 2) }}</p>
                @if ($kpis['this_month_net']['delta'] !== null)
                    <p class="mt-1 text-xs {{ $kpis['this_month_net']['delta'] >= 0 ? 'text-status-success' : 'text-status-danger' }}">
                        {{ $kpis['this_month_net']['delta'] >= 0 ? '↑' : '↓' }} {{ abs($kpis['this_month_net']['delta']) }}% vs prev
                    </p>
                @endif
            </div>
            <div class="border border-border bg-white p-4 shadow-sm">
                <p class="text-[11px] font-semibold uppercase tracking-wide text-text-muted">{{ __('accounting.dashboard.fy_income') }}</p>
                <p class="mt-1 text-2xl font-bold text-brand-primary">{{ number_format($kpis['fy_income']['value'], 2) }}</p>
                <p class="mt-1 text-xs text-text-muted">{{ $kpis['fy_income']['count'] }} txns</p>
            </div>
        </div>

        {{-- Charts row --}}
        <div class="grid gap-4 lg:grid-cols-3">
            <div class="border border-border bg-white p-4 shadow-sm lg:col-span-2">
                <h2 class="mb-2 text-sm font-semibold text-text">{{ __('accounting.dashboard.income_trend') }}</h2>
                <x-chart.line id="accounting-dashboard-trend" :data="$lineData" :height="280" :ariaLabel="__('accounting.dashboard.income_trend')" />
            </div>
            <div class="border border-border bg-white p-4 shadow-sm">
                <h2 class="mb-2 text-sm font-semibold text-text">{{ __('accounting.dashboard.category_breakdown') }}</h2>
                <x-chart.donut id="accounting-dashboard-breakdown" :data="$donutData" :height="280" :ariaLabel="__('accounting.dashboard.category_breakdown')" />
            </div>
        </div>

        {{-- Recent transactions --}}
        <div class="border border-border bg-white shadow-sm">
            <div class="flex items-center justify-between border-b border-border px-4 py-2.5">
                <h2 class="text-sm font-semibold text-text">{{ __('accounting.dashboard.recent_transactions') }}</h2>
                <a href="{{ $r('admin.accounting.transactions.index') }}"
                   class="text-xs font-semibold text-brand-primary hover:underline">
                    {{ __('accounting.dashboard.view_all') }} →
                </a>
            </div>
            <div class="divide-y divide-border">
                @forelse ($recent as $t)
                    @php
                        $isIncome = $t->type === 'income';
                        $isMirror = $t->source === 'membership_payment';
                    @endphp
                    <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5 text-sm">
                        <div>
                            <p class="font-semibold text-text">
                                {{ $t->occurred_on?->format('Y-m-d') }} ·
                                {{ $t->category?->name_en ?? '—' }}
                                @if ($isMirror)
                                    <span class="ml-1 text-xs text-text-muted">
                                        {{ __('accounting.transactions.mirror_inline', ['id' => $t->source_payment_id ?? '?']) }}
                                    </span>
                                @endif
                            </p>
                            <p class="text-xs text-text-muted">{{ $t->payee_or_payer ?? '—' }}</p>
                        </div>
                        <span class="font-semibold {{ $isIncome ? 'text-status-success' : 'text-status-danger' }}">
                            {{ $isIncome ? '+' : '−' }}{{ number_format((float) $t->amount_npr, 2) }}
                        </span>
                    </div>
                @empty
                    <p class="px-4 py-4 text-sm text-text-muted">{{ __('accounting.empty.transactions') }}</p>
                @endforelse
            </div>
        </div>
    @endif
</div>
