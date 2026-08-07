<?php

namespace Tests\Feature\Voting;

use App\Models\Poll;
use App\Services\Voting\PollCloser;
use Carbon\Carbon;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * The artisan command itself fans out across tenants via $tenant->run(), which
 * is awkward to drive in the tenant-scoped test harness. The closing logic is
 * unit-testable through the PollCloser service the command delegates to, so we
 * assert the rule (past-due closes, future stays open) at that level — the same
 * pattern the loans reconciler tests use.
 */
class CloseDuePollsCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-06-10 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_published_poll_past_close_time_is_closed(): void
    {
        $poll = Poll::factory()->published()->create([
            'closes_at' => now()->subHour(),
        ]);

        $closed = app(PollCloser::class)->closeDue();

        $poll->refresh();
        $this->assertSame(1, $closed);
        $this->assertSame(Poll::STATUS_CLOSED, $poll->status);
        $this->assertNotNull($poll->closed_at);
    }

    public function test_published_poll_with_future_close_time_stays_open(): void
    {
        $poll = Poll::factory()->published()->create([
            'closes_at' => now()->addDay(),
        ]);

        $closed = app(PollCloser::class)->closeDue();

        $poll->refresh();
        $this->assertSame(0, $closed);
        $this->assertSame(Poll::STATUS_PUBLISHED, $poll->status);
        $this->assertNull($poll->closed_at);
    }

    public function test_published_poll_with_no_close_time_stays_open(): void
    {
        $poll = Poll::factory()->published()->create([
            'closes_at' => null,
        ]);

        $closed = app(PollCloser::class)->closeDue();

        $this->assertSame(0, $closed);
        $this->assertSame(Poll::STATUS_PUBLISHED, $poll->fresh()->status);
    }

    public function test_already_closed_poll_is_left_alone(): void
    {
        $poll = Poll::factory()->closed()->create([
            'closes_at' => now()->subDay(),
            'closed_at' => now()->subDay(),
        ]);
        $originalClosedAt = $poll->closed_at;

        $closed = app(PollCloser::class)->closeDue();

        $this->assertSame(0, $closed);
        $this->assertEquals($originalClosedAt->timestamp, $poll->fresh()->closed_at->timestamp);
    }
}
