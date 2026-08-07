<?php

namespace Tests\Feature\I18n;

use App\Models\Alert;
use App\Support\Modules\AlertCategoryCatalog;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage — `alerts` model.
 *
 * VARIANT: on `alerts` BOTH locales are NOT NULL for every base (title_en,
 * title_ne, body_en, body_ne). The generated columns preserve that; `_ko` is the
 * new nullable slot. Bases: title (VARCHAR 200), body (TEXT).
 */
class AlertHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    private function baseAttributes(array $overrides = []): array
    {
        return array_merge([
            'category' => AlertCategoryCatalog::KEY_THEFT,
            'severity' => Alert::SEVERITY_ALERT,
            'status' => Alert::STATUS_ACTIVE,
            'title' => ['en' => 'Theft Alert', 'ne' => 'चोरी सतर्कता', 'ko' => '도난 경보'],
            'body' => ['en' => '<p>Body EN</p>', 'ne' => '<p>विवरण</p>'],
        ], $overrides);
    }

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $alert = Alert::create($this->baseAttributes());

        $this->assertDatabaseHas('alerts', [
            'id' => $alert->id,
            'title_en' => 'Theft Alert',
            'title_ne' => 'चोरी सतर्कता',
            'title_ko' => '도난 경보',
            'body_en' => '<p>Body EN</p>',
            'body_ne' => '<p>विवरण</p>',
        ]);

        $fresh = $alert->fresh();
        $this->assertSame('Theft Alert', $fresh->title_en);
        $this->assertSame('चोरी सतर्कता', $fresh->title_ne);
        $this->assertSame('도난 경보', $fresh->title_ko);
        $this->assertNull($fresh->body_ko);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        // Legacy write path: suffix keys (no factory exists for Alert). The trait
        // routes each `_en`/`_ne` write into the canonical JSON base.
        $alert = Alert::create([
            'category' => AlertCategoryCatalog::KEY_THEFT,
            'severity' => Alert::SEVERITY_ALERT,
            'status' => Alert::STATUS_ACTIVE,
            'title_en' => 'Legacy Title',
            'title_ne' => 'पुरानो',
            'body_en' => 'Legacy body',
            'body_ne' => 'पुरानो विवरण',
        ]);

        $this->assertSame('Legacy Title', $alert->title_en);
        $this->assertSame(['en' => 'Legacy Title', 'ne' => 'पुरानो'], $alert->translations('title'));

        $fresh = $alert->fresh();
        $this->assertSame('Legacy Title', $fresh->title_en);
        $this->assertSame('पुरानो', $fresh->title_ne);
        $this->assertSame('Legacy body', $fresh->body_en);
    }

    public function test_localized_helpers_resolve_locale_with_fallback(): void
    {
        $alert = Alert::create($this->baseAttributes([
            'body' => ['en' => 'Only EN body', 'ne' => 'ने body'],
        ]));

        App::setLocale('ne');
        $this->assertSame('चोरी सतर्कता', $alert->localized('title'));
        $this->assertSame('चोरी सतर्कता', $alert->localizedTitle('ne'));
        $this->assertSame('ने body', $alert->localizedBody('ne'));

        App::setLocale('en');
        $this->assertSame('Theft Alert', $alert->localized('title'));
        $this->assertSame('Theft Alert', $alert->localizedTitle('en'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $alert = Alert::create($this->baseAttributes([
            'title' => ['en' => 'T', 'ne' => 'ने'],
        ]));

        $this->assertNull($alert->fresh()->title_ko);

        $alert->setTranslations('title', ['ko' => '서울'])->save();

        $this->assertSame('서울', $alert->fresh()->title_ko);
        $this->assertSame('T', $alert->fresh()->title_en);
        $this->assertSame('ने', $alert->fresh()->title_ne);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'alerts'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach (['title_en', 'title_ne', 'title_ko', 'body_en', 'body_ne', 'body_ko'] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_both_locales_not_null_preserved_on_title_and_body(): void
    {
        $rows = collect(DB::select(
            "SELECT COLUMN_NAME, IS_NULLABLE FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'alerts'
               AND COLUMN_NAME IN ('title_en','title_ne','body_en','body_ne','title_ko','body_ko')"
        ))->pluck('IS_NULLABLE', 'COLUMN_NAME');

        foreach (['title_en', 'title_ne', 'body_en', 'body_ne'] as $col) {
            $this->assertSame('NO', $rows[$col], "{$col} must remain NOT NULL");
        }
        foreach (['title_ko', 'body_ko'] as $col) {
            $this->assertSame('YES', $rows[$col], "{$col} must be nullable");
        }
    }

    public function test_json_bases_absent_from_serialization(): void
    {
        $alert = Alert::create($this->baseAttributes(['title' => ['en' => 'Serialize me', 'ne' => 'ने']]));

        $array = $alert->fresh()->toArray();
        foreach (['title', 'body'] as $base) {
            $this->assertArrayNotHasKey($base, $array, "{$base} JSON base must be hidden from toArray()");
        }
        $this->assertArrayHasKey('title_en', $array);
        $this->assertSame('Serialize me', $array['title_en']);
    }

    public function test_not_null_base_without_required_locale_throws_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        Alert::create($this->baseAttributes([
            'title' => ['ne' => 'शीर्षक मात्र'], // no 'en'
        ]));
    }
}
