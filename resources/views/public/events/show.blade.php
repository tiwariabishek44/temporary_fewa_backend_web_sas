@extends('layouts.public')

@section('title', $event['title'] ?? __('events.public.show.title'))

@php
    $startsAt = $event['starts_at'] ? \Illuminate\Support\Carbon::parse($event['starts_at']) : null;
    $endsAt = $event['ends_at'] ? \Illuminate\Support\Carbon::parse($event['ends_at']) : null;
@endphp

@section('content')
    <article class="bg-surface py-16">
        <div class="mx-auto max-w-4xl px-3 sm:px-6">
            <nav class="mb-6 text-sm text-text-muted">
                <a href="{{ route('public.events') }}" class="text-brand-primary hover:underline">
                    {{ __('events.public.show.back_to_list') }}
                </a>
            </nav>

            <header class="mb-8">
                <h1 class="font-display text-2xl font-semibold leading-snug text-text sm:text-3xl md:text-4xl">{{ $event['title'] }}</h1>

                @if (!empty($event['categories']))
                    <div class="mt-4 flex flex-wrap gap-2">
                        @foreach ($event['categories'] as $category)
                            <span class="rounded-full bg-white px-3 py-1 text-xs font-semibold text-brand-primary">
                                {{ $category['name'] }}
                            </span>
                        @endforeach
                    </div>
                @endif
            </header>

            @if ($event['hero_url'])
                <div class="overflow-hidden rounded-3xl">
                    <img src="{{ $event['hero_url'] }}" alt="{{ $event['title'] }}" class="w-full object-cover" loading="lazy">
                </div>
            @endif

            {{-- Event Details Card --}}
            <div class="mt-8 grid gap-4 rounded-2xl border border-border bg-white p-6 sm:grid-cols-2">
                @if ($startsAt)
                    <div class="flex items-start gap-3">
                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand-primary/10 text-brand-primary">
                            <svg class="h-5 w-5" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M6 2a1 1 0 00-1 1v1H4a2 2 0 00-2 2v10a2 2 0 002 2h12a2 2 0 002-2V6a2 2 0 00-2-2h-1V3a1 1 0 10-2 0v1H7V3a1 1 0 00-1-1zm0 5a1 1 0 000 2h8a1 1 0 100-2H6z" clip-rule="evenodd"></path>
                            </svg>
                        </div>
                        <div>
                            <p class="text-xs font-semibold uppercase text-text-muted">{{ __('events.public.show.date_time') }}</p>
                            <p class="mt-1 text-sm font-semibold text-text">{{ $startsAt->translatedFormat('M d, Y \a\t g:i A') }}</p>
                            @if ($endsAt)
                                <p class="text-xs text-text-muted">to {{ $endsAt->translatedFormat('M d, Y \a\t g:i A') }}</p>
                            @endif
                        </div>
                    </div>
                @endif

                @if ($event['venue'])
                    <div class="flex items-start gap-3">
                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand-primary/10 text-brand-primary">
                            <svg class="h-5 w-5" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M5.05 4.05a7 7 0 119.9 9.9L10 18.9l-4.95-4.95a7 7 0 010-9.9zM10 11a2 2 0 100-4 2 2 0 000 4z" clip-rule="evenodd"></path>
                            </svg>
                        </div>
                        <div>
                            <p class="text-xs font-semibold uppercase text-text-muted">{{ __('events.public.show.venue') }}</p>
                            @if ($event['venue_url'])
                                <a href="{{ $event['venue_url'] }}" target="_blank" rel="noopener" class="mt-1 text-sm font-semibold text-brand-primary hover:underline">
                                    {{ $event['venue'] }}
                                </a>
                            @else
                                <p class="mt-1 text-sm font-semibold text-text">{{ $event['venue'] }}</p>
                            @endif
                        </div>
                    </div>
                @endif

                @if ($event['capacity'])
                    <div class="flex items-start gap-3">
                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand-primary/10 text-brand-primary">
                            <svg class="h-5 w-5" fill="currentColor" viewBox="0 0 20 20">
                                <path d="M13 6a3 3 0 11-6 0 3 3 0 016 0zM18 8a2 2 0 11-4 0 2 2 0 014 0zM14 15a4 4 0 00-8 0v3h8v-3zM6 8a2 2 0 11-4 0 2 2 0 014 0zM16 18v-3a5.972 5.972 0 00-.75-2.906A3.005 3.005 0 0119 15v3h-3zM4.75 12.094A5.973 5.973 0 004 15v3H1v-3a3 3 0 013.75-2.906z"></path>
                            </svg>
                        </div>
                        <div>
                            <p class="text-xs font-semibold uppercase text-text-muted">{{ __('events.public.show.capacity') }}</p>
                            <p class="mt-1 text-sm font-semibold text-text">
                                {{ __('events.public.show.spots_remaining', ['count' => $event['capacity'] - $event['registered_count']]) }}
                            </p>
                        </div>
                    </div>
                @endif

            </div>

            {{-- Event Body --}}
            @if ($event['body'])
                <div class="prose prose-base mt-8 max-w-none text-text">{!! clean($event['body']) !!}</div>
            @endif

            {{-- Attachments --}}
            @if (!empty($event['attachments']))
                <section class="mt-12 border-t border-border pt-8">
                    <h2 class="text-lg font-semibold text-text">{{ __('events.public.show.attachments') }}</h2>
                    <div class="mt-6 grid gap-4 sm:grid-cols-2">
                        @foreach ($event['attachments'] as $attachment)
                            <a href="{{ $attachment['url'] }}" target="_blank" rel="noopener"
                               class="group flex items-center gap-3 rounded-2xl border border-border bg-white px-4 py-3 transition hover:border-brand-primary hover:bg-brand-primary/5">
                                <span class="flex h-10 w-10 items-center justify-center rounded-full bg-brand-primary/10 text-brand-primary">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" class="h-5 w-5">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 16v-8m0 0 3 3m-3-3-3 3" />
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M20 12a8 8 0 1 1-16 0 8 8 0 0 1 16 0Z" />
                                    </svg>
                                </span>
                                <div>
                                    <p class="text-sm font-semibold text-text group-hover:text-brand-primary">{{ $attachment['caption'] ?? __('events.public.show.attachment_download') }}</p>
                                </div>
                            </a>
                        @endforeach
                    </div>
                </section>
            @endif
        </div>
    </article>
@endsection
