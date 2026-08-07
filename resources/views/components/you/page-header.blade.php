{{--
    Sub-page header for the "You" app shell.

    Members inside the shell have no dark admin sidebar to navigate with, so
    every sub-page gets one lightweight affordance back to the /you hub plus its
    own title. This <h1> is the page's canonical heading (it replaces the
    sr-only <h1> that layouts/dashboard used to render from $title).

    It also carries the UNREAD-NOTIFICATION BELL. layouts/dashboard rendered one
    in its top bar on every member page; the You shell dropped that bar, so
    without this the unread count would live nowhere in the member web UI except
    the /you hub's Notifications tile — i.e. invisible from every sub-page. The
    number comes from MemberShortcuts::unreadNotifications(): the same
    NotificationInboxService query the dark portal header used, memoised per
    request and shared with the tile, so a page render costs ONE count.

    Tenant design tokens only — text-text / text-text-muted / border-border /
    bg-surface-alt, sharp edges, no dark: variants.
--}}
@props([
    'title' => null,
])

@php
    use App\Support\Members\MemberShortcuts;

    $headerUser = auth()->guard('web')->user();
    $unreadCount = MemberShortcuts::unreadNotifications($headerUser);
    $showBell = $headerUser !== null && \Illuminate\Support\Facades\Route::has('dashboard.notifications.index');
@endphp

<div data-you-page-header class="border-b border-border bg-surface-alt">
    <div class="mx-auto flex w-full max-w-5xl items-center gap-3 px-4 py-3 md:px-8">
        <a
            href="{{ route(\App\Support\Members\MemberShell::HUB_ROUTE) }}"
            class="-ml-1 inline-flex shrink-0 items-center gap-1 px-1 py-1 text-sm font-medium text-text-muted transition hover:text-brand-primary"
        >
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="h-4 w-4" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5" />
            </svg>
            <span>{{ __('nav.bottom.you') }}</span>
        </a>

        @if ($title)
            <span class="h-4 w-px shrink-0 bg-border" aria-hidden="true"></span>
            <h1 class="min-w-0 flex-1 truncate font-display text-base font-semibold text-text">{{ $title }}</h1>
        @endif

        @if ($showBell)
            <a
                href="{{ route('dashboard.notifications.index') }}"
                data-you-unread-bell
                class="relative ml-auto flex h-8 w-8 shrink-0 items-center justify-center text-text-muted transition hover:text-brand-primary"
                aria-label="{{ __('notifications.feed.page_title') }}"
                title="{{ __('notifications.feed.page_title') }}"
            >
                <x-public.you-icon name="notifications" class="h-5 w-5" />
                @if ($unreadCount > 0)
                    <span class="absolute -right-0.5 -top-0.5 inline-flex h-4 min-w-4 items-center justify-center rounded-full bg-brand-primary px-1 text-[10px] font-bold leading-none text-white">
                        {{ $unreadCount > 99 ? '99+' : $unreadCount }}
                    </span>
                @endif
            </a>
        @endif
    </div>
</div>
