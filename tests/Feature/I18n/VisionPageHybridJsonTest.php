<?php

namespace Tests\Feature\I18n;

use App\Models\VisionPage;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage — `vision_pages` (bases: title, body).
 * Both `title_en` and `body_en` are NOT NULL; `slug` is a separate unique column.
 */
class VisionPageHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $page = VisionPage::create([
            'slug' => 'about',
            'title' => ['en' => 'Vision', 'ne' => 'दृष्टि', 'ko' => '비전'],
            'body' => ['en' => '<p>Body</p>', 'ne' => '<p>विवरण</p>'],
            'publish_status' => 'published',
            'published_at' => now(),
        ]);

        $this->assertDatabaseHas('vision_pages', [
            'id' => $page->id,
            'title_en' => 'Vision',
            'title_ne' => 'दृष्टि',
            'title_ko' => '비전',
            'body_en' => '<p>Body</p>',
        ]);

        $fresh = $page->fresh();
        $this->assertSame('Vision', $fresh->title_en);
        $this->assertSame('비전', $fresh->title_ko);
    }

    public function test_legacy_suffix_write_routes_into_json(): void
    {
        $page = VisionPage::create([
            'slug' => 'legacy',
            'title_en' => 'Legacy Vision',
            'title_ne' => 'पुरानो',
            'body_en' => 'Body',
            'publish_status' => 'draft',
        ]);

        $this->assertSame(['en' => 'Legacy Vision', 'ne' => 'पुरानो'], $page->translations('title'));
        $this->assertSame('Legacy Vision', $page->fresh()->title_en);
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $page = VisionPage::create([
            'slug' => 'ko-test',
            'title' => ['en' => 'T'],
            'body' => ['en' => 'B'],
            'publish_status' => 'draft',
        ]);

        $this->assertNull($page->fresh()->title_ko);
        $page->setTranslations('title', ['ko' => '서울'])->save();
        $this->assertSame('서울', $page->fresh()->title_ko);
        $this->assertSame('T', $page->fresh()->title_en);
    }

    public function test_not_null_bases_without_en_throw(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        VisionPage::create([
            'slug' => 'no-en',
            'title' => ['ne' => 'शीर्षक मात्र'],
            'body' => ['en' => 'B'],
            'publish_status' => 'draft',
        ]);
    }

    /**
     * The `/api/v1/vision/{slug}` route is module-gated (404 when the CMS module
     * is not enabled in the isolated test env — the base BoardApiTest's vision
     * route test fails the same way here). So assert en/ne read parity directly
     * on the generated columns the controller reads (`title_en`/`title_ne` etc),
     * proving the read surface is byte-identical post-migration.
     */
    public function test_read_parity_for_en_and_ne_via_generated_columns(): void
    {
        $page = VisionPage::create([
            'slug' => 'about',
            'title' => ['en' => 'Vision EN', 'ne' => 'दृष्टि ने'],
            'body' => ['en' => '<p>EN</p>', 'ne' => '<p>ने</p>'],
            'publish_status' => 'published',
            'published_at' => now(),
        ])->fresh();

        // Exactly what VisionController::show() emits per locale.
        $this->assertSame('Vision EN', $page->title_en);
        $this->assertSame('<p>EN</p>', $page->body_en);
        $this->assertSame('दृष्टि ने', $page->title_ne);
        $this->assertSame('<p>ने</p>', $page->body_ne);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vision_pages'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach (['title_en', 'title_ne', 'title_ko', 'body_en', 'body_ne', 'body_ko'] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray());
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }
}
