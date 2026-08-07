<?php

namespace Tests\Unit\Services\IdCards;

use App\Jobs\IdCards\RenderIdCardJob;
use App\Models\File;
use App\Models\IdCardIssue;
use App\Models\IdCardTemplate;
use App\Models\Member;
use App\Services\IdCards\IssueService;
use App\Support\Renderers\CacheHasher;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * cache_hash SKIP GATE — the fix for "every Regenerate re-runs the full render".
 *
 * cache_hash was write-only: RenderIdCardJob stamped it on success but nothing ever
 * read it, so a regenerate whose template + payload were byte-identical to the last
 * successful render still queued a full Imagick/librsvg render. IssueService now
 * SKIPS the dispatch when the refreshed row's inputs hash to the value the previous
 * successful render stored AND that render's output is still live — and provides a
 * `force` escape hatch so admins can still force a fresh render.
 *
 * @group merge-gate
 */
class IdCardCacheHashGateTest extends TestCase
{
    use RefreshDatabase;

    private function service(): IssueService
    {
        return app(IssueService::class);
    }

    /**
     * Bring a member's live card to the exact state a SUCCESSFUL render leaves it:
     * status generated, render_status ready, a real file, and cache_hash equal to
     * the value RenderIdCardJob would stamp — computed from the row's OWN
     * payload_json + template, the same inputs the job uses.
     */
    private function renderedCardFor(Member $member, IdCardTemplate $template): IdCardIssue
    {
        Queue::fake();

        // The first issue rebuilds and persists payload_json exactly as prod does.
        $issue = $this->service()->issueForRecipient('member', $member->id, template: $template)->fresh();

        $file = File::query()->create([
            'disk' => 'private',
            'path' => 'id-cards/issues/'.$issue->id.'/'.$issue->serial.'-'.Str::lower(Str::random(8)).'.png',
            'original_name' => 'front.png',
            'mime_type' => 'image/png',
            'size' => 10,
            'scope' => 'private',
            'collection' => 'id_card_issue_front',
        ]);

        $hash = CacheHasher::hash(
            $issue->template_id,
            (string) $issue->template->updated_at,
            $issue->payload_json ?? [],
        );

        $issue->forceFill([
            'status' => IdCardIssue::STATUS_GENERATED,
            'render_status' => 'ready',
            'cache_hash' => $hash,
            'file_id' => $file->id,
            'issued_at' => now(),
        ])->save();

        return $issue;
    }

    public function test_unchanged_card_with_matching_hash_is_not_re_dispatched(): void
    {
        $template = IdCardTemplate::factory()->create(['is_default' => true]);
        $member = Member::factory()->create();

        $issue = $this->renderedCardFor($member, $template);
        $storedHash = $issue->cache_hash;

        // Measure ONLY the regenerate below.
        Queue::fake();

        $result = $this->service()->regenerateForMember($member->fresh());

        // Same row, NO render queued, and the ready state is left intact.
        Queue::assertNotPushed(RenderIdCardJob::class);
        $this->assertSame($issue->id, $result->id);

        $result->refresh();
        $this->assertSame('ready', $result->render_status);
        $this->assertSame($storedHash, $result->cache_hash);
        $this->assertSame($issue->file_id, $result->file_id);
        $this->assertSame(IdCardIssue::STATUS_GENERATED, $result->status);
    }

    public function test_changed_payload_is_re_dispatched(): void
    {
        $template = IdCardTemplate::factory()->create(['is_default' => true]);
        $member = Member::factory()->create();

        $this->renderedCardFor($member, $template);

        // Mutate member data so the rebuilt payload no longer matches the stored hash.
        $member->user->forceFill(['name' => 'A Corrected Name'])->save();

        Queue::fake();

        $result = $this->service()->regenerateForMember($member->fresh());

        Queue::assertPushed(RenderIdCardJob::class, 1);

        $result->refresh();
        $this->assertSame('pending', $result->render_status);
        $this->assertNull($result->cache_hash);
    }

    public function test_force_bypasses_the_gate_even_when_the_hash_matches(): void
    {
        $template = IdCardTemplate::factory()->create(['is_default' => true]);
        $member = Member::factory()->create();

        $this->renderedCardFor($member, $template);

        Queue::fake();

        $this->service()->regenerateForMember($member->fresh(), force: true);

        Queue::assertPushed(RenderIdCardJob::class, 1);
    }

    /**
     * A stored private-file photo. files.path is UNIQUE, so each fixture gets its own
     * path — which is exactly the STABLE identity the hash normalization keys on.
     */
    private function photoFile(): File
    {
        return File::query()->create([
            'disk' => 'private',
            'path' => 'members/photos/'.Str::lower(Str::random(16)).'.jpg',
            'original_name' => 'photo.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 10,
            'scope' => 'private',
            'collection' => 'member_photo',
        ]);
    }

    /**
     * THE SIGNED-PHOTO FIX: a member with a profile-photo File has a 15-min
     * temporarySignedRoute photo_url whose expires/signature change on EVERY render.
     * Before normalization the hash differed each time and the gate NEVER fired for
     * photo-bearing members; now the volatile params are stripped from the hash input,
     * so an unchanged photo skips.
     */
    public function test_photo_bearing_member_with_unchanged_photo_now_skips_re_render(): void
    {
        $template = IdCardTemplate::factory()->create(['is_default' => true]);
        $member = Member::factory()->create();
        $member->forceFill(['profile_photo_file_id' => $this->photoFile()->id])->save();

        $issue = $this->renderedCardFor($member->fresh(), $template);

        // Prove the payload really carries a volatile signed URL — otherwise this
        // test could pass for the wrong reason (e.g. a plain asset() URL).
        $this->assertStringContainsString(
            'signature=',
            (string) ($issue->fresh()->payload_json['photo_url'] ?? ''),
        );

        Queue::fake();
        $result = $this->service()->regenerateForMember($member->fresh());

        Queue::assertNotPushed(RenderIdCardJob::class);
        $this->assertSame('ready', $result->fresh()->render_status);
    }

    /**
     * ...but swapping the underlying photo (a new File → new path, the STABLE part
     * of the URL) must still force a re-render — the normalization only strips the
     * signature/expiry noise, not the photo identity.
     */
    public function test_changing_the_photo_file_still_forces_a_re_render(): void
    {
        $template = IdCardTemplate::factory()->create(['is_default' => true]);
        $member = Member::factory()->create();
        $member->forceFill(['profile_photo_file_id' => $this->photoFile()->id])->save();

        $this->renderedCardFor($member->fresh(), $template);

        // A DIFFERENT photo file — different path, so the stable identity changes.
        $member->forceFill(['profile_photo_file_id' => $this->photoFile()->id])->save();

        Queue::fake();
        $result = $this->service()->regenerateForMember($member->fresh());

        Queue::assertPushed(RenderIdCardJob::class, 1);
        $this->assertSame('pending', $result->fresh()->render_status);
    }
}
