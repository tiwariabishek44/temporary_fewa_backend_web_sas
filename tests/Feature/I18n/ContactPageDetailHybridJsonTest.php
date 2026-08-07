<?php

namespace Tests\Feature\I18n;

use App\Models\ContactPage;
use App\Models\ContactPageDetail;
use App\Support\Content\StaticPageRepository;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on the `contact_page_details` model (fan-out,
 * Batch B). Bases: label, value (both en NOT NULL). Mirrors NewsHybridJsonTest.
 * No index existed on any translatable suffix column.
 */
class ContactPageDetailHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    private function makeDetail(array $attributes = []): ContactPageDetail
    {
        return ContactPageDetail::create(array_merge([
            'contact_page_id' => ContactPage::factory()->create()->id,
            'is_active' => true,
            'order_index' => 10,
        ], $attributes));
    }

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $detail = $this->makeDetail([
            'label' => ['en' => 'Phone', 'ne' => 'फोन', 'ko' => '전화'],
            'value' => ['en' => '+977-1-555', 'ne' => '+९७७-१-५५५'],
        ]);

        $this->assertDatabaseHas('contact_page_details', [
            'id' => $detail->id,
            'label_en' => 'Phone',
            'label_ne' => 'फोन',
            'label_ko' => '전화',
            'value_en' => '+977-1-555',
            'value_ne' => '+९७७-१-५५५',
        ]);

        $fresh = $detail->fresh();
        $this->assertSame('Phone', $fresh->label_en);
        $this->assertSame('전화', $fresh->label_ko);
        $this->assertSame('+977-1-555', $fresh->value_en);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $detail = ContactPageDetail::factory()->create([
            'label_en' => 'Legacy L',
            'label_ne' => 'पुरानो',
            'value_en' => 'Legacy V',
            'value_ne' => 'पुरानो मान',
        ]);

        $this->assertSame('Legacy L', $detail->label_en);
        $this->assertSame(['en' => 'Legacy L', 'ne' => 'पुरानो'], $detail->translations('label'));

        $fresh = $detail->fresh();
        $this->assertSame('Legacy L', $fresh->label_en);
        $this->assertSame('पुरानो मान', $fresh->value_ne);
    }

    public function test_localized_helper_resolves_locale_with_fallback(): void
    {
        $detail = $this->makeDetail([
            'label' => ['en' => 'English L', 'ne' => 'नेपाली'],
            'value' => ['en' => 'Only EN'],
        ]);

        App::setLocale('ne');
        $this->assertSame('नेपाली', $detail->localized('label'));
        $this->assertSame('Only EN', $detail->localized('value'));

        App::setLocale('en');
        $this->assertSame('English L', $detail->localized('label'));
        $this->assertSame('नेपाली', $detail->localized('label', 'ne'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $detail = $this->makeDetail([
            'label' => ['en' => 'L', 'ne' => 'ne'],
            'value' => ['en' => 'V'],
        ]);

        $this->assertNull($detail->fresh()->label_ko);

        $detail->setTranslations('label', ['ko' => '라벨'])->save();

        $this->assertSame('라벨', $detail->fresh()->label_ko);
        $this->assertSame('L', $detail->fresh()->label_en);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'contact_page_details'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach (['label_en', 'label_ne', 'label_ko', 'value_en', 'value_ne', 'value_ko'] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_repository_serialization_identical_for_en_and_ne(): void
    {
        $page = ContactPage::factory()->create(['is_published' => true]);
        ContactPageDetail::factory()->create([
            'contact_page_id' => $page->id,
            'label_en' => 'API L EN',
            'label_ne' => 'एपीआई लेबल',
            'value_en' => 'API V EN',
            'value_ne' => 'एपीआई मान',
            'is_active' => true,
        ]);

        $en = StaticPageRepository::contact('en');
        $this->assertSame('API L EN', $en['details'][0]['label']);
        $this->assertSame('API V EN', $en['details'][0]['value']);

        $ne = StaticPageRepository::contact('ne');
        $this->assertSame('एपीआई लेबल', $ne['details'][0]['label']);
        $this->assertSame('एपीआई मान', $ne['details'][0]['value']);
    }

    public function test_hydrated_suffix_read_reflects_mutation_before_save(): void
    {
        $detail = ContactPageDetail::factory()->create(['label_en' => 'Original', 'label_ne' => 'मूल']);

        $hydrated = ContactPageDetail::query()->findOrFail($detail->id);
        $this->assertSame('Original', $hydrated->label_en);

        $hydrated->setTranslations('label', ['en' => 'Updated']);
        $this->assertSame('Updated', $hydrated->label_en);
        $this->assertSame('मूल', $hydrated->label_ne);

        $hydrated->save();
        $hydrated->refreshTranslatableSuffixes();
        $this->assertSame('Updated', $hydrated->label_en);
        $this->assertSame('Updated', $hydrated->fresh()->label_en);
    }

    public function test_json_bases_absent_from_array_and_json_serialization(): void
    {
        $detail = ContactPageDetail::factory()->create(['label_en' => 'Serialize me']);

        $array = $detail->fresh()->toArray();
        foreach (['label', 'value'] as $base) {
            $this->assertArrayNotHasKey($base, $array, "{$base} JSON base must be hidden from toArray()");
        }
        $this->assertArrayHasKey('label_en', $array);
        $this->assertSame('Serialize me', $array['label_en']);

        $this->assertStringNotContainsString('"label":', $detail->fresh()->toJson());
    }

    public function test_not_null_base_without_required_locale_throws_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        $this->makeDetail([
            'label' => ['ne' => 'लेबल मात्र'],
            'value' => ['en' => 'has value'],
        ]);
    }
}
