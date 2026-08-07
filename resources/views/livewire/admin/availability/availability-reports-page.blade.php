<div class="mx-auto space-y-6 py-6 md:max-w-5xl">
    <x-admin.mobile.header :title="$network->title(app()->getLocale())" :eyebrow="__('availability.reports_title')" :eyebrow-href="route('admin.availability.index')">
        <a href="{{ $exportUrl }}"
           class="inline-block bg-brand-primary px-4 py-1.5 text-sm text-white hover:bg-brand-primary/90">
            {{ __('availability.reports_download_csv') }}
        </a>
    </x-admin.mobile.header>

    <div class="hidden items-center justify-between md:flex">
        <h1 class="text-xl font-semibold text-text">
            {{ $network->title(app()->getLocale()) }} — {{ __('availability.reports_title') }}
        </h1>
        <div class="flex items-center gap-3">
            <a href="{{ route('admin.availability.index') }}"
               class="border border-border px-4 py-1.5 text-sm text-text-muted hover:text-text">
                {{ __('availability.back_to_list') }}
            </a>
            <a href="{{ $exportUrl }}"
               class="bg-brand-primary px-4 py-1.5 text-sm text-white hover:bg-brand-primary/90">
                {{ __('availability.reports_download_csv') }}
            </a>
        </div>
    </div>

    {{-- Coverage stat cards --}}
    <section class="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <div class="border border-border bg-surface p-4">
            <p class="text-[10px] font-bold uppercase tracking-wider text-text-muted">{{ __('availability.reports_coverage') }}</p>
            <p class="text-2xl font-bold text-status-success mt-1">{{ $coverage['coverage_pct'] }}%</p>
        </div>
        <div class="border border-border bg-surface p-4">
            <p class="text-[10px] font-bold uppercase tracking-wider text-text-muted">{{ __('availability.reports_covered_total') }}</p>
            <p class="text-2xl font-bold text-text mt-1">{{ $coverage['covered_districts'] }}/{{ $coverage['total_districts'] }}</p>
        </div>
    </section>

    {{-- Submission funnel stat cards --}}
    <div>
        <h2 class="text-sm font-semibold text-text mb-2">{{ __('availability.reports_funnel') }}</h2>
        <section class="grid grid-cols-1 gap-3 sm:grid-cols-4">
            <div class="border border-border bg-surface p-4">
                <p class="text-[10px] font-bold uppercase tracking-wider text-text-muted">{{ __('availability.reports_approved') }}</p>
                <p class="text-2xl font-bold text-text mt-1">{{ $funnel['approved'] }}</p>
            </div>
            <div class="border border-border bg-surface p-4">
                <p class="text-[10px] font-bold uppercase tracking-wider text-text-muted">{{ __('availability.reports_pending') }}</p>
                <p class="text-2xl font-bold text-text mt-1">{{ $funnel['pending'] }}</p>
            </div>
            <div class="border border-border bg-surface p-4">
                <p class="text-[10px] font-bold uppercase tracking-wider text-text-muted">{{ __('availability.reports_rejected') }}</p>
                <p class="text-2xl font-bold text-text mt-1">{{ $funnel['rejected'] }}</p>
            </div>
            <div class="border border-border bg-surface p-4">
                <p class="text-[10px] font-bold uppercase tracking-wider text-text-muted">{{ __('availability.reports_avg_approval') }}</p>
                <p class="text-2xl font-bold text-text mt-1">
                    {{ $funnel['avg_approval_hours'] !== null ? $funnel['avg_approval_hours'].'h' : '—' }}
                </p>
            </div>
        </section>
    </div>

    {{-- Coverage bar --}}
    <section class="border border-border bg-surface p-4">
        <p class="text-[10px] font-bold uppercase tracking-wider text-text-muted mb-2">{{ __('availability.reports_coverage') }}</p>
        <div class="h-2 bg-border">
            <div class="h-2 bg-brand-primary" style="width: {{ $coverage['coverage_pct'] }}%"></div>
        </div>
    </section>

    {{-- Gap districts --}}
    <section class="border border-border bg-surface">
        <div class="border-b border-border px-4 py-3">
            <h3 class="text-sm font-semibold text-text">{{ __('availability.reports_gap_districts') }}</h3>
        </div>
        @if (empty($coverage['gap_districts']))
            <div class="px-4 py-8 text-center">
                <p class="text-xs text-text-muted">{{ __('availability.reports_no_gaps') }}</p>
            </div>
        @else
            <ul class="divide-y divide-border/50">
                @foreach ($coverage['gap_districts'] as $district)
                    <li class="px-4 py-2.5 text-sm text-text">
                        {{ app()->getLocale() === 'ne' ? ($district['name_ne'] ?? $district['name_en']) : $district['name_en'] }}
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</div>
