<?php

namespace Tests\Feature\IdCards;

use App\Models\File;
use App\Models\IdCardIssue;
use App\Models\IdCardTemplate;
use App\Models\Member;
use App\Services\IdCards\IssueService;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RuntimeException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * finalize() under ROW REUSE.
 *
 * A refreshed card keeps its id AND its serial, so a re-render writes the
 * IDENTICAL storage paths as the render before it. That makes finalize() the most
 * dangerous method in the module:
 *
 *  - deleting the "old" file after writing the new one deletes the NEW one (same
 *    path) and leaves a File row pointing at nothing;
 *  - config/filesystems.php sets `'throw' => false`, so a failed Storage::put()
 *    returns false instead of throwing — silently destroying the member's card
 *    while reporting status=generated / render_status=ready.
 *
 * Both are regression-guarded here, plus the pre-existing orphan (turning `has_back`
 * off used to leave `{serial}-back.png` on disk forever).
 */
class FinalizeFileSwapTest extends TestCase
{
    use RefreshDatabase;

    private const FRONT_BYTES = "\x89PNG\r\n\x1a\nNEW-FRONT";

    private const BACK_BYTES = "\x89PNG\r\n\x1a\nNEW-BACK";

    private function service(): IssueService
    {
        return app(IssueService::class);
    }

    /** An issue that has already rendered once — File rows + blobs on the live paths. */
    private function alreadyRenderedIssue(bool $withBack = true): IdCardIssue
    {
        $template = IdCardTemplate::factory()->create();
        $member = Member::factory()->create();

        $issue = IdCardIssue::factory()->for($template, 'template')->create([
            'recipient_type' => 'member',
            'recipient_id' => $member->id,
            'status' => IdCardIssue::STATUS_GENERATED,
            'render_status' => 'ready',
            'payload_json' => ['name' => 'Alice'],
        ]);

        $front = $this->seedRenderedFile($issue, 'front', 'OLD-FRONT-BYTES');
        $back = $withBack ? $this->seedRenderedFile($issue, 'back', 'OLD-BACK-BYTES') : null;

        $issue->forceFill([
            'file_id' => $front->id,
            'back_file_id' => $back?->id,
            'issued_at' => now()->subMonth(),
        ])->save();

        return $issue->fresh();
    }

    private function seedRenderedFile(IdCardIssue $issue, string $side, string $bytes): File
    {
        $path = $this->pathFor($issue, $side);

        Storage::disk('private')->put($path, $bytes);

        return File::query()->create([
            'disk' => 'private',
            'path' => $path,
            'original_name' => basename($path),
            'mime_type' => 'image/png',
            'size' => strlen($bytes),
            'scope' => 'private',
            'collection' => 'id_card_issue_'.$side,
        ]);
    }

    private function pathFor(IdCardIssue $issue, string $side): string
    {
        return 'id-cards/issues/'.$issue->id.'/'.$issue->serial.'-'.$side.'.png';
    }

    /** @return array<int, string> */
    private function tempLeftovers(IdCardIssue $issue): array
    {
        return array_values(array_filter(
            Storage::disk('private')->files('id-cards/issues/'.$issue->id),
            fn (string $path) => str_ends_with($path, '.tmp'),
        ));
    }

    /**
     * THE SELF-DELETION BUG: same row + same serial ⇒ the new PNG lands on the path
     * the old File row points at. The old code wrote the new bytes and THEN deleted
     * "the old file" — i.e. its own output.
     */
    public function test_finalize_replaces_files_at_the_same_path_without_deleting_the_new_render(): void
    {
        Storage::fake('private');

        $issue = $this->alreadyRenderedIssue();
        $oldFrontId = $issue->file_id;
        $oldBackId = $issue->back_file_id;

        $result = $this->service()->finalize($issue, self::FRONT_BYTES, self::BACK_BYTES);

        $frontPath = $this->pathFor($issue, 'front');
        $backPath = $this->pathFor($issue, 'back');

        // The blobs exist and hold the NEW bytes.
        Storage::disk('private')->assertExists($frontPath);
        Storage::disk('private')->assertExists($backPath);
        $this->assertSame(self::FRONT_BYTES, Storage::disk('private')->get($frontPath));
        $this->assertSame(self::BACK_BYTES, Storage::disk('private')->get($backPath));

        // The File ROW at each path is REUSED, not re-minted. files.path is UNIQUE, and
        // the path is stable across a regenerate (same id + same serial), so inserting a
        // second row for it violates the index — that is what made every regenerate 500.
        // Reusing the row also means file_id/back_file_id stay valid throughout and are
        // never transiently null for a concurrent reader.
        $this->assertSame($oldFrontId, $result->file_id);
        $this->assertSame($oldBackId, $result->back_file_id);
        $this->assertSame($frontPath, $result->file->path);
        $this->assertSame($backPath, $result->backFile->path);

        // ...and the reused row is genuinely refreshed, not left describing the old blob.
        $this->assertSame(strlen(self::FRONT_BYTES), $result->file->size);
        $this->assertSame(strlen(self::BACK_BYTES), $result->backFile->size);

        // No File-row accumulation (one per face, still), and no temp file leaked.
        $this->assertSame(1, File::query()->where('path', $frontPath)->count());
        $this->assertSame(1, File::query()->where('path', $backPath)->count());
        $this->assertSame([], $this->tempLeftovers($issue));

        $this->assertSame(IdCardIssue::STATUS_GENERATED, $result->status);
        $this->assertNotNull($result->issued_at);
        $this->assertNull($result->render_error);
    }

    /**
     * PRE-EXISTING ORPHAN: when a re-render has no back face, back_file_id was
     * simply nulled and `{serial}-back.png` stayed on disk forever. The path-aware
     * purge deletes it — it is NOT one of the paths this render wrote.
     */
    public function test_finalize_drops_the_back_file_cleanly_when_the_new_render_has_no_back(): void
    {
        Storage::fake('private');

        $issue = $this->alreadyRenderedIssue();
        $oldBackId = $issue->back_file_id;
        $backPath = $this->pathFor($issue, 'back');

        Storage::disk('private')->assertExists($backPath);

        $result = $this->service()->finalize($issue, self::FRONT_BYTES, null);

        $this->assertNull($result->back_file_id);
        $this->assertNull(File::query()->find($oldBackId));
        Storage::disk('private')->assertMissing($backPath);

        // ...while the front is intact and freshly written.
        Storage::disk('private')->assertExists($this->pathFor($issue, 'front'));
        $this->assertSame(self::FRONT_BYTES, Storage::disk('private')->get($this->pathFor($issue, 'front')));
        $this->assertSame([], $this->tempLeftovers($issue));
    }

    public function test_finalize_writes_a_first_render_with_no_previous_files(): void
    {
        Storage::fake('private');

        $template = IdCardTemplate::factory()->create();
        $member = Member::factory()->create();
        $issue = IdCardIssue::factory()->for($template, 'template')->create([
            'recipient_type' => 'member',
            'recipient_id' => $member->id,
            'render_status' => 'rendering',
        ]);

        $result = $this->service()->finalize($issue, self::FRONT_BYTES, self::BACK_BYTES);

        Storage::disk('private')->assertExists($this->pathFor($issue, 'front'));
        Storage::disk('private')->assertExists($this->pathFor($issue, 'back'));
        $this->assertNotNull($result->file_id);
        $this->assertNotNull($result->back_file_id);
        $this->assertSame([], $this->tempLeftovers($issue));
    }

    /**
     * SILENT-FAILURE BUG: 'throw' => false means put() returns false. Ignoring it
     * produced a File row pointing at nothing, status=generated, render_status=ready
     * — the member's card destroyed with no error anywhere.
     */
    public function test_finalize_throws_when_the_front_write_fails_and_leaves_the_previous_card_intact(): void
    {
        Storage::fake('private');

        $issue = $this->alreadyRenderedIssue();
        $oldFrontId = $issue->file_id;
        $fileCount = File::query()->count();

        $this->mockFailingDisk(frontWriteSucceeds: false);

        $caught = null;

        try {
            $this->service()->finalize($issue, self::FRONT_BYTES, self::BACK_BYTES);
        } catch (RuntimeException $e) {
            $caught = $e;
        }

        $this->assertNotNull($caught, 'a failed Storage::put() must throw, not silently succeed');
        $this->assertStringContainsString('Failed to write ID card render', $caught->getMessage());

        // Nothing was mutated: the member still holds the card they had.
        $issue->refresh();
        $this->assertSame($oldFrontId, $issue->file_id);
        $this->assertSame(IdCardIssue::STATUS_GENERATED, $issue->status);
        $this->assertSame($fileCount, File::query()->count(), 'no File row is created for a write that failed');
    }

    /**
     * Writes are ordered front → back → DB, and BOTH faces are staged before either
     * is moved onto its live path. A failing back write therefore cannot strand an
     * orphan front File row, and cannot leave the live front replaced either.
     */
    public function test_finalize_throws_on_a_failing_back_write_without_stranding_a_front_file_row(): void
    {
        Storage::fake('private');

        $issue = $this->alreadyRenderedIssue();
        $oldFrontId = $issue->file_id;
        $oldBackId = $issue->back_file_id;
        $fileCount = File::query()->count();

        $this->mockFailingDisk(frontWriteSucceeds: true);

        $caught = null;

        try {
            $this->service()->finalize($issue, self::FRONT_BYTES, self::BACK_BYTES);
        } catch (RuntimeException $e) {
            $caught = $e;
        }

        $this->assertNotNull($caught);

        $issue->refresh();
        $this->assertSame($oldFrontId, $issue->file_id);
        $this->assertSame($oldBackId, $issue->back_file_id);
        $this->assertSame($fileCount, File::query()->count());
    }

    /**
     * THE MIXED-CARD BUG. A put() failure never touches a live path, but a MOVE failure
     * can: the front swaps in, the back then fails, and — because the paths are stable —
     * the card on disk becomes NEW front + OLD back, on a row whose DB state was never
     * updated. That corrupt pair is what the member and the printer would be handed.
     *
     * finalize() therefore moves the current faces aside before swapping any of them and
     * restores them if a swap fails, so the previous card survives WHOLE.
     */
    public function test_a_failing_back_swap_restores_the_previous_card_whole(): void
    {
        $disk = Storage::fake('private');

        $issue = $this->alreadyRenderedIssue();
        $frontPath = $this->pathFor($issue, 'front');
        $backPath = $this->pathFor($issue, 'back');

        $oldFrontId = $issue->file_id;
        $oldBackId = $issue->back_file_id;
        $fileCount = File::query()->count();

        // Real fake disk, except: swapping a STAGED temp onto the live BACK path fails.
        // Everything else (staging, moving the old faces aside, restoring them) is real.
        $failing = Mockery::mock($disk)->makePartial();
        $failing->shouldReceive('move')
            ->with(
                Mockery::on(fn ($from) => is_string($from) && str_contains($from, '.tmp')),
                Mockery::on(fn ($to) => $to === $backPath),
            )
            ->andReturnFalse();

        Storage::shouldReceive('disk')->with('private')->andReturn($failing);

        try {
            $this->service()->finalize($issue, self::FRONT_BYTES, self::BACK_BYTES);
            $this->fail('finalize() must throw when a face cannot be swapped into place.');
        } catch (RuntimeException) {
            // expected
        }

        // The previous card is intact — BOTH faces, not a new front beside an old back.
        $this->assertSame('OLD-FRONT-BYTES', $disk->get($frontPath), 'The front must be rolled back to the previous render.');
        $this->assertSame('OLD-BACK-BYTES', $disk->get($backPath), 'The back must still be the previous render.');

        // And nothing was half-committed in the DB.
        $issue->refresh();
        $this->assertSame($oldFrontId, $issue->file_id);
        $this->assertSame($oldBackId, $issue->back_file_id);
        $this->assertSame($fileCount, File::query()->count());
        $this->assertSame([], $this->tempLeftovers($issue), 'Staged temp files must not leak on the failure path.');
    }

    /**
     * Swap the `private` disk for one whose put() fails. The front write can be made
     * to succeed so the back write is the one that blows up.
     *
     * move() is asserted NEVER to run: a failed write must not have touched a live
     * path (both faces are staged first, then moved).
     */
    private function mockFailingDisk(bool $frontWriteSucceeds): void
    {
        $disk = Mockery::mock(Filesystem::class);
        $disk->shouldReceive('makeDirectory')->andReturnTrue();
        $disk->shouldReceive('delete')->andReturnTrue();

        $disk->shouldReceive('put')
            ->with(Mockery::on(fn ($path) => is_string($path) && str_contains($path, '-front.png.')), Mockery::any())
            ->andReturn($frontWriteSucceeds);

        $disk->shouldReceive('put')
            ->with(Mockery::on(fn ($path) => is_string($path) && str_contains($path, '-back.png.')), Mockery::any())
            ->andReturnFalse();

        $disk->shouldNotReceive('move');

        Storage::shouldReceive('disk')->with('private')->andReturn($disk);
    }
}
