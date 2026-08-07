<?php

namespace App\Services\Medicines;

use App\Models\Definition;
use App\Support\Medicines\TerminologySource;
use InvalidArgumentException;
use RuntimeException;

/**
 * Imports the DIMS terminology glossary into `definitions`, and is the single
 * write vector for the glossary's Nepali translations.
 *
 * Idempotent and re-runnable — safe on production, which is the contract the
 * whole DIMS import is held to (spec §4.3). Track A's `medicines:import-dims`
 * command should call import() for its `definitions` step rather than
 * re-implement it; it returns per-run counts for that command's report.
 *
 * IDEMPOTENCY KEY = (`group`, `name_en`), NOT the name alone.
 * "Indication" exists in both `other_words` and `medical_details` with two
 * different meanings. Keying on the name alone would make the second term upsert
 * OVER the first on every run — 15 rows instead of 16, silently, forever. The
 * pair is unique across all 16 terms; the DB carries no unique constraint on it
 * on purpose (see the create_definitions_table migration).
 *
 * ENGLISH IN, NEPALI PRESERVED.
 * ----------------------------
 * The source is English-only, so import() writes ONLY the `en` locale — through
 * the `{base}_en` suffix surface, which HasTranslatableJson routes into the JSON
 * base by MERGING (`$current['en'] = $value`), not replacing. Re-running the
 * import therefore refreshes the English text and LEAVES ANY NEPALI NCDA HAS
 * ENTERED INTACT.
 *
 * That is load-bearing, not incidental: this import runs on every deploy. Had it
 * written the raw JSON base instead (`fill(['name' => …])`), the next release
 * would silently erase every translation NCDA had typed, and the page would
 * quietly fall back to English with nothing in any log to say why.
 *
 * Nepali is never INVENTED here. DIMS ships none, and machine-translated
 * pharmacology handed to pharmacists as authoritative is not acceptable — the
 * Nepali comes from NCDA, through saveTranslations().
 */
class DefinitionImportService
{
    /**
     * The scalar (non-translatable) columns a source row carries. Everything
     * else on a term row is content, and is written to the `en` locale.
     */
    private const SCALAR_COLUMNS = ['group', 'level', 'sort_order'];

    /**
     * @return array{created: int, updated: int, total: int}
     */
    public function import(): array
    {
        $terms = TerminologySource::terms();

        if ($terms === []) {
            // Loud on the import path (unlike the public page, which degrades):
            // an empty glossary is never a legitimate outcome of a seed run, and
            // a silent no-op here would ship an empty page to production.
            throw new RuntimeException(sprintf(
                'No terminology terms found. Expected the DIMS source at %s.',
                TerminologySource::path(),
            ));
        }

        $created = 0;
        $updated = 0;

        foreach ($terms as $row) {
            // Match on the ENGLISH name. `name` is now the JSON base, so
            // `where('name', 'Company')` would compare the string against
            // `{"en": "Company"}`, match nothing, and re-create all 16 rows on
            // every run — 32, then 48. `name_en` is the generated column, and is
            // what the DB can actually compare.
            $definition = Definition::query()->firstOrNew([
                'group' => $row['group'],
                'name_en' => $row['name'],
            ]);

            $definition->exists ? $updated++ : $created++;

            $definition->fill($this->toEnglishAttributes($row))->save();
        }

        return [
            'created' => $created,
            'updated' => $updated,
            'total' => count($terms),
        ];
    }

    /**
     * THE WAVE-2 ADMIN ENTRY POINT — the `Generics → About` / `Brands → About`
     * sub-tabs save a term by calling exactly this. Pass a partial map; every
     * locale and base you do not name is preserved:
     *
     *     app(DefinitionImportService::class)->saveTranslations($definition, [
     *         'name'              => ['ne' => 'कम्पनी'],
     *         'explanation'       => ['en' => '…', 'ne' => '…'],
     *         'example'           => ['ne' => '…'],
     *         'example_explained' => ['ne' => '…'],
     *     ]);
     *
     * What the form can rely on:
     *   - A Nepali-only edit never touches English, and vice versa — the JSON
     *     base is merged, not overwritten.
     *   - Clearing Nepali (`['ne' => null]` or `['ne' => '']`) is legitimate: the
     *     page falls straight back to English. Clearing ENGLISH on `name` or
     *     `explanation` throws (they are NOT NULL) instead of corrupting the row.
     *   - An unknown base throws, so a typo'd form field ("explaination") fails
     *     loudly rather than saving nothing and looking like it worked.
     *
     * @param  array<string, array<string, string|null>>  $translations
     */
    public function saveTranslations(Definition $definition, array $translations): Definition
    {
        $bases = $definition->translatableBases();

        foreach ($translations as $base => $map) {
            if (! in_array($base, $bases, true)) {
                throw new InvalidArgumentException(sprintf(
                    '"%s" is not a translatable field on %s. Expected one of: %s.',
                    $base,
                    Definition::class,
                    implode(', ', $bases),
                ));
            }

            if (! is_array($map)) {
                throw new InvalidArgumentException(sprintf(
                    'Translations for "%s" must be a locale map, e.g. ["ne" => "…"]. Got %s.',
                    $base,
                    get_debug_type($map),
                ));
            }

            $definition->setTranslations($base, $this->normalizeBlanks($map));
        }

        $definition->save();

        // Pull the saved values into the in-memory generated columns, so a
        // Livewire form re-rendering immediately after save reads the new text
        // rather than the pre-save text — without a DB round trip.
        return $definition->refreshTranslatableSuffixes();
    }

    /**
     * A whitespace-only translation is not a translation — it is an empty
     * textarea that happened to contain whitespace. Collapse it to null so the key
     * is dropped from the JSON base and the reader falls back to English.
     *
     * This closes a gap the fallback chain does NOT cover on its own:
     * HasTranslatableJson::localized() skips a value that is exactly `''`, but
     * `'   '` is not `''` — it would be returned as a perfectly valid Nepali
     * translation, and the page would render a heading that LOOKS blank while
     * every test asserting "not empty" stayed green. Normalising here, at the one
     * place NCDA's text enters the system, is cheaper than teaching 85 other
     * models' trait about whitespace.
     *
     * The blank test is Definition::isBlankTranslation(), shared with the read-side
     * badge so the two agree, and — unlike `trim()`, which strips ASCII whitespace
     * only — it also catches the Unicode blanks a Word/browser paste smuggles in:
     * U+00A0 (non-breaking space), U+3000 (ideographic space), U+200B (zero-width
     * space). Without that, a pasted heading of "invisible" characters is stored as
     * a real Nepali translation and isTranslatedInto('ne') then LIES.
     *
     * Note it applies to `en` too: blanking a NOT NULL English field this way
     * throws at save (assertTranslatableNotNull), which is the correct, loud
     * outcome — far better than a row whose English is a space.
     *
     * @param  array<string, string|null>  $map
     * @return array<string, string|null>
     */
    private function normalizeBlanks(array $map): array
    {
        return array_map(
            static fn (mixed $value): mixed => is_string($value) && Definition::isBlankTranslation($value) ? null : $value,
            $map,
        );
    }

    /**
     * Map a TerminologySource row onto the model's write surface: `name` →
     * `name_en`, `explanation` → `explanation_en`, … while `group`, `level` and
     * `sort_order` pass through untouched.
     *
     * The suffixing belongs HERE, at the one place that writes. TerminologySource
     * speaks in bare field names because it parses an English-only document and
     * holds no opinion about locales — and Track A's importer consumes that same
     * contract, so it stays as it is.
     *
     * Writing the bare `name` would be a quiet disaster: it is the JSON base, so
     * the `array` cast would encode the string to the JSON scalar `"Company"`,
     * `JSON_EXTRACT(name, '$.en')` would then yield NULL, and the NOT NULL
     * generated column would reject the row.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function toEnglishAttributes(array $row): array
    {
        $attributes = [];

        foreach ($row as $column => $value) {
            $key = in_array($column, self::SCALAR_COLUMNS, true) ? $column : "{$column}_en";

            $attributes[$key] = $value;
        }

        return $attributes;
    }
}
