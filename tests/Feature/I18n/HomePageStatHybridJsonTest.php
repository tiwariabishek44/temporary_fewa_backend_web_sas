<?php

namespace Tests\Feature\I18n;

use App\Models\HomePage;
use App\Models\HomePageStat;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on `home_page_stats` (base: description).
 *
 * Only `description` is translatable — `stat_value` (the numeric figure) is left
 * untouched. Both `description_en`/`description_ne` were nullable, so no NOT NULL
 * guard applies. HomePageEditor writes via the `->stats()->create/update` relation.
 */
class HomePageStatHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    private function page(): HomePage
    {
        return HomePage::factory()->create();
    }

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $stat = HomePageStat::create([
            'home_page_id' => $this->page()->id,
            'stat_value' => '1200+',
            'description' => ['en' => 'Members', 'ne' => 'सदस्यहरू', 'ko' => '회원'],
            'order_index' => 10,
        ]);

        $this->assertDatabaseHas('home_page_stats', [
            'id' => $stat->id,
            'stat_value' => '1200+',
            'description_en' => 'Members',
            'description_ne' => 'सदस्यहरू',
            'description_ko' => '회원',
        ]);

        $fresh = $stat->fresh();
        $this->assertSame('1200+', $fresh->stat_value);
        $this->assertSame('Members', $fresh->description_en);
        $this->assertSame('सदस्यहरू', $fresh->description_ne);
        $this->assertSame('회원', $fresh->description_ko);
    }

    public function test_legacy_suffix_write_routes_into_json(): void
    {
        // HomePageStatFactory writes description_en/description_ne directly.
        $stat = HomePageStat::factory()->create([
            'description_en' => 'Districts',
            'description_ne' => 'जिल्लाहरू',
        ]);

        $this->assertSame(['en' => 'Districts', 'ne' => 'जिल्लाहरू'], $stat->translations('description'));
        $fresh = $stat->fresh();
        $this->assertSame('Districts', $fresh->description_en);
        $this->assertSame('जिल्लाहरू', $fresh->description_ne);
    }

    public function test_description_ne_null_is_sql_null_not_literal_string(): void
    {
        // BUG-1 guard: a null ne must extract to SQL NULL, never the string 'null'.
        $stat = HomePageStat::factory()->create([
            'description_en' => 'Only EN',
            'description_ne' => null,
        ]);

        $fresh = $stat->fresh();
        $this->assertSame('Only EN', $fresh->description_en);
        $this->assertNull($fresh->description_ne);
        $this->assertDatabaseHas('home_page_stats', ['id' => $stat->id, 'description_ne' => null]);
    }

    public function test_localized_helper_resolves_with_fallback(): void
    {
        $stat = HomePageStat::create(['home_page_id' => $this->page()->id, 'stat_value' => '50', 'description' => ['en' => 'Years', 'ne' => 'वर्ष'], 'order_index' => 10]);

        App::setLocale('ne');
        $this->assertSame('वर्ष', $stat->localized('description'));
        App::setLocale('en');
        $this->assertSame('Years', $stat->localized('description'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $stat = HomePageStat::create(['home_page_id' => $this->page()->id, 'stat_value' => '9', 'description' => ['en' => 'Awards', 'ne' => 'पुरस्कार'], 'order_index' => 10]);

        $this->assertNull($stat->fresh()->description_ko);
        $stat->setTranslations('description', ['ko' => '수상'])->save();
        $this->assertSame('수상', $stat->fresh()->description_ko);
        $this->assertSame('Awards', $stat->fresh()->description_en);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'home_page_stats'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach (['description_en', 'description_ne', 'description_ko'] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }

        // stat_value stays a plain column (not JSONified).
        $this->assertArrayNotHasKey('stat_value', $generated->toArray());
    }
}
