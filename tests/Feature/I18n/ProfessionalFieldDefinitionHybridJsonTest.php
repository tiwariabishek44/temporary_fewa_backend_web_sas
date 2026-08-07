<?php

namespace Tests\Feature\I18n;

use App\Models\ProfessionalCategory;
use App\Models\ProfessionalFieldDefinition;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on `professional_field_definitions` (base:
 * label). The nested `options[].label_en/label_ne` (select choices) are a
 * separate structure and intentionally NOT converted. `label_en` was NOT NULL.
 */
class ProfessionalFieldDefinitionHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    private function makeDef(array $overrides = []): ProfessionalFieldDefinition
    {
        return ProfessionalFieldDefinition::create(array_merge([
            'professional_category_id' => ProfessionalCategory::factory()->create()->id,
            'key' => 'field_'.Str::random(6),
            'type' => 'text',
            'required' => false,
            'public_visible' => true,
            'position' => 0,
        ], $overrides));
    }

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $def = $this->makeDef(['label' => ['en' => 'Company', 'ne' => 'कम्पनी', 'ko' => '회사']]);

        $this->assertDatabaseHas('professional_field_definitions', [
            'id' => $def->id,
            'label_en' => 'Company',
            'label_ne' => 'कम्पनी',
            'label_ko' => '회사',
        ]);

        $fresh = $def->fresh();
        $this->assertSame('Company', $fresh->label_en);
        $this->assertSame('कम्पनी', $fresh->label_ne);
        $this->assertSame('회사', $fresh->label_ko);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $def = ProfessionalFieldDefinition::factory()->create([
            'label_en' => 'Legacy',
            'label_ne' => 'पुरानो',
        ]);

        $this->assertSame(['en' => 'Legacy', 'ne' => 'पुरानो'], $def->translations('label'));

        $fresh = $def->fresh();
        $this->assertSame('Legacy', $fresh->label_en);
        $this->assertSame('पुरानो', $fresh->label_ne);
    }

    public function test_localized_helper_resolves_locale_with_fallback(): void
    {
        $bilingual = $this->makeDef(['label' => ['en' => 'English Label', 'ne' => 'नेपाली']]);
        $enOnly = $this->makeDef(['label' => ['en' => 'Only EN']]);

        App::setLocale('ne');
        $this->assertSame('नेपाली', $bilingual->localized('label'));
        $this->assertSame('Only EN', $enOnly->localized('label'));

        App::setLocale('en');
        $this->assertSame('English Label', $bilingual->localized('label'));
    }

    public function test_en_and_ne_parity_unchanged(): void
    {
        $def = ProfessionalFieldDefinition::factory()->create(['label_en' => 'Parity EN', 'label_ne' => 'समानता'])->fresh();
        $this->assertSame('Parity EN', $def->label_en);
        $this->assertSame('समानता', $def->label_ne);

        $enOnly = ProfessionalFieldDefinition::factory()->create(['label_en' => 'EN only', 'label_ne' => null])->fresh();
        $this->assertSame('EN only', $enOnly->label_en);
        $this->assertNull($enOnly->label_ne);
    }

    public function test_options_json_with_nested_labels_is_untouched(): void
    {
        // The `options` column keeps its own nested label_en/label_ne shape —
        // the conversion only affects the top-level `label` field.
        $def = $this->makeDef([
            'label' => ['en' => 'Choice', 'ne' => 'छनोट'],
            'type' => 'select',
            'options' => [['value' => 'a', 'label_en' => 'Alpha', 'label_ne' => 'अल्फा']],
        ])->fresh();

        $this->assertSame('Alpha', $def->options[0]['label_en']);
        $this->assertSame('अल्फा', $def->options[0]['label_ne']);
        $this->assertSame('Choice', $def->label_en);
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $def = $this->makeDef(['label' => ['en' => 'L', 'ne' => 'ने']]);

        $this->assertNull($def->fresh()->label_ko);

        $def->setTranslations('label', ['ko' => '서울'])->save();

        $this->assertSame('서울', $def->fresh()->label_ko);
        $this->assertSame('L', $def->fresh()->label_en);
        $this->assertSame('ने', $def->fresh()->label_ne);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'professional_field_definitions'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach (['label_en', 'label_ne', 'label_ko'] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_json_base_absent_from_serialization(): void
    {
        $def = ProfessionalFieldDefinition::factory()->create(['label_en' => 'Serialize me', 'label_ne' => 'ने'])->fresh();

        $array = $def->toArray();
        $this->assertArrayNotHasKey('label', $array, 'label JSON base must be hidden');
        $this->assertArrayHasKey('label_en', $array);
        $this->assertSame('Serialize me', $array['label_en']);
    }

    public function test_not_null_base_without_required_locale_throws_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        $this->makeDef(['label' => ['ne' => 'नाम मात्र']]);
    }
}
