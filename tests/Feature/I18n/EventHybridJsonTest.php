<?php

namespace Tests\Feature\I18n;

use App\Models\Event;
use App\Services\PublicSite\EventBoard;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on the `events` model (fan-out, Batch A).
 *
 * Bases: title, summary, body, venue. Mirrors NewsHybridJsonTest. `events`
 * carries no index on any translatable suffix column, so there is no
 * index/EXPLAIN assertion (nothing to prove — matches production reality).
 */
class EventHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    private function makeEvent(array $attributes = []): Event
    {
        return Event::create(array_merge([
            'slug' => 'evt-'.Str::random(8),
            'starts_at' => now()->addDays(10),
            'publish_status' => 'draft',
        ], $attributes));
    }

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $event = $this->makeEvent([
            'title' => ['en' => 'Hello', 'ne' => 'नमस्ते', 'ko' => '안녕'],
            'summary' => ['en' => 'Sum EN', 'ne' => 'सारांश'],
            'body' => ['en' => '<p>Body</p>', 'ne' => '<p>विवरण</p>'],
            'venue' => ['en' => 'Hall A', 'ne' => 'हल क', 'ko' => '홀'],
        ]);

        $this->assertDatabaseHas('events', [
            'id' => $event->id,
            'title_en' => 'Hello',
            'title_ne' => 'नमस्ते',
            'title_ko' => '안녕',
            'summary_en' => 'Sum EN',
            'body_en' => '<p>Body</p>',
            'venue_en' => 'Hall A',
            'venue_ko' => '홀',
        ]);

        $fresh = $event->fresh();
        $this->assertSame('Hello', $fresh->title_en);
        $this->assertSame('नमस्ते', $fresh->title_ne);
        $this->assertSame('안녕', $fresh->title_ko);
        $this->assertSame('Hall A', $fresh->venue_en);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $event = Event::factory()->create([
            'title_en' => 'Legacy Title',
            'title_ne' => 'पुरानो',
            'venue_ne' => 'स्थान ने',
        ]);

        $this->assertSame('Legacy Title', $event->title_en);
        $this->assertSame('पुरानो', $event->title_ne);
        $this->assertSame(['en' => 'Legacy Title', 'ne' => 'पुरानो'], $event->translations('title'));

        $fresh = $event->fresh();
        $this->assertSame('Legacy Title', $fresh->title_en);
        $this->assertSame('पुरानो', $fresh->title_ne);
        $this->assertSame('स्थान ने', $fresh->venue_ne);
    }

    public function test_localized_helper_resolves_locale_with_fallback(): void
    {
        $event = $this->makeEvent([
            'title' => ['en' => 'English Title', 'ne' => 'नेपाली'],
            'summary' => ['en' => 'Only EN'],
            'body' => ['en' => 'B'],
        ]);

        App::setLocale('ne');
        $this->assertSame('नेपाली', $event->localized('title'));
        $this->assertSame('Only EN', $event->localized('summary'));

        App::setLocale('en');
        $this->assertSame('English Title', $event->localized('title'));
        $this->assertSame('नेपाली', $event->localized('title', 'ne'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $event = $this->makeEvent([
            'title' => ['en' => 'T', 'ne' => 'ne'],
        ]);

        $this->assertNull($event->fresh()->title_ko);

        $event->setTranslations('title', ['ko' => '서울'])->save();

        $this->assertSame('서울', $event->fresh()->title_ko);
        $this->assertSame('T', $event->fresh()->title_en);
        $this->assertSame('ne', $event->fresh()->title_ne);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'events'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        $expected = [];
        foreach (['title', 'summary', 'body', 'venue'] as $base) {
            foreach (['en', 'ne', 'ko'] as $locale) {
                $expected[] = "{$base}_{$locale}";
            }
        }

        foreach ($expected as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_api_serialization_identical_for_en_and_ne(): void
    {
        $event = Event::factory()->published()->create([
            'title_en' => 'API Title EN',
            'title_ne' => 'एपीआई शीर्षक',
            'summary_en' => 'API summary',
            'summary_ne' => 'एपीआई सारांश',
            'body_en' => '<p>EN body</p>',
            'body_ne' => '<p>ने body</p>',
            'venue_en' => 'Venue EN',
            'venue_ne' => 'स्थान',
        ]);

        $board = app(EventBoard::class);

        $en = $board->detail($event->fresh(), 'en');
        $this->assertSame('API Title EN', $en['title']);
        $this->assertSame('API summary', $en['summary']);
        $this->assertSame('<p>EN body</p>', $en['body']);
        $this->assertSame('Venue EN', $en['venue']);

        $ne = $board->detail($event->fresh(), 'ne');
        $this->assertSame('एपीआई शीर्षक', $ne['title']);
        $this->assertSame('एपीआई सारांश', $ne['summary']);
        $this->assertSame('<p>ने body</p>', $ne['body']);
        $this->assertSame('स्थान', $ne['venue']);

        $all = $board->detail($event->fresh(), 'en', includeAllLocales: true);
        $this->assertSame('API Title EN', $all['title_all_locales']['en']);
        $this->assertSame('एपीआई शीर्षक', $all['title_all_locales']['ne']);
    }

    public function test_hydrated_suffix_read_reflects_mutation_before_save(): void
    {
        $event = Event::factory()->create(['title_en' => 'Original', 'title_ne' => 'मूल']);

        $hydrated = Event::query()->findOrFail($event->id);
        $this->assertSame('Original', $hydrated->title_en);

        $hydrated->setTranslations('title', ['en' => 'Updated']);
        $this->assertSame('Updated', $hydrated->title_en, 'in-request read must reflect the dirty JSON');
        $this->assertSame('मूल', $hydrated->title_ne, 'untouched locale preserved');

        $hydrated->save();
        $hydrated->refreshTranslatableSuffixes();
        $this->assertSame('Updated', $hydrated->title_en);
        $this->assertSame('Updated', $hydrated->fresh()->title_en);
    }

    public function test_json_bases_absent_from_array_and_json_serialization(): void
    {
        $event = Event::factory()->create(['title_en' => 'Serialize me']);

        $array = $event->fresh()->toArray();
        foreach (['title', 'summary', 'body', 'venue'] as $base) {
            $this->assertArrayNotHasKey($base, $array, "{$base} JSON base must be hidden from toArray()");
        }
        $this->assertArrayHasKey('title_en', $array);
        $this->assertSame('Serialize me', $array['title_en']);

        $this->assertStringNotContainsString('"title":', $event->fresh()->toJson());
    }

    public function test_not_null_base_without_required_locale_throws_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        $this->makeEvent([
            'title' => ['ne' => 'शीर्षक मात्र'],
        ]);
    }
}
