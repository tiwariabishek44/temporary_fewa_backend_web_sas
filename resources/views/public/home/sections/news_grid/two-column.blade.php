    {{-- News & Information — asymmetric two-column: featured News on the left, compact sidebar on the right --}}
    <section data-section="news_grid" class="bg-white px-4 py-14 sm:px-6 sm:py-20 lg:px-8">
        <div class="mx-auto max-w-7xl">
            <div class="mb-10 inline-block">
                <h2 class="font-display text-3xl font-bold leading-tight text-text sm:text-4xl">
                    {{ __('News & Information') }}
                </h2>
                <div class="mt-3 h-1.5 w-full rounded-full" style="background: linear-gradient(to right, var(--color-brand-primary), var(--color-brand-secondary));"></div>
            </div>

            <div class="grid gap-6 lg:grid-cols-12">
                {{-- PRIMARY COLUMN — NEWS (featured) --}}
                <div class="lg:col-span-7">
                    <div class="flex h-full flex-col overflow-hidden rounded-2xl border border-border bg-surface/50">
                        <div class="flex items-center justify-between border-b border-border bg-white px-6 py-4">
                            <h3 class="flex items-center gap-2 font-display text-lg font-bold text-text">
                                <svg class="h-6 w-6 text-brand-primary" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z"/></svg>
                                {{ __('home.news_grid.news') }}
                            </h3>
                            <a href="{{ route('public.news') }}" class="inline-flex items-center gap-1 text-xs font-bold text-brand-primary transition-colors hover:text-brand-primary/80">
                                {{ $home['latest_news']['cta_label'] ?? __('View all') }}
                                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                            </a>
                        </div>
                        @if (!empty($home['latest_news']['items']))
                            <div class="flex-1 divide-y divide-border/60">
                                @foreach ($home['latest_news']['items'] as $loopIndex => $item)
                                    @php $publishedDate = $item['published_at'] ? \Illuminate\Support\Carbon::parse($item['published_at'])->locale($locale)->translatedFormat('M j, Y') : null; @endphp
                                    @if ($loopIndex === 0)
                                        {{-- Lead story: larger emphasis --}}
                                        <a href="{{ $item['web_url'] }}" class="group block bg-white px-6 py-5 transition-colors hover:bg-brand-primary/[0.02]">
                                            <span class="inline-flex items-center gap-1 rounded-full bg-brand-primary/10 px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wide text-brand-primary">{{ __('Latest') }}</span>
                                            <h4 class="mt-2 font-display text-lg font-bold leading-snug text-text line-clamp-3 group-hover:text-brand-primary sm:text-xl">{{ $item['title'] }}</h4>
                                            @if ($publishedDate)
                                                <p class="mt-1.5 text-xs text-text-muted">{{ $publishedDate }}</p>
                                            @endif
                                        </a>
                                    @else
                                        <a href="{{ $item['web_url'] }}" class="group flex items-start gap-3 bg-white px-6 py-3.5 transition-colors hover:bg-brand-primary/[0.02]">
                                            <div class="min-w-0 flex-1">
                                                <h4 class="text-sm font-semibold leading-snug text-text line-clamp-2 group-hover:text-brand-primary">{{ $item['title'] }}</h4>
                                                @if ($publishedDate)
                                                    <p class="mt-0.5 text-xs text-text-muted">{{ $publishedDate }}</p>
                                                @endif
                                            </div>
                                        </a>
                                    @endif
                                @endforeach
                            </div>
                        @else
                            <div class="flex flex-1 items-center justify-center bg-white px-6 py-16 text-sm text-text-muted">{{ __('home.empty.news') }}</div>
                        @endif
                    </div>
                </div>

                {{-- SIDEBAR COLUMN — Notices / Downloads / Events stacked compactly --}}
                <div class="flex flex-col gap-6 lg:col-span-5">
                    {{-- NOTICES --}}
                    <div class="flex flex-col overflow-hidden rounded-2xl border border-border bg-surface/50">
                        <div class="flex items-center justify-between border-b border-border bg-white px-5 py-3.5">
                            <h3 class="flex items-center gap-2 font-display text-base font-bold text-text">
                                <svg class="h-5 w-5 text-amber-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
                                {{ __('home.news_grid.notices') }}
                            </h3>
                            <a href="{{ route('public.notices') }}" class="inline-flex items-center gap-1 text-xs font-bold text-brand-primary transition-colors hover:text-brand-primary/80">
                                {{ __('View all') }}
                                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                            </a>
                        </div>
                        @if (!empty($latestNotices))
                            <div class="max-h-[260px] divide-y divide-border/60 overflow-y-auto">
                                @foreach ($latestNotices as $notice)
                                    @php $publishedDate = $notice['published_at'] ? \Illuminate\Support\Carbon::parse($notice['published_at'])->locale($locale)->translatedFormat('M j, Y') : null; @endphp
                                    <a href="{{ $notice['web_url'] }}" class="group flex items-center gap-3 bg-white px-5 py-3 transition-colors hover:bg-brand-primary/[0.02]">
                                        <div class="min-w-0 flex-1">
                                            <h4 class="text-sm font-semibold leading-snug text-text line-clamp-2 group-hover:text-brand-primary">{{ $notice['title'] }}</h4>
                                            @if ($publishedDate)
                                                <p class="mt-0.5 text-xs text-text-muted">{{ $publishedDate }}</p>
                                            @endif
                                        </div>
                                        @if ($notice['has_attachments'])
                                            <span class="shrink-0 rounded-full bg-surface p-1.5 text-text-muted" title="{{ __('Has attachments') }}">
                                                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"/></svg>
                                            </span>
                                        @endif
                                    </a>
                                @endforeach
                            </div>
                        @else
                            <div class="flex items-center justify-center bg-white px-5 py-10 text-sm text-text-muted">{{ __('No notices at this time.') }}</div>
                        @endif
                    </div>

                    {{-- DOWNLOADS --}}
                    <div class="flex flex-col overflow-hidden rounded-2xl border border-border bg-surface/50">
                        <div class="flex items-center justify-between border-b border-border bg-white px-5 py-3.5">
                            <h3 class="flex items-center gap-2 font-display text-base font-bold text-text">
                                <svg class="h-5 w-5 text-brand-primary" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                                {{ __('home.news_grid.downloads') }}
                            </h3>
                            <a href="{{ route('public.downloads') }}" class="inline-flex items-center gap-1 text-xs font-bold text-brand-primary transition-colors hover:text-brand-primary/80">
                                {{ __('View all') }}
                                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                            </a>
                        </div>
                        @if (!empty($latestDownloads))
                            <div class="max-h-[260px] divide-y divide-border/60 overflow-y-auto">
                                @foreach ($latestDownloads as $dl)
                                    <div class="group flex items-center gap-3 bg-white px-5 py-3 transition-colors hover:bg-brand-primary/[0.02]">
                                        <div class="min-w-0 flex-1">
                                            <h4 class="text-sm font-semibold leading-snug text-text line-clamp-1 group-hover:text-brand-primary">{{ $dl['title'] }}</h4>
                                            @if (!empty($dl['description']))
                                                <p class="mt-0.5 text-xs text-text-muted line-clamp-1">{{ $dl['description'] }}</p>
                                            @endif
                                        </div>
                                        <a href="{{ route('public.downloads.file', $dl['id']) }}" target="_blank"
                                           class="shrink-0 inline-flex items-center gap-1.5 rounded-full bg-brand-primary px-3 py-1.5 text-xs font-bold text-white shadow-sm transition-all hover:shadow-md hover:brightness-110">
                                            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                                            {{ __('Download') }}
                                        </a>
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <div class="flex items-center justify-center bg-white px-5 py-10 text-sm text-text-muted">{{ __('No downloads available.') }}</div>
                        @endif
                    </div>

                    {{-- UPCOMING EVENTS --}}
                    <div class="flex flex-col overflow-hidden rounded-2xl border border-border bg-surface/50">
                        <div class="flex items-center justify-between border-b border-border bg-white px-5 py-3.5">
                            <h3 class="flex items-center gap-2 font-display text-base font-bold text-text">
                                <svg class="h-5 w-5 text-brand-primary" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                {{ __('Upcoming Events') }}
                            </h3>
                            <a href="{{ route('public.events') }}" class="inline-flex items-center gap-1 text-xs font-bold text-brand-primary transition-colors hover:text-brand-primary/80">
                                {{ __('View all') }}
                                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                            </a>
                        </div>
                        @if (!empty($upcomingEvents))
                            <div class="max-h-[260px] divide-y divide-border/60 overflow-y-auto">
                                @foreach ($upcomingEvents as $event)
                                    @php $startsAt = $event['starts_at'] ? \Illuminate\Support\Carbon::parse($event['starts_at']) : null; @endphp
                                    <a href="{{ $event['web_url'] }}" class="group flex items-start gap-3 bg-white px-5 py-3 transition-colors hover:bg-brand-primary/[0.02]">
                                        @if ($startsAt)
                                            <div class="flex h-12 w-12 shrink-0 flex-col items-center justify-center rounded-xl border border-brand-primary/15 bg-brand-primary/5 text-brand-primary">
                                                <span class="text-[10px] font-bold uppercase leading-none tracking-wide">{{ $startsAt->locale($locale)->translatedFormat('M') }}</span>
                                                <span class="text-base font-black leading-tight">{{ $startsAt->format('d') }}</span>
                                            </div>
                                        @endif
                                        <div class="min-w-0 flex-1">
                                            <h4 class="text-sm font-semibold leading-snug text-text line-clamp-1 group-hover:text-brand-primary">{{ $event['title'] }}</h4>
                                            @if (!empty($event['venue']))
                                                <p class="mt-0.5 flex items-center gap-1 text-xs text-text-muted">
                                                    <svg class="h-3 w-3 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                                    <span class="line-clamp-1">{{ $event['venue'] }}</span>
                                                </p>
                                            @endif
                                            @if ($startsAt)
                                                <p class="mt-0.5 flex items-center gap-1 text-xs text-text-muted">
                                                    <svg class="h-3 w-3 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                                    {{ $startsAt->locale($locale)->translatedFormat('D, M j \a\t g:i A') }}
                                                </p>
                                            @endif
                                        </div>
                                    </a>
                                @endforeach
                            </div>
                        @else
                            <div class="flex items-center justify-center bg-white px-5 py-10 text-sm text-text-muted">{{ __('No upcoming events.') }}</div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </section>
