<?php

declare(strict_types=1);

namespace App\Support\I18n;

use App\Support\Settings\Settings;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\App;

/**
 * Compiles the fully-resolved translation map a mobile client consumes for a
 * locale — the same values `__()` / `trans()` would return with the overlay
 * flag ON: file ⊕ master ⊕ tenant, plus default-locale fallback per key.
 *
 * The map is produced by driving each translation GROUP through the app's
 * registered translation loader (App\Support\I18n\OverlayTranslationLoader). As
 * a result:
 *   - Flag OFF → the loader is a pure file pass-through, so the map is the
 *     bundled lang/<locale>/<group>.php values (apps can adopt the endpoint
 *     before the flag flips).
 *   - Flag ON  → each group is overlaid with the compiled (master + tenant)
 *     DB overrides.
 *
 * Fallback: for a non-default locale, the default-locale group is loaded first
 * and the requested-locale group is merged on top, so a key missing in the
 * requested locale resolves to the default-locale value — mirroring Laravel's
 * fallback_locale chaining that `__()` performs at read time.
 *
 * Output is a FLAT map keyed `"<group>.<dot.key>" => "value"`, which is the
 * shape a Flutter i18n client indexes directly. Only PHP-array group files
 * (common, auth, …) are included; natural-language JSON keys (lang/<locale>.json)
 * are intentionally excluded — they are the P3 layer and their keys can contain
 * dots/sentences that do not flatten cleanly.
 */
final class TranslationMap
{
    /**
     * The flat, fully-resolved translation map for a locale.
     *
     * @return array<string, string>
     */
    public static function for(string $locale): array
    {
        $locale = strtolower($locale);
        $fallback = Settings::defaultLocale();

        $loader = App::make('translator')->getLoader();

        $flat = [];

        foreach (self::groups($locale, $fallback) as $group) {
            // Default-locale lines first so a key absent in the requested locale
            // falls back to the default; requested-locale lines overlaid on top.
            $lines = [];

            if ($locale !== $fallback) {
                $lines = $loader->load($fallback, $group);
            }

            $lines = array_replace_recursive($lines, $loader->load($locale, $group));

            if ($lines === []) {
                continue;
            }

            foreach (Arr::dot($lines) as $key => $value) {
                // Skip non-leaf artefacts (empty arrays); stringify scalar leaves.
                if (is_array($value)) {
                    continue;
                }

                $flat[$group.'.'.$key] = $value === null ? '' : (string) $value;
            }
        }

        ksort($flat);

        return $flat;
    }

    /**
     * The union of PHP translation-group names available for the requested and
     * the fallback locale, so groups that only exist for the default locale
     * still contribute their (fallback) values to a sparse locale like `ko`.
     *
     * @return array<int, string>
     */
    private static function groups(string $locale, string $fallback): array
    {
        $groups = [];

        foreach (array_unique([$locale, $fallback]) as $code) {
            foreach (glob(App::langPath($code).'/*.php') ?: [] as $file) {
                $groups[basename($file, '.php')] = true;
            }
        }

        return array_keys($groups);
    }
}
