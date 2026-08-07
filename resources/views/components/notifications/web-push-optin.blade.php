{{--
    Member browser web-push (FCM web) opt-in.

    THE ONLY place in the app that renders the [data-webpush-enable] control and
    bootstraps resources/js/web-push.js (window.__FEWA_WEBPUSH__). It used to be
    inlined in layouts/dashboard.blade.php — which is exactly why moving the
    member pages onto layouts/you.blade.php silently made push opt-in
    unreachable for members. It is a COMPONENT, not a copy-paste, so the two
    shells can never drift again.

    Hosted by:
      - layouts/dashboard.blade.php  (variant="dark")  — the top bar of the dark
        portal shell, still used by the member self-service pages the You shell
        does not cover (business-listing, ncda-business-listing, products).
      - public/you.blade.php         (variant="card")  — the /you hub, the member's
        home in the You app shell. The hub is the one page every member reaches
        from the always-visible "You" tab, so a one-time account-level action
        belongs there.

    Gating is UNCHANGED from what layouts/dashboard shipped: renders nothing
    unless a web-guard user is signed in AND WebPushConfig::isConfigured() is
    true for this tenant (apiKey + appId + projectId + senderId + vapidKey). An
    unconfigured tenant emits no button, no config blob and no JS.

    IMPORTANT — render this AT MOST ONCE PER PAGE: resources/js/web-push.js binds
    a SINGLE control (document.querySelector('[data-webpush-enable]')), so a
    second instance would be inert. The bootstrap itself is @pushOnce-guarded.
--}}
@props(['variant' => 'dark'])

@php
    use App\Support\Notifications\WebPushConfig;

    $webPushUser = auth()->guard('web')->user();

    // Route::has(): the token-store route lives in the tenant route file, so it
    // is absent in a central/superadmin context — fail closed rather than throw.
    $webPushConfig = ($webPushUser
        && \Illuminate\Support\Facades\Route::has('user.web-push.token.store')
        && WebPushConfig::isConfigured())
            ? WebPushConfig::forCurrentTenant()
            : null;
@endphp

@if ($webPushConfig)
    @if ($variant === 'card')
        {{-- You-shell variant: full-width action button on the /you hub, tenant
             design tokens, sharp edges. Deliberately NOT `hidden sm:inline-flex`
             like the dark variant — the You shell is the member's mobile-first
             surface and web-push.js only ever ADDS `hidden` (it never removes
             it), so a `hidden` base class would have kept the control invisible
             on phones. --}}
        <button type="button" data-webpush-enable
            class="flex w-full items-center justify-center gap-2 border border-border bg-surface-alt px-4 py-2.5 text-sm font-semibold text-text transition hover:border-brand-primary/40 hover:text-brand-primary disabled:cursor-default disabled:opacity-60"
            title="{{ __('notifications.webpush.enable') }}">
            <x-public.you-icon name="notifications" class="h-5 w-5 text-text-muted" />
            <span data-webpush-label>{{ __('notifications.webpush.enable') }}</span>
        </button>
    @else
        {{-- Dark top-bar variant — the markup layouts/dashboard has always shipped. --}}
        <button type="button" data-webpush-enable
            class="hidden items-center gap-1.5 rounded-full border border-white/15 px-3 py-1.5 text-xs text-white/80 transition hover:bg-white/10 hover:text-white focus:outline-none sm:inline-flex"
            title="{{ __('notifications.webpush.enable') }}">
            <i aria-hidden="true" class="ph ph-bell-ringing text-[15px]"></i>
            <span data-webpush-label>{{ __('notifications.webpush.enable') }}</span>
        </button>
    @endif

    @pushOnce('scripts')
        {{-- Browser web-push (FCM web) bootstrap config for resources/js/web-push.js.
             Carries ONLY the public client config + the web-route store URL; no
             service-account secret is ever exposed here. Both host layouts flush
             @stack('scripts') at the end of <body>, after this component has
             rendered, so the push always lands. --}}
        <script>
            window.__FEWA_WEBPUSH__ = {
                config: @json($webPushConfig),
                storeUrl: @json(route('user.web-push.token.store')),
                csrf: @json(csrf_token()),
                strings: {
                    enable: @json(__('notifications.webpush.enable')),
                    enabled: @json(__('notifications.webpush.enabled')),
                    blocked: @json(__('notifications.webpush.blocked')),
                    unsupported: @json(__('notifications.webpush.unsupported')),
                    enabling: @json(__('notifications.webpush.enabling')),
                    toast_enabled: @json(__('notifications.webpush.toast_enabled')),
                    toast_denied: @json(__('notifications.webpush.toast_denied')),
                    toast_error: @json(__('notifications.webpush.toast_error')),
                },
            };
        </script>
        {{-- Same fallback the tenant <head> uses (layouts/partials/public-head):
             never emit a bare @vite. `testing` is excluded explicitly because a
             worktree's copied-in public/build can be STALE — an older manifest
             with no web-push.js entry makes @vite throw
             "Unable to locate file in Vite manifest", which reads as a bug in
             this component when it is really a stale build artefact. --}}
        @if (! app()->environment('testing') && (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot'))))
            @vite('resources/js/web-push.js')
        @endif
    @endPushOnce
@endif
