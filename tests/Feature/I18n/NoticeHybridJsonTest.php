<?php

namespace Tests\Feature\I18n;

use App\Models\AdminUser;
use App\Models\Notice;
use App\Services\PublicSite\NoticeBoard;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on the `notices` model (fan-out, Batch A).
 * Bases: title, body. Mirrors NewsHybridJsonTest. No index existed on any
 * translatable suffix column, so there is no index/EXPLAIN assertion.
 */
class NoticeHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    private function makeNotice(array $attributes = []): Notice
    {
        return Notice::create(array_merge([
            'publish_status' => 'draft',
            'channel_mask' => 3,
        ], $attributes));
    }

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $notice = $this->makeNotice([
            'title' => ['en' => 'Hello', 'ne' => 'नमस्ते', 'ko' => '안녕'],
            'body' => ['en' => '<p>Body</p>', 'ne' => '<p>विवरण</p>'],
        ]);

        $this->assertDatabaseHas('notices', [
            'id' => $notice->id,
            'title_en' => 'Hello',
            'title_ne' => 'नमस्ते',
            'title_ko' => '안녕',
            'body_en' => '<p>Body</p>',
            'body_ne' => '<p>विवरण</p>',
        ]);

        $fresh = $notice->fresh();
        $this->assertSame('Hello', $fresh->title_en);
        $this->assertSame('नमस्ते', $fresh->title_ne);
        $this->assertSame('안녕', $fresh->title_ko);
        $this->assertSame('<p>Body</p>', $fresh->body_en);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $notice = Notice::factory()->create([
            'title_en' => 'Legacy Title',
            'title_ne' => 'पुरानो',
            'body_ne' => '<p>विवरण ने</p>',
        ]);

        $this->assertSame('Legacy Title', $notice->title_en);
        $this->assertSame('पुरानो', $notice->title_ne);
        $this->assertSame(['en' => 'Legacy Title', 'ne' => 'पुरानो'], $notice->translations('title'));

        $fresh = $notice->fresh();
        $this->assertSame('Legacy Title', $fresh->title_en);
        $this->assertSame('पुरानो', $fresh->title_ne);
        $this->assertSame('<p>विवरण ने</p>', $fresh->body_ne);
    }

    public function test_localized_helper_resolves_locale_with_fallback(): void
    {
        $notice = $this->makeNotice([
            'title' => ['en' => 'English Title', 'ne' => 'नेपाली'],
            'body' => ['en' => 'Only EN'],
        ]);

        App::setLocale('ne');
        $this->assertSame('नेपाली', $notice->localized('title'));
        $this->assertSame('Only EN', $notice->localized('body'));

        App::setLocale('en');
        $this->assertSame('English Title', $notice->localized('title'));
        $this->assertSame('नेपाली', $notice->localized('title', 'ne'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $notice = $this->makeNotice([
            'title' => ['en' => 'T', 'ne' => 'ne'],
        ]);

        $this->assertNull($notice->fresh()->title_ko);

        $notice->setTranslations('title', ['ko' => '서울'])->save();

        $this->assertSame('서울', $notice->fresh()->title_ko);
        $this->assertSame('T', $notice->fresh()->title_en);
        $this->assertSame('ne', $notice->fresh()->title_ne);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notices'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach (['title_en', 'title_ne', 'title_ko', 'body_en', 'body_ne', 'body_ko'] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_api_serialization_identical_for_en_and_ne(): void
    {
        $notice = Notice::factory()->create([
            'title_en' => 'API Title EN',
            'title_ne' => 'एपीआई शीर्षक',
            'body_en' => '<p>EN body</p>',
            'body_ne' => '<p>ने body</p>',
            'publish_status' => 'published',
            'published_at' => now(),
        ]);

        $board = app(NoticeBoard::class);

        $en = $board->detail($notice->fresh(), 'en');
        $this->assertSame('API Title EN', $en['title']);
        $this->assertSame('<p>EN body</p>', $en['body']);

        $ne = $board->detail($notice->fresh(), 'ne');
        $this->assertSame('एपीआई शीर्षक', $ne['title']);
        $this->assertSame('<p>ने body</p>', $ne['body']);

        $all = $board->detail($notice->fresh(), 'en', includeAllLocales: true);
        $this->assertSame('API Title EN', $all['title_all_locales']['en']);
        $this->assertSame('एपीआई शीर्षक', $all['title_all_locales']['ne']);
    }

    public function test_hydrated_suffix_read_reflects_mutation_before_save(): void
    {
        $notice = Notice::factory()->create(['title_en' => 'Original', 'title_ne' => 'मूल']);

        $hydrated = Notice::query()->findOrFail($notice->id);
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
        $notice = Notice::factory()->create(['title_en' => 'Serialize me']);

        $array = $notice->fresh()->toArray();
        foreach (['title', 'body'] as $base) {
            $this->assertArrayNotHasKey($base, $array, "{$base} JSON base must be hidden from toArray()");
        }
        $this->assertArrayHasKey('title_en', $array);
        $this->assertSame('Serialize me', $array['title_en']);

        $this->assertStringNotContainsString('"title":', $notice->fresh()->toJson());
    }

    public function test_not_null_base_without_required_locale_throws_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        $this->makeNotice([
            'title' => ['ne' => 'शीर्षक मात्र'],
            'created_by' => AdminUser::factory()->create()->id,
        ]);
    }
}
