<?php

namespace Tests\Feature\I18n;

use App\Models\PrivacyPolicyPage;
use App\Support\Content\StaticPageRepository;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on the `privacy_policy_pages` model (fan-out,
 * Batch B). Bases: banner_title (en NOT NULL), banner_subtitle (en NULLABLE).
 * Mirrors NewsHybridJsonTest. No index existed on any translatable suffix column.
 */
class PrivacyPolicyPageHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    private function makePage(array $attributes = []): PrivacyPolicyPage
    {
        return PrivacyPolicyPage::create(array_merge([
            'is_published' => true,
        ], $attributes));
    }

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $page = $this->makePage([
            'banner_title' => ['en' => 'Privacy Policy', 'ne' => 'गोपनीयता', 'ko' => '개인정보'],
            'banner_subtitle' => ['en' => 'How we protect data', 'ne' => 'कसरी सुरक्षा'],
        ]);

        $this->assertDatabaseHas('privacy_policy_pages', [
            'id' => $page->id,
            'banner_title_en' => 'Privacy Policy',
            'banner_title_ne' => 'गोपनीयता',
            'banner_title_ko' => '개인정보',
            'banner_subtitle_en' => 'How we protect data',
            'banner_subtitle_ne' => 'कसरी सुरक्षा',
        ]);

        $fresh = $page->fresh();
        $this->assertSame('Privacy Policy', $fresh->banner_title_en);
        $this->assertSame('개인정보', $fresh->banner_title_ko);
        $this->assertSame('How we protect data', $fresh->banner_subtitle_en);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $page = PrivacyPolicyPage::factory()->create([
            'banner_title_en' => 'Legacy T',
            'banner_title_ne' => 'पुरानो',
            'banner_subtitle_en' => 'Legacy S',
        ]);

        $this->assertSame('Legacy T', $page->banner_title_en);
        $this->assertSame(['en' => 'Legacy T', 'ne' => 'पुरानो'], $page->translations('banner_title'));

        $fresh = $page->fresh();
        $this->assertSame('Legacy T', $fresh->banner_title_en);
        $this->assertSame('Legacy S', $fresh->banner_subtitle_en);
    }

    public function test_nullable_base_accepts_missing_en(): void
    {
        // banner_subtitle_en is NULLABLE, so a ne-only subtitle must NOT throw.
        $page = $this->makePage([
            'banner_title' => ['en' => 'Title'],
            'banner_subtitle' => ['ne' => 'उपशीर्षक मात्र'],
        ]);

        $fresh = $page->fresh();
        $this->assertNull($fresh->banner_subtitle_en);
        $this->assertSame('उपशीर्षक मात्र', $fresh->banner_subtitle_ne);
    }

    public function test_localized_helper_resolves_locale_with_fallback(): void
    {
        $page = $this->makePage([
            'banner_title' => ['en' => 'English T', 'ne' => 'नेपाली'],
            'banner_subtitle' => ['en' => 'Only EN'],
        ]);

        App::setLocale('ne');
        $this->assertSame('नेपाली', $page->localized('banner_title'));
        $this->assertSame('Only EN', $page->localized('banner_subtitle'));

        App::setLocale('en');
        $this->assertSame('English T', $page->localized('banner_title'));
        $this->assertSame('नेपाली', $page->localized('banner_title', 'ne'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $page = $this->makePage([
            'banner_title' => ['en' => 'T', 'ne' => 'ne'],
        ]);

        $this->assertNull($page->fresh()->banner_title_ko);

        $page->setTranslations('banner_title', ['ko' => '제목'])->save();

        $this->assertSame('제목', $page->fresh()->banner_title_ko);
        $this->assertSame('T', $page->fresh()->banner_title_en);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'privacy_policy_pages'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach (['banner_title_en', 'banner_title_ne', 'banner_title_ko', 'banner_subtitle_en', 'banner_subtitle_ne', 'banner_subtitle_ko'] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_banner_title_en_stays_not_null_and_subtitle_en_nullable(): void
    {
        $meta = collect(DB::select(
            "SELECT COLUMN_NAME, IS_NULLABLE FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'privacy_policy_pages'
               AND COLUMN_NAME IN ('banner_title_en', 'banner_subtitle_en')"
        ))->pluck('IS_NULLABLE', 'COLUMN_NAME');

        $this->assertSame('NO', $meta['banner_title_en']);
        $this->assertSame('YES', $meta['banner_subtitle_en']);
    }

    public function test_repository_serialization_identical_for_en_and_ne(): void
    {
        PrivacyPolicyPage::factory()->create([
            'banner_title_en' => 'API T EN',
            'banner_title_ne' => 'एपीआई शीर्षक',
            'banner_subtitle_en' => 'API S EN',
            'banner_subtitle_ne' => 'एपीआई उपशीर्षक',
            'is_published' => true,
        ]);

        $en = StaticPageRepository::privacy('en');
        $this->assertSame('API T EN', $en['banner']['title']);
        $this->assertSame('API S EN', $en['banner']['subtitle']);

        $ne = StaticPageRepository::privacy('ne');
        $this->assertSame('एपीआई शीर्षक', $ne['banner']['title']);
        $this->assertSame('एपीआई उपशीर्षक', $ne['banner']['subtitle']);
    }

    public function test_hydrated_suffix_read_reflects_mutation_before_save(): void
    {
        $page = PrivacyPolicyPage::factory()->create(['banner_title_en' => 'Original', 'banner_title_ne' => 'मूल']);

        $hydrated = PrivacyPolicyPage::query()->findOrFail($page->id);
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
        $page = PrivacyPolicyPage::factory()->create(['banner_title_en' => 'Serialize me']);

        $array = $page->fresh()->toArray();
        foreach (['banner_title', 'banner_subtitle'] as $base) {
            $this->assertArrayNotHasKey($base, $array, "{$base} JSON base must be hidden from toArray()");
        }
        $this->assertArrayHasKey('banner_title_en', $array);
        $this->assertSame('Serialize me', $array['banner_title_en']);

        $this->assertStringNotContainsString('"banner_title":', $page->fresh()->toJson());
    }

    public function test_not_null_base_without_required_locale_throws_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        $this->makePage([
            'banner_title' => ['ne' => 'शीर्षक मात्र'],
        ]);
    }
}
