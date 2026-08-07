<div>
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex items-center gap-3">
            <span class="inline-flex items-center rounded-full bg-surface px-3 py-1 text-xs font-semibold uppercase tracking-wide text-brand-primary">
                {{ __('notifications.feed.unread_badge', ['count' => $unreadCount]) }}
            </span>
            <div class="inline-flex rounded-full border border-border bg-surface text-xs font-semibold text-text">
                <button type="button" wire:click="$set('filter', 'all')" @class([
                    'rounded-full px-4 py-1 transition',
                    'bg-brand-primary text-white' => $filter === 'all',
                    'text-text hover:bg-surface-2' => $filter !== 'all',
                ])>
                    {{ __('notifications.feed.filter_all') }}
                </button>
                <button type="button" wire:click="$set('filter', 'unread')" @class([
                    'rounded-full px-4 py-1 transition',
                    'bg-brand-primary text-white' => $filter === 'unread',
                    'text-text hover:bg-surface-2' => $filter !== 'unread',
                ])>
                    {{ __('notifications.feed.filter_unread') }}
                </button>
            </div>
        </div>
        <div class="flex items-center gap-3">
            <button type="button" wire:click="markAll" class="btn border border-border bg-white text-xs font-semibold text-text hover:border-brand-primary hover:text-brand-primary">
                {{ __('notifications.feed.action_mark_all') }}
            </button>
        </div>
    </div>

    <div class="mt-4 space-y-4">
        @forelse ($notifications as $notification)
            <article class="rounded-xl border border-border bg-surface px-4 py-3 shadow-sm">
                <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="font-semibold text-text">{{ $notification['title'] ?? __('notifications.feed.no_title') }}</span>
                            @if (! $notification['read'])
                                <span class="rounded-full bg-brand-primary/10 px-2 py-0.5 text-[11px] font-semibold uppercase tracking-wide text-brand-primary">
                                    {{ __('notifications.feed.unread_label') }}
                                </span>
                            @endif
                        </div>
                        @if (! empty($notification['body']))
                            <p class="mt-1 text-sm text-text-muted">{{ $notification['body'] }}</p>
                        @endif
                        <div class="mt-2 flex flex-wrap items-center gap-3 text-xs text-text-muted">
                            @if ($notification['sent_at'])
                                <span title="{{ $notification['sent_at'] }}">{{ __('notifications.feed.sent_time', ['time' => $notification['sent_at_human']]) }}</span>
                            @endif
                            <span class="inline-flex items-center gap-1">
                                @foreach ($notification['channel_icons'] as $icon)
                                    <i class="text-base text-brand-primary {{ $icon }}"></i>
                                @endforeach
                                <span>{{ implode(', ', array_map(fn ($channel) => __('notifications.feed.channel_'.$channel), $notification['channels'])) }}</span>
                            </span>
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        @if ($notification['link'])
                            <a href="{{ $notification['link'] }}" class="btn-secondary text-xs">
                                {{ __('notifications.feed.action_view') }}
                            </a>
                        @endif
                        @if (! $notification['read'])
                            <button type="button" wire:click="markRead({{ $notification['id'] }})" class="btn-primary text-xs">
                                {{ __('notifications.feed.action_mark_read') }}
                            </button>
                        @endif
                    </div>
                </div>
            </article>
        @empty
            <p class="rounded-xl border border-dashed border-border bg-surface px-4 py-6 text-center text-sm text-text-muted">
                {{ __('notifications.feed.empty') }}
            </p>
        @endforelse
    </div>

    <x-pagination.summary :paginator="$notifications" class="mt-4" />
</div>
