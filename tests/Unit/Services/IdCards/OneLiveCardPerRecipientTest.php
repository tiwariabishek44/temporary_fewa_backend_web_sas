<?php

namespace Tests\Unit\Services\IdCards;

use App\Jobs\IdCards\RenderIdCardJob;
use App\Models\AdminUser;
use App\Models\File;
use App\Models\IdCardIssue;
use App\Models\IdCardTemplate;
use App\Models\Member;
use App\Services\IdCards\IssueService;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * THE INVARIANT: a recipient has exactly ONE live ID card.
 *
 * Every creation path (Generate tab, Regenerate buttons, on-join auto-issue) goes
 * through IssueService::issueForRecipient(), which REFRESHES the recipient's
 * current row in place — same id, same serial, same files until the new render
 * lands — instead of inserting a duplicate. Before this, Generate → Generate on
 * one member produced TWO live rows and Regenerate produced a superseded row plus
 * a new one; /admin/id-cards?tab=issued accumulated duplicates per member.
 */
class OneLiveCardPerRecipientTest extends TestCase
{
    use RefreshDatabase;

    private function service(): IssueService
    {
        return app(IssueService::class);
    }

    /** A live, fully-rendered card with real File rows hanging off it. */
    private function liveCardFor(Member $member, IdCardTemplate $template, array $overrides = []): IdCardIssue
    {
        // files.path is UNIQUE, and several tests build TWO live cards for one member
        // (the duplicate-collapse scenarios), so each fixture File needs its own path —
        // exactly as real issues do, since the path embeds the issue id + serial.
        $token = \Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(10));
        $front = File::query()->create([
            'disk' => 'private',
            'path' => "id-cards/issues/999/OLD-{$token}-front.png",
            'original_name' => 'OLD-front.png',
            'mime_type' => 'image/png',
            'size' => 10,
            'scope' => 'private',
            'collection' => 'id_card_issue_front',
        ]);

        return IdCardIssue::factory()->for($template, 'template')->create(array_merge([
            'recipient_type' => 'member',
            'recipient_id' => $member->id,
            'status' => IdCardIssue::STATUS_GENERATED,
            'render_status' => 'ready',
            'cache_hash' => str_repeat('a', 64),
            'file_id' => $front->id,
            'issued_at' => now()->subMonth(),
            'visible_to_member' => true,
        ], $overrides));
    }

    /**
     * THE HEADLINE BUG: the Generate tab used to call createDraft() directly, so
     * generating twice for one member left TWO live rows.
     */
    public function test_generating_twice_for_one_member_produces_a_single_row(): void
    {
        Queue::fake();

        $template = IdCardTemplate::factory()->create(['is_default' => true]);
        $member = Member::factory()->create();

        $first = $this->service()->issueForRecipient('member', $member->id, template: $template);
        $second = $this->service()->issueForRecipient('member', $member->id, template: $template);

        $this->assertSame($first->id, $second->id);
        $this->assertSame($first->serial, $second->serial);
        $this->assertSame(1, IdCardIssue::query()->count());
        $this->assertSame(1, IdCardIssue::query()->current()->count());

        // One job per call, both for the SAME issue id.
        Queue::assertPushed(RenderIdCardJob::class, 2);
        Queue::assertPushed(fn (RenderIdCardJob $job) => $job->issueId === $first->id);
    }

    public function test_regenerate_refreshes_the_live_card_in_place(): void
    {
        Queue::fake();

        $template = IdCardTemplate::factory()->create(['is_default' => true]);
        $actor = AdminUser::factory()->create();
        $member = Member::factory()->create();
        $prior = $this->liveCardFor($member, $template);

        $member->user->forceFill(['name' => 'Corrected Name'])->save();

        $new = $this->service()->regenerateForMember($member->fresh(), $actor);

        // SAME ROW. No second row. No new serial.
        $this->assertSame($prior->id, $new->id);
        $this->assertSame($prior->serial, $new->serial);
        $this->assertSame(1, IdCardIssue::query()->count());

        $new->refresh();

        // The member keeps their OLD card until the new render lands.
        $this->assertSame($prior->file_id, $new->file_id);
        $this->assertSame(IdCardIssue::STATUS_GENERATED, $new->status);
        $this->assertNotNull($new->issued_at);

        // ...but the row is now a clean "render me" instruction.
        $this->assertSame('pending', $new->render_status);
        $this->assertNull($new->cache_hash);
        $this->assertNull($new->render_error);
        $this->assertNull($new->failure_reason);
        $this->assertNull($new->render_completed_at);

        // Payload rebuilt from live data.
        $this->assertSame('Corrected Name', $new->payload_json['name']);

        // Nothing superseded, nothing revoked — the card is simply refreshed.
        $this->assertFalse($new->isSuperseded());
        $this->assertFalse($new->isRevoked());
        $this->assertSame($actor->id, $new->issued_by);

        Queue::assertPushed(fn (RenderIdCardJob $job) => $job->issueId === $prior->id);
    }

    public function test_double_regenerate_still_leaves_one_row(): void
    {
        Queue::fake();

        $template = IdCardTemplate::factory()->create(['is_default' => true]);
        $member = Member::factory()->create();
        $prior = $this->liveCardFor($member, $template);

        $this->service()->regenerateForMember($member);
        $this->service()->regenerateForMember($member->fresh());

        $this->assertSame(1, IdCardIssue::query()->count());
        $this->assertSame($prior->serial, $prior->fresh()->serial);
        Queue::assertPushed(RenderIdCardJob::class, 2);
    }

    public function test_recipient_without_a_card_gets_a_fresh_one(): void
    {
        Queue::fake();

        $template = IdCardTemplate::factory()->create(['is_default' => true]);
        $member = Member::factory()->create();

        $issue = $this->service()->issueForRecipient('member', $member->id, template: $template);

        $this->assertSame(1, IdCardIssue::query()->count());
        $this->assertSame(IdCardIssue::STATUS_DRAFT, $issue->status);
        $this->assertSame('pending', $issue->render_status);
        $this->assertNotEmpty($issue->serial);
        Queue::assertPushed(RenderIdCardJob::class, 1);
    }

    /**
     * A REVOKED card is not "current" — an admin invalidated it. It must NOT be
     * resurrected: a fresh row is minted alongside it and the revoked row keeps
     * its serial, files and revocation trail.
     */
    public function test_revoked_card_is_not_resurrected(): void
    {
        Queue::fake();

        $template = IdCardTemplate::factory()->create(['is_default' => true]);
        $member = Member::factory()->create();
        $revoked = $this->liveCardFor($member, $template, [
            'revoked_at' => now()->subDay(),
        ]);

        $new = $this->service()->regenerateForMember($member);

        $this->assertNotSame($revoked->id, $new->id);
        $this->assertNotSame($revoked->serial, $new->serial);
        $this->assertSame(2, IdCardIssue::query()->count());
        $this->assertSame(1, IdCardIssue::query()->current()->count());

        // The revoked row is history — untouched.
        $revoked->refresh();
        $this->assertTrue($revoked->isRevoked());
        $this->assertNotNull($revoked->file_id);
        $this->assertSame(IdCardIssue::STATUS_GENERATED, $revoked->status);
        $this->assertSame('ready', $revoked->render_status);
    }

    public function test_superseded_only_card_gets_a_fresh_row_and_is_left_untouched(): void
    {
        Queue::fake();

        $template = IdCardTemplate::factory()->create(['is_default' => true]);
        $member = Member::factory()->create();
        $superseded = $this->liveCardFor($member, $template, [
            'superseded_at' => now()->subDay(),
        ]);

        $new = $this->service()->regenerateForMember($member);

        $this->assertNotSame($superseded->id, $new->id);
        $this->assertSame(2, IdCardIssue::query()->count());
        $this->assertSame(1, IdCardIssue::query()->current()->count());

        $historical = $superseded->fresh();
        $this->assertTrue($historical->isSuperseded());
        $this->assertSame($superseded->serial, $historical->serial);
        $this->assertSame($superseded->file_id, $historical->file_id);
        $this->assertSame($superseded->payload_json, $historical->payload_json);
    }

    /**
     * Self-healing: prod already has recipients carrying SEVERAL live rows. One
     * regenerate refreshes the newest and supersedes the rest — converging on the
     * invariant without deleting anything.
     */
    public function test_pre_existing_duplicate_live_rows_collapse_to_one(): void
    {
        Queue::fake();

        $template = IdCardTemplate::factory()->create(['is_default' => true]);
        $member = Member::factory()->create();
        $older = $this->liveCardFor($member, $template);
        $newer = $this->liveCardFor($member, $template);

        $this->assertSame(2, IdCardIssue::query()->current()->count());

        $refreshed = $this->service()->regenerateForMember($member);

        $this->assertSame($newer->id, $refreshed->id);
        $this->assertSame(2, IdCardIssue::query()->count(), 'nothing is deleted');
        $this->assertSame(1, IdCardIssue::query()->current()->count());
        $this->assertTrue($older->fresh()->isSuperseded());
        $this->assertNotNull($older->fresh()->file_id, 'the superseded duplicate keeps its files');
    }

    /** The Generate tab must be able to honour the admin's explicit template pick. */
    public function test_explicit_template_is_honoured_on_refresh(): void
    {
        Queue::fake();

        $default = IdCardTemplate::factory()->create(['is_default' => true]);
        $picked = IdCardTemplate::factory()->create(['is_default' => false]);
        $member = Member::factory()->create();
        $prior = $this->liveCardFor($member, $default);

        $refreshed = $this->service()->issueForRecipient('member', $member->id, template: $picked);

        $this->assertSame($prior->id, $refreshed->id);
        $this->assertSame($picked->id, $refreshed->fresh()->template_id);
        $this->assertSame(1, IdCardIssue::query()->count());
    }

    public function test_recipient_key_dedupes_rows_of_the_same_member(): void
    {
        $template = IdCardTemplate::factory()->create(['is_default' => true]);
        $member = Member::factory()->create();
        $a = $this->liveCardFor($member, $template);
        $b = $this->liveCardFor($member, $template);
        $other = $this->liveCardFor(Member::factory()->create(), $template);

        $service = $this->service();

        $this->assertSame($service->recipientKeyFor($a), $service->recipientKeyFor($b));
        $this->assertNotSame($service->recipientKeyFor($a), $service->recipientKeyFor($other));
        $this->assertSame('member:'.$member->id, $service->recipientKeyFor($a));
    }

    /**
     * GUARD: deleting one of two duplicate live rows is allowed (prod must stay
     * cleanable); deleting the LAST live row is not.
     */
    public function test_is_sole_live_card_semantics(): void
    {
        $template = IdCardTemplate::factory()->create(['is_default' => true]);
        $member = Member::factory()->create();
        $service = $this->service();

        $only = $this->liveCardFor($member, $template);
        $this->assertTrue($service->isSoleLiveCard($only));

        $duplicate = $this->liveCardFor($member, $template);
        $this->assertFalse($service->isSoleLiveCard($only->fresh()));
        $this->assertFalse($service->isSoleLiveCard($duplicate->fresh()));

        // Superseded/revoked rows are not live — never the "last" card.
        $superseded = $this->liveCardFor($member, $template, ['superseded_at' => now()]);
        $revoked = $this->liveCardFor($member, $template, ['revoked_at' => now()]);
        $this->assertFalse($service->isSoleLiveCard($superseded));
        $this->assertFalse($service->isSoleLiveCard($revoked));

        // Another member's card never influences this member's answer.
        $strangerCard = $this->liveCardFor(Member::factory()->create(), $template);
        $this->assertTrue($service->isSoleLiveCard($strangerCard));
    }

    /**
     * GUARD: "has this row ever produced a card somebody could be holding?"
     * Any one of file_id / back_file_id / issued_at / status=generated is enough.
     */
    public function test_never_rendered_scope_and_has_rendered_artifacts(): void
    {
        $template = IdCardTemplate::factory()->create(['is_default' => true]);
        $member = Member::factory()->create();

        $virgin = IdCardIssue::factory()->for($template, 'template')->create([
            'recipient_type' => 'member',
            'recipient_id' => $member->id,
            'status' => IdCardIssue::STATUS_DRAFT,
            'render_status' => 'failed',
            'file_id' => null,
            'back_file_id' => null,
            'issued_at' => null,
        ]);

        $rendered = $this->liveCardFor($member, $template);

        $this->assertFalse($virgin->hasRenderedArtifacts());
        $this->assertTrue($rendered->hasRenderedArtifacts());

        $neverRendered = IdCardIssue::query()->neverRendered()->pluck('id')->all();
        $this->assertSame([$virgin->id], $neverRendered);

        // A failed RE-render sits on a row that still holds the previous card —
        // clearFailed() must not sweep it away.
        $failedReRender = $this->liveCardFor($member, $template, ['render_status' => 'failed']);
        $this->assertTrue($failedReRender->hasRenderedArtifacts());
        $this->assertNotContains(
            $failedReRender->id,
            IdCardIssue::query()->where('render_status', 'failed')->neverRendered()->pluck('id')->all(),
        );
    }

    /** Board/founding recipients share the same core and the same invariant. */
    public function test_invariant_holds_for_non_member_recipients(): void
    {
        Queue::fake();

        $template = IdCardTemplate::factory()->create(['is_default' => true]);

        $first = $this->service()->issueForRecipient('board_member', 77, template: $template);
        $second = $this->service()->issueForRecipient('board_member', 77, template: $template);

        $this->assertSame($first->id, $second->id);
        $this->assertNull($second->membership_id);
        $this->assertSame(1, IdCardIssue::query()->count());
    }
}
