<?php

namespace Tests\Feature\Medicines;

use App\Models\AppSetting;
use App\Models\Definition;
use App\Services\Medicines\DefinitionImportService;
use App\Support\Medicines\TerminologySource;
use App\Support\Settings\Settings;
use Database\Seeders\MedicineDefinitionSeeder;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\InitializesNcdaTenant;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * THE GLOSSARY IS BILINGUAL. THE NEPALI IS EMPTY. BOTH MUST BE TRUE AT ONCE.
 *
 * The catalog is English-only; the glossary is the one scoped exception, because
 * it is the page that teaches a pharmacist what the catalog's words MEAN, and a
 * Nepali reader cannot learn from an English definition.
 *
 * But DIMS ships English only, and nobody is going to machine-translate
 * pharmacology and present it to pharmacists as authoritative. So `ne` seeds
 * EMPTY and NCDA fills it in later. Which creates the failure this file exists to
 * prevent:
 *
 *      A BILINGUAL GLOSSARY THAT RENDERS BLANK IN NEPALI.
 *
 * Sixteen headings with nothing under them. Or worse — "null", or `{"en":"…"}`.
 * It would 200 in every smoke test, the module would look shipped, and the page
 * would be useless to exactly the reader it was widened for. An English glossary
 * is strictly better than an empty one.
 *
 * So the fallback (ne → default → en → first non-empty) is not a nicety here, it
 * is THE feature. It is asserted below at the model, through the import, and — the
 * one that actually matters — in the rendered HTML of the real page under
 * locale=ne with an empty `ne` column, which is the state this ships in.
 */
class DefinitionBilingualTest extends TestCase
{
    use InitializesNcdaTenant, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        TerminologySource::flush();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        Cache::flush();
        Settings::flushCache();

        $this->initializeNcdaTenant();

        // `medicines` is tenant-locked, so the page 404s without both the tenant
        // and this mirror flag. See PublicDefinitionsPageTest's docblock.
        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.medicines'],
            ['value_bool' => true, 'value_string' => null, 'value_int' => null, 'value_json' => null],
        );
        Settings::flushCache();
    }

    private function seedDefinitions(): void
    {
        $this->seed(MedicineDefinitionSeeder::class);
    }

    private function term(string $group, string $name): Definition
    {
        return Definition::query()->byGroup($group)->where('name_en', $name)->firstOrFail();
    }

    /** The glossary as a Nepali reader sees it. */
    private function getInNepali(): string
    {
        return $this->withCookie('fewaoms_locale', 'ne')
            ->get('/medicines/definitions')
            ->assertOk()
            ->getContent();
    }

    private function getInEnglish(): string
    {
        return $this->withCookie('fewaoms_locale', 'en')
            ->get('/medicines/definitions')
            ->assertOk()
            ->getContent();
    }

    // -------------------------------------------------------------------------
    // 1. What the seeder actually stores: English, and NOT invented Nepali
    // -------------------------------------------------------------------------

    public function test_the_seeder_stores_english_and_leaves_nepali_genuinely_empty(): void
    {
        $this->seedDefinitions();

        $this->assertSame(16, Definition::query()->count());

        // English: all there.
        $this->assertSame(0, Definition::query()->whereNull('name_en')->count());
        $this->assertSame(0, Definition::query()->where('explanation_en', '')->count());

        // Nepali: none of it. Not a translation, not a placeholder, not a copy of
        // the English (which would be indistinguishable from a real translation
        // to the admin, and would freeze the glossary as permanently untranslated
        // while LOOKING done).
        foreach (['name_ne', 'explanation_ne', 'example_ne', 'example_explained_ne'] as $column) {
            $this->assertSame(
                0,
                Definition::query()->whereNotNull($column)->count(),
                "`{$column}` must seed EMPTY — DIMS ships no Nepali, and nobody may invent pharmacology.",
            );
        }
    }

    public function test_the_canonical_json_holds_english_under_an_en_key(): void
    {
        $this->seedDefinitions();

        $company = $this->term(Definition::GROUP_OTHER_WORDS, 'Company');

        // The hybrid-JSON contract: one canonical JSON base, `_en`/`_ne` are
        // generated views onto it. If `name` were written as a bare string the
        // JSON would be the scalar "Company", JSON_EXTRACT('$.en') would be NULL,
        // and the NOT NULL generated column would have rejected the row.
        $this->assertSame(['en' => 'Company'], $company->translations('name'));
        $this->assertSame('Company', $company->name_en);
        $this->assertNull($company->name_ne);
    }

    // -------------------------------------------------------------------------
    // 2. THE FALLBACK — model level
    // -------------------------------------------------------------------------

    public function test_a_missing_nepali_translation_reads_back_as_english(): void
    {
        $this->seedDefinitions();

        $company = $this->term(Definition::GROUP_OTHER_WORDS, 'Company');

        app()->setLocale('ne');

        $this->assertSame('Company', $company->localizedName());
        $this->assertStringContainsString('the maker of a brand', $company->localizedExplanation());
        $this->assertNotSame('', $company->localizedExplanation(), 'A missing translation must never read back blank.');
        $this->assertSame('Magnus Pharma Pvt. Ltd.', $company->localizedExample());
    }

    public function test_an_empty_string_nepali_falls_back_too(): void
    {
        $this->seedDefinitions();

        $company = $this->term(Definition::GROUP_OTHER_WORDS, 'Company');

        // What an admin leaves behind by opening the Nepali tab, touching a
        // textarea, and saving it blank. An `=== null` check would miss this and
        // the page would render an empty heading.
        app(DefinitionImportService::class)->saveTranslations($company, [
            'name' => ['ne' => ''],
            // …and the nastier one: a SPACE. The trait's fallback skips a value
            // that is exactly '', but '   ' is not '' — it would be served as a
            // genuine Nepali translation and render a heading that only LOOKS
            // blank. DefinitionImportService::normalizeBlanks() collapses it.
            'explanation' => ['ne' => '   '],
        ]);

        app()->setLocale('ne');

        $company = $company->fresh();

        $this->assertSame('Company', $company->localizedName(), 'An EMPTY Nepali string must fall back to English, not render blank.');
        $this->assertStringContainsString(
            'the maker of a brand',
            $company->localizedExplanation(),
            'A WHITESPACE-ONLY Nepali value must fall back to English too — it is an empty textarea, not a translation.',
        );

        // Both were stored as absent, not as blank strings.
        $this->assertNull($company->name_ne);
        $this->assertNull($company->explanation_ne);
    }

    public function test_nepali_is_returned_when_it_actually_exists(): void
    {
        $this->seedDefinitions();

        $company = $this->term(Definition::GROUP_OTHER_WORDS, 'Company');

        app(DefinitionImportService::class)->saveTranslations($company, [
            'name' => ['ne' => 'कम्पनी'],
            'explanation' => ['ne' => 'औषधि बनाउने संस्था।'],
        ]);

        app()->setLocale('ne');
        $this->assertSame('कम्पनी', $company->localizedName());
        $this->assertSame('औषधि बनाउने संस्था।', $company->localizedExplanation());

        // …and English is untouched by the Nepali write.
        app()->setLocale('en');
        $this->assertSame('Company', $company->localizedName());
        $this->assertStringContainsString('the maker of a brand', $company->localizedExplanation());
    }

    public function test_a_partially_translated_term_mixes_nepali_and_english_rather_than_blanking(): void
    {
        $this->seedDefinitions();

        $company = $this->term(Definition::GROUP_OTHER_WORDS, 'Company');

        // The realistic in-progress state: NCDA translates the heading, not yet
        // the example. The example must stay ENGLISH, not vanish.
        app(DefinitionImportService::class)->saveTranslations($company, [
            'name' => ['ne' => 'कम्पनी'],
        ]);

        app()->setLocale('ne');

        $this->assertSame('कम्पनी', $company->localizedName());
        $this->assertSame('Magnus Pharma Pvt. Ltd.', $company->localizedExample(), 'An untranslated field falls back per-FIELD, not per-row.');
    }

    public function test_is_translated_into_reports_progress_for_the_wave_two_admin_badge(): void
    {
        $this->seedDefinitions();

        $company = $this->term(Definition::GROUP_OTHER_WORDS, 'Company');

        $this->assertFalse($company->isTranslatedInto('ne'), 'Fresh from the seeder, nothing is translated.');

        app(DefinitionImportService::class)->saveTranslations($company, [
            'name' => ['ne' => 'कम्पनी'],
            'explanation' => ['ne' => 'औषधि बनाउने संस्था।'],
            'example' => ['ne' => 'म्याग्नस फार्मा प्रा. लि.'],
            'example_explained' => ['ne' => 'उत्पादक कम्पनी।'],
        ]);

        $this->assertTrue($company->fresh()->isTranslatedInto('ne'));
    }

    // -------------------------------------------------------------------------
    // 2b. WAVE-2 HARDENING — Unicode-whitespace-only values are NOT translations
    // -------------------------------------------------------------------------

    /**
     * A Nepali value that is only Unicode whitespace — a non-breaking space
     * (U+00A0, the classic Word/browser paste), an ideographic space (U+3000), or
     * a zero-width space (U+200B) — is an empty textarea, not a translation.
     * `trim()` strips ASCII whitespace ONLY, so these slipped past normalizeBlanks()
     * and were stored as a "real" Nepali value: a heading that renders blank while
     * every "not empty" assertion stayed green and isTranslatedInto() lied.
     *
     * normalizeBlanks() must now collapse them to null, and the reader must fall
     * back to English.
     */
    #[DataProvider('unicodeBlankProvider')]
    public function test_a_unicode_whitespace_only_nepali_value_is_dropped_on_save(string $blank, string $label): void
    {
        $this->seedDefinitions();

        $company = $this->term(Definition::GROUP_OTHER_WORDS, 'Company');

        app(DefinitionImportService::class)->saveTranslations($company, [
            'name' => ['ne' => $blank],
            'explanation' => ['ne' => $blank],
        ]);

        $company = $company->fresh();

        // Stored as ABSENT, not as a blank string.
        $this->assertNull($company->name_ne, "{$label} must not persist as a real Nepali name.");
        $this->assertNull($company->explanation_ne, "{$label} must not persist as a real Nepali explanation.");

        // The reader falls back to English rather than rendering blank.
        app()->setLocale('ne');
        $this->assertSame('Company', $company->localizedName());
        $this->assertStringContainsString('the maker of a brand', $company->localizedExplanation());

        // …and the badge tells the truth: still untranslated.
        $this->assertFalse(
            $company->isTranslatedInto('ne'),
            "{$label} is whitespace — the 'translated' badge must not claim otherwise.",
        );
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function unicodeBlankProvider(): array
    {
        return [
            'non-breaking space U+00A0' => ["\u{00A0}", 'U+00A0 (non-breaking space)'],
            'ideographic space U+3000' => ["\u{3000}", 'U+3000 (ideographic space)'],
            'zero-width space U+200B' => ["\u{200B}", 'U+200B (zero-width space)'],
            'mixed unicode + ascii' => [" \u{00A0}\u{200B}\u{3000}\t ", 'mixed Unicode + ASCII whitespace'],
        ];
    }

    /**
     * The read-side badge must apply the SAME blank test even for a value that did
     * NOT go through normalizeBlanks() — a bad import, a hand-edit, or a value
     * written straight to the JSON base. A fully-translated term with ONE field
     * holding only a non-breaking space is NOT fully translated, and the badge must
     * say so (mirrors the write-path fix so the two can never disagree).
     */
    public function test_is_translated_into_ignores_a_unicode_whitespace_value_written_directly(): void
    {
        $this->seedDefinitions();

        $company = $this->term(Definition::GROUP_OTHER_WORDS, 'Company');

        // Fully translate every field → the badge reports translated.
        app(DefinitionImportService::class)->saveTranslations($company, [
            'name' => ['ne' => 'कम्पनी'],
            'explanation' => ['ne' => 'औषधि बनाउने संस्था।'],
            'example' => ['ne' => 'म्याग्नस फार्मा प्रा. लि.'],
            'example_explained' => ['ne' => 'उत्पादक कम्पनी।'],
        ]);
        $this->assertTrue($company->fresh()->isTranslatedInto('ne'), 'sanity: fully translated');

        // Smuggle a non-breaking space into one field, bypassing normalizeBlanks()
        // (setTranslations merges into the JSON base directly, as a bad import would).
        $company = $company->fresh();
        $company->setTranslations('explanation', ['ne' => "\u{00A0}"]);
        $company->save();

        $this->assertFalse(
            $company->fresh()->isTranslatedInto('ne'),
            'A Unicode-whitespace-only value must not count toward the translated badge.',
        );
    }

    // -------------------------------------------------------------------------
    // 3. THE IMPORT MUST NOT EAT THE TRANSLATIONS
    //    (it re-runs on every deploy — this is the one that would hurt)
    // -------------------------------------------------------------------------

    public function test_reimporting_preserves_the_nepali_ncda_has_entered(): void
    {
        $this->seedDefinitions();

        $company = $this->term(Definition::GROUP_OTHER_WORDS, 'Company');

        app(DefinitionImportService::class)->saveTranslations($company, [
            'name' => ['ne' => 'कम्पनी'],
            'explanation' => ['ne' => 'औषधि बनाउने संस्था।'],
        ]);

        // The DIMS import runs again — a deploy, a re-seed, Track A's
        // `medicines:import-dims`. It refreshes English from the source.
        $this->seedDefinitions();

        $company = $company->fresh();

        $this->assertSame(
            'कम्पनी',
            $company->name_ne,
            'A re-import must NOT wipe the Nepali. It writes only the `en` locale, merging into the JSON base. '
            .'Writing the base directly (fill([\'name\' => …])) would erase months of NCDA translation on the '
            .'next deploy — silently, with the page falling back to English and nothing in any log to say why.',
        );
        $this->assertSame('औषधि बनाउने संस्था।', $company->explanation_ne);

        // And English is still refreshed from the source, which is the import's job.
        $this->assertSame('Company', $company->name_en);
        $this->assertSame(16, Definition::query()->count(), 'Still 16 rows — the (group, name_en) key still matches.');
    }

    public function test_reimport_repairs_tampered_english_without_touching_nepali(): void
    {
        $this->seedDefinitions();

        $brand = $this->term(Definition::GROUP_LADDER, 'Brand');

        app(DefinitionImportService::class)->saveTranslations($brand, [
            'explanation' => ['en' => 'tampered', 'ne' => 'ब्रान्डको व्याख्या।'],
        ]);

        $this->seedDefinitions();

        $brand = $brand->fresh();

        $this->assertNotSame('tampered', $brand->explanation_en, 'The import restores the English source text…');
        $this->assertSame('ब्रान्डको व्याख्या।', $brand->explanation_ne, '…and leaves the Nepali alone.');
    }

    public function test_the_duplicate_indication_still_survives_a_reimport_with_translations(): void
    {
        $this->seedDefinitions();

        // Translate only ONE of the two "Indication" rows. If the importer keyed
        // on the name alone, the second row would upsert over the first and take
        // this translation with it — or drop it.
        $concept = $this->term(Definition::GROUP_OTHER_WORDS, 'Indication');
        app(DefinitionImportService::class)->saveTranslations($concept, ['name' => ['ne' => 'संकेत']]);

        $this->seedDefinitions();

        $indications = Definition::query()->where('name_en', 'Indication')->orderBy('id')->get();

        $this->assertCount(2, $indications, 'Both senses of "Indication" survive a re-import.');
        $this->assertSame('संकेत', $this->term(Definition::GROUP_OTHER_WORDS, 'Indication')->name_ne);
        $this->assertNull(
            $this->term(Definition::GROUP_MEDICAL_DETAILS, 'Indication')->name_ne,
            'The other sense is a different row and must NOT have inherited the translation.',
        );
    }

    // -------------------------------------------------------------------------
    // 4. The Wave-2 admin write contract
    // -------------------------------------------------------------------------

    public function test_save_translations_rejects_an_unknown_field(): void
    {
        $this->seedDefinitions();

        $this->expectException(InvalidArgumentException::class);

        // A typo'd form field must fail LOUDLY. Silently saving nothing would
        // have the admin retyping a translation that never persists.
        app(DefinitionImportService::class)->saveTranslations(
            $this->term(Definition::GROUP_OTHER_WORDS, 'Company'),
            ['explaination' => ['ne' => 'टाइपो']],
        );
    }

    public function test_clearing_the_english_name_throws_rather_than_corrupting_the_row(): void
    {
        $this->seedDefinitions();

        $this->expectException(RuntimeException::class);

        // `name_en` is NOT NULL. Without the model's guard this would surface as a
        // raw MySQL 1048 from deep inside a save, far from the form that caused it.
        app(DefinitionImportService::class)->saveTranslations(
            $this->term(Definition::GROUP_OTHER_WORDS, 'Company'),
            ['name' => ['en' => null]],
        );
    }

    public function test_clearing_nepali_is_allowed_and_falls_back_to_english(): void
    {
        $this->seedDefinitions();

        $company = $this->term(Definition::GROUP_OTHER_WORDS, 'Company');
        $service = app(DefinitionImportService::class);

        $service->saveTranslations($company, ['name' => ['ne' => 'कम्पनी']]);
        $this->assertSame('कम्पनी', $company->fresh()->name_ne);

        // Removing a bad translation must be possible, and must land the reader
        // back on English rather than on a blank.
        $service->saveTranslations($company, ['name' => ['ne' => null]]);

        $company = $company->fresh();
        $this->assertNull($company->name_ne);

        app()->setLocale('ne');
        $this->assertSame('Company', $company->localizedName());
    }

    // -------------------------------------------------------------------------
    // 5. THE PAGE. In both locales. This is the one that must not regress.
    // -------------------------------------------------------------------------

    public function test_the_nepali_page_renders_english_terms_when_no_translation_exists(): void
    {
        $this->seedDefinitions();

        $html = $this->getInNepali();

        // All 16 terms are on the page…
        $this->assertSame(16, substr_count($html, 'data-glossary-term'), 'All 16 terms must render for a Nepali reader.');

        // …and they render their ENGLISH text, because that is all there is.
        foreach (['System', 'Subsystem', 'Therapeutic class', 'Generic', 'Brand'] as $step) {
            $this->assertStringContainsString('>'.$step.'</h3>', $html, "Ladder step '{$step}' must fall back to English, not render blank.");
        }
        $this->assertStringContainsString('Asthma.', $html);
        $this->assertStringContainsString('For relief of asthma and seasonal allergy.', $html);

        // The page CHROME is Nepali (that part has real translations in lang/ne).
        // A Nepali heading over an English definition still teaches. A Nepali
        // heading over NOTHING does not.
        $this->assertStringContainsString('औषधि शब्दावली', $html, 'The page chrome must render in Nepali.');

        // THE FAILURES THIS FEATURE MUST NOT PRODUCE:
        $this->assertStringNotContainsString('<h3 class="font-display text-lg font-semibold text-text"></h3>', $html, 'No term may render an EMPTY heading.');
        $this->assertStringNotContainsString('{"en"', $html, 'The raw JSON base must never leak to the page.');
        $this->assertStringNotContainsString('>null<', $html, 'A missing translation must never render the string "null".');
        $this->assertStringNotContainsString('Array', $html, 'Reading the JSON base instead of localized*() would print "Array".');
    }

    public function test_the_nepali_page_renders_nepali_once_a_term_is_translated(): void
    {
        $this->seedDefinitions();

        app(DefinitionImportService::class)->saveTranslations(
            $this->term(Definition::GROUP_OTHER_WORDS, 'Company'),
            [
                'name' => ['ne' => 'कम्पनी'],
                'explanation' => ['ne' => 'औषधि बनाउने संस्था।'],
                'example' => ['ne' => 'म्याग्नस फार्मा प्रा. लि.'],
            ],
        );

        $html = $this->getInNepali();

        $this->assertStringContainsString('कम्पनी', $html, 'A translated term must render its Nepali.');
        $this->assertStringContainsString('औषधि बनाउने संस्था।', $html);
        $this->assertStringContainsString('म्याग्नस फार्मा प्रा. लि.', $html);

        // The translated term's heading is no longer English…
        $this->assertStringNotContainsString('>Company</h3>', $html);

        // …while every term NCDA has not reached yet still reads in English.
        // Mixed is correct. Blank is not.
        $this->assertStringContainsString('>Pregnancy category</h3>', $html);
        $this->assertSame(16, substr_count($html, 'data-glossary-term'));
    }

    public function test_the_english_page_is_unaffected_by_the_presence_of_nepali(): void
    {
        $this->seedDefinitions();

        app(DefinitionImportService::class)->saveTranslations(
            $this->term(Definition::GROUP_OTHER_WORDS, 'Company'),
            ['name' => ['ne' => 'कम्पनी'], 'explanation' => ['ne' => 'औषधि बनाउने संस्था।']],
        );

        $html = $this->getInEnglish();

        $this->assertStringContainsString('>Company</h3>', $html, 'The English page must still read English.');
        $this->assertStringNotContainsString('कम्पनी', $html, 'Nepali content must not bleed into the English page.');
        $this->assertSame(16, substr_count($html, 'data-glossary-term'));
    }

    public function test_the_nepali_page_still_has_no_alpine_and_keeps_its_inline_style(): void
    {
        $this->seedDefinitions();

        $html = $this->getInNepali();

        // The two traps from the English page hold in Nepali too — the locale
        // switch must not have quietly changed the layout or the accordion.
        $this->assertSame(11, substr_count($html, '<details'));
        $this->assertStringNotContainsString('x-data', $html);
        $this->assertStringContainsString('.def-term[open] > summary .def-chevron', $html);
    }
}
