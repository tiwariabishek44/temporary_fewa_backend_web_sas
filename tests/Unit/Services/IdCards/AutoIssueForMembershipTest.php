<?php

namespace Tests\Unit\Services\IdCards;

use App\Jobs\IdCards\RenderIdCardJob;
use App\Models\IdCardIssue;
use App\Models\IdCardTemplate;
use App\Models\Member;
use App\Models\Membership;
use App\Services\IdCards\IssueService;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AutoIssueForMembershipTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_membership_creation_dispatches_render_job(): void
    {
        Queue::fake();

        IdCardTemplate::factory()->create([
            'is_default' => true,
            'layout_key' => 'horizontal-photo-left',
        ]);

        $member = Member::factory()->create();
        Membership::factory()->create([
            'member_id' => $member->id,
            'status' => 'active',
        ]);

        Queue::assertPushed(RenderIdCardJob::class, 1);
        $this->assertSame(1, IdCardIssue::query()->count());
        $this->assertSame('pending', IdCardIssue::query()->value('render_status'));
    }

    public function test_returns_null_when_no_template_exists(): void
    {
        $member = Member::factory()->create();
        $membership = Membership::withoutEvents(fn () => Membership::factory()->create([
            'member_id' => $member->id,
            'status' => 'active',
        ]));

        $this->assertNull(app(IssueService::class)->autoIssueForMembership($membership));
        $this->assertSame(0, IdCardIssue::query()->count());
    }

    public function test_returns_null_when_membership_not_active(): void
    {
        IdCardTemplate::factory()->create(['is_default' => true]);

        $member = Member::factory()->create();
        $membership = Membership::withoutEvents(fn () => Membership::factory()->create([
            'member_id' => $member->id,
            'status' => 'pending',
        ]));

        $this->assertNull(app(IssueService::class)->autoIssueForMembership($membership));
        $this->assertSame(0, IdCardIssue::query()->count());
    }

    public function test_idempotent_for_same_membership(): void
    {
        Queue::fake();

        IdCardTemplate::factory()->create(['is_default' => true]);

        $member = Member::factory()->create();
        $membership = Membership::factory()->create([
            'member_id' => $member->id,
            'status' => 'active',
        ]);

        // Mark the boot-hook-created issue as GENERATED so it looks like a finished card.
        IdCardIssue::query()->update(['status' => IdCardIssue::STATUS_GENERATED]);

        $result = app(IssueService::class)->autoIssueForMembership($membership);

        $this->assertNotNull($result);
        $this->assertSame(1, IdCardIssue::query()->count());
    }

    /**
     * A RENEWAL creates a NEW membership row. The old idempotency check was keyed on
     * membership_id, so it never recognised the member's existing card and minted a
     * SECOND live one on every renewal. Routed through issueForRecipient(), the
     * renewal now refreshes the member's one card in place.
     */
    public function test_membership_renewal_refreshes_the_same_card_instead_of_adding_one(): void
    {
        Queue::fake();

        IdCardTemplate::factory()->create(['is_default' => true]);

        $member = Member::factory()->create();

        Membership::factory()->create([
            'member_id' => $member->id,
            'status' => 'active',
            'is_lifetime' => false,
            'term_start' => '2024-01-01',
            'term_end' => '2024-12-31',
        ]);

        $card = IdCardIssue::query()->sole();

        $renewal = Membership::factory()->create([
            'member_id' => $member->id,
            'status' => 'active',
            'is_lifetime' => false,
            'term_start' => '2025-01-01',
            'term_end' => '2025-12-31',
        ]);

        // ONE row, ONE live card — the same one, re-pointed at the new term.
        $this->assertSame(1, IdCardIssue::query()->count());
        $this->assertSame(1, IdCardIssue::query()->current()->count());

        $refreshed = $card->fresh();
        $this->assertSame($card->serial, $refreshed->serial);
        $this->assertSame($renewal->id, $refreshed->membership_id);
        $this->assertSame('2025-12-31', $refreshed->valid_until?->toDateString());
        $this->assertSame('pending', $refreshed->render_status);
    }
}
