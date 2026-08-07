<?php

declare(strict_types=1);

namespace App\Support\I18n;

use Illuminate\Contracts\Translation\Loader;
use Illuminate\Support\Arr;

/**
 * Decorates Laravel's translation loader (usually FileLoader) so DB-backed
 * terminology overrides overlay the bundled lang/*.php files.
 *
 * PARITY GUARANTEE: when the `dynamic_i18n` flag is OFF this class returns the
 * wrapped loader's output UNCHANGED and performs ZERO translation-table reads —
 * behaviour is byte-for-byte identical to plain file translations. Only when
 * the flag is ON does it merge the compiled (master + tenant) overlay on top.
 *
 * How the full fallback chain is realised:
 *   - Per-locale overlay here gives:  tenant(locale) → master(locale) → file(locale)
 *   - Laravel's own fallback_locale then chains the requested locale to the
 *     default locale, so a key missing in the requested locale resolves via
 *     tenant(default) → master(default) → file(default), and finally the key
 *     string itself. Net effect matches the documented fallback chain.
 */
final class OverlayTranslationLoader implements Loader
{
    public function __construct(private readonly Loader $inner) {}

    /**
     * @param  string  $locale
     * @param  string  $group
     * @param  string|null  $namespace
     * @return array<string, mixed>
     */
    public function load($locale, $group, $namespace = null)
    {
        $lines = $this->inner->load($locale, $group, $namespace);

        // Flag OFF → pure pass-through, no DB reads. This single guard is the
        // whole parity story.
        if (! TranslationOverlay::enabled()) {
            return $lines;
        }

        // Only the application's own translations (default namespace) are
        // overrideable. Vendor/package namespaced groups pass through untouched.
        if ($namespace !== null && $namespace !== '*') {
            return $lines;
        }

        $overlay = TranslationOverlay::overlayFor($locale, $group);

        if ($overlay === []) {
            return $lines;
        }

        // Expand flat dot-notation override keys into a nested array so a leaf
        // override (e.g. 'buttons.save') replaces just that leaf without
        // clobbering sibling keys under the same parent.
        //
        // TODO(P3 / JSON layer): two edge cases live here that only matter once
        // JSON-group (group='*') natural-language keys are overridden:
        //   1. `Arr::set` treats dots in the KEY as nesting. A JSON key that
        //      legitimately contains a dot (a whole sentence: "Save now. Really?")
        //      would be wrongly split into nested arrays. Group='*' overrides
        //      should be applied as flat literal keys, not dot-expanded.
        //   2. `array_replace_recursive` collides when one side is a scalar and
        //      the other an array for the same key (e.g. file has 'a' => 'x'
        //      but an override introduces 'a.b'), which can produce surprising
        //      merges. Guard/normalise before merging when P3 lands JSON paths.
        // For the current file-group ('common', 'auth', …) keys this is correct.
        $nested = [];
        foreach ($overlay as $key => $value) {
            Arr::set($nested, $key, $value);
        }

        return array_replace_recursive($lines, $nested);
    }

    public function addNamespace($namespace, $hint)
    {
        $this->inner->addNamespace($namespace, $hint);
    }

    public function addJsonPath($path)
    {
        $this->inner->addJsonPath($path);
    }

    /**
     * @return array<string, string>
     */
    public function namespaces()
    {
        return $this->inner->namespaces();
    }
}
