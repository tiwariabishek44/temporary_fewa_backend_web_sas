<?php

namespace App\View\Components\Public;

use App\Support\Cms\MenuTree;
use App\Support\Settings\Settings;
use App\Support\Theme\Theme;
use Illuminate\Support\Facades\Log;
use Illuminate\View\Component;
use Illuminate\View\View;

class Footer extends Component
{
    public function render(): View
    {
        $locale = app()->getLocale();

        // Settings::orgName() (not a raw Settings::get) so the tagline and the
        // copyright line always get a NON-EMPTY name: the previous
        // `Settings::get('org.name_ne')` returned null/'' for a tenant that
        // never set a Nepali name, which would render the `:name` placeholder
        // blank now that the shared strings interpolate it.
        $orgName = Settings::orgName($locale);

        $address = $locale === 'ne'
            ? Settings::get('org.address_ne')
            : Settings::get('org.address_en');

        $contactNumbers = array_values(array_filter([
            Settings::get('org.phone_primary', Settings::get('org.phone')),
            Settings::get('org.phone_secondary'),
        ]));

        $email = Settings::get('org.email');

        // Mirror the top nav logo exactly: same source key
        // (theme.logo.primary_path, NOT org.logo) and same per-variant height
        // box, so the footer brand mark matches whatever the navbar renders for
        // this tenant. Falls back to the bundled icon like the navbar does.
        $logoUrl = Theme::all()['theme.logo.primary_path'] ?? asset('icons/logo.png');
        $logoHeightClass = $this->navbarLogoHeightClass();

        // Social links
        $socialLinks = [];
        $socialNetworks = ['facebook', 'instagram', 'youtube', 'x', 'tiktok'];
        foreach ($socialNetworks as $network) {
            $url = Settings::get("org.social.{$network}");
            if ($url) {
                $socialLinks[$network] = $url;
            }
        }

        $paletteColors = Theme::colors();
        $footerBackground = $paletteColors['footer_background'];

        $modules = Settings::enabledModules();

        // Resolve quick links from the MenuTree footer nodes. The footer
        // resolves page-keys separately from the navbar resolver, so the
        // module-default reconcile must run here too — otherwise a footer-placed
        // module node (e.g. `downloads`) injected for a frozen menu would appear
        // in the navbar but silently vanish from the footer. Render-time only.
        $rawConfig = Settings::getArray('cms.menu_config', []);
        $allNodes = MenuTree::fromConfig(empty($rawConfig) ? null : $rawConfig);
        $allNodes = MenuTree::reconcileModuleDefaults($allNodes, $modules);
        $footerNodes = MenuTree::footerNodes($allNodes);

        $quickLinks = $this->resolveFooterLinks($footerNodes, $locale, $modules);

        return view('components.public.footer', [
            'orgName' => $orgName,
            'logoUrl' => $logoUrl,
            'logoHeightClass' => $logoHeightClass,
            'address' => $address,
            'contactNumbers' => $contactNumbers,
            'email' => $email,
            'footerBackground' => $footerBackground,
            'quickLinks' => $quickLinks,
            'socialLinks' => $socialLinks,
        ]);
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    /**
     * Logo height utility classes for the active navbar variant, so the footer
     * logo matches the top nav's size at every breakpoint. The variant is read
     * from theme settings and validated against config/menu_variants.php
     * (mirrors App\View\Components\Public\Navigation::resolveVariant). The
     * height strings are kept in sync with each navigation-<variant>.blade.php.
     */
    private function navbarLogoHeightClass(): string
    {
        $variant = Theme::get('theme.navbar_variant', 'classic');
        $catalog = config('menu_variants', []);

        if (! array_key_exists($variant, $catalog)) {
            $variant = array_key_exists('classic', $catalog)
                ? 'classic'
                : (array_key_first($catalog) ?? 'classic');
        }

        return match ($variant) {
            'centered' => 'h-[38px] sm:h-12 lg:h-[72px]',
            // 'dda' no longer duplicates centered's logo box: its logo row was
            // re-laid out (logo left, flag + date/time right) and the mark was
            // scaled up 20% at every breakpoint. These are centered's heights
            // ×1.2, rounded (38→46, 48→58, 72→86), and must stay in sync with
            // navigation-dda.blade.php's logo box.
            'dda' => 'h-[46px] sm:h-[58px] lg:h-[86px]',
            'compact' => 'h-8 sm:h-9',
            default => 'h-10 sm:h-11 lg:h-12', // classic
        };
    }

    /**
     * Convert footer tree nodes into simple `{ label, href }` pairs.
     * Module-disabled page nodes and hidden nodes are filtered out.
     *
     * @param  array<int, array<string, mixed>>  $nodes
     * @param  array<string, bool>  $modules
     * @return array<int, array{label: string, href: string}>
     */
    private function resolveFooterLinks(array $nodes, string $locale, array $modules): array
    {
        $links = [];

        foreach ($nodes as $node) {
            if (! ($node['visible'] ?? true)) {
                continue;
            }

            $label = $locale === 'ne' && ! empty($node['label_ne'])
                ? $node['label_ne']
                : $node['label_en'];

            switch ($node['type']) {
                case 'page':
                    $module = $node['module'] ?? null;

                    // Skip if module disabled
                    if ($module && ! ($modules[$module] ?? false)) {
                        break;
                    }

                    $pageKey = $node['page_key'] ?? '';

                    // custom:{slug} pages resolve through the central
                    // tenant_custom_pages table; unpublished/deleted slugs
                    // silently drop their link (same contract as the navbar).
                    if (str_starts_with($pageKey, 'custom:')) {
                        $slug = substr($pageKey, 7);
                        if (MenuTree::customPageIsPublished($slug)) {
                            try {
                                $links[] = ['label' => $label, 'href' => route('public.custom-page', ['slug' => $slug])];
                            } catch (\Exception $e) {
                                // Graceful fallback: drop the broken link but log
                                // so a footer link that vanished is diagnosable.
                                Log::debug('Footer: custom-page link skipped', ['slug' => $slug, 'error' => $e->getMessage()]);
                            }
                        }

                        break;
                    }

                    $routeInfo = MenuTree::pageKeyRoute($pageKey);

                    if (! $routeInfo) {
                        break;
                    }

                    try {
                        $links[] = ['label' => $label, 'href' => route($routeInfo['route'])];
                    } catch (\Exception $e) {
                        // Route not found — drop the link but log which route.
                        Log::debug('Footer: page link skipped', ['route' => $routeInfo['route'], 'error' => $e->getMessage()]);
                    }

                    break;

                case 'link':
                    $links[] = ['label' => $label, 'href' => $node['url'] ?? '#'];
                    break;

                case 'dropdown':
                    // Flatten dropdown children into the footer links list
                    foreach ($node['children'] ?? [] as $child) {
                        if (! ($child['visible'] ?? true)) {
                            continue;
                        }

                        $childLabel = $locale === 'ne' && ! empty($child['label_ne'])
                            ? $child['label_ne']
                            : $child['label_en'];

                        if ($child['type'] === 'page') {
                            $childModule = $child['module'] ?? null;

                            if ($childModule && ! ($modules[$childModule] ?? false)) {
                                continue;
                            }

                            $childPageKey = $child['page_key'] ?? '';

                            if (str_starts_with($childPageKey, 'custom:')) {
                                $childSlug = substr($childPageKey, 7);
                                if (MenuTree::customPageIsPublished($childSlug)) {
                                    try {
                                        $links[] = ['label' => $childLabel, 'href' => route('public.custom-page', ['slug' => $childSlug])];
                                    } catch (\Exception $e) {
                                        Log::debug('Footer: custom-page dropdown link skipped', ['slug' => $childSlug, 'error' => $e->getMessage()]);
                                    }
                                }

                                continue;
                            }

                            $childRouteInfo = MenuTree::pageKeyRoute($childPageKey);

                            if (! $childRouteInfo) {
                                continue;
                            }

                            try {
                                $links[] = ['label' => $childLabel, 'href' => route($childRouteInfo['route'])];
                            } catch (\Exception $e) {
                                // Drop the broken dropdown link but log the route.
                                Log::debug('Footer: page dropdown link skipped', ['route' => $childRouteInfo['route'], 'error' => $e->getMessage()]);
                            }
                        } elseif ($child['type'] === 'link') {
                            $links[] = ['label' => $childLabel, 'href' => $child['url'] ?? '#'];
                        }
                    }

                    break;
            }
        }

        return $links;
    }
}
