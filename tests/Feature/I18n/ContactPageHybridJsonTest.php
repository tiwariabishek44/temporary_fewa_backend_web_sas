<?php

namespace Tests\Feature\I18n;

use App\Models\ContactPage;
use App\Support\Content\StaticPageRepository;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on the `contact_pages` CMS singleton (fan-out,
 * Batch D). Bases: banner_title, banner_subtitle, intro_title, intro_body,
 * form_heading, form_description, form_success_message. Only banner_title_en is
 * NOT NULL. No index existed on any translatable suffix column.
 */
class ContactPageHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    private function makePage(array $attributes = []): ContactPage
    {
        return ContactPage::create(array_merge([
            'banner_title' => ['en' => 'Contact Us'],
            'is_published' => true,
        ], $attributes));
    }

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $page = $this->makePage([
            'banner_title' => ['en' => 'Contact', 'ne' => 'सम्पर्क', 'ko' => '연락처'],
            'intro_body' => ['en' => 'Intro EN', 'ne' => 'परिचय'],
        ]);

        $this->assertDatabaseHas('contact_pages', [
            'id' => $page->id,
            'banner_title_en' => 'Contact',
            'banner_title_ne' => 'सम्पर्क',
            'banner_title_ko' => '연락처',
            'intro_body_en' => 'Intro EN',
            'intro_body_ne' => 'परिचय',
        ]);

        $fresh = $page->fresh();
        $this->assertSame('Contact', $fresh->banner_title_en);
        $this->assertSame('연락처', $fresh->banner_title_ko);
        $this->assertSame('परिचय', $fresh->intro_body_ne);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $page = ContactPage::factory()->create([
            'banner_title_en' => 'Legacy T',
            'banner_title_ne' => 'पुरानो',
            'form_heading_en' => 'Legacy H',
        ]);

        $this->assertSame('Legacy T', $page->banner_title_en);
        $this->assertSame(['en' => 'Legacy T', 'ne' => 'पुरानो'], $page->translations('banner_title'));

        $fresh = $page->fresh();
        $this->assertSame('Legacy T', $fresh->banner_title_en);
        $this->assertSame('Legacy H', $fresh->form_heading_en);
    }

    public function test_localized_helper_resolves_locale_with_fallback(): void
    {
        $page = $this->makePage([
            'banner_title' => ['en' => 'English T', 'ne' => 'नेपाली'],
            'form_heading' => ['en' => 'Only EN'],
        ]);

        App::setLocale('ne');
        $this->assertSame('नेपाली', $page->localized('banner_title'));
        $this->assertSame('Only EN', $page->localized('form_heading'));

        App::setLocale('en');
        $this->assertSame('English T', $page->localized('banner_title'));
        $this->assertSame('नेपाली', $page->localized('banner_title', 'ne'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $page = $this->makePage(['banner_title' => ['en' => 'T', 'ne' => 'ne']]);

        $this->assertNull($page->fresh()->banner_title_ko);

        $page->setTranslations('banner_title', ['ko' => '제목'])->save();

        $this->assertSame('제목', $page->fresh()->banner_title_ko);
        $this->assertSame('T', $page->fresh()->banner_title_en);
    }

    public function test_null_secondary_locale_extracts_to_sql_null_not_literal_null(): void
    {
        $page = $this->makePage(['banner_title' => ['en' => 'EN only']]);

        $this->assertNull($page->fresh()->banner_title_ne);
        $this->assertNull($page->fresh()->intro_body_en);

        $raw = DB::table('contact_pages')->where('id', $page->id)->value('banner_title_ne');
        $this->assertNull($raw);
        $this->assertNotSame('null', $raw);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'contact_pages'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        $expected = [];
        foreach (['banner_title', 'banner_subtitle', 'intro_title', 'intro_body', 'form_heading', 'form_description', 'form_success_message'] as $base) {
            foreach (['en', 'ne', 'ko'] as $locale) {
                $expected[] = "{$base}_{$locale}";
            }
        }

        foreach ($expected as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_repository_serialization_identical_for_en_and_ne(): void
    {
        $this->makePage([
            'is_published' => true,
            'banner_title' => ['en' => 'Banner EN', 'ne' => 'ब्यानर'],
            'intro_title' => ['en' => 'Intro EN', 'ne' => 'परिचय'],
            'form_heading' => ['en' => 'Form EN', 'ne' => 'फारम'],
        ]);

        $en = StaticPageRepository::contact('en');
        $this->assertSame('Banner EN', $en['banner']['title']);
        $this->assertSame('Intro EN', $en['intro']['title']);
        $this->assertSame('Form EN', $en['form']['heading']);

        $ne = StaticPageRepository::contact('ne');
        $this->assertSame('ब्यानर', $ne['banner']['title']);
        $this->assertSame('परिचय', $ne['intro']['title']);
        $this->assertSame('फारम', $ne['form']['heading']);
    }

    public function test_hydrated_suffix_read_reflects_mutation_before_save(): void
    {
        $page = $this->makePage(['banner_title' => ['en' => 'Original', 'ne' => 'मूल']]);

        $hydrated = ContactPage::query()->findOrFail($page->id);
        $this->assertSame('Original', $hydrated->banner_title_en);

        $hydrated->setTranslations('banner_title', ['en' => 'Updated']);
        $this->assertSame('Updated', $hydrated->banner_title_en);
        $this->assertSame('मूल', $hydrated->banner_title_ne);

        $hydrated->save();
        $hydrated->refreshTranslatableSuffixes();
        $this->assertSame('Updated', $hydrated->banner_title_en);
        $this->assertSame('Updated', $hydrated->fresh()->banner_title_en);
    }

    public function test_json_bases_absent_from_array_and_json_serialization(): void
    {
        $page = $this->makePage()->fresh();

        $array = $page->toArray();
        foreach (['banner_title', 'banner_subtitle', 'intro_title', 'intro_body', 'form_heading', 'form_description', 'form_success_message'] as $base) {
            $this->assertArrayNotHasKey($base, $array, "{$base} JSON base must be hidden from toArray()");
        }
        $this->assertArrayHasKey('banner_title_en', $array);
        $this->assertSame('Contact Us', $array['banner_title_en']);

        $this->assertStringNotContainsString('"banner_title":', $page->toJson());
    }

    public function test_not_null_base_without_required_locale_throws_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        $this->makePage(['banner_title' => ['ne' => 'नेपाली मात्र']]);
    }
}
