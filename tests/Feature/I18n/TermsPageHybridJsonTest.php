<?php

namespace Tests\Feature\I18n;

use App\Models\TermsPage;
use App\Support\Content\StaticPageRepository;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage — `terms_pages` (bases: banner_title,
 * banner_subtitle) and `terms_sections` (bases: title, body).
 * `banner_title_en`, `title_en` and `body_en` are NOT NULL.
 */
class TermsPageHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    public function test_terms_page_json_roundtrips_into_generated_columns(): void
    {
        $page = TermsPage::create([
            'banner_title' => ['en' => 'Terms', 'ne' => 'सर्तहरू', 'ko' => '약관'],
            'banner_subtitle' => ['en' => 'Sub', 'ne' => 'उप'],
            'is_published' => true,
        ]);

        $this->assertDatabaseHas('terms_pages', [
            'id' => $page->id,
            'banner_title_en' => 'Terms',
            'banner_title_ne' => 'सर्तहरू',
            'banner_title_ko' => '약관',
            'banner_subtitle_en' => 'Sub',
        ]);

        $this->assertSame('약관', $page->fresh()->banner_title_ko);
    }

    public function test_terms_section_json_roundtrips(): void
    {
        $page = TermsPage::create([
            'banner_title' => ['en' => 'Terms'],
            'is_published' => true,
        ]);

        $section = $page->sections()->create([
            'title' => ['en' => 'Payment', 'ne' => 'भुक्तानी'],
            'body' => ['en' => '<p>Body</p>', 'ne' => '<p>विवरण</p>'],
            'order_index' => 0,
            'is_active' => true,
        ]);

        $this->assertDatabaseHas('terms_sections', [
            'id' => $section->id,
            'title_en' => 'Payment',
            'title_ne' => 'भुक्तानी',
            'body_en' => '<p>Body</p>',
        ]);
    }

    public function test_legacy_suffix_write_routes_into_json(): void
    {
        $page = TermsPage::create([
            'banner_title_en' => 'Legacy Terms',
            'banner_title_ne' => 'पुरानो',
            'is_published' => true,
        ]);

        $this->assertSame(['en' => 'Legacy Terms', 'ne' => 'पुरानो'], $page->translations('banner_title'));
        $this->assertSame('Legacy Terms', $page->fresh()->banner_title_en);
    }

    public function test_static_page_repository_en_ne_parity(): void
    {
        $page = TermsPage::create([
            'banner_title' => ['en' => 'Terms EN', 'ne' => 'सर्त ने'],
            'banner_subtitle' => ['en' => 'Sub EN', 'ne' => 'उप ने'],
            'is_published' => true,
        ]);
        $page->sections()->create([
            'title' => ['en' => 'Sec EN', 'ne' => 'खण्ड ने'],
            'body' => ['en' => 'Body EN', 'ne' => 'विवरण ने'],
            'order_index' => 0,
            'is_active' => true,
        ]);

        $en = StaticPageRepository::terms('en');
        $this->assertSame('Terms EN', $en['banner']['title']);
        $this->assertSame('Sec EN', $en['sections'][0]['title']);
        $this->assertSame('Body EN', $en['sections'][0]['body']);

        $ne = StaticPageRepository::terms('ne');
        $this->assertSame('सर्त ने', $ne['banner']['title']);
        $this->assertSame('खण्ड ने', $ne['sections'][0]['title']);
        $this->assertSame('विवरण ने', $ne['sections'][0]['body']);
    }

    public function test_not_null_bases_without_en_throw(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        TermsPage::create([
            'banner_title' => ['ne' => 'सर्त मात्र'],
            'is_published' => true,
        ]);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $pageGen = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'terms_pages'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');
        foreach (['banner_title_en', 'banner_title_ne', 'banner_title_ko', 'banner_subtitle_en', 'banner_subtitle_ne', 'banner_subtitle_ko'] as $col) {
            $this->assertArrayHasKey($col, $pageGen->toArray());
            $this->assertStringContainsString('STORED GENERATED', $pageGen[$col]);
        }

        $secGen = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'terms_sections'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');
        foreach (['title_en', 'title_ne', 'title_ko', 'body_en', 'body_ne', 'body_ko'] as $col) {
            $this->assertArrayHasKey($col, $secGen->toArray());
            $this->assertStringContainsString('STORED GENERATED', $secGen[$col]);
        }
    }
}
