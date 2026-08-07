<?php

namespace App\Services\Medicines\Imports;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Imports the DIMS Nepal clinical drug reference into the catalog.
 *
 * Scope is the REFERENCE layer only: pregnancy grades, the systemic tree,
 * therapeutic classes, indications, generics, and companies-as-catalog-records.
 * `brands.json` is deliberately NOT imported — brands are contributed by members.
 *
 * ── Idempotency (the property that matters most; this runs on production) ──
 *
 * Every table is upserted on a NATURAL key, never on the DIMS id, because DIMS
 * ids are not stable across exports and the tables already carry live rows with
 * their own auto-increment ids:
 *
 *   pregnancy_categories  code
 *   systemics             (name, parent_id)
 *   therapeutics          (name, systemic_id)   <- name alone is NOT unique: DIMS
 *                                                  reuses 17 class names across
 *                                                  different systems ("Antacids"
 *                                                  appears 4 times)
 *   indications           name
 *   generics              name                  (the column is UNIQUE in the DB)
 *   companies             name
 *
 * Slugs are unique-suffixed on collision, so the 18 colliding therapeutic slugs
 * and the 3 colliding indication slugs land as distinct rows rather than
 * silently overwriting one another.
 *
 * ── Re-running must not destroy curation ──
 *
 * This is the property the whole design turns on, and it has two halves.
 *
 * 1. The two PIVOTS are ADDITIVE, never pruning. They only ever insert links DIMS
 *    knows about that are missing; they never delete. `is_primary` is set from
 *    DIMS only when the generic has no primary yet, so an admin's chosen primary
 *    class survives. Hand-added pivot rows and hand-curated contra-indication rows
 *    are never touched.
 *
 * 2. The CURATED CLINICAL COLUMNS (self::CURATED_COLUMNS — exactly the seven the
 *    admin GenericForm exposes) are PRESERVED. If a generic already carries a
 *    non-empty value that differs from DIMS, the DIMS value is skipped and the
 *    divergence is named in the report. A pharmacist who corrects `adult_dose`
 *    because DIMS is wrong must not have that correction silently reverted by the
 *    next routine re-import — a wrong dose is a patient-safety defect, not a
 *    cosmetic one. `--force-clinical` overrides this when you deliberately want a
 *    fresh upstream export to win; it too names every column it overwrites.
 *
 *    The columns DIMS still owns outright (general_dose, interactions,
 *    indication_text, contra_indication_text, pregnancy_category_id) are not
 *    editable in the admin UI, so there is no curation there to protect — and
 *    leaving them writable is what keeps this an importer that can actually
 *    refresh the catalog rather than one that can only ever populate it once.
 *
 * ── Source-data facts the schema has to absorb ──
 *
 *   - 212 of 1,853 generics have NO therapeutic class; 291 have 2-5 of them.
 *   - `pregnancy_id` "0" is a real grade ("Not Classified"), not a null.
 *   - 2 generics point at pregnancy_id "24", which does not exist in
 *     pregnancy.json → imported with a NULL category and a warning.
 *   - "Pyritinol" appears twice under different DIMS ids. `generics.name` is
 *     UNIQUE, so the two rows MERGE, field-by-field, last-non-empty-wins.
 *   - DIMS ships no contra-indication ID list, only contra-indication PROSE.
 *     So every generic_indication row this importer writes is type=indication;
 *     the prose lands in generics.contra_indication_text.
 */
class DimsImporter
{
    private const FILES = [
        'pregnancy'   => 'pregnancy.json',
        'systems'     => 'systems.json',
        'therapeutic' => 'therapeutic.json',
        'indications' => 'indications.json',
        'generics'    => 'generics.json',
        'companies'   => 'companies.json',
    ];

    /**
     * The reference catalog lives ONLY in the tenant schema (tenant-schema.sql).
     * There is no central counterpart, so if these are missing we are pointed at
     * the wrong database — on production that is `fewaoms_central` — and every
     * write would die on a 42S02 halfway through. Refuse up front instead.
     */
    private const REQUIRED_TABLES = [
        'pregnancy_categories',
        'systemics',
        'therapeutics',
        'indications',
        'generics',
        'generic_therapeutic',
        'generic_indication',
        'companies',
    ];

    /**
     * The clinical columns an admin can edit (App\Livewire\Admin\Medicines\GenericForm).
     * A non-empty value here that differs from DIMS is treated as CURATION and is
     * preserved across re-imports unless --force-clinical is passed.
     */
    public const CURATED_COLUMNS = [
        'adult_dose',
        'child_dose',
        'renal_dose',
        'side_effects',
        'precautions',
        'administration',
        'mode_of_action',
    ];

    private bool $forceClinical = false;

    /** DIMS id => local pregnancy_categories.id */
    private array $pregnancyMap = [];

    /** DIMS id => local systemics.id */
    private array $systemicMap = [];

    /** DIMS id => local therapeutics.id */
    private array $therapeuticMap = [];

    /** DIMS id => local indications.id */
    private array $indicationMap = [];

    private DimsImportReport $report;

    private string $path;

    /**
     * Find the DIMS payload. `database/seeders/data/dims/` is the location that
     * ships in the repo and therefore the only one that exists on production;
     * the repo-root `dims-data/` fallbacks are a local-dev convenience for
     * before that copy lands.
     */
    public static function resolveDataPath(?string $override = null): ?string
    {
        $candidates = array_filter([
            $override,
            database_path('seeders/data/dims'),
            base_path('dims-data'),
            base_path('../dims-data'),      // main checkout lives in web/
            base_path('../../dims-data'),   // ...and a worktree in .worktrees/<name>/
        ]);

        foreach ($candidates as $candidate) {
            if (is_dir($candidate) && is_file(rtrim($candidate, '/') . '/generics.json')) {
                return realpath($candidate) ?: $candidate;
            }
        }

        return null;
    }

    public function run(
        string $path,
        bool $dryRun = false,
        bool $fresh = false,
        bool $forceClinical = false,
    ): DimsImportReport {
        $this->path = rtrim($path, '/');
        $this->report = new DimsImportReport;
        $this->forceClinical = $forceClinical;
        $this->pregnancyMap = $this->systemicMap = $this->therapeuticMap = $this->indicationMap = [];

        // Before anything touches the DB — including the transaction — prove we are
        // actually pointed at a tenant schema.
        $this->assertCatalogSchemaPresent();

        $data = [];
        foreach (self::FILES as $key => $file) {
            $data[$key] = $this->readJson($file);
        }

        DB::beginTransaction();

        try {
            if ($fresh) {
                $this->assertFreshIsSafe();
                $this->truncateReferenceTables();
            }

            $this->importPregnancy($data['pregnancy']);
            $this->importSystems($data['systems']);
            $this->importTherapeutics($data['therapeutic']);
            $this->importIndications($data['indications']);
            $this->importGenerics($data['generics']);
            $this->importCompanies($data['companies']);

            if ($dryRun) {
                DB::rollBack();
            } else {
                DB::commit();
            }
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        return $this->report;
    }

    // ---------------------------------------------------------------- guards

    /**
     * Fail loudly and immediately if the current connection has no catalog.
     *
     * `generics`, `pregnancy_categories` et al exist only in `tenant-schema.sql`.
     * Production runs artisan with `DB_DATABASE=fewaoms_central`, so a command that
     * forgets to initialize tenancy lands on the CENTRAL database, where none of
     * them exist. Without this guard the failure surfaces as a raw
     * `SQLSTATE[42S02] ... Table 'fewaoms_central.pregnancy_categories' doesn't
     * exist` from somewhere deep inside the first phase — which reads like a broken
     * migration rather than a missing --tenant.
     */
    private function assertCatalogSchemaPresent(): void
    {
        $missing = array_values(array_filter(
            self::REQUIRED_TABLES,
            fn (string $table) => ! Schema::hasTable($table),
        ));

        if ($missing === []) {
            return;
        }

        $database = DB::connection()->getDatabaseName();

        throw new RuntimeException(
            'The DIMS catalog does not exist on database `' . $database . '`: missing ' .
            implode(', ', $missing) . '. The catalog lives ONLY in the TENANT schema, ' .
            'never in the central one. Run this inside tenant context — ' .
            'php artisan medicines:import-dims --tenant=<slug>'
        );
    }

    // ---------------------------------------------------------------- phases

    private function importPregnancy(array $rows): void
    {
        $existing = DB::table('pregnancy_categories')->get()->keyBy('code');
        $sort = 0;

        foreach ($rows as $row) {
            $code = trim((string) ($row['code'] ?? ''));
            if ($code === '') {
                continue;
            }

            $attrs = [
                'note'       => $this->text($row['note'] ?? null),
                'sort_order' => $sort++,
            ];

            $current = $existing->get($code);

            if ($current === null) {
                $insert = $attrs + [
                    'code'       => $code,
                    'is_active'  => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
                $id = DB::table('pregnancy_categories')->insertGetId($insert);
                $this->report->created('pregnancy_categories');

                // Keep the snapshot live: a stale one lets the same natural key
                // insert twice within a single run.
                $existing->put($code, (object) ($insert + ['id' => $id]));
            } else {
                $id = $current->id;
                $this->applyUpdate('pregnancy_categories', $current, $attrs, 'pregnancy_categories');
            }

            // DIMS id (string, and "0" is a legitimate id) -> local id.
            $this->pregnancyMap[(string) $row['id']] = $id;
        }
    }

    /**
     * The systemic tree is nested up to 3 levels (19 roots -> 92 -> 17).
     * Natural key is (name, parent_id) so a re-run re-finds the same node.
     */
    private function importSystems(array $rows, ?int $parentId = null): void
    {
        $sort = 0;

        foreach ($rows as $row) {
            $name = trim((string) ($row['name'] ?? ''));
            if ($name === '') {
                continue;
            }

            $current = DB::table('systemics')
                ->where('name', $name)
                ->where(fn ($q) => $parentId === null ? $q->whereNull('parent_id') : $q->where('parent_id', $parentId))
                ->first();

            $attrs = ['sort_order' => $sort++];

            if ($current === null) {
                $id = DB::table('systemics')->insertGetId($attrs + [
                    'name'       => $name,
                    'slug'       => $this->uniqueSlug('systemics', $name, 'systemic'),
                    'parent_id'  => $parentId,
                    'is_active'  => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $this->report->created('systemics');
            } else {
                $id = $current->id;
                $this->applyUpdate('systemics', $current, $attrs, 'systemics');
            }

            $this->systemicMap[(string) $row['id']] = $id;

            if (! empty($row['subsystems']) && is_array($row['subsystems'])) {
                $this->importSystems($row['subsystems'], $id);
            }
        }
    }

    private function importTherapeutics(array $rows): void
    {
        // Natural key is (name, systemic_id) and it is compared EXACTLY — see the
        // note on importIndications() for why case-folding a natural key is a trap.
        $existing = DB::table('therapeutics')->get()
            ->keyBy(fn ($r) => $this->key([$r->name, $r->systemic_id]));

        $sort = 0;

        foreach ($rows as $row) {
            $name = trim((string) ($row['name'] ?? ''));
            $systemicId = $this->systemicMap[(string) ($row['system_id'] ?? '')] ?? null;

            if ($name === '' || $systemicId === null) {
                $this->report->warn("therapeutic '{$name}' (DIMS id {$row['id']}) has an unknown system_id — skipped");

                continue;
            }

            $attrs = ['sort_order' => $sort++];
            $key = $this->key([$name, $systemicId]);
            $current = $existing->get($key);

            if ($current === null) {
                $insert = $attrs + [
                    'name'        => $name,
                    // 18 DIMS class names collide on slug across systems; suffix them.
                    'slug'        => $this->uniqueSlug('therapeutics', $name, 'therapeutic'),
                    'systemic_id' => $systemicId,
                    'is_active'   => true,
                    'created_at'  => now(),
                    'updated_at'  => now(),
                ];
                $id = DB::table('therapeutics')->insertGetId($insert);
                $this->report->created('therapeutics');

                $existing->put($key, (object) ($insert + ['id' => $id]));
            } else {
                $id = $current->id;
                $this->applyUpdate('therapeutics', $current, $attrs, 'therapeutics');
            }

            $this->therapeuticMap[(string) $row['id']] = $id;
        }
    }

    /**
     * Indications are matched on their EXACT name, and the snapshot is kept live.
     *
     * Both of those are load-bearing, and the reason is a genuinely nasty bug this
     * importer used to have. DIMS ships pairs that differ ONLY in case —
     * "Rickets"/"rickets" (ids 480/415) and "Skin Grafting"/"Skin grafting"
     * (1993/1582). They are distinct entries and each gets its own row. But if the
     * lookup key is case-folded, then on the SECOND run both DIMS ids collapse onto
     * whichever row the keyBy() happened to keep, the generic->indication links get
     * re-pointed at it, and the import stops being idempotent (it re-inserted 5
     * generic_indication rows on every re-run). Case-fold a natural key only where
     * the target column is genuinely case-insensitive — `generics.name` is, because
     * it carries a UNIQUE index under MySQL's CI collation. `indications.name` is not.
     */
    private function importIndications(array $rows): void
    {
        $existing = DB::table('indications')->get()->keyBy(fn ($r) => $r->name);

        foreach ($rows as $row) {
            $name = trim((string) ($row['name'] ?? ''));
            if ($name === '') {
                continue;
            }

            $current = $existing->get($name);

            if ($current === null) {
                $insert = [
                    'name'       => $name,
                    'slug'       => $this->uniqueSlug('indications', $name, 'indication'),
                    'is_active'  => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
                $id = DB::table('indications')->insertGetId($insert);
                $this->report->created('indications');

                $existing->put($name, (object) ($insert + ['id' => $id]));
            } else {
                $id = $current->id;
                $this->report->unchanged('indications');
            }

            $this->indicationMap[(string) $row['id']] = $id;
        }
    }

    /**
     * Generics, plus both pivots. Name is the natural key AND is UNIQUE in the
     * DB, so the two DIMS rows both called "Pyritinol" merge into one generic:
     * their clinical fields combine last-non-empty-wins, their (empty) class and
     * indication lists union. Deterministic, so a re-run reports no change.
     */
    private function importGenerics(array $rows): void
    {
        /** @var array<string,array{attrs:array,therapeutics:array,indications:array,dims_ids:array}> */
        $merged = [];

        foreach ($rows as $row) {
            $name = trim((string) ($row['generic_name'] ?? ''));
            if ($name === '') {
                continue;
            }

            $clinical = $row['clinical'] ?? [];
            $dose = $clinical['dose'] ?? [];

            $attrs = [
                'adult_dose'             => $this->text($dose['adult'] ?? null),
                'child_dose'             => $this->text($dose['child'] ?? null),
                'renal_dose'             => $this->text($dose['renal'] ?? null),
                'general_dose'           => $this->text($dose['general'] ?? null),
                'side_effects'           => $this->text($clinical['side_effect'] ?? null),
                'precautions'            => $this->text($clinical['precaution'] ?? null),
                'administration'         => $this->text($clinical['administration'] ?? null),
                'mode_of_action'         => $this->text($clinical['mode_of_action'] ?? null),
                'interactions'           => $this->text($clinical['interaction'] ?? null),
                'indication_text'        => $this->text($clinical['indication'] ?? null),
                'contra_indication_text' => $this->text($clinical['contra_indication'] ?? null),
                'pregnancy_category_id'  => $this->resolvePregnancy($row),
            ];

            $key = Str::lower($name);

            if (! isset($merged[$key])) {
                $merged[$key] = [
                    'name'         => $name,
                    'attrs'        => $attrs,
                    'therapeutics' => [],
                    'indications'  => [],
                    'dims_ids'     => [],
                ];
            } else {
                // Duplicate name: keep whichever side actually has a value.
                foreach ($attrs as $col => $value) {
                    if ($value !== null) {
                        $merged[$key]['attrs'][$col] = $value;
                    }
                }
            }

            $merged[$key]['dims_ids'][] = $row['id'] ?? null;

            foreach (($row['therapeutic_ids'] ?? []) as $tid) {
                $local = $this->therapeuticMap[(string) $tid] ?? null;
                if ($local !== null && ! in_array($local, $merged[$key]['therapeutics'], true)) {
                    $merged[$key]['therapeutics'][] = $local;
                }
            }

            foreach (($row['indication_ids'] ?? []) as $iid) {
                $local = $this->indicationMap[(string) $iid] ?? null;
                if ($local !== null && ! in_array($local, $merged[$key]['indications'], true)) {
                    $merged[$key]['indications'][] = $local;
                }
            }
        }

        foreach ($merged as $entry) {
            $count = count($entry['dims_ids']);

            if ($count > 1) {
                $ids = implode(', ', $entry['dims_ids']);
                $this->report->warn("generic '{$entry['name']}' appears {$count}x in DIMS (ids {$ids}) — merged into a single row, last non-empty value wins (generics.name is UNIQUE)");
            }
        }

        // Query-builder reads bypass the SoftDeletes scope, which is what we want:
        // generics.name is UNIQUE, so a soft-deleted "Aspirin" still occupies the
        // name. Match it and update it in place rather than trying (and failing)
        // to insert a second one. A deliberately deleted generic stays deleted.
        $existing = DB::table('generics')->get()->keyBy(fn ($r) => Str::lower($r->name));

        foreach ($merged as $key => $entry) {
            $current = $existing->get($key);

            if ($current === null) {
                $genericId = DB::table('generics')->insertGetId($entry['attrs'] + [
                    'name'       => $entry['name'],
                    'slug'       => $this->uniqueSlug('generics', $entry['name'], 'generic'),
                    'is_active'  => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $this->report->created('generics');
            } else {
                $genericId = $current->id;
                $this->applyUpdate(
                    'generics',
                    $current,
                    $entry['attrs'],
                    'generics',
                    preserve: self::CURATED_COLUMNS,
                    label: $entry['name'],
                );
            }

            $this->syncTherapeutics($genericId, $entry['therapeutics']);
            $this->syncIndications($genericId, $entry['indications']);
        }
    }

    /**
     * Additive. Links DIMS knows about that are missing get inserted; nothing is
     * ever deleted. is_primary is only claimed when the generic has no primary
     * yet — so an admin's chosen primary class survives a re-import.
     */
    private function syncTherapeutics(int $genericId, array $therapeuticIds): void
    {
        if ($therapeuticIds === []) {
            return;
        }

        $existing = DB::table('generic_therapeutic')
            ->where('generic_id', $genericId)
            ->get();

        $have = $existing->pluck('therapeutic_id')->all();
        $hasPrimary = $existing->contains(fn ($r) => (bool) $r->is_primary);

        foreach ($therapeuticIds as $i => $therapeuticId) {
            if (in_array($therapeuticId, $have, true)) {
                $this->report->unchanged('generic_therapeutic');

                continue;
            }

            // First DIMS class becomes primary, but only if nothing already is.
            $primary = ! $hasPrimary && $i === 0;

            DB::table('generic_therapeutic')->insert([
                'generic_id'     => $genericId,
                'therapeutic_id' => $therapeuticId,
                'is_primary'     => $primary,
                'created_at'     => now(),
                'updated_at'     => now(),
            ]);

            if ($primary) {
                $hasPrimary = true;
            }

            $this->report->created('generic_therapeutic');
        }
    }

    /**
     * Additive, and only ever writes type=indication — DIMS ships no
     * contra-indication ID list, only prose (which lands in
     * generics.contra_indication_text). Admin-curated contra_indication pivot
     * rows are therefore never touched by the importer.
     */
    private function syncIndications(int $genericId, array $indicationIds): void
    {
        if ($indicationIds === []) {
            return;
        }

        $have = DB::table('generic_indication')
            ->where('generic_id', $genericId)
            ->where('type', 'indication')
            ->pluck('indication_id')
            ->all();

        foreach ($indicationIds as $indicationId) {
            if (in_array($indicationId, $have, true)) {
                $this->report->unchanged('generic_indication');

                continue;
            }

            DB::table('generic_indication')->insert([
                'generic_id'    => $genericId,
                'indication_id' => $indicationId,
                'type'          => 'indication',
                'created_at'    => now(),
                'updated_at'    => now(),
            ]);

            $this->report->created('generic_indication');
        }
    }

    /**
     * Companies land as CATALOG RECORDS only — a company row does not imply a
     * business, and no brand is created from DIMS.
     */
    private function importCompanies(array $rows): void
    {
        // Exact-name key + live snapshot, same reasoning as importIndications().
        $existing = DB::table('companies')->get()->keyBy(fn ($r) => $r->name);

        foreach ($rows as $row) {
            $name = trim((string) ($row['name'] ?? ''));
            if ($name === '') {
                continue;
            }

            if ($existing->has($name)) {
                $this->report->unchanged('companies');

                continue;
            }

            $insert = [
                'name'       => $name,
                'slug'       => $this->uniqueSlug('companies', $name, 'company'),
                'is_active'  => true,
                'created_at' => now(),
                'updated_at' => now(),
            ];
            $id = DB::table('companies')->insertGetId($insert);

            $existing->put($name, (object) ($insert + ['id' => $id]));

            $this->report->created('companies');
        }
    }

    // ---------------------------------------------------------------- --fresh

    /**
     * `--fresh` wipes the reference catalog. Brands (the `medicines` table)
     * hold restrictOnDelete FKs onto generics and companies, and member-
     * contributed brands are irreplaceable — so refuse outright if any brand
     * exists at all. That is a strict superset of the spec's "refuse if any
     * member-contributed brand exists" guard, and it also stops --fresh from
     * exploding on a foreign-key restriction.
     */
    private function assertFreshIsSafe(): void
    {
        if (! Schema::hasTable('medicines')) {
            return;
        }

        // Track C adds medicines.source; if it is already there, name the
        // member-contributed rows explicitly, because that is the case the
        // guard exists to prevent.
        if (Schema::hasColumn('medicines', 'source')) {
            $memberBrands = DB::table('medicines')->where('source', 'member')->count();

            if ($memberBrands > 0) {
                throw new RuntimeException(
                    "--fresh refused: {$memberBrands} member-contributed brand(s) exist. " .
                    'Member contributions are not reproducible from DIMS and would be destroyed.'
                );
            }
        }

        $brands = DB::table('medicines')->count();

        if ($brands > 0) {
            throw new RuntimeException(
                "--fresh refused: {$brands} brand(s) exist in `medicines` and reference the catalog " .
                '(generics/companies are restrictOnDelete). Remove the brands first, or re-run without --fresh.'
            );
        }
    }

    private function truncateReferenceTables(): void
    {
        // Child pivots first, then leaves, then the tables they point at.
        foreach ([
            'generic_indication',
            'generic_therapeutic',
            'generics',
            'therapeutics',
            'systemics',
            'indications',
            'pregnancy_categories',
            'companies',
        ] as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            // systemics.parent_id is a SELF-referencing restrictOnDelete FK, so a
            // single bulk DELETE blows up with a 1451: MySQL evaluates the
            // constraint row by row and hits a parent while its children are still
            // there. Flatten the tree first, then the delete is unconstrained.
            if ($table === 'systemics') {
                DB::table('systemics')->whereNotNull('parent_id')->update(['parent_id' => null]);
            }

            DB::table($table)->delete();
        }
    }

    // ---------------------------------------------------------------- helpers

    private function resolvePregnancy(array $row): ?int
    {
        $raw = $row['pregnancy_id'] ?? null;

        if ($raw === null || $raw === '') {
            return null;
        }

        // "0" is a real DIMS grade ("Not Classified"), not an absence — so it
        // must not be treated as empty.
        $id = $this->pregnancyMap[(string) $raw] ?? null;

        if ($id === null) {
            $this->report->warn(
                "generic '{$row['generic_name']}' references pregnancy_id '{$raw}', which is absent from pregnancy.json — imported with no pregnancy category"
            );
        }

        return $id;
    }

    /**
     * Update only if something actually differs, so a second run reports
     * "unchanged" rather than churning every row.
     *
     * `$preserve` names the columns that carry admin CURATION. For those, a
     * non-empty existing value that differs from DIMS is NOT overwritten — it is
     * kept and named in the report. `--force-clinical` flips that: DIMS wins, and
     * every overwrite is still named. Filling a NULL/empty curated column is
     * always allowed: there is no curation there to destroy.
     *
     * @param  array<int,string>  $preserve
     */
    private function applyUpdate(
        string $table,
        object $current,
        array $attrs,
        string $reportKey,
        array $preserve = [],
        ?string $label = null,
    ): void {
        $diff = [];

        foreach ($attrs as $column => $value) {
            $existing = $current->{$column} ?? null;

            // DB round-trips ints as strings on some drivers; compare loosely
            // but keep null distinct from ''/0.
            $same = ($existing === null && $value === null)
                || ($existing !== null && $value !== null && (string) $existing === (string) $value);

            if ($same) {
                continue;
            }

            if (in_array($column, $preserve, true) && $this->isCurated($existing)) {
                $name = $label ?? ('#' . $current->id);

                if (! $this->forceClinical) {
                    $this->report->preserved($reportKey);
                    $this->report->warn(
                        "generic '{$name}': kept the existing {$column} — it is non-empty and differs from DIMS. " .
                        'Re-run with --force-clinical to let DIMS overwrite it.'
                    );

                    continue;
                }

                $this->report->overwritten($reportKey);
                $this->report->warn(
                    "generic '{$name}': OVERWROTE a non-empty {$column} with the DIMS value (--force-clinical)."
                );
            }

            $diff[$column] = $value;
        }

        if ($diff === []) {
            $this->report->unchanged($reportKey);

            return;
        }

        DB::table($table)->where('id', $current->id)->update($diff + ['updated_at' => now()]);
        $this->report->updated($reportKey);
    }

    /**
     * A column counts as curated when it actually holds something. NULL and
     * whitespace-only are "not yet filled in", never "a human's decision".
     */
    private function isCurated(mixed $existing): bool
    {
        return $existing !== null && trim((string) $existing) !== '';
    }

    private function uniqueSlug(string $table, string $name, string $fallback): string
    {
        $base = Str::slug($name) ?: $fallback;
        $base = Str::limit($base, 240, '');
        $slug = $base;
        $i = 1;

        while (DB::table($table)->where('slug', $slug)->exists()) {
            $slug = $base . '-' . (++$i);
        }

        return $slug;
    }

    private function text(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /**
     * Composite natural key. EXACT, never case-folded — see importIndications().
     */
    private function key(array $parts): string
    {
        return implode('||', $parts);
    }

    private function readJson(string $file): array
    {
        $full = $this->path . '/' . $file;

        if (! is_file($full)) {
            throw new RuntimeException("DIMS file not found: {$full}");
        }

        $decoded = json_decode((string) file_get_contents($full), true);

        if (! is_array($decoded)) {
            throw new RuntimeException("DIMS file is not valid JSON: {$full}");
        }

        return $decoded;
    }
}
