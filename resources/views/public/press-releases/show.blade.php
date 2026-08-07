@extends('layouts.public')

@section('title', $pressRelease['title'] ?? __('press_releases.public.show.title'))

@section('content')
    <article class="bg-surface py-16">
        <div class="mx-auto max-w-4xl px-3 sm:px-6">
            <nav class="mb-6 text-sm text-text-muted">
                <a href="{{ route('public.press-releases') }}" class="text-brand-primary hover:underline">
                    {{ __('press_releases.public.show.back_to_list') }}
                </a>
            </nav>

            <header class="mb-8">
                <h1 class="font-display text-2xl font-semibold leading-snug text-text sm:text-3xl md:text-4xl">{{ $pressRelease['title'] }}</h1>
                <div class="mt-4 flex flex-wrap items-center gap-3 text-xs text-text-muted">
                    <time datetime="{{ $pressRelease['published_at'] }}">
                        {{ $pressRelease['published_at'] ? \Illuminate\Support\Carbon::parse($pressRelease['published_at'])->translatedFormat('M d, Y') : '—' }}
                    </time>
                    <span>•</span>
                    <span>{{ __('press_releases.public.show.read_time') }}</span>
                </div>
                @if (!empty($pressRelease['categories']))
                    <div class="mt-4 flex flex-wrap gap-2">
                        @foreach ($pressRelease['categories'] as $category)
                            <span class="rounded-full bg-white px-3 py-1 text-xs font-semibold text-brand-primary">
                                {{ $category['name'] }}
                            </span>
                        @endforeach
                    </div>
                @endif

                @if ($pressRelease['source_organization'])
                    <div class="mt-4 inline-flex items-center gap-2 rounded-full bg-brand-primary/10 px-4 py-2 text-sm font-semibold text-brand-primary">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                        </svg>
                        {{ __('press_releases.public.show.source') }}: {{ $pressRelease['source_organization'] }}
                    </div>
                @endif
            </header>

            @if ($pressRelease['hero_url'])
                <div class="overflow-hidden rounded-3xl">
                    <img src="{{ $pressRelease['hero_url'] }}" alt="{{ $pressRelease['title'] }}" class="w-full object-cover" loading="lazy">
                </div>
            @endif

            <div class="prose prose-base mt-8 max-w-none text-text">{!! clean($pressRelease['body']) !!}</div>

            {{-- Official Document Download --}}
            @if ($pressRelease['official_document_url'])
                <section class="mt-10 rounded-2xl border-2 border-brand-primary/20 bg-brand-primary/5 p-6">
                    <div class="flex flex-col items-start gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div class="flex items-center gap-3">
                            <span class="flex h-12 w-12 items-center justify-center rounded-full bg-brand-primary/10 text-brand-primary">
                                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                                </svg>
                            </span>
                            <div>
                                <h3 class="text-sm font-bold text-text">{{ __('press_releases.public.show.official_document') }}</h3>
                                <p class="text-xs text-text-muted">PDF</p>
                            </div>
                        </div>
                        <a href="{{ $pressRelease['official_document_url'] }}" target="_blank" rel="noopener"
                           class="inline-flex items-center gap-2 rounded-xl bg-brand-primary px-5 py-2.5 text-sm font-bold text-white shadow-lg transition hover:-translate-y-0.5 hover:shadow-xl">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                            </svg>
                            {{ __('press_releases.public.show.download_pdf') }}
                        </a>
                    </div>
                </section>
            @endif

            {{-- Media Contact --}}
            @if ($pressRelease['contact'])
                <section class="mt-10 rounded-2xl border border-border bg-white p-6 shadow-sm">
                    <h2 class="text-lg font-semibold text-text">{{ __('press_releases.public.show.contact_heading') }}</h2>
                    <div class="mt-4 grid gap-4 sm:grid-cols-3">
                        @if ($pressRelease['contact']['name'])
                            <div>
                                <p class="text-xs font-semibold uppercase text-text-muted">Name</p>
                                <p class="mt-1 text-sm font-medium text-text">{{ $pressRelease['contact']['name'] }}</p>
                            </div>
                        @endif
                        @if ($pressRelease['contact']['email'])
                            <div>
                                <p class="text-xs font-semibold uppercase text-text-muted">Email</p>
                                <a href="mailto:{{ $pressRelease['contact']['email'] }}" class="mt-1 block text-sm font-medium text-brand-primary hover:underline">{{ $pressRelease['contact']['email'] }}</a>
                            </div>
                        @endif
                        @if ($pressRelease['contact']['phone'])
                            <div>
                                <p class="text-xs font-semibold uppercase text-text-muted">Phone</p>
                                <a href="tel:{{ $pressRelease['contact']['phone'] }}" class="mt-1 block text-sm font-medium text-brand-primary hover:underline">{{ $pressRelease['contact']['phone'] }}</a>
                            </div>
                        @endif
                    </div>
                </section>
            @endif

            {{-- Attachments --}}
            @if (!empty($pressRelease['attachments']))
                <section class="mt-12 border-t border-border pt-8">
                    <h2 class="text-lg font-semibold text-text">{{ __('press_releases.public.show.attachments') }}</h2>
                    <div class="mt-6 grid gap-4 sm:grid-cols-2">
                        @foreach ($pressRelease['attachments'] as $attachment)
                            <a href="{{ $attachment['url'] }}" target="_blank" rel="noopener"
                               class="group flex items-center gap-3 rounded-2xl border border-border bg-white px-4 py-3 transition hover:border-brand-primary hover:bg-brand-primary/5">
                                <span class="flex h-10 w-10 items-center justify-center rounded-full bg-brand-primary/10 text-brand-primary">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" class="h-5 w-5">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 16v-8m0 0 3 3m-3-3-3 3" />
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M20 12a8 8 0 1 1-16 0 8 8 0 0 1 16 0Z" />
                                    </svg>
                                </span>
                                <div>
                                    <p class="text-sm font-semibold text-text group-hover:text-brand-primary">{{ $attachment['caption'] ?? __('press_releases.public.show.attachment_download') }}</p>
                                </div>
                            </a>
                        @endforeach
                    </div>
                </section>
            @endif
        </div>
    </article>
@endsection
