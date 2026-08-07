{{--
    Admin mobile home grid (md:hidden) — the app-launcher landing page on phones.
    A responsive grid of tiles, one per section the tenant has enabled (built from
    $adminNavStandalone + flattened $adminNavGroups, deduped by route, already
    permission-filtered by the shared data partial).

    The Dashboard (stats/charts) is ONE tile here — tapping it opens
    admin.dashboard?view=stats, which renders the stats view (see admin/dashboard.blade.php).
    Other tiles deep-link straight to their section route.

    Reads $adminNavStandalone / $adminNavGroups. This grid is rendered from inside
    admin/dashboard.blade.php's content section, which Blade evaluates BEFORE the
    parent layout's php block runs — so the layout's nav vars are NOT yet in scope
    here. We therefore build the shared nav data directly (next line) so the grid is
    self-sufficient: it recomputes the same arrays from AdminNavBuilder, the single
    place that logic lives.

    NOTE: this MUST be extract(AdminNavBuilder::build()), NOT @include of a
    variable-setting partial — @include runs in an isolated scope, so vars set inside
    the include would NOT be visible here (that bug 500'd the whole dashboard).
    extract() runs in THIS view's scope, so the keys become defined here.

    It is placed inside the @php...@endphp BLOCK below (not as inline @php(...)):
    an inline @php() in a file that also has a @php...@endphp block mis-compiles
    (Blade pairs the inline @php with the block's @endphp).
--}}
@php
    // Build the nav data in THIS view's scope (see note above): defines
    // $adminNavStandalone / $adminNavGroups used to build the tile list.
    extract(\App\Support\Navigation\AdminNavBuilder::build());

    // Build the tile list. Start with a dedicated Dashboard (stats) tile that points
    // at ?view=stats so the grid itself stays the landing page. $adminNavStandalone
    // already contains the Dashboard item (route admin.dashboard) — we replace its
    // bare route with the stats query so the tile shows charts, not the grid again.
    $gridTiles = collect();

    foreach ($adminNavStandalone as $it) {
        if (($it['route'] ?? null) === 'admin.dashboard') {
            $gridTiles->push(array_merge($it, [
                'label' => __('dashboard.title'),
                'routeParams' => ['view' => 'stats'],
            ]));
        } else {
            $gridTiles->push($it);
        }
    }

    foreach ($adminNavGroups as $g) {
        foreach ($g['items'] as $it) {
            $gridTiles->push($it);
        }
    }

    // Dedupe by route so a section appearing in multiple groups shows once.
    $gridTiles = $gridTiles->unique('route')->values();

    // Remove tiles that now live in the bottom tab bar so they don't duplicate.
    $bottomBarRoutes = ['admin.membership.index', 'admin.payments.index', 'admin.events.index'];
    $gridTiles = $gridTiles->reject(fn ($t) => in_array($t['route'] ?? '', $bottomBarRoutes, true))->values();

    // --- Per-section tile colors (VIBRANT per-section) ---------------------
    // Each tile's icon renders in its own saturated color with a matching soft
    // tint behind it. Colors are applied later as INLINE HEX styles (see the
    // tile markup), NOT dynamically-built Tailwind classes — Tailwind 4 purges
    // any class token it can't see literally in source, so a PHP-built
    // `text-{color}-500` would silently not exist. Hex via style="" is safe.
    //
    // $c: named hex references used to author the meaningful map readably.
    // $palette: the pool used to deterministically color any route NOT in the
    // meaningful map (stable per route via crc32 hashing).
    // Values chosen to clear ~3:1 contrast against the near-white tile tint
    // (the lighter -500 shades of amber/green/cyan/sky/teal/emerald render as
    // faint glyphs on cream, so those use their darker -600 shades).
    $c = [
        'blue' => '#3b82f6', 'sky' => '#0284c7', 'cyan' => '#0891b2', 'teal' => '#0d9488',
        'emerald' => '#059669', 'green' => '#16a34a', 'lime' => '#65a30d', 'amber' => '#d97706',
        'orange' => '#ea580c', 'red' => '#ef4444', 'rose' => '#f43f5e', 'pink' => '#ec4899',
        'fuchsia' => '#c026d3', 'violet' => '#8b5cf6', 'indigo' => '#6366f1', 'slate' => '#64748b',
    ];

    $palette = [
        $c['blue'], $c['sky'], $c['cyan'], $c['teal'], $c['emerald'], $c['green'],
        $c['lime'], $c['amber'], $c['orange'], $c['red'], $c['rose'], $c['pink'],
        $c['fuchsia'], $c['violet'], $c['indigo'],
    ];

    // Meaningful color per common section (route name → hex). Anything not
    // listed here falls back to a stable hashed palette color below.
    $routeColors = [
        'admin.dashboard' => $c['indigo'],
        'admin.membership.index' => $c['emerald'],
        'admin.renewals.dashboard' => $c['teal'],
        'admin.payments.index' => $c['green'],
        'admin.events.index' => $c['violet'],
        'admin.news.index' => $c['sky'],
        'admin.notices.index' => $c['rose'],
        'admin.press-releases.index' => $c['cyan'],
        'admin.app-manage.index' => $c['violet'],
        'admin.ad-banners.index' => $c['orange'],
        'admin.cms.pages.index' => $c['teal'],
        'admin.cms.menu-builder' => $c['fuchsia'],
        'admin.associates.index' => $c['emerald'],
        'admin.media.albums.index' => $c['pink'],
        'admin.downloads.index' => $c['blue'],
        'admin.support.tickets.index' => $c['amber'],
        'admin.cms.contact.messages' => $c['sky'],
        'admin.cms.removal-requests' => $c['red'],
        'admin.fundraiser.index' => $c['rose'],
        'admin.fundraiser.reports.index' => $c['pink'],
        'admin.business-directory.index' => $c['blue'],
        'admin.loans.dashboard' => $c['emerald'],
        'admin.loans.index' => $c['green'],
        'admin.loans.overdue' => $c['red'],
        'admin.loans.due-reminders' => $c['amber'],
        'admin.loans.history' => $c['teal'],
        'admin.loans.settings.frequencies' => $c['cyan'],
        'admin.loans.settings.notification-rules' => $c['violet'],
        'admin.loans.settings.notification-timing' => $c['indigo'],
        'admin.accounting.dashboard' => $c['indigo'],
        'admin.accounting.transactions.index' => $c['emerald'],
        'admin.accounting.categories' => $c['lime'],
        'admin.accounting.reports' => $c['violet'],
        'admin.accounting.settings' => $c['slate'],
        'admin.saving-schemes.index' => $c['green'],
        'admin.saving-schemes.categories.index' => $c['lime'],
        'admin.voting.index' => $c['violet'],
        'admin.adr.reports.index' => $c['red'],
        'admin.recalls.index' => $c['orange'],
        'admin.legal.index' => $c['indigo'],
        'admin.medicines.index' => $c['rose'],
        'admin.forms.index' => $c['cyan'],
        'admin.messaging.sms.index' => $c['sky'],
        'admin.mailbox.index' => $c['blue'],
        'admin.chats.index' => $c['teal'],
        'admin.chats.reports' => $c['cyan'],
        'admin.certificates.index' => $c['amber'],
        'admin.training.index' => $c['violet'],
        'admin.id-cards.index' => $c['fuchsia'],
        'admin.services.index' => $c['violet'],
        'admin.remittance.index' => $c['teal'],
        'admin.product-listings.index' => $c['orange'],
        'admin.product-listings.categories' => $c['amber'],
        'admin.product-listings.settings' => $c['slate'],
        'admin.professionals.index' => $c['cyan'],
        'admin.activities.index' => $c['lime'],
        'admin.activities.categories' => $c['green'],
        'admin.price-list.index' => $c['amber'],
        'admin.price-list.categories' => $c['orange'],
        'admin.reports.index' => $c['indigo'],
        'admin.location.analytics' => $c['rose'],
        'admin.todos.index' => $c['green'],
        'admin.notes.index' => $c['amber'],
        'admin.projects.index' => $c['fuchsia'],
        'admin.app-store' => $c['indigo'],
        'admin.access.users.index' => $c['blue'],
        'admin.access.roles.index' => $c['violet'],
        'admin.access.permissions.index' => $c['emerald'],
        'admin.billing.index' => $c['green'],
        'admin.settings' => $c['slate'],
    ];
@endphp

<div class="md:hidden">
    @if ($gridTiles->isNotEmpty())
        <div class="grid grid-cols-3 gap-2.5">
            @foreach ($gridTiles as $tile)
                @php
                    $routeParams = $tile['routeParams'] ?? [];
                    $badge = (int) ($tile['badge'] ?? 0);
                    // Meaningful color if mapped, else a STABLE hashed palette color
                    // (same route → same color across reloads).
                    $tileRoute = $tile['route'] ?? '';
                    $hex = $routeColors[$tileRoute]
                        ?? $palette[abs(crc32($tileRoute)) % count($palette)];
                @endphp
                <a href="{{ route($tile['route'], $routeParams) }}"
                   class="relative flex min-h-[100px] flex-col items-center justify-center gap-2 rounded-2xl border border-border bg-white px-1.5 py-3.5 text-center shadow-sm transition active:scale-[0.97] active:bg-surface-alt">
                    @if ($badge > 0)
                        <span class="absolute right-1.5 top-1.5 inline-flex min-w-[18px] items-center justify-center rounded-full bg-brand-primary px-1 py-0.5 text-[10px] font-semibold leading-none text-white">{{ $badge > 99 ? '99+' : $badge }}</span>
                    @endif
                    <span class="flex h-11 w-11 items-center justify-center rounded-2xl" style="background-color: color-mix(in srgb, {{ $hex }} 13%, #fff)">
                        <x-icon :name="$tile['icon'] ?? 'nav-admin-general'" :filled="false" class="text-2xl" style="color: {{ $hex }}" />
                    </span>
                    <span class="line-clamp-2 text-[11px] font-medium leading-tight text-text">{{ $tile['label'] }}</span>
                </a>
            @endforeach
        </div>
    @else
        <div class="flex flex-col items-center justify-center gap-2 rounded-xl border border-border bg-white px-6 py-12 text-center">
            <x-icon name="nav-admin-general" class="text-3xl text-text-muted" />
            <p class="text-sm text-text-muted">{{ __('No sections available.') }}</p>
        </div>
    @endif
</div>
