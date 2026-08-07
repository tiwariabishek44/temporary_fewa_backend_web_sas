<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Dashboard' }} — FewaOMS Superadmin</title>
    <link rel="icon" href="{{ asset('icons/favicon.png') }}" type="image/png">
    <link rel="preconnect" href="https://fonts.bunny.net" crossorigin>
    <link rel="stylesheet" href="https://fonts.bunny.net/css?family=open-sans:400,500,600&display=swap" media="print" onload="this.media='all'">
    <link rel="stylesheet" href="https://unpkg.com/@phosphor-icons/web@2.1.1/src/regular/style.css">
    <link rel="stylesheet" href="https://unpkg.com/@phosphor-icons/web@2.1.1/src/fill/style.css">
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @endif
    <style>
        [x-cloak] { display: none !important; }

        .sa-sidebar-ready [data-sa-sidebar],
        .sa-sidebar-ready .sa-logo-area,
        .sa-sidebar-ready .sa-main-offset {
            transition: width 0.25s ease, margin-left 0.25s ease;
        }

        [data-sa-sidebar].collapsed { width: 73px; }
        .sa-logo-area.collapsed { width: 73px; }
        .sa-main-offset.collapsed { margin-left: 73px; }

        [data-sa-sidebar].collapsed [data-nav-label],
        [data-sa-sidebar].collapsed [data-nav-section],
        [data-sa-sidebar].collapsed footer {
            display: none;
        }

        [data-sa-sidebar].collapsed nav {
            padding-left: 4px;
            padding-right: 4px;
            overflow: visible;
        }

        [data-sa-sidebar].collapsed nav a {
            justify-content: center;
            padding-left: 0;
            padding-right: 0;
            gap: 0;
            position: relative;
            font-size: 18px;
            margin: 2px 4px;
            width: calc(100% - 8px);
        }

        [data-sa-sidebar].collapsed nav a:hover::after {
            content: attr(data-tooltip);
            position: absolute;
            left: 100%;
            top: 50%;
            transform: translateY(-50%);
            margin-left: 8px;
            background: #1e293b;
            color: #fff;
            padding: 6px 14px;
            font-size: 13px;
            white-space: nowrap;
            z-index: 9999;
            pointer-events: none;
            box-shadow: 2px 2px 12px rgba(0,0,0,0.4);
            border-radius: 6px;
        }

        #sa-nav {
            scrollbar-width: thin;
            scrollbar-color: rgba(255, 255, 255, 0.15) transparent;
        }
        #sa-nav::-webkit-scrollbar { width: 6px; }
        #sa-nav::-webkit-scrollbar-track { background: transparent; }
        #sa-nav::-webkit-scrollbar-thumb { background-color: rgba(255, 255, 255, 0.15); border-radius: 3px; }
        #sa-nav::-webkit-scrollbar-thumb:hover { background-color: rgba(255, 255, 255, 0.25); }
    </style>
    <script>
        if (localStorage.getItem('sa-sidebar-collapsed') === '1') {
            document.documentElement.setAttribute('data-sa-sidebar-collapsed', '1');
        }
    </script>
    <style>
        [data-sa-sidebar-collapsed="1"] [data-sa-sidebar] { width: 73px; }
        [data-sa-sidebar-collapsed="1"] .sa-logo-area { width: 73px; }
        [data-sa-sidebar-collapsed="1"] .sa-main-offset { margin-left: 73px; }
        [data-sa-sidebar-collapsed="1"] [data-nav-label],
        [data-sa-sidebar-collapsed="1"] [data-nav-section],
        [data-sa-sidebar-collapsed="1"] [data-sa-sidebar] footer { display: none; }
        [data-sa-sidebar-collapsed="1"] [data-sa-logo-full] { display: none; }
        [data-sa-sidebar-collapsed="1"] [data-sa-logo-icon] { display: block !important; }
    </style>
    @stack('head')
</head>
<body class="min-h-screen bg-gray-950 text-gray-100">
    @php
        $superadmin = auth('superadmin')->user();
        $accountInitial = $superadmin?->name
            ? mb_strtoupper(mb_substr($superadmin->name, 0, 1))
            : 'S';

        $navSections = [
            [
                'title' => null,
                'items' => [
                    ['label' => 'Dashboard', 'route' => 'superadmin.dashboard', 'icon' => 'ph-squares-four', 'match' => 'superadmin.dashboard'],
                ],
            ],
            [
                'title' => 'Tenant Management',
                'items' => [
                    ['label' => 'Tenants', 'route' => 'superadmin.tenants.index', 'icon' => 'ph-buildings', 'match' => 'superadmin.tenants.*'],
                    ['label' => 'Domains', 'route' => 'superadmin.domains.index', 'icon' => 'ph-globe', 'match' => 'superadmin.domains.*'],
                    ['label' => 'Templates', 'route' => 'superadmin.templates.index', 'icon' => 'ph-copy', 'match' => 'superadmin.templates.*'],
                    ['label' => 'Sectors', 'route' => 'superadmin.sectors.index', 'icon' => 'ph-tree-structure', 'match' => 'superadmin.sectors.*'],
                    ['label' => 'Modules', 'route' => 'superadmin.modules.index', 'icon' => 'ph-puzzle-piece', 'match' => 'superadmin.modules.*'],
                    ['label' => 'Languages', 'route' => 'superadmin.languages.index', 'icon' => 'ph-translate', 'match' => 'superadmin.languages.*'],
                    ['label' => 'Terminology', 'route' => 'superadmin.terminology.index', 'icon' => 'ph-text-aa', 'match' => 'superadmin.terminology.*'],
                ],
            ],
            [
                'title' => 'App Builder',
                'items' => [
                    ['label' => 'Layouts', 'route' => 'superadmin.sdui.layouts', 'icon' => 'ph-squares-four', 'match' => 'superadmin.sdui.layouts'],
                    ['label' => 'App Manifest', 'route' => 'superadmin.sdui.manifest', 'icon' => 'ph-browser', 'match' => 'superadmin.sdui.manifest'],
                ],
            ],
            [
                'title' => 'Billing & Plans',
                'items' => [
                    ['label' => 'Subscription Plans', 'route' => 'superadmin.plans.index', 'icon' => 'ph-tag', 'match' => 'superadmin.plans.*'],
                    ['label' => 'Billing & Invoicing', 'route' => 'superadmin.billing.index', 'icon' => 'ph-receipt', 'match' => 'superadmin.billing.*'],
                ],
            ],
            [
                'title' => 'Analytics',
                'items' => [
                    ['label' => 'Analytics', 'route' => 'superadmin.analytics.index', 'icon' => 'ph-chart-line-up', 'match' => 'superadmin.analytics.*'],
                ],
            ],
            [
                'title' => 'Marketing Site',
                'items' => [
                    ['label' => 'Pages', 'route' => 'superadmin.marketing.pages.index', 'icon' => 'ph-browser', 'match' => 'superadmin.marketing.pages.*'],
                    ['label' => 'Testimonials', 'route' => 'superadmin.marketing.testimonials.index', 'icon' => 'ph-quotes', 'match' => 'superadmin.marketing.testimonials.*'],
                    ['label' => 'FAQs', 'route' => 'superadmin.marketing.faqs.index', 'icon' => 'ph-question', 'match' => 'superadmin.marketing.faqs.*'],
                    ['label' => 'Leads', 'route' => 'superadmin.marketing.leads.index', 'icon' => 'ph-envelope-open', 'match' => 'superadmin.marketing.leads.*'],
                ],
            ],
            [
                'title' => 'System',
                'items' => [
                    ['label' => 'APIs', 'route' => 'superadmin.system.apis.index', 'icon' => 'ph-plugs-connected', 'match' => 'superadmin.system.apis.*'],
                    ['label' => 'Superadmin Users', 'route' => 'superadmin.users.index', 'icon' => 'ph-users-three', 'match' => 'superadmin.users.*'],
                    ['label' => 'Platform Settings', 'route' => 'superadmin.settings.index', 'icon' => 'ph-gear-six', 'match' => 'superadmin.settings.*'],
                ],
            ],
        ];
    @endphp

    <div class="flex min-h-screen flex-col">
        {{-- Header --}}
        <header class="fixed left-0 top-0 z-50 flex h-[65px] w-full items-center border-b border-gray-800 bg-gray-950 shadow-sm">
            <div class="sa-logo-area flex h-full w-[250px] flex-shrink-0 items-center border-r border-gray-800 px-4">
                <a href="{{ route('superadmin.dashboard') }}" class="flex items-center gap-2.5">
                    <span data-sa-logo-full class="flex items-center gap-2.5">
                        <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-indigo-600">
                            <svg class="h-4.5 w-4.5 text-white" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor">
                                <path fill-rule="evenodd" d="M12.516 2.17a.75.75 0 0 0-1.032 0 11.209 11.209 0 0 1-7.877 3.08.75.75 0 0 0-.722.515A12.74 12.74 0 0 0 2.25 9.75c0 5.942 4.064 10.933 9.563 12.348a.749.749 0 0 0 .374 0c5.499-1.415 9.563-6.406 9.563-12.348 0-1.39-.223-2.73-.635-3.985a.75.75 0 0 0-.722-.516l-.143.001c-2.996 0-5.717-1.17-7.734-3.08Zm3.094 8.016a.75.75 0 1 0-1.22-.872l-3.236 4.53L9.53 12.22a.75.75 0 0 0-1.06 1.06l2.25 2.25a.75.75 0 0 0 1.14-.094l3.75-5.25Z" clip-rule="evenodd" />
                            </svg>
                        </span>
                        <span class="text-sm font-semibold text-white">FewaOMS <span class="font-normal text-gray-400">Admin</span></span>
                    </span>
                    <span data-sa-logo-icon class="hidden">
                        <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-indigo-600">
                            <svg class="h-4.5 w-4.5 text-white" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor">
                                <path fill-rule="evenodd" d="M12.516 2.17a.75.75 0 0 0-1.032 0 11.209 11.209 0 0 1-7.877 3.08.75.75 0 0 0-.722.515A12.74 12.74 0 0 0 2.25 9.75c0 5.942 4.064 10.933 9.563 12.348a.749.749 0 0 0 .374 0c5.499-1.415 9.563-6.406 9.563-12.348 0-1.39-.223-2.73-.635-3.985a.75.75 0 0 0-.722-.516l-.143.001c-2.996 0-5.717-1.17-7.734-3.08Zm3.094 8.016a.75.75 0 1 0-1.22-.872l-3.236 4.53L9.53 12.22a.75.75 0 0 0-1.06 1.06l2.25 2.25a.75.75 0 0 0 1.14-.094l3.75-5.25Z" clip-rule="evenodd" />
                            </svg>
                        </span>
                    </span>
                </a>
            </div>
            <div class="flex flex-1 items-center justify-between px-4 md:px-6">
                <div class="flex items-center gap-4">
                    <button type="button" id="sa-sidebar-toggle" class="text-gray-400 transition hover:text-white focus:outline-none">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5M3.75 17.25h16.5" />
                        </svg>
                    </button>
                </div>
                <div class="flex items-center gap-4">
                    <div class="relative" id="sa-user-menu-wrapper">
                        <button id="sa-user-menu-toggle" class="flex items-center gap-3 text-gray-300 transition hover:text-white focus:outline-none">
                            <span class="flex h-9 w-9 items-center justify-center rounded-full bg-indigo-600/20 text-sm font-medium text-indigo-400">
                                {{ $accountInitial }}
                            </span>
                            <span class="hidden text-sm md:block">{{ $superadmin?->name ?? 'Account' }}</span>
                            <svg class="hidden h-4 w-4 text-gray-500 md:block" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor">
                                <path fill-rule="evenodd" d="M5.22 8.22a.75.75 0 0 1 1.06 0L10 11.94l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0L5.22 9.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" />
                            </svg>
                        </button>
                        <div id="sa-user-menu-dropdown" class="absolute right-0 z-50 mt-3 hidden w-56 overflow-hidden rounded-lg border border-gray-800 bg-gray-900 shadow-lg">
                            <div class="border-b border-gray-800 px-4 py-3">
                                <p class="text-sm font-medium text-white">{{ $superadmin?->name }}</p>
                                <p class="text-xs text-gray-500">{{ $superadmin?->email }}</p>
                            </div>
                            <div class="border-t border-gray-800 py-1">
                                <a href="https://fewatech.com.np" target="_blank" rel="noopener noreferrer"
                                    class="flex items-center gap-2 px-4 py-2 text-sm text-gray-400 transition hover:bg-gray-800 hover:text-gray-200">
                                    <i class="ph ph-arrow-square-out text-base"></i>
                                    Fewa Technologies
                                </a>
                                <form method="POST" action="{{ route('superadmin.logout') }}">
                                    @csrf
                                    <button type="submit" class="flex w-full items-center gap-2 px-4 py-2 text-sm text-red-400 transition hover:bg-gray-800 hover:text-red-300">
                                        <i class="ph ph-sign-out text-base"></i>
                                        Sign out
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </header>

        <div class="flex flex-1 pt-[65px] md:flex-row">
            {{-- Sidebar --}}
            <aside data-sa-sidebar class="fixed left-0 top-[65px] hidden h-[calc(100vh-65px)] w-[250px] flex-shrink-0 flex-col border-r border-gray-800 bg-gray-950 text-white md:flex">
                <nav class="flex-1 overflow-y-auto px-2 pt-3" id="sa-nav">
                    @foreach ($navSections as $section)
                        @if ($section['title'])
                            <div data-nav-section class="mb-1 mt-4 px-3 first:mt-2">
                                <span class="text-[10px] font-semibold uppercase tracking-widest text-gray-500">{{ $section['title'] }}</span>
                            </div>
                        @endif
                        @foreach ($section['items'] as $item)
                            @php
                                $active = request()->routeIs($item['match']);
                                $hasRoute = \Illuminate\Support\Facades\Route::has($item['route']);
                            @endphp
                            @if ($hasRoute)
                                <a href="{{ route($item['route']) }}" data-tooltip="{{ $item['label'] }}"
                                    class="flex items-center gap-2.5 rounded-md px-3 py-2 text-[14px] transition {{ $active ? 'bg-indigo-600/15 text-indigo-400' : 'text-gray-400 hover:bg-gray-800/60 hover:text-gray-200' }}">
                                    <i class="{{ $item['icon'] }} flex-shrink-0 text-[18px]"></i>
                                    <span data-nav-label>{{ $item['label'] }}</span>
                                </a>
                            @else
                                <span data-tooltip="{{ $item['label'] }}"
                                    class="flex cursor-default items-center gap-2.5 rounded-md px-3 py-2 text-[14px] text-gray-600">
                                    <i class="{{ $item['icon'] }} flex-shrink-0 text-[18px]"></i>
                                    <span data-nav-label>{{ $item['label'] }}</span>
                                </span>
                            @endif
                        @endforeach
                    @endforeach
                </nav>
                <footer class="flex-shrink-0 border-t border-gray-800 px-4 py-4 text-xs text-gray-600">
                    &copy; {{ now()->year }} FewaOMS
                </footer>
            </aside>

            {{-- Main content --}}
            <div class="sa-main-offset flex flex-1 flex-col md:ml-[250px]">
                <main class="flex-1 bg-gray-950 px-4 py-6 md:px-8 md:py-8">
                    @yield('content')
                    {{ $slot ?? '' }}
                </main>
            </div>
        </div>
    </div>

    @stack('scripts')

    <script>
        // User menu dropdown
        (function() {
            var toggle = document.getElementById('sa-user-menu-toggle');
            var dropdown = document.getElementById('sa-user-menu-dropdown');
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

        // Sidebar collapse toggle
        (function() {
            var btn = document.getElementById('sa-sidebar-toggle');
            var sidebar = document.querySelector('[data-sa-sidebar]');
            var logoArea = document.querySelector('.sa-logo-area');
            var mainOffset = document.querySelector('.sa-main-offset');
            var logoFull = document.querySelector('[data-sa-logo-full]');
            var logoIcon = document.querySelector('[data-sa-logo-icon]');
            if (!btn || !sidebar) return;

            var collapsed = localStorage.getItem('sa-sidebar-collapsed') === '1';

            function apply() {
                sidebar.classList.toggle('collapsed', collapsed);
                if (logoArea) logoArea.classList.toggle('collapsed', collapsed);
                if (mainOffset) mainOffset.classList.toggle('collapsed', collapsed);
                if (logoFull) logoFull.classList.toggle('hidden', collapsed);
                if (logoIcon) logoIcon.classList.toggle('hidden', !collapsed);
            }

            apply();

            requestAnimationFrame(function() {
                requestAnimationFrame(function() {
                    document.body.classList.add('sa-sidebar-ready');
                });
            });

            btn.addEventListener('click', function() {
                collapsed = !collapsed;
                localStorage.setItem('sa-sidebar-collapsed', collapsed ? '1' : '0');
                document.documentElement.setAttribute('data-sa-sidebar-collapsed', collapsed ? '1' : '0');
                apply();
            });
        })();

        // Persist sidebar scroll position
        (function() {
            var nav = document.getElementById('sa-nav');
            if (!nav) return;
            var key = 'sa-sidebar-scroll';
            var saved = sessionStorage.getItem(key);
            if (saved) nav.scrollTop = parseInt(saved, 10);
            nav.addEventListener('scroll', function() {
                sessionStorage.setItem(key, nav.scrollTop.toString());
            });
        })();
    </script>
</body>
</html>
