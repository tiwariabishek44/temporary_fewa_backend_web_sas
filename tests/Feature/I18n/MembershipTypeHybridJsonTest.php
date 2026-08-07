<?php

namespace Tests\Feature\I18n;

use App\Models\MembershipType;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on `membership_types` (bases: name,
 * description). Mirrors the `news`/`board_members` pilots, plus the
 * sortable-name index test: the migration ADDs `name_en` + `name_ko` indexes on
 * the generated columns because `MembershipType::scopeOrdered` (and several read
 * paths) sort on `name_en`.
 */
class MembershipTypeHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $type = MembershipType::factory()->create([
            'name' => ['en' => 'Gold', 'ne' => 'सुन', 'ko' => '골드'],
            'description' => ['en' => 'Gold tier', 'ne' => 'सुन स्तर'],
        ]);

        $this->assertDatabaseHas('membership_types', [
            'id' => $type->id,
            'name_en' => 'Gold',
            'name_ne' => 'सुन',
            'name_ko' => '골드',
            'description_en' => 'Gold tier',
        ]);

        $fresh = $type->fresh();
        $this->assertSame('Gold', $fresh->name_en);
        $this->assertSame('सुन स्तर', $fresh->description_ne);
        $this->assertSame('골드', $fresh->name_ko);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $type = MembershipType::factory()->create([
            'name_en' => 'Legacy',
            'name_ne' => 'पुरानो',
        ]);

        $this->assertSame('Legacy', $type->name_en);
        $this->assertSame(['en' => 'Legacy', 'ne' => 'पुरानो'], $type->translations('name'));

        $fresh = $type->fresh();
        $this->assertSame('Legacy', $fresh->name_en);
        $this->assertSame('पुरानो', $fresh->name_ne);
    }

    public function test_localized_helper_resolves_locale_with_fallback(): void
    {
        $type = MembershipType::factory()->create([
            'name' => ['en' => 'Regular', 'ne' => 'नियमित'],
            'description' => ['en' => 'Only EN desc'],
        ]);

        App::setLocale('ne');
        $this->assertSame('नियमित', $type->localized('name'));
        $this->assertSame('Only EN desc', $type->localized('description'));

        App::setLocale('en');
        $this->assertSame('Regular', $type->localized('name'));
        $this->assertSame('नियमित', $type->localized('name', 'ne'));
    }

    public function test_en_ne_parity_via_generated_columns(): void
    {
        $type = MembershipType::factory()->create([
            'name' => ['en' => 'Name EN', 'ne' => 'नाम ने'],
            'description' => ['en' => 'Desc EN', 'ne' => 'विवरण'],
        ]);

        $fresh = $type->fresh();
        $this->assertSame('Name EN', $fresh->name_en);
        $this->assertSame('नाम ने', $fresh->name_ne);
        $this->assertSame('Desc EN', $fresh->description_en);
        $this->assertSame('विवरण', $fresh->description_ne);
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $type = MembershipType::factory()->create(['name' => ['en' => 'N', 'ne' => 'ने']]);

        $this->assertNull($type->fresh()->name_ko);

        $type->setTranslations('name', ['ko' => '서울'])->save();

        $this->assertSame('서울', $type->fresh()->name_ko);
        $this->assertSame('N', $type->fresh()->name_en);
    }

    public function test_staleness_contract_before_and_after_save(): void
    {
        $type = MembershipType::factory()->create(['name' => ['en' => 'Old']]);
        $type = $type->fresh();

        $type->setTranslations('name', ['en' => 'New']);
        // Reflects new value before save while base is dirty.
        $this->assertSame('New', $type->name_en);

        $type->save();
        $type->refreshTranslatableSuffixes();
        $this->assertSame('New', $type->name_en);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'membership_types'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach ([
            'name_en', 'name_ne', 'name_ko',
            'description_en', 'description_ne', 'description_ko',
        ] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_name_en_index_exists_and_is_used(): void
    {
        $indexes = collect(DB::select("SHOW INDEX FROM membership_types WHERE Key_name = 'membership_types_name_en_idx'"));
        $this->assertTrue($indexes->isNotEmpty(), 'membership_types_name_en_idx should exist on the generated name_en column');

        $rows = [];
        foreach (range(1, 300) as $i) {
            $rows[] = [
                'code_numeric' => str_pad((string) $i, 4, '0', STR_PAD_LEFT),
                // raw writer -> write the canonical JSON base column, never a _en suffix.
                'name' => json_encode(['en' => ($i % 5 === 0 ? 'Kathmandu' : 'Other').' '.$i], JSON_UNESCAPED_UNICODE),
                'default_renewal_charge' => 0,
                'period_months' => 12,
                'order_index' => $i,
                'is_active' => 1,
                'is_lifetime' => 0,
                'payment_mode' => 'free',
                'auto_approve' => 0,
                'auto_renew_free' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }
        DB::table('membership_types')->insert($rows);

        $plan = collect(DB::select("EXPLAIN FORMAT=TREE SELECT id FROM membership_types WHERE name_en LIKE 'Kathmandu%'"))
            ->map(fn ($r) => (array) $r)
            ->flatMap(fn ($r) => array_values($r))
            ->implode(' ');

        $this->assertStringContainsString('membership_types_name_en_idx', $plan, "EXPLAIN should use the index; got: {$plan}");
    }

    public function test_order_by_name_en_still_works(): void
    {
        MembershipType::factory()->create(['name' => ['en' => 'Zeta']]);
        MembershipType::factory()->create(['name' => ['en' => 'Alpha']]);

        $names = MembershipType::query()->whereIn('name_en', ['Zeta', 'Alpha'])->orderBy('name_en')->pluck('name_en')->all();
        $this->assertSame(['Alpha', 'Zeta'], $names);
    }

    public function test_json_bases_absent_from_serialization(): void
    {
        $type = MembershipType::factory()->create(['name_en' => 'Serialize me']);

        $array = $type->fresh()->toArray();
        foreach (['name', 'description'] as $base) {
            $this->assertArrayNotHasKey($base, $array, "{$base} JSON base must be hidden");
        }
        $this->assertArrayHasKey('name_en', $array);
        $this->assertSame('Serialize me', $array['name_en']);
    }

    public function test_not_null_bases_without_required_locale_throw_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        MembershipType::factory()->create([
            'name' => ['ne' => 'नाम मात्र'], // no 'en' for the NOT NULL name base
        ]);
    }
}
