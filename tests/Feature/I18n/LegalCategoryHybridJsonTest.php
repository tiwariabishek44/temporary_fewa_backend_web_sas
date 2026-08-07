<?php

namespace Tests\Feature\I18n;

use App\Models\LegalCategory;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on `legal_categories` (bases: name,
 * description). Mirrors the `news` pilot. `name_en`/`name_ne` were NOT NULL, so
 * a `name` base without an `en` value throws the trait's clear guard exception.
 */
class LegalCategoryHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $cat = LegalCategory::create([
            'slug' => 'cat-'.Str::random(6),
            'name' => ['en' => 'Bylaws', 'ne' => 'नियमावली', 'ko' => '정관'],
            'description' => ['en' => 'Desc EN', 'ne' => 'विवरण'],
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $this->assertDatabaseHas('legal_categories', [
            'id' => $cat->id,
            'name_en' => 'Bylaws',
            'name_ne' => 'नियमावली',
            'name_ko' => '정관',
            'description_en' => 'Desc EN',
            'description_ne' => 'विवरण',
        ]);

        $fresh = $cat->fresh();
        $this->assertSame('Bylaws', $fresh->name_en);
        $this->assertSame('नियमावली', $fresh->name_ne);
        $this->assertSame('정관', $fresh->name_ko);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $cat = LegalCategory::factory()->create([
            'name_en' => 'Legacy',
            'name_ne' => 'पुरानो',
            'description_en' => 'Legacy desc',
        ]);

        $this->assertSame('Legacy', $cat->name_en);
        $this->assertSame(['en' => 'Legacy', 'ne' => 'पुरानो'], $cat->translations('name'));

        $fresh = $cat->fresh();
        $this->assertSame('Legacy', $fresh->name_en);
        $this->assertSame('पुरानो', $fresh->name_ne);
        $this->assertSame('Legacy desc', $fresh->description_en);
    }

    public function test_localized_helper_and_accessor_resolve_locale_with_fallback(): void
    {
        $cat = LegalCategory::create([
            'slug' => 'loc-'.Str::random(6),
            'name' => ['en' => 'English Name', 'ne' => 'नेपाली'],
            // description only has EN -> should fall back to EN when NE requested.
            'description' => ['en' => 'Only EN'],
            'sort_order' => 0,
            'is_active' => true,
        ]);

        App::setLocale('ne');
        $this->assertSame('नेपाली', $cat->localized('name'));
        $this->assertSame('Only EN', $cat->localized('description'));
        // Existing localizedName() accessor (reads generated columns) unchanged.
        $this->assertSame('नेपाली', $cat->localizedName('ne'));

        App::setLocale('en');
        $this->assertSame('English Name', $cat->localized('name'));
        $this->assertSame('English Name', $cat->localizedName('en'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $cat = LegalCategory::create([
            'slug' => 'ko-'.Str::random(6),
            'name' => ['en' => 'N', 'ne' => 'ने'],
            'sort_order' => 0,
            'is_active' => true,
        ]);

        $this->assertNull($cat->fresh()->name_ko);

        $cat->setTranslations('name', ['ko' => '서울'])->save();

        $this->assertSame('서울', $cat->fresh()->name_ko);
        $this->assertSame('N', $cat->fresh()->name_en);
        $this->assertSame('ने', $cat->fresh()->name_ne);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'legal_categories'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach ([
            'name_en', 'name_ne', 'name_ko',
            'description_en', 'description_ne', 'description_ko',
        ] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_json_bases_absent_from_serialization(): void
    {
        $cat = LegalCategory::factory()->create(['name_en' => 'Serialize me', 'name_ne' => 'ने']);

        $array = $cat->fresh()->toArray();
        foreach (['name', 'description'] as $base) {
            $this->assertArrayNotHasKey($base, $array, "{$base} JSON base must be hidden");
        }
        $this->assertArrayHasKey('name_en', $array);
        $this->assertSame('Serialize me', $array['name_en']);
    }

    public function test_not_null_base_without_required_locale_throws_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        LegalCategory::create([
            'slug' => 'no-en-'.Str::random(6),
            'name' => ['ne' => 'नाम मात्र'],
            'sort_order' => 0,
            'is_active' => true,
        ]);
    }
}
