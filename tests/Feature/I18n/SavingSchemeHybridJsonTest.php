<?php

namespace Tests\Feature\I18n;

use App\Http\Resources\SavingSchemeResource;
use App\Models\SavingScheme;
use App\Models\SavingSchemeCategory;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage — `saving_schemes` (bases: name,
 * deposit_terms, description). BOTH name_en AND name_ne are NOT NULL, so every
 * factory/create must carry a `ne` name. Mirrors the `news` pilot test.
 */
class SavingSchemeHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    private function makeScheme(array $overrides = []): SavingScheme
    {
        $categoryId = SavingSchemeCategory::factory()->create()->id;

        return SavingScheme::create(array_merge([
            'saving_scheme_category_id' => $categoryId,
            'name' => ['en' => 'Gold Plan', 'ne' => 'सुन योजना', 'ko' => '골드'],
            'deposit_terms' => ['en' => '5 years', 'ne' => '५ वर्ष'],
            'description' => ['en' => 'Desc EN', 'ne' => 'विवरण'],
            'interest_rate' => 10,
            'status' => SavingScheme::STATUS_ACTIVE,
            'is_published' => true,
            'published_at' => now(),
        ], $overrides));
    }

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $scheme = $this->makeScheme();

        $this->assertDatabaseHas('saving_schemes', [
            'id' => $scheme->id,
            'name_en' => 'Gold Plan',
            'name_ne' => 'सुन योजना',
            'name_ko' => '골드',
            'deposit_terms_en' => '5 years',
            'description_en' => 'Desc EN',
        ]);

        $fresh = $scheme->fresh();
        $this->assertSame('Gold Plan', $fresh->name_en);
        $this->assertSame('सुन योजना', $fresh->name_ne);
        $this->assertSame('골드', $fresh->name_ko);
        $this->assertSame('5 years', $fresh->deposit_terms_en);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $scheme = SavingScheme::factory()->create([
            'name_en' => 'Legacy Name',
            'name_ne' => 'पुरानो',
            'description_ne' => 'विवरण ने',
        ]);

        $this->assertSame('Legacy Name', $scheme->name_en);
        $this->assertSame('पुरानो', $scheme->name_ne);
        $this->assertSame(['en' => 'Legacy Name', 'ne' => 'पुरानो'], $scheme->translations('name'));

        $fresh = $scheme->fresh();
        $this->assertSame('Legacy Name', $fresh->name_en);
        $this->assertSame('पुरानो', $fresh->name_ne);
        $this->assertSame('विवरण ने', $fresh->description_ne);
    }

    public function test_localized_helper_resolves_locale_with_fallback(): void
    {
        // `description` is nullable so it can carry a fallback-only value.
        $scheme = $this->makeScheme([
            'name' => ['en' => 'English Name', 'ne' => 'नेपाली'],
            'description' => ['en' => 'Only EN'],
        ]);

        App::setLocale('ne');
        $this->assertSame('नेपाली', $scheme->localized('name'));
        $this->assertSame('Only EN', $scheme->localized('description'));

        App::setLocale('en');
        $this->assertSame('English Name', $scheme->localized('name'));
        $this->assertSame('नेपाली', $scheme->localized('name', 'ne'));
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $scheme = $this->makeScheme(['name' => ['en' => 'N', 'ne' => 'ने']]);

        $this->assertNull($scheme->fresh()->name_ko);

        $scheme->setTranslations('name', ['ko' => '서울'])->save();

        $this->assertSame('서울', $scheme->fresh()->name_ko);
        $this->assertSame('N', $scheme->fresh()->name_en);
        $this->assertSame('ने', $scheme->fresh()->name_ne);
    }

    public function test_generated_columns_are_real_queryable_columns(): void
    {
        $scheme = $this->makeScheme(['name' => ['en' => 'Findable', 'ne' => 'खोज्न']]);

        $this->assertTrue(
            SavingScheme::query()->where('name_en', 'Findable')->whereKey($scheme->id)->exists()
        );
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'saving_schemes'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach ([
            'name_en', 'name_ne', 'name_ko',
            'deposit_terms_en', 'deposit_terms_ne', 'deposit_terms_ko',
            'description_en', 'description_ne', 'description_ko',
        ] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_resource_serialization_identical_for_en_and_ne(): void
    {
        $scheme = $this->makeScheme([
            'name' => ['en' => 'API Name EN', 'ne' => 'एपीआई नाम'],
            'deposit_terms' => ['en' => 'Terms EN', 'ne' => 'सर्तहरू'],
            'description' => ['en' => 'Desc EN', 'ne' => 'विवरण ने'],
        ])->fresh();

        $payload = (new SavingSchemeResource($scheme))->toArray(request());

        $this->assertSame('API Name EN', $payload['name_en']);
        $this->assertSame('एपीआई नाम', $payload['name_ne']);
        $this->assertSame('Terms EN', $payload['deposit_terms_en']);
        $this->assertSame('सर्तहरू', $payload['deposit_terms_ne']);
        $this->assertSame('Desc EN', $payload['description_en']);
        $this->assertSame('विवरण ने', $payload['description_ne']);
    }

    public function test_hydrated_suffix_read_reflects_mutation_before_save(): void
    {
        $scheme = $this->makeScheme(['name' => ['en' => 'Original', 'ne' => 'मूल']]);

        $hydrated = SavingScheme::query()->findOrFail($scheme->id);
        $this->assertSame('Original', $hydrated->name_en);

        $hydrated->setTranslations('name', ['en' => 'Updated']);
        $this->assertSame('Updated', $hydrated->name_en);
        $this->assertSame('मूल', $hydrated->name_ne);

        $hydrated->save();
        $hydrated->refreshTranslatableSuffixes();
        $this->assertSame('Updated', $hydrated->name_en);
        $this->assertSame('Updated', $hydrated->fresh()->name_en);
    }

    public function test_json_bases_absent_from_array_serialization(): void
    {
        $scheme = $this->makeScheme()->fresh();

        $array = $scheme->toArray();
        foreach (['name', 'deposit_terms', 'description'] as $base) {
            $this->assertArrayNotHasKey($base, $array, "{$base} JSON base must be hidden from toArray()");
        }
        $this->assertArrayHasKey('name_en', $array);
        $this->assertSame('Gold Plan', $array['name_en']);
    }

    public function test_not_null_base_without_required_locale_throws_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        $this->makeScheme(['name' => ['ne' => 'नाम मात्र']]);
    }
}
