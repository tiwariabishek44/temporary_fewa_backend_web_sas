<?php

namespace Tests\Unit\Services\IdCards;

use App\Jobs\IdCards\RenderIdCardJob;
use App\Models\AdminUser;
use App\Models\IdCardIssue;
use App\Models\IdCardTemplate;
use App\Models\Member;
use App\Models\Membership;
use App\Services\IdCards\IssueService;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class RegenerateAndRevokeTest extends TestCase
{
    use RefreshDatabase;

    private function service(): IssueService
    {
        return app(IssueService::class);
    }

    /** A member with a generated card, created WITHOUT the auto-issue boot hook. */
    private function memberWithGeneratedCard(IdCardTemplate $template): array
    {
        $member = Member::factory()->create();

        $issue = IdCardIssue::factory()->for($template, 'template')->create([
            'recipient_type' => 'member',
            'recipient_id' => $member->id,
            'status' => IdCardIssue::STATUS_GENERATED,
            'render_status' => 'ready',
            'visible_to_member' => true,
        ]);

        return [$member, $issue];
    }

    /**
     * ONE LIVE CARD: regenerate REFRESHES the member's existing card (same row,
     * same serial) and queues a re-render. It no longer supersedes + inserts.
     * The in-place semantics are covered exhaustively in OneLiveCardPerRecipientTest.
     */
    public function test_regenerate_refreshes_the_prior_card_and_dispatches_a_render(): void
    {
        Queue::fake();

        $template = IdCardTemplate::factory()->create(['is_default' => true]);
        $actor = AdminUser::factory()->create();
        [$member, $prior] = $this->memberWithGeneratedCard($template);

        $new = $this->service()->regenerateForMember($member, $actor);

        // SAME row — no duplicate, no new serial, nothing superseded.
        $this->assertSame($prior->id, $new->id);
        $this->assertSame($prior->serial, $new->serial);
        $this->assertSame(1, IdCardIssue::query()->count());
        $this->assertFalse($new->isSuperseded());
        $this->assertFalse($new->isRevoked());

        $this->assertSame('pending', $new->render_status);
        $this->assertSame($actor->id, $new->issued_by);
        Queue::assertPushed(RenderIdCardJob::class, 1);

        // scopeCurrent() returns exactly that one card for this member.
        $current = IdCardIssue::query()
            ->where('recipient_type', 'member')
            ->where('recipient_id', $member->id)
            ->current()
            ->get();
        $this->assertCount(1, $current);
        $this->assertSame($prior->id, $current->first()->id);
    }

    public function test_regenerate_uses_current_membership_term_validity(): void
    {
        Queue::fake();

        $template = IdCardTemplate::factory()->create(['is_default' => true]);
        $member = Member::factory()->create();

        // Two terms; the LATEST (by term_start) is the current one and drives validity.
        Membership::withoutEvents(fn () => Membership::factory()->create([
            'member_id' => $member->id,
            'status' => 'expired',
            'is_lifetime' => false,
            'term_start' => '2079-04-01',
            'term_end' => '2080-03-31',
        ]));
        $currentTerm = Membership::withoutEvents(fn () => Membership::factory()->create([
            'member_id' => $member->id,
            'status' => 'active',
            'is_lifetime' => false,
            'term_start' => '2082-04-01',
            'term_end' => '2083-03-31',
        ]));

        $new = $this->service()->regenerateForMember($member->fresh());

        $this->assertSame($currentTerm->id, $new->membership_id);
        $this->assertSame('2083-03-31', $new->valid_until?->toDateString());
        $this->assertSame('2082-04-01', $new->valid_from?->toDateString());
    }

    public function test_regenerate_does_not_throw_for_member_without_term(): void
    {
        Queue::fake();

        IdCardTemplate::factory()->create(['is_default' => true]);
        $member = Member::factory()->create();

        $new = $this->service()->regenerateForMember($member);

        $this->assertInstanceOf(IdCardIssue::class, $new);
        $this->assertNull($new->membership_id);
        // Graceful validity: no term → now() issue date, blank expiry.
        $this->assertNotNull($new->valid_from);
        Queue::assertPushed(RenderIdCardJob::class, 1);
    }

    public function test_regenerate_for_issue_rederives_recipient_and_reuses_the_row(): void
    {
        Queue::fake();

        $template = IdCardTemplate::factory()->create(['is_default' => true]);
        [$member, $prior] = $this->memberWithGeneratedCard($template);

        $new = $this->service()->regenerateForIssue($prior->fresh());

        $this->assertSame('member', $new->recipient_type);
        $this->assertSame($member->id, $new->recipient_id);

        // Row-level regenerate lands back on the SAME row it was fired from.
        $this->assertSame($prior->id, $new->id);
        $this->assertSame($prior->serial, $new->serial);
        $this->assertSame(1, IdCardIssue::query()->count());
        $this->assertSame('pending', $new->render_status);
        $this->assertFalse($new->fresh()->isSuperseded());
        Queue::assertPushed(RenderIdCardJob::class, 1);
    }

    public function test_revoke_marks_revoked_and_excludes_from_current(): void
    {
        $template = IdCardTemplate::factory()->create(['is_default' => true]);
        $actor = AdminUser::factory()->create();
        [$member, $issue] = $this->memberWithGeneratedCard($template);

        $this->service()->revokeIssue($issue, $actor);

        $issue->refresh();
        $this->assertTrue($issue->isRevoked());
        $this->assertSame($actor->id, $issue->revoked_by);

        $this->assertSame(0, IdCardIssue::query()
            ->where('recipient_id', $member->id)
            ->current()
            ->count());
    }

    public function test_revoke_is_idempotent(): void
    {
        $template = IdCardTemplate::factory()->create(['is_default' => true]);
        $first = AdminUser::factory()->create();
        $second = AdminUser::factory()->create();
        [, $issue] = $this->memberWithGeneratedCard($template);

        $this->service()->revokeIssue($issue, $first);
        $firstRevokedAt = $issue->fresh()->revoked_at;

        $this->service()->revokeIssue($issue->fresh(), $second);

        $issue->refresh();
        // First revocation wins — actor + timestamp unchanged.
        $this->assertSame($first->id, $issue->revoked_by);
        $this->assertTrue($firstRevokedAt->equalTo($issue->revoked_at));
    }

    public function test_regenerate_throws_when_no_template_configured(): void
    {
        $member = Member::factory()->create();

        $this->expectException(\RuntimeException::class);
        $this->service()->regenerateForMember($member);
    }
}
