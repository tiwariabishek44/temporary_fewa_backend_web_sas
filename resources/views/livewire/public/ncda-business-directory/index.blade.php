@php
    $locale = app()->getLocale();
    $localeKey = $locale === 'ne' ? 'name_ne' : 'name_en';
@endphp

<div class="mx-auto max-w-6xl px-4 pb-20 pt-6 sm:px-6 sm:py-10 lg:px-8">
    <header class="mb-5 sm:mb-6">
        <h1 class="font-display text-2xl font-semibold leading-tight text-text sm:text-3xl">{{ __('ncda_business_directory.public.title') }}</h1>
        <p class="mt-2 text-sm leading-relaxed text-text-muted">{{ __('ncda_business_directory.public.subtitle') }}</p>
    </header>

    <form wire:submit.prevent class="mb-6 grid grid-cols-1 gap-3 rounded-2xl border border-border bg-white p-3 shadow-sm sm:grid-cols-2 lg:grid-cols-4 lg:p-4" role="search">
        <label for="bd-search" class="sr-only">{{ __('ncda_business_directory.public.search_placeholder') }}</label>
        <input
            id="bd-search"
            type="search"
            wire:model.live.debounce.500ms="search"
            placeholder="{{ __('ncda_business_directory.public.search_placeholder') }}"
            aria-label="{{ __('ncda_business_directory.public.search_placeholder') }}"
            class="min-h-11 w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-text outline-none transition focus:border-brand-primary focus:ring-2 focus:ring-brand-primary/20"
        >

        <label for="bd-province" class="sr-only">{{ __('ncda_business_directory.public.province') }}</label>
        <select id="bd-province" wire:model.live="province_id" class="min-h-11 w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-text outline-none transition focus:border-brand-primary focus:ring-2 focus:ring-brand-primary/20" aria-label="{{ __('ncda_business_directory.public.province') }}">
            <option value="">{{ __('ncda_business_directory.public.any_province') }}</option>
            @foreach ($provinces as $province)
                <option value="{{ $province->id }}">
                    {{ $province->{$localeKey} ?: $province->name_en }}
                </option>
            @endforeach
        </select>

        <label for="bd-district" class="sr-only">{{ __('ncda_business_directory.public.district') }}</label>
        <select id="bd-district" wire:model.live="district_id" class="min-h-11 w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-text outline-none transition disabled:bg-surface disabled:text-text-muted focus:border-brand-primary focus:ring-2 focus:ring-brand-primary/20" aria-label="{{ __('ncda_business_directory.public.district') }}" @if (! $province_id) disabled @endif>
            <option value="">{{ __('ncda_business_directory.public.any_district') }}</option>
            @foreach ($districts as $district)
                <option value="{{ $district->id }}">
                    {{ $district->{$localeKey} ?: $district->name_en }}
                </option>
            @endforeach
        </select>

        <label for="bd-local-level" class="sr-only">{{ __('ncda_business_directory.public.local_level') }}</label>
        <select id="bd-local-level" wire:model.live="local_level_id" class="min-h-11 w-full rounded-xl border border-border bg-white px-3 py-2.5 text-sm text-text outline-none transition disabled:bg-surface disabled:text-text-muted focus:border-brand-primary focus:ring-2 focus:ring-brand-primary/20" aria-label="{{ __('ncda_business_directory.public.local_level') }}" @if (! $district_id) disabled @endif>
            <option value="">{{ __('ncda_business_directory.public.any_local_level') }}</option>
            @foreach ($localLevels as $local)
                <option value="{{ $local->id }}">
                    {{ $local->{$localeKey} ?: $local->name_en }}
                </option>
            @endforeach
        </select>
    </form>

    @if ($listings->isEmpty())
        <div class="rounded-2xl border border-dashed border-border bg-white px-5 py-14 text-center text-sm leading-relaxed text-text-muted">
            {{ __('ncda_business_directory.public.empty') }}
        </div>
    @else
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($listings as $listing)
                <a
                    href="{{ route('public.ncda-business-directory.show', $listing) }}"
                    class="block rounded-2xl border border-border bg-white p-4 shadow-sm transition hover:-translate-y-0.5 hover:border-brand-primary/50 hover:shadow-md"
                    data-testid="business-card"
                >
                    <h2 class="break-words text-lg font-semibold leading-snug text-text">{{ $listing->business_name }}</h2>
                    <p class="mt-2 text-sm leading-relaxed text-text-muted">
                        @php
                            $parts = array_filter([
                                $listing->localLevel?->{$localeKey} ?: $listing->localLevel?->name_en,
                                $listing->district?->{$localeKey} ?: $listing->district?->name_en,
                                $listing->province?->{$localeKey} ?: $listing->province?->name_en,
                            ]);
                        @endphp
                        {{ implode(', ', $parts) }}
                    </p>
                    @if ($listing->phone_primary)
                        <p class="mt-2 text-sm font-medium text-brand-primary">{{ $listing->phone_primary }}</p>
                    @endif
                </a>
            @endforeach
        </div>

        <div class="mt-6 overflow-x-auto pb-2">
            {{ $listings->links() }}
        </div>
    @endif
</div>
