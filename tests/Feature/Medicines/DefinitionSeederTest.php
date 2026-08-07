<?php

namespace Tests\Feature\Medicines;

use App\Models\Definition;
use App\Services\Medicines\DefinitionImportService;
use App\Support\Medicines\TerminologySource;
use Database\Seeders\MedicineDefinitionSeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * The DIMS terminology glossary → `definitions`.
 *
 * The two things that can silently go wrong here, and are therefore pinned:
 *
 *  1. THE DUPLICATE "Indication" GETS EATEN. The source defines "Indication"
 *     twice with two different meanings — once as the hierarchy concept
 *     (`other_words`) and once as the medicine's own summary line
 *     (`medical_details`). A unique index on `name`, or an idempotency key of
 *     `name` alone, collapses them to one row. Nothing errors; the glossary just
 *     quietly ships 15 terms instead of 16, minus one of its subtlest ideas.
 *
 *  2. THE LADDER LOSES ITS ORDER. `ladder` is a hierarchy (System → Subsystem →
 *     Therapeutic class → Generic → Brand). Read back unordered — or renumbered
 *     — it teaches the wrong thing while looking perfectly healthy.
 */
class DefinitionSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        TerminologySource::flush();
    }

    /**
     * NOTE: deliberately NOT named seed() — TestCase already ships a seed()
     * (InteractsWithDatabase). Shadowing it recurses forever.
     */
    private function seedDefinitions(): void
    {
        $this->seed(MedicineDefinitionSeeder::class);
    }

    // -------------------------------------------------------------------------
    // Shape of the import
    // -------------------------------------------------------------------------

    public function test_it_seeds_all_sixteen_terms_across_the_three_groups(): void
    {
        $this->seedDefinitions();

        $this->assertSame(16, Definition::query()->count(), 'The source defines 16 terms.');

        $this->assertSame(5, Definition::query()->byGroup(Definition::GROUP_LADDER)->count());
        $this->assertSame(3, Definition::query()->byGroup(Definition::GROUP_OTHER_WORDS)->count());
        $this->assertSame(8, Definition::query()->byGroup(Definition::GROUP_MEDICAL_DETAILS)->count());
    }

    public function test_every_term_carries_its_explanation_and_example(): void
    {
        $this->seedDefinitions();

        // The source gives all 16 terms an explanation, an example and a
        // walk-through. If the importer drops a field, the page renders a term
        // with a heading and nothing under it — and no error anywhere.
        $this->assertSame(
            0,
            Definition::query()->where('explanation_en', '')->count(),
            'No term may be seeded with an empty explanation.',
        );
        $this->assertSame(
            0,
            Definition::query()->whereNull('example_en')->count(),
            'Every term in the source has an example.',
        );
        $this->assertSame(
            0,
            Definition::query()->whereNull('example_explained_en')->count(),
            'Every term in the source has a walk-through of its example.',
        );
    }

    // -------------------------------------------------------------------------
    // 1. The duplicate "Indication" must SURVIVE
    // -------------------------------------------------------------------------

    public function test_the_duplicate_indication_term_survives_with_both_meanings(): void
    {
        $this->seedDefinitions();

        $indications = Definition::query()->where('name_en', 'Indication')->get();

        $this->assertCount(
            2,
            $indications,
            '"Indication" is defined TWICE in the source, by design. Both rows must exist — '
            .'a unique index on `name`, or an idempotency key of `name` alone, would eat one silently.',
        );

        // …and they must be the two DIFFERENT senses, not one row duplicated.
        $this->assertEqualsCanonicalizing(
            [Definition::GROUP_OTHER_WORDS, Definition::GROUP_MEDICAL_DETAILS],
            $indications->pluck('group')->all(),
            'The two "Indication" rows are the hierarchy concept and the medicine\'s own summary line.',
        );

        $this->assertNotSame(
            $indications[0]->explanation_en,
            $indications[1]->explanation_en,
            'The two senses of "Indication" carry different explanations — if they match, one overwrote the other.',
        );
    }

    public function test_the_medical_details_indication_keeps_its_own_meaning(): void
    {
        $this->seedDefinitions();

        $summaryLine = Definition::query()
            ->byGroup(Definition::GROUP_MEDICAL_DETAILS)
            ->where('name_en', 'Indication')
            ->firstOrFail();

        // The source labels this one "Indication (in the medicine's own details)".
        // The parenthetical is normalised away (the GROUP supplies that context on
        // the page) — but the meaning behind it must not be.
        $this->assertStringContainsString('short line', $summaryLine->explanation_en);
        $this->assertSame('For relief of asthma and seasonal allergy.', $summaryLine->example_en);

        $concept = Definition::query()
            ->byGroup(Definition::GROUP_OTHER_WORDS)
            ->where('name_en', 'Indication')
            ->firstOrFail();

        $this->assertStringContainsString('disease, symptom, or condition', $concept->explanation_en);
        $this->assertSame('Asthma.', $concept->example_en);
    }

    // -------------------------------------------------------------------------
    // 2. The ladder must stay ordered 1 → 5
    // -------------------------------------------------------------------------

    public function test_the_ladder_is_ordered_one_to_five_top_to_bottom(): void
    {
        $this->seedDefinitions();

        $ladder = Definition::query()
            ->byGroup(Definition::GROUP_LADDER)
            ->ordered()
            ->get();

        $this->assertSame(
            ['System', 'Subsystem', 'Therapeutic class', 'Generic', 'Brand'],
            $ladder->pluck('name_en')->all(),
            'The ladder teaches widest → most specific. Its order IS its meaning.',
        );

        $this->assertSame(
            [1, 2, 3, 4, 5],
            $ladder->pluck('level')->all(),
            'Ladder levels must be 1..5 in reading order.',
        );
    }

    public function test_only_the_ladder_carries_a_level(): void
    {
        $this->seedDefinitions();

        $this->assertSame(
            0,
            Definition::query()->whereNot('group', Definition::GROUP_LADDER)->whereNotNull('level')->count(),
            '`level` is the ladder\'s hierarchy depth. Nothing else has one.',
        );
    }

    public function test_grouped_returns_every_group_in_teaching_order(): void
    {
        $this->seedDefinitions();

        $grouped = Definition::grouped();

        $this->assertSame(Definition::GROUPS, $grouped->keys()->all());
        $this->assertSame('System', $grouped[Definition::GROUP_LADDER]->first()->name_en);
        $this->assertSame('Company', $grouped[Definition::GROUP_OTHER_WORDS]->first()->name_en);
    }

    // -------------------------------------------------------------------------
    // Idempotency — the import runs on production, repeatedly
    // -------------------------------------------------------------------------

    public function test_seeding_twice_does_not_duplicate_or_lose_a_single_row(): void
    {
        $this->seedDefinitions();

        $first = Definition::query()->orderBy('id')->get();
        $this->assertCount(16, $first);

        $this->seedDefinitions();

        $second = Definition::query()->orderBy('id')->get();

        $this->assertCount(16, $second, 'A second run must not add rows.');
        $this->assertSame(
            $first->pluck('id')->all(),
            $second->pluck('id')->all(),
            'A second run must UPDATE the same rows in place, not delete-and-recreate them '
            .'(ids are what a future admin UI and the API will reference).',
        );

        // And the duplicate is still a duplicate after the second pass — this is
        // the exact run where a `name`-keyed upsert would collapse it.
        $this->assertSame(2, Definition::query()->where('name_en', 'Indication')->count());
    }

    public function test_import_reports_created_then_updated_counts(): void
    {
        $service = app(DefinitionImportService::class);

        $first = $service->import();
        $this->assertSame(['created' => 16, 'updated' => 0, 'total' => 16], $first);

        $second = $service->import();
        $this->assertSame(['created' => 0, 'updated' => 16, 'total' => 16], $second);
    }

    public function test_import_repairs_a_hand_edited_row(): void
    {
        $this->seedDefinitions();

        $brand = Definition::query()->byGroup(Definition::GROUP_LADDER)->where('name_en', 'Brand')->firstOrFail();
        $brand->update(['explanation_en' => 'tampered', 'level' => 99]);

        $this->seedDefinitions();

        $brand->refresh();
        $this->assertNotSame('tampered', $brand->explanation_en, 'Re-running the import restores the source text.');
        $this->assertSame(5, $brand->level);
    }

    // -------------------------------------------------------------------------
    // The prose blocks (no column in `definitions` — read from the source)
    // -------------------------------------------------------------------------

    public function test_the_source_prose_blocks_are_available_to_the_page(): void
    {
        $prose = TerminologySource::prose();

        $this->assertStringContainsString('plain language', $prose['intro']['explanation']);
        $this->assertSame('Generic and Brand.', $prose['intro']['example']);
        $this->assertStringContainsString('widest grouping to the most specific', $prose['ladder_lead']);
        $this->assertStringContainsString('Every generic medicine records', $prose['medical_details_note']);
        $this->assertStringContainsString('connect into one chain', $prose['closing']['explanation']);
    }
}
