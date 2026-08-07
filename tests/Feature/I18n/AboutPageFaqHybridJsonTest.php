<?php

namespace Tests\Feature\I18n;

use App\Models\AboutPage;
use App\Models\AboutPageFaq;
use App\Support\Content\StaticPageRepository;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on the `about_page_faqs` model (fan-out,
 * Batch B). Bases: question, answer (both en NOT NULL). Mirrors
 * NewsHybridJsonTest. No index existed on any translatable suffix column.
 */
class AboutPageFaqHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    private function makeFaq(array $attributes = []): AboutPageFaq
    {
        return AboutPageFaq::create(array_merge([
            'about_page_id' => AboutPage::factory()->create()->id,
            'is_active' => true,
            'order_index' => 10,
        ], $attributes));
    }

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $faq = $this->makeFaq([
            'question' => ['en' => 'Who can apply?', 'ne' => 'को आवेदन गर्न सक्छ?', 'ko' => '누가 신청?'],
            'answer' => ['en' => 'Anyone eligible.', 'ne' => 'योग्य सबै।'],
        ]);

        $this->assertDatabaseHas('about_page_faqs', [
            'id' => $faq->id,
            'question_en' => 'Who can apply?',
            'question_ne' => 'को आवेदन गर्न सक्छ?',
            'question_ko' => '누가 신청?',
            'answer_en' => 'Anyone eligible.',
            'answer_ne' => 'योग्य सबै।',
        ]);

        $fresh = $faq->fresh();
        $this->assertSame('Who can apply?', $fresh->question_en);
        $this->assertSame('को आवेदन गर्न सक्छ?', $fresh->question_ne);
        $this->assertSame('누가 신청?', $fresh->question_ko);
        $this->assertSame('Anyone eligible.', $fresh->answer_en);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $faq = AboutPageFaq::factory()->create([
            'question_en' => 'Legacy Q',
            'question_ne' => 'पुरानो प्रश्न',
            'answer_en' => 'Legacy A',
            'answer_ne' => 'पुरानो उत्तर',
        ]);

        $this->assertSame('Legacy Q', $faq->question_en);
        $this->assertSame(['en' => 'Legacy Q', 'ne' => 'पुरानो प्रश्न'], $faq->translations('question'));

        $fresh = $faq->fresh();
        $this->assertSame('Legacy Q', $fresh->question_en);
        $this->assertSame('पुरानो उत्तर', $fresh->answer_ne);
    }

    public function test_localized_helper_resolves_locale_with_fallback(): void
    {
        $faq = $this->makeFaq([
            'question' => ['en' => 'English Q', 'ne' => 'नेपाली प्रश्न'],
            'answer' => ['en' => 'Only EN'],
        ]);

        App::setLocale('ne');
        $this->assertSame('नेपाली प्रश्न', $faq->localized('question'));
        $this->assertSame('Only EN', $faq->localized('answer'));

        App::setLocale('en');
        $this->assertSame('English Q', $faq->localized('question'));
        $this->assertSame('नेपाली प्रश्न', $faq->localized('question', 'ne'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $faq = $this->makeFaq([
            'question' => ['en' => 'Q', 'ne' => 'ne'],
            'answer' => ['en' => 'A'],
        ]);

        $this->assertNull($faq->fresh()->question_ko);

        $faq->setTranslations('question', ['ko' => '질문'])->save();

        $this->assertSame('질문', $faq->fresh()->question_ko);
        $this->assertSame('Q', $faq->fresh()->question_en);
        $this->assertSame('ne', $faq->fresh()->question_ne);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'about_page_faqs'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach (['question_en', 'question_ne', 'question_ko', 'answer_en', 'answer_ne', 'answer_ko'] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_repository_serialization_identical_for_en_and_ne(): void
    {
        $page = AboutPage::factory()->create(['is_published' => true]);
        AboutPageFaq::factory()->create([
            'about_page_id' => $page->id,
            'question_en' => 'API Q EN',
            'question_ne' => 'एपीआई प्रश्न',
            'answer_en' => 'API A EN',
            'answer_ne' => 'एपीआई उत्तर',
            'is_active' => true,
        ]);

        $en = StaticPageRepository::about('en');
        $this->assertSame('API Q EN', $en['faqs'][0]['question']);
        $this->assertSame('API A EN', $en['faqs'][0]['answer']);

        $ne = StaticPageRepository::about('ne');
        $this->assertSame('एपीआई प्रश्न', $ne['faqs'][0]['question']);
        $this->assertSame('एपीआई उत्तर', $ne['faqs'][0]['answer']);
    }

    public function test_hydrated_suffix_read_reflects_mutation_before_save(): void
    {
        $faq = AboutPageFaq::factory()->create(['question_en' => 'Original', 'question_ne' => 'मूल']);

        $hydrated = AboutPageFaq::query()->findOrFail($faq->id);
        $this->assertSame('Original', $hydrated->question_en);

        $hydrated->setTranslations('question', ['en' => 'Updated']);
        $this->assertSame('Updated', $hydrated->question_en);
        $this->assertSame('मूल', $hydrated->question_ne);

        $hydrated->save();
        $hydrated->refreshTranslatableSuffixes();
        $this->assertSame('Updated', $hydrated->question_en);
        $this->assertSame('Updated', $hydrated->fresh()->question_en);
    }

    public function test_json_bases_absent_from_array_and_json_serialization(): void
    {
        $faq = AboutPageFaq::factory()->create(['question_en' => 'Serialize me']);

        $array = $faq->fresh()->toArray();
        foreach (['question', 'answer'] as $base) {
            $this->assertArrayNotHasKey($base, $array, "{$base} JSON base must be hidden from toArray()");
        }
        $this->assertArrayHasKey('question_en', $array);
        $this->assertSame('Serialize me', $array['question_en']);

        $this->assertStringNotContainsString('"question":', $faq->fresh()->toJson());
    }

    public function test_not_null_base_without_required_locale_throws_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        $this->makeFaq([
            'question' => ['ne' => 'प्रश्न मात्र'],
            'answer' => ['en' => 'has answer'],
        ]);
    }
}
