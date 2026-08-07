@extends('layouts.public')

@section('title', __('notices.public.index.title'))

@section('content')
    {{-- Page header --}}
    <section class="bg-surface px-4 py-8 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-5xl">
            <h1 class="font-display text-3xl font-bold text-text sm:text-4xl">{{ __('notices.public.index.heading') }}</h1>
            <p class="mt-2 text-base text-text-muted">{{ __('notices.public.index.subheading') }}</p>
        </div>
    </section>

    {{-- Notices List --}}
    <section class="relative bg-surface px-3 py-8 sm:px-6 sm:py-12 lg:px-8">
        {{-- Decorative Element --}}
        <div class="absolute right-0 top-0 h-96 w-96 -translate-y-1/2 translate-x-1/2 rounded-full bg-brand-primary/5 blur-3xl"></div>

        <div class="relative mx-auto max-w-5xl">
            {{-- Filter Toggle --}}
            <div class="mb-8 flex items-center justify-center gap-3">
                <span class="text-sm font-semibold text-text">{{ __('notices.public.index.valid_toggle') }}</span>
                <div class="inline-flex items-center gap-1 rounded-xl border-2 border-border bg-white p-1">
                    <a href="{{ route('public.notices', ['valid_only' => 1]) }}"
                       class="rounded-lg px-5 py-2 text-sm font-bold transition @if ($onlyValid) bg-gradient-to-r from-brand-primary to-brand-secondary text-white shadow-lg @else text-text hover:text-brand-primary @endif">
                        {{ __('notices.public.index.filter_active') }}
                    </a>
                    <a href="{{ route('public.notices', ['valid_only' => 0]) }}"
                       class="rounded-lg px-5 py-2 text-sm font-bold transition @if (!$onlyValid) bg-gradient-to-r from-brand-primary to-brand-secondary text-white shadow-lg @else text-text hover:text-brand-primary @endif">
                        {{ __('notices.public.index.filter_all') }}
                    </a>
                </div>
            </div>

            {{-- Notice Cards --}}
            <div class="space-y-5">
                @forelse ($notices as $notice)
                    <article class="card-hover group relative overflow-hidden">
                        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border bg-surface px-6 py-3 text-xs">
                            <div class="flex items-center gap-2">
                                <span class="chip-primary">
                                    <svg class="h-3.5 w-3.5" fill="currentColor" viewBox="0 0 20 20">
                                        <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd"></path>
                                    </svg>
                                    {{ __('notices.public.index.notice_label') }}
                                </span>
                                @if ($notice['valid_to'])
                                    <span class="badge-accent">
                                        {{ __('notices.public.index.valid_until', ['date' => \Illuminate\Support\Carbon::parse($notice['valid_to'])->translatedFormat('M d, Y')]) }}
                                    </span>
                                @endif
                            </div>
                            <time datetime="{{ $notice['published_at'] }}" class="text-text-muted">
                                {{ $notice['published_at'] ? \Illuminate\Support\Carbon::parse($notice['published_at'])->diffForHumans() : '—' }}
                            </time>
                        </div>
                        <div class="p-6">
                            <h2 class="font-display text-xl font-bold text-text">
                                <a href="{{ route('public.notices.show', $notice['id']) }}" class="hover:text-brand-primary">
                                    {{ $notice['title'] }}
                                </a>
                            </h2>
                            @if ($notice['summary'])
                                <p class="mt-3 line-clamp-3 text-sm leading-relaxed text-text-muted">{{ $notice['summary'] }}</p>
                            @endif
                            <div class="mt-5 flex items-center justify-between border-t border-border pt-4">
                                <a href="{{ route('public.notices.show', $notice['id']) }}" class="inline-flex items-center gap-2 font-bold text-brand-primary hover:underline">
                                    {{ __('notices.public.index.view') }}
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                                    </svg>
                                </a>
                                <span class="text-xs text-text-muted">{{ $notice['channel_labels'] }}</span>
                            </div>
                        </div>
                        {{-- Decorative accent --}}
                        <div class="absolute bottom-0 left-0 h-1 w-0 bg-brand-primary transition-all duration-300 group-hover:w-full"></div>
                    </article>
                @empty
                    <div class="card rounded-xl border-2 border-dashed p-16 text-center">
                        <svg class="mx-auto h-16 w-16 text-text-muted/50" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                        </svg>
                        <h2 class="mt-4 text-2xl font-bold text-text">{{ __('notices.public.index.empty_title') }}</h2>
                        <p class="mt-2 text-base text-text-muted">{{ __('notices.public.index.empty_body') }}</p>
                    </div>
                @endforelse
            </div>

            {{-- Pagination --}}
            <div class="mt-12 flex flex-wrap items-center justify-center gap-4">
                @if ($prevCursor)
                    <a href="{{ route('public.notices', array_filter(['cursor' => $prevCursor, 'valid_only' => $onlyValid ? 1 : 0])) }}"
                       class="inline-flex items-center gap-2 rounded-xl border-2 border-slate-200 bg-white px-6 py-3 font-bold text-slate-700 shadow-sm transition-all hover:-translate-y-0.5 hover:border-brand-primary hover:text-brand-primary">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 17l-5-5m0 0l5-5m-5 5h12"/>
                        </svg>
                        {{ __('notices.public.index.previous') }}
                    </a>
                @endif
                @if ($nextCursor)
                    <a href="{{ route('public.notices', array_filter(['cursor' => $nextCursor, 'valid_only' => $onlyValid ? 1 : 0])) }}"
                       class="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-brand-primary to-brand-secondary px-6 py-3 font-bold text-white shadow-lg shadow-brand-primary/20 transition-all hover:-translate-y-0.5 hover:shadow-xl">
                        {{ __('notices.public.index.next') }}
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"/>
                        </svg>
                    </a>
                @endif
            </div>
        </div>
    </section>
@endsection
