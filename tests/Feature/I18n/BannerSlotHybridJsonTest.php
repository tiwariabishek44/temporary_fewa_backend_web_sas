<?php

namespace Tests\Feature\I18n;

use App\Models\BannerSlot;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on `banner_slots` (base: name).
 *
 * Slots are addressed by the unique `code`; `name` is a bilingual display label.
 * BannerSlotSeeder / AppSliderForm write via Eloquent updateOrCreate, so the
 * trait routes their name_en/name_ne writes into the JSON base.
 */
class BannerSlotHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $slot = BannerSlot::create([
            'code' => 'web_home_top',
            'name' => ['en' => 'Home Top', 'ne' => 'होम माथि', 'ko' => '홈 상단'],
            'max_items' => 3,
        ]);

        $this->assertDatabaseHas('banner_slots', [
            'id' => $slot->id,
            'name_en' => 'Home Top',
            'name_ne' => 'होम माथि',
            'name_ko' => '홈 상단',
        ]);

        $fresh = $slot->fresh();
        $this->assertSame('Home Top', $fresh->name_en);
        $this->assertSame('होम माथि', $fresh->name_ne);
        $this->assertSame('홈 상단', $fresh->name_ko);
    }

    public function test_updateorcreate_seeder_path_routes_into_json(): void
    {
        // Mirrors BannerSlotSeeder / AppSliderForm: updateOrCreate with suffix keys.
        $slot = BannerSlot::query()->updateOrCreate(
            ['code' => 'app_home_top'],
            ['name_en' => 'App Home Top', 'name_ne' => 'एप होम माथि', 'max_items' => 5, 'is_active' => true],
        );

        $this->assertSame(['en' => 'App Home Top', 'ne' => 'एप होम माथि'], $slot->translations('name'));
        $fresh = $slot->fresh();
        $this->assertSame('App Home Top', $fresh->name_en);
        $this->assertSame('एप होम माथि', $fresh->name_ne);
        // Non-translatable columns still mass-assigned (guarded/fillable mode intact).
        $this->assertSame(5, (int) $fresh->max_items);
        $this->assertSame('app_home_top', $fresh->code);
    }

    public function test_localized_helper_resolves_with_fallback(): void
    {
        $slot = BannerSlot::create(['code' => 'loc', 'name' => ['en' => 'Sidebar', 'ne' => 'साइडबार'], 'max_items' => 2]);

        App::setLocale('ne');
        $this->assertSame('साइडबार', $slot->localized('name'));
        App::setLocale('en');
        $this->assertSame('Sidebar', $slot->localized('name'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $slot = BannerSlot::create(['code' => 'ko', 'name' => ['en' => 'Dashboard Top', 'ne' => 'ड्यासबोर्ड माथि'], 'max_items' => 2]);

        $this->assertNull($slot->fresh()->name_ko);
        $slot->setTranslations('name', ['ko' => '대시보드 상단'])->save();
        $this->assertSame('대시보드 상단', $slot->fresh()->name_ko);
        $this->assertSame('Dashboard Top', $slot->fresh()->name_en);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'banner_slots'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach (['name_en', 'name_ne', 'name_ko'] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_not_null_base_without_en_throws_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        BannerSlot::create(['code' => 'no_en', 'name' => ['ne' => 'ने मात्र'], 'max_items' => 1]);
    }
}
