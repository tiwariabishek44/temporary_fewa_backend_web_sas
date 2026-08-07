@php
    $localeLabel = strtoupper($locale);
@endphp

{{-- Compact navbar: single condensed sticky row — logo left, inline menu center, actions right. No top bar. --}}
<header class="sticky top-0 z-[9998] border-b border-border bg-white/95 shadow-sm backdrop-blur transition-shadow duration-300" id="main-header">
    <div class="relative flex items-center justify-start gap-4 px-4 py-3 sm:px-6 lg:justify-start xl:px-16 2xl:px-24">

        {{-- Logo --}}
        <a href="{{ route('public.home') }}" class="flex shrink-0 items-center gap-2">
            {{-- Height-capped box; width derives from the capped height × the
                 tenant logo ratio (var(--logo-aspect-ratio)). --}}
            <div class="overflow-hidden h-8 sm:h-9" style="aspect-ratio: var(--logo-aspect-ratio, 2 / 1);">
                <img src="{{ $logoUrl }}" alt="{{ $orgName }}" class="h-full w-full object-contain">
            </div>
            <span class="sr-only">{{ $orgName }}</span>
        </a>

        {{-- Inline menu (desktop) --}}
        <nav class="hidden flex-1 items-center lg:flex">
            <ul class="flex items-center gap-5 xl:gap-6">
                @foreach ($navLinks as $link)
                    <li class="relative group">
                        @if (!empty($link['children']))
                            <button type="button" class="flex items-center gap-1.5 text-sm font-semibold transition @if ($link['active']) text-brand-primary @else text-text hover:text-brand-primary @endif" data-nav-mega-toggle aria-expanded="false">
                                {{ $link['label'] }}
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-3.5 w-3.5 transition-transform" data-nav-mega-icon>
                                    <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 0 1 1.06.02L10 11.114l3.71-3.882a.75.75 0 1 1 1.08 1.04l-4.25 4.45a.75.75 0 0 1 .02-1.06Z" clip-rule="evenodd" />
                                </svg>
                            </button>
                            <div class="absolute left-0 top-full z-[9999] mt-2 hidden w-[240px] rounded-xl border border-border bg-white p-3 shadow-lg shadow-brand-primary/10 backdrop-blur" data-nav-mega-menu>
                                <div class="grid w-full gap-1">
                                    @foreach ($link['children'] as $child)
                                        <a href="{{ $child['href'] }}" class="flex items-center justify-between rounded-lg border border-transparent px-3 py-2 text-sm font-medium text-text transition hover:border-brand-primary/30 hover:bg-surface hover:text-brand-primary">
                                            <span>{{ $child['label'] }}</span>
                                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-3.5 w-3.5 text-brand-primary/60">
                                                <path fill-rule="evenodd" d="M10.47 2.97a.75.75 0 0 1 1.06 0l5.5 5.5a.75.75 0 0 1 0 1.06l-5.5 5.5a.75.75 0 1 1-1.06-1.06L15.44 10l-4.97-4.97a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" />
                                            </svg>
                                        </a>
                                    @endforeach
                                </div>
                            </div>
                        @else
                            <a href="{{ $link['href'] }}" class="text-sm font-semibold transition @if ($link['active']) text-brand-primary @else text-text hover:text-brand-primary @endif">
                                {{ $link['label'] }}
                            </a>
                        @endif
                    </li>
                @endforeach
            </ul>
        </nav>

        {{-- Action buttons + language switcher (desktop) --}}
        <div class="hidden items-center gap-2 lg:flex">
            {{-- Language switcher (hidden when only one locale is supported) --}}
            @if (count($supportedLocales) > 1)
                <div class="flex overflow-hidden rounded-full border border-border/60 text-xs">
                    @foreach ($supportedLocales as $supportedLocale)
                        <form method="POST" action="{{ route('locale.store') }}">
                            @csrf
                            <input type="hidden" name="locale" value="{{ $supportedLocale }}">
                            <button type="submit" class="px-2.5 py-1 font-bold transition-all duration-200 @if ($locale === $supportedLocale) bg-brand-primary text-white @else bg-white text-text/60 hover:bg-surface hover:text-text @endif">
                                {{ $localeLabels[$supportedLocale] ?? strtoupper($supportedLocale) }}
                            </button>
                        </form>
                    @endforeach
                </div>
            @endif
            <x-public.navbar-actions variant="compact" :resolved="$navbarActions ?? null" />
        </div>

        {{-- Mobile: language + burger --}}
        <div class="absolute right-4 top-1/2 flex -translate-y-1/2 items-center gap-2 sm:right-6 lg:hidden">
            @if (count($supportedLocales) > 1)
                <div class="flex overflow-hidden rounded-full border border-border/50 text-xs">
                    @foreach ($supportedLocales as $supportedLocale)
                        <form method="POST" action="{{ route('locale.store') }}">
                            @csrf
                            <input type="hidden" name="locale" value="{{ $supportedLocale }}">
                            <button type="submit" class="px-2.5 py-1.5 font-bold transition-all duration-200 @if ($locale === $supportedLocale) bg-white text-gray-900 shadow-sm @else bg-black/[0.04] text-text/60 hover:bg-black/[0.08] hover:text-text @endif">
                                {{ $localeLabels[$supportedLocale] ?? strtoupper($supportedLocale) }}
                            </button>
                        </form>
                    @endforeach
                </div>
            @endif
            <button type="button" data-nav-sidebar-toggle aria-expanded="false" class="group relative flex h-9 w-9 items-center justify-center rounded-full border border-border text-text transition hover:border-brand-primary hover:text-brand-primary">
                <div class="flex h-4 w-5 flex-col items-center justify-center">
                    <span data-hamburger-line class="block h-0.5 w-5 rounded-full bg-current transition-all duration-300"></span>
                    <span data-hamburger-line class="mt-1.5 block h-0.5 w-5 rounded-full bg-current transition-all duration-300"></span>
                    <span data-hamburger-line class="mt-1.5 block h-0.5 w-5 rounded-full bg-current transition-all duration-300"></span>
                </div>
                <span class="sr-only">{{ __('nav.public.open_menu') }}</span>
            </button>
        </div>
    </div>
</header>

{{-- Mobile Sidebar Drawer --}}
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
