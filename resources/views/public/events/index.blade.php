@extends('layouts.public')

@section('title', __('events.public.index.title'))

@php
    $locale = app()->getLocale();
@endphp

@section('content')
    {{-- Page header --}}
    <section class="bg-surface px-4 py-8 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-6xl">
            <h1 class="font-display text-3xl font-bold text-text sm:text-4xl">{{ __('events.public.index.heading') }}</h1>
            <p class="mt-2 text-base text-text-muted">{{ __('events.public.index.subheading') }}</p>
        </div>
    </section>

    {{-- Filters --}}
    <section class="relative bg-surface px-3 py-4 sm:px-6 sm:py-5 lg:px-8">
        <div class="relative mx-auto max-w-6xl">
            <div class="flex flex-wrap items-center justify-between gap-2 py-2">
                <div class="flex flex-wrap items-center gap-2 sm:gap-3">
                    <a href="{{ route('public.events') }}"
                       class="group flex items-center gap-1.5 rounded-full px-4 py-2 text-sm font-bold transition-all duration-300 sm:gap-2 sm:px-6 sm:py-3 sm:text-base @if (!$currentCategory) bg-brand-primary text-white shadow-lg @else bg-surface text-text hover:bg-border @endif">
                        @if (!$currentCategory)
                            <svg class="h-4 w-4" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path>
                            </svg>
                        @endif
                        {{ __('events.public.index.filter_all') }}
                    </a>
                    @foreach ($categories as $category)
                        <a href="{{ route('public.events', ['category' => $category->slug]) }}"
                           class="group flex items-center gap-1.5 rounded-full px-4 py-2 text-sm font-bold transition-all duration-300 sm:gap-2 sm:px-6 sm:py-3 sm:text-base @if ($currentCategory === $category->slug) bg-brand-primary text-white shadow-lg @else bg-surface text-text hover:bg-border @endif">
                            @if ($currentCategory === $category->slug)
                                <svg class="h-4 w-4" fill="currentColor" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path>
                                </svg>
                            @endif
                            {{ $category->localizedName($locale) }}
                        </a>
                    @endforeach
                </div>
                <div class="chip-primary">
                    <svg class="h-4 w-4 text-brand-primary" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M6 2a1 1 0 00-1 1v1H4a2 2 0 00-2 2v10a2 2 0 002 2h12a2 2 0 002-2V6a2 2 0 00-2-2h-1V3a1 1 0 10-2 0v1H7V3a1 1 0 00-1-1zm0 5a1 1 0 000 2h8a1 1 0 100-2H6z" clip-rule="evenodd"></path>
                    </svg>
                    <p class="text-sm font-bold text-brand-primary">
                        {{ __('events.public.index.result_count', ['count' => count($events)]) }}
                    </p>
                </div>
            </div>
        </div>
    </section>

    {{-- Events Grid --}}
    <section class="relative overflow-hidden bg-surface px-3 pb-16 pt-6 sm:px-6 sm:pb-20 sm:pt-8 lg:px-8 lg:pb-24">
        <div class="absolute left-0 bottom-0 h-96 w-96 -translate-x-1/2 translate-y-1/2 rounded-full bg-brand-accent/5 blur-3xl"></div>

        <div class="relative mx-auto max-w-6xl">
            <div class="flex flex-wrap justify-center gap-6 lg:gap-8">
                @forelse ($events as $item)
                    @php
                        $startsAt = $item['starts_at'] ? \Illuminate\Support\Carbon::parse($item['starts_at']) : null;
                        $endsAt = $item['ends_at'] ? \Illuminate\Support\Carbon::parse($item['ends_at']) : null;
                    @endphp
                    <article class="card-hover group relative flex w-full max-w-none sm:max-w-[340px] flex-col overflow-hidden rounded-2xl shadow-2xl transition-all duration-700 hover:-translate-y-2 sm:rounded-[2rem]">
                        {{-- Image Section --}}
                        @if ($item['hero_url'])
                            <div class="relative aspect-[16/9] w-full overflow-hidden bg-surface">
                                <img src="{{ $item['hero_url'] }}"
                                     alt="{{ $item['title'] }}"
                                     class="h-full w-full object-cover transition-transform duration-700 group-hover:scale-110" loading="lazy">
                                <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent opacity-0 transition-opacity duration-500 group-hover:opacity-100"></div>

                                {{-- Date Badge on Image --}}
                                @if ($startsAt)
                                    <div class="absolute right-4 top-4 flex flex-col items-center rounded-xl bg-white/95 px-3 py-2 shadow-lg backdrop-blur-sm">
                                        <span class="text-xs font-bold uppercase text-brand-primary">{{ $startsAt->translatedFormat('M') }}</span>
                                        <span class="text-2xl font-bold leading-none text-text">{{ $startsAt->format('d') }}</span>
                                    </div>
                                @endif

                                {{-- Category Badges --}}
                                <div class="absolute left-4 top-4 flex flex-wrap gap-2">
                                    @foreach ($item['categories'] as $category)
                                        <span class="badge-primary bg-white/90 backdrop-blur-sm shadow-lg">
                                            {{ $category['name'] }}
                                        </span>
                                    @endforeach
                                </div>
                            </div>
                        @else
                            <div class="relative aspect-[16/9] w-full bg-gradient-to-br from-brand-primary/10 to-brand-secondary/10">
                                <div class="flex h-full w-full items-center justify-center">
                                    <svg class="h-16 w-16 text-brand-primary/30" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                    </svg>
                                </div>
                                @if ($startsAt)
                                    <div class="absolute right-4 top-4 flex flex-col items-center rounded-xl bg-white/95 px-3 py-2 shadow-lg">
                                        <span class="text-xs font-bold uppercase text-brand-primary">{{ $startsAt->translatedFormat('M') }}</span>
                                        <span class="text-2xl font-bold leading-none text-text">{{ $startsAt->format('d') }}</span>
                                    </div>
                                @endif
                                <div class="absolute left-4 top-4 flex flex-wrap gap-2">
                                    @foreach ($item['categories'] as $category)
                                        <span class="badge-primary shadow-lg">{{ $category['name'] }}</span>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        {{-- Content Section --}}
                        <div class="flex flex-1 flex-col justify-between gap-4 p-5 sm:gap-5 sm:p-6">
                            <div class="space-y-3">
                                {{-- Date & Time --}}
                                @if ($startsAt)
                                    <div class="chip-primary">
                                        <svg class="h-4 w-4 text-brand-primary" fill="currentColor" viewBox="0 0 20 20">
                                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm1-12a1 1 0 10-2 0v4a1 1 0 00.293.707l2.828 2.829a1 1 0 101.415-1.415L11 9.586V6z" clip-rule="evenodd"></path>
                                        </svg>
                                        <time datetime="{{ $item['starts_at'] }}" class="text-xs font-bold text-brand-primary">
                                            {{ $startsAt->translatedFormat('M d, Y \a\t g:i A') }}
                                        </time>
                                    </div>
                                @endif

                                <h2 class="font-display text-xl font-bold leading-tight text-text transition-colors duration-300 group-hover:text-brand-primary">
                                    <a href="{{ route('public.events.show', $item['slug']) }}" class="block line-clamp-2 hover:underline">
                                        {{ $item['title'] }}
                                    </a>
                                </h2>

                                @if ($item['venue'])
                                    <div class="flex items-center gap-1.5 text-sm text-text-muted">
                                        <svg class="h-4 w-4 shrink-0 text-brand-primary/60" fill="currentColor" viewBox="0 0 20 20">
                                            <path fill-rule="evenodd" d="M5.05 4.05a7 7 0 119.9 9.9L10 18.9l-4.95-4.95a7 7 0 010-9.9zM10 11a2 2 0 100-4 2 2 0 000 4z" clip-rule="evenodd"></path>
                                        </svg>
                                        <span class="line-clamp-1">{{ $item['venue'] }}</span>
                                    </div>
                                @endif

                                @if ($item['summary'])
                                    <p class="text-sm leading-relaxed text-text-muted line-clamp-2">{{ $item['summary'] }}</p>
                                @endif
                            </div>

                            <div class="flex items-center gap-2 border-t border-border pt-4">
                                <a href="{{ route('public.events.show', $item['slug']) }}" class="group/btn inline-flex flex-1 items-center justify-center gap-2 rounded-xl bg-brand-primary px-4 py-2.5 text-sm font-bold text-white shadow-lg transition-all duration-300 hover:-translate-y-1 hover:shadow-xl">
                                    {{ __('events.public.index.read_more') }}
                                    <svg class="h-5 w-5 transition-transform duration-300 group-hover/btn:translate-x-1" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"/>
                                    </svg>
                                </a>
                            </div>
                        </div>
                        <div class="absolute left-0 top-0 h-1 w-0 bg-brand-primary transition-all duration-700 group-hover:w-full"></div>
                    </article>
                @empty
                    <div class="card w-full max-w-[300px] rounded-[2rem] border-2 border-dashed p-10 text-center">
                        <svg class="mx-auto h-20 w-20 text-text-muted/50" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                        </svg>
                        <h2 class="mt-6 font-display text-2xl font-bold text-text">{{ __('events.public.index.empty_title') }}</h2>
                        <p class="mt-3 text-base text-text-muted">{{ __('events.public.index.empty_body') }}</p>
                    </div>
                @endforelse
            </div>

            {{-- Pagination --}}
            @if ($prevCursor || $nextCursor)
                <div class="mt-12 flex flex-wrap items-center justify-center gap-4">
                    @if ($prevCursor)
                        <a href="{{ route('public.events', array_filter(['cursor' => $prevCursor, 'category' => $currentCategory])) }}"
                           class="group inline-flex items-center gap-3 rounded-xl border-2 border-slate-200 bg-white px-7 py-4 font-bold text-slate-700 shadow-lg shadow-slate-900/5 transition-all duration-300 hover:-translate-y-1 hover:border-brand-primary hover:text-brand-primary hover:shadow-xl">
                            <svg class="h-5 w-5 transition-transform duration-300 group-hover:-translate-x-1" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 17l-5-5m0 0l5-5m-5 5h12"/>
                            </svg>
                            {{ __('events.public.index.previous') }}
                        </a>
                    @endif
                    @if ($nextCursor)
                        <a href="{{ route('public.events', array_filter(['cursor' => $nextCursor, 'category' => $currentCategory])) }}"
                           class="group inline-flex items-center gap-3 rounded-xl bg-gradient-to-r from-brand-primary to-brand-secondary px-7 py-4 font-bold text-white shadow-xl shadow-brand-primary/20 transition-all duration-300 hover:-translate-y-1 hover:shadow-2xl hover:shadow-brand-primary/30">
                            {{ __('events.public.index.next') }}
                            <svg class="h-5 w-5 transition-transform duration-300 group-hover:translate-x-1" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"/>
                            </svg>
                        </a>
                    @endif
                </div>
            @endif
        </div>
    </section>
@endsection
