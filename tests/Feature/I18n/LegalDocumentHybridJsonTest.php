<?php

namespace Tests\Feature\I18n;

use App\Models\LegalCategory;
use App\Models\LegalDocument;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on `legal_documents` (bases: title, body).
 * Mirrors the `news` pilot. `title_en`/`title_ne` were NOT NULL, so a `title`
 * base without an `en` value throws the trait's clear guard exception.
 */
class LegalDocumentHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    private function category(): LegalCategory
    {
        return LegalCategory::factory()->create();
    }

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $doc = LegalDocument::create([
            'legal_category_id' => $this->category()->id,
            'slug' => 'doc-'.Str::random(6),
            'title' => ['en' => 'Charter', 'ne' => 'बडापत्र', 'ko' => '헌장'],
            'body' => ['en' => '<p>Body</p>', 'ne' => '<p>विवरण</p>'],
            'status' => 'draft',
        ]);

        $this->assertDatabaseHas('legal_documents', [
            'id' => $doc->id,
            'title_en' => 'Charter',
            'title_ne' => 'बडापत्र',
            'title_ko' => '헌장',
            'body_en' => '<p>Body</p>',
            'body_ne' => '<p>विवरण</p>',
        ]);

        $fresh = $doc->fresh();
        $this->assertSame('Charter', $fresh->title_en);
        $this->assertSame('헌장', $fresh->title_ko);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $doc = LegalDocument::factory()->create([
            'title_en' => 'Legacy Title',
            'title_ne' => 'पुरानो',
            'body_en' => '<p>Legacy</p>',
        ]);

        $this->assertSame('Legacy Title', $doc->title_en);
        $this->assertSame(['en' => 'Legacy Title', 'ne' => 'पुरानो'], $doc->translations('title'));

        $fresh = $doc->fresh();
        $this->assertSame('पुरानो', $fresh->title_ne);
        $this->assertSame('<p>Legacy</p>', $fresh->body_en);
    }

    public function test_localized_helper_and_accessor_resolve_locale_with_fallback(): void
    {
        $doc = LegalDocument::create([
            'legal_category_id' => $this->category()->id,
            'slug' => 'loc-'.Str::random(6),
            'title' => ['en' => 'English Title', 'ne' => 'नेपाली'],
            // body only has EN -> should fall back to EN when NE requested.
            'body' => ['en' => '<p>Only EN</p>'],
            'status' => 'draft',
        ]);

        App::setLocale('ne');
        $this->assertSame('नेपाली', $doc->localized('title'));
        $this->assertSame('<p>Only EN</p>', $doc->localized('body'));
        // Existing accessors (read generated columns) unchanged.
        $this->assertSame('नेपाली', $doc->localizedTitle('ne'));
        $this->assertSame('<p>Only EN</p>', $doc->localizedBody('ne'));

        App::setLocale('en');
        $this->assertSame('English Title', $doc->localizedTitle('en'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $doc = LegalDocument::factory()->create(['title_en' => 'T', 'title_ne' => 'ने']);

        $this->assertNull($doc->fresh()->title_ko);

        $doc->setTranslations('title', ['ko' => '서울'])->save();

        $this->assertSame('서울', $doc->fresh()->title_ko);
        $this->assertSame('T', $doc->fresh()->title_en);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'legal_documents'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach ([
            'title_en', 'title_ne', 'title_ko',
            'body_en', 'body_ne', 'body_ko',
        ] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_json_bases_absent_from_serialization(): void
    {
        $doc = LegalDocument::factory()->create(['title_en' => 'Serialize me', 'title_ne' => 'ने']);

        $array = $doc->fresh()->toArray();
        foreach (['title', 'body'] as $base) {
            $this->assertArrayNotHasKey($base, $array, "{$base} JSON base must be hidden");
        }
        $this->assertArrayHasKey('title_en', $array);
        $this->assertSame('Serialize me', $array['title_en']);
    }

    public function test_not_null_base_without_required_locale_throws_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        LegalDocument::create([
            'legal_category_id' => $this->category()->id,
            'slug' => 'no-en-'.Str::random(6),
            'title' => ['ne' => 'शीर्षक मात्र'],
            'status' => 'draft',
        ]);
    }
}
