{{--
    The public medicine library — GENERIC-FIRST (spec §9).

    This page used to list BRANDS against an empty `medicines` table. It now lists
    the 1,852 DIMS generics: the reference layer is the content NCDA actually has,
    and it is useful on its own (§1). Brands hang off each generic.

    NO ALPINE: the public layout ships only @vite(app.js) and Alpine arrives via
    Livewire, which this page renders none of. Everything here is a plain <form>.

    LANG KEYS ARE DOTTED, always. A bare __('Search') resolves to a lang GROUP file
    on a case-insensitive filesystem and returns the whole ARRAY, which blade then
    fatals on inside htmlspecialchars(). This repo has been bitten twice.
--}}
@extends('layouts.public')

@section('title', __('medicines.title'))

@section('content')
<div class="mx-auto max-w-6xl px-4 py-10">
    <div class="mb-6 flex flex-wrap items-baseline justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold text-text">{{ __('medicines.public.library_title') }}</h1>
            <p class="mt-1 text-sm text-text-muted">{{ __('medicines.public.library_intro') }}</p>
        </div>
        <a href="{{ route('frontend.medicines.definitions') }}"
           class="text-sm font-medium text-brand-primary hover:underline">
            {{ __('medicines.public.glossary_link') }}
        </a>
    </div>

    {{-- Search & filter.
         The filters submit SLUGS (?therapeutic=, ?systemic=), never database ids:
         this URL is public, shareable and crawlable. $selectedTher/$selectedSys are
         therefore slugs — including for a visitor who arrived on a legacy
         ?therapeutic_id= URL, which the controller maps back to its slug.
         ?unit= is deliberately gone: a dispensing unit is a BRAND fact and has no
         meaning in a library of molecules. --}}
    <form method="GET" action="{{ route('frontend.medicines.index') }}" class="mb-8 flex flex-wrap gap-3 items-end">
        <div class="flex-1 min-w-[180px]">
            <label for="q" class="block text-sm font-medium text-text-muted mb-1">{{ __('medicines.public.search') }}</label>
            <input id="q" type="text" name="q" value="{{ $q }}"
                placeholder="{{ __('medicines.public.search_generic_placeholder') }}"
                class="w-full rounded-lg border border-border bg-white px-3 py-2 text-sm text-text placeholder-text-muted focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
        </div>

        <div class="min-w-[160px]">
            <label for="systemic" class="block text-sm font-medium text-text-muted mb-1">{{ __('medicines.public.system') }}</label>
            <select id="systemic" name="systemic"
                class="w-full rounded-lg border border-border bg-white px-3 py-2 text-sm text-text focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                <option value="">{{ __('medicines.public.all_systems') }}</option>
                @foreach ($systemics as $s)
                    <option value="{{ $s->slug }}" @selected($selectedSys === $s->slug)>{{ $s->name }}</option>
                @endforeach
            </select>
        </div>

        <div class="min-w-[160px]">
            <label for="therapeutic" class="block text-sm font-medium text-text-muted mb-1">{{ __('medicines.public.therapeutic_class') }}</label>
            <select id="therapeutic" name="therapeutic"
                class="w-full rounded-lg border border-border bg-white px-3 py-2 text-sm text-text focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                <option value="">{{ __('medicines.public.all_classes') }}</option>
                @foreach ($therapeutics as $t)
                    <option value="{{ $t->slug }}" @selected($selectedTher === $t->slug)>{{ $t->name }}</option>
                @endforeach
            </select>
        </div>

        <button type="submit"
            class="rounded-lg bg-brand-primary px-5 py-2 text-sm font-medium text-white shadow-sm hover:bg-brand-primary/90">
            {{ __('medicines.public.search') }}
        </button>

        @if ($q || $selectedTher || $selectedSys)
            <a href="{{ route('frontend.medicines.index') }}"
               class="rounded-lg border border-border px-4 py-2 text-sm font-medium text-text hover:bg-surface">
                {{ __('medicines.public.clear') }}
            </a>
        @endif
    </form>

    @if ($generics->isEmpty())
        <p class="text-center text-text-muted py-12">{{ __('medicines.public.no_generics') }}</p>
    @else
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3" data-medicines-generic-grid>
            @foreach ($generics as $generic)
                <a href="{{ route('frontend.medicines.generic', $generic->slug) }}"
                   class="block rounded-xl border border-border bg-white p-4 shadow-sm transition hover:border-brand-primary/30 hover:shadow-md">
                    <h2 class="text-base font-semibold leading-tight text-text">{{ $generic->name }}</h2>

                    @if ($generic->primaryTherapeutic)
                        <p class="mt-0.5 text-sm text-text-muted">{{ $generic->primaryTherapeutic->name }}</p>
                    @endif

                    <div class="mt-3 flex flex-wrap items-center gap-2 text-xs">
                        {{-- "Not Classified" is a REAL grade carried by 568 generics, not
                             an absence — render it as the grade it is. Only a genuinely
                             null category (the 2 generics whose DIMS pregnancy_id names
                             a row that does not exist) shows nothing here. --}}
                        @if ($generic->pregnancyCategory)
                            <span class="rounded-full bg-surface px-2.5 py-0.5 text-text-muted">
                                {{ __('medicines.public.pregnancy_badge', ['code' => $generic->pregnancyCategory->code]) }}
                            </span>
                        @endif

                        {{-- $showBrands is the §7.3 `brands` gate. The count is not merely
                             hidden here — the controller does not even run the
                             withCount() when the flag withholds brands, so
                             `medicines_count` is absent rather than zero. --}}
                        @if ($showBrands && ($generic->medicines_count ?? 0) > 0)
                            <span class="rounded-full bg-brand-primary/10 px-2.5 py-0.5 text-brand-primary"
                                  data-brand-count>
                                {{ trans_choice('medicines.public.brand_count', $generic->medicines_count, ['count' => $generic->medicines_count]) }}
                            </span>
                        @endif
                    </div>
                </a>
            @endforeach
        </div>

        <div class="mt-8">
            {{ $generics->links() }}
        </div>
    @endif
</div>
@endsection
