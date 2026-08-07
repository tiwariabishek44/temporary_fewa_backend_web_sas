<?php

namespace Tests\Feature\MemberTypes;

use App\Models\MemberType;
use App\Models\MemberTypeEntry;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Drives the `member-types:copy-entries` artisan command end-to-end through its
 * real handle() path. In the testing environment the command skips the
 * tenancy()->initialize switch (see CopyMemberTypeEntries::handle), so entries
 * are written to the already-migrated test tenant DB while the Tenant central
 * row (created via CreatesTenant) is only used for resolution + display.
 */
class CopyMemberTypeEntriesTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTestTenant('test');
    }

    private function makeType(string $slug, array $overrides = []): MemberType
    {
        return MemberType::create(array_merge([
            'slug' => $slug,
            'name_en' => ucfirst(str_replace('-', ' ', $slug)),
            'mode' => MemberType::MODE_CURATED,
            'is_active' => true,
            'field_schema' => [
                ['slug' => 'name_en', 'type' => 'text'],
                ['slug' => 'role', 'type' => 'text'],
            ],
        ], $overrides));
    }

    private function makeEntry(MemberType $type, array $overrides = []): MemberTypeEntry
    {
        return MemberTypeEntry::create(array_merge([
            'member_type_id' => $type->id,
            'values' => ['name_en' => 'Asha', 'role' => 'Chair'],
            'photo_path' => null,
            'member_id' => null,
            'order_index' => 1,
            'publish_status' => MemberTypeEntry::STATUS_DRAFT,
            'published_at' => null,
            'is_active' => true,
        ], $overrides));
    }

    private function entriesFor(MemberType $type)
    {
        return MemberTypeEntry::query()->where('member_type_id', $type->id)->get();
    }

    // -------------------------------------------------------------------------
    // Core copy
    // -------------------------------------------------------------------------

    public function test_copies_entries_into_targets_as_published(): void
    {
        $source = $this->makeType('general-convention');
        $asha = $this->makeEntry($source, ['values' => ['name_en' => 'Asha', 'role' => 'Chair'], 'order_index' => 2]);
        $bina = $this->makeEntry($source, ['values' => ['name_en' => 'Bina', 'role' => 'Member'], 'order_index' => 5]);

        $targetA = $this->makeType('provincial-committee');
        $targetB = $this->makeType('district-committee');

        $this->artisan('member-types:copy-entries', [
            '--tenant' => 'test',
            '--from' => 'general-convention',
            '--to' => 'provincial-committee,district-committee',
            '--force' => true,
        ])->assertExitCode(0);

        foreach ([$targetA, $targetB] as $target) {
            $entries = $this->entriesFor($target);
            $this->assertCount(2, $entries, "target {$target->slug} should have 2 copies");

            foreach ($entries as $entry) {
                // Forced to published per the operator's request.
                $this->assertSame(MemberTypeEntry::STATUS_PUBLISHED, $entry->publish_status);
                $this->assertNotNull($entry->published_at);
                $this->assertTrue($entry->is_active);
                // Copies are standalone roster rows — never linked to a Member.
                $this->assertNull($entry->member_id);
                // Idempotency marker carries the EXACT source entry id — the
                // whole skip-on-rerun guarantee rests on this value being right.
                $this->assertArrayHasKey('_copied_from_entry_id', $entry->values);
                $this->assertContains(
                    $entry->values['_copied_from_entry_id'],
                    [$asha->id, $bina->id],
                );
            }

            // Values + order_index carried over verbatim, marker = source id.
            $ashaCopy = $entries->firstWhere(fn ($e) => $e->values['name_en'] === 'Asha');
            $this->assertSame('Chair', $ashaCopy->values['role']);
            $this->assertSame(2, $ashaCopy->order_index);
            $this->assertSame($asha->id, $ashaCopy->values['_copied_from_entry_id']);
        }

        // Source untouched (still 2, still draft).
        $this->assertCount(2, $this->entriesFor($source));
        $this->assertSame(2, $this->entriesFor($source)->where('publish_status', 'draft')->count());
    }

    public function test_defaults_to_all_other_active_curated_types_when_to_omitted(): void
    {
        $source = $this->makeType('general-convention');
        $this->makeEntry($source);

        $otherA = $this->makeType('provincial-committee');
        $otherB = $this->makeType('district-committee');
        $inactive = $this->makeType('retired-committee', ['is_active' => false]);
        $registration = $this->makeType('annual-signup', ['mode' => MemberType::MODE_REGISTRATION]);

        $this->artisan('member-types:copy-entries', [
            '--tenant' => 'test',
            '--from' => 'general-convention',
            '--force' => true,
        ])->assertExitCode(0);

        $this->assertCount(1, $this->entriesFor($otherA));
        $this->assertCount(1, $this->entriesFor($otherB));
        // Inactive and registration-mode types are excluded from the default set.
        $this->assertCount(0, $this->entriesFor($inactive));
        $this->assertCount(0, $this->entriesFor($registration));
    }

    // -------------------------------------------------------------------------
    // Idempotency
    // -------------------------------------------------------------------------

    public function test_rerunning_does_not_duplicate(): void
    {
        $source = $this->makeType('general-convention');
        $this->makeEntry($source);
        $this->makeEntry($source, ['values' => ['name_en' => 'Bina', 'role' => 'Member']]);
        $target = $this->makeType('provincial-committee');

        $args = [
            '--tenant' => 'test',
            '--from' => 'general-convention',
            '--to' => 'provincial-committee',
            '--force' => true,
        ];

        $this->artisan('member-types:copy-entries', $args)->assertExitCode(0);
        $this->assertCount(2, $this->entriesFor($target));

        $this->artisan('member-types:copy-entries', $args)->assertExitCode(0);
        $this->assertCount(2, $this->entriesFor($target));
    }

    // -------------------------------------------------------------------------
    // Dry run
    // -------------------------------------------------------------------------

    public function test_dry_run_writes_nothing(): void
    {
        $source = $this->makeType('general-convention');
        $this->makeEntry($source);
        $target = $this->makeType('provincial-committee');

        $this->artisan('member-types:copy-entries', [
            '--tenant' => 'test',
            '--from' => 'general-convention',
            '--to' => 'provincial-committee',
            '--dry-run' => true,
        ])->assertExitCode(0);

        $this->assertCount(0, $this->entriesFor($target));
    }

    // -------------------------------------------------------------------------
    // Undo
    // -------------------------------------------------------------------------

    public function test_undo_deletes_only_copied_entries(): void
    {
        $source = $this->makeType('general-convention');
        $this->makeEntry($source);
        $target = $this->makeType('provincial-committee');

        // A pre-existing, hand-curated entry in the target that this command
        // did NOT create — must survive the undo.
        $native = $this->makeEntry($target, ['values' => ['name_en' => 'Native', 'role' => 'Local']]);

        $args = [
            '--tenant' => 'test',
            '--from' => 'general-convention',
            '--to' => 'provincial-committee',
            '--force' => true,
        ];

        $this->artisan('member-types:copy-entries', $args)->assertExitCode(0);
        $this->assertCount(2, $this->entriesFor($target)); // native + 1 copy

        $this->artisan('member-types:copy-entries', $args + ['--undo' => true])->assertExitCode(0);

        $remaining = $this->entriesFor($target);
        $this->assertCount(1, $remaining);
        $this->assertSame($native->id, $remaining->first()->id);
        // Source roster is never touched by undo.
        $this->assertCount(1, $this->entriesFor($source));
    }

    // -------------------------------------------------------------------------
    // Photo copy — each copy owns an independent file
    // -------------------------------------------------------------------------

    public function test_copies_photo_to_an_independent_path(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('member-type-entries/source/asha.jpg', 'binary-image-bytes');

        $source = $this->makeType('general-convention');
        $this->makeEntry($source, ['photo_path' => 'member-type-entries/source/asha.jpg']);
        $target = $this->makeType('provincial-committee');

        $this->artisan('member-types:copy-entries', [
            '--tenant' => 'test',
            '--from' => 'general-convention',
            '--to' => 'provincial-committee',
            '--force' => true,
        ])->assertExitCode(0);

        $copy = $this->entriesFor($target)->first();

        $this->assertNotNull($copy->photo_path);
        $this->assertNotSame('member-type-entries/source/asha.jpg', $copy->photo_path);
        Storage::disk('public')->assertExists($copy->photo_path);
        // Copy holds its own bytes, identical to the source at copy time.
        $this->assertSame('binary-image-bytes', Storage::disk('public')->get($copy->photo_path));

        // True independence: deleting the copy leaves the source intact.
        Storage::disk('public')->delete($copy->photo_path);
        Storage::disk('public')->assertExists('member-type-entries/source/asha.jpg');
        $this->assertSame('binary-image-bytes', Storage::disk('public')->get('member-type-entries/source/asha.jpg'));
    }

    public function test_missing_source_photo_creates_entry_without_photo(): void
    {
        Storage::fake('public');
        // No file is put on the disk, so copyPhoto() will throw and the entry
        // must still be created (without a photo) rather than aborting the run.
        $source = $this->makeType('general-convention');
        $this->makeEntry($source, ['photo_path' => 'member-type-entries/source/missing.jpg']);
        $target = $this->makeType('provincial-committee');

        $this->artisan('member-types:copy-entries', [
            '--tenant' => 'test',
            '--from' => 'general-convention',
            '--to' => 'provincial-committee',
            '--force' => true,
        ])->assertExitCode(0);

        $copy = $this->entriesFor($target)->first();
        $this->assertNotNull($copy);
        $this->assertNull($copy->photo_path);
    }

    // -------------------------------------------------------------------------
    // Guard rails
    // -------------------------------------------------------------------------

    public function test_rejects_non_curated_source(): void
    {
        $this->makeType('annual-signup', ['mode' => MemberType::MODE_REGISTRATION]);
        $this->makeType('provincial-committee');

        $this->artisan('member-types:copy-entries', [
            '--tenant' => 'test',
            '--from' => 'annual-signup',
            '--to' => 'provincial-committee',
            '--force' => true,
        ])->assertExitCode(1);
    }

    public function test_fails_when_source_not_found(): void
    {
        $this->makeType('provincial-committee');

        $this->artisan('member-types:copy-entries', [
            '--tenant' => 'test',
            '--from' => 'does-not-exist',
            '--force' => true,
        ])->assertExitCode(1);
    }

    public function test_fails_when_tenant_missing(): void
    {
        $this->artisan('member-types:copy-entries', [
            '--tenant' => 'no-such-tenant',
            '--from' => 'general-convention',
            '--force' => true,
        ])->assertExitCode(1);
    }
}
