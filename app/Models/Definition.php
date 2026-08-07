<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection as BaseCollection;

/**
 * A single term in the medicine terminology glossary.
 *
 * Seeded from DIMS `terminology.json` by App\Services\Medicines\DefinitionImportService.
 * Surfaced publicly at /medicines/definitions.
 *
 * BILINGUAL — AND THE ONLY BILINGUAL THING IN THE CATALOG.
 * ------------------------------------------------------
 * The medicine catalog is English-only (spec §Locale). The GLOSSARY is the one
 * scoped exception: it is the page that teaches a pharmacist what the catalog's
 * words mean, and a Nepali reader cannot learn from an English definition. So
 * the four CONTENT columns are translatable via the repo's hybrid-JSON pattern
 * (App\Support\I18n\HasTranslatableJson — same as LegalCategory/LegalDocument):
 * each is one canonical JSON column `{"en": "...", "ne": "..."}` exposed as
 * STORED generated `_en`/`_ne`/`_ko` columns.
 *
 * `group`, `level` and `sort_order` stay scalar — they are structure, not prose.
 * Generics, brands and companies are NOT translatable. Do not widen this.
 *
 * NEPALI STARTS EMPTY, AND THAT MUST NOT SHOW.
 * -------------------------------------------
 * DIMS ships English only. Nobody has machine-translated the pharmacology into
 * Nepali and presented it to pharmacists as authoritative — NCDA supplies or
 * approves that text through the admin. Until they do, the `ne` key is simply
 * ABSENT. Every read therefore goes through localized*() below, which falls back
 * ne → default → en → first non-empty. A missing Nepali translation renders the
 * ENGLISH sentence; it never renders a blank cell, a key, or the string "null".
 * A glossary with empty cells is worse than a monolingual one.
 *
 * NOTE ON `name`: it is NOT unique — "Indication" exists in BOTH `other_words`
 * (the hierarchy concept) and `medical_details` (the medicine's own summary
 * line). The pair (`group`, `name_en`) is what identifies a term. See the
 * create_definitions_table migration for the full rationale.
 */
class Definition extends Model
{
    use HasTranslatableJson;

    /** The 5-level hierarchy: System → Subsystem → Therapeutic class → Generic → Brand. */
    public const GROUP_LADDER = 'ladder';

    /** Company, Indication, Pregnancy category. */
    public const GROUP_OTHER_WORDS = 'other_words';

    /** The clinical fields every generic carries (dose, side effect, …). */
    public const GROUP_MEDICAL_DETAILS = 'medical_details';

    /**
     * Groups in the order the source teaches them. The public page and the
     * (Wave 2) API both render in this order — it is a curriculum, not a set.
     */
    public const GROUPS = [
        self::GROUP_LADDER,
        self::GROUP_OTHER_WORDS,
        self::GROUP_MEDICAL_DETAILS,
    ];

    /**
     * The four translatable content bases. Each is a canonical JSON column with
     * generated `_en`/`_ne`/`_ko` read columns. The trait merges these names
     * into $fillable itself, so they are not repeated below.
     *
     * @var array<int, string>
     */
    protected array $translatable = ['name', 'explanation', 'example', 'example_explained'];

    /**
     * `name_en` and `explanation_en` are NOT NULL at the DB level (they were
     * NOT NULL before the hybrid swap and stayed that way). Declaring them here
     * makes a save that omits English throw a readable exception instead of a
     * MySQL 1048 raised far from the cause.
     *
     * Note what is NOT here: `_ne`. Nepali is optional by design.
     *
     * @var array<int, string>
     */
    protected array $translatableNotNull = ['name', 'explanation'];

    protected $fillable = [
        'group',
        'level',
        'name_en',
        'name_ne',
        'explanation_en',
        'explanation_ne',
        'example_en',
        'example_ne',
        'example_explained_en',
        'example_explained_ne',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'level' => 'integer',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    /**
     * Teaching order: `sort_order` within the group, `id` as a stable tiebreak.
     * For the ladder this reproduces level 1 → 5, which is the whole point of
     * the group — it teaches a hierarchy, so an unordered read is a wrong read.
     */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    public function scopeByGroup(Builder $query, string $group): Builder
    {
        return $query->where('group', $group);
    }

    /**
     * The terms a READER may see. `is_active` is the glossary's stand-in for
     * delete (the admin form offers no delete — a removed term orphans the
     * public page's inbound /medicines/definitions#term-N links), so this scope
     * is what makes "deactivate" mean anything at all.
     *
     * The admin table deliberately does NOT use it: an admin must be able to see,
     * edit and re-activate a term they have just hidden.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * THE READ SURFACE FOR EVERY CONTENT FIELD. Blade, the API and any report
     * must go through these four — never through `$term->name`, which is now the
     * raw JSON map and would render as "Array" (or, worse, leak
     * `{"en":"…"}` to a pharmacist).
     *
     * Each delegates to HasTranslatableJson::localized(), whose chain is
     * requested locale → registry default → `en` → first non-empty value. That
     * chain is the whole point of this feature: with `ne` absent (the state the
     * table ships in) a Nepali visitor reads the ENGLISH sentence, not a blank.
     * An EMPTY-STRING `ne` — what an admin leaves behind by saving a blank
     * textarea — falls back too; localized() treats '' as absent.
     *
     * $locale defaults to the active app locale, which is what the public page
     * wants; pass one explicitly for the (Wave 2) API's `?lang=` override.
     */
    public function localizedName(?string $locale = null): string
    {
        return $this->localized('name', $locale) ?? '';
    }

    public function localizedExplanation(?string $locale = null): string
    {
        return $this->localized('explanation', $locale) ?? '';
    }

    public function localizedExample(?string $locale = null): ?string
    {
        return $this->localized('example', $locale);
    }

    public function localizedExampleExplained(?string $locale = null): ?string
    {
        return $this->localized('example_explained', $locale);
    }

    /**
     * A translation that is only whitespace is not a translation — it is an empty
     * textarea. `trim()` strips ASCII whitespace ONLY, so a non-breaking space
     * (U+00A0, common from a Word/browser paste), an ideographic space (U+3000),
     * or a zero-width space (U+200B) survive it and would otherwise be stored and
     * read back as a "real" Nepali value — rendering a blank-looking heading while
     * every "not empty" check stayed green.
     *
     * This is the single emptiness test shared by the WRITE path
     * (DefinitionImportService::normalizeBlanks, which drops such a value to null)
     * and the READ-side badge (isTranslatedInto below), so the two can never
     * disagree about whether a field is translated.
     */
    public static function isBlankTranslation(?string $value): bool
    {
        return $value === null
            || preg_replace('/^[\s\x{00A0}\x{200B}\x{3000}]+$/u', '', $value) === '';
    }

    /**
     * Does this term have a real translation for `$locale` in every field the
     * source populated? Drives an admin "needs translation" badge in Wave 2, and
     * lets NCDA see at a glance how much of the glossary is still English-only.
     */
    public function isTranslatedInto(string $locale): bool
    {
        foreach ($this->translatableBases() as $base) {
            $english = $this->translations($base)['en'] ?? null;

            // A field English never filled (example_explained on a sparse term)
            // cannot be "missing" a translation.
            if (self::isBlankTranslation($english)) {
                continue;
            }

            // A whitespace-only value (incl. U+00A0 / U+200B / U+3000) is blank —
            // the badge must not claim the field is translated when it is not.
            if (self::isBlankTranslation($this->translations($base)[$locale] ?? null)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Every ACTIVE term, keyed by group, each group in teaching order.
     *
     * One query. Groups with no rows are present as empty collections, so a
     * caller never has to null-check.
     *
     * THE `active()` FILTER IS THE POINT, NOT A DETAIL. This is the public
     * glossary's read surface (MedicineDefinitionsController, and the Wave-3
     * API), and the admin form's only alternative to delete is deactivate. If
     * this returned every row, "deactivate" would be a button that writes a
     * column no reader ever consults — the setting would look applied in the
     * admin and change nothing on the page. That exact split-brain (a toggle
     * whose key nothing reads) is what §5.1 of the Waves 1–2 spec exists to
     * clean up; do not reintroduce it here.
     *
     * An admin surface that needs the hidden terms too must query the model
     * directly rather than widen this.
     *
     * @return BaseCollection<string, Collection<int, self>>
     */
    public static function grouped(): BaseCollection
    {
        $byGroup = static::query()->active()->ordered()->get()->groupBy('group');

        return collect(self::GROUPS)->mapWithKeys(
            fn (string $group): array => [$group => $byGroup->get($group, new Collection)],
        );
    }
}
