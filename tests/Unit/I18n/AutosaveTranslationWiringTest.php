<?php

namespace Tests\Unit\I18n;

use PHPUnit\Framework\TestCase;

/**
 * Guards the three-part wiring that gets autosave copy onto the screen in the
 * admin's own language.
 *
 * resources/js/admin-autosave.js deliberately hardcodes NO user-facing English:
 * it reads every string from a `data-autosave-i18n-*` attribute on
 * <main data-autosave-root> and only falls back to its DEFAULT_I18N constant
 * when an attribute is missing or blank. So a string reaches a Nepali admin
 * only if ALL THREE of these line up:
 *
 *   1. lang/en/js.php defines the key
 *   2. lang/ne/js.php defines the SAME key
 *   3. layouts/dashboard.blade.php emits the matching data-attribute
 *
 * Miss (2) and the fallback is silent: Laravel returns the English string for a
 * missing Nepali key, so a Nepali-first admin panel quietly starts speaking
 * English with nothing failing anywhere. Miss (3) and the JS default applies —
 * also English, also silent. Neither shows up in any other test, which is
 * exactly why this one exists.
 *
 * Deliberately a plain PHPUnit TestCase: it reads the files off disk, boots no
 * framework and touches no database, so it runs anywhere.
 */
class AutosaveTranslationWiringTest extends TestCase
{
    /** Locales that ship as PHP lang directories in this repo. */
    private const LOCALES = ['en', 'ne'];

    private function repoRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    /** @return array<string, string> */
    private function autosaveStrings(string $locale): array
    {
        $path = $this->repoRoot()."/lang/{$locale}/js.php";
        $this->assertFileExists($path, "Missing lang file for locale {$locale}.");

        $all = require $path;

        $this->assertArrayHasKey('autosave', $all, "lang/{$locale}/js.php has no `autosave` block.");

        return $all['autosave'];
    }

    private function dashboardLayout(): string
    {
        $path = $this->repoRoot().'/resources/views/layouts/dashboard.blade.php';
        $this->assertFileExists($path);

        return (string) file_get_contents($path);
    }

    /**
     * `save_failed` -> `data-autosave-i18n-save-failed`, matching the
     * snake_case -> kebab-case mapping the module's i18nFor() expects.
     */
    private function attributeFor(string $key): string
    {
        return 'data-autosave-i18n-'.str_replace('_', '-', $key);
    }

    public function test_every_locale_defines_exactly_the_same_autosave_keys(): void
    {
        $reference = array_keys($this->autosaveStrings(self::LOCALES[0]));
        sort($reference);

        $this->assertNotEmpty($reference, 'The autosave translation block is empty.');

        foreach (array_slice(self::LOCALES, 1) as $locale) {
            $keys = array_keys($this->autosaveStrings($locale));
            sort($keys);

            $this->assertSame(
                $reference,
                $keys,
                "lang/{$locale}/js.php `autosave` keys drifted from lang/".self::LOCALES[0]."/js.php. "
                .'A key present in English but missing here falls back to English SILENTLY, which is how a '
                .'Nepali-first admin panel ends up half-translated.'
            );
        }
    }

    public function test_no_autosave_string_is_blank_in_any_locale(): void
    {
        foreach (self::LOCALES as $locale) {
            foreach ($this->autosaveStrings($locale) as $key => $value) {
                $this->assertIsString($value, "js.autosave.{$key} must be a string in {$locale}.");
                $this->assertNotSame(
                    '',
                    trim($value),
                    "js.autosave.{$key} is blank in {$locale}; the module treats blank as absent and "
                    .'falls back to its English default.'
                );
            }
        }
    }

    /**
     * The Nepali strings must actually BE Nepali. An untranslated copy-paste of
     * the English is the most likely way this regresses, and it would satisfy
     * the key-parity test above while still showing English to the admin.
     */
    public function test_nepali_strings_are_not_left_as_english_copies(): void
    {
        $en = $this->autosaveStrings('en');
        $ne = $this->autosaveStrings('ne');

        foreach ($ne as $key => $value) {
            $this->assertNotSame(
                $en[$key],
                $value,
                "js.autosave.{$key} is identical in en and ne — it looks untranslated."
            );

            $this->assertMatchesRegularExpression(
                '/\p{Devanagari}/u',
                $value,
                "js.autosave.{$key} carries no Devanagari text, so it is not a Nepali translation."
            );
        }
    }

    /**
     * Placeholders are substituted in JavaScript, not by Laravel, so they must
     * survive translation verbatim in every locale.
     */
    public function test_placeholders_survive_translation(): void
    {
        $expected = [
            'message' => ':count',
            'skipped' => ':count',
            'save_failed' => ':status',
        ];

        foreach (self::LOCALES as $locale) {
            $strings = $this->autosaveStrings($locale);

            foreach ($expected as $key => $placeholder) {
                $this->assertStringContainsString(
                    $placeholder,
                    $strings[$key],
                    "js.autosave.{$key} lost its {$placeholder} placeholder in {$locale}; the JS "
                    .'substitutes it, so a translated string without it renders a sentence with a hole in it.'
                );
            }
        }
    }

    /**
     * The layout is the ONLY delivery path — a translated key that nothing emits
     * never reaches the browser.
     */
    public function test_dashboard_layout_emits_every_translated_key(): void
    {
        $layout = $this->dashboardLayout();

        foreach (array_keys($this->autosaveStrings('en')) as $key) {
            $attribute = $this->attributeFor($key);

            $this->assertStringContainsString(
                $attribute,
                $layout,
                "layouts/dashboard.blade.php never emits {$attribute}, so js.autosave.{$key} is translated "
                .'but undeliverable — the module falls back to its English default.'
            );

            $this->assertStringContainsString(
                "{$attribute}=\"{{ __('js.autosave.{$key}') }}\"",
                $layout,
                "{$attribute} must be wired to __('js.autosave.{$key}')."
            );
        }
    }

    /**
     * …and the reverse: an attribute emitted with no translation behind it
     * renders empty, which the module treats as absent.
     */
    public function test_layout_emits_no_autosave_attribute_without_a_translation(): void
    {
        preg_match_all('/data-autosave-i18n-([a-z-]+)=/', $this->dashboardLayout(), $matches);

        $this->assertNotEmpty($matches[1], 'Found no data-autosave-i18n-* attributes in the layout at all.');

        $translated = array_keys($this->autosaveStrings('en'));

        foreach (array_unique($matches[1]) as $suffix) {
            $key = str_replace('-', '_', $suffix);

            $this->assertContains(
                $key,
                $translated,
                "layouts/dashboard.blade.php emits data-autosave-i18n-{$suffix} but lang/en/js.php has no "
                ."`autosave.{$key}` key, so the attribute renders empty."
            );
        }
    }
}
