<?php

namespace Tests\Feature\I18n;

use App\Models\FoundingMember;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on `founding_members` (bases: full_name, bio).
 * `full_name_en` is NOT NULL (guarded). No generated index.
 */
class FoundingMemberHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $member = FoundingMember::factory()->create([
            'full_name' => ['en' => 'Hari Prasad', 'ne' => 'हरि प्रसाद', 'ko' => '하리'],
            'bio' => ['en' => 'Founder bio', 'ne' => 'परिचय'],
        ]);

        $this->assertDatabaseHas('founding_members', [
            'id' => $member->id,
            'full_name_en' => 'Hari Prasad',
            'full_name_ne' => 'हरि प्रसाद',
            'full_name_ko' => '하리',
            'bio_en' => 'Founder bio',
        ]);

        $fresh = $member->fresh();
        $this->assertSame('Hari Prasad', $fresh->full_name_en);
        $this->assertSame('परिचय', $fresh->bio_ne);
        $this->assertSame('하리', $fresh->full_name_ko);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $member = FoundingMember::factory()->create([
            'full_name_en' => 'Legacy Name',
            'full_name_ne' => 'पुरानो नाम',
        ]);

        $this->assertSame('Legacy Name', $member->full_name_en);
        $this->assertSame(['en' => 'Legacy Name', 'ne' => 'पुरानो नाम'], $member->translations('full_name'));

        $fresh = $member->fresh();
        $this->assertSame('Legacy Name', $fresh->full_name_en);
        $this->assertSame('पुरानो नाम', $fresh->full_name_ne);
    }

    public function test_localized_helper_resolves_locale_with_fallback(): void
    {
        $member = FoundingMember::factory()->create([
            'full_name' => ['en' => 'Sita', 'ne' => 'सीता'],
            'bio' => ['en' => 'Only EN bio'],
        ]);

        App::setLocale('ne');
        $this->assertSame('सीता', $member->localized('full_name'));
        $this->assertSame('Only EN bio', $member->localized('bio'));

        App::setLocale('en');
        $this->assertSame('Sita', $member->localized('full_name'));
    }

    public function test_en_ne_parity_via_generated_columns(): void
    {
        $member = FoundingMember::factory()->create([
            'full_name' => ['en' => 'Name EN', 'ne' => 'नाम ने'],
            'bio' => ['en' => 'Bio EN', 'ne' => 'परिचय'],
        ]);

        $fresh = $member->fresh();
        $this->assertSame('Name EN', $fresh->full_name_en);
        $this->assertSame('नाम ने', $fresh->full_name_ne);
        $this->assertSame('Bio EN', $fresh->bio_en);
        $this->assertSame('परिचय', $fresh->bio_ne);
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $member = FoundingMember::factory()->create(['full_name' => ['en' => 'N']]);
        $this->assertNull($member->fresh()->full_name_ko);

        $member->setTranslations('full_name', ['ko' => '서울'])->save();

        $this->assertSame('서울', $member->fresh()->full_name_ko);
        $this->assertSame('N', $member->fresh()->full_name_en);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'founding_members'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach (['full_name_en', 'full_name_ne', 'full_name_ko', 'bio_en', 'bio_ne', 'bio_ko'] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_json_bases_absent_from_serialization(): void
    {
        $member = FoundingMember::factory()->create(['full_name_en' => 'Serialize me']);

        $array = $member->fresh()->toArray();
        foreach (['full_name', 'bio'] as $base) {
            $this->assertArrayNotHasKey($base, $array, "{$base} JSON base must be hidden");
        }
        $this->assertArrayHasKey('full_name_en', $array);
    }

    public function test_not_null_bases_without_required_locale_throw_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        FoundingMember::factory()->create(['full_name' => ['ne' => 'नाम मात्र']]);
    }
}
