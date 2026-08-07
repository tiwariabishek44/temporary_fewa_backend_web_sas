@extends('layouts.public')

@section('title', __('nav.public.media'))

@php
    $isNepali = app()->getLocale() === 'ne';
@endphp

@section('content')
    {{-- Page header --}}
    <section class="bg-surface px-4 py-8 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-7xl">
            <h1 class="font-display text-3xl font-bold text-text sm:text-4xl">{{ $isNepali ? __('media.public.hero.heading_ne') : __('media.public.hero.heading') }}</h1>
            <p class="mt-2 text-base text-text-muted">{{ $isNepali ? __('media.public.hero.copy_ne') : __('media.public.hero.copy') }}</p>
        </div>
    </section>

    {{-- Albums Grid --}}
    <section class="relative bg-surface px-4 py-16 sm:px-6 lg:px-8">
        {{-- Decorative Element --}}
        <div class="absolute right-0 top-0 h-96 w-96 -translate-y-1/2 translate-x-1/2 rounded-full bg-brand-secondary/5 blur-3xl"></div>

        <div class="relative mx-auto max-w-7xl">
            @if (count($albums) > 0)
                <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($albums as $album)
                        @php
                            $slugSource = $album['title'] ?? $album['title_ne'] ?? 'album';
                            $slug = \Illuminate\Support\Str::slug($slugSource) ?: 'album';
                        @endphp
                        <article class="card-hover group relative flex flex-col overflow-hidden">
                            <a href="{{ route('public.media.show', [$album['id'].'-'.$slug]) }}" class="flex flex-col h-full">
                                <div class="relative aspect-square overflow-hidden bg-surface">
                                    @if (!empty($album['cover_url']))
                                        <img src="{{ $album['cover_url'] }}" alt="{{ $album['title'] }}" class="h-full w-full object-cover transition-transform duration-500 group-hover:scale-105" loading="lazy">
                                    @else
                                        <div class="flex h-full w-full items-center justify-center bg-gradient-to-br from-brand-primary/10 to-brand-secondary/10 text-5xl font-bold text-brand-primary">
                                            {{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($album['title'] ?? ($album['title_ne'] ?? 'A'), 0, 1)) }}
                                        </div>
                                    @endif
                                    @if ($album['is_featured'])
                                        <span class="badge-primary absolute left-4 top-4 shadow-lg">
                                            {{ __('media.public.labels.featured') }}
                                        </span>
                                    @endif
                                </div>
                                <div class="flex flex-1 flex-col gap-3 p-6">
                                    <h2 class="line-clamp-2 font-display text-lg font-bold text-text">
                                        {{ $album['title'] }}
                                    </h2>
                                    @if (!empty($album['description']))
                                        <p class="line-clamp-3 text-sm text-text-muted">
                                            {{ $album['description'] }}
                                        </p>
                                    @endif
                                    <div class="mt-auto flex items-center justify-between border-t border-border pt-3 text-xs text-text-muted">
                                        <span class="font-semibold">{{ trans_choice('media.public.labels.items', $album['items_count'], ['count' => $album['items_count']]) }}</span>
                                        @if (!empty($album['published_at']))
                                            <span>{{ \Illuminate\Support\Carbon::parse($album['published_at'])->translatedFormat('M j, Y') }}</span>
                                        @endif
                                    </div>
                                </div>
                            </a>
                            {{-- Decorative accent --}}
                            <div class="absolute bottom-0 left-0 h-1 w-0 bg-brand-primary transition-all duration-300 group-hover:w-full"></div>
                        </article>
                    @endforeach
                </div>

                <div class="mt-12 flex flex-wrap items-center justify-center gap-4">
                    @if ($pagination['prev'])
                        <a href="{{ request()->fullUrlWithQuery(['cursor' => $pagination['prev']]) }}" class="inline-flex items-center gap-2 rounded-xl border-2 border-slate-200 bg-white px-6 py-3 font-bold text-slate-700 shadow-sm transition-all hover:-translate-y-0.5 hover:border-brand-primary hover:text-brand-primary">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 17l-5-5m0 0l5-5m-5 5h12"/>
                            </svg>
                            {{ __('media.public.pagination.previous') }}
                        </a>
                    @endif
                    @if ($pagination['next'])
                        <a href="{{ request()->fullUrlWithQuery(['cursor' => $pagination['next']]) }}" class="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-brand-primary to-brand-secondary px-6 py-3 font-bold text-white shadow-lg shadow-brand-primary/20 transition-all hover:-translate-y-0.5 hover:shadow-xl">
                            {{ __('media.public.pagination.next') }}
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"/>
                            </svg>
                        </a>
                    @endif
                </div>
            @else
                <div class="card rounded-xl border-2 border-dashed p-16 text-center">
                    <svg class="mx-auto h-20 w-20 text-text-muted/50" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                    </svg>
                    <h2 class="mt-4 font-display text-2xl font-bold text-text">
                        {{ $isNepali ? __('media.public.empty.heading_ne') : __('media.public.empty.heading') }}
                    </h2>
                    <p class="mt-2 text-base text-text-muted">
                        {{ $isNepali ? __('media.public.empty.copy_ne') : __('media.public.empty.copy') }}
                    </p>
                </div>
            @endif
        </div>
    </section>
@endsection
