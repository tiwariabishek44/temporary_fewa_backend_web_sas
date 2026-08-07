{{-- Inline icon for the /you shortcut grid + desktop profile dropdown.
     Switches on the fixed MemberShortcuts icon keys. Tokens/currentColor only. --}}
@props(['name'])
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" {{ $attributes }} aria-hidden="true">
    @switch($name)
        @case('id-card')
            <rect x="3" y="5" width="18" height="14" rx="2" />
            <circle cx="8" cy="11" r="1.5" />
            <path stroke-linecap="round" stroke-linejoin="round" d="M13 10h5M13 13h5M6 16h9" />
            @break
        @case('notifications')
            <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.85 23.85 0 0 0 5.454-1.31A8.97 8.97 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.97 8.97 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.26 24.26 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0" />
            @break
        @case('profile')
            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z" />
            @break
        @case('invoices')
            <path stroke-linecap="round" stroke-linejoin="round" d="M9 6h6M9 9.75h6M9 13.5h3.75M6.75 3h10.5A1.5 1.5 0 0 1 18.75 4.5v16.25l-3-1.75-3 1.75-3-1.75-3.75 1.75V4.5A1.5 1.5 0 0 1 6.75 3Z" />
            @break
        @case('renew')
            <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992V4.356M3.985 14.652H8.98v4.992M19.35 8.6A8 8 0 0 0 5.5 5.8L3.4 7.6m17.2 8.8-2.1 1.8a8 8 0 0 1-13.85-2.8" />
            @break
        @case('support')
            <path stroke-linecap="round" stroke-linejoin="round" d="M18.75 4.5a2.25 2.25 0 0 1 2.25 2.25v9A2.25 2.25 0 0 1 18.75 18H15l-3 3-3-3H5.25A2.25 2.25 0 0 1 3 15.75v-9A2.25 2.25 0 0 1 5.25 4.5h13.5Z" />
            @break
        @case('availability')
            {{-- Storefront + check: "my business is available on this network". --}}
            <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 9.75h16.5M4.5 9.75 6 4.5h12l1.5 5.25M5.25 9.75v9a1.5 1.5 0 0 0 1.5 1.5h4.5M18.75 9.75v3.75" />
            <path stroke-linecap="round" stroke-linejoin="round" d="m14.25 18 1.875 1.875L20.25 15.75" />
            @break
        @case('logout')
            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0 0 13.5 3h-6A2.25 2.25 0 0 0 5.25 5.25v13.5A2.25 2.25 0 0 0 7.5 21h6a2.25 2.25 0 0 0 2.25-2.25V15M12 12h9m0 0-3-3m3 3-3 3" />
            @break
    @endswitch
</svg>
