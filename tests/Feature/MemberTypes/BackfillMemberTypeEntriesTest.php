<?php

namespace Tests\Feature\MemberTypes;

use App\Console\Commands\BackfillMemberTypeEntries;
use App\Models\BoardMember;
use App\Models\FoundingMember;
use App\Models\MemberType;
use App\Models\MemberTypeEntry;
use Illuminate\Support\Carbon;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Tests the per-tenant backfill core (BackfillMemberTypeEntries::backfillTenant),
 * which migrates legacy board_members / founding_members rows into
 * member_type_entries under the curated 'board' / 'founding' member types.
 *
 * Tenant iteration (the tenancy()->initialize switch) is not exercised here —
 * the test DB already IS a single tenant DB context — so we call the extracted
 * public backfillTenant() method directly, mirroring how the accounting
 * backfill test drives its service directly.
 */
class BackfillMemberTypeEntriesTest extends TestCase
{
    use RefreshDatabase;

    private function command(): BackfillMemberTypeEntries
    {
        return app(BackfillMemberTypeEntries::class);
    }

    private function makeBoardMember(array $overrides = []): BoardMember
    {
        return BoardMember::create(array_merge([
            'full_name_en' => 'Asha Sharma',
            'full_name_ne' => 'आशा शर्मा',
            'role_title_en' => 'Chairperson',
            'role_title_ne' => 'अध्यक्ष',
            'photo_path' => 'board/asha.jpg',
            'bio_en' => 'Leads the board.',
            'bio_ne' => 'समितिको नेतृत्व गर्छिन्।',
            'order_index' => 5,
            'is_active' => true,
            'publish_status' => 'published',
            'published_at' => Carbon::parse('2026-01-02 09:00:00'),
        ], $overrides));
    }

    private function makeFoundingMember(array $overrides = []): FoundingMember
    {
        return FoundingMember::create(array_merge([
            'full_name_en' => 'Ram Thapa',
            'full_name_ne' => 'राम थापा',
            'photo_path' => 'founding/ram.jpg',
            'bio_en' => 'A founding member.',
            'bio_ne' => 'संस्थापक सदस्य।',
            'order_index' => 3,
            'is_active' => true,
            'publish_status' => 'draft',
            'published_at' => null,
        ], $overrides));
    }

    // -------------------------------------------------------------------------
    // Types are ensured before backfill
    // -------------------------------------------------------------------------

    public function test_backfill_ensures_board_and_founding_types_exist(): void
    {
        $this->assertSame(0, MemberType::query()->whereIn('slug', ['board', 'founding'])->count());

        $this->command()->backfillTenant(false);

        $this->assertNotNull(MemberType::query()->where('slug', 'board')->first());
        $this->assertNotNull(MemberType::query()->where('slug', 'founding')->first());
    }

    // -------------------------------------------------------------------------
    // Board member → entry mapping
    // -------------------------------------------------------------------------

    public function test_board_member_maps_to_entry_with_full_values_and_metadata(): void
    {
        $board = $this->makeBoardMember();

        $this->command()->backfillTenant(false);

        $boardType = MemberType::query()->where('slug', 'board')->firstOrFail();
        $entry = MemberTypeEntry::query()
            ->where('member_type_id', $boardType->id)
            ->where('values->_source_id', $board->id)
            ->firstOrFail();

        $this->assertSame('Asha Sharma', $entry->values['name_en']);
        $this->assertSame('आशा शर्मा', $entry->values['name_ne']);
        $this->assertSame('Chairperson', $entry->values['role_title_en']);
        $this->assertSame('अध्यक्ष', $entry->values['role_title_ne']);
        $this->assertSame('Leads the board.', $entry->values['bio_en']);
        $this->assertSame('समितिको नेतृत्व गर्छिन्।', $entry->values['bio_ne']);
        $this->assertSame($board->id, $entry->values['_source_id']);

        // Preserved metadata.
        $this->assertSame('board/asha.jpg', $entry->photo_path);
        $this->assertSame('published', $entry->publish_status);
        $this->assertNotNull($entry->published_at);
        $this->assertSame('2026-01-02 09:00:00', $entry->published_at->format('Y-m-d H:i:s'));
        $this->assertSame(5, $entry->order_index);
        $this->assertTrue($entry->is_active);
    }

    public function test_founding_member_maps_to_entry_without_role_title(): void
    {
        $founding = $this->makeFoundingMember();

        $this->command()->backfillTenant(false);

        $foundingType = MemberType::query()->where('slug', 'founding')->firstOrFail();
        $entry = MemberTypeEntry::query()
            ->where('member_type_id', $foundingType->id)
            ->where('values->_source_id', $founding->id)
            ->firstOrFail();

        $this->assertSame('Ram Thapa', $entry->values['name_en']);
        $this->assertSame('राम थापा', $entry->values['name_ne']);
        $this->assertSame('A founding member.', $entry->values['bio_en']);
        $this->assertSame('संस्थापक सदस्य।', $entry->values['bio_ne']);
        $this->assertSame($founding->id, $entry->values['_source_id']);

        // Founding has no role_title_* fields.
        $this->assertArrayNotHasKey('role_title_en', $entry->values);
        $this->assertArrayNotHasKey('role_title_ne', $entry->values);

        $this->assertSame('founding/ram.jpg', $entry->photo_path);
        $this->assertSame('draft', $entry->publish_status);
        $this->assertNull($entry->published_at);
        $this->assertSame(3, $entry->order_index);
    }

    // -------------------------------------------------------------------------
    // Count parity
    // -------------------------------------------------------------------------

    public function test_count_parity_between_source_and_entries(): void
    {
        $this->makeBoardMember();
        $this->makeBoardMember(['full_name_en' => 'Bina', 'photo_path' => null]);
        $this->makeBoardMember(['full_name_en' => 'Gita', 'publish_status' => 'archived']);
        $this->makeFoundingMember();
        $this->makeFoundingMember(['full_name_en' => 'Hari']);

        $this->command()->backfillTenant(false);

        $boardType = MemberType::query()->where('slug', 'board')->firstOrFail();
        $foundingType = MemberType::query()->where('slug', 'founding')->firstOrFail();

        $this->assertSame(
            BoardMember::query()->count(),
            MemberTypeEntry::query()->where('member_type_id', $boardType->id)->count(),
        );
        $this->assertSame(
            FoundingMember::query()->count(),
            MemberTypeEntry::query()->where('member_type_id', $foundingType->id)->count(),
        );
    }

    // -------------------------------------------------------------------------
    // Idempotency
    // -------------------------------------------------------------------------

    public function test_re_running_does_not_duplicate_entries(): void
    {
        $this->makeBoardMember();
        $this->makeFoundingMember();

        $this->command()->backfillTenant(false);
        $countAfterFirst = MemberTypeEntry::query()->count();

        $this->command()->backfillTenant(false);
        $countAfterSecond = MemberTypeEntry::query()->count();

        $this->assertSame(2, $countAfterFirst);
        $this->assertSame($countAfterFirst, $countAfterSecond);
    }

    public function test_idempotent_run_reports_skipped_counts(): void
    {
        $this->makeBoardMember();
        $this->makeFoundingMember();

        $this->command()->backfillTenant(false);
        $second = $this->command()->backfillTenant(false);

        $this->assertSame(0, $second['board']['migrated']);
        $this->assertSame(1, $second['board']['skipped']);
        $this->assertSame(0, $second['founding']['migrated']);
        $this->assertSame(1, $second['founding']['skipped']);
    }

    // -------------------------------------------------------------------------
    // Dry-run writes nothing
    // -------------------------------------------------------------------------

    public function test_dry_run_writes_no_entries_but_reports_counts(): void
    {
        $this->makeBoardMember();
        $this->makeBoardMember(['full_name_en' => 'Bina']);
        $this->makeFoundingMember();

        $report = $this->command()->backfillTenant(true);

        // Nothing persisted.
        $this->assertSame(0, MemberTypeEntry::query()->count());

        // Types must NOT be created in dry-run either (no writes at all).
        $this->assertSame(0, MemberType::query()->whereIn('slug', ['board', 'founding'])->count());

        // Counts still reported as would-create.
        $this->assertSame(2, $report['board']['migrated']);
        $this->assertSame(2, $report['board']['source']);
        $this->assertSame(1, $report['founding']['migrated']);
        $this->assertSame(1, $report['founding']['source']);
    }

    // -------------------------------------------------------------------------
    // Report shape
    // -------------------------------------------------------------------------

    public function test_report_returns_per_type_source_and_migrated_counts(): void
    {
        $this->makeBoardMember();
        $this->makeFoundingMember();

        $report = $this->command()->backfillTenant(false);

        $this->assertSame(1, $report['board']['source']);
        $this->assertSame(1, $report['board']['migrated']);
        $this->assertSame(0, $report['board']['skipped']);
        $this->assertSame(1, $report['founding']['source']);
        $this->assertSame(1, $report['founding']['migrated']);
        $this->assertSame(0, $report['founding']['skipped']);
    }
}
