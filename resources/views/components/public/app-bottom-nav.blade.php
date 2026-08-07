{{--
    App-style 5-tab bottom navigation — single source of truth for BOTH the
    public visitor site (layouts/public.blade.php) and the member portal
    (layouts/dashboard.blade.php). Mirrors the NCDA Flutter app's home shell:
    Home · Members · News · Events · You.

    MOBILE-ONLY. The caller passes the breakpoint at which the bar hides
    (`hideAt` => 'lg' for public, 'md' for the member portal) so each surface
    keeps the breakpoint where its primary desktop nav takes over — no width
    shows two navs, and no width shows none.

    No Alpine, no Phosphor font: the public layout has neither, so everything
    here is plain markup + inline SVG so it renders identically on both
    surfaces. The active tenant theme primary drives the active colour via the
    .mobile-bottom-nav* classes (design tokens only, see resources/css/app.css).

    Props:
      - hideAt        : 'lg' | 'md' — Tailwind breakpoint at which the bar hides.
      - tabs          : ?array      — optional route/icon/label items.
      - showYou       : bool        — append the profile/login avatar tab.
      - isAuthed      : bool        — web-guard auth state (drives the You tab).
      - avatarUrl     : ?string     — real uploaded photo URL, or null.
      - hasAvatar     : bool        — true only when a genuine photo exists.
      - userName      : ?string     — for the avatar alt text.
      - isVerified    : bool        — verified member (is_member && member active).
                                      OR'd with MemberIdCardAccess::canSee() to gate
                                      the member-portal ID Card tab, so a card-holder
                                      whose membership flags lapsed keeps the tab.
      - showMemberLinks : bool      — opt-in to the member-portal items (ID Card +
                                      Notifications). Defaults to $isAuthed so the
                                      member portal lights them up automatically
                                      while the public site stays unchanged.
--}}
@props([
    'hideAt' => 'lg',
    'tabs' => null,
    'showYou' => true,
    'isAuthed' => false,
    'avatarUrl' => null,
    'hasAvatar' => false,
    'userName' => null,
    'ariaLabel' => null,
    'isVerified' => false,
    'showMemberLinks' => null,
])

@php
    use Illuminate\Support\Facades\Route;

    $currentRoute = Route::currentRouteName() ?? '';
    $hideClass = $hideAt === 'md' ? 'md:hidden' : 'lg:hidden';

    // A destination is available for THIS tenant only when its route is
    // registered AND its gating module is enabled for the tenant's sector.
    // Route::has() alone is tenant-blind: tenant routes are registered globally
    // and gated at request time by `module:` middleware, so Route::has returns
    // true for every tenant regardless of sector. Pair it with the sector-aware
    // Settings gate (null module → no gate → always available, e.g. public.home).
    $routeAvailable = static function (string $name): bool {
        if (! \Illuminate\Support\Facades\Route::has($name)) {
            return false;
        }
        $module = \App\Support\Cms\MenuTree::routeModule($name);

        return $module === null || \App\Support\Settings\Settings::isModuleEnabled($module);
    };

    if (is_array($tabs)) {
        $tabs = array_values(array_filter($tabs, static fn (array $tab): bool => $routeAvailable($tab['route'] ?? '')));
    } else {
        // First available route from a candidate list (route registered AND its
        // module enabled for this tenant's sector — see $routeAvailable).
        $firstRoute = static function (array $candidates) use ($routeAvailable): ?string {
            foreach ($candidates as $name) {
                if ($routeAvailable($name)) {
                    return $name;
                }
            }
            return null;
        };

        // Fallback chain shared by the three module-gated middle tabs, in priority
        // order, when the tab's own destination is unavailable for this tenant.
        $fallbacks = [
            'public.notices',
            'public.downloads',
            'public.about',
            'public.contact',
        ];

        // Label/icon for each fallback route — hoisted out so both $resolveTab and
        // the top-up loop reuse one definition instead of rebuilding it per call.
        $fallbackLabels = [
            'public.notices' => __('nav.bottom.notices'),
            'public.downloads' => __('nav.bottom.downloads'),
            'public.about' => __('nav.bottom.about'),
            'public.contact' => __('nav.bottom.contact'),
        ];
        $fallbackIcons = [
            'public.notices' => 'notices',
            'public.downloads' => 'downloads',
            'public.about' => 'about',
            'public.contact' => 'contact',
        ];

        // Build a middle tab: prefer its own route, else walk the shared fallback
        // chain. The chosen route's own label is kept (so the icon/label always
        // describe where the tab actually goes).
        $resolveTab = function (string $preferred, string $icon, string $label) use ($firstRoute, $fallbacks, $fallbackLabels, $fallbackIcons, $routeAvailable) {
            if ($routeAvailable($preferred)) {
                return ['route' => $preferred, 'icon' => $icon, 'label' => $label, 'match' => $preferred];
            }

            $fallback = $firstRoute($fallbacks);
            if ($fallback === null) {
                return null;
            }

            return [
                'route' => $fallback,
                'icon' => $fallbackIcons[$fallback] ?? $icon,
                'label' => $fallbackLabels[$fallback] ?? $label,
                'match' => $fallback,
            ];
        };

        $tabs = [];

        if ($routeAvailable('public.home')) {
            $tabs[] = ['route' => 'public.home', 'icon' => 'home', 'label' => __('nav.bottom.home'), 'match' => 'public.home'];
        }

        if ($membersTab = $resolveTab('public.members', 'members', __('nav.bottom.members'))) {
            $tabs[] = $membersTab;
        }
        if ($newsTab = $resolveTab('public.news', 'news', __('nav.bottom.news'))) {
            $tabs[] = $newsTab;
        }
        if ($eventsTab = $resolveTab('public.events', 'events', __('nav.bottom.events'))) {
            $tabs[] = $eventsTab;
        }

        // De-duplicate: if two middle tabs collapsed onto the same fallback route,
        // keep the first and pull in the next distinct fallback so the bar never
        // shows the same destination twice.
        $seen = [];
        $deduped = [];
        foreach ($tabs as $tab) {
            if (in_array($tab['route'], $seen, true)) {
                continue;
            }
            $seen[] = $tab['route'];
            $deduped[] = $tab;
        }
        $tabs = $deduped;

        // Top up to 4 middle/home tabs (You is the 5th) from the fallback chain if
        // de-duplication or missing modules left us short.
        $topUp = $fallbacks;
        while (count($tabs) < 4) {
            $next = null;
            foreach ($topUp as $name) {
                if ($routeAvailable($name) && ! in_array($name, $seen, true)) {
                    $next = $name;
                    break;
                }
            }
            if ($next === null) {
                break;
            }
            $seen[] = $next;
            $tabs[] = ['route' => $next, 'icon' => $fallbackIcons[$next] ?? 'about', 'label' => $fallbackLabels[$next] ?? '', 'match' => $next];
        }
    }

    // Member-portal items (ID Card + Notifications). These are opt-in: the member
    // portal passes showMemberLinks (defaulting to $isAuthed), the public visitor
    // site never sets it. Each item is still subject to the per-tenant
    // $routeAvailable gate. Appended to whatever middle tabs were already
    // resolved, before the You avatar tab.
    //
    // ID CARD GATE. It used to be `$isVerified` alone — the MEMBERSHIP predicate
    // (is_member && member.is_active). MembershipDeprovisioningService clears both
    // flags when a term lapses, so a member holding a valid, un-revoked card lost
    // the tab; and members created outside the two onboarding paths that set
    // is_member never got it at all. The gate is now OR'd with
    // MemberIdCardAccess::canSee() (has-a-card OR verified) — a strict superset,
    // so nothing that shows today can disappear, and a tenant with no ID cards at
    // all still shows nothing to a non-verified user. The $isVerified prop is kept
    // in the OR so any caller force-passing `is-verified` behaves exactly as before.
    $showMemberLinks = $showMemberLinks ?? $isAuthed;
    if ($showMemberLinks && $isAuthed) {
        $canSeeIdCard = $isVerified
            || \App\Support\Members\MemberIdCardAccess::canSee(auth('web')->user());

        if ($canSeeIdCard && $routeAvailable('dashboard.id-card')) {
            $tabs[] = [
                'route' => 'dashboard.id-card',
                'icon' => 'id-card',
                'label' => __('nav.bottom.id_card'),
                'match' => 'dashboard.id-card',
            ];
        }

        // Notifications — the member's notice/notification feed. Prefer a
        // dedicated notifications route if one exists, else the public notices
        // feed (the web notification surface).
        $notificationsRoute = $routeAvailable('public.notifications')
            ? 'public.notifications'
            : ($routeAvailable('public.notices') ? 'public.notices' : null);
        if ($notificationsRoute !== null) {
            $tabs[] = [
                'route' => $notificationsRoute,
                'icon' => 'notifications',
                'label' => __('nav.bottom.notifications'),
                'match' => $notificationsRoute,
            ];
        }
    }

    // The You tab points at the unified public /you page — it shows the sign-in
    // form to guests and the digital ID card + account summary to signed-in
    // members, branching internally (no redirect into the /dashboard portal).
    // Fall back to the legacy targets only if /you isn't registered for this
    // tenant (keeps the bar intact and never emits a missing route).
    $youRoute = $routeAvailable('public.you')
        ? 'public.you'
        : ($isAuthed
            ? ($routeAvailable('dashboard.profile.index') ? 'dashboard.profile.index' : 'public.home')
            : ($routeAvailable('login') ? 'login' : 'public.home'));
    // The You tab stays lit across the WHOLE You shell — the /you hub and every
    // sub-page it links to (profile, ID card, notifications, invoices + invoice
    // detail, membership overview, support). The list is the SSOT in
    // App\Support\Members\MemberShell, derived from MemberShortcuts, so the tab
    // and the shortcut grid can never disagree about what "inside You" means.
    $youActive = \App\Support\Members\MemberShell::isShellRoute($currentRoute)
        || ($youRoute === 'login' && (str_starts_with($currentRoute, 'login') || str_starts_with($currentRoute, 'register')));
@endphp

<nav class="mobile-bottom-nav {{ $hideClass }}" data-app-bottom-nav aria-label="{{ $ariaLabel ?? __('nav.bottom.home') }}">
    <div class="mobile-bottom-nav__items">
        @foreach ($tabs as $item)
            @php
                $matches = $item['matches'] ?? [$item['match'] ?? $item['route']];
                $matches = is_array($matches) ? $matches : [$matches];
                $isActive = false;
                foreach ($matches as $match) {
                    if ($currentRoute === $match || str_starts_with($currentRoute, $match . '.')) {
                        $isActive = true;
                        break;
                    }
                }
            @endphp
            <a
                href="{{ route($item['route']) }}"
                @class([
                    'mobile-bottom-nav__item',
                    'mobile-bottom-nav__item--active' => $isActive,
                ])
                @if ($isActive) aria-current="page" @endif
            >
                <span class="mobile-bottom-nav__icon">
                    @switch($item['icon'])
                        @case('home')
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="{{ $isActive ? 'currentColor' : 'none' }}" stroke="currentColor" stroke-width="{{ $isActive ? 0 : 1.7 }}" class="mobile-bottom-nav__svg" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12 11.2 3.04a1.13 1.13 0 0 1 1.6 0L21.75 12M4.5 9.75v9.75a.75.75 0 0 0 .75.75h4.5v-5.25a.75.75 0 0 1 .75-.75h3a.75.75 0 0 1 .75.75V20.25h4.5a.75.75 0 0 0 .75-.75V9.75" />
                            </svg>
                            @break
                        @case('members')
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="{{ $isActive ? 'currentColor' : 'none' }}" stroke="currentColor" stroke-width="{{ $isActive ? 0 : 1.7 }}" class="mobile-bottom-nav__svg" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.34 9.34 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.32 12.32 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" />
                            </svg>
                            @break
                        @case('news')
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="{{ $isActive ? 'currentColor' : 'none' }}" stroke="currentColor" stroke-width="{{ $isActive ? 0 : 1.7 }}" class="mobile-bottom-nav__svg" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 7.5h1.5m-1.5 3h1.5m-7.5 3h7.5m-7.5 3h7.5m3-9h3.375c.621 0 1.125.504 1.125 1.125V18a2.25 2.25 0 0 1-2.25 2.25M16.5 7.5V18a2.25 2.25 0 0 0 2.25 2.25M16.5 7.5V4.875c0-.621-.504-1.125-1.125-1.125H4.125C3.504 3.75 3 4.254 3 4.875V18a2.25 2.25 0 0 0 2.25 2.25h13.5M6 7.5h3v3H6v-3Z" />
                            </svg>
                            @break
                        @case('events')
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="{{ $isActive ? 'currentColor' : 'none' }}" stroke="currentColor" stroke-width="{{ $isActive ? 0 : 1.7 }}" class="mobile-bottom-nav__svg" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5" />
                            </svg>
                            @break
                        @case('notices')
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="{{ $isActive ? 'currentColor' : 'none' }}" stroke="currentColor" stroke-width="{{ $isActive ? 0 : 1.7 }}" class="mobile-bottom-nav__svg" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.85 23.85 0 0 0 5.454-1.31A8.97 8.97 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.97 8.97 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.26 24.26 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0" />
                            </svg>
                            @break
                        @case('downloads')
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="{{ $isActive ? 'currentColor' : 'none' }}" stroke="currentColor" stroke-width="{{ $isActive ? 0 : 1.7 }}" class="mobile-bottom-nav__svg" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5m-13.5-6L12 15m0 0 4.5-4.5M12 15V3" />
                            </svg>
                            @break
                        @case('about')
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="{{ $isActive ? 'currentColor' : 'none' }}" stroke="currentColor" stroke-width="{{ $isActive ? 0 : 1.7 }}" class="mobile-bottom-nav__svg" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M11.25 11.25l.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.853l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z" />
                            </svg>
                            @break
                        @case('contact')
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="{{ $isActive ? 'currentColor' : 'none' }}" stroke="currentColor" stroke-width="{{ $isActive ? 0 : 1.7 }}" class="mobile-bottom-nav__svg" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 0 0 2.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.106c-.44-.11-.902.055-1.173.417l-.97 1.293c-.282.376-.769.542-1.21.38a12.035 12.035 0 0 1-7.143-7.143c-.162-.441.004-.928.38-1.21l1.293-.97c.363-.271.527-.734.417-1.173L6.963 3.102a1.125 1.125 0 0 0-1.091-.852H4.5A2.25 2.25 0 0 0 2.25 4.5v2.25Z" />
                            </svg>
                            @break
                        @case('id-card')
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="{{ $isActive ? 'currentColor' : 'none' }}" stroke="currentColor" stroke-width="{{ $isActive ? 0 : 1.7 }}" class="mobile-bottom-nav__svg" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75A2.25 2.25 0 0 1 6 4.5h12a2.25 2.25 0 0 1 2.25 2.25v10.5A2.25 2.25 0 0 1 18 19.5H6a2.25 2.25 0 0 1-2.25-2.25V6.75Zm3 3.75a1.5 1.5 0 1 1 3 0 1.5 1.5 0 0 1-3 0Zm6 .75h4.5m-4.5 3h4.5m-9 3h9" />
                            </svg>
                            @break
                        @case('notifications')
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="{{ $isActive ? 'currentColor' : 'none' }}" stroke="currentColor" stroke-width="{{ $isActive ? 0 : 1.7 }}" class="mobile-bottom-nav__svg" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.85 23.85 0 0 0 5.454-1.31A8.97 8.97 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.97 8.97 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.26 24.26 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0" />
                            </svg>
                            @break
                    @endswitch
                </span>
                <span class="mobile-bottom-nav__label">{{ $item['label'] }}</span>
            </a>
        @endforeach

        @if ($showYou)
            {{-- You — circular avatar (member) or person icon (guest). Always present. --}}
            <a
                href="{{ route($youRoute) }}"
                @class([
                    'mobile-bottom-nav__item',
                    'mobile-bottom-nav__item--you',
                    'mobile-bottom-nav__item--active' => $youActive,
                ])
                @if ($youActive) aria-current="page" @endif
            >
                <span @class([
                    'mobile-bottom-nav__avatar',
                    'mobile-bottom-nav__avatar--active' => $youActive,
                ])>
                    @if ($isAuthed && $hasAvatar && $avatarUrl)
                        <img
                            src="{{ $avatarUrl }}"
                            alt="{{ $userName ?: __('nav.bottom.you') }}"
                            class="mobile-bottom-nav__avatar-img"
                            loading="lazy"
                        >
                    @else
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="mobile-bottom-nav__avatar-icon" aria-hidden="true">
                            <path fill-rule="evenodd" d="M18.685 19.097A9.723 9.723 0 0 0 21.75 12c0-5.385-4.365-9.75-9.75-9.75S2.25 6.615 2.25 12a9.723 9.723 0 0 0 3.065 7.097A9.716 9.716 0 0 0 12 21.75a9.716 9.716 0 0 0 6.685-2.653Zm-12.54-1.285A7.486 7.486 0 0 1 12 15a7.486 7.486 0 0 1 5.855 2.812A8.224 8.224 0 0 1 12 20.25a8.224 8.224 0 0 1-5.855-2.438ZM15.75 9a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0Z" clip-rule="evenodd" />
                        </svg>
                    @endif
                </span>
                <span class="mobile-bottom-nav__label">{{ __('nav.bottom.you') }}</span>
            </a>
        @endif
    </div>
</nav>

{{-- Spacer so page content never sits under the fixed bar. --}}
<div class="mobile-bottom-nav__spacer {{ $hideClass }}" aria-hidden="true"></div>
