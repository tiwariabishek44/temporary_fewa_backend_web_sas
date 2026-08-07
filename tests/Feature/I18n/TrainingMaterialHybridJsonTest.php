<?php

namespace Tests\Feature\I18n;

use App\Models\Training;
use App\Models\TrainingMaterial;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage — `training_materials` (Batch C4, child
 * repeater of Training). Single base: label (VARCHAR 200). `label_en` is NOT
 * NULL (a material must be labelled); `label_ne` is nullable — so the
 * NULL-label-ne case exercises the null-safe generated expression. KO is not
 * surfaced in the Training editor's materials repeater (EN/NE only); still
 * storable via setTranslations / the JSON base.
 */
class TrainingMaterialHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    private function makeMaterial(array $attrs = []): TrainingMaterial
    {
        return TrainingMaterial::create(array_merge([
            'training_id' => Training::factory()->create()->id,
            'type' => TrainingMaterial::TYPE_LINK,
            'url' => 'https://example.test/doc',
            'order_index' => 0,
        ], $attrs));
    }

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $material = $this->makeMaterial([
            'label' => ['en' => 'Slides', 'ne' => 'स्लाइड', 'ko' => '슬라이드'],
        ]);

        $this->assertDatabaseHas('training_materials', [
            'id' => $material->id,
            'label_en' => 'Slides',
            'label_ne' => 'स्लाइड',
            'label_ko' => '슬라이드',
        ]);

        $fresh = $material->fresh();
        $this->assertSame('Slides', $fresh->label_en);
        $this->assertSame('स्लाइड', $fresh->label_ne);
        $this->assertSame('슬라이드', $fresh->label_ko);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        // Mirrors TrainingForm, which persists `label_en` / `label_ne` via the
        // model — routed into the JSON base.
        $material = $this->makeMaterial([
            'label_en' => 'Legacy Label',
            'label_ne' => 'पुरानो',
        ]);

        $this->assertSame(['en' => 'Legacy Label', 'ne' => 'पुरानो'], $material->translations('label'));

        $fresh = $material->fresh();
        $this->assertSame('Legacy Label', $fresh->label_en);
        $this->assertSame('पुरानो', $fresh->label_ne);
    }

    public function test_localized_label_resolves_locale_with_fallback(): void
    {
        $material = $this->makeMaterial(['label' => ['en' => 'Only EN']]);

        App::setLocale('ne');
        $this->assertSame('Only EN', $material->localized('label'));
        $this->assertSame('Only EN', $material->localizedLabel('ne'));

        $bilingual = $this->makeMaterial(['label' => ['en' => 'EN', 'ne' => 'ने']]);
        $this->assertSame('ने', $bilingual->localizedLabel('ne'));
        $this->assertSame('EN', $bilingual->localizedLabel('en'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $material = $this->makeMaterial(['label' => ['en' => 'L', 'ne' => 'ने']]);

        $this->assertNull($material->fresh()->label_ko);

        $material->setTranslations('label', ['ko' => '서울'])->save();

        $this->assertSame('서울', $material->fresh()->label_ko);
        $this->assertSame('L', $material->fresh()->label_en);
        $this->assertSame('ने', $material->fresh()->label_ne);
    }

    public function test_null_label_ne_extracts_to_sql_null_not_literal_string(): void
    {
        // label_en present, label_ne absent → label_ne must be SQL NULL, never 'null'.
        $material = $this->makeMaterial(['label_en' => 'Has EN']);

        $fresh = $material->fresh();
        $this->assertSame('Has EN', $fresh->label_en);
        $this->assertNull($fresh->label_ne, 'A missing ne key must extract to SQL NULL');

        $raw = DB::table('training_materials')->where('id', $material->id)->first();
        $this->assertSame('Has EN', $raw->label_en);
        $this->assertNull($raw->label_ne);
    }

    public function test_not_null_base_without_required_locale_throws_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        $this->makeMaterial(['label' => ['ne' => 'नेपाली मात्र']]);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA, IS_NULLABLE FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'training_materials'
               AND EXTRA LIKE '%GENERATED%'"
        ))->keyBy('COLUMN_NAME');

        foreach (['label_en', 'label_ne', 'label_ko'] as $col) {
            $this->assertTrue($generated->has($col), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]->EXTRA);
        }

        // label_en preserves its original NOT NULL contract.
        $this->assertSame('NO', $generated['label_en']->IS_NULLABLE);
        $this->assertSame('YES', $generated['label_ne']->IS_NULLABLE);
    }

    public function test_json_base_absent_from_serialization(): void
    {
        $material = $this->makeMaterial(['label_en' => 'Serialize me'])->fresh();

        $array = $material->toArray();
        $this->assertArrayNotHasKey('label', $array, 'label JSON base must be hidden from toArray()');
        $this->assertArrayHasKey('label_en', $array);
        $this->assertSame('Serialize me', $array['label_en']);
    }
}
