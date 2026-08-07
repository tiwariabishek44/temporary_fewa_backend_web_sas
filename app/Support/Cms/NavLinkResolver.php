<?php

namespace App\Support\Cms;

use App\Support\Settings\Settings;

/**
 * Builds the public navbar link tree from the tenant's `cms.menu_config`.
 *
 * Single source of truth shared by the live public navbar
 * (App\View\Components\Public\Navigation) and the superadmin Menu-tab variant
 * preview (App\Livewire\Superadmin\Tenants\TenantDetail::loadMenuPane). Both
 * call this so the preview can never diverge from the live site.
 *
 * `navbar()` must run inside the relevant tenant context (it reads Settings and
 * resolves `public.*` route names). `fromNodes()` is pure w.r.t. Settings and
 * is the unit-testable core.
 */
final class NavLinkResolver
{
    /**
     * Resolve the navbar links for the current tenant context.
     *
     * @param  array<string, bool>  $modules  e.g. Settings::enabledModules()
     * @return array<int, array<string, mixed>> [{label, href, active, module, children?}]
     */
    public static function navbar(string $locale, array $modules): array
    {
        // When CMS is disabled the public site uses a standalone minimal-home
        // layout that renders no menu — mirror that (empty navbar).
        if (! ($modules['cms_pages'] ?? false)) {
            return [];
        }

        $rawConfig = Settings::getArray('cms.menu_config', []);
        $nodes = MenuTree::fromConfig(empty($rawConfig) ? null : $rawConfig);

        // Surface newly-enabled module default-tree nodes that a frozen saved
        // menu predates (e.g. `legal`). Render-time only — never persisted.
        $nodes = MenuTree::reconcileModuleDefaults($nodes, $modules);

        return self::fromNodes(MenuTree::navbarNodes($nodes), $locale, $modules);
    }

    /**
     * Resolve an explicit list of navbar tree nodes into link arrays.
     *
     * @param  array<int, array<string, mixed>>  $nodes
     * @param  array<string, bool>  $modules
     * @return array<int, array<string, mixed>>
     */
    public static function fromNodes(array $nodes, string $locale, array $modules): array
    {
        $links = [];

        foreach ($nodes as $node) {
            if (! ($node['visible'] ?? true)) {
                continue;
            }

            $resolved = self::resolveNode($node, $locale, $modules);

            if ($resolved !== null) {
                $links[] = $resolved;
            }
        }

        return $links;
    }

    /**
     * @param  array<string, mixed>  $node
     * @param  array<string, bool>  $modules
     * @return array<string, mixed>|null
     */
    private static function resolveNode(array $node, string $locale, array $modules): ?array
    {
        $label = $locale === 'ne' && ! empty($node['label_ne'])
            ? $node['label_ne']
            : $node['label_en'];

        return match ($node['type'] ?? null) {
            'page' => self::resolvePageNode($node, $label, $modules),
            'link' => self::resolveLinkNode($node, $label),
            'dropdown' => self::resolveDropdownNode($node, $label, $locale, $modules),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $node
     * @param  array<string, bool>  $modules
     * @return array<string, mixed>|null
     */
    private static function resolvePageNode(array $node, string $label, array $modules): ?array
    {
        $pageKey = $node['page_key'] ?? '';

        // Superadmin-authored custom pages: custom:{slug}. Unpublished or
        // deleted pages return null so the navbar silently omits the link —
        // the menu config is never rewritten; republishing restores the link.
        if (str_starts_with($pageKey, 'custom:')) {
            return self::resolveCustomPageNode(substr($pageKey, 7), $label);
        }

        $module = $node['module'] ?? null;

        if ($module && ! ($modules[$module] ?? false)) {
            return null;
        }

        $routeInfo = MenuTree::pageKeyRoute($pageKey);

        if (! $routeInfo) {
            return null;
        }

        try {
            $href = route($routeInfo['route']);
            $active = request()->routeIs($routeInfo['active_pattern']);
        } catch (\Exception) {
            return null;
        }

        return ['label' => $label, 'href' => $href, 'active' => $active, 'module' => $module];
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function resolveCustomPageNode(string $slug, string $label): ?array
    {
        if (! MenuTree::customPageIsPublished($slug)) {
            return null;
        }

        try {
            $href = route('public.custom-page', ['slug' => $slug]);
            $active = request()->routeIs('public.custom-page')
                && request()->route('slug') === $slug;
        } catch (\Exception) {
            return null;
        }

        return ['label' => $label, 'href' => $href, 'active' => $active, 'module' => null];
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    private static function resolveLinkNode(array $node, string $label): array
    {
        return [
            'label' => $label,
            'href' => $node['url'] ?? '#',
            'active' => false,
            'module' => null,
            'open_in_new' => (bool) ($node['open_in_new'] ?? false),
        ];
    }

    /**
     * @param  array<string, mixed>  $node
     * @param  array<string, bool>  $modules
     * @return array<string, mixed>|null
     */
    private static function resolveDropdownNode(array $node, string $label, string $locale, array $modules): ?array
    {
        $children = [];

        foreach ($node['children'] ?? [] as $child) {
            if (! ($child['visible'] ?? true)) {
                continue;
            }

            $resolved = self::resolveNode($child, $locale, $modules);

            if ($resolved !== null) {
                $children[] = $resolved;
            }
        }

        if (empty($children)) {
            return null;
        }

        return [
            'label' => $label,
            'href' => '#',
            'active' => collect($children)->contains(fn ($c) => $c['active'] ?? false),
            'module' => null,
            'children' => $children,
        ];
    }
}
