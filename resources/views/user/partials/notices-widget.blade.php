<section class="rounded-2xl border border-border bg-white p-6 shadow-sm">
    <div class="flex items-center justify-between">
        <div>
            <h2 class="text-lg font-semibold text-text">{{ __('membership.dashboard.notices.heading') }}</h2>
            <p class="text-sm text-text-muted">{{ __('membership.dashboard.notices.subtitle') }}</p>
        </div>
        <a href="{{ route('public.notices') }}" class="text-sm font-semibold text-brand-primary hover:underline">
            {{ __('membership.dashboard.notices.view_all') }}
        </a>
    </div>

    <div class="mt-6 space-y-4">
        @forelse ($notices as $notice)
            <article class="rounded-xl border border-border bg-surface px-4 py-3">
                <div class="flex items-center justify-between text-[11px] uppercase tracking-wide text-text-muted">
                    <span>{{ $notice['published_at'] ? \Illuminate\Support\Carbon::parse($notice['published_at'])->format('M d') : '—' }}</span>
                    @if ($notice['valid_to'])
                        <span class="rounded-full bg-brand-primary/10 px-3 py-1 text-[10px] font-semibold text-brand-primary">
                            {{ __('membership.dashboard.notices.valid_until', ['date' => \Illuminate\Support\Carbon::parse($notice['valid_to'])->format('M d')]) }}
                        </span>
                    @endif
                </div>
                <h3 class="mt-2 text-sm font-semibold text-text">
                    <a href="{{ route('public.notices.show', $notice['id']) }}" class="hover:text-brand-primary">
                        {{ $notice['title'] }}
                    </a>
                </h3>
                @if (!empty($notice['summary']))
                    <p class="mt-1 text-xs text-text-muted line-clamp-2">{{ $notice['summary'] }}</p>
                @endif
            </article>
        @empty
            <p class="text-sm text-text-muted">{{ __('membership.dashboard.notices.empty') }}</p>
        @endforelse
    </div>
</section>
