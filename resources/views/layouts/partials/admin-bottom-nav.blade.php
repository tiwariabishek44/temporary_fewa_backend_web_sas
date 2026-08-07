{{--
    Admin mobile bottom navigation bar (md:hidden).
    Phone-only app-like tab bar. Reuses the `.mobile-bottom-nav*` CSS preset from
    resources/css/app.css (safe-area padding, shadow, active tint).

    Tab order: Members, Payments, Home, Events, More.
      • Home and More ALWAYS render.
      • Members / Payments / Events render ONLY when that section is enabled +
        permitted for the tenant — detected by looking the route up in the
        already permission-filtered $allItems collection ($membersTab etc.).
      1. Members  → admin.membership.index (icon ph-users, pending-approval badge)
      2. Payments → admin.payments.index   (icon ph-credit-card, pending badge)
      3. Home     → admin.dashboard         (renders the icon grid on mobile)
      4. Events   → admin.events.index      (icon ph-calendar-dots)
      5. More     → opens a full-height sheet listing the grouped nav with search.

    Search and Account no longer live here: Search is a header button that
    dispatches an `admin-open-search` window event which this root listens for to
    open the More sheet focused on search; Account is the topbar user-menu dropdown.

    Reads $adminNavStandalone / $adminNavGroups / $isAdmin from the parent layout's
    scope. The layout populates those via
    extract(\App\Support\Navigation\AdminNavBuilder::build()) and includes this partial,
    so parent→child data flow makes them available here.
--}}
@if ($isAdmin)
    @php
        $isDashboard = request()->routeIs('admin.dashboard');
        // "Home" tab is active on the dashboard route when NOT viewing stats.
        $homeActive = $isDashboard && request('view') !== 'stats';

        // Flatten every permission-filtered item across standalone + groups for the
        // More sheet and the active-state check. Dedupe by route.
        $allItems = collect();
        foreach ($adminNavStandalone as $it) {
            $allItems->push($it);
        }
        foreach ($adminNavGroups as $g) {
            foreach ($g['items'] as $it) {
                $allItems->push($it);
            }
        }
        $allItems = $allItems->unique('route')->values();

        $tabFor = fn ($route) => $allItems->firstWhere('route', $route);
        $membersTab  = $tabFor('admin.membership.index');
        $paymentsTab = $tabFor('admin.payments.index');
        $eventsTab   = $tabFor('admin.events.index');
    @endphp

    {{-- `q` (More-sheet search) lives in THIS root, alongside x-ref="moreSearch",
         so the header search button's admin-open-search event can focus $refs.moreSearch
         (Alpine $refs do not cross into child x-data roots). --}}
    <div x-data="{ sheet: null, q: '' }" class="md:hidden" @keydown.escape.window="sheet = null"
         @admin-open-search.window="sheet = 'more'; $nextTick(() => $refs.moreSearch && $refs.moreSearch.focus())">
        {{-- Bottom tab bar --}}
        <nav class="mobile-bottom-nav" aria-label="{{ __('Primary') }}">
            {{-- All five tabs are equal-width flat items (flex-1) so spacing is
                 even across the bar. Home is a normal tab like the rest — no
                 raised/floating button. Members/Payments/Events render only when
                 enabled + permitted; Home and More always render. --}}
            <div class="mobile-bottom-nav__items">
                {{-- 1. Members (if enabled + permitted) --}}
                @if ($membersTab)
                    @php
                        $membersActive = request()->routeIs('admin.membership.*') || request()->routeIs('admin.members.*');
                        $membersBadge  = (int) ($membersTab['badge'] ?? 0);
                    @endphp
                    <a href="{{ route('admin.membership.index') }}"
                       @class(['mobile-bottom-nav__item', 'mobile-bottom-nav__item--active' => $membersActive])
                       @if ($membersActive) aria-current="page" @endif>
                        <span class="mobile-bottom-nav__icon relative">
                            <i aria-hidden="true" class="ph{{ $membersActive ? '-fill' : '' }} ph-users text-[22px]"></i>
                            @if ($membersBadge > 0)
                                <span class="absolute -right-1 -top-1 inline-flex min-w-[18px] items-center justify-center rounded-full bg-brand-primary px-1 py-px text-[10px] font-semibold leading-none text-white">{{ $membersBadge > 99 ? '99+' : $membersBadge }}</span>
                            @endif
                        </span>
                        <span class="mobile-bottom-nav__label">{{ __('nav.admin.members') }}</span>
                    </a>
                @endif

                {{-- 2. Payments (if enabled + permitted) --}}
                @if ($paymentsTab)
                    @php
                        $paymentsActive = request()->routeIs('admin.payments.*');
                        $paymentsBadge  = (int) ($paymentsTab['badge'] ?? 0);
                    @endphp
                    <a href="{{ route('admin.payments.index') }}"
                       @class(['mobile-bottom-nav__item', 'mobile-bottom-nav__item--active' => $paymentsActive])
                       @if ($paymentsActive) aria-current="page" @endif>
                        <span class="mobile-bottom-nav__icon relative">
                            <i aria-hidden="true" class="ph{{ $paymentsActive ? '-fill' : '' }} ph-credit-card text-[22px]"></i>
                            @if ($paymentsBadge > 0)
                                <span class="absolute -right-1 -top-1 inline-flex min-w-[18px] items-center justify-center rounded-full bg-brand-primary px-1 py-px text-[10px] font-semibold leading-none text-white">{{ $paymentsBadge > 99 ? '99+' : $paymentsBadge }}</span>
                            @endif
                        </span>
                        <span class="mobile-bottom-nav__label">{{ __('nav.admin.payments') }}</span>
                    </a>
                @endif

                {{-- 3. Home (ALWAYS — flat tab, same as the others) --}}
                <a href="{{ route('admin.dashboard') }}"
                   @class(['mobile-bottom-nav__item', 'mobile-bottom-nav__item--active' => $homeActive])
                   aria-label="{{ __('nav.bottom.home') }}"
                   @if ($homeActive) aria-current="page" @endif>
                    <span class="mobile-bottom-nav__icon">
                        <i aria-hidden="true" class="ph{{ $homeActive ? '-fill' : '' }} ph-house text-[22px]"></i>
                    </span>
                    <span class="mobile-bottom-nav__label">{{ __('nav.bottom.home') }}</span>
                </a>

                {{-- 4. Events (if enabled + permitted) --}}
                @if ($eventsTab)
                    @php
                        $eventsActive = request()->routeIs('admin.events.*');
                    @endphp
                    <a href="{{ route('admin.events.index') }}"
                       @class(['mobile-bottom-nav__item', 'mobile-bottom-nav__item--active' => $eventsActive])
                       @if ($eventsActive) aria-current="page" @endif>
                        <span class="mobile-bottom-nav__icon">
                            <i aria-hidden="true" class="ph{{ $eventsActive ? '-fill' : '' }} ph-calendar-dots text-[22px]"></i>
                        </span>
                        <span class="mobile-bottom-nav__label">{{ __('nav.admin.events') }}</span>
                    </a>
                @endif

                {{-- 5. More (ALWAYS) --}}
                <button type="button"
                        @click="sheet = 'more'"
                        :class="sheet === 'more' && 'mobile-bottom-nav__item--active'"
                        class="mobile-bottom-nav__item">
                    <span class="mobile-bottom-nav__icon">
                        <i aria-hidden="true" class="ph ph-dots-three-outline text-[22px]"></i>
                    </span>
                    <span class="mobile-bottom-nav__label">{{ __('More') }}</span>
                </button>
            </div>
        </nav>

        {{-- Shared backdrop for both sheets --}}
        <div x-show="sheet !== null" x-cloak
             x-transition:enter="transition-opacity ease-out duration-200"
             x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
             x-transition:leave="transition-opacity ease-in duration-150"
             x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
             @click="sheet = null"
             class="fixed inset-0 z-[55] bg-black/40 backdrop-blur-[1px]"></div>

        {{-- More sheet — full grouped nav with client-side search.
             `q` is inherited from the outer x-data root (NOT redeclared here) so the
             Search tab can focus x-ref="moreSearch", which lives in the same root. --}}
        <div x-show="sheet === 'more'" x-cloak
             x-transition:enter="transition-transform ease-out duration-250"
             x-transition:enter-start="translate-y-full" x-transition:enter-end="translate-y-0"
             x-transition:leave="transition-transform ease-in duration-200"
             x-transition:leave-start="translate-y-0" x-transition:leave-end="translate-y-full"
             class="fixed inset-x-0 bottom-0 z-[56] flex max-h-[85vh] flex-col rounded-t-2xl border-t border-border bg-surface shadow-2xl"
             style="touch-action: manipulation;">
            <div class="sticky top-0 z-10 border-b border-border bg-surface px-4 pb-3 pt-3">
                <div class="mb-3 flex items-center justify-between">
                    <h2 class="text-sm font-semibold text-text">{{ __('All Sections') }}</h2>
                    <button type="button" @click="sheet = null" class="flex h-8 w-8 items-center justify-center rounded-full text-text-muted hover:bg-surface-alt hover:text-text" aria-label="{{ __('Close') }}">
                        <i aria-hidden="true" class="ph ph-x text-lg"></i>
                    </button>
                </div>
                <div class="relative">
                    <i aria-hidden="true" class="ph ph-magnifying-glass pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-base text-text-muted"></i>
                    <input type="search" x-ref="moreSearch" x-model="q"
                           @keydown.escape.stop="q = ''"
                           placeholder="{{ __('Search menu…') }}" aria-label="{{ __('Search menu') }}"
                           class="w-full rounded-lg border border-border bg-surface-alt py-2.5 pl-10 pr-3 text-sm text-text placeholder-text-muted focus:border-brand-primary focus:bg-white focus:outline-none">
                </div>
            </div>

            <div class="flex-1 overflow-y-auto px-2 pb-[calc(env(safe-area-inset-bottom)+1rem)] pt-2">
                @foreach ($adminNavGroups as $group)
                    @if ($group['items']->isNotEmpty())
                        @php
                            // Precompute the lowercased labels so the group heading can hide
                            // itself when no child matches the live query.
                            $groupLabels = collect($group['items'])->map(fn ($i) => \Illuminate\Support\Str::lower($i['label']))->values()->all();
                        @endphp
                        <div x-data="{ labels: @js($groupLabels) }"
                             x-show="q.trim() === '' || labels.some(l => l.includes(q.toLowerCase().trim()))">
                            <p class="px-2 pb-1 pt-3 text-[10px] font-semibold uppercase tracking-wider text-text-muted">
                                {{ $group['title'] ?? '' }}
                            </p>
                            @foreach ($group['items'] as $item)
                                @php
                                    $active = request()->routeIs(($item['route'] ?? '').'*');
                                    $routeParams = $item['routeParams'] ?? [];
                                    $badge = (int) ($item['badge'] ?? 0);
                                @endphp
                                <a href="{{ route($item['route'], $routeParams) }}"
                                   x-show="q.trim() === '' || '{{ \Illuminate\Support\Str::lower($item['label']) }}'.includes(q.toLowerCase().trim())"
                                   @class([
                                       'flex items-center gap-3 rounded-lg px-3 py-3 text-sm transition',
                                       'bg-brand-primary/10 text-brand-primary font-medium' => $active,
                                       'text-text hover:bg-surface-alt' => ! $active,
                                   ])
                                   @if ($active) aria-current="page" @endif>
                                    <x-icon :name="$item['icon'] ?? 'nav-admin-general'" :filled="false" class="text-lg flex-shrink-0 {{ $active ? 'text-brand-primary' : 'text-text-muted' }}" />
                                    <span class="flex-1 truncate">{{ $item['label'] }}</span>
                                    @if ($badge > 0)
                                        <span class="ml-auto inline-flex min-w-[20px] items-center justify-center rounded-full bg-brand-primary px-1.5 py-0.5 text-[11px] font-semibold leading-none text-white">{{ $badge > 99 ? '99+' : $badge }}</span>
                                    @endif
                                </a>
                            @endforeach
                        </div>
                    @endif
                @endforeach
            </div>
        </div>
    </div>
@endif
