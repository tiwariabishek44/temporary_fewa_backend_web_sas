<?php

namespace App\Support\Members;

use Illuminate\Support\Facades\Route;

/**
 * Single source of truth for the "You" app shell (resources/views/layouts/you.blade.php).
 *
 * The shell is the member-facing counterpart of the public visitor chrome: the
 * public navbar + the SAME public 5-tab bottom bar, and NO site footer / news
 * ticker / breadcrumbs / associates block. It covers the /you hub plus every
 * page the hub's shortcut grid links to.
 *
 * The sub-page list is DERIVED from MemberShortcuts::routes() (the grid's own
 * SSOT) plus EXTRA_SUB_ROUTES for detail pages that have no tile of their own —
 * so adding a shortcut automatically brings its page into the shell, and the two
 * lists cannot drift.
 *
 * Consumed by:
 *   - layouts/you.blade.php                          → hub vs sub-page (header)
 *   - components/public/app-bottom-nav.blade.php     → "You" tab active state
 */
class MemberShell
{
    /** The hub: the /you page itself. */
    public const HUB_ROUTE = 'public.you';

    /**
     * Shell sub-pages that are NOT shortcut tiles: reached from a tile rather
     * than from the grid (invoice detail is opened from the invoice list).
     *
     * @var array<int, string>
     */
    private const EXTRA_SUB_ROUTES = [
        'dashboard.payments.show',
    ];

    /**
     * Labels for EXTRA_SUB_ROUTES (the tiled routes get theirs from
     * MemberShortcuts::routeLabels()).
     *
     * @return array<string, string>
     */
    private static function extraLabels(): array
    {
        return [
            'dashboard.payments.show' => __('nav.you.invoice_detail'),
        ];
    }

    /**
     * Every route rendered inside the shell: the hub + its sub-pages.
     *
     * @return array<int, string>
     */
    public static function routes(): array
    {
        return array_values(array_unique(array_merge([self::HUB_ROUTE], self::subPageRoutes())));
    }

    /**
     * The shell's sub-pages (everything except the hub).
     *
     * @return array<int, string>
     */
    public static function subPageRoutes(): array
    {
        return array_values(array_unique(array_merge(MemberShortcuts::routes(), self::EXTRA_SUB_ROUTES)));
    }

    /** Is the given route (default: the current one) rendered inside the shell? */
    public static function isShellRoute(?string $route = null): bool
    {
        return self::matches(self::routes(), $route ?? self::currentRoute());
    }

    /** Is the given route (default: the current one) a shell SUB-page (i.e. not the hub)? */
    public static function isSubPage(?string $route = null): bool
    {
        return self::matches(self::subPageRoutes(), $route ?? self::currentRoute());
    }

    /**
     * The shell header / document-title label for a sub-page, or null when the
     * route is not a shell sub-page.
     */
    public static function labelFor(?string $route = null): ?string
    {
        $route ??= self::currentRoute();

        $labels = MemberShortcuts::routeLabels() + self::extraLabels();

        foreach ($labels as $name => $label) {
            if ($route === $name || str_starts_with($route, $name.'.')) {
                return $label;
            }
        }

        return null;
    }

    /**
     * Exact match, or a child of one of $names (so `dashboard.profile.index`
     * also claims a future `dashboard.profile.index.edit`).
     *
     * @param  array<int, string>  $names
     */
    private static function matches(array $names, string $route): bool
    {
        foreach ($names as $name) {
            if ($route === $name || str_starts_with($route, $name.'.')) {
                return true;
            }
        }

        return false;
    }

    private static function currentRoute(): string
    {
        return Route::currentRouteName() ?? '';
    }
}
