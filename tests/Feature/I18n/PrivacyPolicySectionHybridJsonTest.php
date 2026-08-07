<?php

namespace Tests\Feature\I18n;

use App\Models\PrivacyPolicyPage;
use App\Models\PrivacyPolicySection;
use App\Support\Content\StaticPageRepository;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on the `privacy_policy_sections` model
 * (fan-out, Batch B). Bases: title, body (both en NOT NULL). Mirrors
 * NewsHybridJsonTest. No index existed on any translatable suffix column.
 */
class PrivacyPolicySectionHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    private function makeSection(array $attributes = []): PrivacyPolicySection
    {
        return PrivacyPolicySection::create(array_merge([
            'privacy_policy_page_id' => PrivacyPolicyPage::factory()->create()->id,
            'is_active' => true,
            'order_index' => 10,
        ], $attributes));
    }

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $section = $this->makeSection([
            'title' => ['en' => 'Data We Collect', 'ne' => 'सङ्कलन', 'ko' => '수집'],
            'body' => ['en' => '<p>Body</p>', 'ne' => '<p>विवरण</p>'],
        ]);

        $this->assertDatabaseHas('privacy_policy_sections', [
            'id' => $section->id,
            'title_en' => 'Data We Collect',
            'title_ne' => 'सङ्कलन',
            'title_ko' => '수집',
            'body_en' => '<p>Body</p>',
            'body_ne' => '<p>विवरण</p>',
        ]);

        $fresh = $section->fresh();
        $this->assertSame('Data We Collect', $fresh->title_en);
        $this->assertSame('수집', $fresh->title_ko);
        $this->assertSame('<p>Body</p>', $fresh->body_en);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $section = PrivacyPolicySection::factory()->create([
            'title_en' => 'Legacy T',
            'title_ne' => 'पुरानो',
            'body_en' => '<p>Legacy B</p>',
            'body_ne' => '<p>पुरानो</p>',
        ]);

        $this->assertSame('Legacy T', $section->title_en);
        $this->assertSame(['en' => 'Legacy T', 'ne' => 'पुरानो'], $section->translations('title'));

        $fresh = $section->fresh();
        $this->assertSame('Legacy T', $fresh->title_en);
        $this->assertSame('<p>पुरानो</p>', $fresh->body_ne);
    }

    public function test_localized_helper_resolves_locale_with_fallback(): void
    {
        $section = $this->makeSection([
            'title' => ['en' => 'English T', 'ne' => 'नेपाली'],
            'body' => ['en' => 'Only EN'],
        ]);

        App::setLocale('ne');
        $this->assertSame('नेपाली', $section->localized('title'));
        $this->assertSame('Only EN', $section->localized('body'));

        App::setLocale('en');
        $this->assertSame('English T', $section->localized('title'));
        $this->assertSame('नेपाली', $section->localized('title', 'ne'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $section = $this->makeSection([
            'title' => ['en' => 'T', 'ne' => 'ne'],
            'body' => ['en' => 'B'],
        ]);

        $this->assertNull($section->fresh()->title_ko);

        $section->setTranslations('title', ['ko' => '제목'])->save();

        $this->assertSame('제목', $section->fresh()->title_ko);
        $this->assertSame('T', $section->fresh()->title_en);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'privacy_policy_sections'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach (['title_en', 'title_ne', 'title_ko', 'body_en', 'body_ne', 'body_ko'] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_repository_serialization_identical_for_en_and_ne(): void
    {
        $page = PrivacyPolicyPage::factory()->create(['is_published' => true]);
        PrivacyPolicySection::factory()->create([
            'privacy_policy_page_id' => $page->id,
            'title_en' => 'API T EN',
            'title_ne' => 'एपीआई शीर्षक',
            'body_en' => '<p>EN body</p>',
            'body_ne' => '<p>ने body</p>',
            'is_active' => true,
        ]);

        $en = StaticPageRepository::privacy('en');
        $this->assertSame('API T EN', $en['sections'][0]['title']);
        $this->assertSame('<p>EN body</p>', $en['sections'][0]['body']);

        $ne = StaticPageRepository::privacy('ne');
        $this->assertSame('एपीआई शीर्षक', $ne['sections'][0]['title']);
        $this->assertSame('<p>ने body</p>', $ne['sections'][0]['body']);
    }

    public function test_hydrated_suffix_read_reflects_mutation_before_save(): void
    {
        $section = PrivacyPolicySection::factory()->create(['title_en' => 'Original', 'title_ne' => 'मूल']);

        $hydrated = PrivacyPolicySection::query()->findOrFail($section->id);
        $this->assertSame('Original', $hydrated->title_en);

        $hydrated->setTranslations('title', ['en' => 'Updated']);
        $this->assertSame('Updated', $hydrated->title_en);
        $this->assertSame('मूल', $hydrated->title_ne);

        $hydrated->save();
        $hydrated->refreshTranslatableSuffixes();
        $this->assertSame('Updated', $hydrated->title_en);
        $this->assertSame('Updated', $hydrated->fresh()->title_en);
    }

    public function test_json_bases_absent_from_array_and_json_serialization(): void
    {
        $section = PrivacyPolicySection::factory()->create(['title_en' => 'Serialize me']);

        $array = $section->fresh()->toArray();
        foreach (['title', 'body'] as $base) {
            $this->assertArrayNotHasKey($base, $array, "{$base} JSON base must be hidden from toArray()");
        }
        $this->assertArrayHasKey('title_en', $array);
        $this->assertSame('Serialize me', $array['title_en']);

        $this->assertStringNotContainsString('"title":', $section->fresh()->toJson());
    }

    public function test_not_null_base_without_required_locale_throws_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        $this->makeSection([
            'title' => ['ne' => 'शीर्षक मात्र'],
            'body' => ['en' => 'has body'],
        ]);
    }
}
