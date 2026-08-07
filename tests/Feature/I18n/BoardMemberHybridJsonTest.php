<?php

namespace Tests\Feature\I18n;

use App\Models\BoardMember;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage on `board_members` (bases: full_name,
 * role_title, bio, term). Mirrors the `news` pilot, plus the sortable-name
 * index test: the migration ADDs `full_name_en` + `full_name_ko` indexes on the
 * generated columns (the real sortable name column is `full_name`, not
 * `name`; the original schema carried no index on it).
 */
class BoardMemberHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $member = BoardMember::factory()->create([
            'full_name' => ['en' => 'Ram Shah', 'ne' => 'राम शाह', 'ko' => '람'],
            'role_title' => ['en' => 'Chairperson', 'ne' => 'अध्यक्ष'],
            'bio' => ['en' => 'Bio EN', 'ne' => 'परिचय'],
            'term' => ['en' => '2024-2026'],
        ]);

        $this->assertDatabaseHas('board_members', [
            'id' => $member->id,
            'full_name_en' => 'Ram Shah',
            'full_name_ne' => 'राम शाह',
            'full_name_ko' => '람',
            'role_title_en' => 'Chairperson',
            'term_en' => '2024-2026',
        ]);

        $fresh = $member->fresh();
        $this->assertSame('Ram Shah', $fresh->full_name_en);
        $this->assertSame('अध्यक्ष', $fresh->role_title_ne);
        $this->assertSame('람', $fresh->full_name_ko);
    }

    public function test_legacy_suffix_write_routes_into_json_and_is_readable(): void
    {
        $member = BoardMember::factory()->create([
            'full_name_en' => 'Legacy Name',
            'full_name_ne' => 'पुरानो नाम',
            'role_title_en' => 'Member',
        ]);

        $this->assertSame('Legacy Name', $member->full_name_en);
        $this->assertSame(['en' => 'Legacy Name', 'ne' => 'पुरानो नाम'], $member->translations('full_name'));

        $fresh = $member->fresh();
        $this->assertSame('Legacy Name', $fresh->full_name_en);
        $this->assertSame('पुरानो नाम', $fresh->full_name_ne);
        $this->assertSame('Member', $fresh->role_title_en);
    }

    public function test_localized_helper_resolves_locale_with_fallback(): void
    {
        $member = BoardMember::factory()->create([
            'full_name' => ['en' => 'Sita', 'ne' => 'सीता'],
            'bio' => ['en' => 'Only EN bio'],
        ]);

        App::setLocale('ne');
        $this->assertSame('सीता', $member->localized('full_name'));
        // bio has no `ne` -> falls back to `en`.
        $this->assertSame('Only EN bio', $member->localized('bio'));

        App::setLocale('en');
        $this->assertSame('Sita', $member->localized('full_name'));
        $this->assertSame('सीता', $member->localized('full_name', 'ne'));
    }

    public function test_en_ne_parity_via_generated_columns(): void
    {
        // Mirrors the /api/v1/board/members read path (reads the generated cols).
        $member = BoardMember::factory()->create([
            'full_name' => ['en' => 'Board EN', 'ne' => 'बोर्ड ने'],
            'role_title' => ['en' => 'Role EN', 'ne' => 'भूमिका'],
        ]);

        $fresh = $member->fresh();
        $this->assertSame('Board EN', $fresh->full_name_en);
        $this->assertSame('बोर्ड ने', $fresh->full_name_ne);
        $this->assertSame('Role EN', $fresh->role_title_en);
        $this->assertSame('भूमिका', $fresh->role_title_ne);
    }

    public function test_ko_value_surfaces_via_generated_column(): void
    {
        $member = BoardMember::factory()->create([
            'full_name' => ['en' => 'N', 'ne' => 'ने'],
            'role_title' => ['en' => 'R'],
        ]);

        $this->assertNull($member->fresh()->full_name_ko);

        $member->setTranslations('full_name', ['ko' => '서울'])->save();

        $this->assertSame('서울', $member->fresh()->full_name_ko);
        $this->assertSame('N', $member->fresh()->full_name_en);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'board_members'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach ([
            'full_name_en', 'full_name_ne', 'full_name_ko',
            'role_title_en', 'role_title_ne', 'role_title_ko',
            'bio_en', 'bio_ne', 'bio_ko',
            'term_en', 'term_ne', 'term_ko',
        ] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray(), "{$col} should be a generated column");
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }

    public function test_full_name_en_index_exists_and_is_used(): void
    {
        $indexes = collect(DB::select("SHOW INDEX FROM board_members WHERE Key_name = 'board_members_full_name_en_idx'"));
        $this->assertTrue($indexes->isNotEmpty(), 'board_members_full_name_en_idx should exist on the generated full_name_en column');

        foreach (range(1, 300) as $i) {
            BoardMember::factory()->create([
                'full_name' => ['en' => ($i % 5 === 0 ? 'Kathmandu' : 'Other').' Name '.$i],
                'role_title' => ['en' => 'R'.$i],
            ]);
        }

        $plan = collect(DB::select("EXPLAIN FORMAT=TREE SELECT id FROM board_members WHERE full_name_en LIKE 'Kathmandu%'"))
            ->map(fn ($r) => (array) $r)
            ->flatMap(fn ($r) => array_values($r))
            ->implode(' ');

        $this->assertStringContainsString('board_members_full_name_en_idx', $plan, "EXPLAIN should use the index; got: {$plan}");
    }

    public function test_order_by_full_name_en_still_works(): void
    {
        BoardMember::factory()->create(['full_name' => ['en' => 'Zeta'], 'role_title' => ['en' => 'R']]);
        BoardMember::factory()->create(['full_name' => ['en' => 'Alpha'], 'role_title' => ['en' => 'R']]);

        $names = BoardMember::query()->orderBy('full_name_en')->pluck('full_name_en')->all();
        $this->assertSame(['Alpha', 'Zeta'], $names);
    }

    public function test_json_bases_absent_from_serialization(): void
    {
        $member = BoardMember::factory()->create(['full_name_en' => 'Serialize me', 'role_title_en' => 'R']);

        $array = $member->fresh()->toArray();
        foreach (['full_name', 'role_title', 'bio', 'term'] as $base) {
            $this->assertArrayNotHasKey($base, $array, "{$base} JSON base must be hidden");
        }
        $this->assertArrayHasKey('full_name_en', $array);
        $this->assertSame('Serialize me', $array['full_name_en']);
    }

    public function test_not_null_bases_without_required_locale_throw_clear_exception(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        BoardMember::factory()->create([
            'full_name' => ['ne' => 'नाम मात्र'], // no 'en' for the NOT NULL full_name base
            'role_title' => ['en' => 'R'],
        ]);
    }
}
