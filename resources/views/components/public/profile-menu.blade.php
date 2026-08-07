{{--
    Desktop navbar profile dropdown for a signed-in member. Rendered by
    <x-public.navbar-actions> when $mode === 'authed'. Lists the same
    MemberShortcuts SSOT as the /you grid, plus a log-out action.

    NO Alpine (public pages don't load it): built on <details>/<summary> with a
    tiny vanilla @push('scripts') snippet for Esc / outside-click close. Tokens only.
--}}
@props(['variant' => 'classic', 'userName' => '', 'avatarUrl' => null])

@php
    $items = \App\Support\Members\MemberShortcuts::for(auth()->guard('web')->user());
@endphp

<details class="relative" data-profile-menu>
    <summary class="flex cursor-pointer list-none items-center gap-2 rounded-full border border-border bg-surface-alt py-1 pl-3 pr-1.5 text-sm font-semibold text-text transition hover:border-brand-primary/40 [&::-webkit-details-marker]:hidden">
        <span class="max-w-[8rem] truncate">{{ $userName }}</span>
        <span class="flex h-8 w-8 items-center justify-center overflow-hidden rounded-full bg-brand-primary/10 text-brand-primary">
            @if ($avatarUrl)
                <img src="{{ $avatarUrl }}" alt="" class="h-full w-full object-cover">
            @else
                <x-public.you-icon name="profile" class="h-5 w-5" />
            @endif
        </span>
    </summary>

    <div class="absolute right-0 z-30 mt-2 w-60 rounded-2xl border border-border bg-surface p-2 shadow-lg">
        <a href="{{ route('public.you') }}" class="mb-1 block rounded-xl px-3 py-2 text-sm font-semibold text-text hover:bg-surface-alt">
            {{ __('nav.you.menu') }}
        </a>
        <div class="my-1 h-px bg-border"></div>

        @foreach ($items as $item)
            <a
                href="{{ route($item['route'], $item['params'] ?? []) }}"
                data-you-shortcut="{{ $item['key'] }}"
                class="flex items-center gap-3 rounded-xl px-3 py-2 text-sm font-medium text-text hover:bg-surface-alt"
            >
                <x-public.you-icon :name="$item['icon']" class="h-5 w-5 text-text-muted" />
                <span>{{ $item['label'] }}</span>
                @if (! empty($item['badge']))
                    <span class="ml-auto inline-flex h-4 min-w-4 items-center justify-center rounded-full bg-brand-primary px-1 text-[10px] font-bold text-white">
                        {{ $item['badge'] > 99 ? '99+' : $item['badge'] }}
                    </span>
                @endif
            </a>
        @endforeach

        <div class="my-1 h-px bg-border"></div>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="flex w-full items-center gap-3 rounded-xl px-3 py-2 text-left text-sm font-semibold text-status-danger hover:bg-status-danger/5">
                <x-public.you-icon name="logout" class="h-5 w-5" />
                <span>{{ __('nav.you.logout') }}</span>
            </button>
        </form>
    </div>
</details>

@pushOnce('scripts')
    <script>
        // Close any open profile dropdown on outside-click or Escape.
        // Public pages have no Alpine, so this is plain vanilla JS.
        document.addEventListener('click', function (event) {
            document.querySelectorAll('details[data-profile-menu][open]').forEach(function (menu) {
                if (!menu.contains(event.target)) {
                    menu.removeAttribute('open');
                }
            });
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                document.querySelectorAll('details[data-profile-menu][open]').forEach(function (menu) {
                    menu.removeAttribute('open');
                });
            }
        });
    </script>
@endPushOnce
