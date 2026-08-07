<?php

namespace Tests\Feature\I18n;

use App\Models\RecallNotice;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on `recall_notices` (bases: title, description,
 * reason). Mirrors the `news` pilot. Note the table-specific variant: both
 * `title_en` AND `title_ne` were NOT NULL at the DB level (preserved on the
 * generated columns); the trait guard only enforces the required `en` locale.
 */
class RecallNoticeHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $notice = RecallNotice::factory()->create([
            'title' => ['en' => 'Recall EN', 'ne' => 'रिकल', 'ko' => '리콜'],
            'description' => ['en' => 'Desc EN', 'ne' => 'विवरण'],
            'reason' => ['en' => 'Reason EN', 'ne' => 'कारण'],
        ]);

        $this->assertDatabaseHas('recall_notices', [
            'id' => $notice->id,
            'title_en' => 'Recall EN',
            'title_ne' => 'रिकल',
            'title_ko' => '리콜',
            'description_en' => 'Desc EN',
            'reason_en' => 'Reason EN',
        ]);

        $fresh = $notice->fresh();
        $this->assertSame('Recall EN', $fresh->title_en);
        $this->assertSame('रिकल', $fresh->title_ne);
        $this->assertSame('리콜', $fresh->title_ko);
        $this->assertSame('कारण', $fresh->reason_ne);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        // The factory writes `_en`/`_ne` suffixes directly; the trait routes them
        // into the canonical JSON bases.
        $notice = RecallNotice::factory()->create([
            'title_en' => 'Legacy Title',
            'title_ne' => 'पुरानो',
            'description_en' => 'Legacy desc',
        ]);

        $this->assertSame('Legacy Title', $notice->title_en);
        $this->assertSame(['en' => 'Legacy Title', 'ne' => 'पुरानो'], $notice->translations('title'));

        $fresh = $notice->fresh();
        $this->assertSame('Legacy Title', $fresh->title_en);
        $this->assertSame('पुरानो', $fresh->title_ne);
        $this->assertSame('Legacy desc', $fresh->description_en);
    }

    public function test_localized_helper_resolves_locale_with_fallback(): void
    {
        $notice = RecallNotice::factory()->create([
            'title' => ['en' => 'English', 'ne' => 'नेपाली'],
            'reason' => ['en' => 'Only EN'],
        ]);

        App::setLocale('ne');
        $this->assertSame('नेपाली', $notice->localized('title'));
        // reason has no `ne` -> falls back to `en`.
        $this->assertSame('Only EN', $notice->localized('reason'));

        App::setLocale('en');
        $this->assertSame('English', $notice->localized('title'));
        $this->assertSame('नेपाली', $notice->localized('title', 'ne'));
    }

    public function test_en_ne_parity_via_generated_columns(): void
    {
        // Mirrors exactly what the public/API read surface consumes.
        $notice = RecallNotice::factory()->create([
            'title' => ['en' => 'Batch X recall', 'ne' => 'ब्याच एक्स रिकल'],
            'description' => ['en' => 'EN body', 'ne' => 'ने विवरण'],
        ]);

        $fresh = $notice->fresh();
        $this->assertSame('Batch X recall', $fresh->title_en);
        $this->assertSame('ब्याच एक्स रिकल', $fresh->title_ne);
        $this->assertSame('EN body', $fresh->description_en);
        $this->assertSame('ने विवरण', $fresh->description_ne);
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $notice = RecallNotice::factory()->create([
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
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'recall_notices'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach ([
            'title_en', 'title_ne', 'title_ko',
            'description_en', 'description_ne', 'description_ko',
            'reason_en', 'reason_ne', 'reason_ko',
        ] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_json_bases_absent_from_serialization(): void
    {
        $notice = RecallNotice::factory()->create(['title_en' => 'Serialize me']);

        $array = $notice->fresh()->toArray();
        foreach (['title', 'description', 'reason'] as $base) {
            $this->assertArrayNotHasKey($base, $array, "{$base} JSON base must be hidden");
        }
        $this->assertArrayHasKey('title_en', $array);
        $this->assertSame('Serialize me', $array['title_en']);
    }

    public function test_not_null_title_without_required_locale_throws_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        RecallNotice::factory()->create([
            'title' => ['ne' => 'शीर्षक मात्र'], // no 'en' for the NOT NULL title base
        ]);
    }
}
