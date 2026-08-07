<?php

namespace Tests\Feature\Services\Medicines;

use App\Models\Company;
use App\Models\Generic;
use App\Models\Indication;
use App\Models\Medicine;
use App\Models\PregnancyCategory;
use App\Models\Systemic;
use App\Models\Therapeutic;
use App\Services\Medicines\Imports\DimsImporter;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * The fixtures in tests/Fixtures/dims mirror the shapes that actually bite in the
 * real 1,853-row payload: a 3-level system tree, two therapeutic classes sharing
 * one name, a generic with several classes, a generic with none, a dangling
 * pregnancy_id, pregnancy_id "0" (which is a real grade, not a null), and one
 * generic name that appears twice.
 */
class DimsImporterTest extends TestCase
{
    use RefreshDatabase;

    private function fixtures(): string
    {
        return base_path('tests/Fixtures/dims');
    }

    private function import(bool $dryRun = false, bool $fresh = false, bool $forceClinical = false)
    {
        return app(DimsImporter::class)->run($this->fixtures(), $dryRun, $fresh, $forceClinical);
    }

    /** Counts every table the importer touches, so a re-run can be compared exactly. */
    private function snapshot(): array
    {
        return [
            'pregnancy_categories' => DB::table('pregnancy_categories')->count(),
            'systemics'            => DB::table('systemics')->count(),
            'therapeutics'         => DB::table('therapeutics')->count(),
            'indications'          => DB::table('indications')->count(),
            'generics'             => DB::table('generics')->count(),
            'generic_therapeutic'  => DB::table('generic_therapeutic')->count(),
            'generic_indication'   => DB::table('generic_indication')->count(),
            'companies'            => DB::table('companies')->count(),
        ];
    }

    // ------------------------------------------------------------ idempotency

    public function test_running_the_import_twice_produces_identical_counts_and_no_duplicates(): void
    {
        $this->import();
        $first = $this->snapshot();

        $report = $this->import();
        $second = $this->snapshot();

        $this->assertSame($first, $second, 'A second import must not change a single row count.');

        // And it must be a genuine no-op, not "created 5, deleted 5".
        foreach ($report->rows() as $row) {
            $this->assertSame(0, $row['created'], "Second run created {$row['created']} row(s) in {$row['table']}");
            $this->assertSame(0, $row['updated'], "Second run updated {$row['updated']} row(s) in {$row['table']}");
        }

        // Natural keys must still be unique after two passes.
        $this->assertSame(1, Generic::where('name', 'Furosemide')->count());
        $this->assertSame(1, Company::where('name', 'Acme Pharmaceuticals')->count());
        $this->assertSame(1, PregnancyCategory::where('code', 'A')->count());
    }

    public function test_a_third_run_is_still_a_no_op(): void
    {
        $this->import();
        $this->import();
        $before = $this->snapshot();

        $this->import();

        $this->assertSame($before, $this->snapshot());
    }

    // ------------------------------------------------------- the system tree

    public function test_the_recursive_system_tree_lands_with_correct_parents_at_three_levels(): void
    {
        $this->import();

        $this->assertSame(5, Systemic::count());

        $root = Systemic::where('name', 'Cardiovascular System')->firstOrFail();
        $this->assertNull($root->parent_id, 'A DIMS root system has no parent.');

        $level2 = Systemic::where('name', 'Antihypertensives')->firstOrFail();
        $this->assertSame($root->id, $level2->parent_id);

        $level3 = Systemic::where('name', 'Centrally Acting Agents')->firstOrFail();
        $this->assertSame($level2->id, $level3->parent_id, 'The third level must hang off the second, not the root.');

        // The tree is navigable in both directions.
        $this->assertTrue($root->children->pluck('name')->contains('Antihypertensives'));
        $this->assertSame('Antihypertensives', $level3->parent->name);
    }

    /**
     * Regression guard. DIMS ships indication pairs that differ ONLY in case —
     * "Rickets"/"rickets" (ids 480/415) and "Skin Grafting"/"Skin grafting". They
     * are distinct entries and must stay distinct rows. When the importer keyed
     * them case-insensitively, the two DIMS ids collapsed onto one row on the
     * SECOND run, which silently re-pointed generic->indication links and made the
     * import non-idempotent (it re-inserted 5 rows on every re-run against the
     * real dataset). Nothing smaller than this fixture catches it.
     */
    public function test_indications_differing_only_by_case_stay_distinct_and_stay_stable_across_runs(): void
    {
        $this->import();

        $rickets = Indication::whereIn('name', ['Rickets', 'rickets'])->get();
        $this->assertCount(2, $rickets, 'DIMS "Rickets" and "rickets" are different entries.');
        $this->assertCount(2, $rickets->pluck('slug')->unique());

        $generic = Generic::where('name', 'Magnesium Trisilicate')->firstOrFail();
        $linkedFirstRun = DB::table('generic_indication')
            ->where('generic_id', $generic->id)->orderBy('indication_id')->pluck('indication_id')->all();

        $this->assertCount(3, $linkedFirstRun);

        // The links must point at exactly the same rows after a re-import.
        $this->import();

        $linkedSecondRun = DB::table('generic_indication')
            ->where('generic_id', $generic->id)->orderBy('indication_id')->pluck('indication_id')->all();

        $this->assertSame($linkedFirstRun, $linkedSecondRun, 'A re-run must not re-point indication links.');
        $this->assertCount(2, Indication::whereIn('name', ['Rickets', 'rickets'])->get());
    }

    public function test_therapeutic_classes_sharing_a_name_land_as_distinct_rows(): void
    {
        $this->import();

        // "Antacids" exists under two different systems. Name is not unique, but
        // slug IS — so a naive slug would have collapsed these into one row.
        $antacids = Therapeutic::where('name', 'Antacids')->get();

        $this->assertCount(2, $antacids, 'Both "Antacids" classes must survive.');
        $this->assertCount(2, $antacids->pluck('slug')->unique(), 'Their slugs must differ.');
        $this->assertCount(2, $antacids->pluck('systemic_id')->unique(), 'They belong to different systems.');
    }

    // --------------------------------------------------- generics and pivots

    public function test_a_generic_with_multiple_therapeutic_classes_gets_multiple_pivot_rows(): void
    {
        $this->import();

        $furosemide = Generic::where('name', 'Furosemide')->with('therapeutics')->firstOrFail();

        $this->assertCount(2, $furosemide->therapeutics, 'DIMS gave Furosemide 2 classes; both must be linked.');
        $this->assertEqualsCanonicalizing(
            ['Loop diuretics', 'Beta blockers'],
            $furosemide->therapeutics->pluck('name')->all(),
        );

        // Exactly one primary, and it is the first class DIMS listed.
        $primaries = $furosemide->therapeutics->filter(fn ($t) => $t->pivot->is_primary);
        $this->assertCount(1, $primaries);
        $this->assertSame('Loop diuretics', $primaries->first()->name);

        // And the single-model relation resolves to it.
        $this->assertSame('Loop diuretics', $furosemide->primaryTherapeutic->name);
    }

    public function test_a_generic_with_no_therapeutic_class_imports_fine(): void
    {
        $this->import();

        $orphan = Generic::where('name', 'Orphanol')->with('therapeutics')->firstOrFail();

        $this->assertCount(0, $orphan->therapeutics);
        $this->assertNull($orphan->primaryTherapeutic);
    }

    public function test_a_generic_with_an_unknown_pregnancy_id_imports_with_a_null_category_and_warns(): void
    {
        $report = $this->import();

        $orphan = Generic::where('name', 'Orphanol')->firstOrFail();

        $this->assertNull($orphan->pregnancy_category_id, 'A dangling pregnancy_id must not block the import.');
        $this->assertNull($orphan->pregnancyCategory);

        $this->assertNotEmpty(array_filter(
            $report->warnings(),
            fn (string $w) => str_contains($w, 'Orphanol') && str_contains($w, '99'),
        ), 'The dangling pregnancy_id must be reported, not swallowed.');
    }

    public function test_pregnancy_id_zero_is_a_real_grade_not_an_absence(): void
    {
        $this->import();

        $generic = Generic::where('name', 'Magnesium Trisilicate')->with('pregnancyCategory')->firstOrFail();

        $this->assertNotNull($generic->pregnancy_category_id, 'DIMS pregnancy_id "0" means "Not Classified", not NULL.');
        $this->assertSame('Not Classified', $generic->pregnancyCategory->code);
    }

    public function test_clinical_fields_map_onto_the_new_columns(): void
    {
        $this->import();

        $g = Generic::where('name', 'Furosemide')->firstOrFail();

        $this->assertSame('20-80 mg daily', $g->general_dose);
        $this->assertSame('40 mg od', $g->adult_dose);
        $this->assertSame('1 mg/kg', $g->child_dose);
        $this->assertSame('Avoid in anuria', $g->renal_dose);
        $this->assertSame('Aminoglycosides.', $g->interactions);
        $this->assertSame('Oedema, Hypertension.', $g->indication_text);
        $this->assertSame('Anuria.', $g->contra_indication_text);
        $this->assertSame('Loop diuretic.', $g->mode_of_action);
        $this->assertSame('Hypokalaemia.', $g->side_effects);
        $this->assertSame('Monitor electrolytes.', $g->precautions);
        $this->assertSame('Take in the morning.', $g->administration);
        $this->assertSame('A', $g->pregnancyCategory->code);
    }

    public function test_empty_dims_strings_become_null_not_empty_string(): void
    {
        $this->import();

        $orphan = Generic::where('name', 'Orphanol')->firstOrFail();

        $this->assertNull($orphan->interactions);
        $this->assertNull($orphan->adult_dose);
        $this->assertNull($orphan->contra_indication_text);
    }

    public function test_the_indication_pivot_is_typed_indication_and_matches_dims(): void
    {
        $this->import();

        $g = Generic::where('name', 'Furosemide')->with('indications')->firstOrFail();

        $this->assertCount(2, $g->indications);
        $this->assertEqualsCanonicalizing(['Hypertension', 'Oedema'], $g->indications->pluck('name')->all());

        // DIMS ships NO contra-indication id list — only prose. So every row the
        // importer writes is type=indication, and the prose lands in the column.
        foreach ($g->indications as $ind) {
            $this->assertSame('indication', $ind->pivot->type);
        }

        $this->assertSame(0, DB::table('generic_indication')->where('type', 'contra_indication')->count());
        $this->assertSame('Anuria.', $g->contra_indication_text);
    }

    public function test_a_generic_name_appearing_twice_in_dims_merges_into_one_row(): void
    {
        $report = $this->import();

        // generics.name is UNIQUE, so DIMS ids 4 and 5 ("Pyritinol") cannot both
        // exist. They merge, field-by-field, last-non-empty-wins.
        $this->assertSame(1, Generic::where('name', 'Pyritinol')->count());

        $p = Generic::where('name', 'Pyritinol')->with(['therapeutics', 'indications'])->firstOrFail();

        $this->assertSame('Gold, levamisole.', $p->interactions, 'Value only present on the first row survives.');
        $this->assertSame('Hypersensitivity.', $p->contra_indication_text, 'Value only present on the second row survives.');

        // Their class and indication lists union rather than overwrite.
        $this->assertCount(2, $p->therapeutics);
        $this->assertCount(2, $p->indications);

        $this->assertNotEmpty(array_filter(
            $report->warnings(),
            fn (string $w) => str_contains($w, 'Pyritinol') && str_contains($w, 'merged'),
        ), 'The merge must be reported, not silent.');
    }

    public function test_companies_are_imported_as_catalog_records_and_no_brands_are_created(): void
    {
        $this->import();

        $this->assertSame(2, Company::count());
        $this->assertNotNull(Company::where('name', 'Acme Pharmaceuticals')->first());

        // brands.json is explicitly NOT imported — brands come from members.
        $this->assertSame(0, Medicine::count());
    }

    public function test_counts_match_the_fixture(): void
    {
        $this->import();

        $this->assertSame([
            'pregnancy_categories' => 3,
            'systemics'            => 5,
            'therapeutics'         => 4,
            'indications'          => 5,   // incl. "Rickets" AND "rickets"
            'generics'             => 4,   // 5 DIMS rows, two of which merge
            'generic_therapeutic'  => 5,   // 2 + 0 + 1 + 2 (merged Pyritinol)
            'generic_indication'   => 7,   // 2 + 0 + 3 + 2
            'companies'            => 2,
        ], $this->snapshot());
    }

    // ------------------------------------------------------------- dry run

    public function test_dry_run_writes_nothing(): void
    {
        $before = $this->snapshot();

        $report = $this->import(dryRun: true);

        $this->assertSame($before, $this->snapshot(), 'A dry run must leave the database untouched.');

        // ...but it still reports what it would have done.
        $this->assertSame(4, $report->totalFor('generics'));
    }

    // -------------------------------------------------------------- --fresh

    public function test_fresh_refuses_to_run_when_a_brand_exists(): void
    {
        $this->import();

        $generic = Generic::where('name', 'Furosemide')->firstOrFail();
        $company = Company::where('name', 'Acme Pharmaceuticals')->firstOrFail();

        // Only the columns that are NOT NULL (name, company_id). form_id and
        // pack_size_id are deliberately omitted: Track C drops both columns along
        // with the medicine_forms/pack_sizes tables, and this guard is about
        // brands existing at all — not about how a brand is shaped.
        Medicine::query()->create([
            'name'       => 'Lasix 40mg',
            'slug'       => 'lasix-40mg',
            'strength'   => '40mg',
            'company_id' => $company->id,
            'generic_id' => $generic->id,
        ]);

        $before = $this->snapshot();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/--fresh refused/');

        try {
            $this->import(fresh: true);
        } finally {
            // The refusal must be total: nothing wiped, nothing half-imported.
            $this->assertSame($before, $this->snapshot());
            $this->assertSame(1, Medicine::count());
        }
    }

    public function test_fresh_rebuilds_the_catalog_when_no_brand_exists(): void
    {
        $this->import();

        // Something stale that DIMS does not know about.
        Indication::query()->create(['name' => 'Stale Condition', 'slug' => 'stale-condition']);
        $this->assertSame(6, Indication::count());

        $this->import(fresh: true);

        $this->assertSame(5, Indication::count(), '--fresh must clear the reference tables first.');
        $this->assertNull(Indication::where('name', 'Stale Condition')->first());
        $this->assertSame(4, Generic::count(), 'and then re-import cleanly.');
    }

    // ------------------------------------------------------- tenant context

    /**
     * On production artisan runs with DB_DATABASE=fewaoms_central. The catalog tables
     * exist ONLY in tenant-schema.sql — there is no central counterpart — so an
     * invocation that forgets tenant context lands on the central DB and dies partway
     * through on `SQLSTATE[42S02] ... Table 'fewaoms_central.pregnancy_categories'
     * doesn't exist`, which reads like a broken migration rather than a missing --tenant.
     *
     * The `central` test connection is the same shape: it carries database/migrations/
     * (tenants, domains, superadmins) and none of the tenant tables. So this is the real
     * production failure, reproduced.
     */
    public function test_the_importer_refuses_to_run_against_a_database_with_no_catalog(): void
    {
        $centralDatabase = config('database.connections.central.database');

        DB::setDefaultConnection('central');

        try {
            $this->import();

            $this->fail('The importer must refuse to run when the catalog tables are absent.');
        } catch (QueryException $e) {
            // QueryException extends RuntimeException, so it must be caught FIRST or the
            // assertions below would pass on the very bug they exist to catch.
            $this->fail(
                'The importer reached the database and died on a raw SQLSTATE instead of ' .
                'refusing up front: ' . $e->getMessage()
            );
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('pregnancy_categories', $e->getMessage(), 'name what is missing');
            $this->assertStringContainsString($centralDatabase, $e->getMessage(), 'name the database it was pointed at');
            $this->assertStringContainsString('--tenant', $e->getMessage(), 'tell the operator how to fix it');
        } finally {
            DB::setDefaultConnection('mysql');
        }
    }

    // -------------------------------------------------- curation must survive
    //
    // Spec §4.1.2: "re-running the importer on production cannot destroy curation — an
    // importer you are afraid to re-run is not idempotent in any useful sense."
    //
    // This is the single most important property in the module: the catalog is a
    // CLINICAL drug reference, and the importer is advertised as re-runnable on
    // production. A regression here would silently revert a pharmacist's correction on
    // the next routine import. Each admin edit the UI can make gets a test.

    public function test_an_admin_reassigned_primary_therapeutic_survives_a_re_import(): void
    {
        $this->import();

        $furosemide = Generic::where('name', 'Furosemide')->firstOrFail();
        $beta = Therapeutic::where('name', 'Beta blockers')->firstOrFail();

        // DIMS made the FIRST class it listed (Loop diuretics) primary. The admin
        // disagrees and moves the flag to Beta blockers.
        DB::table('generic_therapeutic')->where('generic_id', $furosemide->id)
            ->update(['is_primary' => false]);
        DB::table('generic_therapeutic')->where('generic_id', $furosemide->id)
            ->where('therapeutic_id', $beta->id)
            ->update(['is_primary' => true]);

        $this->import();

        $this->assertSame(
            'Beta blockers',
            $furosemide->fresh()->primaryTherapeutic->name,
            'A re-import must not drag the primary back to whatever DIMS listed first.',
        );

        $this->assertSame(
            1,
            DB::table('generic_therapeutic')->where('generic_id', $furosemide->id)->where('is_primary', true)->count(),
            'and must not end up with two primaries.',
        );
    }

    public function test_a_hand_added_therapeutic_link_survives_a_re_import(): void
    {
        $this->import();

        $furosemide = Generic::where('name', 'Furosemide')->firstOrFail();

        // A class DIMS never gave Furosemide — the admin added it.
        $antacid = Therapeutic::where('name', 'Antacids')->firstOrFail();

        DB::table('generic_therapeutic')->insert([
            'generic_id' => $furosemide->id, 'therapeutic_id' => $antacid->id,
            'is_primary' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertSame(3, DB::table('generic_therapeutic')->where('generic_id', $furosemide->id)->count());

        $this->import();

        $links = DB::table('generic_therapeutic')->where('generic_id', $furosemide->id)->pluck('therapeutic_id')->all();

        $this->assertCount(3, $links, 'The pivot is ADDITIVE — a re-import must never prune a link DIMS does not know about.');
        $this->assertContains($antacid->id, $links);
    }

    public function test_a_hand_curated_contra_indication_row_survives_a_re_import(): void
    {
        $this->import();

        $furosemide = Generic::where('name', 'Furosemide')->firstOrFail();

        // DIMS ships NO contra-indication ID list, only prose — so every contra_indication
        // pivot row in the DB is, by construction, admin curation.
        $rickets = Indication::where('name', 'Rickets')->firstOrFail();

        DB::table('generic_indication')->insert([
            'generic_id' => $furosemide->id, 'indication_id' => $rickets->id,
            'type' => 'contra_indication', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->import();

        $this->assertSame(
            1,
            DB::table('generic_indication')
                ->where('generic_id', $furosemide->id)
                ->where('indication_id', $rickets->id)
                ->where('type', 'contra_indication')
                ->count(),
            'A curated contra-indication must survive — the importer only ever writes type=indication.',
        );

        // …and the DIMS-owned indication links are still intact alongside it.
        $this->assertSame(
            2,
            DB::table('generic_indication')
                ->where('generic_id', $furosemide->id)->where('type', 'indication')->count(),
        );
    }

    /**
     * The gap the reviewer reproduced: `adult_dose` (and the six other columns
     * GenericForm exposes) were silently reverted to the DIMS text on a re-import, and
     * the report said nothing beyond "updated 1".
     *
     * A pharmacist correcting a dose because DIMS is wrong is the whole reason those
     * fields are editable. Reverting that silently is a patient-safety defect, so the
     * importer now KEEPS the edit and NAMES it.
     */
    public function test_an_admin_edited_clinical_column_survives_a_re_import_and_is_named(): void
    {
        $this->import();

        Generic::where('name', 'Furosemide')->firstOrFail()
            ->forceFill(['adult_dose' => 'ADMIN-EDITED DOSE'])->save();

        $report = $this->import();

        $this->assertSame(
            'ADMIN-EDITED DOSE',
            Generic::where('name', 'Furosemide')->firstOrFail()->adult_dose,
            'A re-import must not revert a curated clinical column.',
        );

        $this->assertSame(1, $report->preservedFor('generics'));

        $this->assertNotEmpty(array_filter(
            $report->warnings(),
            fn (string $w) => str_contains($w, 'Furosemide')
                && str_contains($w, 'adult_dose')
                && str_contains($w, '--force-clinical'),
        ), 'The skip must be NAMED — which generic, which column, and how to override it.');
    }

    public function test_every_column_the_admin_form_exposes_is_protected(): void
    {
        $this->import();

        $furosemide = Generic::where('name', 'Furosemide')->firstOrFail();

        $edits = [];

        foreach (DimsImporter::CURATED_COLUMNS as $column) {
            $edits[$column] = "CURATED {$column}";
        }

        $furosemide->forceFill($edits)->save();

        $report = $this->import();

        $fresh = $furosemide->fresh();

        foreach ($edits as $column => $expected) {
            $this->assertSame($expected, $fresh->{$column}, "{$column} is editable in GenericForm and must be preserved.");
        }

        $this->assertSame(count(DimsImporter::CURATED_COLUMNS), $report->preservedFor('generics'));
    }

    /**
     * The guard protects CURATION, not emptiness. An empty column carries no decision,
     * so DIMS must still be able to fill it — otherwise the importer could only ever
     * populate the catalog once and could never refresh it.
     */
    public function test_an_empty_curated_column_is_still_filled_from_dims(): void
    {
        $this->import();

        $furosemide = Generic::where('name', 'Furosemide')->firstOrFail();
        $this->assertSame('40 mg od', $furosemide->adult_dose);

        // Cleared, and whitespace-only — neither is a human's decision.
        $furosemide->forceFill(['adult_dose' => null, 'child_dose' => '   '])->save();

        $report = $this->import();

        $fresh = $furosemide->fresh();

        $this->assertSame('40 mg od', $fresh->adult_dose, 'A NULL column must still be filled from DIMS.');
        $this->assertSame('1 mg/kg', $fresh->child_dose, 'A whitespace-only column is not curation either.');
        $this->assertSame(0, $report->preservedFor('generics'));
    }

    /**
     * The escape hatch. When a genuinely newer DIMS export lands and you WANT it to win,
     * --force-clinical overwrites — but it still names every column it clobbered, so the
     * operator can see exactly what curation the run cost.
     */
    public function test_force_clinical_overwrites_the_admin_edit_and_names_every_overwrite(): void
    {
        $this->import();

        Generic::where('name', 'Furosemide')->firstOrFail()
            ->forceFill(['adult_dose' => 'ADMIN-EDITED DOSE'])->save();

        $report = $this->import(forceClinical: true);

        $this->assertSame(
            '40 mg od',
            Generic::where('name', 'Furosemide')->firstOrFail()->adult_dose,
            '--force-clinical must let DIMS win.',
        );

        $this->assertSame(1, $report->overwrittenFor('generics'));
        $this->assertSame(0, $report->preservedFor('generics'));

        $this->assertNotEmpty(array_filter(
            $report->warnings(),
            fn (string $w) => str_contains($w, 'Furosemide')
                && str_contains($w, 'adult_dose')
                && str_contains($w, 'OVERWROTE'),
        ), 'Even an intentional overwrite must be named, not silent.');
    }

    /**
     * All four curation surfaces at once, then a re-import — because in production they
     * do not arrive one at a time.
     */
    public function test_a_re_import_destroys_no_curation_at_all(): void
    {
        $this->import();

        $furosemide = Generic::where('name', 'Furosemide')->firstOrFail();
        $beta = Therapeutic::where('name', 'Beta blockers')->firstOrFail();
        $antacid = Therapeutic::where('name', 'Antacids')->firstOrFail();
        $rickets = Indication::where('name', 'Rickets')->firstOrFail();

        DB::table('generic_therapeutic')->where('generic_id', $furosemide->id)->update(['is_primary' => false]);
        DB::table('generic_therapeutic')->where('generic_id', $furosemide->id)
            ->where('therapeutic_id', $beta->id)->update(['is_primary' => true]);

        DB::table('generic_therapeutic')->insert([
            'generic_id' => $furosemide->id, 'therapeutic_id' => $antacid->id,
            'is_primary' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('generic_indication')->insert([
            'generic_id' => $furosemide->id, 'indication_id' => $rickets->id,
            'type' => 'contra_indication', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $furosemide->forceFill(['adult_dose' => 'ADMIN-EDITED DOSE'])->save();

        $this->import();
        $this->import();   // …and it stays true on the run after that, too.

        $fresh = $furosemide->fresh();

        $this->assertSame('Beta blockers', $fresh->primaryTherapeutic->name);
        $this->assertSame(3, DB::table('generic_therapeutic')->where('generic_id', $furosemide->id)->count());
        $this->assertSame(1, DB::table('generic_indication')
            ->where('generic_id', $furosemide->id)->where('type', 'contra_indication')->count());
        $this->assertSame('ADMIN-EDITED DOSE', $fresh->adult_dose);
    }
}
