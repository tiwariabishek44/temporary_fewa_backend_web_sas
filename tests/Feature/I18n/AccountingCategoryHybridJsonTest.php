<?php

namespace Tests\Feature\I18n;

use App\Models\AccountingCategory;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on `accounting_categories` (base: name).
 * `name_en` was NOT NULL — a `name` base without `en` throws the guard.
 */
class AccountingCategoryHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $cat = AccountingCategory::create([
            'type' => AccountingCategory::TYPE_INCOME,
            'slug' => 'cat-'.Str::random(6),
            'name' => ['en' => 'Donations', 'ne' => 'दान', 'ko' => '기부'],
            'order_index' => 10,
            'is_active' => true,
        ]);

        $this->assertDatabaseHas('accounting_categories', [
            'id' => $cat->id,
            'name_en' => 'Donations',
            'name_ne' => 'दान',
            'name_ko' => '기부',
        ]);

        $fresh = $cat->fresh();
        $this->assertSame('Donations', $fresh->name_en);
        $this->assertSame('दान', $fresh->name_ne);
        $this->assertSame('기부', $fresh->name_ko);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $cat = AccountingCategory::factory()->create([
            'name_en' => 'Legacy',
            'name_ne' => 'पुरानो',
        ]);

        $this->assertSame(['en' => 'Legacy', 'ne' => 'पुरानो'], $cat->translations('name'));

        $fresh = $cat->fresh();
        $this->assertSame('Legacy', $fresh->name_en);
        $this->assertSame('पुरानो', $fresh->name_ne);
    }

    public function test_localized_helper_resolves_locale_with_fallback(): void
    {
        $bilingual = AccountingCategory::factory()->create(['name_en' => 'English Name', 'name_ne' => 'नेपाली']);
        $enOnly = AccountingCategory::factory()->create(['name_en' => 'Only EN', 'name_ne' => null]);

        App::setLocale('ne');
        $this->assertSame('नेपाली', $bilingual->localized('name'));
        $this->assertSame('Only EN', $enOnly->localized('name'));

        App::setLocale('en');
        $this->assertSame('English Name', $bilingual->localized('name'));
    }

    public function test_en_and_ne_parity_unchanged(): void
    {
        $cat = AccountingCategory::factory()->create(['name_en' => 'Parity EN', 'name_ne' => 'समानता'])->fresh();
        $this->assertSame('Parity EN', $cat->name_en);
        $this->assertSame('समानता', $cat->name_ne);

        $enOnly = AccountingCategory::factory()->create(['name_en' => 'EN only', 'name_ne' => null])->fresh();
        $this->assertSame('EN only', $enOnly->name_en);
        $this->assertNull($enOnly->name_ne);
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $cat = AccountingCategory::factory()->create(['name_en' => 'N', 'name_ne' => 'ने']);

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
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'accounting_categories'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach (['name_en', 'name_ne', 'name_ko'] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_json_base_absent_from_serialization(): void
    {
        $cat = AccountingCategory::factory()->create(['name_en' => 'Serialize me', 'name_ne' => 'ने'])->fresh();

        $array = $cat->toArray();
        $this->assertArrayNotHasKey('name', $array, 'name JSON base must be hidden');
        $this->assertArrayHasKey('name_en', $array);
        $this->assertSame('Serialize me', $array['name_en']);
    }

    public function test_not_null_base_without_required_locale_throws_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        AccountingCategory::create([
            'type' => AccountingCategory::TYPE_EXPENSE,
            'slug' => 'no-en-'.Str::random(6),
            'name' => ['ne' => 'नाम मात्र'],
            'order_index' => 0,
            'is_active' => true,
        ]);
    }
}
