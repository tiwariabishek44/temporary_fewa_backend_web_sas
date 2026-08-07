<?php

namespace Tests\Feature\I18n;

use App\Models\MemberType;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on `member_types` (bases: name, description).
 * `member_types` has no factory; rows are created via the model. No generated
 * index is added (ordered by order_index, id).
 */
class MemberTypeHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    private function make(array $attrs = []): MemberType
    {
        return MemberType::create(array_merge([
            'slug' => 'slug-'.uniqid(),
            'mode' => MemberType::MODE_CURATED,
            'name' => ['en' => 'Type EN', 'ne' => 'प्रकार'],
        ], $attrs));
    }

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $type = $this->make([
            'name' => ['en' => 'Board', 'ne' => 'कार्यसमिति', 'ko' => '이사회'],
            'description' => ['en' => 'Board desc', 'ne' => 'विवरण'],
        ]);

        $this->assertDatabaseHas('member_types', [
            'id' => $type->id,
            'name_en' => 'Board',
            'name_ne' => 'कार्यसमिति',
            'name_ko' => '이사회',
            'description_en' => 'Board desc',
        ]);

        $fresh = $type->fresh();
        $this->assertSame('Board', $fresh->name_en);
        $this->assertSame('विवरण', $fresh->description_ne);
        $this->assertSame('이사회', $fresh->name_ko);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $type = $this->make(['name_en' => 'Legacy', 'name_ne' => 'पुरानो']);

        $this->assertSame('Legacy', $type->name_en);
        $this->assertSame(['en' => 'Legacy', 'ne' => 'पुरानो'], $type->translations('name'));

        $fresh = $type->fresh();
        $this->assertSame('Legacy', $fresh->name_en);
        $this->assertSame('पुरानो', $fresh->name_ne);
    }

    public function test_localized_helper_resolves_locale_with_fallback(): void
    {
        $type = $this->make([
            'name' => ['en' => 'Registration', 'ne' => 'दर्ता'],
            'description' => ['en' => 'Only EN'],
        ]);

        App::setLocale('ne');
        $this->assertSame('दर्ता', $type->localized('name'));
        $this->assertSame('Only EN', $type->localized('description'));

        App::setLocale('en');
        $this->assertSame('Registration', $type->localized('name'));
    }

    public function test_en_ne_parity_via_generated_columns(): void
    {
        $type = $this->make(['name' => ['en' => 'Name EN', 'ne' => 'नाम ने']]);

        $fresh = $type->fresh();
        $this->assertSame('Name EN', $fresh->name_en);
        $this->assertSame('नाम ने', $fresh->name_ne);
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $type = $this->make(['name' => ['en' => 'N']]);
        $this->assertNull($type->fresh()->name_ko);

        $type->setTranslations('name', ['ko' => '서울'])->save();

        $this->assertSame('서울', $type->fresh()->name_ko);
        $this->assertSame('N', $type->fresh()->name_en);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'member_types'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach (['name_en', 'name_ne', 'name_ko', 'description_en', 'description_ne', 'description_ko'] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_json_bases_absent_from_serialization(): void
    {
        $type = $this->make(['name_en' => 'Serialize me']);

        $array = $type->fresh()->toArray();
        foreach (['name', 'description'] as $base) {
            $this->assertArrayNotHasKey($base, $array, "{$base} JSON base must be hidden");
        }
        $this->assertArrayHasKey('name_en', $array);
    }

    public function test_not_null_bases_without_required_locale_throw_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        $this->make(['name' => ['ne' => 'नाम मात्र']]);
    }
}
