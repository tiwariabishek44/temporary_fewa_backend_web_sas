<?php

namespace Tests\Feature\I18n;

use App\Models\AboutPage;
use App\Models\AboutPageValue;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on `about_page_values` (base: value).
 *
 * Each row is a tenant-authored "our values" list item. AboutPageEditor writes
 * them through the `->values()->create()` Eloquent relation, so the trait routes
 * value_en/value_ne into the canonical `value` JSON base.
 */
class AboutPageValueHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    private function page(): AboutPage
    {
        return AboutPage::factory()->create();
    }

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $value = AboutPageValue::create([
            'about_page_id' => $this->page()->id,
            'value' => ['en' => 'Integrity', 'ne' => 'इमानदारी', 'ko' => '진실성'],
            'order_index' => 10,
        ]);

        $this->assertDatabaseHas('about_page_values', [
            'id' => $value->id,
            'value_en' => 'Integrity',
            'value_ne' => 'इमानदारी',
            'value_ko' => '진실성',
        ]);

        $fresh = $value->fresh();
        $this->assertSame('Integrity', $fresh->value_en);
        $this->assertSame('इमानदारी', $fresh->value_ne);
        $this->assertSame('진실성', $fresh->value_ko);
    }

    public function test_legacy_suffix_write_routes_into_json(): void
    {
        // Mirrors AboutPageEditor::syncValues() relation create.
        $value = $this->page()->values()->create([
            'value_en' => 'Transparency',
            'value_ne' => 'पारदर्शिता',
            'order_index' => 20,
        ]);

        $this->assertSame(['en' => 'Transparency', 'ne' => 'पारदर्शिता'], $value->translations('value'));
        $fresh = $value->fresh();
        $this->assertSame('Transparency', $fresh->value_en);
        $this->assertSame('पारदर्शिता', $fresh->value_ne);
    }

    public function test_localized_helper_resolves_with_fallback(): void
    {
        $value = AboutPageValue::create(['about_page_id' => $this->page()->id, 'value' => ['en' => 'Unity', 'ne' => 'एकता'], 'order_index' => 10]);

        App::setLocale('ne');
        $this->assertSame('एकता', $value->localized('value'));
        App::setLocale('en');
        $this->assertSame('Unity', $value->localized('value'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $value = AboutPageValue::create(['about_page_id' => $this->page()->id, 'value' => ['en' => 'Respect', 'ne' => 'सम्मान'], 'order_index' => 10]);

        $this->assertNull($value->fresh()->value_ko);
        $value->setTranslations('value', ['ko' => '존중'])->save();
        $this->assertSame('존중', $value->fresh()->value_ko);
        $this->assertSame('Respect', $value->fresh()->value_en);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'about_page_values'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach (['value_en', 'value_ne', 'value_ko'] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_not_null_base_without_en_throws_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        AboutPageValue::create(['about_page_id' => $this->page()->id, 'value' => ['ne' => 'ने मात्र'], 'order_index' => 10]);
    }
}
