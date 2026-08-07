<?php

namespace Tests\Feature\I18n;

use App\Models\Notification;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage — `notifications` (bases: title, body).
 * Both bases are NULLABLE (system notifications may omit a title/body).
 */
class NotificationHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $n = Notification::create([
            'type' => 'notice_published',
            'channel_mask' => 3,
            'title' => ['en' => 'Hello', 'ne' => 'नमस्ते', 'ko' => '안녕'],
            'body' => ['en' => 'Body EN', 'ne' => 'विवरण'],
        ]);

        $this->assertDatabaseHas('notifications', [
            'id' => $n->id,
            'title_en' => 'Hello',
            'title_ne' => 'नमस्ते',
            'title_ko' => '안녕',
            'body_en' => 'Body EN',
            'body_ne' => 'विवरण',
        ]);

        $fresh = $n->fresh();
        $this->assertSame('Hello', $fresh->title_en);
        $this->assertSame('नमस्ते', $fresh->title_ne);
        $this->assertSame('안녕', $fresh->title_ko);
    }

    public function test_legacy_suffix_write_routes_into_json(): void
    {
        // The notification dispatcher + listeners build `title_en`/`body_en`
        // payloads and create via the Eloquent model — the trait routes those
        // suffix writes into the canonical JSON base.
        $n = Notification::factory()->create([
            'title_en' => 'Legacy Title',
            'title_ne' => 'पुरानो',
            'body_en' => 'Legacy Body',
        ]);

        $this->assertSame('Legacy Title', $n->title_en);
        $this->assertSame(['en' => 'Legacy Title', 'ne' => 'पुरानो'], $n->translations('title'));

        $fresh = $n->fresh();
        $this->assertSame('Legacy Title', $fresh->title_en);
        $this->assertSame('पुरानो', $fresh->title_ne);
        $this->assertSame('Legacy Body', $fresh->body_en);
    }

    public function test_localized_title_and_body_read_generated_columns(): void
    {
        $n = Notification::create([
            'type' => 'notice_published',
            'channel_mask' => 3,
            'title' => ['en' => 'English', 'ne' => 'नेपाली'],
            'body' => ['en' => 'Only EN'],
        ])->fresh();

        $this->assertSame('नेपाली', $n->localizedTitle('ne'));
        $this->assertSame('English', $n->localizedTitle('en'));
        // body has no `ne` -> localizedBody falls back to en.
        $this->assertSame('Only EN', $n->localizedBody('ne'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $n = Notification::create([
            'type' => 'notice_published',
            'channel_mask' => 3,
            'title' => ['en' => 'T'],
        ]);

        $this->assertNull($n->fresh()->title_ko);

        $n->setTranslations('title', ['ko' => '서울'])->save();

        $this->assertSame('서울', $n->fresh()->title_ko);
        $this->assertSame('T', $n->fresh()->title_en);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notifications'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach (['title_en', 'title_ne', 'title_ko', 'body_en', 'body_ne', 'body_ko'] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_json_bases_absent_from_serialization(): void
    {
        $n = Notification::factory()->create(['title_en' => 'Serialize me'])->fresh();

        $array = $n->toArray();
        $this->assertArrayNotHasKey('title', $array);
        $this->assertArrayNotHasKey('body', $array);
        $this->assertArrayHasKey('title_en', $array);
        $this->assertSame('Serialize me', $array['title_en']);
    }
}
