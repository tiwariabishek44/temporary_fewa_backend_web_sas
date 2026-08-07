<?php

namespace App\Support\Cms;

use App\Models\TenantCustomPage;

/**
 * MenuTree — canonical in-memory representation of the tenant navigation tree.
 *
 * A "node" is a PHP array with this shape:
 *
 *   id         string   stable slug (e.g. 'page.home', 'link.custom-1')
 *   type       string   'page' | 'link' | 'dropdown'
 *   label_en   string
 *   label_ne   string
 *   placement  string   'navbar' | 'footer'  (top-level only; children inherit)
 *   visible    bool
 *
 *   // type=page:
 *   page_key   string   maps to a known internal route key
 *   module     string|null  module gate (null = always shown)
 *
 *   // type=link:
 *   url          string
 *   open_in_new  bool
 *
 *   // type=dropdown:
 *   children   node[]   one level deep; each child is 'page' or 'link'
 *
 * Usage:
 *
 *   $nodes = MenuTree::fromConfig(Settings::getArray('cms.menu_config'));
 *   $navbarNodes = MenuTree::navbarNodes($nodes);
 *   $footerNodes = MenuTree::footerNodes($nodes);
 */
class MenuTree
{
    /**
     * Page keys that are seeded to the footer by default.
     */
    private const FOOTER_PAGE_KEYS = ['about', 'contact', 'downloads'];

    /**
     * The authoritative default menu definition (mirrors the hardcoded list in
     * App\View\Components\Public\Navigation, but expressed as tree nodes).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function defaultTree(): array
    {
        $items = [
            ['id' => 'page.home', 'page_key' => 'home', 'label_en' => 'Home', 'label_ne' => 'गृहपृष्ठ', 'module' => null, 'placement' => 'navbar'],
            ['id' => 'page.about', 'page_key' => 'about', 'label_en' => 'About Us', 'label_ne' => 'हाम्रो बारेमा', 'module' => 'cms_pages', 'placement' => 'footer'],
            ['id' => 'page.news', 'page_key' => 'news', 'label_en' => 'News', 'label_ne' => 'समाचार', 'module' => 'cms_pages', 'placement' => 'navbar'],
            ['id' => 'page.notices', 'page_key' => 'notices', 'label_en' => 'Notices', 'label_ne' => 'सूचनाहरू', 'module' => 'cms_pages', 'placement' => 'navbar'],
            ['id' => 'page.press_releases', 'page_key' => 'press_releases', 'label_en' => 'Press Releases', 'label_ne' => 'प्रेस विज्ञप्ति', 'module' => 'press_releases', 'placement' => 'navbar'],
            ['id' => 'page.members', 'page_key' => 'members', 'label_en' => 'Members', 'label_ne' => 'सदस्यहरू', 'module' => 'cms_pages', 'placement' => 'navbar'],
            ['id' => 'page.events', 'page_key' => 'events', 'label_en' => 'Events', 'label_ne' => 'कार्यक्रमहरू', 'module' => 'events', 'placement' => 'navbar'],
            ['id' => 'page.media', 'page_key' => 'media', 'label_en' => 'Media', 'label_ne' => 'मिडिया', 'module' => 'media_gallery', 'placement' => 'navbar'],
            ['id' => 'page.fundraiser', 'page_key' => 'fundraiser', 'label_en' => 'Fundraiser', 'label_ne' => 'कोष सङ्कलन', 'module' => 'fund_raiser', 'placement' => 'navbar'],
            ['id' => 'page.downloads', 'page_key' => 'downloads', 'label_en' => 'Downloads', 'label_ne' => 'डाउनलोडहरू', 'module' => 'downloads', 'placement' => 'footer'],
            ['id' => 'page.legal', 'page_key' => 'legal', 'label_en' => 'Legal', 'label_ne' => 'कानूनी', 'module' => 'legal_documents', 'placement' => 'navbar'],
            ['id' => 'page.businesses', 'page_key' => 'businesses', 'label_en' => 'Business Directory', 'label_ne' => 'व्यापार निर्देशिका', 'module' => 'business_directory', 'placement' => 'navbar'],
            ['id' => 'page.ncda_directory', 'page_key' => 'ncda-directory', 'label_en' => 'Business Directory', 'label_ne' => 'व्यापार निर्देशिका', 'module' => 'ncda_business_directory', 'placement' => 'navbar'],
            ['id' => 'page.professionals', 'page_key' => 'professionals', 'label_en' => 'Professionals', 'label_ne' => 'पेशेवरहरू', 'module' => 'professionals', 'placement' => 'navbar'],
            ['id' => 'page.recalls', 'page_key' => 'recalls', 'label_en' => 'Recalls', 'label_ne' => 'रिकल', 'module' => 'recall_reporting', 'placement' => 'navbar'],
            ['id' => 'page.activities', 'page_key' => 'activities', 'label_en' => 'Our Works', 'label_ne' => __('activities.our_works'), 'module' => 'activities', 'placement' => 'navbar'],
            ['id' => 'page.services', 'page_key' => 'services', 'label_en' => 'Services', 'label_ne' => __('services.services'), 'module' => 'services', 'placement' => 'navbar'],
            ['id' => 'page.remittance', 'page_key' => 'remittance', 'label_en' => 'Remittance', 'label_ne' => 'रेमिट्यान्स', 'module' => 'remittance', 'placement' => 'navbar'],
            // The public medicine glossary (/medicines/definitions) — the 16-term
            // plain-language guide to the DIMS vocabulary. Navbar-placed: it is
            // the friendliest, most linkable artifact of the medicines module and
            // a reference nobody else in Nepal publishes, so it earns a top-level
            // slot rather than a footer line. Gated on `medicines`, which is
            // tenant-locked to NCDA — every other tenant never sees the node.
            ['id' => 'page.medicine_definitions', 'page_key' => 'medicine-definitions', 'label_en' => 'Medicine Glossary', 'label_ne' => 'औषधि शब्दावली', 'module' => 'medicines', 'placement' => 'navbar'],
            // contact lives inside the module:cms_pages route group (tenant-web.php),
            // so it is gated by cms_pages — same as about. cms_pages is a CORE
            // module (default_install=true, sector-exempt) so contact still shows
            // in practice; this is correctness alignment for the route→module map
            // and the bottom-nav fallback (a Contact tab must not 404 if cms_pages
            // is ever off).
            ['id' => 'page.contact', 'page_key' => 'contact', 'label_en' => 'Contact Us', 'label_ne' => 'सम्पर्क', 'module' => 'cms_pages', 'placement' => 'footer'],
        ];

        return array_map(function (array $item): array {
            return [
                'id' => $item['id'],
                'type' => 'page',
                'label_en' => $item['label_en'],
                'label_ne' => $item['label_ne'],
                'placement' => $item['placement'],
                'visible' => true,
                'page_key' => $item['page_key'],
                'module' => $item['module'],
            ];
        }, $items);
    }

    /**
     * Auto-inject newly-enabled module default-tree nodes into a tenant's
     * effective (render-time) menu.
     *
     * WHY: established tenants carry a FROZEN saved `cms.menu_config` that was
     * persisted before a given module's default node existed (e.g. `legal` was
     * added to the default tree long after `ncdaktm` froze its menu). Because
     * `fromConfig()` returns the saved tree verbatim, such a module's page never
     * appears even when the module is enabled. This reconcile step appends any
     * `defaultTree()` node whose `module` is enabled AND whose id / page_key is
     * not already present in the saved tree (top-level OR as a dropdown child),
     * so a brand-new module's page surfaces automatically for every tenant.
     *
     * RENDER-TIME ONLY: this is deliberately NOT called from `fromConfig()` and
     * NOT applied in the MenuBuilder editor. The editor shows (and persists) the
     * saved tree exactly, so injected nodes are never written back — they exist
     * only in the rendered navbar/footer. Both public render paths
     * (NavLinkResolver::navbar + Footer::render) call this so the node appears in
     * whichever zone its default placement specifies.
     *
     * TRADEOFF (resurrection): with the current data model there is no tombstone
     * recording a node a user *deliberately deleted*. So a module node is treated
     * as "new" purely by its absence from the saved config. If an operator
     * removes a module's default node in the Menu Builder and saves, this step
     * will re-inject it at render time (since presence is the only signal). The
     * intended/dominant case — a node that was never present because the module
     * post-dates the frozen menu — is a genuine addition, not a resurrection.
     * A user who wants the link gone but the module on can hide it instead of
     * deleting it: a node present-but-`visible=false` counts as PRESENT here, so
     * it is left hidden and not re-added. Flagged for review.
     *
     * @param  array<int, array<string, mixed>>  $savedNodes  already shaped via fromConfig()
     * @param  array<string, bool>  $modules  e.g. Settings::enabledModules()
     * @return array<int, array<string, mixed>>
     */
    public static function reconcileModuleDefaults(array $savedNodes, array $modules): array
    {
        $presentIds = [];
        $presentPageKeys = [];

        $collect = static function (array $node) use (&$presentIds, &$presentPageKeys): void {
            if (isset($node['id'])) {
                $presentIds[$node['id']] = true;
            }
            if (($node['type'] ?? null) === 'page' && isset($node['page_key'])) {
                $presentPageKeys[$node['page_key']] = true;
            }
        };

        foreach ($savedNodes as $node) {
            $collect($node);
            foreach ($node['children'] ?? [] as $child) {
                $collect($child);
            }
        }

        $merged = $savedNodes;

        foreach (static::defaultTree() as $defaultNode) {
            $module = $defaultNode['module'] ?? null;

            // Only inject module-gated nodes (an un-gated default node is part of
            // the base menu, not a "newly enabled module" — never auto-add those,
            // they may have been intentionally removed).
            if ($module === null || ! ($modules[$module] ?? false)) {
                continue;
            }

            // Skip if the node is already in the saved tree by id or page_key
            // (present-but-hidden still counts as present → not re-added).
            if (isset($presentIds[$defaultNode['id']])
                || isset($presentPageKeys[$defaultNode['page_key']])) {
                continue;
            }

            $merged[] = $defaultNode;
        }

        return $merged;
    }

    /**
     * Normalise a raw value from `AppSetting cms.menu_config` into an array of
     * fully-shaped tree nodes.
     *
     * Handles three input cases:
     *  1. null / empty → return the default tree.
     *  2. Legacy flat format: `[{key, visible, position}, ...]`
     *     or `{header: [{key, visible, position},...]}` → migrate to new shape.
     *  3. New format: `[{id, type, label_en, label_ne, placement, visible, ...}]`
     *     → normalise in place (fill gaps with defaults, cap dropdown depth).
     *
     * @param  array<mixed>|null  $config
     * @return array<int, array<string, mixed>>
     */
    public static function fromConfig(?array $config): array
    {
        if (empty($config)) {
            return static::defaultTree();
        }

        // Detect legacy {header: [...]} wrapper
        if (array_key_exists('header', $config)) {
            $flat = $config['header'] ?? [];

            return static::migrateLegacyFlat(is_array($flat) ? $flat : []);
        }

        // Detect legacy flat format: array of associative arrays that have 'key'
        // but NOT 'id' / 'type'.
        $first = reset($config);
        if (is_array($first) && isset($first['key']) && ! isset($first['type'])) {
            return static::migrateLegacyFlat($config);
        }

        // New format — normalise each node
        return array_values(array_map([static::class, 'normaliseNode'], $config));
    }

    /**
     * Return only the navbar-placed top-level nodes.
     *
     * @param  array<int, array<string, mixed>>  $nodes
     * @return array<int, array<string, mixed>>
     */
    public static function navbarNodes(array $nodes): array
    {
        return array_values(array_filter($nodes, fn (array $n) => ($n['placement'] ?? '') === 'navbar'));
    }

    /**
     * Return only the footer-placed top-level nodes.
     *
     * @param  array<int, array<string, mixed>>  $nodes
     * @return array<int, array<string, mixed>>
     */
    public static function footerNodes(array $nodes): array
    {
        return array_values(array_filter($nodes, fn (array $n) => ($n['placement'] ?? '') === 'footer'));
    }

    /**
     * Map a page_key to its public-site route name and active-route patterns.
     *
     * Returns ['route' => string, 'active_pattern' => string] or null when
     * the key has no matching route.
     *
     * @return array{route: string, active_pattern: string}|null
     */
    public static function pageKeyRoute(string $pageKey): ?array
    {
        $map = [
            'home' => ['route' => 'public.home', 'active_pattern' => 'public.home'],
            'about' => ['route' => 'public.about', 'active_pattern' => 'public.about'],
            'news' => ['route' => 'public.news', 'active_pattern' => 'public.news*'],
            'notices' => ['route' => 'public.notices', 'active_pattern' => 'public.notices*'],
            'press_releases' => ['route' => 'public.press-releases', 'active_pattern' => 'public.press-releases*'],
            'members' => ['route' => 'public.members', 'active_pattern' => 'public.members'],
            'events' => ['route' => 'public.events', 'active_pattern' => 'public.events*'],
            'media' => ['route' => 'public.media', 'active_pattern' => 'public.media*'],
            'fundraiser' => ['route' => 'public.fundraiser', 'active_pattern' => 'public.fundraiser*'],
            'downloads' => ['route' => 'public.downloads', 'active_pattern' => 'public.downloads*'],
            'legal' => ['route' => 'public.legal', 'active_pattern' => 'public.legal*'],
            'businesses' => ['route' => 'public.business-directory.index', 'active_pattern' => 'public.business-directory.*'],
            'ncda-directory' => ['route' => 'public.ncda-business-directory.index', 'active_pattern' => 'public.ncda-business-directory.*'],
            'professionals' => ['route' => 'public.professionals.index', 'active_pattern' => 'public.professionals.*'],
            'recalls' => ['route' => 'public.recalls.index', 'active_pattern' => 'public.recalls.*'],
            'activities' => ['route' => 'public.activities.index', 'active_pattern' => 'public.activities.*'],
            'services' => ['route' => 'public.services.index', 'active_pattern' => 'public.services.*'],
            'remittance' => ['route' => 'public.remittance.index', 'active_pattern' => 'public.remittance.*'],
            // Public medicine glossary. Note the route prefix is `frontend.` not
            // `public.` — that is the medicines module's existing convention
            // (frontend.medicines.index / .show / .generic / .company).
            'medicine-definitions' => ['route' => 'frontend.medicines.definitions', 'active_pattern' => 'frontend.medicines.definitions'],
            'contact' => ['route' => 'public.contact', 'active_pattern' => 'public.contact'],
        ];

        return $map[$pageKey] ?? null;
    }

    /**
     * Map a PUBLIC route name to the module key that gates it (or null when the
     * route has no module gate).
     *
     * WHY: tenant routes are registered globally and gated only at request time
     * by the `module:` middleware, so `Route::has('public.events')` returns true
     * for EVERY tenant regardless of sector. Surfaces that decide tab/link
     * visibility with `Route::has(...)` alone are therefore tenant-blind and
     * still show out-of-sector module destinations. Pair `Route::has()` with
     * `Settings::isModuleEnabled(MenuTree::routeModule($name))` to close that gap.
     *
     * The map is DERIVED from the existing `defaultTree()` (page_key → module)
     * and `pageKeyRoute()` (page_key → primary route) structures so the canonical
     * route→module mapping stays in sync with them automatically. A small set of
     * explicit supplements covers routes that are not modelled as menu pages
     * (login, the dashboard profile) and the secondary/`show`/sub-routes of a
     * module whose primary route is the only one in `pageKeyRoute()`.
     *
     * KEEP IN SYNC: when adding a module page to `defaultTree()`/`pageKeyRoute()`
     * the primary route is mapped automatically; only add a manual entry below
     * for a NEW non-primary route name that should also be gated.
     *
     * Unknown route → null (treated as "no module gate", i.e. allowed) so plain
     * non-module routes are never hidden.
     *
     * PERF: the route→module map is tenant-INDEPENDENT (derived purely from the
     * static `defaultTree()`/`pageKeyRoute()` config + a static supplement), so
     * it is memoized once per process. The tenant-specific decision lives in the
     * caller's `Settings::isModuleEnabled(routeModule($name))` — only that part
     * varies per request. The bottom nav calls this ~30×/render, so building the
     * map once matters.
     */
    public static function routeModule(string $routeName): ?string
    {
        static $map = null;

        if ($map === null) {
            // Derive route → module from the default tree (page_key → module)
            // via the page_key → primary-route map, so the canonical mapping
            // stays in sync with defaultTree()/pageKeyRoute() automatically.
            $map = [];
            foreach (static::defaultTree() as $node) {
                $pageKey = $node['page_key'];
                $module = $node['module'] ?? null;
                $routeInfo = static::pageKeyRoute($pageKey);
                if ($routeInfo === null) {
                    continue;
                }
                $map[$routeInfo['route']] = $module;
            }

            // Explicit supplements: routes not modelled as menu pages, plus the
            // secondary routes of module page-groups whose pageKeyRoute() only
            // lists the primary route name. `+=` so derived primary routes win.
            $map += [
                // Auth / profile — both inside the module:cms_pages route group
                // (tenant-web.php), so both gate on cms_pages.
                'login' => 'cms_pages',
                'dashboard.profile.index' => 'cms_pages',

                // News / notices / members detail + sub-routes (cms_pages).
                'public.news.show' => 'cms_pages',
                'public.notices.show' => 'cms_pages',
                'public.members.show' => 'cms_pages',
                'public.contact.submit' => 'cms_pages',

                // Press releases.
                'public.press-releases.show' => 'press_releases',

                // Events.
                'public.events.show' => 'events',

                // Media gallery.
                'public.media.show' => 'media_gallery',

                // Downloads.
                'public.downloads.file' => 'downloads',

                // Legal documents (primary route is public.legal; these are siblings).
                'public.legal.show' => 'legal_documents',
                'public.legal.privacy-policy' => 'legal_documents',
                'public.legal.terms-and-conditions' => 'legal_documents',

                // Fundraiser.
                'public.fundraiser.show' => 'fund_raiser',
                'public.fundraiser.donate' => 'fund_raiser',
                'public.fundraiser.donation.status' => 'fund_raiser',

                // Business directory.
                'public.business-directory.show' => 'business_directory',

                // NCDA business directory (fork).
                'public.ncda-business-directory.show' => 'ncda_business_directory',

                // Professionals.
                'public.professionals.show' => 'professionals',

                // Recall reporting.
                'public.recalls.show' => 'recall_reporting',

                // Member self-service pages under /you/*. Not menu pages (they
                // are signed-in destinations, not public nav items), but they ARE
                // module-gated routes that member-facing surfaces link to — the
                // /you shortcut grid (App\Support\Members\MemberShortcuts) gates
                // on routeModule(), so without an entry here the tile would leak
                // to tenants that do not have the module at all. The value must
                // match the `module:` middleware on the route in tenant-web.php.
                'user.availability.index' => 'availability_networks',
            ];
        }

        return $map[$routeName] ?? null;
    }

    /**
     * Return the list of all known internal pages for the page-picker.
     *
     * Each entry: ['page_key', 'label_en', 'label_ne', 'module']
     *
     * @return array<int, array{page_key: string, label_en: string, label_ne: string, module: string|null}>
     */
    public static function knownPages(): array
    {
        return array_map(fn (array $n) => [
            'page_key' => $n['page_key'],
            'label_en' => $n['label_en'],
            'label_ne' => $n['label_ne'],
            'module' => $n['module'],
        ], static::defaultTree());
    }

    // -----------------------------------------------------------------------
    // Custom pages (superadmin-authored, central tenant_custom_pages table)
    // -----------------------------------------------------------------------

    /**
     * Per-request memo of published custom pages, keyed by tenant id
     * (tenantId => [slug => title]). Keying by tenant id mirrors the
     * Settings cache convention and keeps the memo correct even if multiple
     * tenants are initialized within one process (Octane, tenant-loop jobs).
     *
     * @var array<string, array<string, string>>
     */
    private static array $customPagesMemo = [];

    /**
     * The current tenant's published custom pages as picker entries, shaped
     * exactly like knownPages() rows so the menu-builder can concatenate them.
     * Empty outside tenant context (e.g. central-domain requests).
     *
     * @return array<int, array{page_key: string, label_en: string, label_ne: string, module: string|null}>
     */
    public static function customPagesForCurrentTenant(): array
    {
        $entries = [];

        foreach (self::publishedCustomPages() as $slug => $title) {
            $entries[] = [
                'page_key' => 'custom:'.$slug,
                'label_en' => $title,
                'label_ne' => $title, // no translation source — superadmin authors English-only
                'module' => null,
            ];
        }

        return $entries;
    }

    /**
     * Whether a `custom:{slug}` page is currently published for this tenant —
     * used by NavLinkResolver so stale menu nodes silently drop their link.
     */
    public static function customPageIsPublished(string $slug): bool
    {
        return array_key_exists($slug, self::publishedCustomPages());
    }

    /** Reset the memo (tests; the static survives across simulated requests). */
    public static function flushCustomPageMemo(): void
    {
        self::$customPagesMemo = [];
    }

    /**
     * @return array<string, string> slug => title
     */
    private static function publishedCustomPages(): array
    {
        if (! function_exists('tenant') || tenant() === null) {
            // Central context: no tenant, no custom pages. NOT memoized so a
            // later tenant-context call in the same process still resolves.
            return [];
        }

        $tenantId = (string) tenant('id');

        if (isset(self::$customPagesMemo[$tenantId])) {
            return self::$customPagesMemo[$tenantId];
        }

        return self::$customPagesMemo[$tenantId] = TenantCustomPage::query()
            ->publishedFor($tenantId)
            ->orderBy('title')
            ->pluck('title', 'slug')
            ->all();
    }

    // -----------------------------------------------------------------------
    // Internals
    // -----------------------------------------------------------------------

    /**
     * Migrate an old flat visibility/order list into the full tree node shape.
     *
     * The default tree is used as the base; each matching legacy entry
     * overwrites `visible` and, if provided, reorders within its placement group
     * (order within placement is derived from legacy `position`).
     *
     * Legacy keys that do not match any default page_key are silently dropped.
     */
    private static function migrateLegacyFlat(array $legacyItems): array
    {
        $defaults = static::defaultTree();

        // Index defaults by page_key for O(1) lookup
        $defaultMap = [];
        foreach ($defaults as $node) {
            $defaultMap[$node['page_key']] = $node;
        }

        // Build a lookup of legacy overrides keyed by legacy 'key'
        $legacyMap = [];
        foreach ($legacyItems as $item) {
            if (isset($item['key'])) {
                $legacyMap[$item['key']] = $item;
            }
        }

        // Apply overrides to defaults, preserving all default nodes
        $nodes = [];
        foreach ($defaults as $node) {
            $pageKey = $node['page_key'];
            $override = $legacyMap[$pageKey] ?? null;

            if ($override !== null) {
                $node['visible'] = (bool) ($override['visible'] ?? true);
                // Carry legacy position as an internal sort hint (consumers may use it)
                if (isset($override['position'])) {
                    $node['_position'] = (int) $override['position'];
                }
            }

            $nodes[] = $node;
        }

        // Sort by legacy position if provided, preserving original order otherwise
        usort($nodes, function (array $a, array $b): int {
            $pa = $a['_position'] ?? PHP_INT_MAX;
            $pb = $b['_position'] ?? PHP_INT_MAX;

            return $pa <=> $pb;
        });

        // Strip internal position hint
        return array_values(array_map(function (array $n): array {
            unset($n['_position']);

            return $n;
        }, $nodes));
    }

    /**
     * Normalise a single node from the new format, ensuring all required keys
     * are present and capping dropdown nesting to one level.
     *
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    private static function normaliseNode(array $node): array
    {
        $type = $node['type'] ?? 'page';
        $placement = $node['placement'] ?? 'navbar';

        $base = [
            'id' => $node['id'] ?? static::generateId($node),
            'type' => $type,
            'label_en' => $node['label_en'] ?? '',
            'label_ne' => $node['label_ne'] ?? '',
            'placement' => in_array($placement, ['navbar', 'footer'], true) ? $placement : 'navbar',
            'visible' => (bool) ($node['visible'] ?? true),
        ];

        switch ($type) {
            case 'page':
                $base['page_key'] = $node['page_key'] ?? '';
                $base['module'] = $node['module'] ?? null;
                break;

            case 'link':
                $base['url'] = $node['url'] ?? '';
                $base['open_in_new'] = (bool) ($node['open_in_new'] ?? false);
                break;

            case 'dropdown':
                $rawChildren = $node['children'] ?? [];
                // Normalise children; strip any nested dropdowns (one level max)
                $base['children'] = array_values(array_map(function (array $child): array {
                    $child['type'] = in_array($child['type'] ?? '', ['page', 'link'], true)
                        ? $child['type']
                        : 'page';

                    return static::normaliseNode($child);
                }, is_array($rawChildren) ? $rawChildren : []));
                break;
        }

        return $base;
    }

    /**
     * Generate a deterministic fallback ID for nodes that don't supply one.
     */
    private static function generateId(array $node): string
    {
        $type = $node['type'] ?? 'page';
        $key = $node['page_key'] ?? ($node['url'] ?? ($node['label_en'] ?? uniqid('node_', true)));

        return $type.'.'.preg_replace('/[^a-z0-9_-]/', '-', strtolower((string) $key));
    }
}
