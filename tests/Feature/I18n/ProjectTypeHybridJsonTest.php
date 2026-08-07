<?php

namespace Tests\Feature\I18n;

use App\Models\ProjectType;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on `project_types` (base: label). `label_en`
 * was NOT NULL — a `label` base without `en` throws the guard.
 */
class ProjectTypeHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $type = ProjectType::create([
            'label' => ['en' => 'Infrastructure', 'ne' => 'पूर्वाधार', 'ko' => '인프라'],
            'is_active' => true,
        ]);

        $this->assertDatabaseHas('project_types', [
            'id' => $type->id,
            'label_en' => 'Infrastructure',
            'label_ne' => 'पूर्वाधार',
            'label_ko' => '인프라',
        ]);

        $fresh = $type->fresh();
        $this->assertSame('Infrastructure', $fresh->label_en);
        $this->assertSame('पूर्वाधार', $fresh->label_ne);
        $this->assertSame('인프라', $fresh->label_ko);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $type = ProjectType::create([
            'label_en' => 'Legacy',
            'label_ne' => 'पुरानो',
            'is_active' => true,
        ]);

        $this->assertSame(['en' => 'Legacy', 'ne' => 'पुरानो'], $type->translations('label'));

        $fresh = $type->fresh();
        $this->assertSame('Legacy', $fresh->label_en);
        $this->assertSame('पुरानो', $fresh->label_ne);
    }

    public function test_localized_helper_and_accessor_resolve_locale_with_fallback(): void
    {
        $bilingual = ProjectType::create([
            'label' => ['en' => 'English Label', 'ne' => 'नेपाली'],
            'is_active' => true,
        ]);
        $enOnly = ProjectType::create(['label' => ['en' => 'Only EN'], 'is_active' => true]);

        App::setLocale('ne');
        $this->assertSame('नेपाली', $bilingual->localized('label'));
        $this->assertSame('Only EN', $enOnly->localized('label'));
        // Existing localizedLabel() accessor (reads generated columns) unchanged.
        $this->assertSame('नेपाली', $bilingual->localizedLabel('ne'));

        App::setLocale('en');
        $this->assertSame('English Label', $bilingual->localized('label'));
        $this->assertSame('English Label', $bilingual->localizedLabel('en'));
    }

    public function test_en_and_ne_parity_unchanged(): void
    {
        $type = ProjectType::create(['label_en' => 'Parity EN', 'label_ne' => 'समानता', 'is_active' => true])->fresh();
        $this->assertSame('Parity EN', $type->label_en);
        $this->assertSame('समानता', $type->label_ne);

        $enOnly = ProjectType::create(['label_en' => 'EN only', 'label_ne' => null, 'is_active' => true])->fresh();
        $this->assertSame('EN only', $enOnly->label_en);
        $this->assertNull($enOnly->label_ne);
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $type = ProjectType::create(['label' => ['en' => 'L', 'ne' => 'ने'], 'is_active' => true]);

        $this->assertNull($type->fresh()->label_ko);

        $type->setTranslations('label', ['ko' => '서울'])->save();

        $this->assertSame('서울', $type->fresh()->label_ko);
        $this->assertSame('L', $type->fresh()->label_en);
        $this->assertSame('ने', $type->fresh()->label_ne);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'project_types'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach (['label_en', 'label_ne', 'label_ko'] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_json_base_absent_from_serialization(): void
    {
        $type = ProjectType::create(['label_en' => 'Serialize me', 'label_ne' => 'ने', 'is_active' => true])->fresh();

        $array = $type->toArray();
        $this->assertArrayNotHasKey('label', $array, 'label JSON base must be hidden');
        $this->assertArrayHasKey('label_en', $array);
        $this->assertSame('Serialize me', $array['label_en']);
    }

    public function test_not_null_base_without_required_locale_throws_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        ProjectType::create(['label' => ['ne' => 'नाम मात्र'], 'is_active' => true]);
    }
}
