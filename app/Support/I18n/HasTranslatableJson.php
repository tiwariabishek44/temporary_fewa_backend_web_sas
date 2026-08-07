<?php

namespace App\Support\I18n;

use App\Models\Language;
use RuntimeException;

/**
 * HasTranslatableJson — the reference trait for Layer B (content data) of the
 * dynamic i18n system.
 *
 * ## Storage model (Hybrid — decision C, see docs/plan/p3-content-storage-decision.md)
 *
 * Each translatable field-base (e.g. `title`) is stored ONCE as a canonical
 * JSON column: `title = {"en": "...", "ne": "...", "ko": "..."}`.
 *
 * The historical `title_en` / `title_ne` suffix columns (plus a new `title_ko`)
 * still exist on the table, but they are **STORED generated columns** derived
 * from the JSON via `JSON_UNQUOTE(JSON_EXTRACT(title,'$.en'))`. This keeps the
 * entire existing read surface working untouched:
 *   - `$news->title_en` reads a real, indexed column (fast — no JSON parse);
 *   - the 21 API resources' `_en`/`_ne` keys keep emitting;
 *   - `where`/`orderBy` on `title_en` stays indexed;
 *   - 347 tests asserting `_en`/`_ne` stay green.
 *
 * Generated columns are **read-only at the DB level** — a direct SQL write to
 * `title_en` errors (MySQL 3105/1048). This trait absorbs that at the model
 * layer:
 *   - writes addressed to a suffix column (`title_en`, `title_ne`, `title_ko`)
 *     are transparently routed into the canonical JSON base;
 *   - generated suffix columns are stripped from every INSERT so a `replicate()`
 *     / hydrate-then-create path can never send them to the DB.
 *
 * Raw query-builder writes (`DB::table()->insert/update/upsert`,
 * `Model::insert()`, bulk `Model::where()->update([...])`, seeders, bulk
 * imports) BYPASS the model and thus this trait — they MUST write the JSON base
 * column directly (`json_encode([...])`), never a `_en/_ne/_ko` column. See the
 * fan-out recipe's "write vectors" checklist.
 *
 * ## Read contract (see FIX 1)
 * `$model->title_en` always reflects the current JSON:
 *   - before save, while the JSON base is dirty → derived from the (dirty) JSON,
 *     so in-request readers (slug regen, listeners, audit logs) never see the
 *     stale pre-mutation column value;
 *   - on a hydrated, clean model → the real generated column (indexed, fast);
 *   - after mutate+save on an existing instance → call
 *     `refreshTranslatableSuffixes()` (or `->fresh()`) to pull the new values
 *     into the in-memory generated columns without a DB round-trip.
 * This trait deliberately does NOT declare `getTitleEnAttribute()` accessors —
 * those would shadow the generated column on hydrated models.
 *
 * ## Contract for consuming models
 *   protected array $translatable = ['title', 'summary', 'body'];
 *   // bases whose required locale (en) is NOT NULL at the DB level:
 *   protected array $translatableNotNull = ['title'];
 *   // opt out of hiding the JSON bases from array/JSON serialization:
 *   // protected bool $exposeTranslatableJson = true;
 */
trait HasTranslatableJson
{
    /**
     * Locale codes that have a matching generated suffix column and are
     * therefore recognised by the suffix read/write router. These are the
     * "active" DB-materialised locales; the JSON column itself can hold any
     * number of locales without a code change (that is the whole point — adding
     * language #4/#5 needs no ALTER on the content table).
     *
     * @return array<int, string>
     */
    protected function translatableLocaleCodes(): array
    {
        return ['en', 'ne', 'ko'];
    }

    /**
     * The locale that must be present for a NOT NULL base (the generated `_en`
     * column is NOT NULL when the original suffix column was).
     */
    protected function translatableRequiredLocale(): string
    {
        return 'en';
    }

    /**
     * The translatable field-bases declared by the model. Defaults to empty so
     * the trait is inert if a model forgets to declare `$translatable`.
     *
     * @return array<int, string>
     */
    public function translatableBases(): array
    {
        return $this->translatable ?? [];
    }

    /**
     * Bases whose required-locale generated column is NOT NULL at the DB level.
     *
     * @return array<int, string>
     */
    public function translatableNotNullBases(): array
    {
        return $this->translatableNotNull ?? [];
    }

    /**
     * Eloquent boot hook — registers the save-time NOT NULL guard once per class.
     */
    public static function bootHasTranslatableJson(): void
    {
        static::saving(function ($model): void {
            $model->assertTranslatableNotNull();
        });
    }

    /**
     * Eloquent initialiser hook — runs once per model instance during boot.
     * Registers the JSON casts, mass-assignment, and (by default) hides the raw
     * JSON bases from array/JSON serialization so wholesale `toArray()` /
     * `JsonResource` spreads never leak the internal `{"en":...,"ne":...}` shape
     * (which would also break Flutter byte-parity).
     */
    public function initializeHasTranslatableJson(): void
    {
        $bases = $this->translatableBases();

        if ($bases === []) {
            return;
        }

        $this->mergeCasts(array_fill_keys($bases, 'array'));
        $this->mergeTranslatableBasesIntoMassAssignment($bases);

        if (! ($this->exposeTranslatableJson ?? false)) {
            $this->makeHidden($bases);
        }
    }

    /**
     * Make the JSON base columns mass-assignable WITHOUT changing the model's
     * mass-assignment mode (BUG 2).
     *
     * `mergeFillable()` unconditionally appends to `$fillable`. On a model that
     * uses `$guarded` (allow-list OFF — the common Laravel default `$guarded=[]`,
     * or `$guarded=['id']`), `$fillable` starts empty, so appending flips the
     * model into allow-list mode and **silently drops mass-assignment of every
     * other column** (`network_id`, `slug`, `key`, …) — `create()` would persist
     * only the JSON bases. So:
     *   - fillable-mode model (non-empty `$fillable`) → merge the bases in;
     *   - guarded-mode model → leave `$fillable` empty (the bases are already
     *     mass-assignable under guarded mode) and only ensure no base was
     *     explicitly guarded away, so writes stay guarded-consistent.
     *
     * @param  array<int, string>  $bases
     */
    protected function mergeTranslatableBasesIntoMassAssignment(array $bases): void
    {
        if ($this->getFillable() !== []) {
            $this->mergeFillable($bases);

            return;
        }

        // Guarded mode. `$guarded = ['*']` is a deliberate full lock — respect it.
        if ($this->getGuarded() === ['*']) {
            return;
        }

        // Ensure the JSON bases are writable if a model author guarded them.
        $guarded = array_values(array_diff($this->getGuarded(), $bases));

        if ($guarded !== $this->getGuarded()) {
            $this->guard($guarded);
        }
    }

    /**
     * Locale-aware read helper. Returns the value for `$locale` (defaults to the
     * current application locale), falling back to the registry default locale,
     * then `en`, then the first non-empty value present.
     */
    public function localized(string $base, ?string $locale = null): ?string
    {
        $translations = $this->translations($base);

        if ($translations === []) {
            return null;
        }

        $locale = strtolower($locale ?? app()->getLocale());

        foreach ($this->fallbackChain($locale) as $candidate) {
            if (isset($translations[$candidate]) && $translations[$candidate] !== null && $translations[$candidate] !== '') {
                return (string) $translations[$candidate];
            }
        }

        foreach ($translations as $value) {
            if ($value !== null && $value !== '') {
                return (string) $value;
            }
        }

        return null;
    }

    /**
     * The decoded translation map for a base, e.g. ['en' => .., 'ne' => ..].
     *
     * @return array<string, mixed>
     */
    public function translations(string $base): array
    {
        if (! in_array($base, $this->translatableBases(), true)) {
            return [];
        }

        $value = $this->getAttributeValue($base);

        return is_array($value) ? $value : [];
    }

    /**
     * Locale-aware write helper. Merges the given `['en'=>..,'ne'=>..,'ko'=>..]`
     * map into the canonical JSON base. Keys are lowercased; passing a partial
     * map preserves untouched locales.
     *
     * @param  array<string, mixed>  $map
     */
    public function setTranslations(string $base, array $map): static
    {
        if (! in_array($base, $this->translatableBases(), true)) {
            return $this;
        }

        $current = $this->translations($base);

        foreach ($map as $locale => $value) {
            $current[strtolower((string) $locale)] = $value;
        }

        // Route through the base attribute so the array cast serialises it.
        $this->setAttribute($base, $current);

        return $this;
    }

    /**
     * Sync the in-memory generated suffix columns from the current JSON bases,
     * WITHOUT marking them dirty (so a subsequent save never tries to write the
     * read-only generated columns). Call after mutate+save on a hydrated model
     * to refresh `$model->title_en` reads without a DB round-trip. `->fresh()`
     * is the alternative (round-trips to the DB-computed value).
     */
    public function refreshTranslatableSuffixes(): static
    {
        $synced = [];

        foreach ($this->translatableBases() as $base) {
            $translations = $this->translations($base);

            foreach ($this->translatableLocaleCodes() as $locale) {
                $key = $base.'_'.$locale;
                $this->attributes[$key] = $translations[$locale] ?? null;
                $synced[] = $key;
            }
        }

        // Keep them clean: never part of getDirty() → never written to the DB.
        if ($synced !== []) {
            $this->syncOriginalAttributes($synced);
        }

        return $this;
    }

    /**
     * Guard: a base declared NOT NULL must carry a non-empty required-locale
     * value, or MySQL throws a cryptic 1048/3105 far from the cause. Throw a
     * clear exception at save time instead.
     */
    public function assertTranslatableNotNull(): void
    {
        $required = $this->translatableRequiredLocale();

        foreach ($this->translatableNotNullBases() as $base) {
            $value = $this->translations($base)[$required] ?? null;

            // Only a MISSING key is fatal. `JSON_EXTRACT` on an absent key yields
            // SQL NULL, which the generated NOT NULL column rejects with 1048 —
            // that is what this guard exists to pre-empt. An EMPTY STRING extracts
            // to '', which the column accepts, and which the pre-hybrid
            // `varchar NOT NULL` column accepted too. Rejecting '' here would
            // silently outlaw records that are legitimately labelled in `ne` only,
            // and would throw on saving rows that already exist in production.
            if ($value === null) {
                throw new RuntimeException(sprintf(
                    '%s::$%s is NOT NULL and requires a non-empty "%s" value '
                    .'(write %s = ["%s" => ...]). Got an empty translation map.',
                    static::class,
                    $base,
                    $required,
                    $base,
                    $required
                ));
            }
        }
    }

    /**
     * Ordered fallback chain for a requested locale: requested → registry
     * default → 'en'. Deduplicated, lowercased.
     *
     * @return array<int, string>
     */
    protected function fallbackChain(string $locale): array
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

    /**
     * Route suffix writes (`title_en`) into the JSON base, and let everything
     * else fall through to the normal Eloquent setter.
     */
    public function setAttribute($key, $value)
    {
        $suffix = $this->resolveTranslatableSuffix($key);

        if ($suffix !== null) {
            [$base, $locale] = $suffix;
            $current = $this->translations($base);
            $current[$locale] = $value;

            return parent::setAttribute($base, $this->normalizeTranslatableMap($current));
        }

        // Direct base-array assignment (`fill(['title' => ['en'=>..,'ne'=>..]])`,
        // `create(['title' => [...]])`) must also be normalised.
        if (is_string($key) && is_array($value) && in_array($key, $this->translatableBases(), true)) {
            return parent::setAttribute($key, $this->normalizeTranslatableMap($value));
        }

        return parent::setAttribute($key, $value);
    }

    /**
     * Drop strict-`null` locale entries from a translation map before it is
     * stored. A PRESENT JSON null key (`{"ne": null}`) is a MySQL trap: the
     * generated column `JSON_UNQUOTE(JSON_EXTRACT(base,'$.ne'))` yields the
     * literal STRING `'null'`, not SQL NULL — which would break `_ne`/`_en`
     * byte-parity (e.g. an image-only banner rendering "null"). A MISSING key
     * correctly extracts to SQL NULL, so removing null entries restores the
     * pre-conversion NULL semantics. Empty strings are preserved verbatim
     * (they extract to `''`, matching legacy ''-storage byte-for-byte).
     *
     * @param  array<string, mixed>  $map
     * @return array<string, mixed>
     */
    protected function normalizeTranslatableMap(array $map): array
    {
        return array_filter($map, static fn ($value): bool => $value !== null);
    }

    /**
     * Suffix reads always reflect the current JSON:
     *   - while the JSON base is dirty (mutated, unsaved) → derive from JSON, so
     *     in-request readers (slug regen, listeners, audit logs) never see the
     *     stale pre-mutation column value;
     *   - when the generated column has not been hydrated (fresh model) → derive
     *     from JSON;
     *   - otherwise → the real, hydrated generated column (indexed, fast). This
     *     never shadows the DB column on a clean hydrated model.
     */
    public function getAttribute($key)
    {
        if (is_string($key) && ($suffix = $this->resolveTranslatableSuffix($key)) !== null) {
            [$base, $locale] = $suffix;

            if ($this->isDirty($base) || ! array_key_exists($key, $this->attributes)) {
                return $this->translations($base)[$locale] ?? null;
            }
        }

        return parent::getAttribute($key);
    }

    /**
     * Never send the read-only generated suffix columns to an INSERT. This makes
     * `replicate()`, hydrate-then-create, and `refreshTranslatableSuffixes()` on
     * an unsaved model all safe (they otherwise carry `title_en` in $attributes,
     * which MySQL rejects for a generated column).
     *
     * @return array<string, mixed>
     */
    protected function getAttributesForInsert()
    {
        return array_diff_key(parent::getAttributesForInsert(), array_flip($this->generatedSuffixColumns()));
    }

    /**
     * All generated suffix column names for this model: base × recognised locale.
     *
     * @return array<int, string>
     */
    protected function generatedSuffixColumns(): array
    {
        $columns = [];

        foreach ($this->translatableBases() as $base) {
            foreach ($this->translatableLocaleCodes() as $locale) {
                $columns[] = $base.'_'.$locale;
            }
        }

        return $columns;
    }

    /**
     * If `$key` is a recognised `{base}_{locale}` suffix column, return
     * [$base, $locale]; otherwise null.
     *
     * @return array{0: string, 1: string}|null
     */
    protected function resolveTranslatableSuffix(string $key): ?array
    {
        if (! str_contains($key, '_')) {
            return null;
        }

        foreach ($this->translatableBases() as $base) {
            $prefix = $base.'_';

            if (! str_starts_with($key, $prefix)) {
                continue;
            }

            $locale = strtolower(substr($key, strlen($prefix)));

            if (in_array($locale, $this->translatableLocaleCodes(), true)) {
                return [$base, $locale];
            }
        }

        return null;
    }
}
