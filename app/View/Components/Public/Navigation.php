<?php

namespace App\View\Components\Public;

use App\Models\Language;
use App\Support\Cms\NavLinkResolver;
use App\Support\Settings\Settings;
use App\Support\Theme\Theme;
use Illuminate\Support\Arr;
use Illuminate\View\Component;
use Illuminate\View\View;

class Navigation extends Component
{
    public function render(): View
    {
        $locale = app()->getLocale();
        $modules = Settings::enabledModules();

        $contactNumbers = array_values(array_filter([
            Settings::get('org.phone_primary', Settings::get('org.phone')),
            Settings::get('org.phone_secondary'),
        ]));

        $socialLinks = Arr::where([
            'facebook' => Settings::get('org.social.facebook'),
            'instagram' => Settings::get('org.social.instagram'),
            'youtube' => Settings::get('org.social.youtube'),
            'x' => Settings::get('org.social.x'),
            'tiktok' => Settings::get('org.social.tiktok'),
        ], fn ($value) => filled($value));

        $theme = Theme::all();
        $paletteColors = Theme::colors();

        $supportedLocales = Settings::supportedLocales();

        return view("components.public.navigation-{$this->resolveVariant()}", [
            'locale' => $locale,
            'supportedLocales' => $supportedLocales,
            // code => compact chip label from the language registry, so each
            // active locale renders its own native chip (EN / ने / 한국 …)
            // instead of the old en?EN:ने ternary that mislabelled every
            // non-English locale as 'ने'.
            'localeLabels' => Language::chipLabelMap($supportedLocales),
            'contactNumbers' => $contactNumbers,
            'supportEmail' => Settings::get('org.email'),
            'socialLinks' => $socialLinks,
            'topbarColor' => $paletteColors['topbar_background'],
            'logoUrl' => $theme['theme.logo.primary_path'] ?? asset('icons/logo.png'),
            'orgName' => Settings::orgName($locale),
            'navLinks' => NavLinkResolver::navbar($locale, $modules),
        ]);
    }

    /**
     * Resolve the navbar variant from theme settings, validated against
     * config/menu_variants.php. Falls back to 'classic' (or the first
     * configured key) when the stored value is missing from the catalog.
     */
    private function resolveVariant(): string
    {
        $variant = Theme::get('theme.navbar_variant', 'classic');
        $catalog = config('menu_variants', []);

        if (! array_key_exists($variant, $catalog)) {
            $variant = array_key_exists('classic', $catalog)
                ? 'classic'
                : (array_key_first($catalog) ?? 'classic');
        }

        return $variant;
    }
}
