<section class="rounded-2xl border border-border bg-white p-6 shadow-sm">
    <div class="flex items-center justify-between">
        <div>
            <h2 class="text-lg font-semibold text-text">{{ __('membership.dashboard.news.heading') }}</h2>
            <p class="text-sm text-text-muted">{{ __('membership.dashboard.news.subtitle') }}</p>
        </div>
        <a href="{{ route('public.news') }}" class="text-sm font-semibold text-brand-primary hover:underline">
            {{ __('membership.dashboard.news.view_all') }}
        </a>
    </div>

    <div class="mt-6 space-y-4">
        @forelse ($news as $item)
            <article class="rounded-xl border border-border bg-surface px-4 py-3">
                <div class="flex items-center justify-between text-[11px] uppercase tracking-wide text-text-muted">
                    <span>{{ $item['published_at'] ? \Illuminate\Support\Carbon::parse($item['published_at'])->format('M d') : '—' }}</span>
                    <a href="{{ route('public.news.show', $item['slug']) }}" class="text-brand-primary hover:underline">{{ __('membership.dashboard.news.read') }}</a>
                </div>
                <h3 class="mt-2 text-sm font-semibold text-text">
                    <a href="{{ route('public.news.show', $item['slug']) }}" class="hover:text-brand-primary">
                        {{ $item['title'] }}
                    </a>
                </h3>
                @if (!empty($item['summary']))
                    <p class="mt-1 text-xs text-text-muted line-clamp-2">{{ $item['summary'] }}</p>
                @endif
            </article>
        @empty
            <p class="text-sm text-text-muted">{{ __('membership.dashboard.news.empty') }}</p>
        @endforelse
    </div>
</section>
