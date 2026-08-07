<?php

namespace App\Models;

use App\Support\I18n\LanguageRegistryMemo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Central language registry row. The single source of truth for which locales
 * the platform supports and which one is the default (ultimate fallback).
 *
 * Lives on the `central` connection so the registry is global and readable
 * from both central and tenant contexts.
 */
class Language extends Model
{
    protected $connection = 'central';

    protected $table = 'languages';

    protected $fillable = [
        'code',
        'name',
        'native_name',
        'is_active',
        'is_default',
        'sort',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_default' => 'boolean',
            'sort' => 'integer',
        ];
    }

    /** Only active languages, in display order. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('sort');
    }

    /**
     * Active language codes (lowercased, unique, in sort order).
     *
     * @return array<int, string>
     */
    public static function activeCodes(): array
    {
        return static::query()
            ->active()
            ->pluck('code')
            ->map(fn ($code) => strtolower((string) $code))
            ->unique()
            ->values()
            ->all();
    }

    /** Active languages as models, in display order. */
    public static function activeLanguages(): Collection
    {
        return static::query()->active()->get();
    }

    /**
     * Eloquent boot hook — keep the default memo honest for writes that go
     * through the model (`Language::create()`, `$language->save()`, `delete()`).
     *
     * NOTE this does NOT cover the query-builder writes
     * (`Language::query()->...->update(['is_default' => ...])`) used by
     * `LanguageRegistry::setDefault()` and `LanguageSeeder` — Eloquent fires no
     * model events for those. Both call `flushDefaultMemo()` explicitly. The memo
     * being request-scoped is the backstop: even a missed flush self-heals on the
     * next request rather than persisting.
     */
    protected static function booted(): void
    {
        static::saved(static fn () => static::flushDefaultMemo());
        static::deleted(static fn () => static::flushDefaultMemo());
    }

    /**
     * The platform default language row (exactly one is_default=true), or null
     * if the registry is empty/unseeded.
     *
     * Resolved at most once per request/job per tenancy scope — see
     * {@see \App\Support\I18n\LanguageRegistryMemo}. This used to be an uncached
     * query on every call, which turned every `localized()` read into an N+1.
     */
    public static function default(): ?self
    {
        return app(LanguageRegistryMemo::class)->default();
    }

    /**
     * Drop the memoized default. Call after any write that can move `is_default`
     * so the new default is visible within the writing request too.
     */
    public static function flushDefaultMemo(): void
    {
        app(LanguageRegistryMemo::class)->flush();
    }

    /** The default language code, lowercased; null if the registry is empty. */
    public static function defaultCode(): ?string
    {
        $default = static::default();

        return $default ? strtolower((string) $default->code) : null;
    }

    /**
     * Compact switcher-chip label for this language: the first two characters
     * of the endonym, uppercased. This reproduces the historical hardcoded
     * public chips exactly — English -> "EN", नेपाली -> "ने", 한국어 -> "한국" —
     * while staying registry-driven, so a newly activated locale (e.g. `ko`)
     * gets its own native label instead of inheriting another language's chip.
     *
     * Falls back to the uppercased code when the endonym is blank.
     */
    public function chipLabel(): string
    {
        $native = trim((string) $this->native_name);

        if ($native === '') {
            return strtoupper((string) $this->code);
        }

        return mb_strtoupper(mb_substr($native, 0, 2));
    }

    /**
     * Map of `code => compact chip label` for the given locale codes, preserving
     * the given order. Codes with a registry row use the endonym-derived
     * {@see chipLabel()}; codes without one (unseeded registry / flag-OFF
     * file-only app) fall back to the uppercased code so a switcher always
     * renders a sensible, unambiguous label. Registry access is guarded so a
     * missing central table degrades to code labels rather than throwing.
     *
     * @param  array<int, string>  $codes
     * @return array<string, string>
     */
    public static function chipLabelMap(array $codes): array
    {
        $labels = [];
        foreach ($codes as $code) {
            $labels[strtolower((string) $code)] = strtoupper((string) $code);
        }

        try {
            static::query()
                ->whereIn('code', array_keys($labels))
                ->get()
                ->each(function (self $language) use (&$labels) {
                    $labels[strtolower((string) $language->code)] = $language->chipLabel();
                });
        } catch (\Throwable) {
            // Registry unavailable (unseeded / no central table): keep the
            // code-based fallbacks already staged above.
        }

        return $labels;
    }
}
