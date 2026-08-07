@extends('layouts.public')

@section('title', $news['title'] ?? __('news.public.show.title'))

@section('content')
    <article class="bg-surface py-16">
        <div class="mx-auto max-w-4xl px-3 sm:px-6">
            <nav class="mb-6 text-sm text-text-muted">
                <a href="{{ route('public.news') }}" class="text-brand-primary hover:underline">
                    {{ __('news.public.show.back_to_list') }}
                </a>
            </nav>

            <header class="mb-8">
                <h1 class="font-display text-2xl font-semibold leading-snug text-text sm:text-3xl md:text-4xl">{{ $news['title'] }}</h1>
                <div class="mt-4 flex flex-wrap items-center gap-3 text-xs text-text-muted">
                    <time datetime="{{ $news['published_at'] }}">
                        {{ $news['published_at'] ? \Illuminate\Support\Carbon::parse($news['published_at'])->translatedFormat('M d, Y') : '—' }}
                    </time>
                    <span>•</span>
                    <span>{{ __('news.public.show.read_time') }}</span>
                </div>
                @if (!empty($news['categories']))
                    <div class="mt-4 flex flex-wrap gap-2">
                        @foreach ($news['categories'] as $category)
                            <span class="rounded-full bg-white px-3 py-1 text-xs font-semibold text-brand-primary">
                                {{ $category['name'] }}
                            </span>
                        @endforeach
                    </div>
                @endif
            </header>

            @if ($news['hero_url'])
                <div class="overflow-hidden rounded-3xl">
                    <img src="{{ $news['hero_url'] }}" alt="{{ $news['title'] }}" class="w-full object-cover" loading="lazy">
                </div>
            @endif

            <div class="prose prose-base mt-8 max-w-none text-text">{!! clean($news['body']) !!}</div>

            @if (!empty($news['attachments']))
                <section class="mt-12 border-t border-border pt-8">
                    <h2 class="text-lg font-semibold text-text">{{ __('news.public.show.attachments') }}</h2>
                    <div class="mt-6 grid gap-4 sm:grid-cols-2">
                        @foreach ($news['attachments'] as $attachment)
                            <a href="{{ $attachment['url'] }}" target="_blank" rel="noopener"
                               class="group flex items-center gap-3 rounded-2xl border border-border bg-white px-4 py-3 transition hover:border-brand-primary hover:bg-brand-primary/5">
                                <span class="flex h-10 w-10 items-center justify-center rounded-full bg-brand-primary/10 text-brand-primary">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" class="h-5 w-5">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 16v-8m0 0 3 3m-3-3-3 3" />
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M20 12a8 8 0 1 1-16 0 8 8 0 0 1 16 0Z" />
                                    </svg>
                                </span>
                                <div>
                                    <p class="text-sm font-semibold text-text group-hover:text-brand-primary">{{ $attachment['caption'] ?? __('news.public.show.attachment_download') }}</p>
                                </div>
                            </a>
                        @endforeach
                    </div>
                </section>
            @endif
        </div>
    </article>
@endsection
