<?php

namespace App\Support\Medicines;

/**
 * Reads the DIMS terminology source that ships with the repo at
 * `database/seeders/data/dims/terminology.json`.
 *
 * WHY THIS CLASS EXISTS
 * ---------------------
 * `terminology.json` is NOT a flat dictionary. It is a grouped teaching
 * document with two kinds of content:
 *
 *   TERMS (16) — the ladder (5, ordered), other important words (3), and the
 *                medical details each medicine carries (8). These become
 *                `definitions` rows via DefinitionImportService.
 *
 *   PROSE      — an intro ("about this guide"), a one-sentence lead-in for the
 *                ladder, a note on the medical-details group, and a closing
 *                section that chains every term together. The `definitions`
 *                schema has nowhere to put these (its `group` enum only admits
 *                the three term groups), so if this class did not surface them
 *                they would simply be LOST — and they are the part that makes
 *                the page read like a guide instead of a table.
 *
 * Both consumers therefore read from here, and there is exactly one parse of
 * the file per process.
 */
class TerminologySource
{
    /** @var array<string, mixed>|null Memoized parse of the JSON file. */
    private static ?array $cache = null;

    /**
     * Where the shipped source lives. Under `database/seeders/data/` so the
     * import can run on production (the repo-root `dims-data/` export is a
     * working copy and is not deployed).
     */
    public static function path(): string
    {
        return database_path('seeders/data/dims/terminology.json');
    }

    /**
     * The raw decoded document, or [] when the file is missing or unreadable.
     *
     * Deliberately non-throwing: the PUBLIC PAGE calls prose() on every request
     * and must degrade to "terms without prose" rather than 500 if the data file
     * ever fails to deploy. The IMPORTER is the surface that fails loudly — see
     * DefinitionImportService::import().
     *
     * @return array<string, mixed>
     */
    public static function raw(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        $path = self::path();

        if (! is_file($path) || ! is_readable($path)) {
            return self::$cache = [];
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        return self::$cache = is_array($decoded) ? $decoded : [];
    }

    /**
     * The 16 terms, flattened into rows ready for `definitions`.
     *
     * Ladder rows keep `level` 1..5 and are emitted in source order — the ladder
     * IS the hierarchy, so re-ordering it destroys its meaning. The other two
     * groups get `level` = null and keep their source order too.
     *
     * @return array<int, array{group: string, level: int|null, name: string, explanation: string, example: string|null, example_explained: string|null, sort_order: int}>
     */
    public static function terms(): array
    {
        $raw = self::raw();
        $rows = [];

        // 1. The ladder — ordered 1 → 5. Source carries an explicit `level`;
        //    trust it over the array index so a re-ordered file cannot silently
        //    renumber the hierarchy.
        $levels = $raw['the_ladder_from_top_to_bottom']['levels'] ?? [];
        foreach (is_array($levels) ? $levels : [] as $i => $term) {
            $rows[] = self::row(
                group: 'ladder',
                term: $term,
                sortOrder: $i,
                level: isset($term['level']) ? (int) $term['level'] : $i + 1,
            );
        }

        // 2. Other important words — Company, Indication, Pregnancy category.
        $other = $raw['other_important_words'] ?? [];
        foreach (is_array($other) ? $other : [] as $i => $term) {
            $rows[] = self::row(group: 'other_words', term: $term, sortOrder: $i);
        }

        // 3. The medical details each medicine carries.
        $details = $raw['the_medical_details_each_medicine_carries']['terms'] ?? [];
        foreach (is_array($details) ? $details : [] as $i => $term) {
            $rows[] = self::row(group: 'medical_details', term: $term, sortOrder: $i);
        }

        return array_values(array_filter($rows, fn (?array $r): bool => $r !== null));
    }

    /**
     * The prose blocks that have no column in `definitions`.
     *
     * Keys are always present (empty string / empty array when absent) so the
     * view can render without null-checking every branch.
     *
     * @return array{
     *     intro: array{explanation: string, example: string, example_explained: string},
     *     ladder_lead: string,
     *     medical_details_note: string,
     *     closing: array{explanation: string, example: string, example_explained: string}
     * }
     */
    public static function prose(): array
    {
        $raw = self::raw();

        return [
            'intro' => self::proseBlock($raw['about_this_guide'] ?? []),
            'ladder_lead' => (string) ($raw['the_ladder_from_top_to_bottom']['in_one_sentence'] ?? ''),
            'medical_details_note' => (string) ($raw['the_medical_details_each_medicine_carries']['note'] ?? ''),
            'closing' => self::proseBlock($raw['how_the_words_relate_to_each_other'] ?? []),
        ];
    }

    /** Drop the memoized parse. Tests that swap the data file must call this. */
    public static function flush(): void
    {
        self::$cache = null;
    }

    /**
     * Shape one term into a `definitions` row.
     *
     * NAME NORMALISATION — the one place the source is edited on the way in.
     * The medical-details entry is labelled "Indication (in the medicine's own
     * details)" in the JSON. The trailing parenthetical is a DISAMBIGUATOR that
     * only exists because the source is read as one flat document; on a grouped
     * page the group heading supplies that context far better than a parenthesis
     * in the term's title. Stripping it also restores the duplicate the schema
     * was designed around: "Indication" then appears exactly twice, once in
     * `other_words` and once in `medical_details`, with two different meanings —
     * which is precisely why `definitions.name` carries no unique index.
     *
     * @param  array<string, mixed>  $term
     * @return array{group: string, level: int|null, name: string, explanation: string, example: string|null, example_explained: string|null, sort_order: int}|null
     */
    private static function row(string $group, mixed $term, int $sortOrder, ?int $level = null): ?array
    {
        if (! is_array($term)) {
            return null;
        }

        $name = self::normaliseName((string) ($term['name'] ?? ''));

        if ($name === '') {
            return null;
        }

        return [
            'group' => $group,
            'level' => $level,
            'name' => $name,
            'explanation' => (string) ($term['explanation'] ?? ''),
            'example' => self::nullableText($term['example'] ?? null),
            'example_explained' => self::nullableText($term['example_explained'] ?? null),
            'sort_order' => $sortOrder,
        ];
    }

    /** Strip a trailing " (…)" qualifier — see row()'s docblock. */
    private static function normaliseName(string $name): string
    {
        return trim((string) preg_replace('/\s*\([^()]*\)\s*$/u', '', trim($name)));
    }

    private static function nullableText(mixed $value): ?string
    {
        $text = trim((string) ($value ?? ''));

        return $text === '' ? null : $text;
    }

    /**
     * @return array{explanation: string, example: string, example_explained: string}
     */
    private static function proseBlock(mixed $block): array
    {
        $block = is_array($block) ? $block : [];

        return [
            'explanation' => (string) ($block['explanation'] ?? ''),
            'example' => (string) ($block['example'] ?? ''),
            'example_explained' => (string) ($block['example_explained'] ?? ''),
        ];
    }
}
