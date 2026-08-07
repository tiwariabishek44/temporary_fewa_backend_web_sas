{{--
    Public visitor-site bottom nav. Thin wrapper that delegates to the shared
    5-tab app bar. MOBILE-ONLY: hidden at lg and up, matching where the public
    layout's primary desktop nav takes over.
--}}
@php
    $publicTabs = [
        [
            'route' => 'public.home',
            'icon' => 'home',
            'label' => __('nav.bottom.home'),
            'match' => 'public.home',
        ],
        [
            'route' => 'public.news',
            'icon' => 'news',
            'label' => __('nav.bottom.news_center'),
            'matches' => ['public.news', 'public.notices', 'public.press-releases'],
        ],
        [
            'route' => 'public.events',
            'icon' => 'events',
            'label' => __('nav.bottom.events'),
            'match' => 'public.events',
        ],
        [
            'route' => 'public.members',
            'icon' => 'members',
            'label' => __('nav.bottom.members'),
            'match' => 'public.members',
        ],
    ];

    // "You" tab — mirrors the Flutter app shell. Guests tap through to login;
    // signed-in members land on their profile/ID card. Auth state + the genuine
    // uploaded photo are resolved from the web guard (Member row first, else the
    // User columns), matching how layouts/dashboard.blade.php drives the same bar.
    $youUser = auth()->guard('web')->user();
    $youIsAuthed = (bool) $youUser;
    $youMember = $youUser?->member;
    $youHasAvatar = (bool) (
        $youMember?->profile_photo_path
        || $youMember?->profile_photo_file_id
        || $youUser?->profile_photo_path
        || $youUser?->profile_photo_file_id
    );
    // Member row first, else the User columns — a `??` chain, NOT a ternary on
    // "is there a member". A member whose OWN photo is empty while the user
    // carries one made the ternary hand back null while $youHasAvatar was true,
    // so the tab rendered an empty circle. Same precedence as the hero.
    $youAvatarUrl = $youHasAvatar
        ? ($youMember?->profilePhotoUrl() ?? $youUser?->profilePhotoUrl())
        : null;
@endphp

<x-public.app-bottom-nav
    hide-at="lg"
    :tabs="$publicTabs"
    :show-you="true"
    :is-authed="$youIsAuthed"
    :show-member-links="false"
    :avatar-url="$youAvatarUrl"
    :has-avatar="$youHasAvatar"
    :user-name="$youUser?->name"
    :aria-label="__('nav.public.quick_links')"
/>
