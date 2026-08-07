<?php

declare(strict_types=1);

namespace App\Support\I18n;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Arr;
use Illuminate\Translation\FileLoader;

/**
 * Read-only catalogue of the BUNDLED file translations (lang/<locale>/*.php and
 * lang/<locale>.json). It reads straight from the framework FileLoader — never
 * the DB overlay — so the terminology editors and the i18n:import-master command
 * always see the untouched file baseline regardless of whether the dynamic_i18n
 * flag is on.
 *
 * Two audiences consume this:
 *   - The superadmin master editor / tenant override editor use it to (a) list
 *     the browsable groups + keys and (b) show the file value as the "falls back
 *     to English" placeholder under each editable cell.
 *   - i18n:import-master flattens each group into dot-keys to seed master rows.
 *
 * The JSON group ('*') is deliberately EXCLUDED from browse()/groups() — the
 * natural-language JSON layer is a later phase (see the P2c note in the
 * OverlayTranslationLoader). The import command still handles it explicitly.
 */
final class TranslationCatalog
{
    /** PHP translation group ('*' is the JSON bag, handled separately). */
    public const JSON_GROUP = '*';

    private static ?FileLoader $loader = null;

    /**
     * A FileLoader pinned to the application's lang path, independent of the
     * (possibly overlay-decorated) container translation.loader binding.
     */
    private static function loader(): FileLoader
    {
        if (self::$loader === null) {
            $loader = new FileLoader(new Filesystem, lang_path());
            $loader->addJsonPath(lang_path());
            self::$loader = $loader;
        }

        return self::$loader;
    }

    /**
     * The list of browsable PHP groups, derived from the reference locale's
     * lang/<locale>/*.php files (defaults to 'en'). Sorted alphabetically.
     *
     * @return array<int, string>
     */
    public static function groups(string $referenceLocale = 'en'): array
    {
        $dir = lang_path($referenceLocale);

        if (! is_dir($dir)) {
            return [];
        }

        $groups = [];
        foreach (glob($dir.'/*.php') ?: [] as $file) {
            $groups[] = pathinfo($file, PATHINFO_FILENAME);
        }

        sort($groups);

        return array_values(array_unique($groups));
    }

    /**
     * Flattened (dot-notation) file lines for one (locale, group). Nested arrays
     * are flattened with Arr::dot so the keys match how __('group.a.b') resolves.
     * Non-scalar leftovers are stringified defensively. Returns [] when the file
     * is absent (e.g. a group that only exists for the default locale).
     *
     * @return array<string, string>
     */
    public static function fileLines(string $locale, string $group): array
    {
        $lines = $group === self::JSON_GROUP
            ? self::loader()->load($locale, '*', '*')
            : self::loader()->load($locale, $group);

        if (! is_array($lines) || $lines === []) {
            return [];
        }

        $flat = $group === self::JSON_GROUP ? $lines : Arr::dot($lines);

        $result = [];
        foreach ($flat as $key => $value) {
            if (is_scalar($value) || $value === null) {
                $result[(string) $key] = (string) $value;
            }
        }

        return $result;
    }

    /**
     * The union of dot-keys present for a group across the given locales, so the
     * editor renders a row for every key that exists in ANY active locale's
     * file. Keys are returned in the reference locale's natural (file) order
     * first, then any extras appended.
     *
     * @param  array<int, string>  $locales
     * @return array<int, string>
     */
    public static function keysFor(string $group, array $locales, string $referenceLocale = 'en'): array
    {
        $ordered = array_keys(self::fileLines($referenceLocale, $group));
        $seen = array_fill_keys($ordered, true);

        foreach ($locales as $locale) {
            foreach (array_keys(self::fileLines($locale, $group)) as $key) {
                if (! isset($seen[$key])) {
                    $ordered[] = $key;
                    $seen[$key] = true;
                }
            }
        }

        return $ordered;
    }
}
