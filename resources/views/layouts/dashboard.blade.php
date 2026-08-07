<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@hasSection('title')@yield('title')@else{{ $title ?? 'Dashboard' }}@endif — FewaOMS</title>
    <link rel="icon" href="{{ asset('icons/favicon.png') }}" type="image/png">
    {{-- PWA: installable admin web app. Manifest link only renders when the
         tenant-admin manifest route exists (this layout is also used by the
         member portal, whose route set lacks it). $isAdmin is not yet defined
         here — the extract() runs later in <body> — so Route::has() is the
         robust, null-safe signal. The meta tags below are harmless everywhere. --}}
    @if (\Illuminate\Support\Facades\Route::has('admin.pwa.manifest'))
        <link rel="manifest" href="{{ route('admin.pwa.manifest') }}">
    @endif
    <meta name="theme-color" content="#1f1108">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black">
    <link rel="preconnect" href="https://fonts.bunny.net" crossorigin>
    <link rel="stylesheet" href="https://fonts.bunny.net/css?family=open-sans:400,500,600&display=swap" media="print" onload="this.media='all'">
    <link rel="stylesheet" href="https://unpkg.com/@phosphor-icons/web@2.1.1/src/regular/style.css">
    <link rel="stylesheet" href="https://unpkg.com/@phosphor-icons/web@2.1.1/src/fill/style.css">
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @endif
    <style>
        [x-cloak] { display: none !important; }

        /* PWA install bar offset (mobile only): when the bar is shown it is
           fixed at top:65px, so the main content offset grows by its 44px so
           nothing is hidden behind it. Desktop (md+) never shows the bar. */
        @media (max-width: 767px) {
            body.pwa-install-visible .pwa-content-offset { padding-top: 109px; }
        }

        /* No transition on initial load — JS enables after first paint */
        .sidebar-ready [data-dashboard-sidebar],
        .sidebar-ready .sidebar-logo-area,
        .sidebar-ready .sidebar-main-offset {
            transition: width 0.25s ease, margin-left 0.25s ease;
        }

        [data-dashboard-sidebar].collapsed { width: 73px; }
        .sidebar-logo-area.collapsed { width: 73px; }
        .sidebar-main-offset.collapsed { margin-left: 73px; }

        [data-dashboard-sidebar].collapsed [data-nav-label],
        [data-dashboard-sidebar].collapsed footer {
            display: none;
        }

        [data-dashboard-sidebar].collapsed nav {
            padding-left: 4px;
            padding-right: 4px;
            overflow: visible;
        }

        [data-dashboard-sidebar].collapsed nav a {
            justify-content: center;
            padding-left: 0;
            padding-right: 0;
            gap: 0;
            position: relative;
            font-size: 18px;
            margin: 2px 4px;
            width: calc(100% - 8px);
        }

        /* Tooltip on hover when collapsed */
        [data-dashboard-sidebar].collapsed nav a:hover::after {
            content: attr(data-tooltip);
            position: absolute;
            left: 100%;
            top: 50%;
            transform: translateY(-50%);
            margin-left: 8px;
            background: #2a1a0e;
            color: #fff;
            padding: 6px 14px;
            font-size: 13px;
            white-space: nowrap;
            z-index: 9999;
            pointer-events: none;
            box-shadow: 2px 2px 12px rgba(0,0,0,0.4);
        }

        /* Custom scrollbar for sidebar navigation */
        #dashboard-nav {
            scrollbar-width: thin;
            scrollbar-color: rgba(255, 255, 255, 0.2) transparent;
        }

        #dashboard-nav::-webkit-scrollbar {
            width: 6px;
        }

        #dashboard-nav::-webkit-scrollbar-track {
            background: transparent;
        }

        #dashboard-nav::-webkit-scrollbar-thumb {
            background-color: rgba(255, 255, 255, 0.2);
            border-radius: 3px;
        }

        #dashboard-nav::-webkit-scrollbar-thumb:hover {
            background-color: rgba(255, 255, 255, 0.3);
        }
    </style>
    <script>
        // Apply collapsed state before paint to prevent flash
        if (localStorage.getItem('sidebar-collapsed') === '1') {
            document.documentElement.setAttribute('data-sidebar-collapsed', '1');
        }

        // Sidebar nav live-search (Alpine). Registered before Alpine boots.
        document.addEventListener('alpine:init', function () {
            window.Alpine.data('dashboardNavSearch', function () {
                return {
                    q: '',
                    filterNav: function (query) {
                        var nav = document.getElementById('dashboard-nav');
                        if (!nav) return;
                        var needle = (query || '').trim().toLowerCase();
                        var links = nav.querySelectorAll('a[data-tooltip]');
                        links.forEach(function (a) {
                            var label = (a.getAttribute('data-tooltip') || a.textContent || '').toLowerCase();
                            var match = needle === '' || label.indexOf(needle) !== -1;
                            a.style.display = match ? '' : 'none';
                        });
                        // Collapsible groups: hide the whole wrapper when no child link matches;
                        // while searching, force-open groups that have a visible match, then
                        // restore each group's original open/closed state once the query clears.
                        nav.querySelectorAll('[data-nav-group]').forEach(function (group) {
                            var groupLinks = group.querySelectorAll('a[data-tooltip]');
                            var anyVisible = Array.prototype.some.call(groupLinks, function (a) {
                                return a.style.display !== 'none';
                            });
                            group.style.display = anyVisible ? '' : 'none';
                            if (window.Alpine && typeof window.Alpine.$data === 'function') {
                                try {
                                    var scope = window.Alpine.$data(group);
                                    if (scope && 'open' in scope) {
                                        if (needle !== '' && anyVisible) {
                                            if (!('_searchOpenBefore' in group)) { group._searchOpenBefore = scope.open; }
                                            scope.open = true;
                                        } else if (needle === '' && '_searchOpenBefore' in group) {
                                            scope.open = group._searchOpenBefore;
                                            delete group._searchOpenBefore;
                                        }
                                    }
                                } catch (e) {}
                            }
                        });
                    },
                };
            });
        });
    </script>
    <style>
        [data-sidebar-collapsed="1"] [data-dashboard-sidebar] { width: 73px; }
        [data-sidebar-collapsed="1"] .sidebar-logo-area { width: 73px; }
        [data-sidebar-collapsed="1"] .sidebar-main-offset { margin-left: 73px; }
        [data-sidebar-collapsed="1"] [data-nav-label],
        [data-sidebar-collapsed="1"] [data-dashboard-sidebar] footer { display: none; }
        [data-sidebar-collapsed="1"] [data-logo-full] { display: none; }
        [data-sidebar-collapsed="1"] [data-logo-icon] { display: block !important; }
    </style>
    @stack('head')
</head>
<body class="min-h-screen bg-surface text-text">
    @include('admin.partials.impersonation-banner')
    <div class="flex min-h-screen flex-col">
        {{-- Admin nav data — single source of truth. Defines $isAdmin, $adminGuard,
             $userGuard, $adminNavStandalone, $adminNavGroups, $modules, $navItems
             (see AdminNavBuilder docblock). Consumed by the desktop sidebar below,
             the mobile bottom bar, and the mobile home grid.

             MUST be extract() of AdminNavBuilder::build(), NOT @include of a
             variable-setting partial: @include runs in an isolated scope, so vars a
             partial creates do NOT flow back here. extract() runs in THIS view's scope
             so the keys become defined here. See AdminNavBuilder for the full why.

             It MUST live inside this @php...@endphp BLOCK (not as inline @php(...)):
             an inline @php() in a file that also has a @php...@endphp block mis-compiles
             (Blade pairs the inline @php with the block's @endphp). --}}
        @php
            extract(\App\Support\Navigation\AdminNavBuilder::build());

            $displayUser = $isAdmin ? $adminGuard->user() : $userGuard->user();
            $accountInitial = $displayUser?->name
                ? mb_strtoupper(mb_substr($displayUser->name, 0, 1))
                : 'A';
            $sidebarLogoPath = $theme['theme.logo.primary_path'] ?? null;
            $sidebarLogoUrl = $sidebarLogoPath
                ? (filter_var($sidebarLogoPath, FILTER_VALIDATE_URL) ? $sidebarLogoPath : asset($sidebarLogoPath))
                : asset('icons/logo.png');
            $sidebarFaviconPath = $theme['theme.logo.favicon_path'] ?? null;
            $sidebarFaviconUrl = $sidebarFaviconPath
                ? (filter_var($sidebarFaviconPath, FILTER_VALIDATE_URL) ? $sidebarFaviconPath : asset($sidebarFaviconPath))
                : asset('icons/logo_hexagon_512_512_white_bg.png');

            // Member-portal mobile bottom bar (the shared <x-public.app-bottom-nav>).
            // The user portal's single quick-link destination is the profile page,
            // which maps 1:1 to the shared bar's "You" tab — so no public-only
            // middle tabs are added here; the portal keeps its own identity.
            // Avatar props mirror the user's genuine uploaded photo (Member row
            // first, else the User columns); a missing photo falls back to the
            // component's person glyph.
            $portalUser = $isAdmin ? null : $userGuard->user();
            $portalMember = $portalUser?->member;
            $portalHasAvatar = (bool) (
                $portalMember?->profile_photo_path
                || $portalMember?->profile_photo_file_id
                || $portalUser?->profile_photo_path
                || $portalUser?->profile_photo_file_id
            );
            // Member row first, else the User columns — a `??` chain, NOT a ternary
            // on "is there a member". A member row whose OWN photo is empty while
            // the user carries one (applicant photo stamped on the User at import,
            // membership approved later) made the ternary hand back null while
            // $portalHasAvatar was true, so the bar rendered an empty circle. Same
            // precedence as App\View\Components\Public\MemberHero.
            $portalAvatarUrl = $portalHasAvatar
                ? ($portalMember?->profilePhotoUrl() ?? $portalUser?->profilePhotoUrl())
                : null;
            // Verified = member flag AND an active member row — gates the bottom
            // bar's member-only ID Card tab (same rule as the you-page hero).
            $portalIsVerified = (bool) ($portalUser?->is_member)
                && $portalMember !== null
                && (bool) $portalMember->is_active;

            // Member-portal in-app notification bell: unread count. Only computed
            // for the portal user (never admin). Goes through MemberShortcuts so
            // this layout, the /you shortcut grid and the You shell's page-header
            // bell all share ONE memoised count query per request.
            // (The web-push opt-in config is resolved inside
            // <x-notifications.web-push-optin>, which owns that gate now.)
            $portalUnreadCount = ! $isAdmin
                ? \App\Support\Members\MemberShortcuts::unreadNotifications($portalUser)
                : 0;

            // Form-draft autosave (resources/js/admin-autosave.js) — identity for
            // the localStorage key. Before this existed the key was pathname-only,
            // so two admins sharing one browser on the same tenant host were
            // offered each other's drafts. Tenant id is belt-and-braces (tenants
            // already have distinct origins); the guard + user id is the part that
            // actually separates two people on one machine.
            //
            // Derived from the SESSION, not from $isAdmin: AdminNavBuilder sets
            // $isAdmin from request()->routeIs('admin.*'), so one signed-in admin
            // would get scope "…:aN" on /admin/* and "…:u0" on /you — the same
            // person, two different draft namespaces, drafts stranded in whichever
            // one they weren't looking at. The admin guard wins when both are
            // authenticated so the namespace is stable for a whole session.
            // tenant() is null-safe in the central context (it returns null when
            // no Tenant is bound), so this never throws off-tenant.
            $autosaveTenantId = (string) (tenant('id') ?? 'central');
            $autosaveIdentity = $adminGuard->check()
                ? 'a'.$adminGuard->id()
                : ($userGuard->check() ? 'u'.$userGuard->id() : 'anon');
            $autosaveScope = 't'.$autosaveTenantId.':'.$autosaveIdentity;
        @endphp

        <header class="fixed left-0 top-0 z-50 flex h-[65px] w-full items-center bg-[#1f1108] shadow-sm" style="border-bottom: 0.5px solid #40342d;">
            <div class="sidebar-logo-area flex h-full w-[64px] flex-shrink-0 items-center justify-center border-white/10 px-3 md:w-[250px] md:border-r md:px-4">
                <a href="{{ $isAdmin ? route('admin.dashboard') : route('dashboard') }}" class="flex items-center">
                    {{-- Mobile: small circular logo. --}}
                    <img src="{{ $sidebarFaviconUrl }}" alt="{{ config('app.name') }}" class="h-9 w-9 rounded-full object-cover md:hidden">
                    {{-- Desktop logos wrapped so the responsive `hidden md:flex` lives on a
                         node the sidebar-collapse JS never touches — the JS toggles `hidden`
                         on [data-logo-full]/[data-logo-icon] directly, which would otherwise
                         strip our mobile-hide and leak the full logo onto phones. --}}
                    <span class="hidden items-center md:flex">
                        <img src="{{ $sidebarLogoUrl }}" alt="{{ config('app.name') }}" class="h-10 object-contain" data-logo-full>
                        <img src="{{ $sidebarFaviconUrl }}" alt="{{ config('app.name') }}" class="hidden h-8 w-8 object-contain" data-logo-icon>
                    </span>
                </a>
            </div>
            <div class="flex flex-1 items-center justify-between pl-4 pr-2 md:pl-6 md:pr-6">
                @unless (request()->routeIs('admin.dashboard') || request()->routeIs('dashboard'))
                    <button type="button" class="md:hidden flex h-9 w-9 items-center justify-center rounded-full text-white/90 hover:bg-white/10 focus:outline-none" aria-label="{{ __('Back') }}" onclick="if (window.history.length > 1) { window.history.back(); } else { window.location.href='{{ $isAdmin ? route('admin.dashboard') : route('dashboard') }}'; }">
                        <i aria-hidden="true" class="ph ph-arrow-left text-[20px]"></i>
                    </button>
                @endunless
                <div class="hidden items-center gap-5 md:flex">
                    <button type="button" id="sidebar-toggle" class="text-white focus:outline-none">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-[px] w-[20px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5M3.75 17.25h16.5" />
                        </svg>
                    </button>
                    <button type="button" id="calculator-toggle" class="text-white focus:outline-none" title="{{ __('Calculator') }}" onclick="var m=document.getElementById('calculator-modal'),b=document.getElementById('calculator-body'),r=this.getBoundingClientRect();m.style.display='flex';b.style.top=(r.bottom+8)+'px';b.style.left=r.left+'px'">
                        <i aria-hidden="true" class="ph ph-calculator text-[18px] h-[18px]"></i>
                    </button>
                    @if ($isAdmin && \App\Support\Settings\Settings::isModuleEnabled('admin_todos'))
                        @livewire('admin.todos.mini-todo-panel')
                    @endif

                    @if ($isAdmin && \App\Support\Settings\Settings::isModuleEnabled('admin_mailbox'))
                        @livewire('admin.mailbox.mini-mail-panel')
                    @endif

                    @if ($isAdmin && \App\Support\Permissions\PermissionHelper::adminCan($adminGuard->user(), 'settings.manage'))
                        <a href="{{ route('admin.app-store') }}" class="text-white focus:outline-none relative" title="{{ __('App Store') }}">
                            <i aria-hidden="true" class="ph ph-storefront text-[18px] h-[18px]"></i>
                        </a>
                    @endif

                </div>
                <div class="ml-auto flex items-center gap-5">
                    <button type="button" class="md:hidden flex h-9 w-9 items-center justify-center rounded-full text-white/90 hover:bg-white/10 focus:outline-none" aria-label="{{ __('Search') }}" aria-haspopup="dialog" onclick="window.dispatchEvent(new CustomEvent('admin-open-search'))">
                        <i aria-hidden="true" class="ph ph-magnifying-glass text-[20px]"></i>
                    </button>
                    @if ($isAdmin)
                        <div class="hidden md:block">@livewire('admin.sms-status-indicator')</div>
                    @endif

                    @unless ($isAdmin)
                        {{-- Web-push opt-in + the window.__FEWA_WEBPUSH__ bootstrap
                             (the component @pushes the script onto the `scripts`
                             stack flushed at the end of <body>). SHARED with the
                             /you hub — see components/notifications/web-push-optin:
                             this used to be inlined here and here ONLY, so the You
                             shell inherited no way to register a push token. The
                             component re-checks WebPushConfig::isConfigured()
                             itself, so the gate is identical. --}}
                        <x-notifications.web-push-optin variant="dark" />

                        {{-- In-app notification bell -> full Feed page. --}}
                        <a href="{{ route('dashboard.notifications.index') }}"
                            class="relative flex h-9 w-9 items-center justify-center rounded-full text-white/90 transition hover:bg-white/10 focus:outline-none"
                            aria-label="{{ __('notifications.feed.page_title') }}"
                            title="{{ __('notifications.feed.page_title') }}">
                            <i aria-hidden="true" class="ph ph-bell text-[20px]"></i>
                            @if ($portalUnreadCount > 0)
                                <span class="absolute -right-0.5 -top-0.5 inline-flex min-w-[18px] items-center justify-center rounded-full bg-brand-primary px-1 py-0.5 text-[10px] font-semibold leading-none text-white">{{ $portalUnreadCount > 99 ? '99+' : $portalUnreadCount }}</span>
                            @endif
                        </a>
                    @endunless

                    <div class="relative" id="user-menu-wrapper">
                        <button id="user-menu-toggle" class="flex items-center gap-3 text-white transition hover:text-white/80 focus:outline-none">
                            <span class="flex h-9 w-9 items-center justify-center rounded-full bg-white/15 text-sm text-white">
                                {{ $accountInitial }}
                            </span>
                            <span class="hidden text-sm md:block">{{ $displayUser?->name ?? __('nav.actions.account') }}</span>
                        </button>
                        <div id="user-menu-dropdown" class="absolute right-0 z-50 mt-3 hidden w-56 border border-[#40342d] bg-[#1f1108] p-1 shadow-lg">
                            <div class="border-b border-white/10 px-3 py-2">
                                <p class="text-sm text-white">{{ $displayUser?->name }}</p>
                                <p class="text-xs text-white/40">{{ $displayUser?->email }}</p>
                            </div>
                            <div class="py-1">
                                <button data-open-modal="profile-modal" class="flex w-full items-center gap-2 px-3 py-2 text-sm text-white/70 transition hover:bg-white/5 hover:text-white">
                                    <x-icon name="nav-user-profile" class="h-4 w-4" />
                                    {{ __('profile.title') }}
                                </button>
                                <button data-open-modal="password-modal" class="flex w-full items-center gap-2 px-3 py-2 text-sm text-white/70 transition hover:bg-white/5 hover:text-white">
                                    <x-icon name="nav-admin-general" class="h-4 w-4" />
                                    {{ __('Change Password') }}
                                </button>
                            </div>
                            <div class="border-t border-white/10 px-3 py-2">
                                <p class="mb-1.5 text-[10px] uppercase tracking-widest text-white/30">{{ __('Language') }}</p>
                                <x-nav.language-switcher :supported="\App\Support\Settings\Settings::supportedLocales()" :active="app()->getLocale()" />
                            </div>
                            <div class="border-t border-white/10 py-1">
                                @if ($isAdmin)
                                    {{-- data-autosave-logout: admin-autosave.js drops every
                                         draft belonging to this identity on submit, so a
                                         shared browser never hands them to the next login. --}}
                                    <form method="POST" action="{{ route('admin.logout') }}" data-autosave-logout>
                                        @csrf
                                        <button type="submit" class="flex w-full items-center gap-2 px-3 py-2 text-sm text-red-400 transition hover:bg-white/5 hover:text-red-300">
                                            <x-icon name="nav-action-logout" :filled="false" class="h-4 w-4" />
                                            {{ __('nav.actions.logout') }}
                                        </button>
                                    </form>
                                @elseif ($userGuard->check())
                                    <form method="POST" action="{{ route('logout') }}" data-autosave-logout>
                                        @csrf
                                        <button type="submit" class="flex w-full items-center gap-2 px-3 py-2 text-sm text-red-400 transition hover:bg-white/5 hover:text-red-300">
                                            <x-icon name="nav-action-logout" :filled="false" class="h-4 w-4" />
                                            {{ __('nav.actions.logout') }}
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </header>

        @if ($isAdmin)
            {{-- "Install this app" PWA bar — MOBILE ONLY (md:hidden), in normal
                 flow right below the fixed header so it pushes content down on
                 phones. Hidden by default; revealed only when the browser fires
                 beforeinstallprompt AND the app is not already installed. Dismiss
                 (×) hides it for the session. Never shows on desktop or once
                 installed. --}}
            <div id="pwa-install-bar"
                 class="hidden md:hidden fixed left-0 right-0 top-[65px] z-40 flex w-full items-center gap-3 bg-[#2a1a0e] px-4 text-white"
                 style="height: 44px;">
                <button type="button" id="pwa-install-btn"
                        class="flex flex-1 items-center gap-2 text-left text-sm focus:outline-none">
                    <i aria-hidden="true" class="ph ph-device-mobile text-[18px]"></i>
                    <span>{{ __('Install this app') }}</span>
                </button>
                <button type="button" id="pwa-install-dismiss"
                        class="flex h-7 w-7 flex-shrink-0 items-center justify-center rounded-full text-white/70 hover:bg-white/10 hover:text-white focus:outline-none"
                        aria-label="{{ __('Close') }}">
                    <i aria-hidden="true" class="ph ph-x text-[16px]"></i>
                </button>
            </div>
            <script>
                (function () {
                    var bar = document.getElementById('pwa-install-bar');
                    if (!bar) return;
                    var installBtn = document.getElementById('pwa-install-btn');
                    var dismissBtn = document.getElementById('pwa-install-dismiss');
                    var deferredPrompt = null;

                    function isStandalone() {
                        return (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches)
                            || window.navigator.standalone === true;
                    }
                    function dismissedThisSession() {
                        try { return sessionStorage.getItem('pwa-install-dismissed') === '1'; }
                        catch (e) { return false; }
                    }
                    function showBar() {
                        if (isStandalone() || dismissedThisSession() || !deferredPrompt) return;
                        bar.classList.remove('hidden');
                        document.body.classList.add('pwa-install-visible');
                    }
                    function hideBar() {
                        bar.classList.add('hidden');
                        document.body.classList.remove('pwa-install-visible');
                    }

                    window.addEventListener('beforeinstallprompt', function (e) {
                        e.preventDefault();
                        deferredPrompt = e;
                        showBar();
                    });

                    if (installBtn) {
                        installBtn.addEventListener('click', function () {
                            if (!deferredPrompt) { hideBar(); return; }
                            deferredPrompt.prompt();
                            if (deferredPrompt.userChoice && typeof deferredPrompt.userChoice.then === 'function') {
                                deferredPrompt.userChoice.then(function () {
                                    deferredPrompt = null;
                                    hideBar();
                                });
                            } else {
                                deferredPrompt = null;
                                hideBar();
                            }
                        });
                    }

                    if (dismissBtn) {
                        dismissBtn.addEventListener('click', function () {
                            try { sessionStorage.setItem('pwa-install-dismissed', '1'); } catch (e) {}
                            hideBar();
                        });
                    }

                    window.addEventListener('appinstalled', function () {
                        deferredPrompt = null;
                        hideBar();
                    });
                })();
            </script>
        @endif

        <div class="pwa-content-offset flex flex-1 pt-[65px] md:flex-row">
        <aside data-dashboard-sidebar x-data="dashboardNavSearch()" class="fixed left-0 top-[65px] hidden h-[calc(100vh-65px)] w-[250px] flex-shrink-0 flex-col bg-[#1f1108] text-white md:flex">
            {{-- Sticky sidebar search — live-filters the nav below (client-side only). Hidden when the rail is collapsed. --}}
            <div data-nav-label class="flex-shrink-0 px-2.5 pb-2 pt-3">
                <div class="relative">
                    <i aria-hidden="true" class="ph ph-magnifying-glass pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-[15px] text-white/40"></i>
                    <input type="search" x-model="q" @keydown.escape="q = ''"
                        aria-label="{{ __('Search menu') }}" placeholder="{{ __('Search menu…') }}"
                        class="w-full rounded-md border border-white/10 bg-white/[0.06] py-1.5 pl-8 pr-2 text-[13px] text-white placeholder-white/40 transition focus:border-white/25 focus:bg-white/10 focus:outline-none">
                </div>
            </div>
            <nav x-effect="filterNav(q)" class="flex-1 overflow-y-auto px-1.5 pt-1" id="dashboard-nav">
                @if ($isAdmin)
                    @if ($adminNavStandalone->isNotEmpty())
                        @foreach ($adminNavStandalone as $item)
                            @php
                                $active = request()->routeIs($item['route'].'*');
                            @endphp
                            <a href="{{ route($item['route']) }}" data-tooltip="{{ $item['label'] }}"
                                class="flex items-center gap-2.5 px-3 py-2 text-[15px] transition {{ $active ? 'bg-white/15 text-white backdrop-blur-sm' : 'text-white/60 hover:bg-white/5 hover:text-white' }}">
                                <x-icon :name="$item['icon'] ?? ('nav-'.\Illuminate\Support\Str::slug($item['label']))" :filled="false" class="flex-shrink-0" />
                                <span data-nav-label>{{ $item['label'] }}</span>
                            </a>
                        @endforeach
                    @endif

                    @foreach ($adminNavGroups as $group)
                        @if ($group['items']->isNotEmpty())
                            @if (!empty($group['collapsible']))
                                @php
                                    $hasActiveChild = $group['items']->contains(fn ($item) => request()->routeIs(($item['route'] ?? '').'*'));
                                @endphp
                                <div data-nav-group x-data="{ open: {{ $hasActiveChild ? 'true' : 'false' }} }">
                                    <button @click="open = !open" data-tooltip="{{ $group['label'] }}"
                                        class="flex w-full items-center gap-2.5 px-3 py-2 text-[15px] transition {{ $hasActiveChild ? 'bg-white/15 text-white backdrop-blur-sm' : 'text-white/60 hover:bg-white/5 hover:text-white' }}">
                                        <x-icon :name="$group['icon'] ?? 'nav-admin-general'" :filled="false" class="flex-shrink-0" />
                                        <span data-nav-label>{{ $group['label'] }}</span>
                                        <i :class="open ? 'ph-caret-up' : 'ph-caret-down'" class="ph ml-auto flex-shrink-0 text-xs opacity-50" data-nav-label></i>
                                    </button>
                                    <div x-show="open" x-cloak
                                        x-transition:enter="transition-all duration-150 ease-out"
                                        x-transition:enter-start="opacity-0 -translate-y-1"
                                        x-transition:enter-end="opacity-100 translate-y-0"
                                        x-transition:leave="transition-all duration-100 ease-in"
                                        x-transition:leave-start="opacity-100 translate-y-0"
                                        x-transition:leave-end="opacity-0 -translate-y-1"
                                        class="ml-[38px] space-y-1 border-l border-white/[0.12] py-1">
                                        @foreach ($group['items'] as $item)
                                            @php
                                                $active = request()->routeIs($item['route'].'*');
                                                $routeParams = $item['routeParams'] ?? [];
                                            @endphp
                                            <a href="{{ route($item['route'], $routeParams) }}" data-tooltip="{{ $item['label'] }}"
                                                class="flex items-center gap-2 pl-3 pr-3 py-[7px] text-[13px] transition {{ $active ? 'text-white' : 'text-white/50 hover:text-white/80' }}">
                                                <x-icon :name="$item['icon'] ?? ('nav-'.\Illuminate\Support\Str::slug($item['label']))" :filled="false" class="flex-shrink-0 text-[15px]" />
                                                <span data-nav-label>{{ $item['label'] }}</span>
                                            </a>
                                        @endforeach
                                    </div>
                                </div>
                            @else
                                @foreach ($group['items'] as $item)
                                    @php
                                        $active = request()->routeIs($item['route'].'*');
                                        $routeParams = $item['routeParams'] ?? [];
                                        $badge = (int) ($item['badge'] ?? 0);
                                    @endphp
                                    <a href="{{ route($item['route'], $routeParams) }}" data-tooltip="{{ $item['label'] }}"
                                        class="flex items-center gap-2.5 px-3 py-2 text-[15px] transition {{ $active ? 'bg-white/15 text-white backdrop-blur-sm' : 'text-white/60 hover:bg-white/5 hover:text-white' }}">
                                        <x-icon :name="$item['icon'] ?? ('nav-'.\Illuminate\Support\Str::slug($item['label']))" :filled="false" class="flex-shrink-0" />
                                        <span data-nav-label>{{ $item['label'] }}</span>
                                        @if ($badge > 0)
                                            <span data-nav-label class="ml-auto inline-flex min-w-[20px] items-center justify-center rounded-full bg-brand-primary px-1.5 py-0.5 text-[11px] font-semibold leading-none text-white">{{ $badge > 99 ? '99+' : $badge }}</span>
                                        @endif
                                    </a>
                                @endforeach
                            @endif
                        @endif
                    @endforeach
                @else
                    @foreach ($navItems as $item)
                        @php
                            $active = request()->routeIs($item['route'].'*');
                            $routeParams = $item['routeParams'] ?? [];
                        @endphp
                        <a href="{{ route($item['route'], $routeParams) }}" data-tooltip="{{ $item['label'] }}"
                            class="flex items-center gap-2.5 px-3 py-2 text-[15px] transition {{ $active ? 'bg-white/15 text-white backdrop-blur-sm' : 'text-white/60 hover:bg-white/5 hover:text-white' }}">
                            <x-icon :name="$item['icon'] ?? ('nav-'.\Illuminate\Support\Str::slug($item['label']))" :filled="false" class="flex-shrink-0" />
                            <span data-nav-label>{{ $item['label'] }}</span>
                        </a>
                    @endforeach
                @endif
            </nav>
            <footer class="flex-shrink-0 px-4 py-4 text-xs text-white/40" style="border-top: 0.5px solid #40342d;">
                &copy; {{ now()->year }} <a href="https://fewatech.com.np" target="_blank" rel="noopener noreferrer" class="text-white/60 transition hover:text-white">Fewa Technologies</a>
            </footer>
        </aside>

        <div class="sidebar-main-offset flex min-w-0 flex-1 flex-col md:ml-[250px]">
            {{-- data-autosave-root activates resources/js/admin-autosave.js.
                 data-autosave-scope namespaces the localStorage key to this
                 tenant + signed-in identity ($autosaveScope, built in the PHP
                 block above); the data-autosave-i18n-* attributes carry the
                 restore-banner AND save-failure copy so the module has no
                 hardcoded English. Every key here is asserted against
                 lang/{en,ne}/js.php by AutosaveTranslationWiringTest — add an
                 attribute and its translations together or that test fails.
                 Do NOT spell any raw-block Blade directive inside this comment:
                 storeUncompiledBlocks() runs before comments are stripped, so it
                 would pair with the next real one and swallow the rest of the
                 file. --}}
            <main data-autosave-root
                data-autosave-scope="{{ $autosaveScope }}"
                data-autosave-i18n-message="{{ __('js.autosave.message') }}"
                data-autosave-i18n-restore="{{ __('js.autosave.restore') }}"
                data-autosave-i18n-discard="{{ __('js.autosave.discard') }}"
                data-autosave-i18n-attachments="{{ __('js.autosave.attachments') }}"
                data-autosave-i18n-skipped="{{ __('js.autosave.skipped') }}"
                data-autosave-i18n-save-failed="{{ __('js.autosave.save_failed') }}"
                data-autosave-i18n-session-expired="{{ __('js.autosave.session_expired') }}"
                data-autosave-i18n-offline="{{ __('js.autosave.offline') }}"
                data-autosave-i18n-draft-kept="{{ __('js.autosave.draft_kept') }}"
                data-autosave-i18n-dismiss="{{ __('js.autosave.dismiss') }}"
                @class([
                    'min-w-0 flex-1 bg-surface px-4 pb-24 pt-6 md:px-8 md:py-8 md:pb-8',
                    'admin-mobile-surface' => ($isAdmin ?? false),
                ])>
                {{-- Landmark heading for screen-reader users; pages may render their own visible heading in the body. --}}
                <h1 class="sr-only">{{ $title ?? config('app.name') }}</h1>
                @yield('content')
                {{ $slot ?? '' }}
            </main>
        </div>
    </div>
    </div>

    @if (! $isAdmin)
        {{-- Member portal mobile bottom nav — shared app-style bar (hideAt=md so it
             hands over to the desktop sidebar at the md breakpoint). A "Home" tab
             routes back to the tenant public site (members reach the portal via the
             public "You" tab and need an obvious way back out); the profile is the
             "You" tab. --}}
        <x-public.app-bottom-nav
            hide-at="md"
            :tabs="[['route' => 'public.home', 'icon' => 'home', 'label' => __('nav.bottom.home'), 'match' => 'public.home']]"
            :show-you="true"
            :is-authed="true"
            :is-verified="$portalIsVerified"
            :show-member-links="true"
            :avatar-url="$portalAvatarUrl"
            :has-avatar="$portalHasAvatar"
            :user-name="$displayUser?->name"
            :aria-label="__('nav.user.profile')"
        />
    @endif

    {{-- Admin mobile bottom tab bar (md:hidden, gated internally by $isAdmin) --}}
    @include('layouts.partials.admin-bottom-nav')

    {{-- Profile Modal --}}
    <div id="profile-modal" class="fixed inset-0 z-[60] hidden items-center justify-center">
        <div class="fixed inset-0 bg-black/50" data-modal-close="profile-modal"></div>
        <div class="relative z-10 w-full max-w-md border border-border bg-white p-6 shadow-xl">
            <div class="mb-6 flex items-center justify-between">
                <h2 class="text-lg text-text">{{ __('profile.title') }}</h2>
                <button data-modal-close="profile-modal" class="text-text-muted hover:text-text">&times;</button>
            </div>
            <div class="space-y-4">
                <div>
                    <label class="text-xs uppercase tracking-wide text-text-muted">{{ __('Name') }}</label>
                    <p class="mt-1 text-sm text-text">{{ $displayUser?->name ?? '-' }}</p>
                </div>
                <div>
                    <label class="text-xs uppercase tracking-wide text-text-muted">{{ __('Email') }}</label>
                    <p class="mt-1 text-sm text-text">{{ $displayUser?->email ?? '-' }}</p>
                </div>
            </div>
            <div class="mt-6 flex justify-end">
                <button data-modal-close="profile-modal" class="px-4 py-2 text-sm text-text-muted hover:text-text">{{ __('Close') }}</button>
            </div>
        </div>
    </div>

    {{-- Change Password Modal --}}
    <div id="password-modal" class="fixed inset-0 z-[60] hidden items-center justify-center">
        <div class="fixed inset-0 bg-black/50" data-modal-close="password-modal"></div>
        <div class="relative z-10 w-full max-w-md border border-border bg-white p-6 shadow-xl">
            <div class="mb-6 flex items-center justify-between">
                <h2 class="text-lg text-text">{{ __('Change Password') }}</h2>
                <button data-modal-close="password-modal" class="text-text-muted hover:text-text">&times;</button>
            </div>
            <div id="password-success" class="mb-4 hidden border border-green-200 bg-green-50 px-3 py-2 text-sm text-green-700"></div>
            <div id="password-error" class="mb-4 hidden border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700"></div>
            <form id="password-form" class="space-y-4">
                <div>
                    <label class="text-xs uppercase tracking-wide text-text-muted">{{ __('Current Password') }}</label>
                    <input type="password" name="current_password" class="mt-1 w-full border border-border bg-white px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none" required>
                </div>
                <div>
                    <label class="text-xs uppercase tracking-wide text-text-muted">{{ __('New Password') }}</label>
                    <input type="password" name="password" class="mt-1 w-full border border-border bg-white px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none" required>
                </div>
                <div>
                    <label class="text-xs uppercase tracking-wide text-text-muted">{{ __('Confirm New Password') }}</label>
                    <input type="password" name="password_confirmation" class="mt-1 w-full border border-border bg-white px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none" required>
                </div>
                <div class="flex justify-end gap-3">
                    <button type="button" data-modal-close="password-modal" class="px-4 py-2 text-sm text-text-muted hover:text-text">{{ __('Cancel') }}</button>
                    <button type="submit" id="password-submit" class="bg-brand-primary px-4 py-2 text-sm text-white hover:bg-brand-primary-600 disabled:opacity-50">{{ __('Update') }}</button>
                </div>
            </form>
        </div>
    </div>

    <x-dashboard.document-modal />

    <x-layout.toast-manager />

    {{-- NOTE: the web-push bootstrap (window.__FEWA_WEBPUSH__ + web-push.js) used
         to be inlined here. It now lives in <x-notifications.web-push-optin>,
         rendered in the header above, which @pushes it onto this stack — one
         definition, shared with the /you hub. --}}
    @stack('scripts')

    {{-- PWA service worker registration. Served from the site root (/sw.js) with
         scope '/' so it covers /admin. Harmless if the browser lacks SW support
         or the file 404s (the .catch swallows it). --}}
    <script>
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', function () {
                navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(function () {});
            });
        }
    </script>

    {{-- Calculator Modal --}}
    <div id="calculator-modal" class="fixed inset-0 z-[9999] items-start justify-start" style="display:none;">
        <div id="calculator-overlay" class="absolute inset-0 bg-black/30 backdrop-blur-[2px]" onclick="document.getElementById('calculator-modal').style.display='none'"></div>
        <div class="absolute z-10 w-[300px] overflow-hidden rounded-xl border border-white/[0.08] bg-[#1c1c1e] shadow-2xl" id="calculator-body">
            {{-- Header --}}
            <div class="flex items-center justify-between px-4 py-2.5">
                <div class="flex items-center gap-2 text-white/50">
                    <i class="ph ph-calculator text-[14px]"></i>
                    <span class="text-xs font-medium tracking-wide uppercase">{{ __('Calculator') }}</span>
                </div>
                <button type="button" class="flex h-6 w-6 items-center justify-center rounded-md text-white/30 transition hover:bg-white/10 hover:text-white/70" onclick="document.getElementById('calculator-modal').style.display='none'">
                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            {{-- Display --}}
            <div class="px-5 pb-2 pt-1">
                <div id="calc-expression" class="min-h-[20px] text-right text-xs text-white/35 truncate"></div>
                <div id="calc-display" class="text-right text-[32px] font-extralight tracking-tight text-white leading-tight mt-1">0</div>
            </div>
            {{-- Divider --}}
            <div class="mx-4 h-px bg-white/[0.06]"></div>
            {{-- Buttons --}}
            <div class="grid grid-cols-4 gap-1.5 p-3" id="calc-buttons">
                <button data-calc="C" class="calc-fn">AC</button>
                <button data-calc="±" class="calc-fn">+/−</button>
                <button data-calc="%" class="calc-fn">%</button>
                <button data-calc="/" class="calc-op">÷</button>
                <button data-calc="7" class="calc-num">7</button>
                <button data-calc="8" class="calc-num">8</button>
                <button data-calc="9" class="calc-num">9</button>
                <button data-calc="*" class="calc-op">×</button>
                <button data-calc="4" class="calc-num">4</button>
                <button data-calc="5" class="calc-num">5</button>
                <button data-calc="6" class="calc-num">6</button>
                <button data-calc="-" class="calc-op">−</button>
                <button data-calc="1" class="calc-num">1</button>
                <button data-calc="2" class="calc-num">2</button>
                <button data-calc="3" class="calc-num">3</button>
                <button data-calc="+" class="calc-op">+</button>
                <button data-calc="0" class="calc-num col-span-2">0</button>
                <button data-calc="." class="calc-num">.</button>
                <button data-calc="=" class="calc-eq">=</button>
            </div>
        </div>
    </div>
    <style>
        #calc-buttons button {
            display: flex; align-items: center; justify-content: center;
            height: 48px; border-radius: 10px; font-size: 16px; font-weight: 400;
            transition: background 0.1s, transform 0.08s; user-select: none; border: none; cursor: pointer;
        }
        #calc-buttons button:active { transform: scale(0.95); }
        .calc-num { background: #2c2c2e; color: #fff; }
        .calc-num:hover { background: #3a3a3c; }
        .calc-fn { background: #3a3a3c; color: #a1a1a6; }
        .calc-fn:hover { background: #48484a; }
        .calc-op { background: #d4830a; color: #fff; }
        .calc-op:hover { background: #e8951a; }
        .calc-op.active { background: #fff; color: #d4830a; }
        .calc-eq { background: #d4830a; color: #fff; font-weight: 500; }
        .calc-eq:hover { background: #e8951a; }
    </style>

    <script>
        // Persist sidebar scroll position
        (function() {
            const nav = document.getElementById('dashboard-nav');
            if (!nav) return;

            const storageKey = 'dashboard-sidebar-scroll';

            // Restore scroll position on page load
            const savedScroll = sessionStorage.getItem(storageKey);
            if (savedScroll) {
                nav.scrollTop = parseInt(savedScroll, 10);
            }

            // Save scroll position when navigating away
            nav.addEventListener('scroll', function() {
                sessionStorage.setItem(storageKey, nav.scrollTop.toString());
            });

            // Also save on link clicks
            const links = nav.querySelectorAll('a');
            links.forEach(function(link) {
                link.addEventListener('click', function() {
                    sessionStorage.setItem(storageKey, nav.scrollTop.toString());
                });
            });
        })();

        // User menu dropdown
        (function() {
            var toggle = document.getElementById('user-menu-toggle');
            var dropdown = document.getElementById('user-menu-dropdown');
            if (!toggle || !dropdown) return;

            toggle.addEventListener('click', function(e) {
                e.stopPropagation();
                dropdown.classList.toggle('hidden');
            });

            document.addEventListener('click', function(e) {
                if (!dropdown.contains(e.target) && !toggle.contains(e.target)) {
                    dropdown.classList.add('hidden');
                }
            });
        })();

        // Modal helpers
        (function() {
            function openModal(id) {
                var modal = document.getElementById(id);
                if (modal) {
                    modal.classList.remove('hidden');
                    modal.classList.add('flex');
                }
            }

            function closeModal(id) {
                var modal = document.getElementById(id);
                if (modal) {
                    modal.classList.add('hidden');
                    modal.classList.remove('flex');
                }
            }

            // Open modal buttons
            document.querySelectorAll('[data-open-modal]').forEach(function(btn) {
                btn.addEventListener('click', function() {
                    var id = btn.getAttribute('data-open-modal');
                    var dropdown = document.getElementById('user-menu-dropdown');
                    if (dropdown) dropdown.classList.add('hidden');
                    openModal(id);
                });
            });

            // Close modal buttons & backdrops
            document.querySelectorAll('[data-modal-close]').forEach(function(btn) {
                btn.addEventListener('click', function() {
                    closeModal(btn.getAttribute('data-modal-close'));
                });
            });

            // Escape key closes modals
            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape') {
                    document.querySelectorAll('#profile-modal, #password-modal').forEach(function(modal) {
                        modal.classList.add('hidden');
                        modal.classList.remove('flex');
                    });
                }
            });

            // Password form submit
            var form = document.getElementById('password-form');
            if (form) {
                form.addEventListener('submit', function(e) {
                    e.preventDefault();
                    var successEl = document.getElementById('password-success');
                    var errorEl = document.getElementById('password-error');
                    var submitBtn = document.getElementById('password-submit');
                    var current = form.querySelector('[name="current_password"]').value;
                    var password = form.querySelector('[name="password"]').value;
                    var confirm = form.querySelector('[name="password_confirmation"]').value;

                    successEl.classList.add('hidden');
                    errorEl.classList.add('hidden');

                    if (!current || !password || !confirm) {
                        errorEl.textContent = '{{ __("All fields are required.") }}';
                        errorEl.classList.remove('hidden');
                        return;
                    }
                    if (password !== confirm) {
                        errorEl.textContent = '{{ __("Passwords do not match.") }}';
                        errorEl.classList.remove('hidden');
                        return;
                    }
                    if (password.length < 8) {
                        errorEl.textContent = '{{ __("Password must be at least 8 characters.") }}';
                        errorEl.classList.remove('hidden');
                        return;
                    }

                    submitBtn.disabled = true;
                    submitBtn.textContent = '{{ __("Saving...") }}';

                    fetch('{{ $isAdmin ? route("admin.password.update") : "#" }}', {
                        method: 'PATCH',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}',
                            'Accept': 'application/json'
                        },
                        body: JSON.stringify({ current_password: current, password: password, password_confirmation: confirm })
                    })
                    .then(function(r) { return r.json().then(function(d) { return { ok: r.ok, data: d }; }); })
                    .then(function(res) {
                        submitBtn.disabled = false;
                        submitBtn.textContent = '{{ __("Update") }}';
                        if (res.ok) {
                            successEl.textContent = res.data.message || '{{ __("Password changed successfully.") }}';
                            successEl.classList.remove('hidden');
                            form.reset();
                        } else {
                            var msg = res.data.message || (res.data.errors && (res.data.errors.current_password && res.data.errors.current_password[0]) || (res.data.errors.password && res.data.errors.password[0])) || '{{ __("Failed to change password.") }}';
                            errorEl.textContent = msg;
                            errorEl.classList.remove('hidden');
                        }
                    })
                    .catch(function() {
                        submitBtn.disabled = false;
                        submitBtn.textContent = '{{ __("Update") }}';
                        errorEl.textContent = '{{ __("Something went wrong.") }}';
                        errorEl.classList.remove('hidden');
                    });
                });
            }
        })();

        // Sidebar collapse toggle
        (function() {
            var btn = document.getElementById('sidebar-toggle');
            var sidebar = document.querySelector('[data-dashboard-sidebar]');
            var logoArea = document.querySelector('.sidebar-logo-area');
            var mainOffset = document.querySelector('.sidebar-main-offset');
            var logoFull = document.querySelector('[data-logo-full]');
            var logoIcon = document.querySelector('[data-logo-icon]');
            if (!btn || !sidebar) return;

            var collapsed = localStorage.getItem('sidebar-collapsed') === '1';

            function apply() {
                sidebar.classList.toggle('collapsed', collapsed);
                if (logoArea) logoArea.classList.toggle('collapsed', collapsed);
                if (mainOffset) mainOffset.classList.toggle('collapsed', collapsed);
                if (logoFull) logoFull.classList.toggle('hidden', collapsed);
                if (logoIcon) logoIcon.classList.toggle('hidden', !collapsed);
            }

            // Apply immediately (no transition on load)
            apply();

            // Enable transitions after first paint
            requestAnimationFrame(function() {
                requestAnimationFrame(function() {
                    document.body.classList.add('sidebar-ready');
                });
            });

            btn.addEventListener('click', function() {
                collapsed = !collapsed;
                localStorage.setItem('sidebar-collapsed', collapsed ? '1' : '0');
                document.documentElement.setAttribute('data-sidebar-collapsed', collapsed ? '1' : '0');
                apply();
            });
        })();

        // Calculator modal
        (function() {
            var modal = document.getElementById('calculator-modal');
            if (!modal) return;

            var displayEl = document.getElementById('calc-display');
            var exprEl = document.getElementById('calc-expression');
            var current = '0';
            var previous = '';
            var op = '';
            var resetNext = false;
            var justEvaluated = false;
            var opSymbols = {'+':'+', '-':'−', '*':'×', '/':'÷'};

            function formatNum(n) {
                if (n === 'Error') return 'Error';
                var num = parseFloat(n);
                if (isNaN(num)) return '0';
                if (n.toString().indexOf('.') !== -1 && n.toString().slice(-1) === '.') return n;
                if (Math.abs(num) >= 1e12) return num.toExponential(4);
                var parts = n.toString().split('.');
                parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ',');
                return parts.join('.');
            }

            function updateUI() {
                displayEl.textContent = formatNum(current);
                if (previous && op && !justEvaluated) {
                    exprEl.textContent = formatNum(previous) + ' ' + (opSymbols[op]||op);
                } else {
                    exprEl.textContent = '';
                }
                // highlight active operator
                document.querySelectorAll('#calc-buttons .calc-op').forEach(function(b) {
                    b.classList.toggle('active', !resetNext ? false : b.getAttribute('data-calc') === op);
                });
            }

            function calc(a, b, o) {
                var r;
                switch(o) {
                    case '+': r = a + b; break;
                    case '-': r = a - b; break;
                    case '*': r = a * b; break;
                    case '/': r = b !== 0 ? a / b : 'Error'; break;
                    default: r = b;
                }
                if (r === 'Error') return 'Error';
                return parseFloat(r.toPrecision(12));
            }

            function handleInput(val) {
                justEvaluated = false;
                if (val === 'C') {
                    current = '0'; previous = ''; op = ''; resetNext = false;
                } else if (val === '±') {
                    if (current !== '0') current = current.charAt(0) === '-' ? current.slice(1) : '-' + current;
                } else if (val === '%') {
                    current = String(parseFloat(current) / 100);
                } else if ('+-*/'.indexOf(val) !== -1) {
                    if (previous && op && !resetNext) {
                        var result = calc(parseFloat(previous), parseFloat(current), op);
                        current = String(result);
                    }
                    previous = current;
                    op = val;
                    resetNext = true;
                } else if (val === '=') {
                    if (previous && op) {
                        var expr = formatNum(previous) + ' ' + (opSymbols[op]||op) + ' ' + formatNum(current);
                        var result = calc(parseFloat(previous), parseFloat(current), op);
                        current = String(result);
                        previous = ''; op = ''; resetNext = true;
                        justEvaluated = true;
                        exprEl.textContent = expr + ' =';
                        displayEl.textContent = formatNum(current);
                        document.querySelectorAll('#calc-buttons .calc-op').forEach(function(b) { b.classList.remove('active'); });
                        return;
                    }
                } else if (val === '.') {
                    if (resetNext) { current = '0'; resetNext = false; }
                    if (current.indexOf('.') === -1) current += '.';
                } else {
                    // digit
                    if (justEvaluated) { previous = ''; op = ''; justEvaluated = false; }
                    if (resetNext || current === '0') { current = val; resetNext = false; }
                    else if (current.replace(/[^0-9]/g,'').length < 15) current += val;
                }
                updateUI();
            }

            // Button clicks
            modal.addEventListener('click', function(e) {
                var btn = e.target.closest('[data-calc]');
                if (btn) handleInput(btn.getAttribute('data-calc'));
            });

            // Keyboard support
            var keyMap = { 'Enter': '=', 'Backspace': 'C', 'Delete': 'C', 'c': 'C', 'C': 'C' };
            document.addEventListener('keydown', function(e) {
                if (modal.style.display === 'none') return;
                if (e.key === 'Escape') { modal.style.display = 'none'; return; }
                var val = keyMap[e.key] || null;
                if (!val && /^[0-9.+\-*/%]$/.test(e.key)) val = e.key;
                if (val) { e.preventDefault(); handleInput(val); }
            });
        })();
    </script>
</body>
</html>
