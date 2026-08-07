    {{-- News / Press Releases / Downloads — responsive image-card grid (1 / 2 / 4 cols) --}}
    @php
        $newsItems = $home['latest_news']['items'] ?? [];
        $pressReleaseItems = $latestPressReleases ?? [];
    @endphp
    <section data-section="news_grid" class="bg-white px-4 py-14 sm:px-6 sm:py-20 lg:px-8">
        <div class="mx-auto max-w-7xl space-y-14">

            {{-- LATEST NEWS --}}
            <div>
                <div class="mb-6 flex items-end justify-between gap-4">
                    <div class="inline-block">
                        <h2 class="flex items-center gap-2 font-display text-2xl font-bold leading-tight text-text sm:text-3xl">
                            <svg class="h-6 w-6 text-brand-primary" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z"/></svg>
                            {{ __('home.cards.latest_news') }}
                        </h2>
                        <div class="mt-3 h-1.5 w-full rounded-full" style="background: linear-gradient(to right, var(--color-brand-primary), var(--color-brand-secondary));"></div>
                    </div>
                    <a href="{{ route('public.news') }}" class="inline-flex shrink-0 items-center gap-1 text-sm font-bold text-brand-primary transition-colors hover:text-brand-primary/80">
                        {{ __('home.cards.view_all') }}
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                    </a>
                </div>

                @if (!empty($newsItems))
                    <div class="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-4">
                        @foreach ($newsItems as $item)
                            @php $publishedDate = !empty($item['published_at']) ? \Illuminate\Support\Carbon::parse($item['published_at'])->locale($locale)->translatedFormat('M j, Y') : null; @endphp
                            <a href="{{ $item['web_url'] }}" class="group flex flex-col overflow-hidden rounded-2xl border border-border bg-white shadow-sm transition-all duration-300 hover:-translate-y-1 hover:shadow-lg hover:shadow-brand-primary/5">
                                @if (!empty($item['hero_url']))
                                    <div class="aspect-[16/9] w-full overflow-hidden bg-surface">
                                        <img src="{{ $item['hero_url'] }}" alt="{{ $item['title'] }}" loading="lazy"
                                             class="h-full w-full object-cover transition-transform duration-500 group-hover:scale-105">
                                    </div>
                                @else
                                    {{-- No hero image: branded newspaper icon tile (on-brand, never a stock photo) --}}
                                    <div class="flex aspect-[16/9] w-full items-center justify-center bg-gradient-to-br from-brand-primary/5 via-surface to-brand-secondary/5">
                                        <svg class="h-12 w-12 text-brand-primary/70" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z"/></svg>
                                    </div>
                                @endif
                                <div class="flex flex-1 flex-col gap-1.5 px-4 py-3.5">
                                    <h3 class="text-sm font-semibold leading-snug text-text line-clamp-2 group-hover:text-brand-primary">{{ $item['title'] }}</h3>
                                    @if ($publishedDate)
                                        <p class="mt-auto pt-1 text-xs text-text-muted">{{ $publishedDate }}</p>
                                    @endif
                                </div>
                            </a>
                        @endforeach
                    </div>
                @else
                    <div class="rounded-2xl border border-dashed border-border bg-surface/40 px-6 py-12 text-center text-sm text-text-muted">{{ __('home.empty.news') }}</div>
                @endif
            </div>

            {{-- PRESS RELEASES --}}
            <div>
                <div class="mb-6 flex items-end justify-between gap-4">
                    <div class="inline-block">
                        <h2 class="flex items-center gap-2 font-display text-2xl font-bold leading-tight text-text sm:text-3xl">
                            <svg class="h-6 w-6 text-amber-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
                            {{ __('home.cards.press_releases') }}
                        </h2>
                        <div class="mt-3 h-1.5 w-full rounded-full" style="background: linear-gradient(to right, var(--color-brand-primary), var(--color-brand-secondary));"></div>
                    </div>
                    <a href="{{ route('public.press-releases') }}" class="inline-flex shrink-0 items-center gap-1 text-sm font-bold text-brand-primary transition-colors hover:text-brand-primary/80">
                        {{ __('home.cards.view_all') }}
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                    </a>
                </div>

                @if (!empty($pressReleaseItems))
                    <div class="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-4">
                        @foreach ($pressReleaseItems as $pressRelease)
                            @php $publishedDate = !empty($pressRelease['published_at']) ? \Illuminate\Support\Carbon::parse($pressRelease['published_at'])->locale($locale)->translatedFormat('M j, Y') : null; @endphp
                            <a href="{{ route('public.press-releases.show', $pressRelease['slug']) }}" class="group flex flex-col overflow-hidden rounded-2xl border border-border bg-white shadow-sm transition-all duration-300 hover:-translate-y-1 hover:shadow-lg hover:shadow-brand-primary/5">
                                @if (!empty($pressRelease['hero_url']))
                                    <div class="aspect-[16/9] w-full overflow-hidden bg-surface">
                                        <img src="{{ $pressRelease['hero_url'] }}" alt="{{ $pressRelease['title'] }}" loading="lazy"
                                             class="h-full w-full object-cover transition-transform duration-500 group-hover:scale-105">
                                    </div>
                                @else
                                    <div class="flex aspect-[16/9] w-full items-center justify-center bg-gradient-to-br from-brand-primary/5 via-surface to-brand-secondary/5">
                                        <svg class="h-12 w-12 text-brand-primary/70" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z"/></svg>
                                    </div>
                                @endif
                                <div class="flex flex-1 flex-col gap-1.5 px-4 py-3.5">
                                    <h3 class="text-sm font-semibold leading-snug text-text line-clamp-2 group-hover:text-brand-primary">{{ $pressRelease['title'] }}</h3>
                                    @if (!empty($pressRelease['source_organization']))
                                        <p class="text-xs text-text-muted line-clamp-1">{{ $pressRelease['source_organization'] }}</p>
                                    @endif
                                    @if ($publishedDate)
                                        <p class="mt-auto pt-1 text-xs text-text-muted">{{ $publishedDate }}</p>
                                    @endif
                                </div>
                            </a>
                        @endforeach
                    </div>
                @else
                    <div class="rounded-2xl border border-dashed border-border bg-surface/40 px-6 py-12 text-center text-sm text-text-muted">{{ __('home.empty.press_releases') }}</div>
                @endif
            </div>

            {{-- DOWNLOADS --}}
            <div>
                <div class="mb-6 flex items-end justify-between gap-4">
                    <div class="inline-block">
                        <h2 class="flex items-center gap-2 font-display text-2xl font-bold leading-tight text-text sm:text-3xl">
                            <svg class="h-6 w-6 text-brand-primary" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                            {{ __('home.cards.downloads') }}
                        </h2>
                        <div class="mt-3 h-1.5 w-full rounded-full" style="background: linear-gradient(to right, var(--color-brand-primary), var(--color-brand-secondary));"></div>
                    </div>
                    <a href="{{ route('public.downloads') }}" class="inline-flex shrink-0 items-center gap-1 text-sm font-bold text-brand-primary transition-colors hover:text-brand-primary/80">
                        {{ __('home.cards.view_all') }}
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                    </a>
                </div>

                @if (!empty($latestDownloads))
                    <div class="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-4">
                        @foreach ($latestDownloads as $dl)
                            @php $publishedDate = !empty($dl['published_at']) ? \Illuminate\Support\Carbon::parse($dl['published_at'])->locale($locale)->translatedFormat('M j, Y') : null; @endphp
                            <div class="group flex flex-col overflow-hidden rounded-2xl border border-border bg-white shadow-sm transition-all duration-300 hover:-translate-y-1 hover:shadow-lg hover:shadow-brand-primary/5">
                                {{-- Downloads have no cover image; show a branded file-type tile --}}
                                <div class="flex aspect-[16/9] w-full items-center justify-center bg-gradient-to-br from-brand-primary/5 via-surface to-brand-secondary/5">
                                    <svg class="h-12 w-12 text-brand-primary/70" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                </div>
                                <div class="flex flex-1 flex-col gap-1.5 px-4 py-3.5">
                                    <h3 class="text-sm font-semibold leading-snug text-text line-clamp-2">{{ $dl['title'] }}</h3>
                                    @if ($publishedDate)
                                        <p class="text-xs text-text-muted">{{ $publishedDate }}</p>
                                    @endif
                                    <a href="{{ route('public.downloads.file', $dl['id']) }}" target="_blank" rel="noopener"
                                       class="mt-auto inline-flex items-center gap-1.5 self-start rounded-full bg-brand-primary px-4 py-1.5 text-xs font-bold text-white shadow-sm transition-all hover:shadow-md hover:brightness-110">
                                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                                        {{ __('home.cards.download') }}
                                    </a>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="rounded-2xl border border-dashed border-border bg-surface/40 px-6 py-12 text-center text-sm text-text-muted">{{ __('home.empty.downloads') }}</div>
                @endif
            </div>

        </div>
    </section>
