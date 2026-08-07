@php
    $localeLabel = strtoupper($locale);
@endphp

<header class="sticky top-0 z-[9998] border-b border-border bg-white/90 backdrop-blur transition-shadow duration-300" id="main-header">
    {{-- Top utility bar: three full-width colored segments tiled side by side (legacy NCDA layout). --}}
    {{-- Collapses on mobile like the original top bar. No chips/pills/circles on any child — plain icons + text only. --}}
    <div class="hidden border-b border-white/20 text-xs md:flex md:items-stretch">
        {{-- Segment 1 — red (brand-primary): contact phone + email --}}
        <div class="flex flex-wrap items-center gap-3 bg-brand-primary px-4 py-1.5 text-[11px] font-medium sm:px-6 xl:px-16 2xl:px-24">
            @foreach ($contactNumbers as $number)
                <a href="tel:{{ preg_replace('/[^0-9+]/', '', $number) }}" class="inline-flex items-center gap-1 text-white hover:text-white/80">
                    <span class="font-semibold">{{ __('nav.public.call') }}</span>
                    <span>{{ $number }}</span>
                </a>
            @endforeach
            @if ($supportEmail)
                <a href="mailto:{{ $supportEmail }}" class="inline-flex items-center gap-1 text-white hover:text-white/80">
                    <span class="font-semibold">{{ __('nav.public.email') }}</span>
                    <span>{{ $supportEmail }}</span>
                </a>
            @endif
        </div>

        {{-- Segment 2 — blue (brand-secondary): social icons only, plain icon-only links (no bg/border/circle) --}}
        <div class="flex min-w-8 flex-1 items-center justify-center gap-3 bg-brand-secondary px-4 py-1.5">
            @foreach ($socialLinks as $network => $url)
                <a href="{{ $url }}" target="_blank" rel="noopener" class="inline-flex items-center text-white/85 transition hover:text-white">
                    <span class="sr-only">{{ __('nav.public.social.'.$network) }}</span>
                    @switch($network)
                        @case('facebook')
                            {{-- Correct standard Facebook "f" glyph (the previous path rendered mirrored/backward). --}}
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="h-4 w-4"><path d="M9 8h-3v4h3v12h5v-12h3.642l.358-4h-4v-1.667c0-.955.192-1.333 1.115-1.333h2.885v-5h-3.808c-3.596 0-5.192 1.583-5.192 4.615v3.385z" /></svg>
                            @break
                        @case('instagram')
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="h-4 w-4"><path d="M7 2h10a5 5 0 0 1 5 5v10a5 5 0 0 1-5 5H7a5 5 0 0 1-5-5V7a5 5 0 0 1 5-5Zm0 2a3 3 0 0 0-3 3v10a3 3 0 0 0 3 3h10a3 3 0 0 0 3-3V7a3 3 0 0 0-3-3H7Zm5 3.5A4.5 4.5 0 1 1 7.5 12 4.5 4.5 0 0 1 12 7.5Zm0 2A2.5 2.5 0 1 0 14.5 12 2.5 2.5 0 0 0 12 9.5Zm5-2a1 1 0 1 1-1-1 1 1 0 0 1 1 1Z" /></svg>
                            @break
                        @case('youtube')
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="h-4 w-4"><path d="M21.8 8.001a3 3 0 0 0-2.11-2.123C17.87 5.5 12 5.5 12 5.5s-5.87 0-7.69.378A3 3 0 0 0 2.2 8.001 31 31 0 0 0 2 12a31 31 0 0 0 .2 3.999 3 3 0 0 0 2.11 2.123C6.13 18.5 12 18.5 12 18.5s5.87 0 7.69-.378a3 3 0 0 0 2.11-2.123A31 31 0 0 0 22 12a31 31 0 0 0-.2-3.999ZM10 15.5v-7l6 3.5-6 3.5Z" /></svg>
                            @break
                        @case('x')
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="h-4 w-4"><path d="M3 3h3l6 7.5L18 3h3l-7.5 9.5L21 21h-3l-6-7.5L6 21H3l7.5-9.5Z" /></svg>
                            @break
                        @case('tiktok')
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="h-4 w-4"><path d="M12.75 3c0 .09.03 1.81.03 1.81s.05 2.29 2.02 3.41c1.24.71 2.25.52 2.25.52v3.07s-1.62-.02-2.68-.72c-.54-.36-.97-.81-1.28-1.23v5.96a4.17 4.17 0 1 1-4.17-4.17c.17 0 .34.02.5.04v2.99a1.27 1.27 0 1 0 1.27 1.27V3h2.06Z" /></svg>
                            @break
                    @endswitch
                </a>
            @endforeach
        </div>

        {{-- Segment 3 — red (brand-primary): language switcher (ne | en, plain text links) + small Become Member / Login --}}
        <div class="flex items-center gap-3 bg-brand-primary px-4 py-1.5 sm:px-6 xl:px-16 2xl:px-24">
            {{-- Language Switcher: two plain text links with a "|" divider (hidden when only one locale is supported) --}}
            @if (count($supportedLocales) > 1)
                <div class="flex items-center gap-1 text-[11px] font-bold">
                    @foreach ($supportedLocales as $supportedLocale)
                        @if (! $loop->first)
                            <span class="text-white/40">|</span>
                        @endif
                        <form method="POST" action="{{ route('locale.store') }}">
                            @csrf
                            <input type="hidden" name="locale" value="{{ $supportedLocale }}">
                            <button type="submit" class="transition @if ($locale === $supportedLocale) text-white underline underline-offset-4 @else text-white/70 hover:text-white @endif">
                                {{ $localeLabels[$supportedLocale] ?? strtoupper($supportedLocale) }}
                            </button>
                        </form>
                    @endforeach
                </div>
            @endif

            <x-public.navbar-actions variant="centered" :resolved="$navbarActions ?? null" />
        </div>
    </div>

    {{-- Main nav bar: single light-blue row, logo LEFT + menu links RIGHT. --}}
    {{-- #88CFF9 is the legacy NCDA nav color; no theme token maps to it, so it is hardcoded here. --}}
    <div class="relative flex items-center justify-start gap-4 px-4 py-2.5 sm:px-6 lg:justify-between xl:px-16 2xl:px-24" style="background-color: #88CFF9;">
        {{-- Logo (left, prominent). Height-capped box; width derives from the
             capped height × the tenant logo ratio (var(--logo-aspect-ratio)).
             The logo is height-sized now, no longer width-driven. --}}
        <a href="{{ route('public.home') }}" class="flex shrink-0 items-center py-2">
            <div class="overflow-hidden h-[38px] sm:h-12 lg:h-[72px]" style="aspect-ratio: var(--logo-aspect-ratio, 2 / 1);">
                <img src="{{ $logoUrl }}" alt="{{ $orgName }}" class="h-full w-full object-contain">
            </div>
            <span class="sr-only">{{ $orgName }}</span>
        </a>

        {{-- Desktop nav (right-aligned). Links read on the light-blue bar: active red, inactive dark with red hover. --}}
        <nav class="hidden items-center lg:flex">
            <ul class="flex items-center gap-5 xl:gap-7">
                @foreach ($navLinks as $link)
                    <li class="relative py-2 group">
                        @if (!empty($link['children']))
                            <button type="button" class="flex items-center gap-2 whitespace-nowrap text-base font-semibold transition @if ($link['active']) text-brand-primary @else text-text hover:text-brand-primary @endif" data-nav-mega-toggle aria-expanded="false">
                                {{ $link['label'] }}
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4 transition-transform" data-nav-mega-icon>
                                    <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 0 1 1.06.02L10 11.114l3.71-3.882a.75.75 0 1 1 1.08 1.04l-4.25 4.45a.75.75 0 0 1 .02-1.06Z" clip-rule="evenodd" />
                                </svg>
                            </button>
                            <div class="absolute right-0 top-full z-[9999] mt-3 hidden w-[280px] rounded-2xl border border-border bg-white p-4 shadow-xl shadow-brand-primary/20 backdrop-blur transition" data-nav-mega-menu>
                                <div class="grid w-full gap-2">
                                    @foreach ($link['children'] as $child)
                                        <a href="{{ $child['href'] }}" class="flex items-center justify-between rounded-xl border border-transparent px-3 py-2 text-sm font-medium text-text transition hover:border-brand-primary/40 hover:bg-surface hover:text-brand-primary">
                                            <span>{{ $child['label'] }}</span>
                                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4 text-brand-primary">
                                                <path fill-rule="evenodd" d="M10.47 2.97a.75.75 0 0 1 1.06 0l5.5 5.5a.75.75 0 0 1 0 1.06l-5.5 5.5a.75.75 0 1 1-1.06-1.06L15.44 10l-4.97-4.97a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" />
                                            </svg>
                                        </a>
                                    @endforeach
                                </div>
                            </div>
                        @else
                            <a href="{{ $link['href'] }}" class="flex items-center gap-2 whitespace-nowrap text-base font-semibold transition @if ($link['active']) text-brand-primary @else text-text hover:text-brand-primary @endif">
                                {{ $link['label'] }}
                            </a>
                        @endif
                    </li>
                @endforeach
            </ul>
        </nav>

        {{-- Mobile burger (shared pattern) --}}
        <button type="button" data-nav-sidebar-toggle aria-expanded="false" class="group absolute right-4 top-1/2 flex h-10 w-10 -translate-y-1/2 items-center justify-center rounded-full border border-border text-text transition hover:border-brand-primary hover:text-brand-primary sm:right-6 lg:hidden">
            <div class="flex h-5 w-6 flex-col items-center justify-center">
                <span data-hamburger-line class="block h-0.5 w-6 rounded-full bg-current transition-all duration-300"></span>
                <span data-hamburger-line class="mt-1.5 block h-0.5 w-6 rounded-full bg-current transition-all duration-300"></span>
                <span data-hamburger-line class="mt-1.5 block h-0.5 w-6 rounded-full bg-current transition-all duration-300"></span>
            </div>
            <span class="sr-only">{{ __('nav.public.open_menu') }}</span>
        </button>
    </div>
</header>

{{-- Mobile Sidebar Drawer (same as classic) --}}
<div data-nav-sidebar-overlay class="fixed inset-x-0 bottom-0 z-[9999] hidden bg-black/50 backdrop-blur-sm transition-opacity lg:hidden" style="top: var(--header-height, 0px);" data-nav-close></div>
<aside data-nav-sidebar class="fixed right-0 z-[9999] hidden w-[52vw] min-w-[13rem] max-w-[18rem] translate-x-full transform bg-white shadow-2xl transition-transform duration-500 lg:hidden" style="top: var(--header-height, 0px); height: calc(100vh - var(--header-height, 0px)); transition-timing-function: cubic-bezier(0.25, 0.1, 0.25, 1);">
    <div class="flex h-full flex-col">
        <nav class="flex-1 overflow-y-auto px-4 py-4">
            <div class="space-y-2">
                @foreach ($navLinks as $link)
                    @if (!empty($link['children']))
                        <div class="space-y-1">
                            <button type="button" class="flex w-full items-center justify-between rounded-xl px-4 py-3 text-left text-sm font-semibold text-text transition hover:bg-surface @if($link['active']) bg-brand-primary/10 text-brand-primary @endif" data-nav-submenu-toggle>
                                {{ $link['label'] }}
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4 transition-transform" data-nav-submenu-icon>
                                    <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 0 1 1.06.02L10 11.114l3.71-3.882a.75.75 0 1 1 1.08 1.04l-4.25 4.45a.75.75 0 0 1 .02-1.06Z" clip-rule="evenodd" />
                                </svg>
                            </button>
                            <div class="hidden space-y-1 pl-4" data-nav-submenu>
                                @foreach ($link['children'] as $child)
                                    <a href="{{ $child['href'] }}" data-nav-close class="block rounded-lg px-4 py-2 text-sm text-text-muted transition hover:bg-surface hover:text-brand-primary">
                                        {{ $child['label'] }}
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @else
                        <a href="{{ $link['href'] }}" data-nav-close class="flex items-center gap-3 rounded-xl px-4 py-3 text-sm font-semibold text-text transition hover:bg-surface @if($link['active']) bg-brand-primary/10 text-brand-primary @endif">
                            {{ $link['label'] }}
                        </a>
                    @endif
                @endforeach
                <x-public.navbar-actions variant="mobile" :resolved="$navbarActions ?? null" />

                {{-- Language switcher (the top utility bar is hidden below md, so surface it here for phones; hidden when only one locale is supported) --}}
                @if (count($supportedLocales) > 1)
                    <div class="flex items-center gap-1 px-4 pt-2 text-sm font-bold">
                        @foreach ($supportedLocales as $supportedLocale)
                            @if (! $loop->first)
                                <span class="text-text/30">|</span>
                            @endif
                            <form method="POST" action="{{ route('locale.store') }}">
                                @csrf
                                <input type="hidden" name="locale" value="{{ $supportedLocale }}">
                                <button type="submit" class="px-1 transition @if ($locale === $supportedLocale) text-brand-primary underline underline-offset-4 @else text-text/70 hover:text-brand-primary @endif">
                                    {{ $localeLabels[$supportedLocale] ?? strtoupper($supportedLocale) }}
                                </button>
                            </form>
                        @endforeach
                    </div>
                @endif
            </div>
        </nav>
    </div>
</aside>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const header = document.getElementById('main-header');
    function updateHeaderHeight() {
        if (header) {
            document.documentElement.style.setProperty('--header-height', header.offsetHeight + 'px');
        }
    }
    updateHeaderHeight();
    window.addEventListener('resize', updateHeaderHeight);

    const sidebar = document.querySelector('[data-nav-sidebar]');
    const overlay = document.querySelector('[data-nav-sidebar-overlay]');
    const toggleBtn = document.querySelector('[data-nav-sidebar-toggle]');
    const closeTriggers = document.querySelectorAll('[data-nav-close]');
    const submenuToggles = document.querySelectorAll('[data-nav-submenu-toggle]');
    const hamburgerLines = toggleBtn?.querySelectorAll('[data-hamburger-line]');

    function setHamburgerOpen(open) {
        // Keep the toggle's accessible state in sync with the drawer. This sits
        // ABOVE the hamburgerLines guard on purpose: the attribute must flip even
        // when the icon lines are absent, and both openSidebar()/closeSidebar()
        // route through here.
        toggleBtn?.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (!hamburgerLines || hamburgerLines.length < 3) return;
        if (open) {
            hamburgerLines[0].style.transform = 'translateY(8px) rotate(45deg)';
            hamburgerLines[1].style.opacity = '0';
            hamburgerLines[2].style.transform = 'translateY(-8px) rotate(-45deg)';
        } else {
            hamburgerLines[0].style.transform = '';
            hamburgerLines[1].style.opacity = '';
            hamburgerLines[2].style.transform = '';
        }
    }

    function openSidebar() {
        updateHeaderHeight();
        sidebar.classList.remove('hidden');
        requestAnimationFrame(() => sidebar.classList.remove('translate-x-full'));
        overlay.classList.remove('hidden');
        document.body.style.overflow = 'hidden';
        setHamburgerOpen(true);
    }

    function closeSidebar() {
        sidebar.classList.add('translate-x-full');
        window.setTimeout(() => {
            if (sidebar.classList.contains('translate-x-full')) {
                sidebar.classList.add('hidden');
            }
        }, 500);
        overlay.classList.add('hidden');
        document.body.style.overflow = '';
        setHamburgerOpen(false);
    }

    toggleBtn?.addEventListener('click', () => {
        const isOpen = !sidebar.classList.contains('hidden') && !sidebar.classList.contains('translate-x-full');
        isOpen ? closeSidebar() : openSidebar();
    });
    overlay?.addEventListener('click', closeSidebar);
    closeTriggers.forEach(trigger => trigger.addEventListener('click', closeSidebar));

    submenuToggles.forEach(toggle => {
        toggle.addEventListener('click', () => {
            const submenu = toggle.nextElementSibling;
            const icon = toggle.querySelector('[data-nav-submenu-icon]');
            submenu.classList.toggle('hidden');
            icon.classList.toggle('rotate-180');
        });
    });

    const megaToggles = document.querySelectorAll('[data-nav-mega-toggle]');
    let hoverOpenTimeout = null;
    let hoverCloseTimeout = null;
    let currentOpenMenu = null;
    let clickOpened = false;

    megaToggles.forEach(toggle => {
        const menu = toggle.nextElementSibling;
        const icon = toggle.querySelector('[data-nav-mega-icon]');
        const parent = toggle.closest('li');

        if (!menu || !parent) return;

        function openMenu(viaClick = false) {
            clearTimeout(hoverOpenTimeout);
            clearTimeout(hoverCloseTimeout);
            if (currentOpenMenu && currentOpenMenu !== menu) {
                currentOpenMenu.classList.add('hidden');
                const otherToggle = currentOpenMenu.previousElementSibling;
                if (otherToggle) {
                    otherToggle.setAttribute('aria-expanded', 'false');
                    const otherIcon = otherToggle.querySelector('[data-nav-mega-icon]');
                    if (otherIcon) otherIcon.classList.remove('rotate-180');
                }
            }
            menu.classList.remove('hidden');
            toggle.setAttribute('aria-expanded', 'true');
            if (icon) icon.classList.add('rotate-180');
            currentOpenMenu = menu;
            if (viaClick) clickOpened = true;
        }

        function closeMenu() {
            clearTimeout(hoverOpenTimeout);
            clearTimeout(hoverCloseTimeout);
            menu.classList.add('hidden');
            toggle.setAttribute('aria-expanded', 'false');
            if (icon) icon.classList.remove('rotate-180');
            if (currentOpenMenu === menu) currentOpenMenu = null;
            clickOpened = false;
        }

        toggle.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            menu.classList.contains('hidden') ? openMenu(true) : closeMenu();
        });

        parent.addEventListener('mouseenter', () => {
            clearTimeout(hoverCloseTimeout);
            if (menu.classList.contains('hidden')) {
                hoverOpenTimeout = setTimeout(() => openMenu(false), 300);
            }
        });

        parent.addEventListener('mouseleave', () => {
            clearTimeout(hoverOpenTimeout);
            if (!clickOpened) {
                hoverCloseTimeout = setTimeout(() => {
                    if (!menu.classList.contains('hidden')) closeMenu();
                }, 1000);
            }
        });

        menu.addEventListener('mouseenter', () => {
            clearTimeout(hoverCloseTimeout);
            clearTimeout(hoverOpenTimeout);
        });

        menu.addEventListener('mouseleave', () => {
            if (!clickOpened) {
                hoverCloseTimeout = setTimeout(() => {
                    if (!menu.classList.contains('hidden')) closeMenu();
                }, 1000);
            }
        });
    });

    document.addEventListener('click', (e) => {
        const clickedInsideMega = e.target.closest('[data-nav-mega-toggle], [data-nav-mega-menu]');
        if (!clickedInsideMega && currentOpenMenu) {
            currentOpenMenu.classList.add('hidden');
            const toggle = currentOpenMenu.previousElementSibling;
            if (toggle) {
                toggle.setAttribute('aria-expanded', 'false');
                const icon = toggle.querySelector('[data-nav-mega-icon]');
                if (icon) icon.classList.remove('rotate-180');
            }
            currentOpenMenu = null;
        }
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && currentOpenMenu) {
            currentOpenMenu.classList.add('hidden');
            const toggle = currentOpenMenu.previousElementSibling;
            if (toggle) {
                toggle.setAttribute('aria-expanded', 'false');
                const icon = toggle.querySelector('[data-nav-mega-icon]');
                if (icon) icon.classList.remove('rotate-180');
            }
            currentOpenMenu = null;
        }
    });
});
</script>
@endpush
