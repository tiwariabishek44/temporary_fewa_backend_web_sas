<?php

namespace App\Support\I18n;

use App\Models\Language;

/**
 * LocalePicker — the array/raw-value counterpart to
 * {@see HasTranslatableJson::localized()}.
 *
 * Model reads should prefer the trait's `localized($base, $locale)`. Use this
 * helper only where a locale-dynamic value must be resolved WITHOUT a
 * trait-backed model in hand: repositories/resources that already hold a
 * per-locale map, or a generic object exposing `{base}_{locale}` suffix columns.
 *
 * The fallback chain is byte-identical to the trait's: requested locale →
 * registry default (`App\Models\Language::defaultCode()`) → `en` → first
 * non-empty value. This keeps en/ne output identical to the legacy
 * `$locale === 'ne' ? $x_ne : $x_en` ternaries while letting `ko` (and any
 * future active locale) resolve to its own value.
 */
class LocalePicker
{
    /**
     * Resolve the best value from a `['en' => .., 'ne' => .., 'ko' => ..]` map
     * for `$locale` (defaults to the current app locale), applying the shared
     * fallback chain. Empty strings and nulls are skipped. Returns null only
     * when the map carries no non-empty value.
     *
     * @param  array<string, mixed>  $byLocale
     */
    public static function pick(array $byLocale, ?string $locale = null): ?string
    {
        if ($byLocale === []) {
            return null;
        }

        $normalized = [];

        foreach ($byLocale as $key => $value) {
            $normalized[strtolower((string) $key)] = $value;
        }

        $locale = strtolower($locale ?? app()->getLocale());

        foreach (self::fallbackChain($locale) as $candidate) {
            if (isset($normalized[$candidate]) && $normalized[$candidate] !== null && $normalized[$candidate] !== '') {
                return (string) $normalized[$candidate];
            }
        }

        foreach ($normalized as $value) {
            if ($value !== null && $value !== '') {
                return (string) $value;
            }
        }

        return null;
    }

    /**
     * Resolve `{base}` on `$model` for `$locale`. Prefers the model's
     * trait-backed `localized()` accessor (full JSON, all locales); falls back
     * to reading the generated `{base}_en` / `{base}_ne` suffix columns for
     * plain objects that do not use HasTranslatableJson. Null-safe.
     */
    public static function fromModel(?object $model, string $base, ?string $locale = null): ?string
    {
        if ($model === null) {
            return null;
        }

        if (method_exists($model, 'localized')) {
            /** @var mixed $value */
            $value = $model->localized($base, $locale);

            return $value === null ? null : (string) $value;
        }

        return self::pick([
            'en' => $model->{$base.'_en'} ?? null,
            'ne' => $model->{$base.'_ne'} ?? null,
        ], $locale);
    }

    /**
     * Ordered, deduplicated, lowercased fallback chain for a requested locale:
     * requested → registry default → 'en'.
     *
     * @return array<int, string>
     */
    protected static function fallbackChain(string $locale): array
    {
        $default = null;

        try {
            $default = Language::defaultCode();
        } catch (\Throwable) {
            // Registry unavailable (e.g. central DB not migrated) — fall through.
        }

        return array_values(array_unique(array_filter([
            $locale,
            $default,
            'en',
        ])));
    }
}
